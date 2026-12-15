package com.agentmobile.glpi.ui

import android.Manifest
import android.graphics.Color
import android.os.Build
import android.os.Bundle
import android.view.View
import android.widget.Button
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import com.agentmobile.glpi.R
import com.agentmobile.glpi.admin.AgentDeviceAdminReceiver
import com.agentmobile.glpi.collector.AppListCollector
import com.agentmobile.glpi.collector.DeviceInfoCollector
import com.agentmobile.glpi.collector.LocationCollector
import com.agentmobile.glpi.data.ApiClient
import com.agentmobile.glpi.data.SecurePrefs
import com.agentmobile.glpi.worker.WorkScheduler
import com.journeyapps.barcodescanner.ScanContract
import com.journeyapps.barcodescanner.ScanOptions
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.cancel
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

class MainActivity : AppCompatActivity() {

    private lateinit var prefs: SecurePrefs
    private val apiClient = ApiClient()
    private val uiScope = CoroutineScope(SupervisorJob() + Dispatchers.Main)

    private lateinit var tvStatusBadge: TextView
    private lateinit var tvStatusDetails: TextView
    private lateinit var layoutEnrollment: LinearLayout
    private lateinit var layoutActions: LinearLayout
    private lateinit var etServerUrl: EditText
    private lateinit var etToken: EditText
    private lateinit var etAssetTag: EditText
    private lateinit var etImei: EditText
    private lateinit var etSerial: EditText
    private lateinit var tvLog: TextView

    private val qrLauncher = registerForActivityResult(ScanContract()) { result ->
        val raw = result.contents
        if (!raw.isNullOrBlank()) {
            applyQrPayload(raw)
        }
    }

    private val locationPermissionLauncher = registerForActivityResult(
        ActivityResultContracts.RequestMultiplePermissions()
    ) { grants ->
        val granted = grants[Manifest.permission.ACCESS_FINE_LOCATION] == true ||
            grants[Manifest.permission.ACCESS_COARSE_LOCATION] == true
        if (granted) {
            appendLog("Permissão de localização concedida.")
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                backgroundLocationLauncher.launch(Manifest.permission.ACCESS_BACKGROUND_LOCATION)
            }
        } else {
            appendLog("Permissão de localização negada. O inventário continuará sem GPS.")
        }
        refreshUi()
    }

    private val backgroundLocationLauncher = registerForActivityResult(
        ActivityResultContracts.RequestPermission()
    ) { granted ->
        appendLog(
            if (granted) "Localização em segundo plano liberada."
            else "Localização em segundo plano não liberada (GPS funcionará apenas com app ativo)."
        )
        refreshUi()
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_main)

        prefs = SecurePrefs(this)
        AgentDeviceAdminReceiver.applySelfProtectionIfOwner(this)

        tvStatusBadge = findViewById(R.id.tvStatusBadge)
        tvStatusDetails = findViewById(R.id.tvStatusDetails)
        layoutEnrollment = findViewById(R.id.layoutEnrollment)
        layoutActions = findViewById(R.id.layoutActions)
        etServerUrl = findViewById(R.id.etServerUrl)
        etToken = findViewById(R.id.etToken)
        etAssetTag = findViewById(R.id.etAssetTag)
        etImei = findViewById(R.id.etImei)
        etSerial = findViewById(R.id.etSerial)
        tvLog = findViewById(R.id.tvLog)

        etServerUrl.setText(prefs.serverUrl)
        etAssetTag.setText(prefs.manualAssetTag)
        etImei.setText(prefs.manualImei)
        etSerial.setText(prefs.manualSerial)

        findViewById<Button>(R.id.btnScanQr).setOnClickListener {
            val options = ScanOptions().apply {
                setDesiredBarcodeFormats(ScanOptions.QR_CODE)
                setPrompt("Aponte para o QR Code gerado no GLPI")
                setBeepEnabled(true)
                setOrientationLocked(false)
            }
            qrLauncher.launch(options)
        }

        findViewById<Button>(R.id.btnEnroll).setOnClickListener { performEnrollment() }
        findViewById<Button>(R.id.btnSaveIdentifiers).setOnClickListener { saveManualIdentifiers() }
        findViewById<Button>(R.id.btnSyncNow).setOnClickListener { syncInventoryNow() }
        findViewById<Button>(R.id.btnHeartbeatNow).setOnClickListener { sendHeartbeatNow() }
        findViewById<Button>(R.id.btnPermissions).setOnClickListener { requestLocationPermissions() }
        findViewById<Button>(R.id.btnUnpair).setOnClickListener {
            WorkScheduler.cancelAll(this)
            prefs.clearEnrollment()
            appendLog("Dispositivo desvinculado localmente.")
            refreshUi()
        }

        refreshUi()
    }

    override fun onDestroy() {
        super.onDestroy()
        uiScope.cancel()
    }

    private fun applyQrPayload(raw: String) {
        val parsed = runCatching { JSONObject(raw.trim()) }.getOrNull()
        if (parsed != null && parsed.has("enrollment_token")) {
            val url = if (parsed.isNull("server_url")) "" else parsed.optString("server_url", "")
            val token = if (parsed.isNull("enrollment_token")) "" else parsed.optString("enrollment_token", "")
            val asset = if (parsed.isNull("asset_tag")) "" else parsed.optString("asset_tag", "")
            if (url.isNotBlank()) etServerUrl.setText(url)
            if (token.isNotBlank()) etToken.setText(token)
            if (asset.isNotBlank() && !asset.equals("null", ignoreCase = true)) {
                etAssetTag.setText(asset)
                prefs.manualAssetTag = asset
            }
            appendLog("QR Code lido com sucesso. Clique em 'Parear Dispositivo'.")
        } else {
            etToken.setText(raw.trim())
            appendLog("Código lido no campo Token.")
        }
    }

    private fun saveManualIdentifiers() {
        prefs.manualAssetTag = etAssetTag.text.toString()
        prefs.manualImei = etImei.text.toString()
        prefs.manualSerial = etSerial.text.toString()
        Toast.makeText(this, "Identificadores salvos.", Toast.LENGTH_SHORT).show()
        appendLog("Identificadores manuais atualizados localmente.")
        if (prefs.isEnrolled()) {
            syncInventoryNow()
        }
    }

    private fun performEnrollment() {
        // Permite colar o JSON completo do QR Code diretamente no campo Token
        val rawTokenInput = etToken.text.toString().trim()
        if (rawTokenInput.startsWith("{")) {
            applyQrPayload(rawTokenInput)
        }

        val serverUrl = etServerUrl.text.toString().trim().trimEnd('/')
        val token = etToken.text.toString().trim()

        if (serverUrl.isBlank() || token.isBlank()) {
            Toast.makeText(this, "Informe a URL do GLPI e o Token de pareamento.", Toast.LENGTH_LONG).show()
            return
        }

        prefs.manualAssetTag = etAssetTag.text.toString()
        prefs.manualImei = etImei.text.toString()
        prefs.manualSerial = etSerial.text.toString()

        appendLog("Pareando dispositivo em $serverUrl ...")

        uiScope.launch {
            val snapshot = withContext(Dispatchers.IO) {
                DeviceInfoCollector(this@MainActivity, prefs).collect()
            }
            val result = withContext(Dispatchers.IO) {
                apiClient.enroll(serverUrl, token, snapshot)
            }

            if (result.success && result.data != null) {
                prefs.serverUrl = serverUrl
                prefs.deviceToken = result.data.deviceToken
                prefs.phoneId = result.data.phoneId
                prefs.applyPolicy(result.data.policy)
                etToken.setText("")

                WorkScheduler.scheduleAll(this@MainActivity, prefs, replaceExisting = true)
                appendLog("Pareado com sucesso! Ativo Phone #${result.data.phoneId} vinculado.")
                refreshUi()
                syncInventoryNow()
            } else {
                appendLog("Falha no pareamento: ${result.errorMessage}")
                Toast.makeText(this@MainActivity, "Erro: ${result.errorMessage}", Toast.LENGTH_LONG).show()
            }
        }
    }

    private fun syncInventoryNow() {
        if (!prefs.isEnrolled()) return
        appendLog("Coletando e enviando inventário completo...")

        uiScope.launch {
            val result = withContext(Dispatchers.IO) {
                val snapshot = DeviceInfoCollector(this@MainActivity, prefs).collect()
                val apps = AppListCollector(this@MainActivity).collect(prefs.collectSystemApps)
                val location = if (prefs.gpsEnabled) {
                    LocationCollector(this@MainActivity).collectLocation()
                } else {
                    null
                }
                apiClient.sendInventory(prefs.serverUrl, prefs.deviceToken, snapshot, apps, location)
            }

            if (result.success) {
                val now = nowFormatted()
                prefs.lastInventoryAt = now
                prefs.lastHeartbeatAt = now
                result.data?.let {
                    if (prefs.applyPolicy(it)) {
                        WorkScheduler.scheduleAll(this@MainActivity, prefs, replaceExisting = true)
                    }
                }
                appendLog("Inventário sincronizado com sucesso ($now).")
            } else {
                appendLog("Erro ao enviar inventário: ${result.errorMessage}")
            }
            refreshUi()
        }
    }

    private fun sendHeartbeatNow() {
        if (!prefs.isEnrolled()) return
        appendLog("Enviando heartbeat + GPS...")

        uiScope.launch {
            val result = withContext(Dispatchers.IO) {
                val snapshot = DeviceInfoCollector(this@MainActivity, prefs).collect()
                val location = if (prefs.gpsEnabled) {
                    LocationCollector(this@MainActivity).collectLocation()
                } else {
                    null
                }
                apiClient.sendHeartbeat(prefs.serverUrl, prefs.deviceToken, snapshot, location)
            }

            if (result.success) {
                val now = nowFormatted()
                prefs.lastHeartbeatAt = now
                result.data?.let {
                    if (prefs.applyPolicy(it)) {
                        WorkScheduler.scheduleAll(this@MainActivity, prefs, replaceExisting = true)
                    }
                }
                appendLog("Heartbeat enviado com sucesso ($now).")
            } else {
                appendLog("Erro no heartbeat: ${result.errorMessage}")
            }
            refreshUi()
        }
    }

    private fun requestLocationPermissions() {
        locationPermissionLauncher.launch(
            arrayOf(
                Manifest.permission.ACCESS_FINE_LOCATION,
                Manifest.permission.ACCESS_COARSE_LOCATION
            )
        )
    }

    private fun refreshUi() {
        val enrolled = prefs.isEnrolled()
        val isOwner = AgentDeviceAdminReceiver.isDeviceOwner(this)
        val hasGpsPerm = LocationCollector(this).hasLocationPermission()

        layoutEnrollment.visibility = if (enrolled) View.GONE else View.VISIBLE
        layoutActions.visibility = if (enrolled) View.VISIBLE else View.GONE

        if (enrolled) {
            tvStatusBadge.text = "STATUS: PAREADO E ATIVO"
            tvStatusBadge.setTextColor(Color.parseColor("#16A34A"))
            tvStatusDetails.text = buildString {
                appendLine("Servidor: ${prefs.serverUrl}")
                appendLine("UUID: ${prefs.getOrCreateDeviceUuid()}")
                appendLine("Modo: ${if (isOwner) "Device Owner (IMEI/Serial auto)" else "Padrão"}")
                appendLine("GPS Política/Permissão: ${if (prefs.gpsEnabled) "Ativo" else "Desativado"} / ${if (hasGpsPerm) "Concedida" else "Pendente"}")
                appendLine("Intervalos: Inv ${prefs.syncIntervalMinutes}m | HB ${prefs.heartbeatIntervalMinutes}m")
                appendLine("Último Inventário: ${prefs.lastInventoryAt.ifBlank { "-" }}")
                append("Último Heartbeat: ${prefs.lastHeartbeatAt.ifBlank { "-" }}")
            }
        } else {
            tvStatusBadge.text = "STATUS: NÃO PAREADO"
            tvStatusBadge.setTextColor(Color.parseColor("#DC2626"))
            tvStatusDetails.text = buildString {
                appendLine("UUID local: ${prefs.getOrCreateDeviceUuid()}")
                appendLine("Modo: ${if (isOwner) "Device Owner" else "Padrão"}")
                append("Gere um QR Code no GLPI (Ferramentas -> Agent Mobile) para vincular este aparelho.")
            }
        }
    }

    private fun appendLog(msg: String) {
        val line = "[${SimpleDateFormat("HH:mm:ss", Locale.US).format(Date())}] $msg"
        val current = tvLog.text.toString()
        tvLog.text = if (current.isBlank()) line else "$line\n$current"
    }

    private fun nowFormatted(): String =
        SimpleDateFormat("yyyy-MM-dd HH:mm:ss", Locale.US).format(Date())
}

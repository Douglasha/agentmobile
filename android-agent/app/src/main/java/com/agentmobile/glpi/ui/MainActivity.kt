package com.agentmobile.glpi.ui

import android.Manifest
import android.annotation.SuppressLint
import android.content.Context
import android.content.Intent
import android.graphics.Color
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.PowerManager
import android.provider.Settings
import android.view.View
import android.widget.Button
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.IntentCompat
import com.agentmobile.glpi.BuildConfig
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

    private var adminUnlocked: Boolean = false
    private var adminDisplayName: String = ""
    private var keepUnlockedForSystemDialog: Boolean = false

    private lateinit var tvSubtitle: TextView
    private lateinit var tvStatusBadge: TextView
    private lateinit var tvStatusDetails: TextView
    private lateinit var layoutAdminLogin: LinearLayout
    private lateinit var layoutAdminBanner: LinearLayout
    private lateinit var tvAdminSession: TextView
    private lateinit var etAdminUser: EditText
    private lateinit var etAdminPassword: EditText
    private lateinit var btnAdminLogin: Button
    private lateinit var tvLoginError: TextView
    private lateinit var layoutEnrollment: LinearLayout
    private lateinit var layoutIdentifiers: LinearLayout
    private lateinit var layoutActions: LinearLayout
    private lateinit var btnBatteryOptimization: Button
    private lateinit var btnAntiHibernation: Button
    private lateinit var btnCheckUpdate: Button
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
                keepUnlockedForSystemDialog = true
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

        tvSubtitle = findViewById(R.id.tvSubtitle)
        tvStatusBadge = findViewById(R.id.tvStatusBadge)
        tvStatusDetails = findViewById(R.id.tvStatusDetails)
        layoutAdminLogin = findViewById(R.id.layoutAdminLogin)
        layoutAdminBanner = findViewById(R.id.layoutAdminBanner)
        tvAdminSession = findViewById(R.id.tvAdminSession)
        etAdminUser = findViewById(R.id.etAdminUser)
        etAdminPassword = findViewById(R.id.etAdminPassword)
        btnAdminLogin = findViewById(R.id.btnAdminLogin)
        tvLoginError = findViewById(R.id.tvLoginError)
        layoutEnrollment = findViewById(R.id.layoutEnrollment)
        layoutIdentifiers = findViewById(R.id.layoutIdentifiers)
        layoutActions = findViewById(R.id.layoutActions)
        btnBatteryOptimization = findViewById(R.id.btnBatteryOptimization)
        btnAntiHibernation = findViewById(R.id.btnAntiHibernation)
        btnCheckUpdate = findViewById(R.id.btnCheckUpdate)
        etServerUrl = findViewById(R.id.etServerUrl)
        etToken = findViewById(R.id.etToken)
        etAssetTag = findViewById(R.id.etAssetTag)
        etImei = findViewById(R.id.etImei)
        etSerial = findViewById(R.id.etSerial)
        tvLog = findViewById(R.id.tvLog)

        tvSubtitle.text = "Inventário e rastreabilidade corporativa • v${BuildConfig.VERSION_NAME}"
        etServerUrl.setText(prefs.serverUrl)
        etAssetTag.setText(prefs.manualAssetTag)
        etImei.setText(prefs.manualImei)
        etSerial.setText(prefs.manualSerial)

        btnAdminLogin.setOnClickListener { performAdminLogin() }
        findViewById<Button>(R.id.btnLockAdmin).setOnClickListener { lockAdminSession() }

        findViewById<Button>(R.id.btnScanQr).setOnClickListener {
            keepUnlockedForSystemDialog = true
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
        btnBatteryOptimization.setOnClickListener { requestIgnoreBatteryOptimization() }
        btnAntiHibernation.setOnClickListener { requestDisableHibernation() }
        btnCheckUpdate.setOnClickListener { checkAndOfferApkUpdate() }
        findViewById<Button>(R.id.btnUnpair).setOnClickListener { confirmUnpair() }

        refreshUi()
    }

    override fun onResume() {
        super.onResume()
        keepUnlockedForSystemDialog = false
        refreshUi()
    }

    override fun onStop() {
        super.onStop()
        // Trava automaticamente a área da T.I. ao sair/minimizar o aplicativo
        if (!keepUnlockedForSystemDialog && prefs.isEnrolled() && adminUnlocked) {
            adminUnlocked = false
            adminDisplayName = ""
            etAdminPassword.setText("")
        }
    }

    override fun onDestroy() {
        super.onDestroy()
        uiScope.cancel()
    }

    private fun performAdminLogin() {
        val username = etAdminUser.text.toString().trim()
        val password = etAdminPassword.text.toString()

        if (username.isBlank() || password.isBlank()) {
            showLoginError("Informe usuário e senha do GLPI.")
            return
        }

        tvLoginError.visibility = View.GONE
        btnAdminLogin.isEnabled = false
        btnAdminLogin.text = "Validando no GLPI..."

        uiScope.launch {
            val result = withContext(Dispatchers.IO) {
                apiClient.authenticateAdmin(prefs.serverUrl, prefs.deviceToken, username, password)
            }

            btnAdminLogin.isEnabled = true
            btnAdminLogin.text = "Entrar na Área T.I."

            if (result.success && result.data != null) {
                adminUnlocked = true
                adminDisplayName = result.data.name.ifBlank { result.data.login }
                etAdminPassword.setText("")
                tvLoginError.visibility = View.GONE
                appendLog("Acesso T.I. liberado para $adminDisplayName.")
                refreshUi()
            } else {
                etAdminPassword.setText("")
                showLoginError(result.errorMessage ?: "Falha na autenticação.")
            }
        }
    }

    private fun lockAdminSession() {
        adminUnlocked = false
        adminDisplayName = ""
        etAdminPassword.setText("")
        tvLoginError.visibility = View.GONE
        refreshUi()
    }

    private fun showLoginError(message: String) {
        tvLoginError.text = message
        tvLoginError.visibility = View.VISIBLE
    }

    private fun confirmUnpair() {
        AlertDialog.Builder(this)
            .setTitle("Desvincular dispositivo?")
            .setMessage("O aparelho deixará de enviar inventário e GPS para o GLPI até ser pareado novamente com um novo QR Code.")
            .setPositiveButton("Desvincular") { _, _ ->
                WorkScheduler.cancelAll(this)
                prefs.clearEnrollment()
                adminUnlocked = false
                adminDisplayName = ""
                appendLog("Dispositivo desvinculado localmente pela T.I.")
                refreshUi()
            }
            .setNegativeButton("Cancelar", null)
            .show()
    }

    private fun isIgnoringBatteryOptimizations(): Boolean {
        val pm = getSystemService(Context.POWER_SERVICE) as? PowerManager ?: return false
        return pm.isIgnoringBatteryOptimizations(packageName)
    }

    @SuppressLint("BatteryLife")
    private fun requestIgnoreBatteryOptimization() {
        if (isIgnoringBatteryOptimizations()) {
            Toast.makeText(this, "Execução em segundo plano já está liberada!", Toast.LENGTH_SHORT).show()
            appendLog("Bateria em segundo plano já está sem restrições.")
            refreshUi()
            return
        }

        keepUnlockedForSystemDialog = true
        val directIntent = Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS).apply {
            data = Uri.parse("package:$packageName")
        }

        val launched = runCatching {
            startActivity(directIntent)
            true
        }.getOrDefault(false)

        if (!launched) {
            runCatching {
                startActivity(Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS))
            }.onFailure {
                keepUnlockedForSystemDialog = false
                Toast.makeText(
                    this,
                    "Abra Configurações -> Aplicativos -> Agent Mobile -> Bateria -> Sem restrições.",
                    Toast.LENGTH_LONG
                ).show()
            }
        }
        appendLog("Solicitada liberação de bateria em segundo plano.")
    }

    private fun isHibernationDisabled(): Boolean {
        return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
            runCatching { packageManager.isAutoRevokeWhitelisted }.getOrDefault(false)
        } else {
            true
        }
    }

    private fun requestDisableHibernation() {
        if (isHibernationDisabled()) {
            Toast.makeText(
                this,
                "Anti-hibernação já está ativa! O Android não vai revogar permissões deste app.",
                Toast.LENGTH_SHORT
            ).show()
            appendLog("Anti-hibernação (90 dias) já está protegida.")
            refreshUi()
            return
        }

        keepUnlockedForSystemDialog = true
        Toast.makeText(
            this,
            "Desative 'Pausar atividade / Remover permissões se o app não for usado'.",
            Toast.LENGTH_LONG
        ).show()

        val launched = runCatching {
            val intent = IntentCompat.createManageUnusedAppRestrictionsIntent(this, packageName)
            startActivity(intent)
            true
        }.getOrDefault(false)

        if (!launched) {
            runCatching {
                startActivity(
                    Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS).apply {
                        data = Uri.parse("package:$packageName")
                    }
                )
            }.onFailure {
                keepUnlockedForSystemDialog = false
                Toast.makeText(
                    this,
                    "Abra Configurações -> Aplicativos -> Agent Mobile e desative a pausa de app não usado.",
                    Toast.LENGTH_LONG
                ).show()
            }
        }
        appendLog("Aberta configuração de anti-hibernação (90 dias).")
    }

    private fun checkAndOfferApkUpdate() {
        if (!prefs.isEnrolled()) return
        btnCheckUpdate.isEnabled = false
        btnCheckUpdate.text = "Consultando versão no GLPI..."
        appendLog("Verificando atualização do APK no GLPI...")

        uiScope.launch {
            val result = withContext(Dispatchers.IO) {
                apiClient.fetchLatestVersion(prefs.serverUrl)
            }

            btnCheckUpdate.isEnabled = true

            if (result.success && result.data != null) {
                prefs.latestApkVersion = result.data.latestApkVersion
                prefs.latestApkUrl = result.data.latestApkUrl
                refreshUi()

                val remoteVer = result.data.latestApkVersion
                val downloadUrl = result.data.latestApkUrl
                val currentVer = BuildConfig.VERSION_NAME

                if (downloadUrl.isBlank()) {
                    appendLog("Nenhuma URL de download do APK configurada no GLPI.")
                    Toast.makeText(
                        this@MainActivity,
                        "Configure a 'URL de Download do APK' nas Configurações do plugin no GLPI.",
                        Toast.LENGTH_LONG
                    ).show()
                    return@launch
                }

                val hasUpdate = isNewerVersion(remoteVer, currentVer)
                val dialogTitle = if (hasUpdate) {
                    "Atualização disponível (v$remoteVer)"
                } else {
                    "Aplicativo atualizado (v$currentVer)"
                }
                val dialogMessage = if (hasUpdate) {
                    "Versão instalada: v$currentVer\nNova versão no GLPI: v$remoteVer\n\nDeseja baixar o APK atualizado?"
                } else {
                    "Versão instalada: v$currentVer\nÚltima versão no GLPI: v${remoteVer.ifBlank { currentVer }}\n\nVocê já está na versão mais recente. Deseja abrir o link de download mesmo assim?"
                }

                AlertDialog.Builder(this@MainActivity)
                    .setTitle(dialogTitle)
                    .setMessage(dialogMessage)
                    .setPositiveButton("Baixar APK") { _, _ ->
                        openApkDownloadUrl(downloadUrl)
                    }
                    .setNegativeButton("Fechar", null)
                    .show()
            } else {
                refreshUi()
                appendLog("Erro ao verificar atualização: ${result.errorMessage}")
                Toast.makeText(
                    this@MainActivity,
                    "Não foi possível verificar atualização: ${result.errorMessage}",
                    Toast.LENGTH_LONG
                ).show()
            }
        }
    }

    private fun openApkDownloadUrl(url: String) {
        keepUnlockedForSystemDialog = true
        runCatching {
            val intent = Intent(Intent.ACTION_VIEW, Uri.parse(url))
            startActivity(intent)
            appendLog("Link de download do APK aberto: $url")
        }.onFailure {
            keepUnlockedForSystemDialog = false
            appendLog("Falha ao abrir link do APK: ${it.message}")
            Toast.makeText(this, "Não foi possível abrir o link: $url", Toast.LENGTH_LONG).show()
        }
    }

    private fun isNewerVersion(remote: String, current: String): Boolean {
        val rParts = remote.trim().removePrefix("v").removePrefix("V").split(".").map { it.toIntOrNull() ?: 0 }
        val cParts = current.trim().removePrefix("v").removePrefix("V").split(".").map { it.toIntOrNull() ?: 0 }
        if (rParts.all { it == 0 }) return false
        val maxLen = maxOf(rParts.size, cParts.size)
        for (i in 0 until maxLen) {
            val rv = rParts.getOrElse(i) { 0 }
            val cv = cParts.getOrElse(i) { 0 }
            if (rv != cv) return rv > cv
        }
        return false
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

                // Mantém desbloqueado nesta abertura inicial para o técnico finalizar permissões (GPS/Bateria)
                adminUnlocked = true
                adminDisplayName = "Setup Inicial"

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
        keepUnlockedForSystemDialog = true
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
        val batteryFree = isIgnoringBatteryOptimizations()
        val hibernationFree = isHibernationDisabled()

        if (!enrolled) {
            // Ainda não pareado: exibe tela de setup/QR Code (já protegida pelo token temporário do GLPI)
            layoutEnrollment.visibility = View.VISIBLE
            layoutIdentifiers.visibility = View.VISIBLE
            layoutAdminLogin.visibility = View.GONE
            layoutAdminBanner.visibility = View.GONE
            layoutActions.visibility = View.GONE
            tvLog.visibility = View.VISIBLE

            tvStatusBadge.text = "STATUS: NÃO PAREADO"
            tvStatusBadge.setTextColor(Color.parseColor("#DC2626"))
            tvStatusDetails.text = buildString {
                appendLine("UUID local: ${prefs.getOrCreateDeviceUuid()}")
                appendLine("Modo: ${if (isOwner) "Device Owner" else "Padrão"}")
                append("Gere um QR Code no GLPI (Agent Mobile) para vincular este aparelho.")
            }
            return
        }

        if (!adminUnlocked) {
            // Pareado e BLOQUEADO: tela limpa para o colaborador comum (sem ações destrutivas)
            layoutEnrollment.visibility = View.GONE
            layoutIdentifiers.visibility = View.GONE
            layoutAdminBanner.visibility = View.GONE
            layoutActions.visibility = View.GONE
            tvLog.visibility = View.GONE
            layoutAdminLogin.visibility = View.VISIBLE

            tvStatusBadge.text = "DISPOSITIVO CORPORATIVO GERENCIADO"
            tvStatusBadge.setTextColor(Color.parseColor("#16A34A"))
            tvStatusDetails.text = buildString {
                if (prefs.manualAssetTag.isNotBlank()) {
                    appendLine("Patrimônio: ${prefs.manualAssetTag}")
                }
                appendLine("Último Inventário: ${prefs.lastInventoryAt.ifBlank { "-" }}")
                appendLine("Último Contato: ${prefs.lastHeartbeatAt.ifBlank { "-" }}")
                append("Este equipamento possui inventário e rastreabilidade corporativa ativos.")
            }
            return
        }

        // Pareado e DESBLOQUEADO (Analista T.I. autenticado)
        layoutEnrollment.visibility = View.GONE
        layoutAdminLogin.visibility = View.GONE
        layoutAdminBanner.visibility = View.VISIBLE
        layoutIdentifiers.visibility = View.VISIBLE
        layoutActions.visibility = View.VISIBLE
        tvLog.visibility = View.VISIBLE

        tvAdminSession.text = "Sessão T.I.: ${adminDisplayName.ifBlank { "Autenticado" }}"
        btnBatteryOptimization.text = if (batteryFree) {
            "Bateria em Segundo Plano: Liberada ✓"
        } else {
            "Liberar Bateria em Segundo Plano"
        }
        btnBatteryOptimization.setBackgroundColor(
            Color.parseColor(if (batteryFree) "#15803D" else "#206BC4")
        )
        btnAntiHibernation.text = if (hibernationFree) {
            "Anti-hibernação (90 dias): Ativa ✓"
        } else {
            "Desativar Hibernação (Não revogar GPS)"
        }
        btnAntiHibernation.setBackgroundColor(
            Color.parseColor(if (hibernationFree) "#15803D" else "#206BC4")
        )

        val updateAvailable = isNewerVersion(prefs.latestApkVersion, BuildConfig.VERSION_NAME) &&
            prefs.latestApkUrl.isNotBlank()
        btnCheckUpdate.text = if (updateAvailable) {
            "Nova versão disponível (v${prefs.latestApkVersion}) — Baixar APK"
        } else {
            "Verificar Atualização do APK (v${BuildConfig.VERSION_NAME})"
        }
        btnCheckUpdate.setBackgroundColor(
            Color.parseColor(if (updateAvailable) "#D97706" else "#475569")
        )

        tvStatusBadge.text = "STATUS: PAREADO E ATIVO"
        tvStatusBadge.setTextColor(Color.parseColor("#16A34A"))
        tvStatusDetails.text = buildString {
            appendLine("Servidor: ${prefs.serverUrl}")
            appendLine("UUID: ${prefs.getOrCreateDeviceUuid()}")
            appendLine("Modo: ${if (isOwner) "Device Owner (IMEI/Serial auto)" else "Padrão"}")
            appendLine("GPS Política/Permissão: ${if (prefs.gpsEnabled) "Ativo" else "Desativado"} / ${if (hasGpsPerm) "Concedida" else "Pendente"}")
            appendLine("Bateria 2º Plano: ${if (batteryFree) "Sem restrições ✓" else "Restrita (recomendado liberar)"}")
            appendLine("Anti-hibernação (90d): ${if (hibernationFree) "Protegido ✓" else "Pendente (recomendado desativar)"}")
            appendLine("Intervalos: Inv ${prefs.syncIntervalMinutes}m | HB ${prefs.heartbeatIntervalMinutes}m")
            appendLine("Último Inventário: ${prefs.lastInventoryAt.ifBlank { "-" }}")
            append("Último Heartbeat: ${prefs.lastHeartbeatAt.ifBlank { "-" }}")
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

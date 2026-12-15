package com.agentmobile.glpi.collector

import android.annotation.SuppressLint
import android.app.ActivityManager
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.net.ConnectivityManager
import android.net.NetworkCapabilities
import android.net.wifi.WifiManager
import android.os.BatteryManager
import android.os.Build
import android.os.Environment
import android.os.StatFs
import android.provider.Settings
import android.telephony.TelephonyManager
import com.agentmobile.glpi.BuildConfig
import com.agentmobile.glpi.admin.AgentDeviceAdminReceiver
import com.agentmobile.glpi.data.DeviceSnapshot
import com.agentmobile.glpi.data.SecurePrefs
import java.net.Inet4Address
import java.net.NetworkInterface

class DeviceInfoCollector(
    private val context: Context,
    private val prefs: SecurePrefs
) {
    fun collect(): DeviceSnapshot {
        val isOwner = AgentDeviceAdminReceiver.isDeviceOwner(context)
        val manufacturer = Build.MANUFACTURER.orEmpty().trim()
        val model = Build.MODEL.orEmpty().trim()
        val friendlyName = resolveDeviceName(manufacturer, model)

        val (ramTotalMb, ramFreeMb) = readRamMb()
        val (storageTotalMb, storageFreeMb) = readStorageMb()
        val (batteryLevel, isCharging) = readBattery()
        val networkType = readNetworkType()
        val ipAddress = readLocalIpv4()
        val wifiSsid = readWifiSsid()

        // Tenta captura automática de Serial e IMEI (funciona em Device Owner);
        // em modo padrão Android 10+, faz fallback para os valores informados manualmente.
        val serial = tryReadHardwareSerial(isOwner) ?: prefs.manualSerial.ifBlank { null }
        val imei = tryReadImei(isOwner) ?: prefs.manualImei.ifBlank { null }
        val assetTag = prefs.manualAssetTag.ifBlank { null }

        return DeviceSnapshot(
            deviceUuid = prefs.getOrCreateDeviceUuid(),
            deviceName = friendlyName,
            manufacturer = manufacturer,
            model = model,
            osVersion = Build.VERSION.RELEASE.orEmpty(),
            securityPatch = Build.VERSION.SECURITY_PATCH.orEmpty(),
            agentVersion = BuildConfig.VERSION_NAME,
            isDeviceOwner = isOwner,
            imei = imei,
            serialNumber = serial,
            assetTag = assetTag,
            batteryLevel = batteryLevel,
            isCharging = isCharging,
            storageTotalMb = storageTotalMb,
            storageFreeMb = storageFreeMb,
            ramTotalMb = ramTotalMb,
            ramFreeMb = ramFreeMb,
            ipAddress = ipAddress,
            wifiSsid = wifiSsid,
            networkType = networkType
        )
    }

    private fun resolveDeviceName(manufacturer: String, model: String): String {
        val globalName = runCatching {
            Settings.Global.getString(context.contentResolver, Settings.Global.DEVICE_NAME)
        }.getOrNull()

        if (!globalName.isNullOrBlank()) return globalName.trim()
        return "$manufacturer $model".trim().ifBlank { "Android Device" }
    }

    private fun readRamMb(): Pair<Long, Long> {
        val am = context.getSystemService(Context.ACTIVITY_SERVICE) as? ActivityManager
            ?: return 0L to 0L
        val info = ActivityManager.MemoryInfo()
        am.getMemoryInfo(info)
        return (info.totalMem / (1024L * 1024L)) to (info.availMem / (1024L * 1024L))
    }

    private fun readStorageMb(): Pair<Long, Long> {
        return runCatching {
            val stat = StatFs(Environment.getDataDirectory().path)
            val total = (stat.blockCountLong * stat.blockSizeLong) / (1024L * 1024L)
            val free = (stat.availableBlocksLong * stat.blockSizeLong) / (1024L * 1024L)
            total to free
        }.getOrDefault(0L to 0L)
    }

    private fun readBattery(): Pair<Int?, Boolean> {
        val intent = context.registerReceiver(null, IntentFilter(Intent.ACTION_BATTERY_CHANGED))
            ?: return null to false

        val level = intent.getIntExtra(BatteryManager.EXTRA_LEVEL, -1)
        val scale = intent.getIntExtra(BatteryManager.EXTRA_SCALE, -1)
        val pct = if (level >= 0 && scale > 0) (level * 100) / scale else null

        val status = intent.getIntExtra(BatteryManager.EXTRA_STATUS, -1)
        val charging = status == BatteryManager.BATTERY_STATUS_CHARGING ||
            status == BatteryManager.BATTERY_STATUS_FULL

        return pct to charging
    }

    private fun readNetworkType(): String {
        val cm = context.getSystemService(Context.CONNECTIVITY_SERVICE) as? ConnectivityManager
            ?: return "UNKNOWN"
        val network = cm.activeNetwork ?: return "OFFLINE"
        val caps = cm.getNetworkCapabilities(network) ?: return "UNKNOWN"

        return when {
            caps.hasTransport(NetworkCapabilities.TRANSPORT_WIFI) -> "WIFI"
            caps.hasTransport(NetworkCapabilities.TRANSPORT_CELLULAR) -> "CELLULAR"
            caps.hasTransport(NetworkCapabilities.TRANSPORT_ETHERNET) -> "ETHERNET"
            else -> "OTHER"
        }
    }

    private fun readLocalIpv4(): String? {
        return runCatching {
            val interfaces = NetworkInterface.getNetworkInterfaces() ?: return null
            while (interfaces.hasMoreElements()) {
                val iface = interfaces.nextElement()
                if (!iface.isUp || iface.isLoopback) continue
                val addrs = iface.inetAddresses
                while (addrs.hasMoreElements()) {
                    val addr = addrs.nextElement()
                    if (!addr.isLoopbackAddress && addr is Inet4Address) {
                        return addr.hostAddress
                    }
                }
            }
            null
        }.getOrNull()
    }

    @Suppress("DEPRECATION")
    private fun readWifiSsid(): String? {
        return runCatching {
            val wm = context.applicationContext.getSystemService(Context.WIFI_SERVICE) as? WifiManager
                ?: return null
            val raw = wm.connectionInfo?.ssid ?: return null
            val cleaned = raw.trim('"')
            if (cleaned.isBlank() || cleaned == "<unknown ssid>") null else cleaned
        }.getOrNull()
    }

    @SuppressLint("HardwareIds", "MissingPermission")
    private fun tryReadHardwareSerial(isDeviceOwner: Boolean): String? {
        if (!isDeviceOwner && Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            return null
        }
        return runCatching {
            val serial = Build.getSerial()
            if (serial.isNullOrBlank() || serial.equals("unknown", ignoreCase = true)) null else serial
        }.getOrNull()
    }

    @SuppressLint("HardwareIds", "MissingPermission")
    private fun tryReadImei(isDeviceOwner: Boolean): String? {
        if (!isDeviceOwner && Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            return null
        }
        return runCatching {
            val tm = context.getSystemService(Context.TELEPHONY_SERVICE) as? TelephonyManager
                ?: return null
            val imei = tm.imei
            if (imei.isNullOrBlank()) null else imei
        }.getOrNull()
    }
}

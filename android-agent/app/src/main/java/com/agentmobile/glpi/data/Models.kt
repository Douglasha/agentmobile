package com.agentmobile.glpi.data

import org.json.JSONArray
import org.json.JSONObject

data class AgentPolicy(
    val syncIntervalMinutes: Long = 360,
    val heartbeatIntervalMinutes: Long = 60,
    val gpsEnabled: Boolean = true,
    val collectSystemApps: Boolean = false,
    val latestApkVersion: String = "",
    val latestApkUrl: String = ""
) {
    companion object {
        fun fromJson(obj: JSONObject?): AgentPolicy {
            if (obj == null) return AgentPolicy()
            return AgentPolicy(
                syncIntervalMinutes = obj.optLong("sync_interval_minutes", 360L).coerceAtLeast(15L),
                heartbeatIntervalMinutes = obj.optLong("heartbeat_interval_minutes", 60L).coerceAtLeast(15L),
                gpsEnabled = obj.optBoolean("gps_enabled", true),
                collectSystemApps = obj.optBoolean("collect_system_apps", false),
                latestApkVersion = obj.optString("latest_apk_version", ""),
                latestApkUrl = obj.optString("latest_apk_url", "")
            )
        }
    }
}

data class LocationPayload(
    val latitude: Double,
    val longitude: Double,
    val accuracy: Float?,
    val provider: String?,
    val capturedAt: String
) {
    fun toJson(): JSONObject = JSONObject().apply {
        put("latitude", latitude)
        put("longitude", longitude)
        if (accuracy != null) put("accuracy", accuracy.toDouble())
        if (!provider.isNullOrBlank()) put("provider", provider)
        put("captured_at", capturedAt)
    }
}

data class AppEntry(
    val packageName: String,
    val appName: String,
    val versionName: String?,
    val versionCode: Long?,
    val isSystem: Boolean
) {
    fun toJson(): JSONObject = JSONObject().apply {
        put("package_name", packageName)
        put("app_name", appName)
        if (!versionName.isNullOrBlank()) put("version_name", versionName)
        if (versionCode != null) put("version_code", versionCode)
        put("is_system", isSystem)
    }
}

data class DeviceSnapshot(
    val deviceUuid: String,
    val deviceName: String,
    val manufacturer: String,
    val model: String,
    val osVersion: String,
    val securityPatch: String,
    val agentVersion: String,
    val isDeviceOwner: Boolean,
    val imei: String?,
    val serialNumber: String?,
    val assetTag: String?,
    val batteryLevel: Int?,
    val isCharging: Boolean,
    val storageTotalMb: Long,
    val storageFreeMb: Long,
    val ramTotalMb: Long,
    val ramFreeMb: Long,
    val ipAddress: String?,
    val wifiSsid: String?,
    val networkType: String
) {
    fun toEnrollJson(enrollmentToken: String): JSONObject = JSONObject().apply {
        put("enrollment_token", enrollmentToken)
        put("device_uuid", deviceUuid)
        put("device_name", deviceName)
        put("manufacturer", manufacturer)
        put("model", model)
        put("os_version", osVersion)
        put("security_patch", securityPatch)
        put("agent_version", agentVersion)
        put("is_device_owner", isDeviceOwner)
        if (!imei.isNullOrBlank()) put("imei", imei)
        if (!serialNumber.isNullOrBlank()) put("serial_number", serialNumber)
        if (!assetTag.isNullOrBlank()) put("asset_tag", assetTag)
    }

    fun toInventoryJson(apps: List<AppEntry>, location: LocationPayload?): JSONObject = JSONObject().apply {
        put("device_uuid", deviceUuid)
        put("device_name", deviceName)
        put("manufacturer", manufacturer)
        put("model", model)
        put("os_version", osVersion)
        put("security_patch", securityPatch)
        put("agent_version", agentVersion)
        put("is_device_owner", isDeviceOwner)
        if (!imei.isNullOrBlank()) put("imei", imei)
        if (!serialNumber.isNullOrBlank()) put("serial_number", serialNumber)
        if (!assetTag.isNullOrBlank()) put("asset_tag", assetTag)
        if (batteryLevel != null) put("battery_level", batteryLevel)
        put("is_charging", isCharging)
        put("storage_total_mb", storageTotalMb)
        put("storage_free_mb", storageFreeMb)
        put("ram_total_mb", ramTotalMb)
        put("ram_free_mb", ramFreeMb)
        if (!ipAddress.isNullOrBlank()) put("ip_address", ipAddress)
        if (!wifiSsid.isNullOrBlank()) put("wifi_ssid", wifiSsid)
        put("network_type", networkType)

        val appsArray = JSONArray()
        apps.forEach { appsArray.put(it.toJson()) }
        put("apps", appsArray)

        if (location != null) {
            put("location", location.toJson())
        }
    }

    fun toHeartbeatJson(location: LocationPayload?): JSONObject = JSONObject().apply {
        if (batteryLevel != null) put("battery_level", batteryLevel)
        put("is_charging", isCharging)
        if (!ipAddress.isNullOrBlank()) put("ip_address", ipAddress)
        if (!wifiSsid.isNullOrBlank()) put("wifi_ssid", wifiSsid)
        put("network_type", networkType)
        put("agent_version", agentVersion)
        if (location != null) {
            put("location", location.toJson())
        }
    }
}

data class ApiResult<T>(
    val success: Boolean,
    val data: T? = null,
    val errorMessage: String? = null,
    val httpCode: Int = 0
)

data class EnrollResult(
    val deviceId: Int,
    val phoneId: Int,
    val deviceToken: String,
    val policy: AgentPolicy
)

data class AdminUser(
    val id: Int,
    val login: String,
    val name: String
)

data class VersionInfo(
    val latestApkVersion: String,
    val latestApkUrl: String
)

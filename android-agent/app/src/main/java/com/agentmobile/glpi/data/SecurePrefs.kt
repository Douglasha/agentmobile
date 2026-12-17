package com.agentmobile.glpi.data

import android.content.Context
import android.content.SharedPreferences
import androidx.security.crypto.EncryptedSharedPreferences
import androidx.security.crypto.MasterKey
import java.util.UUID

/**
 * Armazenamento seguro de credenciais (Bearer Token no Android Keystore) e políticas locais.
 */
class SecurePrefs(context: Context) {

    private val prefs: SharedPreferences = createEncryptedPrefs(context.applicationContext)

    private fun createEncryptedPrefs(context: Context): SharedPreferences {
        return try {
            val masterKey = MasterKey.Builder(context)
                .setKeyScheme(MasterKey.KeyScheme.AES256_GCM)
                .build()

            EncryptedSharedPreferences.create(
                context,
                PREFS_FILE,
                masterKey,
                EncryptedSharedPreferences.PrefKeyEncryptionScheme.AES256_SIV,
                EncryptedSharedPreferences.PrefValueEncryptionScheme.AES256_GCM
            )
        } catch (_: Exception) {
            // Fallback seguro caso o Keystore apresente erro em dispositivos AOSP antigos
            context.getSharedPreferences(PREFS_FILE + "_fallback", Context.MODE_PRIVATE)
        }
    }

    fun getOrCreateDeviceUuid(): String {
        val existing = prefs.getString(KEY_DEVICE_UUID, null)
        if (!existing.isNullOrBlank()) return existing
        val created = UUID.randomUUID().toString()
        prefs.edit().putString(KEY_DEVICE_UUID, created).apply()
        return created
    }

    var serverUrl: String
        get() = prefs.getString(KEY_SERVER_URL, "") ?: ""
        set(value) = prefs.edit().putString(KEY_SERVER_URL, value.trim().trimEnd('/')).apply()

    var deviceToken: String
        get() = prefs.getString(KEY_DEVICE_TOKEN, "") ?: ""
        set(value) = prefs.edit().putString(KEY_DEVICE_TOKEN, value.trim()).apply()

    var phoneId: Int
        get() = prefs.getInt(KEY_PHONE_ID, 0)
        set(value) = prefs.edit().putInt(KEY_PHONE_ID, value).apply()

    var manualImei: String
        get() = prefs.getString(KEY_MANUAL_IMEI, "") ?: ""
        set(value) = prefs.edit().putString(KEY_MANUAL_IMEI, value.trim()).apply()

    var manualSerial: String
        get() = prefs.getString(KEY_MANUAL_SERIAL, "") ?: ""
        set(value) = prefs.edit().putString(KEY_MANUAL_SERIAL, value.trim()).apply()

    var manualAssetTag: String
        get() = prefs.getString(KEY_MANUAL_ASSET_TAG, "") ?: ""
        set(value) = prefs.edit().putString(KEY_MANUAL_ASSET_TAG, value.trim()).apply()

    var syncIntervalMinutes: Long
        get() = prefs.getLong(KEY_SYNC_INTERVAL, 360L).coerceAtLeast(15L)
        set(value) = prefs.edit().putLong(KEY_SYNC_INTERVAL, value.coerceAtLeast(15L)).apply()

    var heartbeatIntervalMinutes: Long
        get() = prefs.getLong(KEY_HEARTBEAT_INTERVAL, 60L).coerceAtLeast(15L)
        set(value) = prefs.edit().putLong(KEY_HEARTBEAT_INTERVAL, value.coerceAtLeast(15L)).apply()

    var gpsEnabled: Boolean
        get() = prefs.getBoolean(KEY_GPS_ENABLED, true)
        set(value) = prefs.edit().putBoolean(KEY_GPS_ENABLED, value).apply()

    var collectSystemApps: Boolean
        get() = prefs.getBoolean(KEY_COLLECT_SYSTEM_APPS, false)
        set(value) = prefs.edit().putBoolean(KEY_COLLECT_SYSTEM_APPS, value).apply()

    var lastInventoryAt: String
        get() = prefs.getString(KEY_LAST_INVENTORY_AT, "") ?: ""
        set(value) = prefs.edit().putString(KEY_LAST_INVENTORY_AT, value).apply()

    var lastHeartbeatAt: String
        get() = prefs.getString(KEY_LAST_HEARTBEAT_AT, "") ?: ""
        set(value) = prefs.edit().putString(KEY_LAST_HEARTBEAT_AT, value).apply()

    var latestApkVersion: String
        get() = prefs.getString(KEY_LATEST_APK_VERSION, "") ?: ""
        set(value) = prefs.edit().putString(KEY_LATEST_APK_VERSION, value.trim()).apply()

    var latestApkUrl: String
        get() = prefs.getString(KEY_LATEST_APK_URL, "") ?: ""
        set(value) = prefs.edit().putString(KEY_LATEST_APK_URL, value.trim()).apply()

    fun isEnrolled(): Boolean = serverUrl.isNotBlank() && deviceToken.isNotBlank()

    fun applyPolicy(policy: AgentPolicy): Boolean {
        val intervalsChanged =
            syncIntervalMinutes != policy.syncIntervalMinutes ||
                heartbeatIntervalMinutes != policy.heartbeatIntervalMinutes

        prefs.edit()
            .putLong(KEY_SYNC_INTERVAL, policy.syncIntervalMinutes)
            .putLong(KEY_HEARTBEAT_INTERVAL, policy.heartbeatIntervalMinutes)
            .putBoolean(KEY_GPS_ENABLED, policy.gpsEnabled)
            .putBoolean(KEY_COLLECT_SYSTEM_APPS, policy.collectSystemApps)
            .putString(KEY_LATEST_APK_VERSION, policy.latestApkVersion.trim())
            .putString(KEY_LATEST_APK_URL, policy.latestApkUrl.trim())
            .apply()

        return intervalsChanged
    }

    fun clearEnrollment() {
        prefs.edit()
            .remove(KEY_DEVICE_TOKEN)
            .remove(KEY_PHONE_ID)
            .remove(KEY_LAST_INVENTORY_AT)
            .remove(KEY_LAST_HEARTBEAT_AT)
            .apply()
    }

    companion object {
        private const val PREFS_FILE = "agentmobile_secure_prefs"
        private const val KEY_DEVICE_UUID = "device_uuid"
        private const val KEY_SERVER_URL = "server_url"
        private const val KEY_DEVICE_TOKEN = "device_token"
        private const val KEY_PHONE_ID = "phone_id"
        private const val KEY_MANUAL_IMEI = "manual_imei"
        private const val KEY_MANUAL_SERIAL = "manual_serial"
        private const val KEY_MANUAL_ASSET_TAG = "manual_asset_tag"
        private const val KEY_SYNC_INTERVAL = "sync_interval_minutes"
        private const val KEY_HEARTBEAT_INTERVAL = "heartbeat_interval_minutes"
        private const val KEY_GPS_ENABLED = "gps_enabled"
        private const val KEY_COLLECT_SYSTEM_APPS = "collect_system_apps"
        private const val KEY_LAST_INVENTORY_AT = "last_inventory_at"
        private const val KEY_LAST_HEARTBEAT_AT = "last_heartbeat_at"
        private const val KEY_LATEST_APK_VERSION = "latest_apk_version"
        private const val KEY_LATEST_APK_URL = "latest_apk_url"
    }
}

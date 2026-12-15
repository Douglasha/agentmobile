package com.agentmobile.glpi.worker

import android.content.Context
import androidx.work.CoroutineWorker
import androidx.work.WorkerParameters
import com.agentmobile.glpi.collector.AppListCollector
import com.agentmobile.glpi.collector.DeviceInfoCollector
import com.agentmobile.glpi.collector.LocationCollector
import com.agentmobile.glpi.data.ApiClient
import com.agentmobile.glpi.data.SecurePrefs
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

class InventoryWorker(
    appContext: Context,
    params: WorkerParameters
) : CoroutineWorker(appContext, params) {

    override suspend fun doWork(): Result {
        val prefs = SecurePrefs(applicationContext)
        if (!prefs.isEnrolled()) {
            return Result.success()
        }

        val snapshot = DeviceInfoCollector(applicationContext, prefs).collect()
        val apps = AppListCollector(applicationContext).collect(prefs.collectSystemApps)
        val location = if (prefs.gpsEnabled) {
            LocationCollector(applicationContext).collectLocation()
        } else {
            null
        }

        val response = ApiClient().sendInventory(
            serverBaseUrl = prefs.serverUrl,
            deviceToken = prefs.deviceToken,
            snapshot = snapshot,
            apps = apps,
            location = location
        )

        if (!response.success) {
            // Se o token foi revogado no GLPI (401), não fica repetindo indefinidamente
            return if (response.httpCode == 401) Result.failure() else Result.retry()
        }

        val now = SimpleDateFormat("yyyy-MM-dd HH:mm:ss", Locale.US).format(Date())
        prefs.lastInventoryAt = now
        prefs.lastHeartbeatAt = now

        val policy = response.data
        if (policy != null && prefs.applyPolicy(policy)) {
            WorkScheduler.scheduleAll(applicationContext, prefs, replaceExisting = true)
        }

        return Result.success()
    }
}

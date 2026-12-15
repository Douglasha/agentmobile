package com.agentmobile.glpi.worker

import android.content.Context
import androidx.work.CoroutineWorker
import androidx.work.WorkerParameters
import com.agentmobile.glpi.collector.DeviceInfoCollector
import com.agentmobile.glpi.collector.LocationCollector
import com.agentmobile.glpi.data.ApiClient
import com.agentmobile.glpi.data.SecurePrefs
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

class HeartbeatWorker(
    appContext: Context,
    params: WorkerParameters
) : CoroutineWorker(appContext, params) {

    override suspend fun doWork(): Result {
        val prefs = SecurePrefs(applicationContext)
        if (!prefs.isEnrolled()) {
            return Result.success()
        }

        val snapshot = DeviceInfoCollector(applicationContext, prefs).collect()
        val location = if (prefs.gpsEnabled) {
            LocationCollector(applicationContext).collectLocation()
        } else {
            null
        }

        val response = ApiClient().sendHeartbeat(
            serverBaseUrl = prefs.serverUrl,
            deviceToken = prefs.deviceToken,
            snapshot = snapshot,
            location = location
        )

        if (!response.success) {
            return if (response.httpCode == 401) Result.failure() else Result.retry()
        }

        prefs.lastHeartbeatAt = SimpleDateFormat("yyyy-MM-dd HH:mm:ss", Locale.US).format(Date())

        val policy = response.data
        if (policy != null && prefs.applyPolicy(policy)) {
            WorkScheduler.scheduleAll(applicationContext, prefs, replaceExisting = true)
        }

        return Result.success()
    }
}

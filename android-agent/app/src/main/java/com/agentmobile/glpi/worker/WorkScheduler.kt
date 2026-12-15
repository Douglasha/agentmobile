package com.agentmobile.glpi.worker

import android.content.Context
import androidx.work.Constraints
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.NetworkType
import androidx.work.OneTimeWorkRequestBuilder
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import com.agentmobile.glpi.data.SecurePrefs
import java.util.concurrent.TimeUnit

object WorkScheduler {

    private const val WORK_INVENTORY = "agentmobile_periodic_inventory"
    private const val WORK_HEARTBEAT = "agentmobile_periodic_heartbeat"

    private fun networkConstraints(): Constraints = Constraints.Builder()
        .setRequiredNetworkType(NetworkType.CONNECTED)
        .build()

    fun scheduleAll(context: Context, prefs: SecurePrefs, replaceExisting: Boolean = false) {
        val wm = WorkManager.getInstance(context.applicationContext)
        val policy = if (replaceExisting) {
            ExistingPeriodicWorkPolicy.UPDATE
        } else {
            ExistingPeriodicWorkPolicy.KEEP
        }

        val inventoryReq = PeriodicWorkRequestBuilder<InventoryWorker>(
            prefs.syncIntervalMinutes.coerceAtLeast(15L),
            TimeUnit.MINUTES
        )
            .setConstraints(networkConstraints())
            .build()

        val heartbeatReq = PeriodicWorkRequestBuilder<HeartbeatWorker>(
            prefs.heartbeatIntervalMinutes.coerceAtLeast(15L),
            TimeUnit.MINUTES
        )
            .setConstraints(networkConstraints())
            .build()

        wm.enqueueUniquePeriodicWork(WORK_INVENTORY, policy, inventoryReq)
        wm.enqueueUniquePeriodicWork(WORK_HEARTBEAT, policy, heartbeatReq)
    }

    fun triggerImmediateInventory(context: Context) {
        val req = OneTimeWorkRequestBuilder<InventoryWorker>()
            .setConstraints(networkConstraints())
            .build()
        WorkManager.getInstance(context.applicationContext).enqueue(req)
    }

    fun cancelAll(context: Context) {
        val wm = WorkManager.getInstance(context.applicationContext)
        wm.cancelUniqueWork(WORK_INVENTORY)
        wm.cancelUniqueWork(WORK_HEARTBEAT)
    }
}

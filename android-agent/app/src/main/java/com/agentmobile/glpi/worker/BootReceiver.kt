package com.agentmobile.glpi.worker

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import com.agentmobile.glpi.data.SecurePrefs

class BootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action == Intent.ACTION_BOOT_COMPLETED ||
            intent.action == Intent.ACTION_LOCKED_BOOT_COMPLETED
        ) {
            val prefs = SecurePrefs(context)
            if (prefs.isEnrolled()) {
                WorkScheduler.scheduleAll(context, prefs)
            }
        }
    }
}

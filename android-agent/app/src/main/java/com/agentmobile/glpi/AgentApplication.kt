package com.agentmobile.glpi

import android.app.Application
import com.agentmobile.glpi.data.SecurePrefs
import com.agentmobile.glpi.worker.WorkScheduler

class AgentApplication : Application() {
    override fun onCreate() {
        super.onCreate()
        val prefs = SecurePrefs(this)
        if (prefs.isEnrolled()) {
            WorkScheduler.scheduleAll(this, prefs)
        }
    }
}

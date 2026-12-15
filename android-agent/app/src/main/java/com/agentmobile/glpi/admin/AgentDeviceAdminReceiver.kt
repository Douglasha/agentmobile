package com.agentmobile.glpi.admin

import android.app.admin.DeviceAdminReceiver
import android.app.admin.DevicePolicyManager
import android.content.ComponentName
import android.content.Context
import android.content.Intent

/**
 * Receiver opcional para provisionamento como Device Owner em aparelhos corporativos zerados:
 *   adb shell dpm set-device-owner com.agentmobile.glpi/.admin.AgentDeviceAdminReceiver
 *
 * Quando ativo como Device Owner:
 * - Libera acesso automático a Número de Série e IMEI (conforme suporte do aparelho)
 * - Bloqueia a desinstalação acidental do próprio agente pelo usuário final
 */
class AgentDeviceAdminReceiver : DeviceAdminReceiver() {

    override fun onEnabled(context: Context, intent: Intent) {
        super.onEnabled(context, intent)
        applySelfProtectionIfOwner(context)
    }

    companion object {
        fun getComponentName(context: Context): ComponentName =
            ComponentName(context.applicationContext, AgentDeviceAdminReceiver::class.java)

        fun isDeviceOwner(context: Context): Boolean {
            val dpm = context.getSystemService(Context.DEVICE_POLICY_SERVICE) as? DevicePolicyManager
                ?: return false
            return dpm.isDeviceOwnerApp(context.packageName)
        }

        fun applySelfProtectionIfOwner(context: Context) {
            val dpm = context.getSystemService(Context.DEVICE_POLICY_SERVICE) as? DevicePolicyManager
                ?: return
            if (dpm.isDeviceOwnerApp(context.packageName)) {
                runCatching {
                    dpm.setUninstallBlocked(getComponentName(context), context.packageName, true)
                }
            }
        }
    }
}

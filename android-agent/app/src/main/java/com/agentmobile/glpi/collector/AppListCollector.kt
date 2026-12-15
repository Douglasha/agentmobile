package com.agentmobile.glpi.collector

import android.content.Context
import android.content.pm.ApplicationInfo
import android.content.pm.PackageInfo
import android.content.pm.PackageManager
import android.os.Build
import com.agentmobile.glpi.data.AppEntry

class AppListCollector(private val context: Context) {

    @Suppress("DEPRECATION")
    fun collect(includeSystemApps: Boolean): List<AppEntry> {
        val pm = context.packageManager
        val packages: List<PackageInfo> = runCatching {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
                pm.getInstalledPackages(PackageManager.PackageInfoFlags.of(0L))
            } else {
                pm.getInstalledPackages(0)
            }
        }.getOrDefault(emptyList())

        val result = ArrayList<AppEntry>(packages.size)

        for (pkg in packages) {
            val appInfo = pkg.applicationInfo ?: continue
            val isSystem = (appInfo.flags and ApplicationInfo.FLAG_SYSTEM) != 0
            if (isSystem && !includeSystemApps) {
                continue
            }

            val label = runCatching { pm.getApplicationLabel(appInfo).toString() }
                .getOrDefault(pkg.packageName)

            val versionCode = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
                pkg.longVersionCode
            } else {
                pkg.versionCode.toLong()
            }

            result.add(
                AppEntry(
                    packageName = pkg.packageName,
                    appName = label.ifBlank { pkg.packageName },
                    versionName = pkg.versionName,
                    versionCode = versionCode,
                    isSystem = isSystem
                )
            )
        }

        return result.sortedBy { it.appName.lowercase() }
    }
}

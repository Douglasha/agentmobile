package com.agentmobile.glpi.collector

import android.Manifest
import android.annotation.SuppressLint
import android.content.Context
import android.content.pm.PackageManager
import android.location.Location
import android.location.LocationManager
import android.os.Build
import android.os.CancellationSignal
import androidx.core.content.ContextCompat
import com.agentmobile.glpi.data.LocationPayload
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.withTimeoutOrNull
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.TimeZone
import kotlin.coroutines.resume

/**
 * Coletor de geolocalização 100% nativo (android.location.LocationManager).
 * Não depende de Google Play Services nem de APIs pagas — funciona em qualquer Android/AOSP.
 */
class LocationCollector(private val context: Context) {

    fun hasLocationPermission(): Boolean {
        val fine = ContextCompat.checkSelfPermission(context, Manifest.permission.ACCESS_FINE_LOCATION) ==
            PackageManager.PERMISSION_GRANTED
        val coarse = ContextCompat.checkSelfPermission(context, Manifest.permission.ACCESS_COARSE_LOCATION) ==
            PackageManager.PERMISSION_GRANTED
        return fine || coarse
    }

    @SuppressLint("MissingPermission")
    suspend fun collectLocation(): LocationPayload? {
        if (!hasLocationPermission()) return null

        val lm = context.getSystemService(Context.LOCATION_SERVICE) as? LocationManager
            ?: return null

        // 1. Tenta posição fresca em Android 11+ (timeout curto de 8s para não travar o Worker)
        val freshLocation: Location? = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
            val preferredProvider = when {
                lm.isProviderEnabled(LocationManager.GPS_PROVIDER) -> LocationManager.GPS_PROVIDER
                lm.isProviderEnabled(LocationManager.NETWORK_PROVIDER) -> LocationManager.NETWORK_PROVIDER
                else -> null
            }

            if (preferredProvider != null) {
                withTimeoutOrNull(8_000L) {
                    requestCurrentLocationApi30(lm, preferredProvider)
                }
            } else {
                null
            }
        } else {
            null
        }

        // 2. Fallback para a última localização conhecida mais recente entre os provedores disponíveis
        val chosen = freshLocation ?: getBestLastKnownLocation(lm) ?: return null

        val formatter = SimpleDateFormat("yyyy-MM-dd HH:mm:ss", Locale.US).apply {
            timeZone = TimeZone.getDefault()
        }

        return LocationPayload(
            latitude = chosen.latitude,
            longitude = chosen.longitude,
            accuracy = if (chosen.hasAccuracy()) chosen.accuracy else null,
            provider = chosen.provider,
            capturedAt = formatter.format(Date(chosen.time))
        )
    }

    @SuppressLint("MissingPermission")
    private suspend fun requestCurrentLocationApi30(
        lm: LocationManager,
        provider: String
    ): Location? = suspendCancellableCoroutine { cont ->
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.R) {
            cont.resume(null)
            return@suspendCancellableCoroutine
        }

        val signal = CancellationSignal()
        cont.invokeOnCancellation { signal.cancel() }

        runCatching {
            lm.getCurrentLocation(
                provider,
                signal,
                ContextCompat.getMainExecutor(context)
            ) { location ->
                if (cont.isActive) {
                    cont.resume(location)
                }
            }
        }.onFailure {
            if (cont.isActive) cont.resume(null)
        }
    }

    @SuppressLint("MissingPermission")
    private fun getBestLastKnownLocation(lm: LocationManager): Location? {
        val providers = listOf(
            LocationManager.GPS_PROVIDER,
            LocationManager.NETWORK_PROVIDER,
            LocationManager.PASSIVE_PROVIDER
        )

        var best: Location? = null
        for (provider in providers) {
            val candidate = runCatching { lm.getLastKnownLocation(provider) }.getOrNull() ?: continue
            if (best == null || candidate.time > best.time) {
                best = candidate
            }
        }
        return best
    }
}

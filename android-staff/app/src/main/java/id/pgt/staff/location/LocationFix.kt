package id.pgt.staff.location

import android.annotation.SuppressLint
import android.content.Context
import android.location.Location
import android.location.LocationManager
import android.os.Build
import android.os.SystemClock
import com.google.android.gms.location.CurrentLocationRequest
import com.google.android.gms.location.LocationServices
import com.google.android.gms.location.Priority
import kotlinx.coroutines.tasks.await
import kotlinx.coroutines.withTimeoutOrNull
import kotlin.math.atan2
import kotlin.math.cos
import kotlin.math.sin
import kotlin.math.sqrt

data class LocationFix(
    val latitude: Double,
    val longitude: Double,
    val accuracy: Float,
    /** Waktu fix menurut jam perangkat (ms) — dipakai server untuk cek umur lokasi. */
    val capturedAtMs: Long,
    val mocked: Boolean,
) {
    val ageMs: Long get() = System.currentTimeMillis() - capturedAtMs
}

class LocationException(message: String) : Exception(message)

object Locator {
    fun isEnabled(context: Context): Boolean {
        val lm = context.getSystemService(Context.LOCATION_SERVICE) as LocationManager
        return lm.isProviderEnabled(LocationManager.GPS_PROVIDER) || lm.isProviderEnabled(LocationManager.NETWORK_PROVIDER)
    }

    /** Lokasi baru (bukan cache) dengan akurasi tinggi. Izin lokasi harus sudah diberikan. */
    @SuppressLint("MissingPermission")
    suspend fun current(context: Context): LocationFix {
        if (!isEnabled(context)) throw LocationException("Lokasi (GPS) perangkat mati. Aktifkan lokasi lalu coba lagi.")
        val client = LocationServices.getFusedLocationProviderClient(context)
        val request = CurrentLocationRequest.Builder()
            .setPriority(Priority.PRIORITY_HIGH_ACCURACY)
            .setMaxUpdateAgeMillis(0)
            .setDurationMillis(20_000)
            .build()
        val loc: Location = withTimeoutOrNull(25_000) { client.getCurrentLocation(request, null).await() }
            ?: throw LocationException("Lokasi belum didapat. Pastikan berada di area terbuka lalu coba lagi.")

        val ageMs = (SystemClock.elapsedRealtimeNanos() - loc.elapsedRealtimeNanos) / 1_000_000
        val mocked = if (Build.VERSION.SDK_INT >= 31) loc.isMock else @Suppress("DEPRECATION") loc.isFromMockProvider
        return LocationFix(loc.latitude, loc.longitude, loc.accuracy, System.currentTimeMillis() - ageMs, mocked)
    }

    /** Jarak (meter) — rumus haversine yang sama dengan server. */
    fun distance(lat1: Double, lng1: Double, lat2: Double, lng2: Double): Double {
        val r = 6_371_000.0
        val dLat = Math.toRadians(lat2 - lat1)
        val dLng = Math.toRadians(lng2 - lng1)
        val a = sin(dLat / 2) * sin(dLat / 2) +
            cos(Math.toRadians(lat1)) * cos(Math.toRadians(lat2)) * sin(dLng / 2) * sin(dLng / 2)
        return 2 * r * atan2(sqrt(a), sqrt(1 - a))
    }
}

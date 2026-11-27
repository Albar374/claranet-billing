package id.pgt.pelanggan.ui.quality

import id.pgt.pelanggan.data.FlexLong
import id.pgt.pelanggan.data.Money
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// Bentuk JSON: GET /api/pelanggan/kualitas (docs/api-aplikasi-pelanggan.md §17, sejak 1.3.0).

@Serializable
data class QualityUsageDay(
    /** "2026-11-28" */
    val date: String = "",
    @SerialName("download_bytes") val downloadBytes: FlexLong = 0,
    @SerialName("upload_bytes") val uploadBytes: FlexLong = 0,
) {
    val total: Long get() = downloadBytes.coerceAtLeast(0) + uploadBytes.coerceAtLeast(0)
}

@Serializable
data class QualityIncident(val id: FlexLong = 0, val title: String? = null)

/** Fitur mati → `{success:true, enabled:false}` (field lain default). */
@Serializable
data class QualityResponse(
    val success: Boolean = true,
    val enabled: Boolean = false,
    /** online | offline | unknown */
    val status: String = "unknown",
    @SerialName("online_since") val onlineSince: String? = null,
    /** 0–100, null = belum ada data. */
    val score: Money? = null,
    val label: String? = null,
    @SerialName("disconnects_7d") val disconnects7d: FlexLong = 0,
    @SerialName("uptime_pct_7d") val uptimePct7d: Money? = null,
    @SerialName("usage_7d") val usage7d: List<QualityUsageDay> = emptyList(),
    val tips: List<String> = emptyList(),
    @SerialName("open_incident") val openIncident: QualityIncident? = null,
)

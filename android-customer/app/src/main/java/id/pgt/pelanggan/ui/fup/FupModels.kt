package id.pgt.pelanggan.ui.fup

import id.pgt.pelanggan.data.FlexLong
import id.pgt.pelanggan.data.FlexString
import id.pgt.pelanggan.data.Money
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// Bentuk JSON: GET /api/pelanggan/fup, POST fup/topup (docs/api-aplikasi-pelanggan.md §21, sejak 1.4.0).
// Semua field opsional / punya default: server lama atau kunci yang belum dikirim tidak merusak layar.

@Serializable
data class FupPeriod(
    val start: String? = null,
    val end: String? = null,
)

@Serializable
data class FupNight(
    /** "23:00" */
    val start: String? = null,
    /** "06:00" */
    val end: String? = null,
    /** "40 Mbps" */
    val speed: FlexString? = null,
    /** Pemakaian di jam malam tidak dihitung ke kuota. */
    val uncounted: Boolean = false,
    @SerialName("active_now") val activeNow: Boolean = false,
)

@Serializable
data class FupTopup(
    val id: FlexLong = 0,
    val name: String = "",
    val gb: Money = 0.0,
    val price: Money = 0.0,
    val days: FlexLong = 0,
)

@Serializable
data class FupResponse(
    val success: Boolean = true,
    val enabled: Boolean = false,
    @SerialName("has_fup") val hasFup: Boolean = false,
    val period: FupPeriod? = null,
    /** null = tanpa batas kuota (mis. hanya aturan Night Boost). */
    @SerialName("quota_gb") val quotaGb: Money? = null,
    @SerialName("used_gb") val usedGb: Money = 0.0,
    /** Kuota tambahan dari top up pada periode ini. */
    @SerialName("extra_gb") val extraGb: Money = 0.0,
    val throttled: Boolean = false,
    @SerialName("normal_speed") val normalSpeed: FlexString? = null,
    @SerialName("throttle_speed") val throttleSpeed: FlexString? = null,
    val night: FupNight? = null,
    val topups: List<FupTopup> = emptyList(),
) {
    /** Kuota total periode ini (kuota paket + tambahan), null bila tanpa batas. */
    val totalGb: Double? get() = quotaGb?.let { it + extraGb }
}

@Serializable
data class FupTopupResponse(
    val success: Boolean = true,
    val message: String? = null,
    val fup: FupResponse? = null,
)

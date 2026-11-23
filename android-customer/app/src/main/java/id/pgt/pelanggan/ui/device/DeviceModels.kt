package id.pgt.pelanggan.ui.device

import id.pgt.pelanggan.data.FlexLong
import id.pgt.pelanggan.data.FlexString
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// Bentuk JSON: CustomerPortalApiController::device() / mapDeviceForApi() / usage().

/** GET device → `{success, device: DeviceInfo|null, reason?: no_device|not_found|error, message?}`. */
@Serializable
data class DeviceResponse(
    val success: Boolean = true,
    val device: DeviceInfo? = null,
    val reason: String? = null,
    val message: String? = null,
)

/** Nilai tak tersedia dikirim server sebagai "-". */
@Serializable
data class DeviceInfo(
    val manufacturer: FlexString? = null,
    val model: FlexString? = null,
    val serial: FlexString? = null,
    val firmware: FlexString? = null,
    @SerialName("ip_wan") val ipWan: FlexString? = null,
    /** "-21.5 dBm" atau "-". */
    @SerialName("rx_power") val rxPower: FlexString? = null,
    val ssid: FlexString? = null,
    /** "23 Nov 2026 10:15" (waktu server) atau "-". */
    @SerialName("last_inform") val lastInform: FlexString? = null,
    val temperature: FlexString? = null,
    /** Detik (angka/string) atau "-". */
    val uptime: FlexString? = null,
    /** Belum dikirim server saat ini; ditampilkan bila ada. */
    @SerialName("connected_clients") val connectedClients: FlexString? = null,
)

/** GET usage — pemakaian internet bulan ini (PPPoE). */
@Serializable
data class UsageInfo(
    val success: Boolean = true,
    val online: Boolean = false,
    /** no_pppoe | no_session | no_device | connect_failed | error (saat offline). */
    val reason: String? = null,
    val source: String? = null,
    val uptime: FlexString? = null,
    @SerialName("bytes_in") val bytesIn: FlexLong = 0,
    @SerialName("bytes_out") val bytesOut: FlexLong = 0,
    val ip: FlexString? = null,
    @SerialName("has_saved") val hasSaved: Boolean? = null,
    @SerialName("recorded_at") val recordedAt: String? = null,
)

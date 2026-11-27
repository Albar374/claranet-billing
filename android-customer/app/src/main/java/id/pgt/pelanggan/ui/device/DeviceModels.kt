package id.pgt.pelanggan.ui.device

import id.pgt.pelanggan.data.FlexLong
import id.pgt.pelanggan.data.FlexString
import id.pgt.pelanggan.data.Money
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
    /** Sejak 1.3.0 (opsional): perangkat tersambung ke modem. Tidak dikirim (server lama) → null → bagian disembunyikan. */
    val hosts: List<DeviceHost>? = null,
    /** Sejak 1.3.0 (opsional): sinyal fiber. null → bagian disembunyikan. */
    val optical: OpticalInfo? = null,
) {
    /** Server boleh menaruh `hosts`/`optical` di akar respons atau di dalam `device`. */
    val allHosts: List<DeviceHost>? get() = hosts ?: device?.hosts
    val opticalInfo: OpticalInfo? get() = optical ?: device?.optical
}

@Serializable
data class DeviceHost(
    val name: String? = null,
    val mac: String? = null,
    val ip: String? = null,
    /** wifi | lan */
    @SerialName("interface") val iface: String? = null,
    val active: Boolean = true,
)

@Serializable
data class OpticalInfo(
    @SerialName("rx_power_dbm") val rxPowerDbm: Money? = null,
    @SerialName("tx_power_dbm") val txPowerDbm: Money? = null,
    /** normal | lemah | kritis | unknown */
    val status: String = "unknown",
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
    val hosts: List<DeviceHost>? = null,
    val optical: OpticalInfo? = null,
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

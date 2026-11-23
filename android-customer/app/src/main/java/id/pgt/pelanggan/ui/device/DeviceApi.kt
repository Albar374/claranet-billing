package id.pgt.pelanggan.ui.device

import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.data.MessageResponse
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

object DeviceApi {
    private val api get() = PelangganApp.instance.api

    // GET /api/pelanggan/device
    suspend fun device(): DeviceResponse = api.get("device")

    // GET /api/pelanggan/usage
    suspend fun usage(): UsageInfo = api.get("usage")

    // PUT /api/pelanggan/device/wifi {ssid?, password?}
    suspend fun updateWifi(ssid: String?, password: String?): MessageResponse =
        api.put("device/wifi", buildJsonObject {
            if (!ssid.isNullOrBlank()) put("ssid", ssid)
            if (!password.isNullOrBlank()) put("password", password)
        })

    // POST /api/pelanggan/device/reboot
    suspend fun reboot(): MessageResponse = api.post("device/reboot")
}

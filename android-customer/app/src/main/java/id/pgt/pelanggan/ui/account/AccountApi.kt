package id.pgt.pelanggan.ui.account

import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.data.MessageResponse
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

object AccountApi {
    private val api get() = PelangganApp.instance.api

    // GET /api/pelanggan/app-config
    suspend fun appConfig(): AppConfig = api.get("app-config")

    // GET /api/pelanggan/kontrak
    suspend fun contract(): ContractResponse = api.get("kontrak")

    // GET /api/pelanggan/promo
    suspend fun promo(): PromoResponse = api.get("promo")

    // POST /api/pelanggan/change-password {current_password, new_password (min 6)} — 422 bila password lama salah
    suspend fun changePassword(current: String, new: String): MessageResponse =
        api.post("change-password", buildJsonObject {
            put("current_password", current)
            put("new_password", new)
        })
}

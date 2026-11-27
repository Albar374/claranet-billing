package id.pgt.pelanggan.ui.prepaid

import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.data.ApiException
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

object PrepaidApi {
    private val api get() = PelangganApp.instance.api

    // GET /api/pelanggan/prabayar
    suspend fun prepaid(): PrepaidResponse = api.get("prabayar")

    /**
     * POST /api/pelanggan/prabayar/beli {product_id} — bayar dari saldo.
     * Saldo kurang → [ApiException] code 422 dengan pesan server "Saldo kurang Rp X".
     */
    suspend fun buy(productId: Long): PrepaidBuyResponse =
        api.post("prabayar/beli", buildJsonObject { put("product_id", productId) })
}

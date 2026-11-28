package id.pgt.pelanggan.ui.fup

import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.data.ApiException
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

object FupApi {
    private val api get() = PelangganApp.instance.api

    // GET /api/pelanggan/fup
    suspend fun fup(): FupResponse = api.get("fup")

    /**
     * POST /api/pelanggan/fup/topup {topup_id} — bayar dari saldo.
     * Saldo kurang → [ApiException] code 422 dengan pesan server "Saldo kurang Rp X".
     */
    suspend fun topup(topupId: Long): FupTopupResponse =
        api.post("fup/topup", buildJsonObject { put("topup_id", topupId) })
}

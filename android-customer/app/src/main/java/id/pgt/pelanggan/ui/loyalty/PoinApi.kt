package id.pgt.pelanggan.ui.loyalty

import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.data.ApiException
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

object PoinApi {
    private val api get() = PelangganApp.instance.api

    // GET /api/pelanggan/poin
    suspend fun poin(): PoinResponse = api.get("poin")

    /**
     * POST /api/pelanggan/poin/tukar {reward_id}.
     * Poin kurang → [ApiException] code 422 dengan pesan server "Poin kurang X".
     */
    suspend fun redeem(rewardId: Long): PoinRedeemResponse =
        api.post("poin/tukar", buildJsonObject { put("reward_id", rewardId) })
}

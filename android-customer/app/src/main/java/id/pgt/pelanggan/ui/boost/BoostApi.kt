package id.pgt.pelanggan.ui.boost

import id.pgt.pelanggan.PelangganApp

object BoostApi {
    private val api get() = PelangganApp.instance.api

    // GET /api/pelanggan/boosts
    suspend fun index(): BoostIndex = api.get("boosts")

    // GET /api/pelanggan/boosts/history?page=
    suspend fun history(page: Int = 1): BoostHistory = api.get("boosts/history", mapOf("page" to page))

    // POST /api/pelanggan/boosts/{id}/buy — 422 {success:false, message} bila gagal (saldo kurang, dst.)
    suspend fun buy(id: Long): BoostBuyResponse = api.post("boosts/$id/buy")
}

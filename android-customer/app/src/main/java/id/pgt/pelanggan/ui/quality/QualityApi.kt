package id.pgt.pelanggan.ui.quality

import id.pgt.pelanggan.PelangganApp

object QualityApi {
    private val api get() = PelangganApp.instance.api

    // GET /api/pelanggan/kualitas
    suspend fun quality(): QualityResponse = api.get("kualitas")
}

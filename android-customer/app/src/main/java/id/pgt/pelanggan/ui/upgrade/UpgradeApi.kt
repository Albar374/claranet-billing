package id.pgt.pelanggan.ui.upgrade

import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.data.DataResponse
import id.pgt.pelanggan.data.MessageResponse
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

object UpgradeApi {
    private val api get() = PelangganApp.instance.api

    // GET /api/pelanggan/ubah-paket → {success, data:{...}} (503 bila tabel fitur belum ada)
    suspend fun index(): UpgradeData = api.get<DataResponse<UpgradeData>>("ubah-paket").data

    // POST /api/pelanggan/ubah-paket {package_id, note?}
    suspend fun request(packageId: Long, note: String?): DataResponse<ChangeRequest> =
        api.post("ubah-paket", buildJsonObject {
            put("package_id", packageId)
            if (!note.isNullOrBlank()) put("note", note)
        })

    // POST /api/pelanggan/ubah-paket/{id}/batal
    suspend fun cancel(id: Long): MessageResponse = api.post("ubah-paket/$id/batal")

    // POST /api/pelanggan/cuti-berlangganan {months 1–12, start_date Y-m-d, reason?}
    suspend fun hold(months: Int, startDate: String, reason: String?): DataResponse<SubscriptionHold> =
        api.post("cuti-berlangganan", buildJsonObject {
            put("months", months)
            put("start_date", startDate)
            if (!reason.isNullOrBlank()) put("reason", reason)
        })

    // POST /api/pelanggan/cuti-berlangganan/{id}/batal
    suspend fun cancelHold(id: Long): MessageResponse = api.post("cuti-berlangganan/$id/batal")
}

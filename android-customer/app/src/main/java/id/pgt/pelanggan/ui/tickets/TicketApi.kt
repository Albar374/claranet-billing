package id.pgt.pelanggan.ui.tickets

import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.data.DataResponse
import id.pgt.pelanggan.data.MessageResponse
import id.pgt.pelanggan.data.PagedResponse
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

/** Endpoint tiket & survei kepuasan (docs/api-aplikasi-pelanggan.md §4, §12). */
object TicketApi {
    private val api get() = PelangganApp.instance.api

    /** GET tickets?status=open|closed&page= (10/hal). open = closed_at null. */
    suspend fun tickets(status: String?, page: Int = 1): PagedResponse<Ticket> =
        api.get("tickets", mapOf("status" to status, "page" to page))

    suspend fun ticket(id: Long): Ticket = api.get<DataResponse<Ticket>>("tickets/$id").data

    suspend fun complaintTypes(): List<ComplaintType> = api.get<DataResponse<List<ComplaintType>>>("complaint-types").data

    /** POST tickets — server hanya menerima JSON {title, description?, complaint_type_id?, priority?} (tanpa lampiran). */
    suspend fun create(title: String, description: String?, complaintTypeId: Long?): Ticket =
        api.post<CreateTicketResponse>("tickets", buildJsonObject {
            put("title", title)
            if (!description.isNullOrBlank()) put("description", description)
            if (complaintTypeId != null) put("complaint_type_id", complaintTypeId)
        }).data

    suspend fun addProgress(id: Long, message: String): MessageResponse =
        api.post("tickets/$id/progress", buildJsonObject { put("message", message) })

    // ── Survei ──────────────────────────────────────────────────────────────
    suspend fun pendingSurveys(): SurveyPendingResponse = api.get("csat/pending")

    /** CSAT: rating 1–5 + aspek opsional. NPS: nps_score 0–10. */
    suspend fun submitSurvey(survey: Survey, score: Int, aspects: Map<String, Int>, comment: String): MessageResponse =
        api.post("csat/${survey.id}", buildJsonObject {
            if (survey.isNps) put("nps_score", score) else {
                put("rating", score)
                aspects.forEach { (k, v) -> if (v > 0) put(k, v) }
            }
            if (comment.isNotBlank()) put("comment", comment.trim())
        })
}

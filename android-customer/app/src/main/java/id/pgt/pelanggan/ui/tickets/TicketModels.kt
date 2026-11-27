package id.pgt.pelanggan.ui.tickets

import id.pgt.pelanggan.data.FlexLong
import id.pgt.pelanggan.data.FlexString
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// Bentuk JSON: CustomerPortalApiController::formatTicket() dan CustomerAppApiController::fmtSurvey().

@Serializable
data class TicketTechnician(val id: Long = 0, val name: String = "")

/** Teknisi yang menangani + status kedatangan (sejak 1.3.0, opsional — server lama tidak mengirim). */
@Serializable
data class TechnicianVisit(
    val name: String? = null,
    /** "62..." */
    val phone: String? = null,
    /** assigned | on_the_way | arrived | working | done */
    val status: String = "assigned",
    @SerialName("eta_minutes") val etaMinutes: FlexLong? = null,
    @SerialName("on_the_way_at") val onTheWayAt: String? = null,
)

@Serializable
data class TicketProgress(
    val id: Long = 0,
    @SerialName("actor_name") val actorName: String? = null,
    /** customer / user (staf) / technician / system ... */
    @SerialName("actor_type") val actorType: String? = null,
    val message: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
) {
    val fromCustomer: Boolean get() = actorType.equals("customer", ignoreCase = true)
}

/** Tiket (daftar) — detail menambah description, technicians, progresses. */
@Serializable
data class Ticket(
    val id: Long,
    @SerialName("ticket_number") val ticketNumber: String? = null,
    val title: String? = null,
    /** open / in_progress / resolved / closed */
    val status: String = "",
    val priority: String? = null,
    @SerialName("complaint_type") val complaintType: String? = null,
    @SerialName("closed_at") val closedAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    val description: String? = null,
    val technicians: List<TicketTechnician> = emptyList(),
    val progresses: List<TicketProgress> = emptyList(),
    val technician: TechnicianVisit? = null,
) {
    val isClosed: Boolean get() = closedAt != null || status == "closed"
}

@Serializable
data class ComplaintType(val id: Long, val name: String = "")

@Serializable
data class CreateTicketResponse(val success: Boolean = true, val message: String? = null, val data: Ticket)

// ── Survei (CSAT / NPS) ─────────────────────────────────────────────────────
@Serializable
data class SurveyScale(val min: Int = 1, val max: Int = 5)

@Serializable
data class SurveyAspect(val key: String, val label: String = "")

@Serializable
data class Survey(
    val id: Long,
    /** csat | nps */
    val kind: String = "csat",
    @SerialName("ticket_id") val ticketId: FlexLong? = null,
    @SerialName("ticket_number") val ticketNumber: String? = null,
    @SerialName("ticket_type") val ticketType: String? = null,
    @SerialName("ticket_type_label") val ticketTypeLabel: FlexString? = null,
    val title: String? = null,
    val question: String? = null,
    val scale: SurveyScale = SurveyScale(),
    val aspects: List<SurveyAspect> = emptyList(),
    @SerialName("expires_at") val expiresAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
) {
    val isNps: Boolean get() = kind == "nps"
}

@Serializable
data class SurveyPendingResponse(val success: Boolean = true, val enabled: Boolean = false, val items: List<Survey> = emptyList())

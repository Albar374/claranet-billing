package id.pgt.staff.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// ── Jadwal shift (pola permanen + pengecualian tanggal) ─────────────────────
@Serializable
data class ScheduleShift(
    val id: Int,
    val name: String,
    @SerialName("start_time") val startTime: String,
    @SerialName("end_time") val endTime: String,
)

@Serializable
data class ScheduleDay(
    val date: String,
    val day: String,
    val off: Boolean = false,
    val source: String = "default",
    val note: String? = null,
    val shift: ScheduleShift? = null,
)

@Serializable
data class ScheduleInfo(
    @SerialName("day_off") val dayOff: Boolean = false,
    val source: String? = null,
    val note: String? = null,
    val upcoming: List<ScheduleDay> = emptyList(),
)

// ── HRIS: koreksi absensi, reimbursement, persetujuan, notifikasi ───────────
@Serializable
data class PersonRef(val id: Int, val name: String, val code: String? = null)

@Serializable
data class Correction(
    val id: Int,
    val number: String,
    val date: String,
    @SerialName("check_in_time") val checkIn: String? = null,
    @SerialName("check_out_time") val checkOut: String? = null,
    val reason: String? = null,
    val status: String,
    @SerialName("status_label") val statusLabel: String,
    @SerialName("reviewer_name") val reviewerName: String? = null,
    @SerialName("review_note") val reviewNote: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    @SerialName("has_attachment") val hasAttachment: Boolean = false,
    val employee: PersonRef? = null,
)

@Serializable
data class CorrectionList(val data: List<Correction> = emptyList())

@Serializable
data class ActionFlags(val approve: Boolean = false, val reject: Boolean = false, val transfer: Boolean = false)

@Serializable
data class Reimbursement(
    val id: Int,
    val number: String,
    val category: String,
    @SerialName("transaction_date") val transactionDate: String,
    val amount: Double,
    @SerialName("approved_amount") val approvedAmount: Double? = null,
    val description: String? = null,
    @SerialName("bank_name") val bankName: String? = null,
    @SerialName("account_number") val accountNumber: String? = null,
    @SerialName("account_holder") val accountHolder: String? = null,
    val status: String,
    @SerialName("status_label") val statusLabel: String,
    @SerialName("decision_note") val decisionNote: String? = null,
    @SerialName("coordinator_name") val coordinatorName: String? = null,
    @SerialName("finance_name") val financeName: String? = null,
    @SerialName("transferred_at") val transferredAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    @SerialName("has_attachment") val hasAttachment: Boolean = false,
    @SerialName("has_transfer_proof") val hasTransferProof: Boolean = false,
    val employee: PersonRef? = null,
    val can: ActionFlags? = null,
)

@Serializable
data class BankInfo(
    @SerialName("bank_name") val bankName: String? = null,
    @SerialName("account_number") val accountNumber: String? = null,
    @SerialName("account_holder") val accountHolder: String? = null,
)

@Serializable
data class ReimbursementList(
    val data: List<Reimbursement> = emptyList(),
    val categories: List<String> = emptyList(),
    @SerialName("last_bank") val lastBank: BankInfo? = null,
    @SerialName("skips_coordinator") val skipsCoordinator: Boolean = false,
)

@Serializable
data class Approvals(
    val corrections: List<Correction> = emptyList(),
    val reimbursements: List<Reimbursement> = emptyList(),
)

@Serializable
data class AppNotification(
    val id: Int,
    val type: String? = null,
    val title: String,
    val body: String? = null,
    val read: Boolean = false,
    @SerialName("created_at") val createdAt: String? = null,
    /** URL web terkait (mis. detail kasbon) — dipakai memilih layar tujuan. */
    val url: String? = null,
)

@Serializable
data class NotificationList(val unread: Int = 0, val data: List<AppNotification> = emptyList())

@Serializable
data class UnreadCount(val unread: Int = 0)

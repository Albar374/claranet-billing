package id.pgt.staff.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// ── HR × Finance v2 (docs/hr-finance-v2-contract.md §1, §6, §7, §10) ─────────
// Semua field bertoleransi (nullable/default) agar tambahan kecil dari server tidak memutus parsing.

// ── Kasbon (GET/POST /api/staff/kasbon) ─────────────────────────────────────

@Serializable
data class LoanRepayment(
    val date: String? = null,
    val amount: Double = 0.0,
    @SerialName("amount_display") val amountDisplay: String? = null,
    val source: String? = null,
    @SerialName("source_label") val sourceLabel: String? = null,
    @SerialName("period_label") val periodLabel: String? = null,
)

@Serializable
data class LoanItem(
    val id: Int,
    @SerialName("loan_number") val loanNumber: String? = null,
    val amount: Double = 0.0,
    @SerialName("amount_display") val amountDisplay: String? = null,
    @SerialName("approved_amount") val approvedAmount: Double? = null,
    val installments: Int = 0,
    @SerialName("installment_amount") val installmentAmount: Double = 0.0,
    @SerialName("installment_display") val installmentDisplay: String? = null,
    @SerialName("paid_amount") val paidAmount: Double = 0.0,
    val remaining: Double = 0.0,
    @SerialName("remaining_display") val remainingDisplay: String? = null,
    val status: String? = null,
    @SerialName("status_label") val statusLabel: String? = null,
    val purpose: String? = null,
    @SerialName("start_period") val startPeriod: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    @SerialName("disbursed_at") val disbursedAt: String? = null,
    /** Hanya di detail (GET /api/staff/kasbon/{id}). */
    val repayments: List<LoanRepayment> = emptyList(),
) {
    /** Pokok yang berlaku: disetujui, atau diajukan bila belum disetujui. */
    val principal: Double get() = approvedAmount ?: amount
}

@Serializable
data class LoanSummary(
    val outstanding: Double = 0.0,
    @SerialName("outstanding_display") val outstandingDisplay: String? = null,
    @SerialName("can_apply") val canApply: Boolean = true,
    /** 0 = tanpa batas. */
    @SerialName("max_amount") val maxAmount: Double = 0.0,
    @SerialName("max_installments") val maxInstallments: Int = 12,
)

@Serializable
data class LoanList(val data: List<LoanItem> = emptyList(), val summary: LoanSummary = LoanSummary())

// ── Saldo cuti tahunan (GET /api/staff/cuti/saldo) ──────────────────────────

@Serializable
data class LeaveBalance(
    val year: Int? = null,
    val quota: Double = 0.0,
    @SerialName("carried_over") val carriedOver: Double = 0.0,
    val adjustment: Double = 0.0,
    val entitlement: Double = 0.0,
    val used: Double = 0.0,
    val pending: Double = 0.0,
    val remaining: Double = 0.0,
)

// ── Data kepegawaian (GET /api/staff/kepegawaian) ───────────────────────────

@Serializable
data class EmploymentEmployee(
    val name: String? = null,
    val code: String? = null,
    val title: String? = null,
    val department: String? = null,
    val position: String? = null,
    @SerialName("employment_status") val employmentStatus: String? = null,
    @SerialName("joined_at") val joinedAt: String? = null,
    @SerialName("tenure_label") val tenureLabel: String? = null,
    val nik: String? = null,
    val npwp: String? = null,
    val bank: PayslipBank? = null,
)

@Serializable
data class EmploymentContract(
    val type: String? = null,
    @SerialName("type_label") val typeLabel: String? = null,
    val number: String? = null,
    @SerialName("start_date") val startDate: String? = null,
    @SerialName("end_date") val endDate: String? = null,
    @SerialName("days_left") val daysLeft: Double? = null,
)

@Serializable
data class EmploymentDocument(
    val id: Int,
    val type: String? = null,
    @SerialName("type_label") val typeLabel: String? = null,
    val number: String? = null,
    @SerialName("expires_at") val expiresAt: String? = null,
    @SerialName("has_file") val hasFile: Boolean = false,
    @SerialName("download_path") val downloadPath: String? = null,
)

@Serializable
data class Employment(
    val employee: EmploymentEmployee? = null,
    val contract: EmploymentContract? = null,
    val documents: List<EmploymentDocument> = emptyList(),
)

// ── Bukti potong PPh21 1721-A1 (GET /api/staff/gaji/a1) ─────────────────────

@Serializable
data class TaxSlipA1(
    val year: Int,
    @SerialName("pph_dipotong") val pphDipotong: Double = 0.0,
    @SerialName("pph_display") val pphDisplay: String? = null,
    @SerialName("pdf_path") val pdfPath: String? = null,
)

@Serializable
data class TaxSlipA1List(val data: List<TaxSlipA1> = emptyList())

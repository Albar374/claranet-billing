package id.pgt.staff.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// ── Slip gaji (GET /api/staff/gaji, /api/staff/gaji/{id}) ───────────────────
// Semua field bertoleransi (nullable/default) agar tambahan kecil dari server tidak memutus parsing.

/** Baris daftar slip gaji (hanya APPROVED/PAID; terbaru dulu). */
@Serializable
data class PayslipSummary(
    val id: Int,
    val period: String? = null,
    @SerialName("period_label") val periodLabel: String? = null,
    val status: String? = null,
    @SerialName("status_label") val statusLabel: String? = null,
    val net: Double? = null,
    @SerialName("net_display") val netDisplay: String? = null,
    @SerialName("paid_at") val paidAt: String? = null,
)

@Serializable
data class PayslipList(val data: List<PayslipSummary> = emptyList())

@Serializable
data class PayslipEmployee(
    val name: String? = null,
    val code: String? = null,
    val title: String? = null,
    val department: String? = null,
)

/** Ringkasan kehadiran periode (angka bisa pecahan, mis. lembur jam). */
@Serializable
data class PayslipAttendance(
    @SerialName("scheduled_days") val scheduledDays: Double = 0.0,
    @SerialName("present_days") val presentDays: Double = 0.0,
    @SerialName("late_count") val lateCount: Double = 0.0,
    @SerialName("late_minutes") val lateMinutes: Double = 0.0,
    @SerialName("early_leave_count") val earlyLeaveCount: Double = 0.0,
    @SerialName("paid_leave_days") val paidLeaveDays: Double = 0.0,
    @SerialName("unpaid_leave_days") val unpaidLeaveDays: Double = 0.0,
    @SerialName("absent_days") val absentDays: Double = 0.0,
    @SerialName("overtime_hours") val overtimeHours: Double = 0.0,
)

@Serializable
data class PayslipLine(
    val code: String? = null,
    val label: String = "-",
    val amount: Double = 0.0,
    val display: String? = null,
)

@Serializable
data class PayslipBank(
    val name: String? = null,
    @SerialName("account_number") val accountNumber: String? = null,
    @SerialName("account_holder") val accountHolder: String? = null,
)

@Serializable
data class PayslipDetail(
    val id: Int,
    @SerialName("slip_number") val slipNumber: String? = null,
    val period: String? = null,
    @SerialName("period_label") val periodLabel: String? = null,
    val status: String? = null,
    @SerialName("status_label") val statusLabel: String? = null,
    val employee: PayslipEmployee? = null,
    val attendance: PayslipAttendance? = null,
    val earnings: List<PayslipLine> = emptyList(),
    val deductions: List<PayslipLine> = emptyList(),
    val gross: Double? = null,
    @SerialName("gross_display") val grossDisplay: String? = null,
    @SerialName("total_deductions") val totalDeductions: Double? = null,
    @SerialName("total_deductions_display") val totalDeductionsDisplay: String? = null,
    val net: Double? = null,
    @SerialName("net_display") val netDisplay: String? = null,
    val bank: PayslipBank? = null,
    @SerialName("paid_at") val paidAt: String? = null,
    @SerialName("pdf_path") val pdfPath: String? = null,
)

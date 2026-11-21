package id.pgt.staff.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// ── Akun ────────────────────────────────────────────────────────────────────
@Serializable
data class StaffUser(
    val id: Int,
    val name: String,
    val username: String? = null,
    val email: String? = null,
    val phone: String? = null,
    val roles: List<String> = emptyList(),
    val avatar: String? = null,
    @SerialName("employee_code") val employeeCode: String? = null,
    val title: String? = null,
)

@Serializable
data class Features(
    val teknisi: Boolean = false,
    val absensi: Boolean = false,
    val hr: Boolean = false,
    /** Koordinator / HR / Finance: kotak persetujuan koreksi & reimbursement. */
    val approval: Boolean = false,
    /** Akun punya menu billing web (sesuai role) → tab Menu. */
    val menu: Boolean = false,
    /** Akun punya profil karyawan → menu & kartu Slip Gaji. */
    val payslip: Boolean = false,
    /** Karyawan: pengajuan & riwayat kasbon. */
    val kasbon: Boolean = false,
    /** Karyawan: saldo cuti tahunan (kartu di pengajuan izin + baris Akun). */
    @SerialName("leave_balance") val leaveBalance: Boolean = false,
    /** Karyawan: data kepegawaian (profil, kontrak, dokumen). */
    val employment: Boolean = false,
    /** Punya salah satu permission CCTV & fitur CCTV aktif di server → layar CCTV. */
    val cctv: Boolean = false,
)

@Serializable
data class HrAccess(
    val leaves: Boolean = false,
    @SerialName("leaves_edit") val leavesEdit: Boolean = false,
    val employees: Boolean = false,
    val records: Boolean = false,
)

@Serializable
data class Me(
    val token: String? = null,
    val user: StaffUser,
    val features: Features,
    val hr: HrAccess? = null,
)

// ── Absensi ─────────────────────────────────────────────────────────────────
@Serializable
data class Shift(
    val id: Int,
    val name: String,
    val type: String? = null,
    @SerialName("start_time") val startTime: String,
    @SerialName("end_time") val endTime: String,
    @SerialName("grace_period_minutes") val grace: Int = 0,
)

@Serializable
data class Office(
    val id: Int,
    val name: String,
    val address: String? = null,
    val latitude: Double,
    val longitude: Double,
    @SerialName("radius_meters") val radius: Int,
)

@Serializable
data class Employee(
    val id: Int,
    val name: String,
    val code: String? = null,
    val title: String? = null,
    val shift: Shift? = null,
    val office: Office? = null,
    @SerialName("face_enrolled") val faceEnrolled: Boolean = false,
    @SerialName("can_self_enroll") val canSelfEnroll: Boolean = false,
)

@Serializable
data class AttendanceRecord(
    val id: Int,
    val type: String,
    @SerialName("type_label") val typeLabel: String,
    val status: String,
    @SerialName("status_label") val statusLabel: String,
    val time: String,
    val date: String,
    val office: String? = null,
    val shift: String? = null,
    val distance: Double = 0.0,
    val confidence: Double = 0.0,
    val latitude: Double = 0.0,
    val longitude: Double = 0.0,
    // Hanya di feed HR.
    val name: String? = null,
    val code: String? = null,
)

@Serializable
data class Today(
    @SerialName("check_in") val checkIn: AttendanceRecord? = null,
    @SerialName("check_out") val checkOut: AttendanceRecord? = null,
    @SerialName("next_type") val nextType: String? = null,
)

@Serializable
data class MonthStats(val present: Int = 0, val late: Int = 0, val early: Int = 0, val leave: Int = 0)

@Serializable
data class LeaveCounts(val pending: Int = 0, val approved: Int = 0, val rejected: Int = 0)

@Serializable
data class AbsenConfig(
    @SerialName("descriptor_model") val descriptorModel: String = "face-api-js-v1",
    @SerialName("enroll_samples") val enrollSamples: Int = 3,
    @SerialName("liveness_min") val livenessMin: Double = 0.7,
    @SerialName("gps_max_age") val gpsMaxAge: Int = 90,
    @SerialName("gps_max_accuracy") val gpsMaxAccuracy: Int = 300,
)

@Serializable
data class AbsenSummary(
    val employee: Employee,
    val today: Today,
    val month: MonthStats,
    val leaves: LeaveCounts,
    val shifts: List<Shift> = emptyList(),
    val recent: List<AttendanceRecord> = emptyList(),
    val config: AbsenConfig = AbsenConfig(),
    val schedule: ScheduleInfo? = null,
)

@Serializable
data class ScanResult(val message: String, val record: AttendanceRecord)

@Serializable
data class HistoryDay(
    val date: String,
    @SerialName("check_in") val checkIn: AttendanceRecord? = null,
    @SerialName("check_out") val checkOut: AttendanceRecord? = null,
)

@Serializable
data class History(val month: String, val label: String, val stats: MonthStats, val days: List<HistoryDay>)

@Serializable
data class LeaveType(val key: String, val label: String)

@Serializable
data class LeaveEmployee(val id: Int, val name: String, val code: String? = null)

@Serializable
data class Leave(
    val id: Int,
    val type: String,
    @SerialName("type_label") val typeLabel: String,
    val status: String,
    @SerialName("status_label") val statusLabel: String,
    val reason: String? = null,
    @SerialName("date_start") val dateStart: String? = null,
    @SerialName("date_end") val dateEnd: String? = null,
    @SerialName("total_days") val totalDays: Int = 1,
    @SerialName("request_hours") val requestHours: Double? = null,
    @SerialName("request_amount") val requestAmount: Double? = null,
    val notes: String? = null,
    @SerialName("rejection_reason") val rejectionReason: String? = null,
    @SerialName("reviewed_by") val reviewedBy: String? = null,
    @SerialName("requested_at") val requestedAt: String? = null,
    @SerialName("has_attachment") val hasAttachment: Boolean = false,
    val employee: LeaveEmployee? = null,
)

@Serializable
data class LeavePage(
    val data: List<Leave>,
    val page: Int = 1,
    @SerialName("last_page") val lastPage: Int = 1,
    val total: Int = 0,
    @SerialName("can_review") val canReview: Boolean = false,
)

// ── HR ──────────────────────────────────────────────────────────────────────
@Serializable
data class TodaySummary(
    val total: Int = 0,
    val present: Int = 0,
    val late: Int = 0,
    @SerialName("on_leave") val onLeave: Int = 0,
    @SerialName("checked_out") val checkedOut: Int = 0,
    val absent: Int = 0,
)

@Serializable
data class NotYetEmployee(
    val id: Int,
    val name: String,
    val code: String? = null,
    val title: String? = null,
    val phone: String? = null,
    val shift: String? = null,
    @SerialName("shift_start") val shiftStart: String? = null,
)

@Serializable
data class HrSummary(
    val date: String,
    val summary: TodaySummary,
    @SerialName("pending_leaves") val pendingLeaves: Int = 0,
    @SerialName("not_yet") val notYet: List<NotYetEmployee> = emptyList(),
    val live: List<AttendanceRecord> = emptyList(),
)

@Serializable
data class HrRecords(val date: String, val data: List<AttendanceRecord>)

@Serializable
data class HrEmployee(
    val id: Int,
    val name: String,
    val code: String? = null,
    val title: String? = null,
    val phone: String? = null,
    val role: String? = null,
    val shift: String? = null,
    val office: String? = null,
    @SerialName("face_enrolled") val faceEnrolled: Boolean = false,
    @SerialName("check_in") val checkIn: String? = null,
    @SerialName("check_in_status") val checkInStatus: String? = null,
    @SerialName("check_out") val checkOut: String? = null,
)

@Serializable
data class HrEmployees(val data: List<HrEmployee>)

// ── Teknisi ─────────────────────────────────────────────────────────────────
@Serializable
data class TeknisiStats(
    @SerialName("open_tickets") val openTickets: Int = 0,
    @SerialName("closed_tickets") val closedTickets: Int = 0,
    @SerialName("pending_requests") val pendingRequests: Int = 0,
    @SerialName("items_holding") val itemsHolding: Int = 0,
    @SerialName("total_points") val totalPoints: Int = 0,
)

@Serializable
data class TicketSummary(
    val id: Int,
    @SerialName("ticket_number") val number: String? = null,
    val type: String? = null,
    val status: String? = null,
    val title: String? = null,
    val priority: String? = null,
    @SerialName("closed_at") val closedAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    @SerialName("customer_name") val customerName: String? = null,
    @SerialName("customer_id") val customerId: String? = null,
    @SerialName("complaint_type") val complaintType: String? = null,
)

@Serializable
data class PointEntry(
    val id: Int,
    @SerialName("ticket_type") val ticketType: String? = null,
    val points: Int = 0,
    val description: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class TeknisiDashboard(
    val stats: TeknisiStats,
    val recentTickets: List<TicketSummary> = emptyList(),
    val recentPoints: List<PointEntry> = emptyList(),
)

@Serializable
data class PageMeta(
    @SerialName("current_page") val currentPage: Int = 1,
    @SerialName("last_page") val lastPage: Int = 1,
    val total: Int = 0,
)

@Serializable
data class TicketPage(val data: List<TicketSummary>, val meta: PageMeta = PageMeta())

@Serializable
data class TicketCustomer(
    val id: Int,
    val name: String? = null,
    @SerialName("customer_id") val customerId: String? = null,
    val address: String? = null,
    val whatsapp: String? = null,
    val phone: String? = null,
    val `package`: String? = null,
)

@Serializable
data class NamedRef(val id: Int, val name: String? = null, val points: Int? = null)

@Serializable
data class TicketProgress(
    val id: Int,
    @SerialName("actor_type") val actorType: String? = null,
    @SerialName("actor_name") val actorName: String? = null,
    val message: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class TicketDetail(
    val id: Int,
    @SerialName("ticket_number") val number: String? = null,
    val type: String? = null,
    val status: String? = null,
    val title: String? = null,
    val description: String? = null,
    val priority: String? = null,
    @SerialName("closed_at") val closedAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    val customer: TicketCustomer? = null,
    @SerialName("complaint_type") val complaintType: String? = null,
    @SerialName("repair_types") val repairTypes: List<NamedRef> = emptyList(),
    val technicians: List<NamedRef> = emptyList(),
    val progresses: List<TicketProgress> = emptyList(),
    val photos: Map<String, String> = emptyMap(),
    @SerialName("can_close") val canClose: Boolean = false,
)

@Serializable
data class InventoryItem(
    val id: Int,
    val name: String,
    val code: String? = null,
    val unit: String? = null,
    val category: String? = null,
)

@Serializable
data class Holding(val id: Int, val qty: Int, val item: InventoryItem)

@Serializable
data class HoldingPage(val data: List<Holding>, val meta: PageMeta = PageMeta())

@Serializable
data class ItemRequest(
    val id: Int,
    @SerialName("reference_number") val reference: String? = null,
    val status: String? = null,
    @SerialName("item_name") val itemName: String? = null,
    val quantity: Int = 0,
    val note: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class TeknisiProfile(val stats: TeknisiStats = TeknisiStats(), val pointLogs: List<PointEntry> = emptyList())

@Serializable
data class Message(val message: String = "")

// ── Menu billing web (GET /api/staff/menu) ─────────────────────────────────
/** Isi sidebar web milik user (disaring role di server, sama persis dengan web). */
@Serializable
data class WebMenu(
    /** admin | teknisi | gudang | sales | reseller */
    val layout: String = "admin",
    /** Path beranda web user (mis. "/", "/teknisi"). */
    val home: String = "/",
    val sections: List<MenuSection> = emptyList(),
)

@Serializable
data class MenuSection(
    val key: String,
    val label: String,
    /** Nama ikon Font Awesome dari web, mis. "fa-users". */
    val icon: String = "",
    val items: List<MenuItem> = emptyList(),
)

/** Item menu: punya [path] (halaman web) ATAU [children] (sub-grup). */
@Serializable
data class MenuItem(
    val key: String,
    val label: String,
    val icon: String = "",
    /** Nama route Laravel, mis. "absen.dashboard" — dipakai untuk memetakan ke layar native. */
    val route: String? = null,
    /** Path relatif web, mis. "/customers?from=kemitraan". */
    val path: String? = null,
    /** Kunci modul native (engine layar daftar/detail/form); null = buka WebView. */
    val native: String? = null,
    /** Kunci halaman native (AppPage: dashboard/grafik/peta/konsol) → PageScreen. */
    @SerialName("native_page") val nativePage: String? = null,
    /** Layar bawaan aplikasi, mis. "absen" → tab/layar Absensi. */
    @SerialName("native_screen") val nativeScreen: String? = null,
    val children: List<MenuItem> = emptyList(),
)

@Serializable
data class WebSession(val path: String, val url: String? = null, @SerialName("expires_in") val expiresIn: Int = 120)

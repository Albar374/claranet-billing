package id.pgt.pelanggan.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// Model inti. Bentuk JSON mengikuti billing/app/Http/Controllers/Api/CustomerPortalApiController.php.
// Model milik fitur lain (tagihan detail, tiket detail, perangkat, dst.) ditaruh di paket fiturnya.

/** Balasan generik `{success, message}`. */
@Serializable
data class MessageResponse(val success: Boolean = true, val message: String? = null)

/** Balasan generik `{success, data: T}`. */
@Serializable
data class DataResponse<T>(val success: Boolean = true, val message: String? = null, val data: T)

/** Meta paginasi Laravel (`meta` di invoices/tickets/notifications). */
@Serializable
data class PageMeta(
    @SerialName("current_page") val currentPage: Int = 1,
    @SerialName("last_page") val lastPage: Int = 1,
    val total: Int = 0,
    @SerialName("per_page") val perPage: Int = 0,
)

@Serializable
data class PagedResponse<T>(val success: Boolean = true, val data: List<T> = emptyList(), val meta: PageMeta = PageMeta())

// ── Pelanggan ───────────────────────────────────────────────────────────────
@Serializable
data class Zone(val id: Long = 0, val name: String = "")

@Serializable
data class PackageInfo(
    val id: Long = 0,
    val name: String = "",
    val price: Money = 0.0,
    val speed: FlexString? = null,
)

/** formatCustomer() di server. */
@Serializable
data class Customer(
    val id: Long,
    @SerialName("customer_id") val customerId: FlexString? = null,
    val name: String = "",
    val email: String? = null,
    val phone: String? = null,
    val whatsapp: String? = null,
    val address: String? = null,
    /** active / isolir / suspended / inactive / ... */
    val status: String? = null,
    @SerialName("join_date") val joinDate: String? = null,
    @SerialName("billing_date") val billingDate: FlexString? = null,
    val zone: Zone? = null,
    @SerialName("package") val pkg: PackageInfo? = null,
    val points: FlexLong = 0,
)

/** Akun lain dengan nomor WA yang sama (bisa lintas perusahaan; company 1 = A, 2 = B). */
@Serializable
data class LinkedAccount(
    val id: Long,
    @SerialName("customer_id") val customerId: FlexString? = null,
    val name: String = "",
    val company: Int? = null,
)

// ── Auth ────────────────────────────────────────────────────────────────────
/** POST request-otp → nomor dinormalisasi (62xxx) yang harus dikirim ulang ke verify-otp. */
@Serializable
data class OtpRequestResponse(val success: Boolean = true, val message: String? = null, val phone: String? = null)

/** POST verify-otp / login / switch-account. */
@Serializable
data class AuthResponse(
    val success: Boolean = true,
    val message: String? = null,
    val token: String,
    /** "a" / "b"; tidak ada di switch-account. */
    val company: String? = null,
    val customer: Customer,
    @SerialName("linked_accounts") val linkedAccounts: List<LinkedAccount> = emptyList(),
)

// ── Beranda ─────────────────────────────────────────────────────────────────
@Serializable
data class DashboardStats(val unpaid: Int = 0, val paid: Int = 0, val tickets: Int = 0)

/** formatInvoice() ringkas (tanpa notes). */
@Serializable
data class InvoiceSummary(
    val id: Long,
    @SerialName("invoice_number") val invoiceNumber: String? = null,
    /** unpaid / overdue / paid / cancelled / ... */
    val status: String = "",
    @SerialName("period_start") val periodStart: String? = null,
    @SerialName("period_end") val periodEnd: String? = null,
    @SerialName("due_date") val dueDate: String? = null,
    @SerialName("total_amount") val totalAmount: Money = 0.0,
    @SerialName("paid_amount") val paidAmount: Money = 0.0,
    @SerialName("paid_at") val paidAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
) {
    val isUnpaid: Boolean get() = status == "unpaid" || status == "overdue"
}

/** formatTicket() ringkas. */
@Serializable
data class TicketSummary(
    val id: Long,
    @SerialName("ticket_number") val ticketNumber: String? = null,
    val title: String? = null,
    val status: String = "",
    val priority: String? = null,
    @SerialName("complaint_type") val complaintType: String? = null,
    @SerialName("closed_at") val closedAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class Dashboard(
    val customer: Customer,
    val stats: DashboardStats = DashboardStats(),
    @SerialName("active_tickets") val activeTickets: List<TicketSummary> = emptyList(),
    @SerialName("recent_invoices") val recentInvoices: List<InvoiceSummary> = emptyList(),
)

// ── Info publik ─────────────────────────────────────────────────────────────
@Serializable
data class Slide(
    val id: Long,
    val title: String? = null,
    val subtitle: String? = null,
    @SerialName("button_text") val buttonText: String? = null,
    @SerialName("button_url") val buttonUrl: String? = null,
    @SerialName("image_url") val imageUrl: String? = null,
    @SerialName("bg_color") val bgColor: String? = null,
)

@Serializable
data class Announcement(
    val id: Long,
    val title: String = "",
    val body: String? = null,
    val type: String? = null,
    @SerialName("image_url") val imageUrl: String? = null,
    @SerialName("published_at") val publishedAt: String? = null,
)

@Serializable
data class Contact(
    @SerialName("company_name") val companyName: String? = null,
    @SerialName("cs_name") val csName: String? = null,
    @SerialName("cs_whatsapp") val csWhatsapp: String? = null,
    @SerialName("cs_phone") val csPhone: String? = null,
    @SerialName("payment_name") val paymentName: String? = null,
    @SerialName("payment_whatsapp") val paymentWhatsapp: String? = null,
    @SerialName("payment_phone") val paymentPhone: String? = null,
    val email: String? = null,
    val address: String? = null,
    val hours: String? = null,
)

/** GET app-version (publik). */
@Serializable
data class AppVersionInfo(
    @SerialName("latest_version") val latestVersion: String = "",
    @SerialName("latest_version_code") val latestVersionCode: Int = 0,
    @SerialName("min_version_code") val minVersionCode: Int = 0,
    @SerialName("apk_url") val apkUrl: String = "",
    @SerialName("release_notes") val releaseNotes: String = "",
    @SerialName("force_update") val forceUpdate: Boolean = false,
)

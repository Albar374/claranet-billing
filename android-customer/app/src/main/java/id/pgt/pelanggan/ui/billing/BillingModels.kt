package id.pgt.pelanggan.ui.billing

import id.pgt.pelanggan.data.FlexLong
import id.pgt.pelanggan.data.FlexString
import id.pgt.pelanggan.data.Money
import id.pgt.pelanggan.data.PageMeta
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// Bentuk JSON mengikuti billing/app/Http/Controllers/Api/CustomerPortalApiController.php (formatInvoice,
// initiatePayment, checkPaymentStatus, syncDokuStatus, queryQris) dan CustomerAppApiController.php (saldo, app-config).

/** formatInvoice(). `notes` hanya ada di detail. */
@Serializable
data class Invoice(
    val id: Long,
    @SerialName("invoice_number") val number: String? = null,
    /** unpaid | overdue | partial | paid | cancelled */
    val status: String = "",
    @SerialName("period_start") val periodStart: String? = null,
    @SerialName("period_end") val periodEnd: String? = null,
    @SerialName("due_date") val dueDate: String? = null,
    val subtotal: Money = 0.0,
    @SerialName("tax_percent") val taxPercent: Money = 0.0,
    @SerialName("tax_amount") val taxAmount: Money = 0.0,
    @SerialName("discount_amount") val discountAmount: Money = 0.0,
    @SerialName("admin_fee") val adminFee: Money = 0.0,
    @SerialName("total_amount") val total: Money = 0.0,
    @SerialName("paid_amount") val paidAmount: Money = 0.0,
    @SerialName("paid_at") val paidAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    @SerialName("payment_method") val paymentMethod: String? = null,
    @SerialName("payment_gateway") val paymentGateway: String? = null,
    @SerialName("gateway_payment_url") val gatewayPaymentUrl: String? = null,
    @SerialName("gateway_va_number") val gatewayVaNumber: FlexString? = null,
    val notes: String? = null,
) {
    /** Status yang masih bisa dibayar (sama dengan filter initiatePayment di server). */
    val isPayable: Boolean get() = status in setOf("unpaid", "overdue", "partial")
    val remaining: Double get() = (total - paidAmount).coerceAtLeast(0.0)
}

@Serializable
data class InvoicePage(val success: Boolean = true, val data: List<Invoice> = emptyList(), val meta: PageMeta = PageMeta())

/**
 * Balasan POST invoices/{id}/pay. [method]:
 * - `checkout` / `va` / `qris_checkout` → buka [paymentUrl] di browser.
 * - `qris_snap` → tampilkan QR dari [qrContent], poll qris-status dengan [partnerReferenceNo] + [referenceNo].
 */
@Serializable
data class PayResponse(
    val success: Boolean = true,
    val message: String? = null,
    val method: String = "",
    @SerialName("payment_url") val paymentUrl: String? = null,
    @SerialName("bank_code") val bankCode: String? = null,
    val amount: Money = 0.0,
    @SerialName("qr_content") val qrContent: String? = null,
    @SerialName("reference_no") val referenceNo: FlexString? = null,
    @SerialName("partner_reference_no") val partnerReferenceNo: FlexString? = null,
    /** ISO-8601 dengan offset, mis. 2026-11-23T10:30:00+07:00 (15 menit). */
    @SerialName("validity_period") val validityPeriod: String? = null,
)

/** GET invoices/{id}/payment-status, POST doku-sync, POST qris-status (field yang dipakai saja). */
@Serializable
data class PayStatus(val success: Boolean = true, val paid: Boolean = false, val status: String? = null, val message: String? = null)

// ── Saldo ───────────────────────────────────────────────────────────────────
@Serializable
data class WalletTx(
    val id: Long,
    val type: String = "",
    val label: String? = null,
    val amount: Money = 0.0,
    /** in | out */
    val direction: String = "in",
    val description: String? = null,
    val reference: String? = null,
    @SerialName("invoice_id") val invoiceId: Long? = null,
    @SerialName("balance_after") val balanceAfter: Money = 0.0,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class PendingTopup(
    val id: Long,
    @SerialName("order_id") val orderId: String? = null,
    val amount: Money = 0.0,
    @SerialName("payment_url") val paymentUrl: String? = null,
    @SerialName("expires_at") val expiresAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class TopupInfo(
    val online: Boolean = false,
    val gateway: String? = null,
    val min: FlexLong = 10000,
    val max: FlexLong = 5000000,
    val presets: List<FlexLong> = emptyList(),
    val methods: List<String> = emptyList(),
    val instructions: String? = null,
    val pending: List<PendingTopup> = emptyList(),
)

@Serializable
data class WalletResponse(
    val success: Boolean = true,
    val enabled: Boolean = false,
    val balance: Money = 0.0,
    @SerialName("auto_pay") val autoPay: Boolean = false,
    val transactions: List<WalletTx> = emptyList(),
    val meta: PageMeta = PageMeta(),
    val topup: TopupInfo? = null,
)

@Serializable
data class TopupResponse(
    val success: Boolean = true,
    val message: String? = null,
    @SerialName("order_id") val orderId: String? = null,
    val amount: Money = 0.0,
    @SerialName("payment_url") val paymentUrl: String? = null,
    @SerialName("expires_at") val expiresAt: String? = null,
)

@Serializable
data class WalletPayResponse(val success: Boolean = true, val message: String? = null, val paid: Boolean = false, val balance: Money = 0.0)

// ── Bayar otomatis (GET/POST saldo/auto-bayar) ──────────────────────────────
/** Tagihan berikut; [number]/[id] null bila masih estimasi (belum terbit). */
@Serializable
data class AutoPayNextInvoice(
    val id: Long? = null,
    val number: String? = null,
    val amount: Money = 0.0,
    @SerialName("due_date") val dueDate: String? = null,
)

@Serializable
data class AutoPayHistory(
    @SerialName("invoice_number") val invoiceNumber: String? = null,
    val amount: Money = 0.0,
    @SerialName("paid_at") val paidAt: String? = null,
)

/** GET saldo/auto-bayar. [enabled] = fitur aktif di server; [autoPay] = pilihan pelanggan. */
@Serializable
data class AutoPayInfo(
    val success: Boolean = true,
    val enabled: Boolean = false,
    @SerialName("auto_pay") val autoPay: Boolean = false,
    val balance: Money = 0.0,
    @SerialName("next_invoice") val nextInvoice: AutoPayNextInvoice? = null,
    /** Kekurangan saldo untuk tagihan berikut; 0 = cukup. */
    val shortfall: Money = 0.0,
    @SerialName("pay_day_info") val payDayInfo: String? = null,
    val history: List<AutoPayHistory> = emptyList(),
)

/** POST saldo/auto-bayar. `summary` diabaikan — layar memuat ulang GET setelah berhasil. */
@Serializable
data class AutoPayToggleResponse(
    val success: Boolean = true,
    val message: String? = null,
    @SerialName("auto_pay") val autoPay: Boolean = false,
)

// ── App config (bagian yang dipakai layar tagihan) ──────────────────────────
@Serializable
data class BillingFeatures(
    val wallet: Boolean = false,
    @SerialName("wallet_topup") val walletTopup: Boolean = false,
    @SerialName("online_payment") val onlinePayment: Boolean = true,
    /** Transfer bank manual dengan kode unik di detail tagihan (sejak 1.4.0). */
    @SerialName("bank_transfer") val bankTransfer: Boolean = false,
)

@Serializable
data class PaymentGateway(
    val code: String = "",
    val name: String? = null,
    val methods: List<String> = emptyList(),
    val banks: List<String> = emptyList(),
)

@Serializable
data class BillingAppConfig(
    val features: BillingFeatures = BillingFeatures(),
    @SerialName("payment_gateways") val paymentGateways: List<PaymentGateway> = emptyList(),
)

// ── Transfer bank dengan kode unik (sejak 1.4.0, docs §23) ─────────────────
@Serializable
data class BankAccount(
    val bank: String? = null,
    val number: FlexString? = null,
    val name: String? = null,
)

@Serializable
data class BankTransferInfo(
    val success: Boolean = true,
    val enabled: Boolean = false,
    @SerialName("invoice_id") val invoiceId: FlexLong? = null,
    /** Nominal transfer PERSIS (sisa tagihan + kode unik). */
    val amount: Money = 0.0,
    @SerialName("unique_code") val uniqueCode: FlexLong = 0,
    val accounts: List<BankAccount> = emptyList(),
    @SerialName("expires_at") val expiresAt: String? = null,
    val note: String? = null,
)

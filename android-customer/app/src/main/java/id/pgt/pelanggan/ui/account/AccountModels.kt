package id.pgt.pelanggan.ui.account

import id.pgt.pelanggan.data.FlexLong
import id.pgt.pelanggan.data.Money
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// Bentuk JSON: CustomerAppApiController (appConfig / contract / promo).

/** Saklar menu (app-config.features). Default false: menu tersembunyi bila server lama tak mengirimnya. */
@Serializable
data class AppFeatures(
    val boost: Boolean = false,
    val upgrade: Boolean = false,
    val downgrade: Boolean = false,
    val cuti: Boolean = false,
    val wallet: Boolean = false,
    @SerialName("wallet_topup") val walletTopup: Boolean = false,
    val contract: Boolean = false,
    val promo: Boolean = false,
    val csat: Boolean = false,
    val incidents: Boolean = false,
    @SerialName("device_remote") val deviceRemote: Boolean = false,
    @SerialName("online_payment") val onlinePayment: Boolean = false,
    /** Chat CS di aplikasi (sejak 1.2.0). */
    val chat: Boolean = false,
    /** Kartu & layar Kualitas Koneksi (sejak 1.3.0). */
    val quality: Boolean = false,
    /** Paket prabayar — true hanya bila fitur aktif DAN pelanggan prabayar (sejak 1.3.0). */
    val prepaid: Boolean = false,
    /** Kuota (FUP) & Night Boost — true bila fitur aktif DAN paket punya aturan FUP/malam (sejak 1.4.0). */
    val fup: Boolean = false,
    /** Poin Loyalitas (sejak 1.4.0). */
    val loyalty: Boolean = false,
    /** Transfer bank dengan kode unik di detail tagihan (sejak 1.4.0). */
    @SerialName("bank_transfer") val bankTransfer: Boolean = false,
)

@Serializable
data class AppCompany(
    val code: String? = null,
    val name: String? = null,
    @SerialName("logo_url") val logoUrl: String? = null,
    @SerialName("cs_whatsapp") val csWhatsapp: String? = null,
    @SerialName("cs_phone") val csPhone: String? = null,
)

@Serializable
data class AppConfig(
    val success: Boolean = true,
    val features: AppFeatures = AppFeatures(),
    @SerialName("signup_url") val signupUrl: String? = null,
    @SerialName("status_page_url") val statusPageUrl: String? = null,
    val company: AppCompany? = null,
)

// ── Kontrak ─────────────────────────────────────────────────────────────────
@Serializable
data class Contract(
    val number: String? = null,
    /** draft / sent / signed */
    val status: String = "",
    @SerialName("status_label") val statusLabel: String? = null,
    val signed: Boolean = false,
    @SerialName("signer_name") val signerName: String? = null,
    @SerialName("signed_at") val signedAt: String? = null,
    @SerialName("sent_at") val sentAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    @SerialName("sign_url") val signUrl: String? = null,
    @SerialName("pdf_url") val pdfUrl: String? = null,
)

@Serializable
data class ContractResponse(val success: Boolean = true, val enabled: Boolean = false, val contract: Contract? = null)

// ── Ajak teman ──────────────────────────────────────────────────────────────
@Serializable
data class PromoReward(
    val type: String? = null,
    val label: String? = null,
    val points: FlexLong? = null,
    val amount: Money? = null,
)

@Serializable
data class PromoSummary(val total: Int = 0, val rewarded: Int = 0, val pending: Int = 0)

@Serializable
data class Referral(
    val name: String = "",
    val status: String = "",
    @SerialName("status_label") val statusLabel: String? = null,
    @SerialName("reward_label") val rewardLabel: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class PromoResponse(
    val success: Boolean = true,
    val enabled: Boolean = false,
    val code: String? = null,
    @SerialName("share_url") val shareUrl: String? = null,
    @SerialName("share_text") val shareText: String? = null,
    val reward: PromoReward? = null,
    @SerialName("referee_benefit") val refereeBenefit: String? = null,
    @SerialName("pending_credit") val pendingCredit: Money = 0.0,
    val summary: PromoSummary = PromoSummary(),
    val referrals: List<Referral> = emptyList(),
)

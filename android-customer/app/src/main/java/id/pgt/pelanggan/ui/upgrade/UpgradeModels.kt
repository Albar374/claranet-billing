package id.pgt.pelanggan.ui.upgrade

import id.pgt.pelanggan.data.FlexLong
import id.pgt.pelanggan.data.FlexString
import id.pgt.pelanggan.data.Money
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// Bentuk JSON: PackageChangeApiController (index / fmtRequest / fmtHold).

@Serializable
data class CurrentPackage(val id: Long = 0, val name: String = "", val price: Money = 0.0)

@Serializable
data class PackageOption(
    val id: Long,
    val name: String = "",
    val price: Money = 0.0,
    val speed: FlexString? = null,
    val description: String? = null,
    /** upgrade / downgrade */
    val direction: String? = null,
    @SerialName("remaining_days") val remainingDays: FlexLong = 0,
    @SerialName("total_days") val totalDays: FlexLong = 0,
    @SerialName("prorata_amount") val prorataAmount: Money = 0.0,
)

@Serializable
data class ChangeRequest(
    val id: Long,
    /** pending / approved / applied / rejected / cancelled ... */
    val status: String = "",
    @SerialName("status_label") val statusLabel: String? = null,
    val direction: String? = null,
    @SerialName("from_package") val fromPackage: String? = null,
    @SerialName("to_package") val toPackage: String? = null,
    @SerialName("old_price") val oldPrice: Money = 0.0,
    @SerialName("new_price") val newPrice: Money = 0.0,
    @SerialName("prorata_amount") val prorataAmount: Money = 0.0,
    @SerialName("invoice_id") val invoiceId: Long? = null,
    @SerialName("admin_note") val adminNote: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    @SerialName("processed_at") val processedAt: String? = null,
)

@Serializable
data class SubscriptionHold(
    val id: Long,
    /** pending / scheduled / active / ended / rejected / cancelled ... */
    val status: String = "",
    @SerialName("status_label") val statusLabel: String? = null,
    val months: FlexLong = 0,
    @SerialName("start_date") val startDate: String? = null,
    @SerialName("end_date") val endDate: String? = null,
    val reason: String? = null,
    @SerialName("admin_note") val adminNote: String? = null,
)

@Serializable
data class UpgradeData(
    @SerialName("current_package") val currentPackage: CurrentPackage? = null,
    val enabled: Boolean = false,
    @SerialName("allow_downgrade") val allowDowngrade: Boolean = false,
    @SerialName("hold_enabled") val holdEnabled: Boolean = false,
    @SerialName("hold_max_months") val holdMaxMonths: Int = 3,
    val options: List<PackageOption> = emptyList(),
    val requests: List<ChangeRequest> = emptyList(),
    val holds: List<SubscriptionHold> = emptyList(),
)

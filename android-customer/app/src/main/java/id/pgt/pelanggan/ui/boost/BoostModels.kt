package id.pgt.pelanggan.ui.boost

import id.pgt.pelanggan.data.FlexLong
import id.pgt.pelanggan.data.FlexString
import id.pgt.pelanggan.data.Money
import id.pgt.pelanggan.data.PageMeta
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// Bentuk JSON: CustomerBoostApiController + App\Support\Features\BoostView::product()/record().

@Serializable
data class BoostProduct(
    val id: Long,
    val name: String = "",
    val description: String? = null,
    @SerialName("speed_label") val speedLabel: String? = null,
    @SerialName("duration_hours") val durationHours: FlexLong = 0,
    @SerialName("duration_label") val durationLabel: String? = null,
    val price: Money = 0.0,
    @SerialName("price_label") val priceLabel: String? = null,
    @SerialName("can_buy") val canBuy: Boolean = false,
    /** Alasan tidak bisa dibeli (saldo kurang, boost aktif, dst.). */
    val reason: String? = null,
)

@Serializable
data class BoostRecord(
    val id: Long,
    @SerialName("speed_boost_id") val speedBoostId: FlexLong = 0,
    val name: String = "Speed Boost",
    @SerialName("speed_label") val speedLabel: String? = null,
    val status: String = "",
    @SerialName("status_label") val statusLabel: String? = null,
    val price: Money = 0.0,
    @SerialName("price_label") val priceLabel: String? = null,
    val source: FlexString? = null,
    @SerialName("starts_at") val startsAt: String? = null,
    @SerialName("ends_at") val endsAt: String? = null,
    @SerialName("remaining_seconds") val remainingSeconds: FlexLong = 0,
    @SerialName("remaining_label") val remainingLabel: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

/** GET boosts. */
@Serializable
data class BoostIndex(
    val success: Boolean = true,
    val enabled: Boolean = false,
    val balance: Money = 0.0,
    val active: BoostRecord? = null,
    val products: List<BoostProduct> = emptyList(),
)

/** POST boosts/{id}/buy. */
@Serializable
data class BoostBuyResponse(
    val success: Boolean = true,
    val message: String? = null,
    val boost: BoostRecord? = null,
    val balance: Money = 0.0,
)

/** GET boosts/history. */
@Serializable
data class BoostHistory(
    val success: Boolean = true,
    val enabled: Boolean = false,
    val data: List<BoostRecord> = emptyList(),
    val meta: PageMeta = PageMeta(),
)

package id.pgt.pelanggan.ui.prepaid

import id.pgt.pelanggan.data.FlexLong
import id.pgt.pelanggan.data.FlexString
import id.pgt.pelanggan.data.Money
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// Bentuk JSON: GET /api/pelanggan/prabayar, POST prabayar/beli (docs/api-aplikasi-pelanggan.md §18, sejak 1.3.0).

@Serializable
data class PrepaidActive(
    @SerialName("product_name") val productName: String? = null,
    /** "20 Mbps" */
    val speed: FlexString? = null,
    @SerialName("started_at") val startedAt: String? = null,
    @SerialName("expires_at") val expiresAt: String? = null,
    @SerialName("days_left") val daysLeft: FlexLong? = null,
)

@Serializable
data class PrepaidProduct(
    val id: FlexLong = 0,
    val name: String = "",
    val speed: FlexString? = null,
    val days: FlexLong = 0,
    val price: Money = 0.0,
)

@Serializable
data class PrepaidResponse(
    val success: Boolean = true,
    val enabled: Boolean = false,
    @SerialName("is_prepaid") val isPrepaid: Boolean = false,
    val active: PrepaidActive? = null,
    val balance: Money = 0.0,
    val products: List<PrepaidProduct> = emptyList(),
)

@Serializable
data class PrepaidBuyResponse(
    val success: Boolean = true,
    val message: String? = null,
    val active: PrepaidActive? = null,
)

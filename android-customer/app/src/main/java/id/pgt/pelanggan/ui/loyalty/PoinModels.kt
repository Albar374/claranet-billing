package id.pgt.pelanggan.ui.loyalty

import id.pgt.pelanggan.data.FlexLong
import id.pgt.pelanggan.data.Money
import kotlinx.serialization.Serializable

// Bentuk JSON: GET /api/pelanggan/poin, POST poin/tukar (docs/api-aplikasi-pelanggan.md §22, sejak 1.4.0).

@Serializable
data class PoinExpiring(
    val points: FlexLong = 0,
    val at: String? = null,
)

@Serializable
data class PoinHistory(
    val date: String? = null,
    /** Positif = poin masuk, negatif = ditukar / kedaluwarsa. */
    val points: FlexLong = 0,
    val description: String? = null,
)

@Serializable
data class PoinReward(
    val id: FlexLong = 0,
    val name: String = "",
    val points: FlexLong = 0,
    /** saldo | boost | invoice_discount */
    val type: String? = null,
    /** Rupiah (saldo / diskon tagihan) atau nilai lain sesuai jenis. */
    val value: Money = 0.0,
    val description: String? = null,
)

@Serializable
data class PoinResponse(
    val success: Boolean = true,
    val enabled: Boolean = false,
    val balance: FlexLong = 0,
    val expiring: PoinExpiring? = null,
    val history: List<PoinHistory> = emptyList(),
    val rewards: List<PoinReward> = emptyList(),
    val rules: List<String> = emptyList(),
)

@Serializable
data class PoinRedeemResponse(
    val success: Boolean = true,
    val message: String? = null,
    val balance: FlexLong? = null,
)

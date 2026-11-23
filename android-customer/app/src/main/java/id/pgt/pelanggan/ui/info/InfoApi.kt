package id.pgt.pelanggan.ui.info

import id.pgt.pelanggan.PelangganApp
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

/** Insiden aktif (CustomerAppApiController::incidents, docs §10). */
@Serializable
data class Incident(
    val id: Long,
    val code: String? = null,
    val title: String = "",
    /** investigating | identified | monitoring */
    val status: String? = null,
    @SerialName("status_label") val statusLabel: String? = null,
    /** minor | major | critical | maintenance */
    val severity: String? = null,
    @SerialName("severity_label") val severityLabel: String? = null,
    @SerialName("is_maintenance") val isMaintenance: Boolean = false,
    @SerialName("is_global") val isGlobal: Boolean = false,
    @SerialName("started_at") val startedAt: String? = null,
    @SerialName("estimated_end") val estimatedEnd: String? = null,
    val message: String? = null,
    @SerialName("updated_at") val updatedAt: String? = null,
    @SerialName("affects_me") val affectsMe: Boolean = false,
)

@Serializable
data class IncidentsResponse(
    val success: Boolean = true,
    val enabled: Boolean = false,
    val items: List<Incident> = emptyList(),
    @SerialName("status_page_url") val statusPageUrl: String? = null,
)

/** Endpoint info. Pengumuman & kontak memakai CoreApi (announcements, contact). */
object InfoApi {
    private val api get() = PelangganApp.instance.api

    suspend fun incidents(): IncidentsResponse = api.get("gangguan")
}

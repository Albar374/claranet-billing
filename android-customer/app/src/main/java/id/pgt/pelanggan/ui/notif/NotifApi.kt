package id.pgt.pelanggan.ui.notif

import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.data.MessageResponse
import id.pgt.pelanggan.data.PageMeta
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

/**
 * Notifikasi in-app (CustomerPortalApiController::notifications).
 * `type` yang dipakai server: invoice_created, invoice_paid, progress_added, ticket_updated,
 * wallet, survey, incident, boost, package_change. `url` = URL portal web (mis. /pelanggan/tiket/{id}).
 */
@Serializable
data class AppNotification(
    val id: Long,
    val type: String? = null,
    val title: String? = null,
    val body: String? = null,
    val url: String? = null,
    @SerialName("read_at") val readAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
) {
    val unread: Boolean get() = readAt == null
}

@Serializable
data class NotificationPage(
    val success: Boolean = true,
    @SerialName("unread_count") val unreadCount: Int = 0,
    val data: List<AppNotification> = emptyList(),
    val meta: PageMeta = PageMeta(),
)

object NotifApi {
    private val api get() = PelangganApp.instance.api

    /** GET notifications?page= (20/hal). */
    suspend fun list(page: Int = 1): NotificationPage = api.get("notifications", mapOf("page" to page))

    suspend fun markRead(id: Long): MessageResponse = api.post("notifications/$id/read")

    suspend fun markAllRead(): MessageResponse = api.post("notifications/read-all")
}

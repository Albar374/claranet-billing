package id.pgt.pelanggan.notify

import android.content.Intent
import androidx.navigation.NavController
import id.pgt.pelanggan.ui.nav.Routes
import id.pgt.pelanggan.ui.nav.navigateTab
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow

/**
 * Tujuan saat notifikasi sistem diketuk. [screen] = `target.screen` dari server:
 * invoice, ticket, wallet, boost, contract, outage, upgrade, announcement, chat, notifications,
 * quality & prepaid (sejak 1.3.0), fup & poin (sejak 1.4.0).
 */
data class NotifTarget(val screen: String, val id: Long?, val account: String?) {

    fun toIntent(intent: Intent): Intent = intent
        .putExtra(EXTRA_SCREEN, screen)
        .putExtra(EXTRA_ID, id ?: 0L)
        .putExtra(EXTRA_ACCOUNT, account)

    companion object {
        private const val EXTRA_SCREEN = "notif_screen"
        private const val EXTRA_ID = "notif_id"
        private const val EXTRA_ACCOUNT = "notif_account"

        /** Baca lalu hapus extra notifikasi dari intent (agar tidak diproses dua kali). */
        fun consume(intent: Intent?): NotifTarget? {
            val screen = intent?.getStringExtra(EXTRA_SCREEN) ?: return null
            val id = intent.getLongExtra(EXTRA_ID, 0L).takeIf { it > 0 }
            val account = intent.getStringExtra(EXTRA_ACCOUNT)
            intent.removeExtra(EXTRA_SCREEN)
            intent.removeExtra(EXTRA_ID)
            intent.removeExtra(EXTRA_ACCOUNT)
            return NotifTarget(screen, id, account)
        }

        private val TICKET_ID = Regex("/tiket/(\\d+)")
        private val INVOICE_ID = Regex("/tagihan/(\\d+)")

        /** Layar dari `type` + `url` bila server tidak mengirim `target` (pola sama dengan layar Notifikasi). */
        fun screenFromType(type: String?): String {
            val t = type.orEmpty()
            return when {
                t.startsWith("invoice") || t == "payment_matched" -> "invoice"
                t.startsWith("ticket") || t == "progress_added" || t == "survey" -> "ticket"
                t == "wallet" -> "wallet"
                t == "incident" || t.startsWith("outage") -> "outage"
                t == "boost" -> "boost"
                t == "package_change" || t.startsWith("upgrade") -> "upgrade"
                t.startsWith("contract") -> "contract"
                t.startsWith("announcement") -> "announcement"
                t.startsWith("chat") -> "chat"
                t.startsWith("quality") -> "quality"
                t.startsWith("prepaid") -> "prepaid"
                t.startsWith("fup") -> "fup"
                t.startsWith("poin") || t.startsWith("loyalty") -> "poin"
                else -> "notifications"
            }
        }

        fun idFromUrl(screen: String, url: String?): Long? = when (screen) {
            "ticket" -> TICKET_ID.find(url.orEmpty())?.groupValues?.get(1)?.toLongOrNull()
            "invoice" -> INVOICE_ID.find(url.orEmpty())?.groupValues?.get(1)?.toLongOrNull()
            else -> null
        }
    }
}

/** Tujuan yang menunggu diproses AppNav (diisi MainActivity dari intent notifikasi). */
object PendingNotifNav {
    private val _target = MutableStateFlow<NotifTarget?>(null)
    val target: StateFlow<NotifTarget?> = _target.asStateFlow()

    fun post(t: NotifTarget?) {
        if (t != null) _target.value = t
    }

    fun clear() {
        _target.value = null
    }
}

/** Arahkan ke layar tujuan; layar tak dikenal → daftar notifikasi. */
fun NavController.openNotifTarget(t: NotifTarget) {
    val id = t.id
    when (t.screen) {
        "invoice" -> if (id != null) navigate(Routes.invoiceDetail(id)) else navigateTab(Routes.INVOICES)
        "ticket" -> if (id != null) navigate(Routes.ticketDetail(id)) else navigateTab(Routes.TICKETS)
        "wallet" -> navigate(Routes.WALLET) { launchSingleTop = true }
        "boost" -> navigate(Routes.BOOST) { launchSingleTop = true }
        "contract" -> navigate(Routes.CONTRACT) { launchSingleTop = true }
        "outage" -> navigate(Routes.OUTAGE) { launchSingleTop = true }
        "upgrade" -> navigate(Routes.UPGRADE) { launchSingleTop = true }
        "announcement" -> navigate(Routes.ANNOUNCEMENTS) { launchSingleTop = true }
        "chat" -> navigate(Routes.CHAT) { launchSingleTop = true }
        "quality" -> navigate(Routes.QUALITY) { launchSingleTop = true }
        "prepaid" -> navigate(Routes.PREPAID) { launchSingleTop = true }
        "fup" -> navigate(Routes.FUP) { launchSingleTop = true }
        "poin" -> navigate(Routes.POIN) { launchSingleTop = true }
        else -> navigate(Routes.NOTIFICATIONS) { launchSingleTop = true }
    }
}

package id.pgt.pelanggan.notify

import android.content.Context
import androidx.core.app.NotificationChannelCompat
import androidx.core.app.NotificationManagerCompat

/** Kanal notifikasi sistem (pengguna bisa mengatur tiap kanal di pengaturan Android). */
object NotifyChannels {
    const val BILLING = "billing"
    const val OUTAGE = "outage"
    const val TICKET = "ticket"
    const val INFO = "info"
    const val CHAT = "chat"

    fun ensure(context: Context) {
        val nm = NotificationManagerCompat.from(context)
        nm.createNotificationChannelsCompat(
            listOf(
                channel(BILLING, "Tagihan & Pembayaran", NotificationManagerCompat.IMPORTANCE_DEFAULT,
                    "Tagihan baru, pembayaran diterima, saldo & layanan berbayar"),
                channel(OUTAGE, "Gangguan Jaringan", NotificationManagerCompat.IMPORTANCE_HIGH,
                    "Info gangguan jaringan di area Anda"),
                channel(TICKET, "Tiket", NotificationManagerCompat.IMPORTANCE_DEFAULT,
                    "Perkembangan tiket pengaduan & survei"),
                channel(INFO, "Info & Promo", NotificationManagerCompat.IMPORTANCE_DEFAULT,
                    "Pengumuman, promo, kontrak & perubahan paket"),
                channel(CHAT, "Chat CS", NotificationManagerCompat.IMPORTANCE_HIGH,
                    "Balasan MyAssistant & Customer Service di Chat CS"),
            )
        )
    }

    private fun channel(id: String, name: String, importance: Int, desc: String) =
        NotificationChannelCompat.Builder(id, importance).setName(name).setDescription(desc).build()

    /** Kanal dari layar tujuan (`target.screen`, atau hasil [NotifTarget.screenFromType]). */
    fun forScreen(screen: String): String = when (screen) {
        "invoice", "wallet", "boost" -> BILLING
        "outage" -> OUTAGE
        "ticket" -> TICKET
        "chat" -> CHAT
        else -> INFO
    }
}

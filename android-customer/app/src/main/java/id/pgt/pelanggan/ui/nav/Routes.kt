package id.pgt.pelanggan.ui.nav

/**
 * Semua rute aplikasi. Navigasi: `nav.navigate(Routes.WALLET)` atau
 * `nav.navigate(Routes.invoiceDetail(id))`.
 */
object Routes {
    // ── Tab bawah ───────────────────────────────────────────────────────────
    const val HOME = "beranda"
    const val INVOICES = "tagihan"
    const val TICKETS = "tiket"
    const val DEVICE = "perangkat"
    const val ACCOUNT = "akun"

    // ── Tagihan ─────────────────────────────────────────────────────────────
    const val ARG_INVOICE_ID = "invoiceId"
    const val INVOICE_DETAIL = "tagihan/detail/{$ARG_INVOICE_ID}"
    fun invoiceDetail(id: Long) = "tagihan/detail/$id"
    const val WALLET = "saldo"

    // ── Tiket ───────────────────────────────────────────────────────────────
    const val ARG_TICKET_ID = "ticketId"
    const val TICKET_DETAIL = "tiket/detail/{$ARG_TICKET_ID}"
    fun ticketDetail(id: Long) = "tiket/detail/$id"
    const val NEW_TICKET = "tiket/baru"

    // ── Info ────────────────────────────────────────────────────────────────
    const val NOTIFICATIONS = "notifikasi"
    const val ANNOUNCEMENTS = "pengumuman"
    const val CONTACT = "kontak"
    const val OUTAGE = "gangguan"
    /** Chat CS (MyAssistant + CS manusia) — sejak 1.2.0. */
    const val CHAT = "chat"

    // ── Layanan ─────────────────────────────────────────────────────────────
    const val BOOST = "boost"
    const val UPGRADE = "ubah-paket"
    /** Kualitas koneksi (skor, putus-sambung, pemakaian 7 hari) — sejak 1.3.0. */
    const val QUALITY = "kualitas"
    /** Paket prabayar (beli dari saldo) — sejak 1.3.0. */
    const val PREPAID = "prabayar"
    /** Kuota (FUP) & Night Boost, beli kuota tambahan dari saldo — sejak 1.4.0. */
    const val FUP = "kuota"
    /** Poin loyalitas (saldo poin, riwayat, tukar hadiah) — sejak 1.4.0. */
    const val POIN = "poin"

    // ── Akun ────────────────────────────────────────────────────────────────
    const val CONTRACT = "kontrak"
    const val CHANGE_PASSWORD = "ganti-password"
    /** Pemilih akun (multi-akun satu nomor WA). */
    const val SWITCH_ACCOUNT = "ganti-akun"

    val TABS = listOf(HOME, INVOICES, TICKETS, DEVICE, ACCOUNT)
}

package id.pgt.pelanggan.ui.common

import java.text.NumberFormat
import java.time.LocalDate
import java.time.OffsetDateTime
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale

val LocaleID: Locale = Locale.forLanguageTag("id-ID")

/** 150000.0 → "Rp150.000" (tanpa desimal). */
fun rupiah(amount: Number?): String {
    val f = NumberFormat.getNumberInstance(LocaleID).apply { maximumFractionDigits = 0 }
    return "Rp" + f.format(amount?.toDouble() ?: 0.0)
}

private val DATE = DateTimeFormatter.ofPattern("d MMM yyyy", LocaleID)
private val DATE_LONG = DateTimeFormatter.ofPattern("EEEE, d MMMM yyyy", LocaleID)
private val DATE_TIME = DateTimeFormatter.ofPattern("d MMM yyyy, HH.mm", LocaleID)
private val MONTH = DateTimeFormatter.ofPattern("MMMM yyyy", LocaleID)

/** Terima "2025-01-31" atau ISO-8601 dengan zona; null bila tidak terbaca. */
fun parseDate(s: String?): LocalDate? {
    if (s.isNullOrBlank()) return null
    return runCatching { OffsetDateTime.parse(s).atZoneSameInstant(ZoneId.systemDefault()).toLocalDate() }.getOrNull()
        ?: runCatching { LocalDate.parse(s.take(10)) }.getOrNull()
}

/** "2025-01-31" → "31 Jan 2025". Input tak terbaca dikembalikan apa adanya. */
fun formatDate(s: String?, long: Boolean = false): String =
    parseDate(s)?.format(if (long) DATE_LONG else DATE) ?: s.orEmpty()

/** ISO-8601 → "31 Jan 2025, 14.05" (waktu lokal HP). */
fun formatDateTime(s: String?): String {
    if (s.isNullOrBlank()) return ""
    return runCatching { OffsetDateTime.parse(s).atZoneSameInstant(ZoneId.systemDefault()).format(DATE_TIME) }
        .getOrElse { formatDate(s) }
}

/** "2025-01-01" → "Januari 2025" (periode tagihan). */
fun formatMonth(s: String?): String = parseDate(s)?.format(MONTH) ?: s.orEmpty()

/** Sapaan sesuai jam. */
fun greeting(): String = when (java.time.LocalTime.now().hour) {
    in 4..10 -> "Selamat pagi"
    in 11..14 -> "Selamat siang"
    in 15..17 -> "Selamat sore"
    else -> "Selamat malam"
}

/** Teks HTML (dari editor web) → teks polos. */
fun plainText(html: String?): String =
    if (html.isNullOrBlank()) "" else androidx.core.text.HtmlCompat.fromHtml(html, androidx.core.text.HtmlCompat.FROM_HTML_MODE_COMPACT).toString().trim()

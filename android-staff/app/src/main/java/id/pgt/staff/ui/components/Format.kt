package id.pgt.staff.ui.components

import java.text.NumberFormat
import java.time.LocalDate
import java.time.LocalDateTime
import java.time.OffsetDateTime
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale

object Fmt {
    val id: Locale = Locale.forLanguageTag("id-ID")
    private val dayLong = DateTimeFormatter.ofPattern("EEEE, d MMMM yyyy", id)
    private val dayShort = DateTimeFormatter.ofPattern("EEE, d MMM", id)
    private val dateShort = DateTimeFormatter.ofPattern("d MMM yyyy", id)
    private val dateTime = DateTimeFormatter.ofPattern("d MMM yyyy, HH:mm", id)
    private val monthYear = DateTimeFormatter.ofPattern("MMMM yyyy", id)

    fun todayLong(): String = LocalDate.now().format(dayLong)
    fun dayShort(iso: String?): String = parseDate(iso)?.format(dayShort) ?: "-"
    fun date(iso: String?): String = parseDate(iso)?.format(dateShort) ?: "-"
    fun monthYear(d: LocalDate): String = d.format(monthYear)

    fun dateRange(start: String?, end: String?): String {
        val s = parseDate(start); val e = parseDate(end)
        if (s == null) return "-"
        return if (e == null || e == s) s.format(dateShort) else "${s.format(DateTimeFormatter.ofPattern("d MMM", id))} – ${e.format(dateShort)}"
    }

    /** "2026-11-13 08:00:00" atau ISO-8601 → "13 Nov 2026, 08:00" (zona perangkat). */
    fun dateTime(raw: String?): String = parseDateTime(raw)?.format(dateTime) ?: "-"

    fun money(v: Double?): String = v?.let { NumberFormat.getCurrencyInstance(id).apply { maximumFractionDigits = 0 }.format(it) } ?: "-"

    fun meters(m: Double): String = if (m >= 1000) String.format(id, "%.1f km", m / 1000) else "${m.toInt()} m"

    fun greeting(): String = when (LocalDateTime.now().hour) {
        in 4..10 -> "Selamat pagi"
        in 11..14 -> "Selamat siang"
        in 15..17 -> "Selamat sore"
        else -> "Selamat malam"
    }

    private fun parseDate(raw: String?): LocalDate? = raw?.takeIf { it.length >= 10 }?.let { runCatching { LocalDate.parse(it.substring(0, 10)) }.getOrNull() }

    private fun parseDateTime(raw: String?): LocalDateTime? {
        if (raw.isNullOrBlank()) return null
        return runCatching { OffsetDateTime.parse(raw).atZoneSameInstant(ZoneId.systemDefault()).toLocalDateTime() }.getOrNull()
            ?: runCatching { LocalDateTime.parse(raw.replace(' ', 'T').take(19)) }.getOrNull()
    }
}

package id.pgt.staff.ui.screens.absen

import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.AnimationVector1D
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.remember
import androidx.compose.ui.graphics.graphicsLayer
import id.pgt.staff.ui.ds.motion.LocalTgMotion
import id.pgt.staff.ui.ds.motion.TgEasing
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.em
import id.pgt.staff.data.AbsenSummary
import id.pgt.staff.data.HistoryDay
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import java.time.Duration
import java.time.LocalDate
import java.time.LocalTime
import java.time.YearMonth

// ── Visual data area absen (stateless, Canvas murni). Tahap B menambah animasi di atasnya. ──

/** Jam kerja hari ini: menit bekerja & target menit shift. */
data class WorkProgress(val workedMinutes: Int, val targetMinutes: Int) {
    val ratio: Float get() = if (targetMinutes <= 0) 0f else (workedMinutes.toFloat() / targetMinutes).coerceIn(0f, 1f)
}

private fun parseTime(t: String?): LocalTime? = t?.takeIf { it.length >= 5 }?.let { runCatching { LocalTime.parse(it.take(5)) }.getOrNull() }

/** Hitung progres jam kerja dari ringkasan (masuk → pulang/sekarang, dibanding durasi shift). */
fun workProgress(s: AbsenSummary, now: LocalTime = LocalTime.now()): WorkProgress {
    val shift = s.shifts.singleOrNull() ?: s.employee.shift
    val start = parseTime(shift?.startTime)
    val end = parseTime(shift?.endTime)
    val target = if (start != null && end != null) {
        Duration.between(start, end).toMinutes().let { if (it <= 0) it + 24 * 60 else it }.toInt()
    } else 8 * 60
    val inT = parseTime(s.today.checkIn?.time) ?: return WorkProgress(0, target)
    val outT = parseTime(s.today.checkOut?.time) ?: now
    val worked = Duration.between(inT, outT).toMinutes().let { if (it < 0) it + 24 * 60 else it }.toInt()
    return WorkProgress(worked, target)
}

fun durationLabel(minutes: Int): String {
    val h = minutes / 60; val m = minutes % 60
    return when {
        h == 0 -> "${m}m"
        m == 0 -> "${h}j"
        else -> "${h}j ${m}m"
    }
}

/** Progres sapuan 0→1 sekali saat tampil (instan bila reduce motion). Dibaca di fase draw. */
@Composable
fun rememberSweep(
    key: Any?, durationMs: Int = 900, delayMs: Int = 120, easing: androidx.compose.animation.core.Easing = TgEasing.Emphasized,
): Animatable<Float, AnimationVector1D> {
    val motion = LocalTgMotion.current
    val a = remember(key) { Animatable(if (motion.enabled) 0f else 1f) }
    LaunchedEffect(key) {
        if (motion.enabled) a.animateTo(1f, tween(durationMs, delayMillis = delayMs, easing = easing)) else a.snapTo(1f)
    }
    return a
}

/** Nilai yang tersapu dari 0 saat pertama tampil lalu mengikuti perubahan [target] dengan halus. */
@Composable
fun rememberSweptValue(target: Float, durationMs: Int = 900): Animatable<Float, AnimationVector1D> {
    val motion = LocalTgMotion.current
    val a = remember { Animatable(if (motion.enabled) 0f else target) }
    LaunchedEffect(target) {
        if (motion.enabled) a.animateTo(target, tween(durationMs, delayMillis = 120, easing = TgEasing.Emphasized)) else a.snapTo(target)
    }
    return a
}

/** Cincin progres tunggal (track + busur) dengan isi bebas di tengah. */
@Composable
fun ProgressRing(
    ratio: Float,
    color: Color,
    modifier: Modifier = Modifier,
    size: Dp = 96.dp,
    stroke: Dp = 8.dp,
    center: @Composable BoxScope.() -> Unit = {},
) {
    val track = TgTheme.colors.color(4)
    val swept = rememberSweptValue(ratio.coerceIn(0f, 1f))
    Box(modifier.size(size), contentAlignment = Alignment.Center) {
        Canvas(Modifier.fillMaxSize()) {
            val w = stroke.toPx()
            val inset = w / 2
            val arcSize = androidx.compose.ui.geometry.Size(this.size.width - w, this.size.height - w)
            val tl = androidx.compose.ui.geometry.Offset(inset, inset)
            drawArc(track, 0f, 360f, false, tl, arcSize, style = Stroke(w))
            val r = swept.value
            if (r > 0f) drawArc(color, -90f, 360f * r, false, tl, arcSize, style = Stroke(w, cap = StrokeCap.Round))
        }
        center()
    }
}

/** Satu segmen cincin bertumpuk. */
class RingSegment(val value: Int, val color: Color)

/** Cincin tersegmen (mis. hadir/terlambat/izin/belum) — celah kecil antar-segmen. */
@Composable
fun SegmentRing(
    segments: List<RingSegment>,
    total: Int,
    modifier: Modifier = Modifier,
    size: Dp = 112.dp,
    stroke: Dp = 10.dp,
    center: @Composable BoxScope.() -> Unit = {},
) {
    val track = TgTheme.colors.color(4)
    val sweep = rememberSweep(segments.map { it.value } + total, durationMs = 1100)
    Box(modifier.size(size), contentAlignment = Alignment.Center) {
        Canvas(Modifier.fillMaxSize()) {
            val w = stroke.toPx()
            val inset = w / 2
            val arcSize = androidx.compose.ui.geometry.Size(this.size.width - w, this.size.height - w)
            val tl = androidx.compose.ui.geometry.Offset(inset, inset)
            drawArc(track, 0f, 360f, false, tl, arcSize, style = Stroke(w))
            if (total <= 0) return@Canvas
            // Segmen tersapu berurutan: batas sapuan bergerak -90° → 270°.
            val limit = 360f * sweep.value
            val parts = segments.filter { it.value > 0 }
            val gap = if (parts.size > 1) 6f else 0f
            var startAngle = -90f
            parts.forEach { seg ->
                val segSweep = 360f * seg.value / total
                val drawn = (segSweep - gap).coerceAtLeast(1f)
                val visible = (limit - (startAngle + 90f)).coerceIn(0f, drawn)
                if (visible > 0f) drawArc(seg.color, startAngle + gap / 2, visible, false, tl, arcSize, style = Stroke(w, cap = StrokeCap.Butt))
                startAngle += segSweep
            }
        }
        center()
    }
}

/** Status harian untuk heatmap. */
enum class DayMark { OnTime, Late, Early, Open, None, Future }

fun dayMark(day: HistoryDay?, date: LocalDate, today: LocalDate): DayMark = when {
    date.isAfter(today) -> DayMark.Future
    day?.checkIn == null -> DayMark.None
    day.checkIn.status.equals("LATE", true) -> DayMark.Late
    day.checkOut?.status.equals("EARLY_LEAVE", true) -> DayMark.Early
    day.checkOut == null && date != today -> DayMark.Open
    else -> DayMark.OnTime
}

@Composable
private fun markColors(m: DayMark): Pair<Color, Color> {
    val c = TgTheme.colors
    fun t(tint: TgTint) = c.tint(tint).surface1.let { it.background to it.color }
    return when (m) {
        DayMark.OnTime -> c.tint(TgTint.Green).palette[8] to Color.White
        DayMark.Late -> t(TgTint.Yellow)
        DayMark.Early -> t(TgTint.Orange)
        DayMark.Open -> t(TgTint.Blue)
        DayMark.None -> c.color(3) to c.colorMuted
        DayMark.Future -> Color.Transparent to c.color(9)
    }
}

private fun markLabel(m: DayMark) = when (m) {
    DayMark.OnTime -> "hadir tepat waktu"
    DayMark.Late -> "terlambat"
    DayMark.Early -> "pulang cepat"
    DayMark.Open -> "belum check-out"
    DayMark.None -> "tidak ada catatan"
    DayMark.Future -> "belum berjalan"
}

private val WEEKDAYS = listOf("S", "S", "R", "K", "J", "S", "M")

/** Kalender heatmap satu bulan (Senin pertama). Setiap sel bulat berwarna sesuai status hari itu. */
@Composable
fun MonthHeatmap(month: YearMonth, days: List<HistoryDay>, modifier: Modifier = Modifier, today: LocalDate = LocalDate.now()) {
    val c = TgTheme.colors
    val byDate = days.associateBy { it.date.take(10) }
    val first = month.atDay(1)
    val lead = first.dayOfWeek.value - 1 // Senin = 0
    val cells = lead + month.lengthOfMonth()
    val rows = (cells + 6) / 7
    // Stagger diagonal: tiap sel tampil (skala 0.6→1 + fade) dengan jeda 12ms per (baris+kolom), sekali per bulan.
    val diag = rows + 7
    val stepMs = 12; val cellMs = 260
    val prog = rememberSweep(month, durationMs = diag * stepMs + cellMs, delayMs = 60, easing = TgEasing.Linear)
    val totalMs = (diag * stepMs + cellMs).toFloat()
    Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(TgSpace.s1_5)) {
        Row(Modifier.fillMaxWidth().clearAndSetSemantics { }, horizontalArrangement = Arrangement.spacedBy(TgSpace.s1_5)) {
            WEEKDAYS.forEach { d ->
                Text(d, style = TgTheme.type.label(1), color = c.colorMuted, textAlign = TextAlign.Center, modifier = Modifier.weight(1f))
            }
        }
        for (r in 0 until rows) {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(TgSpace.s1_5)) {
                for (col in 0 until 7) {
                    val idx = r * 7 + col - lead
                    if (idx < 0 || idx >= month.lengthOfMonth()) {
                        Spacer(Modifier.weight(1f).aspectRatio(1f))
                    } else {
                        val date = month.atDay(idx + 1)
                        val mark = dayMark(byDate[date.toString()], date, today)
                        val (bg, fg) = markColors(mark)
                        val isToday = date == today
                        val shape = RoundedCornerShape(TgRadius.r4)
                        val delay = (r + col) * stepMs
                        Box(
                            Modifier.weight(1f).aspectRatio(1f)
                                .graphicsLayer {
                                    // Kurva global linear → progres lokal per sel (dibaca di fase layer).
                                    val t = ((prog.value * totalMs - delay) / cellMs).coerceIn(0f, 1f)
                                    alpha = t
                                    val sc = 0.6f + 0.4f * t
                                    scaleX = sc; scaleY = sc
                                }
                                .background(bg, shape)
                                .then(
                                    if (isToday) Modifier.border(2.dp, c.color, shape)
                                    else if (mark == DayMark.Future) Modifier.border(1.dp, c.borderColor, shape)
                                    else Modifier
                                )
                                .clearAndSetSemantics { contentDescription = "${date.dayOfMonth}: ${markLabel(mark)}${if (isToday) ", hari ini" else ""}" },
                            contentAlignment = Alignment.Center,
                        ) {
                            Text("${date.dayOfMonth}", style = TgTheme.type.label(2).merge(TgTheme.type.tabular), color = fg)
                        }
                    }
                }
            }
        }
    }
}

/** Legenda heatmap (titik warna + label). */
@Composable
fun HeatmapLegend(modifier: Modifier = Modifier) {
    val c = TgTheme.colors
    Row(modifier.fillMaxWidth().clearAndSetSemantics { }, horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
        listOf(DayMark.OnTime to "Tepat", DayMark.Late to "Terlambat", DayMark.Early to "Pulang cepat", DayMark.None to "Kosong").forEach { (m, label) ->
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(10.dp).background(markColors(m).first, CircleShape))
                Spacer(Modifier.width(TgSpace.s1))
                Text(label, style = TgTheme.type.body(1), color = c.colorMuted)
            }
        }
    }
}

/** Blok tanggal (hari besar + bulan singkat) untuk kartu izin. */
@Composable
fun DateBlock(iso: String?, tint: TgTint, modifier: Modifier = Modifier) {
    val th = TgTheme.colors.tint(tint).surface1
    val d = iso?.takeIf { it.length >= 10 }?.let { runCatching { LocalDate.parse(it.take(10)) }.getOrNull() }
    Column(
        modifier.size(52.dp).background(th.background, RoundedCornerShape(TgRadius.r5)).padding(vertical = TgSpace.s1)
            .clearAndSetSemantics { },
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center,
    ) {
        Text(d?.dayOfMonth?.toString() ?: "–", style = TgTheme.type.heading(7).merge(TgTheme.type.tabular), color = th.color)
        Text(
            d?.month?.getDisplayName(java.time.format.TextStyle.SHORT, id.pgt.staff.ui.components.Fmt.id)?.uppercase() ?: "",
            style = TgTheme.type.label(1), color = th.color,
        )
    }
}

/** Label kecil di atas angka display ("HARI INI", "KEHADIRAN"). */
@Composable
fun Eyebrow(text: String, modifier: Modifier = Modifier) {
    Text(text.uppercase(), style = TgTheme.type.label(1).copy(letterSpacing = 0.08.em), color = TgTheme.colors.colorMuted, modifier = modifier)
}

/** Gaya angka display (jam / persentase): `type.display` (52sp, tracking negatif) + tabular. */
@Composable
fun displayNumberStyle() = TgTheme.type.display.merge(TgTheme.type.tabular)

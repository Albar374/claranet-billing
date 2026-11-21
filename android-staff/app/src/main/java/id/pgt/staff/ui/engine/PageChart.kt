package id.pgt.staff.ui.engine

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.PathMeasure
import androidx.compose.ui.graphics.drawscope.clipRect
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.PathEffect
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.drawText
import androidx.compose.ui.text.rememberTextMeasurer
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import id.pgt.staff.data.arr
import id.pgt.staff.data.asText
import id.pgt.staff.data.bool
import id.pgt.staff.data.int
import id.pgt.staff.data.objs
import id.pgt.staff.data.str
import id.pgt.staff.data.toDoubleOrNull
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.components.Tone
import id.pgt.staff.ui.theme.TabularStyle
import kotlinx.serialization.json.JsonObject
import java.text.NumberFormat
import java.util.Locale
import kotlin.math.abs
import kotlin.math.ceil
import kotlin.math.floor
import kotlin.math.log10
import kotlin.math.pow

private data class Series(val name: String, val data: List<Double>, val color: Color)

private val Id = Locale.forLanguageTag("id-ID")

/** Angka ringkas sumbu: 1,5 jt / 250 rb / 1,2 M. */
private fun compact(v: Double, money: Boolean): String {
    val a = abs(v)
    val nf = NumberFormat.getNumberInstance(Id).apply { maximumFractionDigits = 1 }
    val s = when {
        a >= 1e9 -> nf.format(v / 1e9) + " M"
        a >= 1e6 -> nf.format(v / 1e6) + " jt"
        a >= 1e3 && money -> nf.format(v / 1e3) + " rb"
        a >= 1e4 -> nf.format(v / 1e3) + " rb"
        else -> nf.format(v)
    }
    return if (money) "Rp $s" else s
}

private fun full(v: Double, money: Boolean): String {
    val s = NumberFormat.getNumberInstance(Id).apply { maximumFractionDigits = 2 }.format(v)
    return if (money) "Rp $s" else s
}

/** Batas atas "bagus" untuk grid sumbu-Y (1, 2, 2.5, 5 × 10^n). */
private fun niceMax(v: Double): Double {
    if (v <= 0) return 1.0
    val exp = floor(log10(v))
    val f = v / 10.0.pow(exp)
    val nice = when { f <= 1 -> 1.0; f <= 2 -> 2.0; f <= 2.5 -> 2.5; f <= 5 -> 5.0; else -> 10.0 }
    return nice * 10.0.pow(exp)
}

/** Palet seri: nada server bila ada, selain itu warna bergiliran yang dapat dibedakan. */
@Composable
private fun palette(): List<Color> {
    // Palet seri dari token tema ($color9 = warna pekat Tamagui), otomatis menyesuaikan light/dark.
    val c = TgTheme.colors
    return listOf(TgTint.Blue, TgTint.Green, TgTint.Orange, TgTint.Red, TgTint.Purple, TgTint.Teal, TgTint.Pink, TgTint.Yellow, TgTint.Gray)
        .map { c.tint(it).c(9) }
}

/** Grafik line/bar/pie/donut digambar dengan Canvas (tanpa library tambahan). Ketuk → nilai titik. */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun ChartBlock(b: JsonObject) {
    val kind = (b.str("chart") ?: "bar").lowercase()
    val money = b.bool("money")
    val labels = b.arr("labels").map { it.asText() }
    val pal = palette()
    val raw = b.objs("series")
    val series = raw.mapIndexed { i, s ->
        val tone = s.str("tone")
        Series(s.str("name") ?: "", s.arr("data").map { it.toDoubleOrNull() ?: 0.0 }, if (tone != null) toneColorStatic(tone, pal) else pal[i % pal.size])
    }.filter { it.data.isNotEmpty() }
    if (series.isEmpty()) {
        Text("Belum ada data grafik.", style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted)
        return
    }
    val height = (b.int("height") ?: if (kind == "pie" || kind == "donut") 200 else 220).coerceIn(120, 600)
    if (kind == "pie" || kind == "donut") PieChart(labels, series.first(), pal, kind == "donut", money, height)
    else AxisChart(labels, series, kind == "line", money, height)

    if (kind != "pie" && kind != "donut" && series.size > 1) {
        FlowRow(Modifier.fillMaxWidth().padding(top = 8.dp), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            series.forEach { s -> LegendDot(s.color, s.name) }
        }
    }
}

@Composable
private fun toneColorStatic(tone: String, pal: List<Color>): Color = when (tone.lowercase()) {
    "primary" -> pal[0]
    else -> TgTheme.colors.tint(blockTint(tone)).c(9)
}

@Composable
private fun LegendDot(color: Color, label: String, value: String? = null) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.size(10.dp).clip(CircleShape).background(color))
        Spacer(Modifier.width(6.dp))
        Text(label, style = TgTheme.type.body(2), color = TgTheme.colors.colorMuted)
        if (value != null) {
            Spacer(Modifier.width(4.dp))
            Text(value, style = TgTheme.type.label(2).merge(TgTheme.type.tabular), color = TgTheme.colors.color)
        }
    }
}

/** Ease-out kubik untuk progres per batang (gelombang stagger di dalam satu progres global). */
private fun easeOut(t: Float): Float { val u = 1f - t.coerceIn(0f, 1f); return 1f - u * u * u }

/**
 * Grafik sumbu (bar/line). Momen masuk sekali saat pertama terlihat: batang tumbuh dari nol bergelombang kiri→kanan
 * (gradien vertikal + ujung membulat), garis tergambar kiri→kanan dengan area gradien yang ikut terbuka.
 * Progres dibaca di fase gambar (tanpa recomposition per frame). Refresh data tidak mengulang animasi.
 */
@Composable
private fun AxisChart(labels: List<String>, series: List<Series>, line: Boolean, money: Boolean, heightDp: Int) {
    val n = maxOf(labels.size, series.maxOf { it.data.size })
    val maxV = series.maxOf { it.data.maxOrNull() ?: 0.0 }
    val minV = minOf(0.0, series.minOf { it.data.minOrNull() ?: 0.0 })
    val top = niceMax(maxV)
    val bottom = if (minV < 0) -niceMax(-minV) else 0.0
    val measurer = rememberTextMeasurer()
    val axisStyle = TgTheme.type.body(1).copy(fontSize = 10.sp, color = TgTheme.colors.colorMuted)
    val grid = TgTheme.colors.color(5)
    val highlight = TgTheme.colors.color(4).copy(alpha = 0.6f)
    val dotCenter = TgTheme.colors.background
    var selected by remember(labels, series) { mutableStateOf<Int?>(null) }
    val reveal = rememberReveal(durationMs = 1000)

    Column {
        Canvas(
            Modifier.fillMaxWidth().height(heightDp.dp).then(reveal.modifier).pointerInput(n) {
                detectTapGestures { pos ->
                    val left = 44.dp.toPx()
                    val w = size.width - left
                    if (n > 0 && pos.x >= left) {
                        val i = ((pos.x - left) / (w / n)).toInt().coerceIn(0, n - 1)
                        selected = if (selected == i) null else i
                    }
                }
            },
        ) {
            val p = reveal.progress.value
            val left = 44.dp.toPx()
            val bottomPad = 20.dp.toPx()
            val w = size.width - left
            val h = size.height - bottomPad
            val range = (top - bottom).takeIf { it != 0.0 } ?: 1.0
            fun y(v: Double) = (h - ((v - bottom) / range * h)).toFloat()

            // Grid hairline + label sumbu Y (4 garis); garis nol tegas, sisanya putus-putus.
            for (k in 0..4) {
                val v = bottom + range * k / 4
                val yy = y(v)
                drawLine(grid, Offset(left, yy), Offset(size.width, yy), strokeWidth = 1f, pathEffect = if (v == 0.0) null else PathEffect.dashPathEffect(floatArrayOf(6f, 6f)))
                val t = measurer.measure(compact(v, money), axisStyle)
                drawText(t, topLeft = Offset((left - t.size.width - 6.dp.toPx()).coerceAtLeast(0f), yy - t.size.height / 2f))
            }
            val slot = w / n
            selected?.let { i -> drawRoundRect(highlight, Offset(left + slot * i, 0f), Size(slot, h), CornerRadius(6.dp.toPx())) }

            // Label sumbu X (dijarangkan agar tidak bertumpuk).
            val step = ceil(n / (w / 56.dp.toPx())).toInt().coerceAtLeast(1)
            labels.forEachIndexed { i, l ->
                if (i % step != 0) return@forEachIndexed
                val t = measurer.measure(l.take(10), axisStyle)
                val cx = left + slot * i + slot / 2
                drawText(t, topLeft = Offset((cx - t.size.width / 2f).coerceIn(left, size.width - t.size.width), h + 4.dp.toPx()))
            }

            if (line) {
                val reach = left + w * p
                series.forEach { s ->
                    if (s.data.isEmpty()) return@forEach
                    val pts = s.data.mapIndexed { i, v -> Offset(left + slot * i + slot / 2, y(v)) }
                    val path = Path().apply { pts.forEachIndexed { i, o -> if (i == 0) moveTo(o.x, o.y) else lineTo(o.x, o.y) } }
                    // Area gradien di bawah garis, terbuka seiring garis tergambar.
                    if (pts.size > 1) {
                        val base = y(maxOf(bottom, 0.0))
                        val area = Path().apply {
                            addPath(path)
                            lineTo(pts.last().x, base)
                            lineTo(pts.first().x, base)
                            close()
                        }
                        clipRect(left = 0f, top = 0f, right = reach, bottom = h) {
                            drawPath(area, Brush.verticalGradient(listOf(s.color.copy(alpha = 0.22f), s.color.copy(alpha = 0f)), startY = 0f, endY = h))
                        }
                    }
                    val stroke = Stroke(width = 2.5.dp.toPx(), cap = StrokeCap.Round, join = StrokeJoin.Round)
                    if (p >= 1f) drawPath(path, s.color, style = stroke)
                    else if (p > 0f) {
                        val pm = PathMeasure().apply { setPath(path, false) }
                        val part = Path()
                        pm.getSegment(0f, pm.length * p, part, true)
                        drawPath(part, s.color, style = stroke)
                    }
                    if (n <= 31) pts.forEachIndexed { i, o ->
                        if (o.x > reach + 0.5f) return@forEachIndexed
                        val r = if (selected == i) 5.dp.toPx() else 3.5.dp.toPx()
                        drawCircle(s.color, r, o)
                        drawCircle(dotCenter, r * 0.45f, o)
                    }
                }
            } else {
                val group = slot * 0.7f
                val bw = group / series.size
                val radius = minOf(4.dp.toPx(), (bw - 2f) / 2f).coerceAtLeast(0f)
                series.forEachIndexed { si, s ->
                    val brush = Brush.verticalGradient(listOf(s.color, s.color.copy(alpha = 0.72f)), startY = 0f, endY = h)
                    s.data.forEachIndexed { i, v ->
                        // Gelombang: batang ke-i mulai sedikit setelah batang sebelumnya.
                        val delay = if (n > 1) i.toFloat() / n * 0.45f else 0f
                        val pi = easeOut((p - delay) / 0.55f)
                        if (pi <= 0f) return@forEachIndexed
                        val x = left + slot * i + (slot - group) / 2 + bw * si
                        val y0 = y(0.0)
                        val y1 = y0 + (y(v) - y0) * pi
                        val dim = selected != null && selected != i
                        drawRoundRect(
                            brush, Offset(x + 1f, minOf(y0, y1)), Size((bw - 2f).coerceAtLeast(1f), abs(y1 - y0)),
                            CornerRadius(radius), alpha = if (dim) 0.4f else 1f,
                        )
                    }
                }
            }
        }
        selected?.let { i ->
            Column(Modifier.fillMaxWidth().padding(top = 6.dp)) {
                Text(labels.getOrNull(i) ?: "#${i + 1}", style = TgTheme.type.label(2), color = TgTheme.colors.color)
                series.forEach { s -> s.data.getOrNull(i)?.let { v -> LegendDot(s.color, s.name.ifBlank { "Nilai" }, full(v, money)) } }
            }
        }
    }
}

/**
 * Pie/donut berputar masuk dengan kedalaman 3D: sweep total 0→360° sambil berputar dari -180° ke -90°, kanvas
 * miring rotationX 40°→0 dan skala .85→1 (cameraDistance 12·density). Donut menampilkan total di tengah.
 */
@Composable
private fun PieChart(labels: List<String>, s: Series, pal: List<Color>, donut: Boolean, money: Boolean, heightDp: Int) {
    val values = s.data.map { it.coerceAtLeast(0.0) }
    val total = values.sum()
    val empty = TgTheme.colors.color(4)
    val measurer = rememberTextMeasurer()
    val totalStyle = TgTheme.type.heading(4).merge(TgTheme.type.tabular).copy(color = TgTheme.colors.color)
    val captionStyle = TgTheme.type.body(1).copy(color = TgTheme.colors.colorMuted)
    val reveal = rememberReveal(durationMs = 1000)
    Row(verticalAlignment = Alignment.CenterVertically) {
        Canvas(
            Modifier.size(heightDp.dp.coerceAtMost(180.dp)).then(reveal.modifier).graphicsLayer {
                val p = reveal.progress.value
                rotationX = (1f - p) * 40f
                val sc = 0.85f + 0.15f * p
                scaleX = sc
                scaleY = sc
                cameraDistance = 12f * density
            }.semantics { contentDescription = "Grafik ${if (donut) "donat" else "pai"}, total ${full(total, money)}" },
        ) {
            if (total <= 0) {
                drawCircle(empty)
                return@Canvas
            }
            val p = reveal.progress.value
            val d = size.minDimension
            val gap = if (values.count { it > 0 } > 1 && donut) 1.5f else 0f
            var start = -90f - (1f - p) * 90f
            values.forEachIndexed { i, v ->
                val sweep = (v / total * 360).toFloat() * p
                if (sweep > 0f) {
                    if (donut) drawArc(
                        pal[i % pal.size], start + gap / 2, (sweep - gap).coerceAtLeast(0.1f), useCenter = false,
                        style = Stroke(width = d * 0.18f), topLeft = Offset(d * 0.09f, d * 0.09f), size = Size(d * 0.82f, d * 0.82f),
                    )
                    else drawArc(pal[i % pal.size], start, sweep, useCenter = true)
                }
                start += sweep
            }
            if (donut) {
                val t = measurer.measure(compact(total, money), totalStyle)
                val cap = measurer.measure("Total", captionStyle)
                val blockH = t.size.height + cap.size.height
                if (t.size.width < d * 0.6f) {
                    drawText(cap, topLeft = Offset((size.width - cap.size.width) / 2f, (size.height - blockH) / 2f))
                    drawText(t, topLeft = Offset((size.width - t.size.width) / 2f, (size.height - blockH) / 2f + cap.size.height))
                }
            }
        }
        Spacer(Modifier.width(16.dp))
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(6.dp)) {
            values.forEachIndexed { i, v ->
                val pct = if (total > 0) v / total * 100 else 0.0
                LegendDot(pal[i % pal.size], labels.getOrNull(i) ?: "#${i + 1}", "${full(v, money)} (${NumberFormat.getNumberInstance(Id).apply { maximumFractionDigits = 1 }.format(pct)}%)")
            }
        }
    }
}

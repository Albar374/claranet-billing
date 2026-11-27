package id.pgt.pelanggan.ui.quality

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.ArrowForward
import androidx.compose.material.icons.outlined.Lightbulb
import androidx.compose.material.icons.outlined.NetworkCheck
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import id.pgt.pelanggan.data.ApiException
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.EmptyBox
import id.pgt.pelanggan.ui.common.LocaleID
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.ResultView
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.StatusColors
import id.pgt.pelanggan.ui.common.formatDateTime
import id.pgt.pelanggan.ui.common.parseDate
import id.pgt.pelanggan.ui.common.rememberLoader
import id.pgt.pelanggan.ui.nav.Routes
import java.time.Duration
import java.time.OffsetDateTime
import java.time.format.DateTimeFormatter

/** Ambil data kualitas; server lama (404) / akses ditolak (403) → dianggap fitur mati. */
suspend fun loadQuality(): QualityResponse = try {
    QualityApi.quality()
} catch (e: ApiException) {
    if (e.code == 404 || e.code == 403) QualityResponse(enabled = false) else throw e
}

@Composable
fun QualityScreen(nav: NavController) {
    val loader = rememberLoader { loadQuality() }
    AppScaffold("Kualitas Koneksi", nav) { pad ->
        ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.padding(pad).fillMaxSize()) { q ->
            RefreshBox(loader.refreshing, { loader.reload(silent = true) }, Modifier.fillMaxSize()) {
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
                    verticalArrangement = Arrangement.spacedBy(16.dp),
                ) {
                    if (!q.enabled) {
                        EmptyBox("Fitur Kualitas Koneksi belum tersedia untuk akun Anda.", Icons.Outlined.NetworkCheck,
                            Modifier.fillMaxWidth().padding(top = 48.dp))
                        return@Column
                    }
                    q.openIncident?.let { inc -> IncidentBanner(inc) { nav.navigate(Routes.OUTAGE) } }
                    ScoreCard(q)
                    StatsCard(q)
                    if (q.usage7d.isNotEmpty()) UsageChartCard(q.usage7d)
                    if (q.tips.isNotEmpty()) TipsCard(q.tips)
                    OutlinedButton(onClick = { nav.navigate(Routes.NEW_TICKET) }, modifier = Modifier.fillMaxWidth()) {
                        Text("Masih bermasalah? Laporkan ke kami")
                    }
                }
            }
        }
    }
}

// ── Helper (juga dipakai kartu Beranda) ─────────────────────────────────────
fun qualityScoreColor(score: Double?): Color = when {
    score == null -> Color(0xFF6B7280)
    score >= 80 -> Color(0xFF16A34A)
    score >= 60 -> Color(0xFF0EA5E9)
    score >= 40 -> Color(0xFFD97706)
    else -> Color(0xFFDC2626)
}

fun qualityStatusText(status: String): String = when (status) {
    "online" -> "Online"
    "offline" -> "Offline"
    else -> "Status tidak diketahui"
}

/** Byte → "1,2 GB" (atau MB bila < 1 GB). */
fun formatGb(bytes: Long): String {
    val gb = bytes.coerceAtLeast(0) / 1_073_741_824.0
    return if (gb >= 1 || bytes == 0L) String.format(LocaleID, "%.1f GB", gb)
    else String.format(LocaleID, "%.0f MB", bytes / 1_048_576.0)
}

private fun sinceDuration(iso: String?): String? {
    val t = runCatching { OffsetDateTime.parse(iso) }.getOrNull() ?: return null
    val d = Duration.between(t, OffsetDateTime.now()).takeIf { !it.isNegative } ?: return null
    val days = d.toDays()
    val hours = d.toHours() % 24
    val mins = d.toMinutes() % 60
    return when {
        days > 0 -> "$days hari $hours jam"
        hours > 0 -> "$hours jam $mins menit"
        else -> "$mins menit"
    }
}

// ── Komponen ────────────────────────────────────────────────────────────────
@Composable
private fun IncidentBanner(inc: QualityIncident, onClick: () -> Unit) {
    val (bg, fg) = StatusColors.warning
    SectionCard(onClick = onClick) {
        Row(Modifier.fillMaxWidth().background(bg, RoundedCornerShape(12.dp)).padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Outlined.WarningAmber, null, tint = fg)
            Spacer(Modifier.width(10.dp))
            Column(Modifier.weight(1f)) {
                Text("Ada gangguan di area Anda", color = fg, fontWeight = FontWeight.SemiBold, style = MaterialTheme.typography.bodyMedium)
                Text(inc.title ?: "Tim kami sedang menangani gangguan jaringan.", color = fg, style = MaterialTheme.typography.bodySmall)
            }
            Icon(Icons.AutoMirrored.Outlined.ArrowForward, null, tint = fg)
        }
    }
}

@Composable
private fun ScoreCard(q: QualityResponse) {
    val (bg, fg) = when (q.status) {
        "online" -> StatusColors.success
        "offline" -> StatusColors.danger
        else -> StatusColors.neutral
    }
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text("Status koneksi", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
            Row(Modifier.background(bg, RoundedCornerShape(50)).padding(horizontal = 10.dp, vertical = 3.dp), verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(8.dp).background(fg, CircleShape))
                Spacer(Modifier.width(6.dp))
                Text(qualityStatusText(q.status), color = fg, style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.SemiBold)
            }
        }
        if (q.status == "online" && !q.onlineSince.isNullOrBlank()) {
            val dur = sinceDuration(q.onlineSince)
            Text(
                "Tersambung sejak ${formatDateTime(q.onlineSince)}" + (dur?.let { " ($it)" } ?: ""),
                style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
        } else if (q.status == "offline") {
            Text("Internet Anda sedang tidak tersambung. Coba restart modem di menu Perangkat.",
                style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        Spacer(Modifier.height(16.dp))
        ScoreGauge(q.score, q.label, Modifier.align(Alignment.CenterHorizontally))
    }
}

@Composable
private fun ScoreGauge(score: Double?, label: String?, modifier: Modifier = Modifier) {
    val color = qualityScoreColor(score)
    val track = MaterialTheme.colorScheme.surfaceVariant
    val fraction = ((score ?: 0.0) / 100.0).toFloat().coerceIn(0f, 1f)
    Box(modifier.size(180.dp), contentAlignment = Alignment.Center) {
        Canvas(Modifier.fillMaxSize().padding(10.dp)) {
            val stroke = 16.dp.toPx()
            val inset = stroke / 2
            val arcSize = Size(size.width - stroke, size.height - stroke)
            val topLeft = Offset(inset, inset)
            drawArc(track, startAngle = 150f, sweepAngle = 240f, useCenter = false, topLeft = topLeft, size = arcSize,
                style = Stroke(stroke, cap = StrokeCap.Round))
            if (score != null && fraction > 0f) drawArc(color, startAngle = 150f, sweepAngle = 240f * fraction, useCenter = false,
                topLeft = topLeft, size = arcSize, style = Stroke(stroke, cap = StrokeCap.Round))
        }
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
            Text(score?.let { "${it.toInt()}" } ?: "–", style = MaterialTheme.typography.displaySmall, fontWeight = FontWeight.Bold, color = color)
            Text(label ?: if (score == null) "Belum ada data" else "", style = MaterialTheme.typography.labelLarge,
                color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
        }
    }
}

@Composable
private fun StatsCard(q: QualityResponse) {
    SectionCard {
        Text("7 hari terakhir", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
        Spacer(Modifier.height(12.dp))
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            StatBox("Putus koneksi", "${q.disconnects7d}x", if (q.disconnects7d > 5) Color(0xFFDC2626) else null, Modifier.weight(1f))
            StatBox("Waktu aktif", q.uptimePct7d?.let { String.format(LocaleID, "%.1f%%", it) } ?: "–", null, Modifier.weight(1f))
        }
    }
}

@Composable
private fun StatBox(label: String, value: String, valueColor: Color?, modifier: Modifier) {
    Column(modifier.background(MaterialTheme.colorScheme.surfaceVariant, RoundedCornerShape(12.dp)).padding(12.dp)) {
        Text(label, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Text(value, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold,
            color = valueColor ?: MaterialTheme.colorScheme.onSurface)
    }
}

private val DAY = DateTimeFormatter.ofPattern("EEE", LocaleID)

@Composable
private fun UsageChartCard(days: List<QualityUsageDay>) {
    val down = MaterialTheme.colorScheme.primary
    val up = MaterialTheme.colorScheme.tertiary
    val max = days.maxOf { it.total }.coerceAtLeast(1)
    SectionCard {
        Text("Pemakaian 7 hari", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
        Text("Total ${formatGb(days.sumOf { it.total })}", style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant)
        Spacer(Modifier.height(12.dp))
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.Bottom) {
            days.forEach { d ->
                Column(Modifier.weight(1f), horizontalAlignment = Alignment.CenterHorizontally) {
                    Text(String.format(LocaleID, "%.1f", d.total / 1_073_741_824.0), style = MaterialTheme.typography.labelSmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 1)
                    Spacer(Modifier.height(4.dp))
                    Canvas(Modifier.fillMaxWidth().height(110.dp)) {
                        val barW = size.width * 0.7f
                        val x = (size.width - barW) / 2
                        val hDown = size.height * (d.downloadBytes.coerceAtLeast(0).toFloat() / max)
                        val hUp = size.height * (d.uploadBytes.coerceAtLeast(0).toFloat() / max)
                        val r = CornerRadius(4.dp.toPx())
                        if (hDown > 0f) drawRoundRect(down, Offset(x, size.height - hDown), Size(barW, hDown), r)
                        if (hUp > 0f) drawRoundRect(up, Offset(x, size.height - hDown - hUp), Size(barW, hUp), r)
                    }
                    Spacer(Modifier.height(4.dp))
                    Text(parseDate(d.date)?.format(DAY) ?: d.date.takeLast(2), style = MaterialTheme.typography.labelSmall, maxLines = 1)
                }
            }
        }
        Spacer(Modifier.height(10.dp))
        Row(verticalAlignment = Alignment.CenterVertically) {
            Legend(down, "Unduh")
            Spacer(Modifier.width(16.dp))
            Legend(up, "Unggah")
            Spacer(Modifier.weight(1f))
            Text("dalam GB", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

@Composable
private fun Legend(color: Color, label: String) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Box(Modifier.size(10.dp).background(color, RoundedCornerShape(2.dp)))
        Spacer(Modifier.width(6.dp))
        Text(label, style = MaterialTheme.typography.labelSmall)
    }
}

@Composable
private fun TipsCard(tips: List<String>) {
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Outlined.Lightbulb, null, tint = MaterialTheme.colorScheme.primary)
            Spacer(Modifier.width(8.dp))
            Text("Tips", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
        }
        Spacer(Modifier.height(8.dp))
        tips.filter { it.isNotBlank() }.forEach { t ->
            Row(Modifier.padding(vertical = 3.dp)) {
                Text("•", Modifier.width(16.dp), style = MaterialTheme.typography.bodyMedium)
                Text(t, style = MaterialTheme.typography.bodyMedium)
            }
        }
    }
}

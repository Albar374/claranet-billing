package id.pgt.pelanggan.ui.info

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.OpenInNew
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.EmptyBox
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.ResultView
import id.pgt.pelanggan.ui.common.StatusColors
import id.pgt.pelanggan.ui.common.formatDateTime
import id.pgt.pelanggan.ui.common.openUrl
import id.pgt.pelanggan.ui.common.rememberLoader

/** Warna aksen per severity: (garis/aksen, latar label, teks label). */
private fun severityColors(severity: String?): Triple<Color, Color, Color> = when (severity) {
    "critical" -> Triple(Color(0xFFDC2626), StatusColors.danger.first, StatusColors.danger.second)
    "major" -> Triple(Color(0xFFEA580C), Color(0xFFFFEDD5), Color(0xFF9A3412))
    "minor" -> Triple(Color(0xFFF59E0B), StatusColors.warning.first, StatusColors.warning.second)
    "maintenance" -> Triple(Color(0xFF2563EB), StatusColors.info.first, StatusColors.info.second)
    else -> Triple(Color(0xFF6B7280), StatusColors.neutral.first, StatusColors.neutral.second)
}

private fun severityFallback(s: String?) = when (s) {
    "critical" -> "Kritis"; "major" -> "Mayor"; "minor" -> "Minor"; "maintenance" -> "Pemeliharaan"; else -> "Gangguan"
}

@Composable
fun OutageScreen(nav: NavController) {
    val loader = rememberLoader { InfoApi.incidents() }
    val context = LocalContext.current
    AppScaffold("Info Gangguan", nav) { pad ->
        ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.padding(pad).fillMaxSize()) { res ->
            RefreshBox(loader.refreshing, { loader.reload(silent = true) }, Modifier.padding(pad).fillMaxSize()) {
                LazyColumn(
                    Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    if (res.items.isEmpty()) item("empty") {
                        EmptyBox(
                            "Semua layanan normal.\nTidak ada gangguan atau pemeliharaan yang sedang berlangsung.",
                            Icons.Outlined.CheckCircle, Modifier.fillMaxWidth().padding(top = 48.dp),
                        )
                    }
                    items(res.items, key = { it.id }) { IncidentCard(it) }
                    val statusUrl = res.statusPageUrl
                    if (!statusUrl.isNullOrBlank()) item("status") {
                        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
                            OutlinedButton(onClick = { openUrl(context, statusUrl) }) {
                                Icon(Icons.AutoMirrored.Outlined.OpenInNew, null, Modifier.size(18.dp))
                                Spacer(Modifier.width(6.dp))
                                Text("Lihat halaman status")
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun IncidentCard(i: Incident) {
    val (accent, labelBg, labelFg) = severityColors(i.severity)
    Card(
        Modifier.fillMaxWidth(), shape = RoundedCornerShape(16.dp),
        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
        elevation = CardDefaults.cardElevation(1.dp),
    ) {
        Row(Modifier.height(IntrinsicSize.Min)) {
            Box(Modifier.width(5.dp).fillMaxHeight().background(accent))
            Column(Modifier.padding(16.dp).weight(1f)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Pill(i.severityLabel ?: severityFallback(i.severity), labelBg, labelFg)
                    if (i.affectsMe) {
                        Spacer(Modifier.width(6.dp))
                        Pill("Mempengaruhi Anda", Color(0xFFDC2626), Color.White)
                    }
                    Spacer(Modifier.weight(1f))
                    i.code?.let { Text(it, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                }
                Spacer(Modifier.height(8.dp))
                Text(i.title, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                i.statusLabel?.let {
                    Text(it, style = MaterialTheme.typography.labelMedium, color = accent, fontWeight = FontWeight.SemiBold)
                }
                if (!i.message.isNullOrBlank()) {
                    Spacer(Modifier.height(6.dp))
                    Text(i.message, style = MaterialTheme.typography.bodyMedium)
                }
                Spacer(Modifier.height(8.dp))
                Text(
                    (if (i.isMaintenance) "Mulai " else "Terjadi ") + formatDateTime(i.startedAt),
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(Icons.Outlined.Schedule, null, Modifier.size(14.dp), tint = MaterialTheme.colorScheme.onSurfaceVariant)
                    Spacer(Modifier.width(4.dp))
                    Text(
                        "Estimasi selesai: " + (i.estimatedEnd?.let { formatDateTime(it) } ?: "belum diketahui"),
                        style = MaterialTheme.typography.bodySmall, fontWeight = FontWeight.Medium,
                    )
                }
                if (!i.updatedAt.isNullOrBlank()) {
                    Text("Diperbarui ${formatDateTime(i.updatedAt)}", style = MaterialTheme.typography.labelSmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
        }
    }
}

@Composable
private fun Pill(text: String, bg: Color, fg: Color) {
    Text(
        text, color = fg, style = MaterialTheme.typography.labelSmall, fontWeight = FontWeight.SemiBold,
        modifier = Modifier.background(bg, RoundedCornerShape(50)).padding(horizontal = 8.dp, vertical = 2.dp),
    )
}

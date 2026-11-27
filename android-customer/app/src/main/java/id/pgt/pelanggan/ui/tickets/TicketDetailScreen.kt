package id.pgt.pelanggan.ui.tickets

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
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.Send
import androidx.compose.material.icons.automirrored.outlined.Chat
import androidx.compose.material.icons.outlined.Call
import androidx.compose.material.icons.outlined.Engineering
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.OutlinedButton
import androidx.compose.runtime.LaunchedEffect
import id.pgt.pelanggan.ui.common.StatusColors
import id.pgt.pelanggan.ui.common.dialPhone
import id.pgt.pelanggan.ui.common.openWhatsApp
import kotlinx.coroutines.delay
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.safeCall
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.ResultView
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.StatusBadge
import id.pgt.pelanggan.ui.common.formatDateTime
import id.pgt.pelanggan.ui.common.rememberLoader
import id.pgt.pelanggan.ui.common.toast
import kotlinx.coroutines.launch

private val STEPS = listOf("open" to "Dibuka", "in_progress" to "Diproses", "resolved" to "Selesai")

private fun priorityLabel(p: String?) = when (p) {
    "low" -> "Rendah"; "medium" -> "Sedang"; "high" -> "Tinggi"; "critical" -> "Kritis"; else -> null
}

@Composable
fun TicketDetailScreen(nav: NavController, ticketId: Long) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val loader = rememberLoader(ticketId) { TicketApi.ticket(ticketId) }
    // Teknisi dalam perjalanan → muat ulang diam-diam tiap menit agar status/ETA terbaru tampil.
    val techStatus = (loader.result as? ApiResult.Success)?.data?.technician?.status
    LaunchedEffect(techStatus) {
        while (techStatus == "on_the_way" || techStatus == "assigned") {
            delay(60_000)
            loader.reload(silent = true)
        }
    }
    var message by rememberSaveable { mutableStateOf("") }
    var sending by rememberSaveable { mutableStateOf(false) }

    val title = (loader.result as? ApiResult.Success)?.data?.ticketNumber ?: "Detail Tiket"
    AppScaffold(title, nav) { pad ->
        ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.padding(pad).fillMaxSize()) { t ->
            Column(Modifier.padding(pad).fillMaxSize().imePadding()) {
                RefreshBox(loader.refreshing, { loader.reload(silent = true) }, Modifier.weight(1f).fillMaxWidth()) {
                    LazyColumn(
                        Modifier.fillMaxSize(),
                        contentPadding = PaddingValues(16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp),
                    ) {
                        item("header") { Header(t) }
                        t.technician?.let { tech -> item("technician") { TechnicianCard(tech) } }
                        if (t.isClosed || t.status == "resolved") item("survey") { PendingSurveys(ticketId = t.id) }
                        item("progress-title") {
                            Text("Riwayat penanganan", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold,
                                modifier = Modifier.padding(top = 4.dp))
                        }
                        if (t.progresses.isEmpty()) item("no-progress") {
                            Text("Belum ada pembaruan. Tim kami akan segera menindaklanjuti.",
                                style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        } else {
                            // Terbaru di atas.
                            val list = t.progresses.sortedByDescending { it.createdAt.orEmpty() }
                            itemsIndexed(list, key = { _, p -> p.id }) { i, p -> TimelineItem(p, first = i == 0, last = i == list.lastIndex) }
                        }
                    }
                }
                if (!t.isClosed) {
                    HorizontalDivider()
                    Surface(color = MaterialTheme.colorScheme.surface) {
                        Row(Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) {
                            OutlinedTextField(
                                value = message, onValueChange = { if (it.length <= 1000) message = it },
                                placeholder = { Text("Tulis tanggapan / info tambahan…") },
                                modifier = Modifier.weight(1f), maxLines = 4,
                            )
                            Spacer(Modifier.width(8.dp))
                            if (sending) CircularProgressIndicator(Modifier.size(28.dp), strokeWidth = 2.dp)
                            else IconButton(
                                enabled = message.isNotBlank(),
                                onClick = {
                                    sending = true
                                    scope.launch {
                                        when (val r = safeCall { TicketApi.addProgress(t.id, message.trim()) }) {
                                            is ApiResult.Success -> { message = ""; loader.reload(silent = true) }
                                            is ApiResult.Error -> toast(context, r.message)
                                        }
                                        sending = false
                                    }
                                },
                            ) { Icon(Icons.AutoMirrored.Filled.Send, "Kirim", tint = MaterialTheme.colorScheme.primary) }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun Header(t: Ticket) {
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(t.ticketNumber ?: "#${t.id}", style = MaterialTheme.typography.labelLarge,
                color = MaterialTheme.colorScheme.primary, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
            StatusBadge(t.status)
        }
        Spacer(Modifier.height(6.dp))
        Text(t.title ?: t.complaintType ?: "Tiket gangguan", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
        Spacer(Modifier.height(8.dp))
        InfoLine("Jenis", t.complaintType)
        InfoLine("Prioritas", priorityLabel(t.priority))
        InfoLine("Dibuat", formatDateTime(t.createdAt))
        if (t.closedAt != null) InfoLine("Ditutup", formatDateTime(t.closedAt))
        if (t.technicians.isNotEmpty() && t.technician == null) {
            Spacer(Modifier.height(4.dp))
            Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(Icons.Outlined.Engineering, null, Modifier.size(18.dp), tint = MaterialTheme.colorScheme.onSurfaceVariant)
                Spacer(Modifier.width(6.dp))
                Text("Teknisi: " + t.technicians.joinToString { it.name }, style = MaterialTheme.typography.bodySmall)
            }
        }
        if (!t.description.isNullOrBlank()) {
            Spacer(Modifier.height(10.dp))
            Text(t.description, style = MaterialTheme.typography.bodyMedium)
        }
        Spacer(Modifier.height(14.dp))
        StatusSteps(t)
    }
}

private fun techStatusLabel(s: String): String = when (s) {
    "assigned" -> "Ditugaskan"
    "on_the_way" -> "Menuju lokasi"
    "arrived" -> "Tiba di lokasi"
    "working" -> "Dikerjakan"
    "done" -> "Selesai"
    else -> s.replace('_', ' ').replaceFirstChar { it.uppercase() }
}

@Composable
private fun TechnicianCard(tech: TechnicianVisit) {
    val context = LocalContext.current
    val (bg, fg) = when (tech.status) {
        "on_the_way" -> StatusColors.warning
        "arrived", "working" -> StatusColors.info
        "done" -> StatusColors.success
        else -> StatusColors.neutral
    }
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(44.dp).background(MaterialTheme.colorScheme.primaryContainer, CircleShape), contentAlignment = Alignment.Center) {
                Icon(Icons.Outlined.Engineering, null, tint = MaterialTheme.colorScheme.primary)
            }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text("Teknisi", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(tech.name?.takeIf { it.isNotBlank() } ?: "Teknisi kami", style = MaterialTheme.typography.titleMedium,
                    fontWeight = FontWeight.SemiBold)
            }
            Text(techStatusLabel(tech.status), Modifier.background(bg, RoundedCornerShape(50)).padding(horizontal = 10.dp, vertical = 3.dp),
                color = fg, style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.SemiBold)
        }
        if (tech.status == "on_the_way") {
            Spacer(Modifier.height(10.dp))
            val eta = tech.etaMinutes?.takeIf { it > 0 }
            Text(
                if (eta != null) "Perkiraan tiba ±$eta menit" else "Teknisi sedang menuju lokasi Anda",
                style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold, color = MaterialTheme.colorScheme.primary,
            )
            tech.onTheWayAt?.takeIf { it.isNotBlank() }?.let {
                Text("Berangkat ${formatDateTime(it)}", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        }
        val phone = tech.phone?.filter { it.isDigit() }?.takeIf { it.length >= 8 }
        if (phone != null && tech.status != "done") {
            Spacer(Modifier.height(12.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedButton(onClick = { dialPhone(context, "+" + (if (phone.startsWith("0")) "62" + phone.drop(1) else phone)) },
                    modifier = Modifier.weight(1f)) {
                    Icon(Icons.Outlined.Call, null, Modifier.size(18.dp))
                    Spacer(Modifier.width(6.dp))
                    Text("Telepon")
                }
                OutlinedButton(onClick = { openWhatsApp(context, phone) }, modifier = Modifier.weight(1f)) {
                    Icon(Icons.AutoMirrored.Outlined.Chat, null, Modifier.size(18.dp))
                    Spacer(Modifier.width(6.dp))
                    Text("WhatsApp")
                }
            }
        }
    }
}

@Composable
private fun InfoLine(label: String, value: String?) {
    if (value.isNullOrBlank()) return
    Row(Modifier.padding(vertical = 1.dp)) {
        Text(label, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.width(80.dp))
        Text(value, style = MaterialTheme.typography.bodySmall)
    }
}

/** Langkah status Dibuka → Diproses → Selesai. */
@Composable
private fun StatusSteps(t: Ticket) {
    val current = when {
        t.status == "cancelled" -> -1
        t.isClosed || t.status == "resolved" -> 2
        t.status == "in_progress" || t.status == "assigned" -> 1
        else -> 0
    }
    if (current < 0) return
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
        STEPS.forEachIndexed { i, (_, label) ->
            val done = i <= current
            val color = if (done) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.outlineVariant
            Column(horizontalAlignment = Alignment.CenterHorizontally) {
                Box(Modifier.size(14.dp).background(color, CircleShape))
                Spacer(Modifier.height(4.dp))
                Text(label, style = MaterialTheme.typography.labelSmall,
                    color = if (done) MaterialTheme.colorScheme.onSurface else MaterialTheme.colorScheme.onSurfaceVariant)
            }
            if (i < STEPS.lastIndex) {
                Box(
                    Modifier.weight(1f).padding(horizontal = 4.dp).padding(bottom = 18.dp).height(2.dp)
                        .background(if (i < current) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.outlineVariant)
                )
            }
        }
    }
}

@Composable
private fun TimelineItem(p: TicketProgress, first: Boolean, last: Boolean) {
    val dot = if (p.fromCustomer) MaterialTheme.colorScheme.tertiary else MaterialTheme.colorScheme.primary
    val line = MaterialTheme.colorScheme.outlineVariant
    Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min)) {
        Column(Modifier.width(20.dp).fillMaxHeight(), horizontalAlignment = Alignment.CenterHorizontally) {
            Box(Modifier.width(2.dp).height(6.dp).background(if (first) Color.Transparent else line))
            Box(Modifier.size(12.dp).background(dot, CircleShape))
            Box(Modifier.width(2.dp).weight(1f).background(if (last) Color.Transparent else line))
        }
        Spacer(Modifier.width(10.dp))
        SectionCard(Modifier.padding(bottom = 4.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(
                    if (p.fromCustomer) "Anda" else p.actorName ?: "Petugas",
                    style = MaterialTheme.typography.labelLarge, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f),
                )
                Text(formatDateTime(p.createdAt), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            if (!p.message.isNullOrBlank()) {
                Spacer(Modifier.height(4.dp))
                Text(p.message, style = MaterialTheme.typography.bodyMedium)
            }
        }
    }
}

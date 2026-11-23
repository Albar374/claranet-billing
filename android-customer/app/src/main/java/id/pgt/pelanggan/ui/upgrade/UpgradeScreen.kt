package id.pgt.pelanggan.ui.upgrade

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.CalendarMonth
import androidx.compose.material.icons.outlined.PauseCircle
import androidx.compose.material.icons.outlined.SwapVert
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.SelectableDates
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberDatePickerState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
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
import id.pgt.pelanggan.ui.common.EmptyBox
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.ResultView
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.StatusBadge
import id.pgt.pelanggan.ui.common.formatDate
import id.pgt.pelanggan.ui.common.formatDateTime
import id.pgt.pelanggan.ui.common.rememberLoader
import id.pgt.pelanggan.ui.common.rupiah
import id.pgt.pelanggan.ui.common.toast
import id.pgt.pelanggan.ui.nav.Routes
import kotlinx.coroutines.launch
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneOffset

@Composable
fun UpgradeScreen(nav: NavController) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val loader = rememberLoader { UpgradeApi.index() }
    var choose by remember { mutableStateOf<PackageOption?>(null) }
    var cancelReq by remember { mutableStateOf<ChangeRequest?>(null) }
    var cancelHold by remember { mutableStateOf<SubscriptionHold?>(null) }
    var holdForm by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }

    fun run(block: suspend () -> String?) {
        busy = true
        scope.launch {
            when (val r = safeCall { block() }) {
                is ApiResult.Success -> r.data?.let { toast(context, it) }
                is ApiResult.Error -> toast(context, r.message)
            }
            busy = false
            loader.reload(silent = true)
        }
    }

    AppScaffold("Ubah Paket", nav) { pad ->
        ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.padding(pad).fillMaxSize()) { d ->
            val pending = d.requests.firstOrNull { it.status == "pending" }
            val openHold = d.holds.firstOrNull { it.status in setOf("pending", "scheduled", "active") }
            val options = d.options.filter { d.allowDowngrade || it.direction != "downgrade" }
            RefreshBox(loader.refreshing, { loader.reload(silent = true) }, Modifier.fillMaxSize()) {
                LazyColumn(
                    Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    item { CurrentCard(d.currentPackage) }
                    pending?.let { p -> item { PendingCard(p, busy) { cancelReq = p } } }

                    if (!d.enabled) item {
                        SectionCard { Text("Pengajuan ubah paket lewat aplikasi sedang tidak tersedia. Hubungi CS kami untuk mengubah paket.",
                            color = MaterialTheme.colorScheme.onSurfaceVariant) }
                    } else {
                        item { Title(if (d.allowDowngrade) "Pilih paket baru" else "Pilih paket upgrade") }
                        if (options.isEmpty()) item {
                            SectionCard { Text("Belum ada paket lain yang bisa dipilih.", color = MaterialTheme.colorScheme.onSurfaceVariant) }
                        }
                        items(options, key = { "o${it.id}" }) { o ->
                            OptionCard(o, d.currentPackage, enabled = pending == null && !busy) { choose = o }
                        }
                    }

                    val history = d.requests.filter { it.id != pending?.id }
                    if (history.isNotEmpty()) {
                        item { Title("Riwayat pengajuan") }
                        items(history, key = { "r${it.id}" }) { RequestRow(it) }
                    }

                    if (d.holdEnabled || d.holds.isNotEmpty()) {
                        item { Title("Cuti berlangganan") }
                        item {
                            HoldSection(d, openHold, busy,
                                onRequest = { holdForm = true },
                                onCancel = { cancelHold = it })
                        }
                    }
                    if (!d.enabled && !d.holdEnabled && d.requests.isEmpty() && d.holds.isEmpty()) item {
                        Column {
                            EmptyBox("Hubungi CS kami untuk perubahan layanan.", Icons.Outlined.SwapVert, Modifier.fillMaxWidth())
                            TextButton(onClick = { nav.navigate(Routes.CONTACT) }, modifier = Modifier.fillMaxWidth()) { Text("Hubungi kami") }
                        }
                    }
                }
            }

            choose?.let { o ->
                RequestDialog(o, d.currentPackage, onDismiss = { choose = null }) { note ->
                    choose = null
                    run { UpgradeApi.request(o.id, note).message }
                }
            }
            if (holdForm) HoldDialog(d.holdMaxMonths, onDismiss = { holdForm = false }) { months, start, reason ->
                holdForm = false
                run { UpgradeApi.hold(months, start, reason).message }
            }
        }
    }

    cancelReq?.let { r ->
        ConfirmDialog("Batalkan pengajuan?", "Pengajuan pindah ke ${r.toPackage ?: "paket baru"} akan dibatalkan.",
            confirm = "Batalkan pengajuan", onDismiss = { cancelReq = null }) {
            cancelReq = null
            run { UpgradeApi.cancel(r.id).message }
        }
    }
    cancelHold?.let { h ->
        ConfirmDialog("Batalkan cuti?", "Pengajuan cuti ${h.months} bulan mulai ${formatDate(h.startDate)} akan dibatalkan.",
            confirm = "Batalkan cuti", onDismiss = { cancelHold = null }) {
            cancelHold = null
            run { UpgradeApi.cancelHold(h.id).message }
        }
    }
}

@Composable
private fun Title(text: String) {
    Text(text, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold, modifier = Modifier.padding(top = 4.dp))
}

@Composable
private fun CurrentCard(p: CurrentPackage?) {
    SectionCard {
        Text("Paket Anda saat ini", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Text(p?.name ?: "-", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
        if (p != null) Text("${rupiah(p.price)} / bulan", style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.primary)
    }
}

@Composable
private fun PendingCard(r: ChangeRequest, busy: Boolean, onCancel: () -> Unit) {
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text("Pengajuan sedang diproses", Modifier.weight(1f), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
            StatusBadge(r.status, label = r.statusLabel)
        }
        Spacer(Modifier.height(6.dp))
        Text("${r.fromPackage ?: "-"} → ${r.toPackage ?: "-"}", style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.Medium)
        Text("Diajukan ${formatDateTime(r.createdAt)}", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        if (r.prorataAmount > 0) Text("Biaya prorata ${rupiah(r.prorataAmount)}", style = MaterialTheme.typography.bodySmall)
        Spacer(Modifier.height(8.dp))
        OutlinedButton(onClick = onCancel, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text("Batalkan pengajuan") }
    }
}

private fun diffLabel(o: PackageOption, current: CurrentPackage?): String? {
    val cur = current ?: return null
    val diff = o.price - cur.price
    return when {
        diff > 0 -> "+${rupiah(diff)} / bulan"
        diff < 0 -> "−${rupiah(-diff)} / bulan"
        else -> "Harga sama"
    }
}

@Composable
private fun OptionCard(o: PackageOption, current: CurrentPackage?, enabled: Boolean, onChoose: () -> Unit) {
    val up = o.direction != "downgrade"
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text(o.name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                o.speed?.takeIf { it.isNotBlank() }?.let {
                    Text(it, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
            Column(horizontalAlignment = Alignment.End) {
                Text(rupiah(o.price), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = MaterialTheme.colorScheme.primary)
                diffLabel(o, current)?.let {
                    Text(it, style = MaterialTheme.typography.bodySmall, color = if (up) Color(0xFFD97706) else Color(0xFF16A34A))
                }
            }
        }
        o.description?.takeIf { it.isNotBlank() }?.let {
            Spacer(Modifier.height(4.dp))
            Text(it, style = MaterialTheme.typography.bodySmall)
        }
        if (o.prorataAmount > 0) {
            Spacer(Modifier.height(4.dp))
            Text(
                "Biaya prorata bulan ini ${rupiah(o.prorataAmount)}" +
                    if (o.totalDays > 0) " (sisa ${o.remainingDays} dari ${o.totalDays} hari)" else "",
                style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
        }
        Spacer(Modifier.height(10.dp))
        Button(onClick = onChoose, enabled = enabled, modifier = Modifier.fillMaxWidth()) {
            Text(if (up) "Upgrade ke paket ini" else "Pindah ke paket ini")
        }
    }
}

@Composable
private fun RequestRow(r: ChangeRequest) {
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text("${r.fromPackage ?: "-"} → ${r.toPackage ?: "-"}", style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.Medium)
                Text(formatDateTime(r.createdAt), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            StatusBadge(changeStatus(r.status), label = r.statusLabel)
        }
        r.adminNote?.takeIf { it.isNotBlank() }?.let {
            Spacer(Modifier.height(4.dp))
            Text("Catatan: $it", style = MaterialTheme.typography.bodySmall)
        }
    }
}

private fun changeStatus(s: String) = when (s) {
    "applied", "approved" -> "done"
    "rejected" -> "cancelled"
    else -> s
}

@Composable
private fun HoldSection(d: UpgradeData, open: SubscriptionHold?, busy: Boolean, onRequest: () -> Unit, onCancel: (SubscriptionHold) -> Unit) {
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Outlined.PauseCircle, null, tint = MaterialTheme.colorScheme.primary)
            Spacer(Modifier.width(10.dp))
            Text(
                "Berhenti sementara 1–${d.holdMaxMonths} bulan (mis. mudik/renovasi) tanpa memutus langganan.",
                style = MaterialTheme.typography.bodySmall, modifier = Modifier.weight(1f),
            )
        }
        d.holds.forEach { h ->
            Spacer(Modifier.height(10.dp))
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text("${h.months} bulan · ${formatDate(h.startDate)} – ${formatDate(h.endDate)}",
                        style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.Medium)
                    h.reason?.takeIf { it.isNotBlank() }?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                    h.adminNote?.takeIf { it.isNotBlank() }?.let { Text("Catatan: $it", style = MaterialTheme.typography.bodySmall) }
                }
                StatusBadge(holdStatus(h.status), label = h.statusLabel)
            }
            if (h.status == "pending" || h.status == "scheduled") {
                TextButton(onClick = { onCancel(h) }, enabled = !busy) { Text("Batalkan cuti") }
            }
        }
        if (d.holdEnabled && open == null) {
            Spacer(Modifier.height(10.dp))
            OutlinedButton(onClick = onRequest, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text("Ajukan cuti berlangganan") }
        }
    }
}

private fun holdStatus(s: String) = when (s) {
    "scheduled" -> "pending"
    "active" -> "in_progress"
    "ended", "finished", "completed" -> "done"
    "rejected" -> "cancelled"
    else -> s
}

@Composable
private fun RequestDialog(o: PackageOption, current: CurrentPackage?, onDismiss: () -> Unit, onConfirm: (String?) -> Unit) {
    var note by remember { mutableStateOf("") }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(if (o.direction == "downgrade") "Pindah paket?" else "Upgrade paket?") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text("${current?.name ?: "Paket saat ini"} → ${o.name}", fontWeight = FontWeight.SemiBold)
                Text("Harga baru ${rupiah(o.price)} / bulan" + (diffLabel(o, current)?.let { " ($it)" } ?: "") + ".")
                if (o.prorataAmount > 0) Text("Biaya prorata bulan ini ${rupiah(o.prorataAmount)} akan ditagihkan.")
                OutlinedTextField(
                    value = note, onValueChange = { note = it.take(500) },
                    label = { Text("Catatan (opsional)") }, modifier = Modifier.fillMaxWidth(), maxLines = 3,
                )
            }
        },
        confirmButton = { Button(onClick = { onConfirm(note.trim().ifEmpty { null }) }) { Text("Ajukan") } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Batal") } },
    )
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun HoldDialog(maxMonths: Int, onDismiss: () -> Unit, onConfirm: (Int, String, String?) -> Unit) {
    val max = maxMonths.coerceIn(1, 12)
    var months by remember { mutableIntStateOf(1) }
    var start by remember { mutableStateOf(LocalDate.now().plusDays(1)) }
    var reason by remember { mutableStateOf("") }
    var picking by remember { mutableStateOf(false) }

    if (picking) {
        val today = LocalDate.now()
        val state = rememberDatePickerState(
            initialSelectedDateMillis = start.atStartOfDay(ZoneOffset.UTC).toInstant().toEpochMilli(),
            selectableDates = object : SelectableDates {
                override fun isSelectableDate(utcTimeMillis: Long): Boolean {
                    val d = Instant.ofEpochMilli(utcTimeMillis).atZone(ZoneOffset.UTC).toLocalDate()
                    return !d.isBefore(today) && !d.isAfter(today.plusDays(60))
                }
            },
        )
        DatePickerDialog(
            onDismissRequest = { picking = false },
            confirmButton = {
                TextButton(onClick = {
                    state.selectedDateMillis?.let { start = Instant.ofEpochMilli(it).atZone(ZoneOffset.UTC).toLocalDate() }
                    picking = false
                }) { Text("Pilih") }
            },
            dismissButton = { TextButton(onClick = { picking = false }) { Text("Batal") } },
        ) { DatePicker(state) }
        return
    }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Ajukan cuti berlangganan") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                Text("Lama cuti", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Row(verticalAlignment = Alignment.CenterVertically) {
                    OutlinedButton(onClick = { if (months > 1) months-- }, enabled = months > 1) { Text("−") }
                    Text("$months bulan", Modifier.weight(1f), style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.SemiBold, textAlign = androidx.compose.ui.text.style.TextAlign.Center)
                    OutlinedButton(onClick = { if (months < max) months++ }, enabled = months < max) { Text("+") }
                }
                Text("Mulai tanggal", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                OutlinedButton(onClick = { picking = true }, modifier = Modifier.fillMaxWidth()) {
                    Icon(Icons.Outlined.CalendarMonth, null, Modifier.size(18.dp))
                    Spacer(Modifier.width(8.dp))
                    Text(formatDate(start.toString(), long = true))
                }
                OutlinedTextField(
                    value = reason, onValueChange = { reason = it.take(500) },
                    label = { Text("Alasan (opsional)") }, modifier = Modifier.fillMaxWidth(), maxLines = 3,
                )
                Text("Pengajuan akan diperiksa admin. Tagihan yang sudah jatuh tempo harus dilunasi dulu.",
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        },
        confirmButton = { Button(onClick = { onConfirm(months, start.toString(), reason.trim().ifEmpty { null }) }) { Text("Ajukan") } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Batal") } },
    )
}

@Composable
private fun ConfirmDialog(title: String, text: String, confirm: String, onDismiss: () -> Unit, onConfirm: () -> Unit) {
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(title) },
        text = { Text(text) },
        confirmButton = { Button(onClick = onConfirm) { Text(confirm) } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Tutup") } },
    )
}

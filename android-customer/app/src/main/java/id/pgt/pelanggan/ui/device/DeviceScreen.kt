package id.pgt.pelanggan.ui.device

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
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Cable
import androidx.compose.material.icons.outlined.Devices
import androidx.compose.material.icons.outlined.Edit
import androidx.compose.material.icons.outlined.Headset
import androidx.compose.material.icons.outlined.RestartAlt
import androidx.compose.material.icons.outlined.SettingsInputAntenna
import androidx.compose.material.icons.outlined.Router
import androidx.compose.material.icons.outlined.Visibility
import androidx.compose.material.icons.outlined.VisibilityOff
import androidx.compose.material.icons.outlined.Wifi
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.safeCall
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.EmptyBox
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.ResultView
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.StatusColors
import id.pgt.pelanggan.ui.common.formatDateTime
import id.pgt.pelanggan.ui.common.rememberLoader
import id.pgt.pelanggan.ui.common.toast
import id.pgt.pelanggan.ui.nav.Routes
import kotlinx.coroutines.async
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.launch
import java.time.Duration
import java.time.LocalDateTime
import java.time.format.DateTimeFormatter
import java.util.Locale

private data class DeviceData(val device: DeviceResponse, val usage: UsageInfo?)

@Composable
fun DeviceScreen(nav: NavController) {
    val loader = rememberLoader {
        coroutineScope {
            val usage = async { runCatching { DeviceApi.usage() }.getOrNull() }
            DeviceData(DeviceApi.device(), usage.await())
        }
    }
    AppScaffold("Perangkat") { pad ->
        ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.padding(pad).fillMaxSize()) { data ->
            RefreshBox(loader.refreshing, { loader.reload(silent = true) }, Modifier.fillMaxSize()) {
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
                    verticalArrangement = Arrangement.spacedBy(16.dp),
                ) {
                    val d = data.device.device
                    // Sejak 1.3.0: sinyal fiber & perangkat tersambung (kunci opsional; tidak ada -> disembunyikan).
                    val optical = data.device.opticalInfo?.takeIf { it.rxPowerDbm != null || it.status != "unknown" }
                    val hosts = data.device.allHosts
                    if (d == null) {
                        NoDevice(data.device.reason, data.device.message) { nav.navigate(Routes.NEW_TICKET) }
                        optical?.let { OpticalCard(it) }
                        hosts?.let { HostsCard(it) }
                    } else {
                        ModemCard(d, data.usage, showRx = optical == null, showClients = hosts == null)
                        optical?.let { OpticalCard(it) }
                        hosts?.let { HostsCard(it) }
                        WifiCard(d) { loader.reload(silent = true) }
                        RebootCard()
                    }
                    data.usage?.let { UsageCard(it) }
                }
            }
        }
    }
}

// ── Tidak ada perangkat ──────────────────────────────────────────────────────
@Composable
private fun NoDevice(reason: String?, message: String?, onReport: () -> Unit) {
    val text = when (reason) {
        "no_device" -> "Modem Anda belum terhubung ke sistem manajemen perangkat, jadi pengaturan WiFi dan restart dari aplikasi belum tersedia."
        "not_found" -> "Modem Anda tidak ditemukan di sistem manajemen perangkat. Kemungkinan modem sedang mati atau belum pernah terhubung."
        else -> message ?: "Tidak dapat terhubung ke server perangkat. Coba lagi beberapa saat lagi."
    }
    SectionCard {
        EmptyBox(text, Icons.Outlined.Router, Modifier.fillMaxWidth())
        OutlinedButton(onClick = onReport, modifier = Modifier.fillMaxWidth()) {
            Icon(Icons.Outlined.Headset, null, Modifier.size(18.dp))
            Spacer(Modifier.width(8.dp))
            Text("Laporkan ke kami")
        }
    }
}

// ── Info modem ──────────────────────────────────────────────────────────────
@Composable
private fun ModemCard(d: DeviceInfo, usage: UsageInfo?, showRx: Boolean = true, showClients: Boolean = true) {
    val online = isOnline(d, usage)
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(
                Modifier.size(44.dp).background(MaterialTheme.colorScheme.primaryContainer, CircleShape),
                contentAlignment = Alignment.Center,
            ) { Icon(Icons.Outlined.Router, null, tint = MaterialTheme.colorScheme.primary) }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(
                    listOfNotNull(d.manufacturer.value(), d.model.value()).joinToString(" ").ifBlank { "Modem" },
                    style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold,
                )
                d.serial.value()?.let { Text("SN $it", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
            }
            if (online != null) {
                val (bg, fg) = if (online) StatusColors.success else StatusColors.danger
                Text(
                    if (online) "Online" else "Offline",
                    Modifier.background(bg, RoundedCornerShape(50)).padding(horizontal = 10.dp, vertical = 3.dp),
                    color = fg, style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.SemiBold,
                )
            }
        }
        Spacer(Modifier.height(12.dp))
        HorizontalDivider()
        Spacer(Modifier.height(4.dp))
        if (showRx) {
            val rx = d.rxPower.value()
            InfoRow("Redaman (RX)", rx ?: "-", rxColor(rx))
            rxHint(rx)?.let {
                Text(it, style = MaterialTheme.typography.bodySmall, color = rxColor(rx) ?: MaterialTheme.colorScheme.onSurfaceVariant)
            }
        }
        InfoRow("Aktif sejak menyala", formatUptime(d.uptime.value()))
        if (showClients) d.connectedClients.value()?.let { InfoRow("Perangkat terhubung", it) }
        d.ipWan.value()?.let { InfoRow("IP WAN", it) }
        d.temperature.value()?.let { InfoRow("Suhu", it) }
        d.firmware.value()?.let { InfoRow("Firmware", it) }
        d.lastInform.value()?.let { InfoRow("Terakhir terhubung", it) }
    }
}

@Composable
private fun InfoRow(label: String, value: String, valueColor: Color? = null) {
    Row(Modifier.fillMaxWidth().padding(vertical = 6.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(label, Modifier.weight(1f), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Text(value, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.Medium,
            color = valueColor ?: MaterialTheme.colorScheme.onSurface)
    }
}

/** "-" / kosong → null. */
private fun String?.value(): String? = this?.trim()?.takeIf { it.isNotEmpty() && it != "-" }

private fun rxValue(rx: String?): Double? = rx?.let { Regex("-?\\d+(\\.\\d+)?").find(it)?.value?.toDoubleOrNull() }

/** Redaman GPON normal -8 s/d -24 dBm; -24 s/d -27 batas; di luar itu bermasalah. */
private fun rxColor(rx: String?): Color? {
    val v = rxValue(rx) ?: return null
    return when {
        v > -8 || v < -27 -> Color(0xFFDC2626)
        v < -24 -> Color(0xFFD97706)
        else -> Color(0xFF16A34A)
    }
}

private fun rxHint(rx: String?): String? {
    val v = rxValue(rx) ?: return null
    return when {
        v < -27 -> "Sinyal lemah — internet bisa lambat atau putus. Laporkan ke kami bila sering terjadi."
        v > -8 -> "Sinyal terlalu kuat — laporkan ke kami agar diperiksa teknisi."
        v < -24 -> "Sinyal mendekati batas, masih dapat dipakai."
        else -> "Sinyal bagus."
    }
}

private fun formatUptime(raw: String?): String {
    val secs = raw?.toLongOrNull() ?: raw?.toDoubleOrNull()?.toLong() ?: return raw ?: "-"
    val d = secs / 86_400
    val h = (secs % 86_400) / 3_600
    val m = (secs % 3_600) / 60
    return when {
        d > 0 -> "$d hari $h jam"
        h > 0 -> "$h jam $m menit"
        else -> "$m menit"
    }
}

/** Online: sesi internet aktif (usage) bila diketahui; selain itu modem lapor ke server ≤ 15 menit lalu. */
private fun isOnline(d: DeviceInfo, usage: UsageInfo?): Boolean? {
    if (usage != null && (usage.online || usage.reason == "no_session")) return usage.online
    val li = d.lastInform.value() ?: return null
    val t = runCatching { LocalDateTime.parse(li, DateTimeFormatter.ofPattern("d MMM yyyy HH:mm", Locale.ENGLISH)) }.getOrNull()
        ?: return null
    return Duration.between(t, LocalDateTime.now()).abs().toMinutes() <= 15
}

// ── Sinyal fiber (sejak 1.3.0) ─────────────────────────────────────────────
@Composable
private fun OpticalCard(o: OpticalInfo) {
    // Status dari server; bila "unknown" tapi RX ada → hitung sendiri dengan ambang yang sama dengan rxColor().
    val status = if (o.status != "unknown") o.status else o.rxPowerDbm?.let {
        when {
            it > -8 || it < -27 -> "kritis"
            it < -24 -> "lemah"
            else -> "normal"
        }
    } ?: "unknown"
    val (bg, fg) = when (status) {
        "normal" -> StatusColors.success
        "lemah" -> StatusColors.warning
        "kritis" -> StatusColors.danger
        else -> StatusColors.neutral
    }
    val label = when (status) {
        "normal" -> "Normal"; "lemah" -> "Lemah"; "kritis" -> "Kritis"; else -> "Tidak diketahui"
    }
    val hint = when (status) {
        "normal" -> "Sinyal kabel fiber ke rumah Anda bagus."
        "lemah" -> "Sinyal mendekati batas — internet bisa melambat. Laporkan bila sering lambat atau putus."
        "kritis" -> "Sinyal bermasalah — internet bisa putus-putus. Laporkan ke kami agar dicek teknisi."
        else -> "Data sinyal belum tersedia."
    }
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Outlined.SettingsInputAntenna, null, tint = MaterialTheme.colorScheme.primary)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text("Sinyal Fiber", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
                o.rxPowerDbm?.let {
                    Text(String.format(Locale.forLanguageTag("id-ID"), "%.1f dBm", it), style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.Bold, color = fg)
                }
            }
            Text(label, Modifier.background(bg, RoundedCornerShape(50)).padding(horizontal = 10.dp, vertical = 3.dp),
                color = fg, style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.SemiBold)
        }
        Spacer(Modifier.height(6.dp))
        Text(hint, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Text("Normal: -8 s/d -24 dBm (makin mendekati -8 makin kuat).", style = MaterialTheme.typography.labelSmall,
            color = MaterialTheme.colorScheme.outline)
    }
}

// ── Perangkat tersambung (sejak 1.3.0) ─────────────────────────────────────
@Composable
private fun HostsCard(hosts: List<DeviceHost>) {
    val sorted = hosts.sortedWith(compareByDescending<DeviceHost> { it.active }.thenBy { it.name.orEmpty().lowercase() })
    val activeCount = hosts.count { it.active }
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Outlined.Devices, null, tint = MaterialTheme.colorScheme.primary)
            Spacer(Modifier.width(12.dp))
            Text("Perangkat Tersambung", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
            Text(if (activeCount != hosts.size) "$activeCount aktif / ${hosts.size}" else "${hosts.size}",
                style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = MaterialTheme.colorScheme.primary)
        }
        if (hosts.isEmpty()) {
            Spacer(Modifier.height(6.dp))
            Text("Tidak ada perangkat yang tersambung saat ini.", style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant)
            return@SectionCard
        }
        Spacer(Modifier.height(4.dp))
        sorted.forEachIndexed { i, h ->
            if (i > 0) HorizontalDivider()
            Row(Modifier.fillMaxWidth().padding(vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) {
                val wifi = !h.iface.equals("lan", ignoreCase = true)
                Icon(if (wifi) Icons.Outlined.Wifi else Icons.Outlined.Cable, if (wifi) "WiFi" else "LAN",
                    Modifier.size(20.dp),
                    tint = if (h.active) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.outline)
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Text(h.name?.trim()?.takeIf { it.isNotEmpty() && it != "-" } ?: "Perangkat tanpa nama",
                        style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.Medium,
                        color = if (h.active) MaterialTheme.colorScheme.onSurface else MaterialTheme.colorScheme.onSurfaceVariant)
                    val sub = listOfNotNull(h.ip?.takeIf { it.isNotBlank() }, h.mac?.takeIf { it.isNotBlank() }?.uppercase()).joinToString(" · ")
                    if (sub.isNotBlank()) Text(sub, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                if (!h.active) Text("Tidak aktif", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.outline)
            }
        }
    }
}

// ── WiFi ────────────────────────────────────────────────────────────────────
@Composable
private fun WifiCard(d: DeviceInfo, onChanged: () -> Unit) {
    var editing by remember { mutableStateOf(false) }
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Outlined.Wifi, null, tint = MaterialTheme.colorScheme.primary)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text("Nama WiFi (SSID)", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(d.ssid.value() ?: "-", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
            }
            IconButton(onClick = { editing = true }) { Icon(Icons.Outlined.Edit, "Ubah WiFi") }
        }
        Spacer(Modifier.height(8.dp))
        Button(onClick = { editing = true }, modifier = Modifier.fillMaxWidth()) { Text("Ubah Nama / Password WiFi") }
    }
    if (editing) WifiDialog(d.ssid.value().orEmpty(), onDismiss = { editing = false }, onDone = { editing = false; onChanged() })
}

@Composable
private fun WifiDialog(currentSsid: String, onDismiss: () -> Unit, onDone: () -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var ssid by remember { mutableStateOf(currentSsid) }
    var password by remember { mutableStateOf("") }
    var showPass by remember { mutableStateOf(false) }
    var confirming by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }

    val ssidTrim = ssid.trim()
    val ssidChanged = ssidTrim.isNotEmpty() && ssidTrim != currentSsid
    val ssidError = when {
        ssidTrim.isEmpty() -> "Nama WiFi tidak boleh kosong."
        ssidTrim.length > 32 -> "Maksimal 32 karakter."
        else -> null
    }
    val passError = when {
        password.isEmpty() -> null
        password.length < 8 -> "Minimal 8 karakter."
        password.length > 64 -> "Maksimal 64 karakter."
        else -> null
    }
    val canSave = ssidError == null && passError == null && (ssidChanged || password.isNotEmpty()) && !busy

    if (confirming) {
        AlertDialog(
            onDismissRequest = { if (!busy) confirming = false },
            title = { Text("Terapkan perubahan WiFi?") },
            text = {
                Text(buildString {
                    if (ssidChanged) append("Nama WiFi menjadi \"$ssidTrim\".\n")
                    if (password.isNotEmpty()) append("Password WiFi diganti.\n")
                    append("\nSemua perangkat akan terputus dan harus menyambung ulang memakai data baru. Perubahan diterapkan dalam 1–5 menit.")
                })
            },
            confirmButton = {
                Button(enabled = !busy, onClick = {
                    busy = true
                    scope.launch {
                        val r = safeCall { DeviceApi.updateWifi(if (ssidChanged) ssidTrim else null, password.ifEmpty { null }) }
                        busy = false
                        when (r) {
                            is ApiResult.Success -> { toast(context, r.data.message ?: "Perubahan WiFi dikirim."); onDone() }
                            is ApiResult.Error -> { confirming = false; toast(context, r.message) }
                        }
                    }
                }) {
                    if (busy) CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
                    else Text("Ya, terapkan")
                }
            },
            dismissButton = { TextButton(enabled = !busy, onClick = { confirming = false }) { Text("Batal") } },
        )
        return
    }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Ubah WiFi") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                OutlinedTextField(
                    value = ssid, onValueChange = { ssid = it.take(40) }, singleLine = true,
                    label = { Text("Nama WiFi (SSID)") },
                    isError = ssidError != null,
                    supportingText = { Text(ssidError ?: "${ssidTrim.length}/32") },
                    modifier = Modifier.fillMaxWidth(),
                )
                OutlinedTextField(
                    value = password, onValueChange = { password = it.take(70) }, singleLine = true,
                    label = { Text("Password baru") },
                    placeholder = { Text("Kosongkan bila tidak diganti") },
                    isError = passError != null,
                    supportingText = { Text(passError ?: "8–64 karakter") },
                    visualTransformation = if (showPass) VisualTransformation.None else PasswordVisualTransformation(),
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password),
                    trailingIcon = {
                        IconButton(onClick = { showPass = !showPass }) {
                            Icon(if (showPass) Icons.Outlined.VisibilityOff else Icons.Outlined.Visibility, if (showPass) "Sembunyikan" else "Tampilkan")
                        }
                    },
                    modifier = Modifier.fillMaxWidth(),
                )
            }
        },
        confirmButton = { Button(enabled = canSave, onClick = { confirming = true }) { Text("Simpan") } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Batal") } },
    )
}

// ── Restart ─────────────────────────────────────────────────────────────────
@Composable
private fun RebootCard() {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var confirm by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }
    SectionCard {
        Text("Internet bermasalah?", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
        Text(
            "Restart modem sering membantu saat internet lambat atau tidak tersambung. Internet akan terputus 1–3 menit.",
            style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
        Spacer(Modifier.height(12.dp))
        OutlinedButton(
            onClick = { confirm = true }, enabled = !busy, modifier = Modifier.fillMaxWidth(),
            colors = ButtonDefaults.outlinedButtonColors(contentColor = MaterialTheme.colorScheme.error),
        ) {
            if (busy) CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp)
            else {
                Icon(Icons.Outlined.RestartAlt, null, Modifier.size(18.dp))
                Spacer(Modifier.width(8.dp))
                Text("Restart Modem")
            }
        }
    }
    if (confirm) AlertDialog(
        onDismissRequest = { confirm = false },
        title = { Text("Restart modem?") },
        text = { Text("Internet dan WiFi akan mati sebentar (1–3 menit) selama modem menyala ulang.") },
        confirmButton = {
            Button(onClick = {
                confirm = false
                busy = true
                scope.launch {
                    val r = safeCall { DeviceApi.reboot() }
                    busy = false
                    toast(context, when (r) {
                        is ApiResult.Success -> r.data.message ?: "Perintah restart dikirim."
                        is ApiResult.Error -> r.message
                    })
                }
            }) { Text("Restart") }
        },
        dismissButton = { TextButton(onClick = { confirm = false }) { Text("Batal") } },
    )
}

// ── Pemakaian ───────────────────────────────────────────────────────────────
@Composable
private fun UsageCard(u: UsageInfo) {
    val hasData = u.online || u.hasSaved == true || u.bytesIn > 0 || u.bytesOut > 0
    if (!hasData) return
    // Sama dengan portal pelanggan: bytes_in = unduh, bytes_out = unggah.
    SectionCard {
        Text("Pemakaian bulan ini", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
        val total = (u.bytesIn + u.bytesOut).coerceAtLeast(1)
        Spacer(Modifier.height(12.dp))
        UsageBar("Unduh", u.bytesIn, total, MaterialTheme.colorScheme.primary)
        Spacer(Modifier.height(10.dp))
        UsageBar("Unggah", u.bytesOut, total, MaterialTheme.colorScheme.tertiary)
        Spacer(Modifier.height(10.dp))
        Text("Total ${formatBytes(u.bytesIn + u.bytesOut)}", style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.Medium)
        val note = buildList {
            if (u.online) {
                u.ip.value()?.let { add("IP $it") }
                u.uptime.value()?.let { add("tersambung $it") }
            } else if (!u.recordedAt.isNullOrBlank()) {
                add("data terakhir ${formatDateTime(u.recordedAt)}")
            }
        }.joinToString(" · ")
        if (note.isNotBlank()) Text(note, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

@Composable
private fun UsageBar(label: String, bytes: Long, total: Long, color: Color) {
    Row(Modifier.fillMaxWidth()) {
        Text(label, Modifier.weight(1f), style = MaterialTheme.typography.bodySmall)
        Text(formatBytes(bytes), style = MaterialTheme.typography.bodySmall, fontWeight = FontWeight.Medium)
    }
    Spacer(Modifier.height(4.dp))
    LinearProgressIndicator(
        progress = { (bytes.toFloat() / total).coerceIn(0f, 1f) },
        modifier = Modifier.fillMaxWidth().height(8.dp),
        color = color,
        trackColor = MaterialTheme.colorScheme.surfaceVariant,
    )
}

private fun formatBytes(b: Long): String {
    val units = listOf("B", "KB", "MB", "GB", "TB")
    var v = b.toDouble().coerceAtLeast(0.0)
    var i = 0
    while (v >= 1024 && i < units.lastIndex) { v /= 1024; i++ }
    return if (i == 0) "${v.toLong()} B" else String.format(Locale.forLanguageTag("id-ID"), "%.1f %s", v, units[i])
}

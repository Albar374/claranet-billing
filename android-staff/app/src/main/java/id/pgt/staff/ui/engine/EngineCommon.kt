package id.pgt.staff.ui.engine

import android.content.Context
import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.BarChart
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.ConfirmationNumber
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.Groups
import androidx.compose.material.icons.outlined.HourglassTop
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.Map
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.Person
import androidx.compose.material.icons.outlined.ReceiptLong
import androidx.compose.material.icons.outlined.Router
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material.icons.outlined.Sell
import androidx.compose.material.icons.outlined.Settings
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material.icons.outlined.Wifi
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.unit.dp
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.outlined.Close
import androidx.compose.ui.layout.layout
import androidx.compose.ui.semantics.Role
import id.pgt.staff.ui.components.tint
import id.pgt.staff.ui.ds.TgAlertDialog
import id.pgt.staff.ui.ds.TgBadge
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgIconTile
import id.pgt.staff.ui.ds.TgInput
import id.pgt.staff.ui.ds.TgListItem
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSheet
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgYGroup
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.graphics.Color
import id.pgt.staff.data.ModuleAction
import id.pgt.staff.data.ModuleField
import id.pgt.staff.deps
import id.pgt.staff.data.asText
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.Tone
import id.pgt.staff.ui.components.toneColors
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.contentOrNull

/** Nada badge dari server (success/warning/danger/info/neutral/orange + alias umum warna web). */
fun toneOf(tone: String?): Tone = when (tone?.lowercase()) {
    "success", "green", "emerald", "ok" -> Tone.Success
    "warning", "yellow", "amber" -> Tone.Warning
    "orange" -> Tone.Orange
    "danger", "error", "red", "rose" -> Tone.Danger
    "info", "blue", "primary", "indigo", "sky" -> Tone.Info
    else -> Tone.Neutral
}

private fun toneIcon(tone: Tone): ImageVector = when (tone) {
    Tone.Success -> Icons.Outlined.CheckCircle
    Tone.Warning -> Icons.Outlined.Schedule
    Tone.Orange -> Icons.Outlined.WarningAmber
    Tone.Danger -> Icons.Outlined.ErrorOutline
    Tone.Info -> Icons.Outlined.HourglassTop
    Tone.Neutral -> Icons.Outlined.Info
}

/** Badge seperti StatusBadge, tetapi warnanya dari nada server (bukan kode status). Ikon + teks (bukan warna saja). */
@Composable
fun ToneBadge(label: String, tone: String?, modifier: Modifier = Modifier) {
    val t = toneOf(tone)
    TgBadge(label, modifier, theme = t.tint(), icon = toneIcon(t))
}

/** Nada server → tema warna DS. */
fun toneTint(tone: String?): TgTint = toneOf(tone).tint()

/** Warna teks bernada (kontras ≥4.5:1, $color11 tema); null/neutral = warna teks biasa. */
@Composable
fun toneText(tone: String?): Color {
    val t = toneOf(tone)
    return if (tone.isNullOrBlank() || t == Tone.Neutral) TgTheme.colors.color else TgTheme.colors.tint(t.tint()).c(11)
}

/**
 * Satu baris dari "YGroup" di dalam LazyColumn: latar `background`, border 1dp, sudut membulat hanya di
 * ujung grup; baris berikutnya ditarik 1px ke atas agar garis batas tidak dobel (jadi pemisah).
 */
@Composable
fun Modifier.groupItem(first: Boolean, last: Boolean): Modifier {
    val c = TgTheme.colors
    val r = TgRadius.r5
    val shape = RoundedCornerShape(
        topStart = if (first) r else 0.dp, topEnd = if (first) r else 0.dp,
        bottomStart = if (last) r else 0.dp, bottomEnd = if (last) r else 0.dp,
    )
    val pulled = if (first) this else this.layout { m, cs ->
        val p = m.measure(cs)
        layout(p.width, (p.height - 1).coerceAtLeast(0)) { p.place(0, -1) }
    }
    return pulled.clip(shape).background(c.background, shape).border(1.dp, c.borderColor, shape)
}

/** Menu aksi (pengganti DropdownMenu): sheet berisi daftar aksi dengan ikon. */
@Composable
fun EngineActionSheet(title: String, actions: List<ModuleAction>, onDismiss: () -> Unit, onPick: (ModuleAction) -> Unit) {
    TgSheet(onDismiss = onDismiss, title = title) {
        Column(Modifier.verticalScroll(rememberScrollState())) {
            TgYGroup {
                actions.forEach { a ->
                    item {
                        val danger = toneOf(a.tone) == Tone.Danger
                        TgListItem(
                            a.label.ifBlank { a.key },
                            leading = { TgIconTile(actionIcon(a), theme = if (danger) TgTint.Red else toneTint(a.tone ?: "info"), size = 32.dp) },
                            subtitle = a.confirmText?.takeIf { a.fields.isEmpty() },
                            subtitleMaxLines = 1,
                            onClick = { onDismiss(); onPick(a) },
                        )
                    }
                }
            }
        }
    }
}

/** Kolom pilihan (tanggal/jam/opsi banyak) gaya TgInput: baca-saja, ketuk → pemilih; tombol kosongkan opsional. */
@Composable
fun EnginePickerField(value: String, placeholder: String, icon: ImageVector, enabled: Boolean, isError: Boolean, label: String, onClear: (() -> Unit)?, onClick: () -> Unit) {
    Box(Modifier.fillMaxWidth()) {
        TgInput(
            value = value, onValueChange = {}, readOnly = true, enabled = enabled, isError = isError,
            placeholder = placeholder, contentDescription = label,
            trailing = {
                if (onClear != null && value.isNotEmpty()) TgIconButton(Icons.Outlined.Close, "Kosongkan $label", onClear, size = TgControlSize.S3)
                else Icon(icon, contentDescription = null, tint = TgTheme.colors.colorMuted, modifier = Modifier.padding(end = 12.dp).size(20.dp))
            },
        )
        // Lapisan klik di atas input (sisakan area tombol kosongkan).
        Box(
            Modifier.matchParentSize().padding(end = if (onClear != null && value.isNotEmpty()) 48.dp else 0.dp)
                .clickable(enabled = enabled, onClickLabel = "Pilih $label", role = Role.Button, onClick = onClick),
        )
    }
}

/** Ikon Font Awesome menu web → ikon Material terdekat. */
fun moduleIcon(fa: String?): ImageVector {
    val s = fa?.lowercase().orEmpty()
    return when {
        "user" in s || "people" in s || "address" in s -> if ("users" in s || "group" in s) Icons.Outlined.Groups else Icons.Outlined.Person
        "money" in s || "wallet" in s || "cash" in s || "coins" in s || "credit" in s -> Icons.Outlined.Payments
        "invoice" in s || "receipt" in s || "file-invoice" in s -> Icons.Outlined.ReceiptLong
        "router" in s || "server" in s || "network" in s || "sitemap" in s -> Icons.Outlined.Router
        "wifi" in s || "signal" in s || "broadcast" in s -> Icons.Outlined.Wifi
        "box" in s || "warehouse" in s || "dolly" in s || "pallet" in s -> Icons.Outlined.Inventory2
        "ticket" in s || "headset" in s || "tools" in s || "wrench" in s -> Icons.Outlined.ConfirmationNumber
        "chart" in s || "report" in s -> Icons.Outlined.BarChart
        "map" in s || "location" in s -> Icons.Outlined.Map
        "tag" in s || "package" in s -> Icons.Outlined.Sell
        "cog" in s || "gear" in s || "setting" in s || "sliders" in s -> Icons.Outlined.Settings
        else -> Icons.Outlined.Description
    }
}

/** Teks siap tampil untuk nilai field detail: `display` server bila ada, jika tidak diformat per tipe. */
fun displayOf(f: ModuleField): String {
    f.display?.takeIf { it.isNotBlank() }?.let { return it }
    val v = f.value
    val raw = v.asText()
    if (raw.isBlank()) return "-"
    return when (f.type) {
        "money" -> raw.toDoubleOrNull()?.let { Fmt.money(it) } ?: raw
        "date" -> Fmt.date(raw)
        "datetime" -> Fmt.dateTime(raw)
        "toggle" -> if (truthy(v)) "Ya" else "Tidak"
        "password" -> "••••••"
        "select", "multiselect" -> {
            val keys = if (v is JsonArray) v.map { it.asText() } else listOf(raw)
            keys.joinToString(", ") { k -> f.options.firstOrNull { it.key == k }?.label ?: k }
        }
        "location" -> locationOf(v)?.let { String.format(java.util.Locale.US, "%.6f, %.6f", it.first, it.second) } ?: raw
        else -> raw
    }
}

fun truthy(v: JsonElement?): Boolean {
    val s = v.asText().lowercase()
    return s == "1" || s == "true" || s == "yes" || s == "on" || s == "ya"
}

/** Lokasi dari `"lat,lng"`, `{lat,lng}`, `{latitude,longitude}`, atau `[lat,lng]`. */
fun locationOf(v: JsonElement?): Pair<Double, Double>? {
    fun num(e: JsonElement?) = (e as? JsonPrimitive)?.contentOrNull?.toDoubleOrNull()
    val pair = when (v) {
        is JsonObject -> num(v["lat"] ?: v["latitude"]) to num(v["lng"] ?: v["lon"] ?: v["longitude"])
        is JsonArray -> num(v.getOrNull(0)) to num(v.getOrNull(1))
        else -> v.asText().split(',').map { it.trim().toDoubleOrNull() }.let { it.getOrNull(0) to it.getOrNull(1) }
    }
    val (lat, lng) = pair
    return if (lat != null && lng != null) lat to lng else null
}

/** URL absolut: path relatif ("/storage/x.jpg") digabung alamat server. */
fun absoluteUrl(serverUrl: String, raw: String): String = when {
    raw.startsWith("http://") || raw.startsWith("https://") || raw.startsWith("content:") || raw.startsWith("file:") -> raw
    raw.startsWith("/") -> serverUrl.trimEnd('/') + raw
    else -> serverUrl.trimEnd('/') + "/" + raw
}

/** Buka intent eksternal (telepon, email, browser, peta); false bila tidak ada aplikasi. */
fun openExternal(context: Context, uri: String, action: String = Intent.ACTION_VIEW): Boolean =
    runCatching { context.startActivity(Intent(action, Uri.parse(uri))) }.isSuccess

fun dial(context: Context, phone: String) = openExternal(context, "tel:" + phone.filter { it.isDigit() || it == '+' }, Intent.ACTION_DIAL)
fun mail(context: Context, email: String) = openExternal(context, "mailto:${email.trim()}", Intent.ACTION_SENDTO)
fun openMap(context: Context, lat: Double, lng: Double) = openExternal(context, "geo:$lat,$lng?q=$lat,$lng")

/**
 * Lingkungan mesin untuk pratinjau tanpa login (galeri preview). null (default aplikasi) = alamat server
 * diambil dari [deps]. Hanya dipakai untuk tampilan (URL gambar/lampiran), bukan untuk memanggil API.
 */
class EngineEnv(val serverUrl: String)

val LocalEngineEnv = staticCompositionLocalOf<EngineEnv?> { null }

/** Alamat server untuk URL relatif (avatar, foto, lampiran). */
@Composable
fun engineServerUrl(): String = LocalEngineEnv.current?.serverUrl ?: deps().api.serverUrl

/** Konfirmasi aksi modul/halaman (`confirm`); tombol merah bila nadanya danger. */
@Composable
fun EngineConfirmDialog(action: ModuleAction, onConfirm: () -> Unit, onDismiss: () -> Unit) {
    val danger = toneOf(action.tone) == Tone.Danger
    TgAlertDialog(
        title = action.label.ifBlank { action.key },
        onDismiss = onDismiss,
        confirmText = action.label.ifBlank { "Lanjutkan" },
        onConfirm = onConfirm,
        description = action.confirmText ?: "Lanjutkan?",
        destructive = danger,
        icon = actionIcon(action),
    )
}

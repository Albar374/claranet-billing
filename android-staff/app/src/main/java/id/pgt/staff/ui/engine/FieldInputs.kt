package id.pgt.staff.ui.engine

import android.Manifest
import android.content.pm.PackageManager
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.selection.toggleable
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.AttachFile
import androidx.compose.material.icons.outlined.CalendarMonth
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.Delete
import androidx.compose.material.icons.outlined.Event
import androidx.compose.material.icons.outlined.Image
import androidx.compose.material.icons.outlined.Map
import androidx.compose.material.icons.outlined.MyLocation
import androidx.compose.material.icons.outlined.PhotoCamera
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material.icons.outlined.UnfoldMore
import androidx.compose.material.icons.outlined.Visibility
import androidx.compose.material.icons.outlined.VisibilityOff
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.SelectableDates
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberDatePickerState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.PathEffect
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.OffsetMapping
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.TransformedText
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import coil.compose.AsyncImage
import id.pgt.staff.data.FieldOption
import id.pgt.staff.data.ModuleField
import id.pgt.staff.data.asText
import id.pgt.staff.data.modules
import id.pgt.staff.deps
import id.pgt.staff.location.Locator
import id.pgt.staff.ui.components.Files
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.PrimaryButton
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgCheckbox
import id.pgt.staff.ui.ds.TgChip
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgField
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgInput
import id.pgt.staff.ui.ds.TgRadio
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSelect
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgShapes
import id.pgt.staff.ui.ds.TgSheet
import id.pgt.staff.ui.ds.TgSheetSnap
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgSpinner
import id.pgt.staff.ui.ds.TgSwitch
import id.pgt.staff.ui.ds.TgTextArea
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.screens.hris.TimePickerSheet
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneOffset
import java.util.Locale

private fun labelOf(f: ModuleField): String =
    f.label.ifBlank { f.key } + if (!f.required && !f.isReadonly && f.type != "toggle") " (opsional)" else ""

private fun helpOf(f: ModuleField): String? = f.help?.takeIf { it.isNotBlank() }

/** Bungkus field: label di atas, kontrol, error (diutamakan) / bantuan di bawah — terbaca TalkBack. */
@Composable
private fun FieldBox(f: ModuleField, values: FieldValues, help: String? = helpOf(f), label: String? = labelOf(f), content: @Composable () -> Unit) {
    TgField(label = label, help = help, error = values.errors[f.key], content = content)
}

/** Render satu field form sesuai tipenya. [module] dipakai untuk opsi remote. */
@Composable
fun FieldInput(field: ModuleField, values: FieldValues, module: String, enabled: Boolean = true) {
    val f = field
    val err = values.errors[f.key] != null
    val modifier = Modifier.fillMaxWidth()
    val placeholder = f.placeholder?.takeIf { it.isNotBlank() }
    val label = labelOf(f)

    if (f.isReadonly) {
        // Nilai tampil saja (tidak dikirim).
        FieldBox(f, values, label = f.label) {
            TgInput(
                value = f.display?.takeIf { it.isNotBlank() } ?: displayOf(f).takeIf { it != "-" } ?: values.text(f.key),
                onValueChange = {}, readOnly = true, enabled = false, modifier = modifier, contentDescription = f.label,
            )
        }
        return
    }

    when (f.type) {
        "textarea", "json" -> FieldBox(f, values) {
            TgTextArea(
                value = values.text(f.key), onValueChange = { values.set(f.key, it) }, enabled = enabled,
                placeholder = placeholder ?: if (f.type == "json") "{ }" else null, minLines = if (f.type == "json") 4 else 3, isError = err,
                modifier = modifier, contentDescription = label,
            )
        }
        "number" -> FieldBox(f, values) {
            TgInput(
                value = values.text(f.key),
                onValueChange = { v -> values.set(f.key, v.replace(',', '.').filter { it.isDigit() || it == '.' || it == '-' }.take(20)) },
                enabled = enabled, placeholder = placeholder, isError = err,
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                modifier = modifier, contentDescription = label,
            )
        }
        "money" -> FieldBox(f, values) {
            TgInput(
                value = values.text(f.key), onValueChange = { v -> values.set(f.key, v.filter(Char::isDigit).trimStart('0').take(15)) },
                enabled = enabled, placeholder = placeholder ?: "Rp 0", isError = err,
                visualTransformation = RupiahTransformation,
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                modifier = modifier, contentDescription = label,
            )
        }
        "email", "phone", "url", "text" -> FieldBox(f, values) {
            TgInput(
                value = values.text(f.key), onValueChange = { values.set(f.key, it) }, enabled = enabled,
                placeholder = placeholder, isError = err,
                keyboardOptions = KeyboardOptions(
                    keyboardType = when (f.type) {
                        "email" -> KeyboardType.Email
                        "phone" -> KeyboardType.Phone
                        "url" -> KeyboardType.Uri
                        else -> KeyboardType.Text
                    },
                ),
                modifier = modifier, contentDescription = label,
            )
        }
        "password" -> PasswordInput(f, values, enabled, placeholder)
        "date" -> DateInput(f, values, enabled)
        "datetime" -> DateTimeInput(f, values, enabled)
        "time" -> TimeInput(f, values, enabled)
        "select" -> if (f.isMulti) MultiSelectInput(f, values, module, enabled) else SelectInput(f, values, module, enabled)
        "multiselect" -> MultiSelectInput(f, values, module, enabled)
        "toggle" -> ToggleInput(f, values, enabled)
        "file", "image" -> if (f.multiple) MultiFileInput(f, values, enabled) else FileInput(f, values, enabled)
        "location" -> LocationInput(f, values, enabled)
        "color" -> ColorInput(f, values, enabled)
        "repeater" -> RepeaterInput(f, values, module, enabled)
        else -> FieldBox(f, values) {
            TgInput(
                value = values.text(f.key), onValueChange = { values.set(f.key, it) }, enabled = enabled,
                placeholder = placeholder, isError = err, singleLine = false, modifier = modifier, contentDescription = label,
            )
        }
    }
}

@Composable
private fun PasswordInput(f: ModuleField, values: FieldValues, enabled: Boolean, placeholder: String?) {
    var shown by remember { mutableStateOf(false) }
    FieldBox(f, values) {
        TgInput(
            value = values.text(f.key), onValueChange = { values.set(f.key, it) }, enabled = enabled,
            placeholder = placeholder, isError = values.errors[f.key] != null,
            visualTransformation = if (shown) VisualTransformation.None else PasswordVisualTransformation(),
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password),
            trailing = {
                TgIconButton(
                    if (shown) Icons.Outlined.VisibilityOff else Icons.Outlined.Visibility,
                    if (shown) "Sembunyikan" else "Tampilkan", { shown = !shown }, size = TgControlSize.S3,
                )
            },
            modifier = Modifier.fillMaxWidth(), contentDescription = labelOf(f),
        )
    }
}

/** Uang: tampil "Rp 1.500.000", disimpan & dikirim sebagai digit. */
private object RupiahTransformation : VisualTransformation {
    private const val PREFIX = "Rp "
    override fun filter(text: AnnotatedString): TransformedText {
        val raw = text.text
        if (raw.isEmpty()) return TransformedText(text, OffsetMapping.Identity)
        val n = raw.length
        val out = StringBuilder(PREFIX)
        raw.forEachIndexed { i, c -> if (i > 0 && (n - i) % 3 == 0) out.append('.'); out.append(c) }
        val p = PREFIX.length
        val mapping = object : OffsetMapping {
            fun grouped(offset: Int): Int {
                val o = offset.coerceIn(0, n)
                return o + (1 until o).count { (n - it) % 3 == 0 }
            }
            override fun originalToTransformed(offset: Int): Int = p + grouped(offset)
            override fun transformedToOriginal(offset: Int): Int {
                val t = (offset - p).coerceAtLeast(0)
                var o = 0
                while (o < n && grouped(o + 1) <= t) o++
                return o
            }
        }
        return TransformedText(AnnotatedString(out.toString()), mapping)
    }
}

// ── Tanggal & waktu ─────────────────────────────────────────────────────────
private fun isoToMs(iso: String): Long? = runCatching { LocalDate.parse(iso.take(10)).atStartOfDay().toInstant(ZoneOffset.UTC).toEpochMilli() }.getOrNull()

/** Pemilih tanggal dengan batas min/max ("yyyy-MM-dd") opsional. Material DatePicker (warna dipetakan dari token DS). */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun EngineDatePicker(initial: String?, min: String?, max: String?, onDismiss: () -> Unit, onPick: (String) -> Unit) {
    val minMs = min?.let(::isoToMs)
    val maxMs = max?.let(::isoToMs)
    val state = rememberDatePickerState(
        initialSelectedDateMillis = initial?.let(::isoToMs) ?: isoToMs(LocalDate.now().toString()),
        selectableDates = object : SelectableDates {
            override fun isSelectableDate(utcTimeMillis: Long) =
                (minMs == null || utcTimeMillis >= minMs) && (maxMs == null || utcTimeMillis <= maxMs)
        },
    )
    DatePickerDialog(
        onDismissRequest = onDismiss,
        confirmButton = {
            TextButton(onClick = {
                state.selectedDateMillis?.let { onPick(Instant.ofEpochMilli(it).atZone(ZoneOffset.UTC).toLocalDate().toString()) }
                onDismiss()
            }) { Text("Pilih") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Batal") } },
    ) { DatePicker(state) }
}

@Composable
private fun DateInput(f: ModuleField, values: FieldValues, enabled: Boolean) {
    var open by remember { mutableStateOf(false) }
    val v = values.text(f.key)
    FieldBox(f, values) {
        EnginePickerField(
            if (v.isBlank()) "" else Fmt.date(v), "Pilih tanggal", Icons.Outlined.CalendarMonth, enabled, values.errors[f.key] != null, f.label,
            onClear = if (!f.required && enabled) ({ values.set(f.key, "") }) else null,
        ) { if (enabled) open = true }
    }
    if (open) EngineDatePicker(v.ifBlank { null }, f.min?.asText(), f.max?.asText(), onDismiss = { open = false }) { values.set(f.key, it) }
}

@Composable
private fun DateTimeInput(f: ModuleField, values: FieldValues, enabled: Boolean) {
    var step by remember { mutableStateOf(0) } // 0 tutup, 1 tanggal, 2 jam
    var pickedDate by remember { mutableStateOf("") }
    val v = values.text(f.key)
    FieldBox(f, values) {
        EnginePickerField(
            if (v.isBlank()) "" else Fmt.dateTime(v), "Pilih tanggal & jam", Icons.Outlined.Event, enabled, values.errors[f.key] != null, f.label,
            onClear = if (!f.required && enabled) ({ values.set(f.key, "") }) else null,
        ) { if (enabled) step = 1 }
    }
    if (step == 1) EngineDatePicker(v.take(10).ifBlank { null }, f.min?.asText(), f.max?.asText(), onDismiss = { if (step == 1) step = 0 }) {
        pickedDate = it; step = 2
    }
    if (step == 2) TimePickerSheet(v.drop(11).take(5).ifBlank { "08:00" }, onDismiss = { step = 0 }) { t -> values.set(f.key, "$pickedDate $t") }
}

@Composable
private fun TimeInput(f: ModuleField, values: FieldValues, enabled: Boolean) {
    var open by remember { mutableStateOf(false) }
    val v = values.text(f.key)
    FieldBox(f, values) {
        EnginePickerField(
            v, "Pilih jam", Icons.Outlined.Schedule, enabled, values.errors[f.key] != null, f.label,
            onClear = if (!f.required && enabled) ({ values.set(f.key, "") }) else null,
        ) { if (enabled) open = true }
    }
    if (open) TimePickerSheet(v.ifBlank { "08:00" }, onDismiss = { open = false }) { values.set(f.key, it) }
}

/** Baris berulang (mis. item invoice): tiap baris kartu berisi sub-field + tombol hapus; tombol tambah di bawah. */
@Composable
private fun RepeaterInput(f: ModuleField, values: FieldValues, module: String, enabled: Boolean) {
    val list = values.rowsOf(f.key)
    val max = f.maxNum?.toInt()
    val min = f.minNum?.toInt() ?: 0
    val c = TgTheme.colors
    FieldBox(f, values) {
        Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
            list.forEachIndexed { i, row ->
                TgCard(padding = androidx.compose.foundation.layout.PaddingValues(TgSpace.s3)) {
                    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text("${f.label.ifBlank { "Item" }} ${i + 1}", style = TgTheme.type.label(3), color = c.color, modifier = Modifier.weight(1f))
                            if (enabled && list.size > min) TgIconButton(Icons.Outlined.Delete, "Hapus item ${i + 1}", { values.removeRow(f.key, i) }, theme = TgTint.Red, size = TgControlSize.S3)
                        }
                        f.fields.filter { row.visible(it, f.fields) }.forEach { sf -> FieldInput(sf, row, module, enabled) }
                    }
                }
            }
            if (list.isEmpty()) Text("Belum ada item.", style = TgTheme.type.body(3), color = c.colorMuted)
            if (enabled && (max == null || list.size < max)) {
                TgButton(
                    "Tambah ${f.label.ifBlank { "item" }.lowercase()}", { values.addRow(f) }, Modifier.fillMaxWidth(),
                    variant = TgButtonVariant.Outlined, theme = TgTint.Blue, iconLeft = Icons.Outlined.Add,
                )
            }
        }
    }
}

// ── Pilihan ─────────────────────────────────────────────────────────────────
/** Opsi statis sedikit → TgSelect (sheet); banyak / remote → sheet dengan pencarian. */
@Composable
private fun SelectInput(f: ModuleField, values: FieldValues, module: String, enabled: Boolean) {
    val v = values.text(f.key)
    val label = if (v.isBlank()) "" else f.options.firstOrNull { it.key == v }?.label ?: values.label(f.key, v) ?: v
    if (!f.remote && f.options.size <= 8) {
        val opts: List<FieldOption?> = (if (!f.required) listOf<FieldOption?>(null) else emptyList()) + f.options
        FieldBox(f, values) {
            TgSelect(
                options = opts,
                selected = f.options.firstOrNull { it.key == v },
                onSelect = { o -> values.set(f.key, o?.key ?: "") },
                label = { it?.label ?: "Tidak dipilih" },
                placeholder = f.placeholder?.takeIf { it.isNotBlank() } ?: "Pilih ${f.label.lowercase()}",
                title = f.label, enabled = enabled, isError = values.errors[f.key] != null,
            )
        }
        return
    }
    var sheet by remember { mutableStateOf(false) }
    FieldBox(f, values) {
        EnginePickerField(
            label, "Pilih ${f.label.lowercase()}", Icons.Outlined.UnfoldMore, enabled, values.errors[f.key] != null, f.label,
            onClear = if (!f.required && enabled) ({ values.set(f.key, "") }) else null,
        ) { if (enabled) sheet = true }
    }
    if (sheet) OptionSheet(
        title = f.label, module = module, field = f, multiple = false, selected = listOfNotNull(v.ifBlank { null }),
        onDismiss = { sheet = false },
    ) { picked ->
        picked.firstOrNull()?.let { o -> values.rememberLabel(f.key, o.key, o.label); values.set(f.key, o.key) }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun MultiSelectInput(f: ModuleField, values: FieldValues, module: String, enabled: Boolean) {
    var sheet by remember { mutableStateOf(false) }
    val selected = values.list(f.key)
    FieldBox(f, values) {
        Column(Modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
            if (selected.isNotEmpty()) FlowRow(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2), verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
                selected.forEach { k ->
                    val l = f.options.firstOrNull { it.key == k }?.label ?: values.label(f.key, k) ?: k
                    TgChip(l, selected = true, enabled = enabled, onRemove = if (enabled) ({ values.setList(f.key, selected - k) }) else null)
                }
            }
            TgButton(
                if (selected.isEmpty()) "Pilih ${f.label.lowercase()}" else "Ubah pilihan (${selected.size})", { sheet = true }, Modifier.fillMaxWidth(),
                variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.UnfoldMore, enabled = enabled,
            )
        }
    }
    if (sheet) OptionSheet(title = f.label, module = module, field = f, multiple = true, selected = selected, onDismiss = { sheet = false }) { picked ->
        picked.forEach { values.rememberLabel(f.key, it.key, it.label) }
        values.setList(f.key, picked.map { it.key })
    }
}

/**
 * Sheet pilihan dengan pencarian. Remote → `GET options/{field}?q=` (debounce 300 ms),
 * statis → saring lokal. [multiple] = centang lalu "Selesai"; tunggal = ketuk langsung.
 */
@Composable
fun OptionSheet(
    title: String,
    module: String,
    field: ModuleField,
    multiple: Boolean,
    selected: List<String>,
    allLabel: String? = null,
    onDismiss: () -> Unit,
    onPick: (List<FieldOption>) -> Unit,
) {
    val preview = LocalEngineEnv.current != null
    val modules = if (field.remote && !preview) deps().api.modules else null
    var q by remember { mutableStateOf("") }
    var loading by remember { mutableStateOf(field.remote && modules != null) }
    var error by remember { mutableStateOf<String?>(null) }
    var remote by remember { mutableStateOf<List<FieldOption>>(emptyList()) }
    val checked = remember { mutableStateListOf<String>().apply { addAll(selected) } }
    val known = remember { mutableStateListOf<FieldOption>() }
    val c = TgTheme.colors

    if (field.remote && modules != null) LaunchedEffect(q) {
        if (q.isNotEmpty()) delay(300)
        loading = true; error = null
        runCatching { modules.options(module, field.key, q.trim().ifBlank { null }) }
            .onSuccess { remote = it; known.addAll(it.filter { o -> known.none { k -> k.key == o.key } }) }
            .onFailure { error = it.message ?: "Gagal memuat pilihan." }
        loading = false
    }
    val shown = if (field.remote && modules != null) remote else field.options.filter { q.isBlank() || it.label.contains(q.trim(), ignoreCase = true) }

    TgSheet(onDismiss = onDismiss, title = title, snap = TgSheetSnap.Half) {
        Column(Modifier.navigationBarsPadding()) {
            TgInput(
                value = q, onValueChange = { q = it }, placeholder = "Cari…", leadingIcon = Icons.Outlined.Search,
                trailing = if (loading) ({ TgSpinner(Modifier.padding(end = TgSpace.s3).size(18.dp)) }) else null,
                contentDescription = "Cari ${title.lowercase()}", modifier = Modifier.fillMaxWidth(),
            )
            error?.let { Text(it, color = c.tint(TgTint.Red).c(11), style = TgTheme.type.body(3), modifier = Modifier.padding(top = TgSpace.s2)) }
            Spacer(Modifier.size(TgSpace.s2_5))
            Box(
                Modifier.fillMaxWidth().clip(TgShapes.r5).border(1.dp, c.borderColor, TgShapes.r5),
            ) {
                LazyColumn(Modifier.fillMaxWidth().heightIn(max = 420.dp)) {
                    if (allLabel != null && !multiple) item(key = "_all") {
                        OptionRow(allLabel, multiple = false, checked = selected.isEmpty()) { onPick(emptyList()); onDismiss() }
                    }
                    if (!loading && shown.isEmpty()) item(key = "_empty") {
                        Text(
                            if (q.isBlank()) "Tidak ada pilihan." else "Tidak ditemukan untuk \"$q\".",
                            style = TgTheme.type.body(3), color = c.colorMuted,
                            modifier = Modifier.padding(TgSpace.s3_5),
                        )
                    }
                    items(shown, key = { "o-" + it.key }) { o ->
                        OptionRow(o.label, multiple, if (multiple) o.key in checked else o.key in selected) {
                            if (multiple) { if (o.key in checked) checked.remove(o.key) else checked.add(o.key) }
                            else { onPick(listOf(o)); onDismiss() }
                        }
                    }
                }
            }
            if (multiple) Column(Modifier.padding(top = TgSpace.s3_5)) {
                PrimaryButton("Selesai (${checked.size})", {
                    val pool = field.options + known
                    onPick(checked.map { k -> pool.firstOrNull { it.key == k } ?: FieldOption(kotlinx.serialization.json.JsonPrimitive(k), k) })
                    onDismiss()
                })
            }
        }
    }
}

@Composable
private fun OptionRow(label: String, multiple: Boolean, checked: Boolean, onClick: () -> Unit) {
    val c = TgTheme.colors
    Column {
        Row(
            Modifier.fillMaxWidth().heightIn(min = 52.dp)
                .background(if (checked) c.backgroundPress else Color.Transparent)
                .toggleable(value = checked, role = if (multiple) Role.Checkbox else Role.RadioButton, onValueChange = { onClick() })
                .padding(horizontal = TgSpace.s3_5),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            if (multiple) TgCheckbox(checked = checked, onCheckedChange = null) else TgRadio(selected = checked, onClick = null)
            Spacer(Modifier.width(TgSpace.s3))
            Text(label, style = TgTheme.type.body(4), color = c.color, modifier = Modifier.weight(1f))
        }
        TgSeparator()
    }
}

// ── Toggle, warna ───────────────────────────────────────────────────────────
@Composable
private fun ToggleInput(f: ModuleField, values: FieldValues, enabled: Boolean) {
    val on = values.text(f.key) == "1"
    val c = TgTheme.colors
    val err = values.errors[f.key]
    TgField(label = null, error = err) {
        Row(
            Modifier.fillMaxWidth().heightIn(min = 56.dp).clip(TgShapes.r5)
                .background(c.background).border(1.dp, if (err != null) c.tint(TgTint.Red).c(8) else c.borderColor, TgShapes.r5)
                .toggleable(value = on, enabled = enabled, role = Role.Switch) { values.set(f.key, if (it) "1" else "0") }
                .padding(horizontal = TgSpace.s3_5, vertical = TgSpace.s2_5),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Column(Modifier.weight(1f)) {
                Text(f.label.ifBlank { f.key }, style = TgTheme.type.body(4), color = c.color)
                helpOf(f)?.let { Text(it, style = TgTheme.type.body(2), color = c.colorMuted) }
            }
            Spacer(Modifier.width(TgSpace.s3))
            TgSwitch(checked = on, onCheckedChange = null, enabled = enabled)
        }
    }
}

private val Swatches = listOf("#2563EB", "#16A34A", "#DC2626", "#F59E0B", "#EA580C", "#7C3AED", "#0891B2", "#DB2777", "#4B5563", "#111827")

private fun parseColor(hex: String): Color? = runCatching { Color(android.graphics.Color.parseColor(hex.trim())) }.getOrNull()

@Composable
private fun ColorInput(f: ModuleField, values: FieldValues, enabled: Boolean) {
    val v = values.text(f.key)
    val c = TgTheme.colors
    FieldBox(f, values) {
        Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
            TgInput(
                value = v, onValueChange = { values.set(f.key, it.trim().take(9)) }, enabled = enabled,
                placeholder = "#2563EB", isError = values.errors[f.key] != null,
                trailing = {
                    Box(
                        Modifier.padding(end = TgSpace.s3).size(24.dp).clip(CircleShape).background(parseColor(v) ?: Color.Transparent)
                            .border(1.dp, c.borderColor, CircleShape),
                    )
                },
                modifier = Modifier.fillMaxWidth(), contentDescription = labelOf(f),
            )
            // Swatch = warna data (hex), bukan token tema.
            Row(Modifier.horizontalScroll(rememberScrollState())) {
                Swatches.forEach { hex ->
                    val sel = v.equals(hex, ignoreCase = true)
                    Box(
                        Modifier.size(48.dp).clip(CircleShape)
                            .clickable(enabled = enabled, onClickLabel = "Pilih warna $hex", role = Role.Button) { values.set(f.key, hex) },
                        contentAlignment = Alignment.Center,
                    ) {
                        Box(
                            Modifier.size(32.dp).clip(CircleShape).background(parseColor(hex)!!)
                                .border(if (sel) 3.dp else 1.dp, if (sel) c.color else c.borderColor, CircleShape),
                        )
                    }
                }
            }
        }
    }
}

// ── File / foto ─────────────────────────────────────────────────────────────
/** Kotak unggah bergaris putus-putus (gaya dropzone). */
@Composable
private fun Modifier.dropzone(isError: Boolean): Modifier {
    val c = TgTheme.colors
    val line = if (isError) c.tint(TgTint.Red).c(8) else c.borderColor
    return this.clip(TgShapes.r5).background(c.color(2)).drawBehind {
        val r = TgRadius.r5.toPx()
        drawRoundRect(
            color = line, cornerRadius = CornerRadius(r, r),
            style = Stroke(width = 1.5.dp.toPx(), pathEffect = PathEffect.dashPathEffect(floatArrayOf(10f, 8f))),
        )
    }
}

@Composable
private fun FileInput(f: ModuleField, values: FieldValues, enabled: Boolean) {
    val context = LocalContext.current
    val serverUrl = engineServerUrl()
    val image = f.type == "image"
    var cameraTarget by rememberSaveable { mutableStateOf<String?>(null) }
    var permissionError by remember { mutableStateOf<String?>(null) }
    val picked = values.files[f.key]
    val existing = values.existing[f.key]
    val c = TgTheme.colors

    val pickFile = rememberLauncherForActivityResult(ActivityResultContracts.OpenDocument()) { uri: Uri? -> if (uri != null) values.setFile(f.key, uri.toString()) }
    val takePhoto = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { ok -> if (ok) values.setFile(f.key, cameraTarget) }
    fun openCamera() {
        val uri = Files.newPhoto(context).second
        cameraTarget = uri.toString()
        takePhoto.launch(uri)
    }
    val askCamera = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { ok ->
        if (ok) openCamera() else permissionError = "Izin kamera ditolak. Pilih file dari galeri."
    }

    FieldBox(f, values, help = permissionError ?: helpOf(f)) {
        Column(
            Modifier.fillMaxWidth().dropzone(values.errors[f.key] != null).padding(TgSpace.s3),
            verticalArrangement = Arrangement.spacedBy(TgSpace.s3),
        ) {
            if (picked != null || existing != null) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    val src = picked ?: absoluteUrl(serverUrl, existing!!)
                    if (image) AsyncImage(
                        model = src, contentDescription = f.label, contentScale = ContentScale.Crop,
                        modifier = Modifier.size(64.dp).clip(TgShapes.r4).background(c.color(3)),
                    ) else Box(Modifier.size(48.dp).clip(TgShapes.r4).background(c.color(3)), contentAlignment = Alignment.Center) {
                        Icon(Icons.Outlined.AttachFile, contentDescription = null, tint = c.colorMuted)
                    }
                    Text(
                        picked?.let { Files.displayName(context, Uri.parse(it)) } ?: if (picked != null) "File dipilih" else "File tersimpan",
                        modifier = Modifier.weight(1f).padding(horizontal = TgSpace.s3), style = TgTheme.type.body(3), color = c.color,
                        maxLines = 2, overflow = TextOverflow.Ellipsis,
                    )
                    if (enabled) TgIconButton(Icons.Outlined.Close, "Hapus file", { if (picked != null) values.setFile(f.key, null) else values.clearExisting(f.key) })
                }
            } else {
                Text(if (image) "Belum ada foto." else "Belum ada file.", style = TgTheme.type.body(3), color = c.colorMuted)
            }
            if (enabled && picked == null) Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
                TgButton(if (image) "Ambil foto" else "Kamera", {
                    // Aplikasi mendeklarasikan izin kamera → intent kamera wajib izin yang sudah diberikan.
                    val granted = ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED
                    if (granted) openCamera() else askCamera.launch(Manifest.permission.CAMERA)
                }, Modifier.weight(1f), variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.PhotoCamera)
                TgButton(if (image) "Galeri" else "Pilih file", {
                    pickFile.launch(if (image) arrayOf("image/*") else arrayOf("*/*"))
                }, Modifier.weight(1f), variant = TgButtonVariant.Outlined, iconLeft = if (image) Icons.Outlined.Image else Icons.Outlined.AttachFile)
            }
        }
    }
}

/**
 * File/foto banyak (`multiple`): galeri pilih beberapa sekaligus + kamera (tambah satu per satu),
 * thumbnail tiap file (baru & tersimpan), hapus per item (file tersimpan hanya bila `removable`),
 * batas jumlah dari `max`.
 */
@Composable
private fun MultiFileInput(f: ModuleField, values: FieldValues, enabled: Boolean) {
    val context = LocalContext.current
    val serverUrl = engineServerUrl()
    val image = f.type == "image"
    var cameraTarget by rememberSaveable { mutableStateOf<String?>(null) }
    var permissionError by remember { mutableStateOf<String?>(null) }
    val stored = values.storedOf(f.key)
    val picked = values.newFilesOf(f.key)
    val max = f.maxNum?.toInt()?.takeIf { it > 0 }
    val count = stored.size + picked.size
    val canAdd = enabled && (max == null || count < max)
    val c = TgTheme.colors

    val pickFiles = rememberLauncherForActivityResult(ActivityResultContracts.OpenMultipleDocuments()) { uris: List<Uri> ->
        val room = if (max == null) uris.size else (max - values.fileCount(f.key)).coerceAtLeast(0)
        values.addFiles(f.key, uris.take(room).map { it.toString() })
        if (uris.size > room) permissionError = "Maksimal $max file — sebagian tidak ditambahkan."
    }
    val takePhoto = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { ok ->
        val target = cameraTarget
        if (ok && target != null) values.addFiles(f.key, listOf(target))
    }
    fun openCamera() {
        val uri = Files.newPhoto(context).second
        cameraTarget = uri.toString()
        takePhoto.launch(uri)
    }
    val askCamera = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { ok ->
        if (ok) openCamera() else permissionError = "Izin kamera ditolak. Pilih file dari galeri."
    }

    FieldBox(f, values, help = permissionError ?: helpOf(f), label = labelOf(f) + " · " + if (max != null) "$count / $max" else "$count file") {
        Column(
            Modifier.fillMaxWidth().dropzone(values.errors[f.key] != null).padding(TgSpace.s3),
            verticalArrangement = Arrangement.spacedBy(TgSpace.s3),
        ) {
            if (count > 0) {
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
                    stored.forEach { sf ->
                        FileThumb(
                            model = absoluteUrl(serverUrl, sf.url), name = sf.name ?: sf.value.substringAfterLast('/'), image = image,
                            onRemove = if (enabled && f.removable) ({ values.removeStored(f.key, sf) }) else null,
                        )
                    }
                    picked.forEach { uri ->
                        FileThumb(
                            model = uri, name = Files.displayName(context, Uri.parse(uri)) ?: "File baru", image = image,
                            onRemove = if (enabled) ({ values.removeNewFile(f.key, uri) }) else null,
                        )
                    }
                }
            } else {
                Text(if (image) "Belum ada foto." else "Belum ada file.", style = TgTheme.type.body(3), color = c.colorMuted)
            }
            if (canAdd) Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
                TgButton(if (image) "Ambil foto" else "Kamera", {
                    val granted = ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED
                    if (granted) openCamera() else askCamera.launch(Manifest.permission.CAMERA)
                }, Modifier.weight(1f), variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.PhotoCamera)
                TgButton(if (image) "Galeri" else "Pilih file", {
                    permissionError = null
                    pickFiles.launch(if (image) arrayOf("image/*") else arrayOf("*/*"))
                }, Modifier.weight(1f), variant = TgButtonVariant.Outlined, iconLeft = if (image) Icons.Outlined.Image else Icons.Outlined.AttachFile)
            }
        }
    }
}

/** Thumbnail satu file (foto: gambar; file: ikon + nama) dengan tombol hapus opsional (area sentuh 48dp). */
@Composable
private fun FileThumb(model: String, name: String, image: Boolean, onRemove: (() -> Unit)?) {
    val c = TgTheme.colors
    Box(Modifier.size(88.dp)) {
        if (image) {
            AsyncImage(
                model = model, contentDescription = name, contentScale = ContentScale.Crop,
                modifier = Modifier.fillMaxSize().clip(TgShapes.r4).background(c.color(3)).border(1.dp, c.borderColor, TgShapes.r4),
            )
        } else {
            Column(
                Modifier.fillMaxSize().clip(TgShapes.r4).background(c.color(3)).border(1.dp, c.borderColor, TgShapes.r4).padding(TgSpace.s1_5),
                horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Center,
            ) {
                Icon(Icons.Outlined.AttachFile, contentDescription = null, tint = c.colorMuted)
                Text(name, style = TgTheme.type.body(1), color = c.color, maxLines = 2, overflow = TextOverflow.Ellipsis)
            }
        }
        if (onRemove != null) {
            Box(
                Modifier.align(Alignment.TopEnd).size(40.dp).clickable(onClickLabel = "Hapus file", role = Role.Button, onClick = onRemove),
                contentAlignment = Alignment.Center,
            ) {
                Box(
                    Modifier.size(24.dp).clip(CircleShape).background(c.background.copy(alpha = 0.9f)).border(1.dp, c.borderColor, CircleShape),
                    contentAlignment = Alignment.Center,
                ) { Icon(Icons.Outlined.Close, contentDescription = "Hapus file $name", tint = c.color, modifier = Modifier.size(14.dp)) }
            }
        }
    }
}

// ── Lokasi ──────────────────────────────────────────────────────────────────
@Composable
private fun LocationInput(f: ModuleField, values: FieldValues, enabled: Boolean) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var locating by remember { mutableStateOf(false) }
    var info by remember { mutableStateOf<String?>(null) }
    val parts = values.text(f.key).split(',', limit = 2)
    val lat = parts.getOrNull(0).orEmpty().trim()
    val lng = parts.getOrNull(1).orEmpty().trim()
    fun setPart(newLat: String, newLng: String) = values.set(f.key, if (newLat.isBlank() && newLng.isBlank()) "" else "$newLat,$newLng")

    fun locate() {
        locating = true; info = null
        scope.launch {
            try {
                val fix = Locator.current(context)
                setPart(String.format(Locale.US, "%.7f", fix.latitude), String.format(Locale.US, "%.7f", fix.longitude))
                info = "Akurasi ±${fix.accuracy.toInt()} m"
            } catch (e: Exception) {
                info = e.message ?: "Lokasi belum didapat."
            } finally { locating = false }
        }
    }
    val askLocation = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { res ->
        if (res.values.any { it }) locate() else info = "Izin lokasi ditolak. Isi koordinat secara manual."
    }

    FieldBox(f, values, help = info ?: helpOf(f)) {
        Column(Modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
            Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
                val filter = { s: String -> s.replace(',', '.').filter { it.isDigit() || it == '.' || it == '-' }.take(14) }
                TgInput(
                    value = lat, onValueChange = { setPart(filter(it), lng) }, enabled = enabled,
                    placeholder = "Latitude", isError = values.errors[f.key] != null, contentDescription = "Latitude",
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), modifier = Modifier.weight(1f),
                )
                TgInput(
                    value = lng, onValueChange = { setPart(lat, filter(it)) }, enabled = enabled,
                    placeholder = "Longitude", isError = values.errors[f.key] != null, contentDescription = "Longitude",
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), modifier = Modifier.weight(1f),
                )
            }
            Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
                if (enabled) TgButton(if (locating) "Mencari lokasi…" else "Ambil lokasi", {
                    if (locating) return@TgButton
                    val granted = ContextCompat.checkSelfPermission(context, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED ||
                        ContextCompat.checkSelfPermission(context, Manifest.permission.ACCESS_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED
                    if (granted) locate() else askLocation.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION))
                }, Modifier.weight(1f), theme = TgTint.Blue, variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.MyLocation, loading = locating)
                val la = lat.toDoubleOrNull(); val ln = lng.toDoubleOrNull()
                if (la != null && ln != null) TgButton("Lihat peta", { openMap(context, la, ln) }, Modifier.weight(1f), variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.Map)
            }
        }
    }
}

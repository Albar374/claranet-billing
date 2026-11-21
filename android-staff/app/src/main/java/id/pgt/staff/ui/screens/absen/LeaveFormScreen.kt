package id.pgt.staff.ui.screens.absen

import android.net.Uri
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.Send
import androidx.compose.material.icons.outlined.AttachFile
import androidx.compose.material.icons.outlined.BeachAccess
import androidx.compose.material.icons.outlined.CalendarMonth
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.Scaffold
import androidx.compose.material3.rememberDatePickerState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import id.pgt.staff.data.LeaveBalance
import id.pgt.staff.data.LeaveType
import id.pgt.staff.deps
import id.pgt.staff.ui.components.BackTopBar
import id.pgt.staff.ui.components.Banner
import id.pgt.staff.ui.components.Files
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.Tone
import id.pgt.staff.ui.ds.TgAlertDialog
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgField
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgIconTile
import id.pgt.staff.ui.ds.TgInput
import id.pgt.staff.ui.ds.TgListItem
import id.pgt.staff.ui.ds.TgSelect
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTextArea
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgYGroup
import kotlinx.coroutines.launch
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneOffset

private val Fallback = listOf(
    "SAKIT" to "Sakit", "TAHUNAN" to "Cuti Tahunan", "DARURAT" to "Darurat", "REQUEST_OPS" to "Request Operasional",
    "REIMBURSE" to "Reimburse", "LEMBURAN_JAM" to "Lembur (Jam)", "TUKAR_LIBUR" to "Tukar Libur",
    "KEPERLUAN_KELUARGA" to "Keperluan Keluarga", "LAINNYA" to "Lainnya",
).map { LeaveType(it.first, it.second) }

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun LeaveFormScreen(onBack: () -> Unit, onDone: () -> Unit) {
    val d = deps()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var types by remember { mutableStateOf(Fallback) }
    LaunchedEffect(Unit) { runCatching { d.api.leaveTypes() }.onSuccess { if (it.isNotEmpty()) types = it } }

    var type by rememberSaveable { mutableStateOf("SAKIT") }
    // Saldo cuti tahunan (GET /api/staff/cuti/saldo) — dimuat saat pertama memilih Cuti Tahunan.
    var balance by remember { mutableStateOf<LeaveBalance?>(null) }
    LaunchedEffect(type) {
        if (type == "TAHUNAN" && d.me.features.leaveBalance && balance == null) {
            runCatching { d.api.leaveBalance() }.onSuccess { balance = it }
        }
    }
    var start by rememberSaveable { mutableStateOf(LocalDate.now().toString()) }
    var end by rememberSaveable { mutableStateOf(LocalDate.now().toString()) }
    var reason by rememberSaveable { mutableStateOf("") }
    var hours by rememberSaveable { mutableStateOf("") }
    var amount by rememberSaveable { mutableStateOf("") }
    var target by rememberSaveable { mutableStateOf("") }
    var notes by rememberSaveable { mutableStateOf("") }
    var attachment by rememberSaveable { mutableStateOf<String?>(null) }
    var picking by remember { mutableStateOf<String?>(null) }
    var reasonError by remember { mutableStateOf<String?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var sending by remember { mutableStateOf(false) }
    var confirmDiscard by remember { mutableStateOf(false) }

    val dirty = reason.isNotBlank() || notes.isNotBlank() || attachment != null || hours.isNotBlank() || amount.isNotBlank()
    BackHandler(enabled = dirty && !sending) { confirmDiscard = true }
    val back = { if (dirty && !sending) confirmDiscard = true else onBack() }

    val pickFile = rememberLauncherForActivityResult(ActivityResultContracts.OpenDocument()) { uri: Uri? -> if (uri != null) attachment = uri.toString() }

    fun submit() {
        reasonError = if (reason.isBlank()) "Alasan wajib diisi." else null
        if (reasonError != null) return
        if (end < start) { error = "Tanggal selesai tidak boleh sebelum tanggal mulai."; return }
        sending = true; error = null
        scope.launch {
            try {
                val file = attachment?.let { Files.prepareUpload(context, Uri.parse(it)) }
                d.api.submitLeave(
                    mapOf(
                        "leave_type" to type, "reason" to reason.trim(), "date_start" to start, "date_end" to end,
                        "request_hours" to hours.takeIf { type == "LEMBURAN_JAM" },
                        "request_amount" to amount.filter(Char::isDigit).takeIf { type == "REIMBURSE" || type == "REQUEST_OPS" },
                        "target_date" to target.takeIf { type == "TUKAR_LIBUR" },
                        "notes" to notes.trim(),
                    ),
                    file?.first, file?.second,
                )
                onDone()
            } catch (e: Exception) {
                error = e.message ?: "Pengajuan gagal dikirim."
            } finally { sending = false }
        }
    }

    LeaveFormContent(
        types = types, type = type, onType = { type = it },
        start = start, end = end, target = target, onPickDate = { picking = it },
        hours = hours, onHours = { v -> hours = v.filter { it.isDigit() || it == '.' }.take(5) },
        amount = amount, onAmount = { v -> amount = v.filter(Char::isDigit).take(12) },
        reason = reason, onReason = { if (it.length <= 2000) { reason = it; reasonError = null } }, reasonError = reasonError,
        notes = notes, onNotes = { if (it.length <= 1000) notes = it },
        attachmentName = attachment?.let { Files.displayName(context, Uri.parse(it)) ?: "Lampiran" },
        onPickFile = { pickFile.launch(arrayOf("image/*", "application/pdf")) },
        onRemoveFile = { attachment = null },
        error = error, sending = sending, onSubmit = ::submit, onBack = back,
        leaveBalance = balance.takeIf { type == "TAHUNAN" },
    )

    picking?.let { which ->
        val initial = when (which) { "start" -> start; "end" -> end; else -> target.ifBlank { LocalDate.now().toString() } }
        val state = rememberDatePickerState(initialSelectedDateMillis = LocalDate.parse(initial).atStartOfDay().toInstant(ZoneOffset.UTC).toEpochMilli())
        DatePickerDialog(
            onDismissRequest = { picking = null },
            confirmButton = {
                TgButton("Pilih", {
                    state.selectedDateMillis?.let { ms ->
                        val date = Instant.ofEpochMilli(ms).atZone(ZoneOffset.UTC).toLocalDate().toString()
                        when (which) {
                            "start" -> { start = date; if (end < date) end = date }
                            "end" -> end = date
                            else -> target = date
                        }
                    }
                    picking = null
                }, theme = TgTint.Blue, variant = TgButtonVariant.Chromeless)
            },
            dismissButton = { TgButton("Batal", { picking = null }, variant = TgButtonVariant.Chromeless) },
        ) { DatePicker(state) }
    }

    if (confirmDiscard) DiscardLeaveDialog(onDiscard = { confirmDiscard = false; onBack() }, onDismiss = { confirmDiscard = false })
}

/** Formulir pengajuan izin (stateless) — dipakai layar asli & preview. */
@Composable
fun LeaveFormContent(
    types: List<LeaveType>, type: String, onType: (String) -> Unit,
    start: String, end: String, target: String, onPickDate: (String) -> Unit,
    hours: String, onHours: (String) -> Unit,
    amount: String, onAmount: (String) -> Unit,
    reason: String, onReason: (String) -> Unit, reasonError: String?,
    notes: String, onNotes: (String) -> Unit,
    attachmentName: String?, onPickFile: () -> Unit, onRemoveFile: () -> Unit,
    error: String?, sending: Boolean, onSubmit: () -> Unit, onBack: () -> Unit,
    /** Saldo cuti tahunan; tampil sebagai kartu bila jenis = Cuti Tahunan (null = disembunyikan). */
    leaveBalance: LeaveBalance? = null,
) {
    Scaffold(
        topBar = { BackTopBar("Ajukan izin", onBack) },
        containerColor = TgTheme.colors.page,
        bottomBar = {
            Column(Modifier.fillMaxWidth()) {
                TgSeparator()
                Column(Modifier.navigationBarsPadding().imePadding().padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3)) {
                    TgButton(
                        "Kirim pengajuan", onSubmit, Modifier.fillMaxWidth(),
                        theme = TgTint.Blue, solid = true, size = TgControlSize.S5, iconLeft = Icons.AutoMirrored.Outlined.Send, loading = sending,
                    )
                }
            }
        },
    ) { pad ->
        Column(
            Modifier.fillMaxSize().padding(pad).verticalScroll(rememberScrollState()).padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
            verticalArrangement = Arrangement.spacedBy(TgSpace.s3_5),
        ) {
            if (leaveBalance != null && type == "TAHUNAN") LeaveBalanceCard(leaveBalance, start, end)
            TgCard {
                Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3_5)) {
                    TgField("Jenis pengajuan", required = true) {
                        TgSelect(
                            options = types,
                            selected = types.firstOrNull { it.key == type },
                            onSelect = { onType(it.key) },
                            label = { it.label },
                            title = "Jenis pengajuan",
                            modifier = Modifier.fillMaxWidth(),
                        )
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
                        DateField("Mulai", start, Modifier.weight(1f)) { onPickDate("start") }
                        DateField("Selesai", end, Modifier.weight(1f)) { onPickDate("end") }
                    }
                    if (type == "TUKAR_LIBUR") DateField("Tanggal pengganti", target.ifBlank { null }, Modifier.fillMaxWidth()) { onPickDate("target") }
                    if (type == "LEMBURAN_JAM") TgField("Jumlah jam lembur") {
                        TgInput(
                            hours, onHours, Modifier.fillMaxWidth(), placeholder = "mis. 2.5",
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                        )
                    }
                    if (type == "REIMBURSE" || type == "REQUEST_OPS") TgField("Nominal (Rp)", help = amount.toDoubleOrNull()?.let { Fmt.money(it) }) {
                        TgInput(
                            amount, onAmount, Modifier.fillMaxWidth(), placeholder = "0",
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                        )
                    }
                }
            }
            TgCard {
                Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3_5)) {
                    TgField("Alasan", error = reasonError, required = true) {
                        TgTextArea(reason, onReason, Modifier.fillMaxWidth(), placeholder = "Jelaskan alasan pengajuan", isError = reasonError != null)
                    }
                    TgField("Catatan tambahan", help = "Opsional") {
                        TgInput(notes, onNotes, Modifier.fillMaxWidth(), placeholder = "Catatan untuk HR")
                    }
                    TgField("Lampiran", help = "Foto / PDF, maks. 5 MB") {
                        if (attachmentName == null) {
                            TgButton(
                                "Lampirkan foto / PDF", onPickFile, Modifier.fillMaxWidth(),
                                variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.AttachFile,
                            )
                        } else {
                            TgYGroup {
                                item {
                                    TgListItem(
                                        attachmentName,
                                        leading = { TgIconTile(Icons.Outlined.AttachFile, theme = TgTint.Blue, size = 36.dp) },
                                        trailing = { TgIconButton(Icons.Outlined.Close, "Hapus lampiran", onRemoveFile) },
                                        titleMaxLines = 1,
                                    )
                                }
                            }
                        }
                    }
                }
            }
            if (type == "SAKIT") Banner("Untuk sakit lebih dari 1 hari, lampirkan surat dokter.", Tone.Info)
            error?.let { Banner(it, Tone.Danger) }
        }
    }
}

/** Angka hari tanpa ".0". */
private fun days(v: Double): String = if (v == Math.floor(v)) v.toLong().toString() else String.format(java.util.Locale("id", "ID"), "%.1f", v)

/**
 * Kartu sisa cuti tahunan. Rentang dipilih dihitung kasar (hari kalender); server menghitung
 * hari kerja terjadwal dan menolak bila sisa tidak cukup.
 */
@Composable
fun LeaveBalanceCard(b: LeaveBalance, start: String, end: String) {
    val c = TgTheme.colors
    val remaining = b.remaining
    val tint = when {
        remaining <= 0 -> TgTint.Red
        remaining <= 3 -> TgTint.Yellow
        else -> TgTint.Green
    }
    val picked = runCatching {
        java.time.temporal.ChronoUnit.DAYS.between(LocalDate.parse(start), LocalDate.parse(end)) + 1
    }.getOrDefault(0L).coerceAtLeast(0L)
    TgCard {
        Row(verticalAlignment = androidx.compose.ui.Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
            TgIconTile(Icons.Outlined.BeachAccess, theme = tint)
            Column(Modifier.weight(1f)) {
                androidx.compose.material3.Text(
                    "Sisa cuti tahunan" + (b.year?.let { " $it" } ?: ""),
                    style = TgTheme.type.small, color = c.colorMuted,
                )
                androidx.compose.material3.Text("${days(remaining)} hari", style = TgTheme.type.h4, color = c.color)
                androidx.compose.material3.Text(
                    "Hak ${days(b.entitlement)} · terpakai ${days(b.used)}" + (if (b.pending > 0) " · menunggu ${days(b.pending)}" else ""),
                    style = TgTheme.type.small, color = c.colorMuted,
                )
            }
        }
        if (picked > remaining) {
            androidx.compose.foundation.layout.Spacer(Modifier.padding(top = TgSpace.s2))
            Banner(
                "Rentang dipilih $picked hari kalender, melebihi sisa cuti. Hanya hari kerja terjadwal yang dihitung — bila tetap kurang, pengajuan ditolak.",
                Tone.Warning,
            )
        }
    }
}

@Composable
fun DiscardLeaveDialog(onDiscard: () -> Unit, onDismiss: () -> Unit) {
    TgAlertDialog(
        title = "Buang pengajuan ini?",
        onDismiss = onDismiss,
        confirmText = "Buang",
        onConfirm = onDiscard,
        description = "Isian yang sudah Anda tulis akan hilang.",
        dismissText = "Lanjut mengisi",
        destructive = true,
    )
}

@Composable
private fun DateField(label: String, iso: String?, modifier: Modifier, onClick: () -> Unit) {
    // Input read-only + lapisan klik di atasnya (input menelan klik bila tidak).
    Box(modifier) {
        TgField(label) {
            Box {
                TgInput(
                    value = iso?.let { Fmt.date(it) } ?: "", onValueChange = {}, readOnly = true,
                    placeholder = "Pilih tanggal", modifier = Modifier.fillMaxWidth(),
                    trailing = { Icon(Icons.Outlined.CalendarMonth, contentDescription = null, tint = TgTheme.colors.colorMuted) },
                    contentDescription = label,
                )
                Box(
                    Modifier.matchParentSize().clickable(onClickLabel = "Pilih tanggal $label", role = Role.Button, onClick = onClick)
                        .semantics { contentDescription = "$label: ${iso?.let { Fmt.date(it) } ?: "belum dipilih"}" },
                )
            }
        }
    }
}

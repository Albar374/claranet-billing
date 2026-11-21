package id.pgt.staff.ui.screens.hris

import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.rememberTgEnterState
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.layout.Box
import android.net.Uri
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.AttachFile
import androidx.compose.material.icons.outlined.EditCalendar
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material.icons.outlined.Send
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.style.TextOverflow
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.pgt.staff.data.Correction
import id.pgt.staff.data.CorrectionList
import id.pgt.staff.deps
import id.pgt.staff.ui.components.Banner
import id.pgt.staff.ui.components.EmptyState
import id.pgt.staff.ui.components.Files
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.RefreshOnResume
import id.pgt.staff.ui.components.StatusBadge
import id.pgt.staff.ui.components.Tone
import id.pgt.staff.ui.components.UiState
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.ds.TgAlertDialog
import id.pgt.staff.ui.ds.TgAvatar
import id.pgt.staff.ui.ds.TgBadge
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgField
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTextArea
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgToastState
import id.pgt.staff.ui.ds.rememberTgToastState
import kotlinx.coroutines.launch
import java.time.LocalDate

/** Daftar koreksi absensi milik sendiri (lupa absen / jam salah). */
@Composable
fun CorrectionsScreen(onBack: () -> Unit, onNew: () -> Unit) {
    val d = deps()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val toast = rememberTgToastState()
    val vm = rememberResource("my-corrections") { d.api.corrections() }
    RefreshOnResume(vm)
    val state by vm.state.collectAsStateWithLifecycle()
    var open by remember { mutableStateOf<Correction?>(null) }

    CorrectionsContent(state, onBack = onBack, onNew = onNew, onRetry = { vm.load() }, onOpen = { open = it }, toast = toast)

    open?.let { c ->
        CorrectionSheet(c, onDismiss = { open = null }, onAttachment = {
            scope.launch {
                runCatching { Files.openProtected(context, d.api, "staff/koreksi/${c.id}/lampiran", "koreksi-${c.id}") }
                    .onFailure { toast.show(it.message ?: "Gagal membuka lampiran.", tone = TgTint.Red) }
            }
        })
    }
}

@Composable
internal fun CorrectionsContent(
    state: UiState<CorrectionList>,
    onBack: () -> Unit,
    onNew: () -> Unit,
    onRetry: () -> Unit,
    onOpen: (Correction) -> Unit,
    toast: TgToastState? = null,
) {
    val enter = rememberTgEnterState()
    HrisScaffold(
        "Koreksi absensi", onBack, toast,
        bottom = { TgButton("Ajukan koreksi", onNew, Modifier.fillMaxWidth(), theme = TgTint.Blue, solid = true, size = TgControlSize.S5, iconLeft = Icons.Outlined.Add) },
    ) { mod ->
        StateContent(state, onRetry, mod) { list ->
            LazyColumn(contentPadding = PaddingValues(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5), verticalArrangement = Arrangement.spacedBy(TgSpace.cardGap)) {
                if (list.data.isEmpty()) item {
                    EmptyState("Belum ada koreksi", "Lupa absen atau jam absen salah? Ajukan koreksi, HR akan memeriksa lalu memperbaiki absensi Anda.", icon = Icons.Outlined.EditCalendar)
                }
                itemsIndexed(list.data, key = { _, it -> it.id }) { i, c ->
                    Box(Modifier.enter3d(i, enter, c.id)) { CorrectionCard(c, showEmployee = false) { onOpen(c) } }
                }
            }
        }
    }
}

fun correctionTimes(c: Correction) = listOfNotNull(c.checkIn?.let { "Masuk $it" }, c.checkOut?.let { "Pulang $it" }).joinToString(" · ")

/** Kartu koreksi: avatar (bila karyawan lain) + judul + badge status, jam koreksi, alasan. */
@Composable
fun CorrectionCard(c: Correction, showEmployee: Boolean, footer: (@Composable () -> Unit)? = null, onClick: () -> Unit) {
    val col = TgTheme.colors
    TgCard(onClick = onClick, onClickLabel = "Lihat detail koreksi") {
        Row(verticalAlignment = Alignment.Top, horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
            if (showEmployee) TgAvatar(c.employee?.name ?: "-")
            Column(Modifier.weight(1f)) {
                Text(
                    if (showEmployee) c.employee?.name ?: "-" else Fmt.dayShort(c.date),
                    style = TgTheme.type.h6, color = col.color, maxLines = 1, overflow = TextOverflow.Ellipsis,
                )
                MutedText(if (showEmployee) Fmt.date(c.date) + " · " + c.number else c.number)
            }
            StatusBadge(c.statusLabel, c.status)
        }
        if (!c.checkIn.isNullOrBlank() || !c.checkOut.isNullOrBlank()) {
            Spacer(Modifier.height(TgSpace.s3))
            ClockPair(c.checkIn, c.checkOut)
        }
        if (!c.reason.isNullOrBlank()) {
            Spacer(Modifier.height(TgSpace.s2_5))
            Text(c.reason, style = TgTheme.type.body(4), color = col.color, maxLines = 3, overflow = TextOverflow.Ellipsis)
        }
        if (c.status == "REJECTED" && !c.reviewNote.isNullOrBlank()) {
            Spacer(Modifier.height(TgSpace.s2))
            Text("Alasan ditolak: ${c.reviewNote}", style = TgTheme.type.body(3), color = col.tint(TgTint.Red).surface1.color)
        }
        footer?.invoke()
    }
}

@Composable
fun CorrectionDetail(c: Correction) {
    Column(Modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            CardTitle("Koreksi ${c.number}", Modifier.weight(1f), subtitle = c.employee?.let { "${it.name}${it.code?.let { k -> " · $k" } ?: ""}" })
            StatusBadge(c.statusLabel, c.status)
        }
        Spacer(Modifier.height(TgSpace.s3))
        Text(Fmt.date(c.date), style = TgTheme.type.label(3), color = TgTheme.colors.colorMuted)
        Spacer(Modifier.height(TgSpace.s1_5))
        ClockPair(c.checkIn, c.checkOut)
        Spacer(Modifier.height(TgSpace.s2))
        DetailRow("Alasan", c.reason ?: "-")
        DetailRow("Diajukan", Fmt.dateTime(c.createdAt), divider = c.reviewerName != null || !c.reviewNote.isNullOrBlank())
        if (c.reviewerName != null) DetailRow("Ditinjau oleh", c.reviewerName, divider = !c.reviewNote.isNullOrBlank())
        if (!c.reviewNote.isNullOrBlank()) DetailRow("Catatan HR", c.reviewNote, divider = false)
    }
}

@Composable
fun CorrectionFormScreen(onBack: () -> Unit, onDone: () -> Unit) {
    val d = deps()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var date by rememberSaveable { mutableStateOf(LocalDate.now().minusDays(1).toString()) }
    var checkIn by rememberSaveable { mutableStateOf("") }
    var checkOut by rememberSaveable { mutableStateOf("") }
    var reason by rememberSaveable { mutableStateOf("") }
    var attachment by rememberSaveable { mutableStateOf<String?>(null) }
    var picking by remember { mutableStateOf<String?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var sending by remember { mutableStateOf(false) }
    var confirmDiscard by remember { mutableStateOf(false) }

    val dirty = reason.isNotBlank() || checkIn.isNotBlank() || checkOut.isNotBlank() || attachment != null
    BackHandler(enabled = dirty && !sending) { confirmDiscard = true }
    val back = { if (dirty && !sending) confirmDiscard = true else onBack() }
    val pickFile = rememberLauncherForActivityResult(ActivityResultContracts.OpenDocument()) { uri: Uri? -> if (uri != null) attachment = uri.toString() }

    fun submit() {
        error = when {
            checkIn.isBlank() && checkOut.isBlank() -> "Isi jam masuk dan/atau jam pulang yang benar."
            reason.isBlank() -> "Alasan wajib diisi."
            else -> null
        }
        if (error != null) return
        sending = true
        scope.launch {
            try {
                val file = attachment?.let { Files.prepareUpload(context, Uri.parse(it)) }
                d.api.submitCorrection(
                    mapOf("date" to date, "check_in_time" to checkIn, "check_out_time" to checkOut, "reason" to reason.trim()),
                    file?.first, file?.second,
                )
                onDone()
            } catch (e: Exception) {
                error = e.message ?: "Pengajuan gagal dikirim."
            } finally { sending = false }
        }
    }

    CorrectionFormContent(
        date = date, checkIn = checkIn, checkOut = checkOut, reason = reason, onReason = { reason = it },
        attachmentName = attachment?.let { Files.displayName(context, Uri.parse(it)) ?: "Lampiran" },
        error = error, sending = sending, onBack = back, onSubmit = ::submit,
        onPick = { picking = it }, onClearIn = { checkIn = "" }, onClearOut = { checkOut = "" },
        onAttach = { pickFile.launch(arrayOf("image/*", "application/pdf")) }, onRemoveAttachment = { attachment = null },
    )

    when (picking) {
        "date" -> DatePickerSheet(date, onDismiss = { picking = null }) { date = it }
        "in" -> TimePickerSheet(checkIn.ifBlank { "08:00" }, onDismiss = { picking = null }) { checkIn = it }
        "out" -> TimePickerSheet(checkOut.ifBlank { "17:00" }, onDismiss = { picking = null }) { checkOut = it }
    }

    if (confirmDiscard) DiscardDialog(onKeep = { confirmDiscard = false }, onDiscard = { confirmDiscard = false; onBack() })
}

/** Formulir koreksi tanpa akses API/izin; [onPick] menerima "date" | "in" | "out". */
@Composable
internal fun CorrectionFormContent(
    date: String,
    checkIn: String,
    checkOut: String,
    reason: String,
    onReason: (String) -> Unit,
    attachmentName: String?,
    error: String?,
    sending: Boolean,
    onBack: () -> Unit,
    onSubmit: () -> Unit,
    onPick: (String) -> Unit,
    onClearIn: () -> Unit,
    onClearOut: () -> Unit,
    onAttach: () -> Unit,
    onRemoveAttachment: () -> Unit,
) {
    HrisScaffold(
        "Ajukan koreksi absensi", onBack, toast = null,
        bottom = {
            error?.let { Banner(it, Tone.Danger) }
            TgButton("Kirim ke HR", onSubmit, Modifier.fillMaxWidth(), theme = TgTint.Blue, solid = true, size = TgControlSize.S5, iconLeft = Icons.Outlined.Send, loading = sending)
        },
    ) { mod ->
        Column(
            mod.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
            verticalArrangement = Arrangement.spacedBy(TgSpace.s3),
        ) {
            Banner("Isi jam yang seharusnya tercatat. Setelah disetujui HR, absensi tanggal itu diperbaiki otomatis.", Tone.Info)
            TgCard {
                CardTitle("Waktu yang benar")
                Spacer(Modifier.height(TgSpace.s3))
                DateField("Tanggal", date, Modifier.fillMaxWidth()) { onPick("date") }
                Spacer(Modifier.height(TgSpace.s3))
                Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
                    TimeField("Jam masuk", checkIn, Modifier.weight(1f), onClear = onClearIn) { onPick("in") }
                    TimeField("Jam pulang", checkOut, Modifier.weight(1f), onClear = onClearOut) { onPick("out") }
                }
                Spacer(Modifier.height(TgSpace.s1_5))
                MutedText("Isi salah satu atau keduanya.")
            }
            TgCard {
                TgField("Alasan", required = true, help = "${reason.length}/2000") {
                    TgTextArea(reason, { if (it.length <= 2000) onReason(it) }, placeholder = "Contoh: HP mati saat jam pulang", minLines = 3)
                }
                Spacer(Modifier.height(TgSpace.s3_5))
                TgField("Lampiran bukti (opsional)", help = "Foto atau PDF, mis. surat tugas.") {
                    if (attachmentName == null) {
                        TgButton("Pilih file", onAttach, Modifier.fillMaxWidth(), variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.AttachFile)
                    } else {
                        AttachmentRow(attachmentName, Icons.Outlined.AttachFile, onRemoveAttachment)
                    }
                }
            }
        }
    }
}

@Composable
fun DiscardDialog(onKeep: () -> Unit, onDiscard: () -> Unit) = TgAlertDialog(
    title = "Buang pengajuan ini?",
    description = "Isian yang sudah Anda tulis akan hilang.",
    onDismiss = onKeep,
    confirmText = "Buang",
    onConfirm = onDiscard,
    dismissText = "Lanjut mengisi",
    destructive = true,
    icon = Icons.Outlined.WarningAmber,
)

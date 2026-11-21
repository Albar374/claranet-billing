package id.pgt.staff.ui.screens.hris

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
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
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import id.pgt.staff.ui.ds.TgRadius
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.AttachFile
import androidx.compose.material.icons.outlined.Check
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.DoneAll
import androidx.compose.material.icons.outlined.EventBusy
import androidx.compose.material.icons.outlined.NotificationsNone
import androidx.compose.material.icons.outlined.ReceiptLong
import androidx.compose.material.icons.outlined.TaskAlt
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
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.stateDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.pgt.staff.data.AppNotification
import id.pgt.staff.data.Approvals
import id.pgt.staff.data.Correction
import id.pgt.staff.data.NotificationList
import id.pgt.staff.data.Reimbursement
import id.pgt.staff.deps
import id.pgt.staff.ui.components.EmptyState
import id.pgt.staff.ui.components.Files
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.RefreshOnResume
import id.pgt.staff.ui.components.UiState
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.ds.TgAlertDialog
import id.pgt.staff.ui.ds.TgBadge
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgField
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgSegmented
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgSheet
import id.pgt.staff.ui.ds.TgSheetSnap
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTextArea
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgToastState
import id.pgt.staff.ui.ds.rememberTgToastState
import kotlinx.coroutines.launch
import kotlinx.coroutines.delay
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.material3.Icon
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import id.pgt.staff.ui.ds.motion.TgAnimatedCounter
import id.pgt.staff.ui.ds.motion.TgFlipCard
import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.rememberTgEnterState
import id.pgt.staff.ui.ds.motion.rememberTgHaptics

/** Item yang sedang diputuskan: koreksi atau reimbursement, setujui atau tolak. */
internal data class Decision(val correction: Correction? = null, val reimbursement: Reimbursement? = null, val approve: Boolean) {
    /** Kunci kartu di daftar (sama dengan key LazyColumn). */
    val key: String get() = correction?.let { "c${it.id}" } ?: "r${reimbursement?.id}"
}

/** Lama sisi status ditampilkan sebelum daftar dimuat ulang. */
private const val DecisionFlipHoldMs = 750L

/** Kotak persetujuan koordinator / HR / Finance. Transfer dana tetap di web (butuh akun kas & bukti). */
@Composable
fun ApprovalsScreen(onBack: () -> Unit) {
    val d = deps()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val toast = rememberTgToastState()
    val vm = rememberResource("approvals") { d.api.approvals() }
    RefreshOnResume(vm)
    val state by vm.state.collectAsStateWithLifecycle()
    var tab by rememberSaveable { mutableStateOf<String?>("reimburse") }
    var openR by remember { mutableStateOf<Reimbursement?>(null) }
    var openC by remember { mutableStateOf<Correction?>(null) }
    var decision by remember { mutableStateOf<Decision?>(null) }
    // Kartu yang baru diputuskan -> dibalik 3D ke sisi status sebelum daftar dimuat ulang (tampilan saja).
    var decided by remember { mutableStateOf<Map<String, Boolean>>(emptyMap()) }
    val haptics = rememberTgHaptics()

    fun decide(dec: Decision, note: String) {
        decision = null; openR = null; openC = null
        scope.launch {
            val r = runCatching {
                dec.correction?.let { d.api.reviewCorrection(it.id, dec.approve, note).message }
                    ?: d.api.reviewReimbursement(dec.reimbursement!!.id, dec.approve, note).message
            }
            if (r.isSuccess) {
                decided = decided + (dec.key to dec.approve)
                if (dec.approve) haptics.confirm() else haptics.reject()
                delay(DecisionFlipHoldMs)
            }
            vm.load(silent = true)
            toast.show(r.getOrElse { it.message ?: "Gagal menyimpan keputusan." }, tone = if (r.isSuccess) TgTint.Green else TgTint.Red)
        }
    }

    ApprovalsContent(
        state = state, tab = tab, onTab = { tab = it }, onBack = onBack, onRetry = { vm.load() },
        onOpenCorrection = { openC = it }, onOpenReimbursement = { openR = it }, onDecide = { decision = it }, toast = toast,
        decided = decided,
    )

    openC?.let { c ->
        CorrectionSheet(c, onDismiss = { openC = null }, onAttachment = {
            scope.launch { runCatching { Files.openProtected(context, d.api, "staff/koreksi/${c.id}/lampiran", "koreksi-${c.id}") }.onFailure { toast.show(it.message ?: "Gagal.", tone = TgTint.Red) } }
        }, onDecide = { decision = it })
    }
    openR?.let { r ->
        ReimbursementSheet(r, onDismiss = { openR = null }, showTransferProof = false, onOpenFile = { kind ->
            scope.launch { runCatching { Files.openProtected(context, d.api, "staff/reimburse/${r.id}/$kind", "reimburse-${r.id}") }.onFailure { toast.show(it.message ?: "Gagal.", tone = TgTint.Red) } }
        }, onDecide = { decision = it })
    }

    decision?.let { dec -> DecisionDialog(dec.approve, onDismiss = { decision = null }) { note -> decide(dec, note) } }
}

/** Tampilan kotak persetujuan tanpa akses API (dipakai layar asli & pratinjau). */
@Composable
internal fun ApprovalsContent(
    state: UiState<Approvals>,
    tab: String?,
    onTab: (String?) -> Unit,
    onBack: () -> Unit,
    onRetry: () -> Unit,
    onOpenCorrection: (Correction) -> Unit,
    onOpenReimbursement: (Reimbursement) -> Unit,
    onDecide: (Decision) -> Unit,
    toast: TgToastState? = null,
    decided: Map<String, Boolean> = emptyMap(),
) {
    val enter = rememberTgEnterState()
    HrisScaffold("Persetujuan", onBack, toast) { mod ->
        StateContent(state, onRetry, mod) { a ->
            Column(Modifier.fillMaxSize()) {
                ApprovalsHero(a, Modifier.padding(start = TgSpace.screenEdge, end = TgSpace.screenEdge, top = TgSpace.s3))
                TgSegmented(
                    listOf("Reimbursement · ${a.reimbursements.size}", "Koreksi absen · ${a.corrections.size}"),
                    selected = if (tab == "koreksi") 1 else 0,
                    onSelect = { onTab(if (it == 1) "koreksi" else "reimburse") },
                    modifier = Modifier.padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3),
                )
                LazyColumn(
                    contentPadding = PaddingValues(start = TgSpace.screenEdge, end = TgSpace.screenEdge, top = TgSpace.s1_5, bottom = TgSpace.s3_5),
                    verticalArrangement = Arrangement.spacedBy(TgSpace.s3),
                ) {
                    if (tab == "koreksi") {
                        if (a.corrections.isEmpty()) item { EmptyState("Tidak ada koreksi menunggu", "Semua pengajuan koreksi sudah diputuskan.", icon = Icons.Outlined.TaskAlt) }
                        itemsIndexed(a.corrections, key = { _, it -> "c${it.id}" }) { i, c ->
                            DecisionFlip(decided["c${c.id}"], Modifier.enter3d(i, enter, "c${c.id}")) {
                                CorrectionCard(c, showEmployee = true, footer = {
                                    DecisionButtons(onReject = { onDecide(Decision(correction = c, approve = false)) }, onApprove = { onDecide(Decision(correction = c, approve = true)) })
                                }) { onOpenCorrection(c) }
                            }
                        }
                    } else {
                        if (a.reimbursements.isEmpty()) item { EmptyState("Tidak ada reimbursement menunggu", "Semua pengajuan dana sudah diputuskan.", icon = Icons.Outlined.TaskAlt) }
                        itemsIndexed(a.reimbursements, key = { _, it -> "r${it.id}" }) { i, r ->
                            DecisionFlip(decided["r${r.id}"], Modifier.enter3d(i, enter, "r${r.id}")) {
                            ReimbursementCard(r, showEmployee = true, footer = {
                                DecisionButtons(
                                    onReject = if (r.can?.reject == true) ({ onDecide(Decision(reimbursement = r, approve = false)) }) else null,
                                    onApprove = if (r.can?.approve == true) ({ onDecide(Decision(reimbursement = r, approve = true)) }) else null,
                                    approveLabel = if (r.status == "PENDING_FINANCE") "ACC Finance" else "Setujui",
                                )
                            }) { onOpenReimbursement(r) }
                            }
                        }
                    }
                }
            }
        }
    }
}

/**
 * Kartu pengajuan yang bisa "dibalik" 3D: [approved] null = sisi depan (kartu biasa); true/false = sisi belakang
 * hijau "Disetujui" / merah "Ditolak". Sisi belakang menumpuk di atas salinan tak terlihat sisi depan supaya
 * tinggi kartu tidak melompat. Reduce motion => crossfade (TgFlipCard).
 */
@Composable
private fun DecisionFlip(approved: Boolean?, modifier: Modifier = Modifier, front: @Composable () -> Unit) {
    TgFlipCard(
        flipped = approved != null, modifier = modifier,
        front = front,
        back = {
            val set = TgTheme.colors.tint(if (approved == true) TgTint.Green else TgTint.Red)
            val shape = RoundedCornerShape(TgRadius.card)
            Box {
                Box(Modifier.alpha(0f).clearAndSetSemantics { }) { front() }
                Column(
                    Modifier.matchParentSize().clip(shape).background(Brush.linearGradient(listOf(set.c(3), set.c(5))))
                        .border(1.dp, set.c(7), shape).pointerInput(Unit) { detectTapGestures { } }
                        .semantics(mergeDescendants = true) { liveRegion = LiveRegionMode.Polite },
                    verticalArrangement = Arrangement.Center, horizontalAlignment = Alignment.CenterHorizontally,
                ) {
                    Icon(
                        if (approved == true) Icons.Outlined.TaskAlt else Icons.Outlined.Close, contentDescription = null,
                        tint = set.c(11), modifier = Modifier.size(40.dp),
                    )
                    Spacer(Modifier.height(TgSpace.s2))
                    Text(if (approved == true) "Disetujui" else "Ditolak", style = TgTheme.type.h4, color = set.c(12))
                }
            }
        },
    )
}

/** Hero kotak persetujuan: total menunggu (besar), rincian per jenis, nominal reimbursement yang menunggu. */
@Composable
private fun ApprovalsHero(a: Approvals, modifier: Modifier = Modifier) {
    val total = a.reimbursements.size + a.corrections.size
    HeroPanel(modifier) {
        Text("Menunggu keputusan Anda", style = TgTheme.type.label(3), color = TgTheme.colors.colorMuted)
        Row(verticalAlignment = Alignment.Bottom) {
            TgAnimatedCounter(total, style = TgTheme.type.stat(9), modifier = Modifier.semantics { contentDescription = "$total pengajuan menunggu" })
            Text(" pengajuan", style = TgTheme.type.body(4), color = TgTheme.colors.colorMuted, modifier = Modifier.padding(bottom = TgSpace.s2).clearAndSetSemantics { })
        }
        Spacer(Modifier.height(TgSpace.s2_5))
        Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s4)) {
            HeroStat("Reimbursement", a.reimbursements.size.toString())
            HeroStat("Koreksi absen", a.corrections.size.toString())
            if (a.reimbursements.isNotEmpty()) HeroStat("Nilai diajukan", Fmt.money(a.reimbursements.sumOf { it.amount }), Modifier.weight(1f))
        }
    }
}

/** Sheet detail koreksi; [onDecide] null = tanpa tombol keputusan (daftar milik sendiri). */
@Composable
internal fun CorrectionSheet(c: Correction, onDismiss: () -> Unit, onAttachment: () -> Unit, onDecide: ((Decision) -> Unit)? = null) {
    TgSheet(onDismiss = onDismiss, snap = TgSheetSnap.Half) {
        CorrectionDetail(c)
        Column(Modifier.padding(top = TgSpace.s3_5), verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
            if (c.hasAttachment) TgButton("Buka lampiran", onAttachment, Modifier.fillMaxWidth(), variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.AttachFile)
            if (onDecide != null) DecisionButtons(onReject = { onDecide(Decision(correction = c, approve = false)) }, onApprove = { onDecide(Decision(correction = c, approve = true)) }, divider = false)
        }
    }
}

/** Sheet detail reimbursement; [onOpenFile] menerima "bukti" atau "bukti-transfer". */
@Composable
internal fun ReimbursementSheet(
    r: Reimbursement,
    onDismiss: () -> Unit,
    onOpenFile: (String) -> Unit,
    showTransferProof: Boolean,
    onDecide: ((Decision) -> Unit)? = null,
) {
    TgSheet(onDismiss = onDismiss, snap = TgSheetSnap.Half) {
        ReimbursementDetail(r)
        Column(Modifier.padding(top = TgSpace.s3_5), verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
            if (r.hasAttachment) TgButton("Lihat nota", { onOpenFile("bukti") }, Modifier.fillMaxWidth(), variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.ReceiptLong)
            if (showTransferProof && r.hasTransferProof) TgButton("Lihat bukti transfer", { onOpenFile("bukti-transfer") }, Modifier.fillMaxWidth(), variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.AttachFile)
            if (onDecide != null) DecisionButtons(
                onReject = if (r.can?.reject == true) ({ onDecide(Decision(reimbursement = r, approve = false)) }) else null,
                onApprove = if (r.can?.approve == true) ({ onDecide(Decision(reimbursement = r, approve = true)) }) else null,
                approveLabel = if (r.status == "PENDING_FINANCE") "ACC Finance" else "Setujui",
                divider = false,
            )
        }
    }
}

/** Tolak (outlined merah) + Setujui (solid biru), sama lebar. */
@Composable
private fun DecisionButtons(onReject: (() -> Unit)?, onApprove: (() -> Unit)?, approveLabel: String = "Setujui", divider: Boolean = true) {
    if (onReject == null && onApprove == null) return
    if (divider) {
        Spacer(Modifier.height(TgSpace.s3))
        TgSeparator()
        Spacer(Modifier.height(TgSpace.s3))
    }
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
        if (onReject != null) TgButton("Tolak", onReject, Modifier.weight(1f), theme = TgTint.Red, variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.Close)
        if (onApprove != null) TgButton(approveLabel, onApprove, Modifier.weight(1f), theme = TgTint.Blue, solid = true, iconLeft = Icons.Outlined.Check)
    }
}

@Composable
internal fun DecisionDialog(approve: Boolean, onDismiss: () -> Unit, initialError: Boolean = false, onConfirm: (String) -> Unit) {
    var note by remember { mutableStateOf("") }
    var err by remember { mutableStateOf(initialError) }
    TgAlertDialog(
        title = if (approve) "Setujui pengajuan?" else "Tolak pengajuan?",
        description = if (approve) "Pengajuan diteruskan ke tahap berikutnya." else "Karyawan akan menerima alasan penolakan ini.",
        onDismiss = onDismiss,
        confirmText = if (approve) "Setujui" else "Tolak",
        destructive = !approve,
        icon = if (approve) Icons.Outlined.Check else Icons.Outlined.Close,
        onConfirm = { if (!approve && note.isBlank()) err = true else onConfirm(note.trim()) },
    ) {
        TgField(
            label = if (approve) "Catatan (opsional)" else "Alasan penolakan",
            required = !approve,
            error = if (err) "Alasan penolakan wajib diisi." else null,
        ) {
            TgTextArea(
                note, { note = it.take(1000); err = false }, minLines = 2, maxLines = 5, isError = err,
                placeholder = if (approve) "Tambahkan catatan…" else "Contoh: nota tidak terbaca",
            )
        }
    }
}

/** Notifikasi in-app (pengajuan masuk, disetujui/ditolak, transfer, jadwal shift). */
@Composable
fun NotificationsScreen(
    onBack: () -> Unit,
    onOpenPayslips: (() -> Unit)? = null,
    /** `hr_loan.*` → detail kasbon (id dari url notifikasi; null = buka daftar kasbon). */
    onOpenLoan: ((Int?) -> Unit)? = null,
    /** `hr_contract.*` → Data Kepegawaian. */
    onOpenEmployment: (() -> Unit)? = null,
) {
    val d = deps()
    val scope = rememberCoroutineScope()
    val vm = rememberResource("notifications") { d.api.notifications() }
    RefreshOnResume(vm)
    val state by vm.state.collectAsStateWithLifecycle()

    // Tujuan per notifikasi; null = baris tidak bisa diketuk.
    fun target(n: AppNotification): (() -> Unit)? {
        val type = n.type.orEmpty()
        return when {
            type.contains("payslip") -> onOpenPayslips
            type.contains("loan") -> onOpenLoan?.let { open -> { open(loanIdFrom(n.url)) } }
            type.contains("contract") -> onOpenEmployment
            else -> null
        }
    }

    NotificationsContent(
        state, onBack = onBack, onRetry = { vm.load() },
        onReadAll = { scope.launch { runCatching { d.api.readAllNotifications() }; vm.load(silent = true) } },
        onOpen = { n: AppNotification ->
            target(n)?.let { open ->
                if (!n.read) scope.launch { runCatching { d.api.readNotification(n.id) } }
                open()
            }
        },
        canOpen = { n -> target(n) != null },
        onRead = { n -> scope.launch { runCatching { d.api.readNotification(n.id) }; vm.load(silent = true) } },
    )
}

/** Id kasbon dari url notifikasi (mis. `/absensi/kasbon-saya/12` atau `/absensi/kasbon/12`). */
internal fun loanIdFrom(url: String?): Int? =
    url?.let { Regex("kasbon[\\w-]*/(\\d+)").find(it)?.groupValues?.get(1)?.toIntOrNull() }

@Composable
internal fun NotificationsContent(
    state: UiState<NotificationList>,
    onBack: () -> Unit,
    onRetry: () -> Unit,
    onReadAll: () -> Unit,
    /** Notifikasi yang bisa dibuka (saat ini `payslip.*` → Slip Gaji); null = baris tidak bisa diketuk. */
    onOpen: ((AppNotification) -> Unit)? = null,
    /** Baris mana yang bisa dibuka; null = perilaku lama (`payslip.*`). */
    canOpen: ((AppNotification) -> Boolean)? = null,
    onRead: (AppNotification) -> Unit,
) {
    val c = TgTheme.colors
    val blue = c.tint(TgTint.Blue)
    HrisScaffold("Notifikasi", onBack, toast = null, actions = {
        TgIconButton(Icons.Outlined.DoneAll, contentDescription = "Tandai semua dibaca", onClick = onReadAll)
    }) { mod ->
        StateContent(state, onRetry, mod) { list ->
            LazyColumn(contentPadding = PaddingValues(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5)) {
                if (list.data.isEmpty()) item { EmptyState("Belum ada notifikasi", "Kabar pengajuan, persetujuan, dan jadwal akan muncul di sini.", icon = Icons.Outlined.NotificationsNone) }
                if (list.data.isNotEmpty()) item {
                    TgCard(padding = PaddingValues(0.dp)) {
                        list.data.forEachIndexed { i, n ->
                            if (i > 0) TgSeparator()
                            val openable = onOpen != null && (canOpen?.invoke(n) ?: (n.type?.contains("payslip") == true))
                            Row(
                                Modifier.fillMaxWidth()
                                    .let { m -> if (openable) m.clickable(onClickLabel = "Buka") { onOpen?.invoke(n) } else m }
                                    .let { m -> if (!n.read) m.background(blue.c(2)) else m }
                                    .padding(start = TgSpace.s3_5, end = TgSpace.s1_5, top = TgSpace.s3, bottom = TgSpace.s3),
                                verticalAlignment = Alignment.Top,
                            ) {
                                Spacer(
                                    Modifier.padding(top = 7.dp).size(8.dp)
                                        .background(if (n.read) c.color(5) else blue.c(9), CircleShape)
                                        .clearAndSetSemantics { },
                                )
                                Column(
                                    Modifier.weight(1f).padding(horizontal = TgSpace.s3)
                                        .semantics(mergeDescendants = true) { if (!n.read) stateDescription = "Belum dibaca" },
                                ) {
                                    Text(n.title, style = TgTheme.type.label(4), color = c.color)
                                    n.body?.let { Text(it, style = TgTheme.type.body(3), color = c.color(11)) }
                                    Text(Fmt.dateTime(n.createdAt), style = TgTheme.type.body(2), color = c.colorMuted, modifier = Modifier.padding(top = TgSpace.s1))
                                }
                                if (!n.read) TgButton("Dibaca", { onRead(n) }, variant = TgButtonVariant.Chromeless, size = TgControlSize.S3, theme = TgTint.Blue)
                            }
                        }
                    }
                }
            }
        }
    }
}

/** Kartu jadwal shift 7 hari ke depan (pola tetap + pengecualian tanggal dari admin). */
@Composable
fun ScheduleCard(days: List<id.pgt.staff.data.ScheduleDay>) {
    if (days.isEmpty()) return
    val c = TgTheme.colors
    TgCard {
        CardTitle("Jadwal shift", subtitle = "Berlaku tetap setiap minggu sampai diubah HR")
        Spacer(Modifier.height(TgSpace.s2_5))
        days.forEachIndexed { i, day ->
            if (i > 1) TgSeparator()
            Row(
                Modifier.fillMaxWidth()
                    .let { m -> if (i == 0) m.padding(bottom = TgSpace.s1).background(c.tint(TgTint.Blue).c(2), RoundedCornerShape(TgRadius.r4)).padding(horizontal = TgSpace.s3) else m }
                    .padding(vertical = TgSpace.s2_5),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Text(
                    (if (i == 0) "Hari ini" else day.day) + " · " + Fmt.date(day.date).substringBeforeLast(' '),
                    style = if (i == 0) TgTheme.type.label(4) else TgTheme.type.body(4), color = c.color, modifier = Modifier.weight(1f),
                )
                Column(horizontalAlignment = Alignment.End, verticalArrangement = Arrangement.spacedBy(TgSpace.s1)) {
                    when {
                        day.off -> TgBadge("Libur", theme = TgTint.Red, icon = Icons.Outlined.EventBusy)
                        day.shift != null -> Text(
                            "${day.shift.name} · ${day.shift.startTime}–${day.shift.endTime}",
                            style = TgTheme.type.body(4).merge(TgTheme.type.tabular), color = c.color,
                        )
                        else -> Text("Pilih shift saat absen", style = TgTheme.type.body(3), color = c.colorMuted)
                    }
                    if (day.source == "date") TgBadge(day.note ?: "Jadwal khusus", theme = TgTint.Blue)
                }
            }
        }
    }
}

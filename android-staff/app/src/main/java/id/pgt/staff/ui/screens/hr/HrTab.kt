package id.pgt.staff.ui.screens.hr

import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.Icon
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.AttachFile
import androidx.compose.material.icons.outlined.Call
import androidx.compose.material.icons.outlined.Check
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.EventAvailable
import androidx.compose.material.icons.outlined.Face
import androidx.compose.material.icons.outlined.Groups
import androidx.compose.material.icons.outlined.HowToReg
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material.icons.outlined.TaskAlt
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.hapticfeedback.HapticFeedbackType
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalHapticFeedback
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.unit.dp
import id.pgt.staff.data.HrAccess
import id.pgt.staff.data.HrEmployees
import id.pgt.staff.data.HrRecords
import id.pgt.staff.data.HrSummary
import id.pgt.staff.data.Leave
import id.pgt.staff.data.LeavePage
import id.pgt.staff.data.NotYetEmployee
import id.pgt.staff.deps
import id.pgt.staff.ui.components.EmptyState
import id.pgt.staff.ui.components.Files
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.RefreshOnResume
import id.pgt.staff.ui.components.ResourceContent
import id.pgt.staff.ui.components.StatusBadge
import id.pgt.staff.ui.components.TabHeader
import id.pgt.staff.ui.components.Tone
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.ds.TgAvatar
import id.pgt.staff.ui.ds.TgBadge
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgDialog
import id.pgt.staff.ui.ds.TgField
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgInput
import id.pgt.staff.ui.ds.TgListItem
import id.pgt.staff.ui.ds.TgProgress
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSectionHeader
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgSheet
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTabItem
import id.pgt.staff.ui.ds.TgTabs
import id.pgt.staff.ui.ds.TgTextArea
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgToastHost
import id.pgt.staff.ui.ds.TgToastState
import id.pgt.staff.ui.ds.TgYGroup
import id.pgt.staff.ui.ds.TgCardVariant
import id.pgt.staff.ui.ds.motion.TgAnimatedCounter
import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.rememberTgEnterState
import id.pgt.staff.ui.ds.rememberTgToastState
import id.pgt.staff.ui.screens.absen.Eyebrow
import id.pgt.staff.ui.screens.absen.FilterRow
import id.pgt.staff.ui.screens.absen.RingSegment
import id.pgt.staff.ui.screens.absen.SegmentRing
import id.pgt.staff.ui.screens.absen.displayNumberStyle
import id.pgt.staff.ui.screens.absen.LeaveCard
import id.pgt.staff.ui.screens.absen.LeaveDetail
import id.pgt.staff.ui.screens.absen.PeriodNavigator
import id.pgt.staff.ui.screens.absen.RecordRow
import id.pgt.staff.ui.screens.absen.Stat
import id.pgt.staff.ui.screens.absen.StatsCard
import kotlinx.coroutines.launch
import java.time.LocalDate

/** Tab yang tampil sesuai hak akses HR. */
fun hrTabs(access: HrAccess?): List<String> = buildList {
    add("Hari ini")
    if (access?.leaves == true) add("Izin")
    if (access?.records == true) add("Absensi")
    if (access?.employees == true) add("Karyawan")
}

@Composable
fun HrTab(onBack: (() -> Unit)? = null) {
    val tabs = hrTabs(deps().me.hr)
    var tab by rememberSaveable { mutableIntStateOf(0) }
    HrTabLayout(tabs, tab, onTab = { tab = it }, onBack = onBack) {
        when (tabs.getOrNull(tab) ?: "Hari ini") {
            "Hari ini" -> TodayPane()
            "Izin" -> LeavesPane()
            "Absensi" -> RecordsPane()
            else -> EmployeesPane()
        }
    }
}

/** Kerangka HR: header + tab. */
@Composable
fun HrTabLayout(tabs: List<String>, tab: Int, onTab: (Int) -> Unit, onBack: (() -> Unit)?, body: @Composable ColumnScope.() -> Unit) {
    Column(Modifier.fillMaxSize().background(TgTheme.colors.page)) {
        // Dibuka dari tab Menu (layar terpisah) → bar dengan tombol kembali, bukan judul tab.
        if (onBack != null) id.pgt.staff.ui.components.BackTopBar("HR Management", onBack, subtitle = Fmt.todayLong())
        else TabHeader("HR Management", Fmt.todayLong())
        if (tabs.size > 1) {
            val items = remember(tabs) { tabs.map { TgTabItem(it) } }
            TgTabs(items, tab.coerceAtMost(tabs.lastIndex), onTab, scrollable = tabs.size > 3)
        }
        body()
    }
}

@Composable
private fun TodayPane() {
    val d = deps()
    val context = LocalContext.current
    val vm = rememberResource("hr-summary") { d.api.hrSummary() }
    RefreshOnResume(vm)
    // Live feed diperbarui tiap 30 detik selama tab terlihat.
    DisposableEffect(vm) { val job = vm.poll(30_000); onDispose { job.cancel() } }

    ResourceContent(vm) { h ->
        HrTodayContent(h, onCall = { e -> context.startActivity(Intent(Intent.ACTION_DIAL, Uri.parse("tel:${e.phone}"))) })
    }
}

/** Dashboard HR hari ini (stateless). */
@Composable
fun HrTodayContent(h: HrSummary, onCall: (NotYetEmployee) -> Unit) {
    val c = TgTheme.colors
    LazyColumn(contentPadding = PaddingValues(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5), verticalArrangement = Arrangement.spacedBy(TgSpace.s3_5)) {
        item(key = "summary") { HrPulseCard(h, Modifier.enter3d(0)) }
        item(key = "live") {
            Column(Modifier.enter3d(1)) {
                TgSectionHeader("Absensi terbaru", subtitle = "Diperbarui otomatis tiap 30 detik")
                if (h.live.isEmpty()) TgYGroup {
                    item { TgListItem("Belum ada yang absen hari ini.", leading = { id.pgt.staff.ui.ds.TgIconTile(Icons.Outlined.HowToReg, theme = TgTint.Gray) }) }
                } else TgYGroup {
                    h.live.forEach { r -> item { RecordRow(r, showName = true) } }
                }
            }
        }
        item(key = "notyet") {
            Column(Modifier.enter3d(2)) {
                TgSectionHeader("Belum absen", action = { TgBadge("${h.notYet.size}", theme = if (h.notYet.isEmpty()) TgTint.Green else TgTint.Red) })
                if (h.notYet.isEmpty()) TgYGroup {
                    item { TgListItem("Semua karyawan sudah absen atau sedang izin.", leading = { id.pgt.staff.ui.ds.TgIconTile(Icons.Outlined.TaskAlt, theme = TgTint.Green) }) }
                } else TgYGroup {
                    h.notYet.forEach { e ->
                        item {
                            TgListItem(
                                e.name,
                                subtitle = listOfNotNull(e.title, e.shift?.let { s -> "$s${e.shiftStart?.let { " · $it" } ?: ""}" }).joinToString(" · "),
                                leading = { TgAvatar(e.name) },
                                trailing = {
                                    if (!e.phone.isNullOrBlank()) TgIconButton(
                                        Icons.Outlined.Call, "Telepon ${e.name}", { onCall(e) },
                                        theme = TgTint.Green, variant = TgButtonVariant.Outlined,
                                    )
                                },
                            )
                        }
                    }
                }
            }
        }
    }
}

/** Kartu hero HR: persentase kehadiran display + cincin tersegmen + 4 angka berwarna. */
@Composable
fun HrPulseCard(h: HrSummary, modifier: Modifier = Modifier) {
    val c = TgTheme.colors
    val t = h.summary
    // Hadir (tepat waktu) & terlambat dipisah agar segmen tidak dobel bila server menghitung terlambat di dalam hadir.
    val onTime = (t.present - t.late).coerceAtLeast(0)
    val ratio = if (t.total > 0) (t.present.toFloat() / t.total).coerceIn(0f, 1f) else 0f
    val green = c.tint(TgTint.Green).palette[8]
    val yellow = c.tint(TgTint.Yellow).palette[8]
    val blue = c.tint(TgTint.Blue).palette[8]
    val red = c.tint(TgTint.Red).palette[8]
    TgCard(modifier, variant = TgCardVariant.Elevated) {
        Eyebrow("Kehadiran hari ini", Modifier.semantics { heading() })
        Spacer(Modifier.height(TgSpace.s2))
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f).clearAndSetSemantics {
                contentDescription = "Kehadiran ${(ratio * 100).toInt()} persen, ${t.present} dari ${t.total} karyawan"
            }) {
                TgAnimatedCounter((ratio * 100).toInt(), style = displayNumberStyle(), color = c.color, format = { "$it%" })
                Text("${t.present} dari ${t.total} karyawan hadir", style = TgTheme.type.body(3), color = c.colorMuted)
            }
            Spacer(Modifier.width(TgSpace.s3))
            SegmentRing(
                listOf(RingSegment(onTime, green), RingSegment(t.late, yellow), RingSegment(t.onLeave, blue), RingSegment(t.absent, red)),
                total = t.total, size = 96.dp, stroke = 10.dp,
                modifier = Modifier.clearAndSetSemantics { },
            ) {
                Icon(Icons.Outlined.Groups, contentDescription = null, tint = c.colorMuted, modifier = Modifier.size(28.dp))
            }
        }
        Spacer(Modifier.height(TgSpace.s3_5))
        TgSeparator()
        Spacer(Modifier.height(TgSpace.s3))
        Row(Modifier.fillMaxWidth()) {
            listOf(
                Triple(t.present, "Hadir", green), Triple(t.late, "Terlambat", yellow),
                Triple(t.onLeave, "Izin", blue), Triple(t.absent, "Belum", red),
            ).forEach { (v, label, col) ->
                Column(Modifier.weight(1f).clearAndSetSemantics { contentDescription = "$label: $v" }) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Box(Modifier.size(8.dp).background(col, CircleShape))
                        Spacer(Modifier.width(TgSpace.s1_5))
                        Text(label, style = TgTheme.type.label(1), color = c.colorMuted, maxLines = 1)
                    }
                    TgAnimatedCounter(v, style = TgTheme.type.stat(7), color = c.color)
                }
            }
        }
        Spacer(Modifier.height(TgSpace.s3))
        Text(
            "${t.checkedOut} sudah pulang · ${h.pendingLeaves} izin menunggu persetujuan",
            style = TgTheme.type.body(3), color = c.colorMuted,
        )
    }
}

@Composable
private fun LeavesPane() {
    val d = deps()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val haptic = LocalHapticFeedback.current
    val toast = rememberTgToastState()
    var status by rememberSaveable { mutableStateOf<String?>("PENDING") }
    val vm = rememberResource("hr-leaves-$status") { d.api.hrLeaves(status) }
    var open by remember { mutableStateOf<Leave?>(null) }
    var decide by remember { mutableStateOf<Pair<Leave, Boolean>?>(null) }

    HrLeavesLayout(status, onStatus = { status = it }, toast = toast) {
        ResourceContent(vm) { page ->
            HrLeavesList(page, status, onOpen = { open = it }, onDecide = { leave, approve -> decide = leave to approve })
        }
    }

    open?.let { leave ->
        TgSheet(onDismiss = { open = null }) {
            HrLeaveSheetBody(leave, onOpenAttachment = {
                scope.launch {
                    runCatching { Files.openProtected(context, d.api, "staff/hr/izin/${leave.id}/lampiran", "izin-${leave.id}") }
                        .onFailure { toast.show(it.message ?: "Gagal membuka lampiran.", tone = TgTint.Red) }
                }
            })
        }
    }

    decide?.let { (leave, approve) ->
        var notes by remember(leave.id, approve) { mutableStateOf("") }
        var sending by remember(leave.id, approve) { mutableStateOf(false) }
        HrDecideDialog(
            leave, approve, notes, onNotes = { if (it.length <= 1000) notes = it }, sending = sending,
            onConfirm = {
                sending = true
                scope.launch {
                    val r = runCatching { d.api.hrReview(leave.id, approve, notes.trim()) }
                    sending = false; decide = null
                    haptic.performHapticFeedback(if (r.isSuccess) HapticFeedbackType.Confirm else HapticFeedbackType.Reject)
                    vm.load()
                    toast.show(
                        r.getOrNull()?.message ?: r.exceptionOrNull()?.message ?: "Gagal memproses.",
                        tone = if (r.isSuccess) TgTint.Green else TgTint.Red,
                    )
                }
            },
            onDismiss = { decide = null },
        )
    }
}

/** Kerangka pane izin HR: filter status + toast. */
@Composable
fun HrLeavesLayout(status: String?, onStatus: (String?) -> Unit, toast: TgToastState, body: @Composable ColumnScope.() -> Unit) {
    Box(Modifier.fillMaxSize()) {
        Column(Modifier.fillMaxSize()) {
            FilterRow(status, onSelect = onStatus)
            body()
        }
        TgToastHost(toast, bottom = true)
    }
}

/** Daftar pengajuan untuk ditinjau HR (stateless). */
@Composable
fun HrLeavesList(page: LeavePage, status: String?, onOpen: (Leave) -> Unit, onDecide: (Leave, Boolean) -> Unit) {
    val enter = rememberTgEnterState()
    LazyColumn(contentPadding = PaddingValues(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5), verticalArrangement = Arrangement.spacedBy(TgSpace.cardGap)) {
        if (page.data.isEmpty()) item(key = "empty") {
            EmptyState(if (status == "PENDING") "Tidak ada pengajuan menunggu" else "Tidak ada pengajuan", icon = Icons.Outlined.EventAvailable)
        }
        itemsIndexed(page.data, key = { _, it -> it.id }) { i, leave ->
            LeaveCard(leave, showEmployee = true, onClick = { onOpen(leave) }, modifier = Modifier.enter3d(i, enter, leave.id)) {
                if (leave.status == "PENDING" && page.canReview) {
                    Spacer(Modifier.height(TgSpace.s3))
                    Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
                        TgButton(
                            "Tolak", { onDecide(leave, false) }, Modifier.weight(1f),
                            theme = TgTint.Red, variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.Close,
                        )
                        TgButton(
                            "Setujui", { onDecide(leave, true) }, Modifier.weight(1f),
                            theme = TgTint.Blue, solid = true, iconLeft = Icons.Outlined.Check,
                        )
                    }
                }
            }
        }
    }
}

@Composable
fun HrLeaveSheetBody(leave: Leave, onOpenAttachment: () -> Unit) {
    LeaveDetail(leave)
    if (leave.hasAttachment) TgButton(
        "Buka lampiran", onOpenAttachment, Modifier.fillMaxWidth().padding(top = TgSpace.s3_5),
        variant = TgButtonVariant.Outlined, size = TgControlSize.S5, iconLeft = Icons.Outlined.AttachFile,
    )
}

/** Dialog setujui / tolak pengajuan. */
@Composable
fun HrDecideDialog(
    leave: Leave, approve: Boolean, notes: String, onNotes: (String) -> Unit, sending: Boolean,
    onConfirm: () -> Unit, onDismiss: () -> Unit,
) {
    TgDialog(
        onDismiss = { if (!sending) onDismiss() },
        title = if (approve) "Setujui pengajuan?" else "Tolak pengajuan?",
        description = "${leave.employee?.name ?: "-"} · ${leave.typeLabel}, ${Fmt.dateRange(leave.dateStart, leave.dateEnd)} (${leave.totalDays} hari)",
        icon = if (approve) Icons.Outlined.Check else Icons.Outlined.Close,
        iconTheme = if (approve) TgTint.Green else TgTint.Red,
        dismissOnOutside = !sending,
        actions = {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(TgSpace.s2, Alignment.End)) {
                TgButton("Batal", onDismiss, enabled = !sending, variant = TgButtonVariant.Chromeless)
                TgButton(
                    if (approve) "Setujui" else "Tolak", onConfirm,
                    enabled = !sending && (approve || notes.isNotBlank()), loading = sending,
                    theme = if (approve) TgTint.Blue else TgTint.Red, solid = true,
                )
            }
        },
    ) {
        TgField(if (approve) "Catatan" else "Alasan penolakan", help = if (approve) "Opsional" else null, required = !approve) {
            TgTextArea(notes, onNotes, Modifier.fillMaxWidth(), minLines = 2, placeholder = if (approve) "Catatan untuk karyawan" else "Tulis alasan penolakan")
        }
    }
}

@Composable
private fun RecordsPane() {
    val d = deps()
    var dateStr by rememberSaveable { mutableStateOf(LocalDate.now().toString()) }
    val date = LocalDate.parse(dateStr)
    val vm = rememberResource("hr-records-$dateStr") { d.api.hrRecords(dateStr, null) }

    HrRecordsLayout(
        date,
        onPrev = { dateStr = date.minusDays(1).toString() },
        onNext = { dateStr = date.plusDays(1).toString() },
    ) {
        ResourceContent(vm) { r -> HrRecordsList(r) }
    }
}

/** Kerangka pane absensi HR: navigasi tanggal. */
@Composable
fun HrRecordsLayout(date: LocalDate, onPrev: () -> Unit, onNext: () -> Unit, body: @Composable ColumnScope.() -> Unit) {
    Column(Modifier.fillMaxSize()) {
        PeriodNavigator(
            Fmt.dayShort(date.toString()) + if (date == LocalDate.now()) " · Hari ini" else "",
            "Hari sebelumnya", "Hari berikutnya", onPrev = onPrev, onNext = onNext, nextEnabled = date < LocalDate.now(),
        )
        body()
    }
}

@Composable
fun HrRecordsList(r: HrRecords) {
    LazyColumn(contentPadding = PaddingValues(start = TgSpace.screenEdge, end = TgSpace.screenEdge, bottom = TgSpace.s3_5)) {
        if (r.data.isEmpty()) item(key = "empty") { EmptyState("Tidak ada absensi", "Belum ada catatan absensi pada tanggal ini.", icon = Icons.Outlined.TaskAlt) }
        else item(key = "list") {
            Column {
                TgSectionHeader("${r.data.size} catatan")
                TgYGroup { r.data.forEach { rec -> item { RecordRow(rec, showName = true) } } }
            }
        }
    }
}

@Composable
private fun EmployeesPane() {
    val d = deps()
    var query by rememberSaveable { mutableStateOf("") }
    var applied by rememberSaveable { mutableStateOf("") }
    val vm = rememberResource("hr-employees-$applied") { d.api.hrEmployees(applied.ifBlank { null }) }

    HrEmployeesLayout(query, onQuery = { query = it }, onSearch = { applied = query.trim() }) {
        ResourceContent(vm) { list -> HrEmployeesList(list) }
    }
}

/** Kerangka pane karyawan: kolom pencarian. */
@Composable
fun HrEmployeesLayout(query: String, onQuery: (String) -> Unit, onSearch: () -> Unit, body: @Composable ColumnScope.() -> Unit) {
    Column(Modifier.fillMaxSize()) {
        TgInput(
            value = query, onValueChange = onQuery,
            placeholder = "Cari nama atau kode karyawan",
            leadingIcon = Icons.Outlined.Search,
            keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search),
            keyboardActions = KeyboardActions(onSearch = { onSearch() }),
            contentDescription = "Cari karyawan",
            modifier = Modifier.fillMaxWidth().padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3),
        )
        body()
    }
}

@Composable
fun HrEmployeesList(list: HrEmployees) {
    LazyColumn(
        contentPadding = PaddingValues(start = TgSpace.screenEdge, end = TgSpace.screenEdge, bottom = TgSpace.s3_5),
        verticalArrangement = Arrangement.spacedBy(TgSpace.s2),
    ) {
        if (list.data.isEmpty()) item(key = "empty") { EmptyState("Karyawan tidak ditemukan", icon = Icons.Outlined.Groups) }
        items(list.data, key = { it.id }) { e ->
            TgCard(padding = PaddingValues(0.dp)) {
                TgListItem(
                    e.name,
                    subtitle = listOfNotNull(e.code, e.title ?: e.role, e.shift).joinToString(" · "),
                    leading = { TgAvatar(e.name) },
                    trailing = {
                        Column(horizontalAlignment = Alignment.End) {
                            when {
                                e.checkIn != null -> {
                                    Text(
                                        "${e.checkIn}${e.checkOut?.let { " – $it" } ?: ""}",
                                        style = TgTheme.type.label(3).merge(TgTheme.type.tabular), color = TgTheme.colors.color,
                                    )
                                    Spacer(Modifier.height(TgSpace.s1))
                                    StatusBadge(if (e.checkInStatus == "LATE") "Terlambat" else "Hadir", e.checkInStatus)
                                }
                                else -> StatusBadge("Belum absen", "ABSENT")
                            }
                            if (!e.faceEnrolled) {
                                Spacer(Modifier.height(TgSpace.s1))
                                TgBadge("Wajah belum direkam", theme = TgTint.Yellow, icon = Icons.Outlined.Face)
                            }
                        }
                    },
                )
            }
        }
    }
}

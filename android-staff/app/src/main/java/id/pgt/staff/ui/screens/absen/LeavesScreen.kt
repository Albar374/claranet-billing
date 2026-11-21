package id.pgt.staff.ui.screens.absen

import androidx.compose.foundation.horizontalScroll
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
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.AttachFile
import androidx.compose.material.icons.outlined.DeleteOutline
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.EventAvailable
import androidx.compose.material3.Icon
import androidx.compose.material3.Scaffold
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
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import id.pgt.staff.data.Leave
import id.pgt.staff.data.LeavePage
import id.pgt.staff.deps
import id.pgt.staff.ui.components.BackTopBar
import id.pgt.staff.ui.components.Banner
import id.pgt.staff.ui.components.EmptyState
import id.pgt.staff.ui.components.Files
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.RefreshOnResume
import id.pgt.staff.ui.components.ResourceContent
import id.pgt.staff.ui.components.StatusBadge
import id.pgt.staff.ui.components.Tone
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.components.statusSpec
import id.pgt.staff.ui.components.tint
import id.pgt.staff.ui.ds.TgAlertDialog
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgChip
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgSheet
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgToastHost
import id.pgt.staff.ui.ds.TgToastState
import id.pgt.staff.ui.ds.TgYGroup
import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.rememberTgEnterState
import id.pgt.staff.ui.ds.rememberTgToastState
import kotlinx.coroutines.launch

val LeaveFilters = listOf(null to "Semua", "PENDING" to "Menunggu", "APPROVED" to "Disetujui", "REJECTED" to "Ditolak")

@Composable
fun LeavesScreen(onBack: () -> Unit, onNew: () -> Unit) {
    val d = deps()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val toast = rememberTgToastState()
    var status by rememberSaveable { mutableStateOf<String?>(null) }
    val vm = rememberResource("my-leaves-$status") { d.api.myLeaves(status) }
    RefreshOnResume(vm)
    var open by remember { mutableStateOf<Leave?>(null) }
    var confirmCancel by remember { mutableStateOf<Leave?>(null) }

    LeavesLayout(status, onStatus = { status = it }, onBack = onBack, onNew = onNew, toast = toast) {
        ResourceContent(vm) { page -> LeavesList(page, onOpen = { open = it }) }
    }

    open?.let { leave ->
        TgSheet(onDismiss = { open = null }) {
            LeaveSheetBody(
                leave,
                onOpenAttachment = {
                    scope.launch {
                        runCatching { Files.openProtected(context, d.api, "staff/absen/izin/${leave.id}/lampiran", "izin-${leave.id}") }
                            .onFailure { toast.show(it.message ?: "Gagal membuka lampiran.", tone = TgTint.Red) }
                    }
                },
                onCancel = { confirmCancel = leave },
            )
        }
    }

    confirmCancel?.let { leave ->
        CancelLeaveDialog(
            leave,
            onConfirm = {
                confirmCancel = null; open = null
                scope.launch {
                    val msg = runCatching { d.api.cancelLeave(leave.id).message }.getOrElse { it.message ?: "Gagal membatalkan." }
                    vm.load(); toast.show(msg)
                }
            },
            onDismiss = { confirmCancel = null },
        )
    }
}

/** Kerangka layar Izin & cuti: top bar, filter status, tombol ajukan, toast. */
@Composable
fun LeavesLayout(
    status: String?,
    onStatus: (String?) -> Unit,
    onBack: () -> Unit,
    onNew: () -> Unit,
    toast: TgToastState,
    body: @Composable ColumnScope.() -> Unit,
) {
    Box(Modifier.fillMaxSize()) {
        Scaffold(
            topBar = { BackTopBar("Izin & cuti", onBack) },
            containerColor = TgTheme.colors.page,
            bottomBar = {
                Column(Modifier.fillMaxWidth()) {
                    TgSeparator()
                    Column(Modifier.navigationBarsPadding().padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3)) {
                        TgButton(
                            "Ajukan izin", onNew, Modifier.fillMaxWidth(),
                            theme = TgTint.Blue, solid = true, size = TgControlSize.S5, iconLeft = Icons.Outlined.Add,
                        )
                    }
                }
            },
        ) { pad ->
            Column(Modifier.fillMaxSize().padding(pad)) {
                FilterRow(status, onSelect = onStatus)
                body()
            }
        }
        TgToastHost(toast)
    }
}

/** Daftar pengajuan milik karyawan (stateless). */
@Composable
fun LeavesList(page: LeavePage, onOpen: (Leave) -> Unit) {
    val enter = rememberTgEnterState()
    LazyColumn(contentPadding = PaddingValues(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5), verticalArrangement = Arrangement.spacedBy(TgSpace.cardGap)) {
        if (page.data.isEmpty()) item(key = "empty") {
            EmptyState("Belum ada pengajuan", "Pengajuan sakit, cuti, lembur, atau reimburse akan tampil di sini.", icon = Icons.Outlined.EventAvailable)
        }
        itemsIndexed(page.data, key = { _, it -> it.id }) { i, leave ->
            LeaveCard(leave, showEmployee = false, onClick = { onOpen(leave) }, modifier = Modifier.enter3d(i, enter, leave.id))
        }
    }
}

/** Isi sheet detail pengajuan + aksi. */
@Composable
fun LeaveSheetBody(leave: Leave, onOpenAttachment: () -> Unit, onCancel: () -> Unit) {
    LeaveDetail(leave)
    Column(Modifier.padding(top = TgSpace.s3_5), verticalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
        if (leave.hasAttachment) TgButton(
            "Buka lampiran", onOpenAttachment, Modifier.fillMaxWidth(),
            variant = TgButtonVariant.Outlined, size = TgControlSize.S5, iconLeft = Icons.Outlined.AttachFile,
        )
        if (leave.status == "PENDING") TgButton(
            "Batalkan pengajuan", onCancel, Modifier.fillMaxWidth(),
            theme = TgTint.Red, size = TgControlSize.S5, iconLeft = Icons.Outlined.DeleteOutline,
        )
    }
}

@Composable
fun CancelLeaveDialog(leave: Leave, onConfirm: () -> Unit, onDismiss: () -> Unit) {
    TgAlertDialog(
        title = "Batalkan pengajuan?",
        onDismiss = onDismiss,
        confirmText = "Batalkan pengajuan",
        onConfirm = onConfirm,
        description = "${leave.typeLabel} ${Fmt.dateRange(leave.dateStart, leave.dateEnd)} akan dihapus.",
        dismissText = "Tidak",
        destructive = true,
    )
}

/** Filter status sebagai deret chip (scroll horizontal). Dipakai juga oleh HR. */
@Composable
fun FilterRow(selected: String?, options: List<Pair<String?, String>> = LeaveFilters, onSelect: (String?) -> Unit) {
    Row(
        Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s2),
        horizontalArrangement = Arrangement.spacedBy(TgSpace.s2),
    ) {
        options.forEach { (key, label) ->
            TgChip(label, selected = selected == key, onClick = { onSelect(key) })
        }
    }
}

@Composable
fun LeaveCard(
    leave: Leave,
    showEmployee: Boolean,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    footer: (@Composable () -> Unit)? = null,
) {
    val c = TgTheme.colors
    TgCard(modifier, onClick = onClick, onClickLabel = "Lihat detail") {
        Row(verticalAlignment = Alignment.Top) {
            DateBlock(leave.dateStart, statusSpec(leave.status).tone.tint())
            Spacer(Modifier.width(TgSpace.s3))
            Column(Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.Top) {
                    Text(
                        if (showEmployee) leave.employee?.name ?: "-" else leave.typeLabel,
                        style = TgTheme.type.heading(5), color = c.color, maxLines = 1, overflow = TextOverflow.Ellipsis,
                        modifier = Modifier.weight(1f),
                    )
                    Spacer(Modifier.size(TgSpace.s2))
                    StatusBadge(leave.statusLabel, leave.status)
                }
                Spacer(Modifier.height(TgSpace.s1))
                Text(
                    (if (showEmployee) "${leave.typeLabel} · " else "") + Fmt.dateRange(leave.dateStart, leave.dateEnd) + " · ${leave.totalDays} hari",
                    style = TgTheme.type.body(3).merge(TgTheme.type.tabular), color = c.colorMuted,
                )
            }
        }
        if (!leave.reason.isNullOrBlank()) {
            Spacer(Modifier.height(TgSpace.s2_5))
            Text(leave.reason, style = TgTheme.type.body(4), color = c.color, maxLines = 2, overflow = TextOverflow.Ellipsis)
        }
        if (leave.status == "REJECTED" && !leave.rejectionReason.isNullOrBlank()) {
            Spacer(Modifier.height(TgSpace.s2_5))
            Banner("Alasan ditolak: ${leave.rejectionReason}", Tone.Danger)
        }
        footer?.invoke()
    }
}

@Composable
fun LeaveDetail(leave: Leave) {
    val c = TgTheme.colors
    Column(Modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(leave.typeLabel, style = TgTheme.type.h6, color = c.color, modifier = Modifier.weight(1f).semantics { heading() })
            StatusBadge(leave.statusLabel, leave.status)
        }
        leave.employee?.let {
            Text("${it.name}${it.code?.let { cd -> " · $cd" } ?: ""}", style = TgTheme.type.body(3), color = c.colorMuted)
        }
        Spacer(Modifier.height(TgSpace.s3_5))
        TgYGroup {
            item { DetailRow("Tanggal", Fmt.dateRange(leave.dateStart, leave.dateEnd) + " (${leave.totalDays} hari)") }
            leave.requestHours?.let { h -> item { DetailRow("Jumlah jam", "${h.toInt()} jam") } }
            leave.requestAmount?.let { a -> item { DetailRow("Nominal", Fmt.money(a)) } }
            item { DetailRow("Alasan", leave.reason ?: "-") }
            if (!leave.notes.isNullOrBlank()) item { DetailRow("Catatan", leave.notes) }
            item { DetailRow("Diajukan", Fmt.dateTime(leave.requestedAt)) }
            if (leave.reviewedBy != null) item { DetailRow("Ditinjau oleh", leave.reviewedBy) }
            if (!leave.rejectionReason.isNullOrBlank()) item { DetailRow("Alasan ditolak", leave.rejectionReason, danger = true) }
        }
    }
}

/** Baris label/nilai di dalam grup detail. */
@Composable
private fun DetailRow(label: String, value: String, danger: Boolean = false) {
    val c = TgTheme.colors
    val red = c.tint(TgTint.Red).surface1.color
    Column(Modifier.fillMaxWidth().padding(horizontal = TgSpace.s3_5, vertical = TgSpace.s2_5)) {
        Text(label, style = TgTheme.type.body(2), color = c.colorMuted)
        Row(verticalAlignment = Alignment.CenterVertically) {
            if (danger) Icon(Icons.Outlined.ErrorOutline, contentDescription = null, tint = red, modifier = Modifier.padding(end = 4.dp).size(16.dp))
            Text(value, style = TgTheme.type.body(4), color = if (danger) red else c.color)
        }
    }
}

/** Label/nilai mandiri + garis pemisah (dipakai juga oleh layar HRIS & teknisi). */
@Composable
fun Field(label: String, value: String) {
    Column(Modifier.fillMaxWidth().padding(vertical = TgSpace.s2)) {
        Text(label, style = TgTheme.type.body(2), color = TgTheme.colors.colorMuted)
        Text(value, style = TgTheme.type.body(4), color = TgTheme.colors.color)
    }
    TgSeparator()
}

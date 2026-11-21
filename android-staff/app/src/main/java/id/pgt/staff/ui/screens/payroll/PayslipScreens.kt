package id.pgt.staff.ui.screens.payroll

import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.AccountBalance
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.Download
import androidx.compose.material.icons.outlined.HourglassTop
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.ReceiptLong
import androidx.compose.material.icons.outlined.Share
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.pgt.staff.data.DownloadedFile
import id.pgt.staff.data.PayslipAttendance
import id.pgt.staff.data.PayslipDetail
import id.pgt.staff.data.PayslipLine
import id.pgt.staff.data.PayslipList
import id.pgt.staff.data.PayslipSummary
import id.pgt.staff.data.TaxSlipA1
import id.pgt.staff.deps
import id.pgt.staff.ui.components.EmptyState
import id.pgt.staff.ui.components.Files
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.RefreshOnResume
import id.pgt.staff.ui.components.UiState
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.ds.TgBadge
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgToastState
import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.rememberTgEnterState
import id.pgt.staff.ui.ds.rememberTgToastState
import id.pgt.staff.ui.engine.Downloads
import id.pgt.staff.ui.screens.hris.AmountText
import id.pgt.staff.ui.screens.hris.CardTitle
import id.pgt.staff.ui.screens.hris.DashedDivider
import id.pgt.staff.ui.screens.hris.HeroPanel
import id.pgt.staff.ui.screens.hris.HrisScaffold
import id.pgt.staff.ui.screens.hris.MutedText
import id.pgt.staff.ui.screens.hris.StateContent
import kotlinx.coroutines.launch

// ── Status slip ─────────────────────────────────────────────────────────────

/** PAID = hijau (sudah dibayar), APPROVED = biru (menunggu pembayaran). */
internal fun payslipTint(status: String?): TgTint = when (status?.uppercase()) {
    "PAID" -> TgTint.Green
    "APPROVED" -> TgTint.Blue
    else -> TgTint.Gray
}

@Composable
internal fun PayslipStatusBadge(status: String?, label: String?) {
    val (text, icon) = when (status?.uppercase()) {
        "PAID" -> (label ?: "Dibayar") to Icons.Outlined.CheckCircle
        "APPROVED" -> (label ?: "Disetujui") to Icons.Outlined.HourglassTop
        else -> (label ?: status ?: "-") to Icons.Outlined.Info
    }
    TgBadge(text, theme = payslipTint(status), icon = icon)
}

private fun PayslipSummary.title() = periodLabel ?: period ?: "Slip gaji"
private fun PayslipDetail.title() = periodLabel ?: period ?: "Slip gaji"

// ── Daftar ──────────────────────────────────────────────────────────────────

/** Daftar slip gaji milik karyawan login (hanya yang sudah disetujui/dibayar). */
@Composable
fun PayslipsScreen(onBack: () -> Unit, onOpen: (Int) -> Unit) {
    val d = deps()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val toast = rememberTgToastState()
    val vm = rememberResource("payslips") { d.api.payslips() }
    // Bukti potong 1721-A1: server lama (404) → daftar kosong, layar slip tetap jalan.
    val a1Vm = rememberResource("tax-a1") { runCatching { d.api.taxSlipsA1().data }.getOrDefault(emptyList()) }
    RefreshOnResume(vm)
    val state by vm.state.collectAsStateWithLifecycle()
    val a1State by a1Vm.state.collectAsStateWithLifecycle()
    var a1Busy by remember { mutableStateOf<String?>(null) }

    fun fetchA1(a1: TaxSlipA1, kind: String, then: suspend (DownloadedFile) -> Unit) {
        if (a1Busy != null) return
        a1Busy = "$kind-${a1.year}"
        scope.launch {
            runCatching { d.api.taxSlipA1Pdf(a1, Downloads.tempDir(context), "bukti-potong-1721-a1-${a1.year}.pdf") }
                .onSuccess { f -> runCatching { then(f) }.onFailure { toast.show(it.message ?: "Gagal memproses PDF.", tone = TgTint.Red) } }
                .onFailure { toast.show(it.message ?: "Gagal mengunduh bukti potong.", tone = TgTint.Red) }
            a1Busy = null
        }
    }

    PayslipsContent(
        state, onBack = onBack, onRetry = { vm.load(); a1Vm.load(silent = true) }, onOpen = onOpen,
        taxSlips = (a1State as? UiState.Content)?.data.orEmpty(), taxBusy = a1Busy, toast = toast,
        onTaxDownload = { a1 -> fetchA1(a1, "download") { f -> Downloads.announce(scope, toast, context, Downloads.save(context, f.copy(mime = "application/pdf"))) } },
        onTaxShare = { a1 -> fetchA1(a1, "share") { f -> sharePdf(context, f, "Bukti Potong 1721-A1 ${a1.year}", "Bagikan bukti potong") } },
    )
}

@Composable
internal fun PayslipsContent(
    state: UiState<PayslipList>,
    onBack: () -> Unit,
    onRetry: () -> Unit,
    onOpen: (Int) -> Unit,
    /** Bukti potong PPh21 1721-A1 per tahun (kosong = bagian disembunyikan). */
    taxSlips: List<TaxSlipA1> = emptyList(),
    taxBusy: String? = null,
    onTaxDownload: (TaxSlipA1) -> Unit = {},
    onTaxShare: (TaxSlipA1) -> Unit = {},
    toast: TgToastState? = null,
) {
    val enter = rememberTgEnterState()
    HrisScaffold("Slip Gaji", onBack, toast = toast) { mod ->
        StateContent(state, onRetry, mod) { list ->
            LazyColumn(
                contentPadding = PaddingValues(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
                verticalArrangement = Arrangement.spacedBy(TgSpace.cardGap),
            ) {
                if (list.data.isEmpty()) item {
                    EmptyState(
                        "Belum ada slip gaji",
                        "Slip gaji muncul di sini setelah penggajian periode Anda disetujui HR.",
                        icon = Icons.Outlined.Payments,
                    )
                } else item(key = "hero") {
                    val latest = list.data.first()
                    HeroPanel(Modifier.padding(bottom = TgSpace.s1), tint = payslipTint(latest.status)) {
                        Text("Gaji bersih terakhir · ${latest.title()}", style = TgTheme.type.label(3), color = TgTheme.colors.colorMuted)
                        AmountText(latest.net, style = TgTheme.type.stat(9), animated = true)
                    }
                }
                itemsIndexed(list.data, key = { _, it -> it.id }) { i, p ->
                    Box(Modifier.enter3d(i, enter, p.id)) { PayslipCard(p) { onOpen(p.id) } }
                }
                if (taxSlips.isNotEmpty()) item(key = "tax-a1") {
                    TaxSlipsCard(taxSlips, taxBusy, onTaxDownload, onTaxShare)
                }
            }
        }
    }
}

/** Bukti potong PPh21 (formulir 1721-A1) per tahun: unduh / bagikan PDF. */
@Composable
private fun TaxSlipsCard(items: List<TaxSlipA1>, busy: String?, onDownload: (TaxSlipA1) -> Unit, onShare: (TaxSlipA1) -> Unit) {
    val c = TgTheme.colors
    TgCard {
        CardTitle("Bukti Potong 1721-A1", subtitle = "Bukti potong PPh 21 tahunan untuk lapor SPT")
        Spacer(Modifier.height(TgSpace.s2))
        items.forEachIndexed { i, a1 ->
            if (i > 0) TgSeparator()
            Row(
                Modifier.fillMaxWidth().padding(vertical = TgSpace.s2),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(TgSpace.s2),
            ) {
                id.pgt.staff.ui.ds.TgIconTile(Icons.Outlined.ReceiptLong, theme = TgTint.Purple)
                Column(Modifier.weight(1f)) {
                    Text("Tahun ${a1.year}", style = TgTheme.type.label(4), color = c.color)
                    MutedText("PPh 21 dipotong " + (a1.pphDisplay ?: Fmt.money(a1.pphDipotong)), maxLines = 1)
                }
                id.pgt.staff.ui.ds.TgIconButton(
                    Icons.Outlined.Download, "Unduh bukti potong ${a1.year}", { onDownload(a1) },
                    enabled = busy == null,
                )
                id.pgt.staff.ui.ds.TgIconButton(
                    Icons.Outlined.Share, "Bagikan bukti potong ${a1.year}", { onShare(a1) },
                    enabled = busy == null,
                )
            }
        }
    }
}

@Composable
internal fun PayslipCard(p: PayslipSummary, onClick: () -> Unit) {
    val c = TgTheme.colors
    TgCard(onClick = onClick, onClickLabel = "Lihat slip gaji") {
        Row(verticalAlignment = Alignment.Top, horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
            Column(Modifier.weight(1f)) {
                Text(p.title(), style = TgTheme.type.h6, color = c.color, maxLines = 1, overflow = TextOverflow.Ellipsis)
                MutedText(
                    when {
                        p.paidAt != null -> "Dibayar " + Fmt.date(p.paidAt)
                        p.status.equals("APPROVED", true) -> "Disetujui · menunggu pembayaran"
                        else -> p.period ?: ""
                    },
                    maxLines = 1,
                )
            }
            PayslipStatusBadge(p.status, p.statusLabel)
        }
        Spacer(Modifier.height(TgSpace.s3))
        if (p.net != null) AmountText(p.net, style = TgTheme.type.h3)
        else Text(p.netDisplay ?: "-", style = TgTheme.type.h3, color = c.color)
    }
}

// ── Detail ──────────────────────────────────────────────────────────────────

/** Detail slip gaji + unduh/bagikan PDF. */
@Composable
fun PayslipDetailScreen(id: Int, onBack: () -> Unit) {
    val d = deps()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val toast = rememberTgToastState()
    val vm = rememberResource("payslip-$id") { d.api.payslip(id) }
    val state by vm.state.collectAsStateWithLifecycle()
    var busy by remember { mutableStateOf<String?>(null) }

    fun fetchPdf(kind: String, then: suspend (DownloadedFile) -> Unit) {
        val slip = (state as? UiState.Content)?.data ?: return
        if (busy != null) return
        busy = kind
        scope.launch {
            runCatching {
                val name = "slip-gaji-${slip.period ?: slip.id}.pdf"
                d.api.payslipPdf(slip.id, slip.pdfPath, Downloads.tempDir(context), name)
            }.onSuccess { f -> runCatching { then(f) }.onFailure { toast.show(it.message ?: "Gagal memproses PDF.", tone = TgTint.Red) } }
                .onFailure { toast.show(it.message ?: "Gagal mengunduh PDF slip gaji.", tone = TgTint.Red) }
            busy = null
        }
    }

    PayslipDetailContent(
        state, onBack = onBack, onRetry = { vm.load() }, toast = toast, busy = busy,
        onDownload = { fetchPdf("download") { f -> Downloads.announce(scope, toast, context, Downloads.save(context, f.copy(mime = "application/pdf"))) } },
        onShare = { fetchPdf("share") { f -> sharePdf(context, f, "Slip Gaji" + ((state as? UiState.Content)?.data?.title()?.let { " $it" } ?: "")) } },
    )
}

/** Bagikan PDF lewat aplikasi lain (WhatsApp, email, dll) memakai FileProvider. */
private fun sharePdf(context: Context, f: DownloadedFile, subject: String, chooserTitle: String = "Bagikan slip gaji") {
    val uri = Files.uriFor(context, f.file)
    val send = Intent(Intent.ACTION_SEND)
        .setType("application/pdf")
        .putExtra(Intent.EXTRA_STREAM, uri)
        .putExtra(Intent.EXTRA_SUBJECT, subject)
        .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
    try {
        context.startActivity(Intent.createChooser(send, chooserTitle).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION))
    } catch (e: ActivityNotFoundException) {
        throw IllegalStateException("Tidak ada aplikasi untuk membagikan PDF.")
    }
}

@Composable
internal fun PayslipDetailContent(
    state: UiState<PayslipDetail>,
    onBack: () -> Unit,
    onRetry: () -> Unit,
    onDownload: () -> Unit,
    onShare: () -> Unit,
    toast: TgToastState? = null,
    busy: String? = null,
) {
    val slip = (state as? UiState.Content)?.data
    HrisScaffold(
        "Slip Gaji", onBack, toast,
        subtitle = slip?.title(),
        bottom = if (slip == null) null else ({
            Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
                TgButton(
                    "Unduh PDF", onDownload, Modifier.weight(1f), theme = TgTint.Blue, solid = true, size = TgControlSize.S5,
                    iconLeft = Icons.Outlined.Download, loading = busy == "download", enabled = busy == null,
                )
                TgButton(
                    "Bagikan", onShare, Modifier.weight(1f), variant = TgButtonVariant.Outlined, size = TgControlSize.S5,
                    iconLeft = Icons.Outlined.Share, loading = busy == "share", enabled = busy == null,
                )
            }
        }),
    ) { mod ->
        StateContent(state, onRetry, mod) { p ->
            LazyColumn(
                contentPadding = PaddingValues(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
                verticalArrangement = Arrangement.spacedBy(TgSpace.cardGap),
            ) {
                item(key = "hero") { PayslipHero(p) }
                p.employee?.let { e ->
                    item(key = "employee") {
                        TgCard {
                            CardTitle(e.name ?: "-", subtitle = listOfNotNull(e.code, e.title).joinToString(" · ").ifBlank { null })
                            if (!e.department.isNullOrBlank()) {
                                Spacer(Modifier.height(TgSpace.s1))
                                MutedText("Departemen: ${e.department}")
                            }
                        }
                    }
                }
                p.attendance?.let { a -> item(key = "attendance") { AttendanceCard(a) } }
                item(key = "earnings") {
                    LinesCard("Pendapatan", p.earnings, "Total pendapatan", p.gross, p.grossDisplay, TgTint.Green)
                }
                item(key = "deductions") {
                    LinesCard("Potongan", p.deductions, "Total potongan", p.totalDeductions, p.totalDeductionsDisplay, TgTint.Red)
                }
                item(key = "total") { TotalCard(p) }
                p.bank?.takeIf { !it.name.isNullOrBlank() || !it.accountNumber.isNullOrBlank() }?.let { b ->
                    item(key = "bank") {
                        TgCard {
                            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
                                id.pgt.staff.ui.ds.TgIconTile(Icons.Outlined.AccountBalance, theme = TgTint.Gray)
                                Column(Modifier.weight(1f)) {
                                    Text("Rekening penerima", style = TgTheme.type.small, color = TgTheme.colors.colorMuted)
                                    Text(
                                        listOfNotNull(b.name, b.accountNumber).joinToString(" · ").ifBlank { "-" },
                                        style = TgTheme.type.label(4).merge(TgTheme.type.tabular), color = TgTheme.colors.color,
                                    )
                                    if (!b.accountHolder.isNullOrBlank()) MutedText("a.n. ${b.accountHolder}")
                                }
                            }
                        }
                    }
                }
                item(key = "end") { Spacer(Modifier.height(TgSpace.s2)) }
            }
        }
    }
}

@Composable
private fun PayslipHero(p: PayslipDetail) {
    val c = TgTheme.colors
    HeroPanel(tint = payslipTint(p.status)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text("Gaji bersih (neto)", style = TgTheme.type.label(3), color = c.colorMuted, modifier = Modifier.weight(1f))
            PayslipStatusBadge(p.status, p.statusLabel)
        }
        if (p.net != null) AmountText(p.net, style = TgTheme.type.stat(9), animated = true)
        else Text(p.netDisplay ?: "-", style = TgTheme.type.stat(9), color = c.color)
        Spacer(Modifier.height(TgSpace.s1_5))
        val meta = listOfNotNull(
            p.slipNumber,
            p.paidAt?.let { "Dibayar " + Fmt.date(it) },
        ).joinToString(" · ")
        if (meta.isNotBlank()) Text(meta, style = TgTheme.type.small, color = c.colorMuted)
    }
}

/** Angka tanpa ".0" (hari/kali bulat), pecahan maks 2 digit (jam lembur). */
private fun num(v: Double): String =
    if (v == Math.floor(v)) v.toLong().toString() else String.format(java.util.Locale("id", "ID"), "%.2f", v).trimEnd('0').trimEnd(',')

@Composable
private fun AttendanceCard(a: PayslipAttendance) {
    val leave = a.paidLeaveDays + a.unpaidLeaveDays
    val cells = listOf(
        Triple("Hari kerja", num(a.scheduledDays), TgTint.Gray) to "hari",
        Triple("Hadir", num(a.presentDays), TgTint.Green) to "hari",
        Triple("Telat", num(a.lateCount), TgTint.Yellow) to (if (a.lateMinutes > 0) "${num(a.lateMinutes)} menit" else "kali"),
        Triple("Izin", num(leave), TgTint.Blue) to (if (a.unpaidLeaveDays > 0) "${num(a.unpaidLeaveDays)} tdk dibayar" else "hari"),
        Triple("Alpa", num(a.absentDays), TgTint.Red) to "hari",
        Triple("Lembur", num(a.overtimeHours), TgTint.Purple) to "jam",
    )
    TgCard {
        CardTitle("Ringkasan kehadiran", subtitle = if (a.earlyLeaveCount > 0) "Pulang cepat ${num(a.earlyLeaveCount)} kali" else null)
        Spacer(Modifier.height(TgSpace.s3))
        Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
            cells.chunked(3).forEach { row ->
                Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
                    row.forEach { (t, unit) -> StatCell(t.first, t.second, unit, t.third, Modifier.weight(1f)) }
                }
            }
        }
    }
}

@Composable
private fun StatCell(label: String, value: String, unit: String, tint: TgTint, modifier: Modifier) {
    val c = TgTheme.colors
    val set = c.tint(tint)
    val shape = RoundedCornerShape(TgRadius.r4)
    Column(
        modifier.background(set.c(2), shape).border(1.dp, set.c(5), shape)
            .padding(horizontal = TgSpace.s2_5, vertical = TgSpace.s2)
            .semantics(mergeDescendants = true) {},
    ) {
        Text(label, style = TgTheme.type.caption, color = c.colorMuted, maxLines = 1)
        Text(value, style = TgTheme.type.h5.merge(TgTheme.type.tabular), color = c.color, maxLines = 1)
        Text(unit, style = TgTheme.type.caption, color = c.colorMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
private fun LinesCard(title: String, lines: List<PayslipLine>, totalLabel: String, total: Double?, totalDisplay: String?, tint: TgTint) {
    val c = TgTheme.colors
    TgCard {
        CardTitle(title)
        Spacer(Modifier.height(TgSpace.s1_5))
        if (lines.isEmpty()) MutedText("Tidak ada ${title.lowercase()}.")
        lines.forEachIndexed { i, l ->
            if (i > 0) TgSeparator()
            AmountRow(l.label, l.display ?: Fmt.money(l.amount))
        }
        Spacer(Modifier.height(TgSpace.s1_5))
        DashedDivider()
        AmountRow(totalLabel, totalDisplay ?: Fmt.money(total ?: lines.sumOf { it.amount }), bold = true, color = c.tint(tint).surface1.color)
    }
}

@Composable
private fun AmountRow(label: String, value: String, bold: Boolean = false, color: androidx.compose.ui.graphics.Color = TgTheme.colors.color) {
    val c = TgTheme.colors
    Row(
        Modifier.fillMaxWidth().padding(vertical = TgSpace.s2).semantics(mergeDescendants = true) {},
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Text(
            label, style = if (bold) TgTheme.type.label(4) else TgTheme.type.body(4), color = if (bold) c.color else c.color(11),
            modifier = Modifier.weight(1f).padding(end = TgSpace.s2),
        )
        Text(
            value, style = TgTheme.type.body(4).merge(TgTheme.type.tabular).let { if (bold) it.copy(fontWeight = FontWeight.SemiBold) else it },
            color = color, textAlign = TextAlign.End,
        )
    }
}

@Composable
private fun TotalCard(p: PayslipDetail) {
    val c = TgTheme.colors
    TgCard {
        AmountRow("Pendapatan kotor", p.grossDisplay ?: Fmt.money(p.gross))
        TgSeparator()
        AmountRow("Potongan", p.totalDeductionsDisplay?.let { "− $it" } ?: Fmt.money(p.totalDeductions))
        DashedDivider()
        Row(Modifier.fillMaxWidth().padding(top = TgSpace.s2_5), verticalAlignment = Alignment.CenterVertically) {
            Text("Gaji bersih", style = TgTheme.type.h6, color = c.color, modifier = Modifier.weight(1f))
            if (p.net != null) AmountText(p.net, style = TgTheme.type.h4, color = c.tint(TgTint.Green).surface1.color)
            else Text(p.netDisplay ?: "-", style = TgTheme.type.h4, color = c.color)
        }
    }
}

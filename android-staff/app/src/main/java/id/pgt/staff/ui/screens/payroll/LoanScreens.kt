package id.pgt.staff.ui.screens.payroll

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.Send
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.Block
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.HourglassTop
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Savings
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.pgt.staff.data.LoanItem
import id.pgt.staff.data.LoanList
import id.pgt.staff.data.LoanSummary
import id.pgt.staff.deps
import id.pgt.staff.ui.components.Banner
import id.pgt.staff.ui.components.EmptyState
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.RefreshOnResume
import id.pgt.staff.ui.components.Tone
import id.pgt.staff.ui.components.UiState
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.ds.TgAlertDialog
import id.pgt.staff.ui.ds.TgBadge
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgField
import id.pgt.staff.ui.ds.TgInput
import id.pgt.staff.ui.ds.TgProgress
import id.pgt.staff.ui.ds.TgSelect
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTextArea
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgToastState
import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.rememberTgEnterState
import id.pgt.staff.ui.ds.rememberTgToastState
import id.pgt.staff.ui.screens.hris.AmountText
import id.pgt.staff.ui.screens.hris.CardTitle
import id.pgt.staff.ui.screens.hris.DashedDivider
import id.pgt.staff.ui.screens.hris.DetailRow
import id.pgt.staff.ui.screens.hris.DiscardDialog
import id.pgt.staff.ui.screens.hris.HeroPanel
import id.pgt.staff.ui.screens.hris.HeroStat
import id.pgt.staff.ui.screens.hris.HrisScaffold
import id.pgt.staff.ui.screens.hris.MutedText
import id.pgt.staff.ui.screens.hris.StateContent
import kotlinx.coroutines.launch

// ── Status kasbon ───────────────────────────────────────────────────────────
// PENDING → APPROVED (belum cair) → ACTIVE (dipotong dari gaji) → PAID_OFF; REJECTED / CANCELLED.

internal fun loanTint(status: String?): TgTint = when (status?.uppercase()) {
    "PENDING" -> TgTint.Yellow
    "APPROVED" -> TgTint.Blue
    "ACTIVE" -> TgTint.Teal
    "PAID_OFF" -> TgTint.Green
    "REJECTED" -> TgTint.Red
    else -> TgTint.Gray
}

private fun loanDefaultLabel(status: String?): String = when (status?.uppercase()) {
    "PENDING" -> "Menunggu Persetujuan"
    "APPROVED" -> "Disetujui (belum cair)"
    "ACTIVE" -> "Berjalan"
    "PAID_OFF" -> "Lunas"
    "REJECTED" -> "Ditolak"
    "CANCELLED" -> "Dibatalkan"
    else -> status ?: "-"
}

@Composable
internal fun LoanStatusBadge(status: String?, label: String?) {
    val icon = when (status?.uppercase()) {
        "PENDING" -> Icons.Outlined.Schedule
        "APPROVED" -> Icons.Outlined.HourglassTop
        "ACTIVE" -> Icons.Outlined.Savings
        "PAID_OFF" -> Icons.Outlined.CheckCircle
        "REJECTED" -> Icons.Outlined.ErrorOutline
        "CANCELLED" -> Icons.Outlined.Block
        else -> Icons.Outlined.Info
    }
    TgBadge(label ?: loanDefaultLabel(status), theme = loanTint(status), icon = icon)
}

/** "2026-12" → "Desember 2026" (bulan Indonesia). */
internal fun periodLabel(p: String?): String? {
    if (p.isNullOrBlank()) return null
    return runCatching { Fmt.monthYear(java.time.LocalDate.parse("$p-01")) }.getOrNull() ?: p
}

// ── Daftar ──────────────────────────────────────────────────────────────────

/** Daftar kasbon milik karyawan + ringkasan sisa pinjaman berjalan. */
@Composable
fun LoansScreen(onBack: () -> Unit, onNew: () -> Unit, onOpen: (Int) -> Unit) {
    val d = deps()
    val vm = rememberResource("my-loans") { d.api.loans() }
    RefreshOnResume(vm)
    val state by vm.state.collectAsStateWithLifecycle()
    LoansContent(state, onBack = onBack, onRetry = { vm.load() }, onNew = onNew, onOpen = onOpen)
}

@Composable
internal fun LoansContent(
    state: UiState<LoanList>,
    onBack: () -> Unit,
    onRetry: () -> Unit,
    onNew: () -> Unit,
    onOpen: (Int) -> Unit,
) {
    val enter = rememberTgEnterState()
    val summary = (state as? UiState.Content)?.data?.summary
    HrisScaffold(
        "Kasbon", onBack, toast = null,
        bottom = if (summary == null) null else ({
            if (!summary.canApply) Banner("Anda masih punya kasbon yang menunggu persetujuan atau berjalan.", Tone.Info)
            TgButton(
                "Ajukan kasbon", onNew, Modifier.fillMaxWidth(), theme = TgTint.Blue, solid = true, size = TgControlSize.S5,
                iconLeft = Icons.Outlined.Add, enabled = summary.canApply,
            )
        }),
    ) { mod ->
        StateContent(state, onRetry, mod) { list ->
            LazyColumn(
                contentPadding = PaddingValues(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
                verticalArrangement = Arrangement.spacedBy(TgSpace.cardGap),
            ) {
                item(key = "hero") { LoanHero(list) }
                if (list.data.isEmpty()) item {
                    EmptyState(
                        "Belum ada kasbon",
                        "Ajukan pinjaman ke perusahaan; cicilannya dipotong otomatis dari gaji bulanan.",
                        icon = Icons.Outlined.Savings,
                    )
                }
                itemsIndexed(list.data, key = { _, it -> it.id }) { i, l ->
                    Box(Modifier.enter3d(i, enter, l.id)) { LoanCard(l) { onOpen(l.id) } }
                }
            }
        }
    }
}

@Composable
private fun LoanHero(list: LoanList) {
    val s = list.summary
    HeroPanel(Modifier.padding(bottom = TgSpace.s1), tint = if (s.outstanding > 0) TgTint.Teal else TgTint.Green) {
        Text("Sisa kasbon berjalan", style = TgTheme.type.label(3), color = TgTheme.colors.colorMuted)
        AmountText(s.outstanding, style = TgTheme.type.stat(9), animated = true)
        Spacer(Modifier.height(TgSpace.s2_5))
        Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s4)) {
            HeroStat("Pengajuan", list.data.size.toString())
            HeroStat("Berjalan", list.data.count { it.status.equals("ACTIVE", true) }.toString())
            HeroStat("Lunas", list.data.count { it.status.equals("PAID_OFF", true) }.toString())
        }
    }
}

/** Kartu kasbon: nomor + status, pokok besar, cicilan, progres pelunasan (bila berjalan). */
@Composable
internal fun LoanCard(l: LoanItem, onClick: () -> Unit) {
    val c = TgTheme.colors
    TgCard(onClick = onClick, onClickLabel = "Lihat detail kasbon") {
        Row(verticalAlignment = Alignment.Top, horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
            Column(Modifier.weight(1f)) {
                Text(l.loanNumber ?: "Kasbon", style = TgTheme.type.h6, color = c.color, maxLines = 1, overflow = TextOverflow.Ellipsis)
                MutedText("Diajukan " + Fmt.date(l.createdAt), maxLines = 1)
            }
            LoanStatusBadge(l.status, l.statusLabel)
        }
        Spacer(Modifier.height(TgSpace.s3))
        AmountText(l.principal, style = TgTheme.type.h3)
        MutedText("${l.installments}× cicilan " + (l.installmentDisplay ?: Fmt.money(l.installmentAmount)) + " / bulan", maxLines = 1)
        if (!l.purpose.isNullOrBlank()) {
            Spacer(Modifier.height(TgSpace.s1))
            Text(l.purpose, style = TgTheme.type.body(4), color = c.color, maxLines = 2, overflow = TextOverflow.Ellipsis)
        }
        if (l.status.equals("ACTIVE", true) && l.principal > 0) {
            Spacer(Modifier.height(TgSpace.s3))
            TgProgress((l.paidAmount / l.principal).toFloat(), theme = TgTint.Teal)
            Spacer(Modifier.height(TgSpace.s1))
            MutedText("Sisa " + (l.remainingDisplay ?: Fmt.money(l.remaining)) + " · terbayar " + Fmt.money(l.paidAmount), maxLines = 1)
        }
    }
}

// ── Ajukan ──────────────────────────────────────────────────────────────────

@Composable
fun LoanFormScreen(onBack: () -> Unit, onDone: (Int?) -> Unit) {
    val d = deps()
    val scope = rememberCoroutineScope()
    var summary by remember { mutableStateOf(LoanSummary()) }
    LaunchedEffect(Unit) { runCatching { d.api.loans() }.onSuccess { summary = it.summary } }

    var amount by rememberSaveable { mutableStateOf("") }
    var installments by rememberSaveable { mutableStateOf(3) }
    var purpose by rememberSaveable { mutableStateOf("") }
    var error by remember { mutableStateOf<String?>(null) }
    var sending by remember { mutableStateOf(false) }
    var confirmDiscard by remember { mutableStateOf(false) }

    val dirty = amount.isNotBlank() || purpose.isNotBlank()
    BackHandler(enabled = dirty && !sending) { confirmDiscard = true }
    val back = { if (dirty && !sending) confirmDiscard = true else onBack() }

    fun submit() {
        val value = amount.toLongOrNull() ?: 0
        val max = summary.maxAmount
        error = when {
            value <= 0 -> "Isi nominal kasbon."
            max > 0 && value > max -> "Nominal melebihi batas kasbon (${Fmt.money(max)})."
            purpose.isBlank() -> "Isi keperluan kasbon."
            else -> null
        }
        if (error != null) return
        sending = true
        scope.launch {
            try {
                val loan = d.api.submitLoan(value, installments, purpose.trim())
                onDone(loan.id.takeIf { it > 0 })
            } catch (e: Exception) {
                error = e.message ?: "Pengajuan kasbon gagal dikirim."
            } finally { sending = false }
        }
    }

    LoanFormContent(
        amount = amount, onAmount = { v -> amount = v.filter(Char::isDigit).take(12) },
        installments = installments, onInstallments = { installments = it },
        purpose = purpose, onPurpose = { if (it.length <= 255) purpose = it },
        summary = summary, error = error, sending = sending, onSubmit = ::submit, onBack = back,
    )

    if (confirmDiscard) DiscardDialog(onKeep = { confirmDiscard = false }, onDiscard = { confirmDiscard = false; onBack() })
}

@Composable
internal fun LoanFormContent(
    amount: String, onAmount: (String) -> Unit,
    installments: Int, onInstallments: (Int) -> Unit,
    purpose: String, onPurpose: (String) -> Unit,
    summary: LoanSummary,
    error: String?, sending: Boolean, onSubmit: () -> Unit, onBack: () -> Unit,
) {
    val maxInst = summary.maxInstallments.coerceIn(1, 24)
    val options = (1..maxInst).toList()
    val value = amount.toDoubleOrNull() ?: 0.0
    val perMonth = if (installments > 0) Math.ceil(value / installments) else 0.0
    HrisScaffold(
        "Ajukan kasbon", onBack, toast = null,
        bottom = {
            error?.let { Banner(it, Tone.Danger) }
            TgButton(
                "Kirim pengajuan", onSubmit, Modifier.fillMaxWidth(), theme = TgTint.Blue, solid = true, size = TgControlSize.S5,
                iconLeft = Icons.AutoMirrored.Outlined.Send, loading = sending,
            )
        },
    ) { mod ->
        Column(
            mod.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
            verticalArrangement = Arrangement.spacedBy(TgSpace.s3),
        ) {
            Banner("Disetujui HR, lalu dicairkan Finance. Cicilan dipotong otomatis dari gaji mulai periode berikutnya.", Tone.Info)
            TgCard {
                CardTitle("Pinjaman")
                Spacer(Modifier.height(TgSpace.s3))
                Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3_5)) {
                    TgField(
                        "Nominal (Rp)", required = true,
                        help = listOfNotNull(
                            amount.toDoubleOrNull()?.let { Fmt.money(it) },
                            summary.maxAmount.takeIf { it > 0 }?.let { "maks. " + Fmt.money(it) },
                        ).joinToString(" · ").ifBlank { null },
                    ) {
                        TgInput(
                            amount, onAmount, Modifier.fillMaxWidth(), placeholder = "0",
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                            contentDescription = "Nominal kasbon dalam rupiah",
                        )
                    }
                    TgField("Jumlah cicilan", required = true) {
                        TgSelect(
                            options = options,
                            selected = installments.coerceIn(1, maxInst),
                            onSelect = onInstallments,
                            label = { "$it bulan" },
                            title = "Jumlah cicilan",
                            modifier = Modifier.fillMaxWidth(),
                        )
                    }
                    TgField("Keperluan", required = true) {
                        TgTextArea(purpose, onPurpose, Modifier.fillMaxWidth(), placeholder = "Contoh: biaya pengobatan keluarga", minLines = 2)
                    }
                }
            }
            if (value > 0) TgCard {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text("Perkiraan cicilan / bulan", style = TgTheme.type.small, color = TgTheme.colors.colorMuted)
                        AmountText(perMonth, style = TgTheme.type.h4)
                    }
                    TgBadge("${installments.coerceIn(1, maxInst)}× potong gaji", theme = TgTint.Teal)
                }
            }
        }
    }
}

// ── Detail ──────────────────────────────────────────────────────────────────

/** Detail kasbon + riwayat cicilan; batalkan selama masih menunggu persetujuan. */
@Composable
fun LoanDetailScreen(id: Int, onBack: () -> Unit) {
    val d = deps()
    val scope = rememberCoroutineScope()
    val toast = rememberTgToastState()
    val vm = rememberResource("loan-$id") { d.api.loan(id) }
    RefreshOnResume(vm)
    val state by vm.state.collectAsStateWithLifecycle()
    var confirmCancel by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }

    LoanDetailContent(state, onBack = onBack, onRetry = { vm.load() }, toast = toast, busy = busy, onCancel = { confirmCancel = true })

    if (confirmCancel) TgAlertDialog(
        title = "Batalkan kasbon?",
        description = "Pengajuan kasbon ini dibatalkan dan tidak diproses HR.",
        onDismiss = { confirmCancel = false },
        confirmText = "Batalkan kasbon",
        dismissText = "Tidak",
        destructive = true,
        loading = busy,
        onConfirm = {
            busy = true
            scope.launch {
                runCatching { d.api.cancelLoan(id) }
                    .onSuccess { toast.show("Kasbon dibatalkan.", tone = TgTint.Green); vm.load(silent = true) }
                    .onFailure { toast.show(it.message ?: "Gagal membatalkan kasbon.", tone = TgTint.Red) }
                busy = false
                confirmCancel = false
            }
        },
    )
}

@Composable
internal fun LoanDetailContent(
    state: UiState<LoanItem>,
    onBack: () -> Unit,
    onRetry: () -> Unit,
    onCancel: () -> Unit,
    toast: TgToastState? = null,
    busy: Boolean = false,
) {
    val loan = (state as? UiState.Content)?.data
    HrisScaffold(
        "Kasbon", onBack, toast,
        subtitle = loan?.loanNumber,
        bottom = if (loan?.status.equals("PENDING", true)) ({
            TgButton(
                "Batalkan pengajuan", onCancel, Modifier.fillMaxWidth(), theme = TgTint.Red, variant = TgButtonVariant.Outlined,
                size = TgControlSize.S5, iconLeft = Icons.Outlined.Block, loading = busy, enabled = !busy,
            )
        }) else null,
    ) { mod ->
        StateContent(state, onRetry, mod) { l ->
            LazyColumn(
                contentPadding = PaddingValues(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
                verticalArrangement = Arrangement.spacedBy(TgSpace.cardGap),
            ) {
                item(key = "hero") { LoanDetailHero(l) }
                item(key = "info") {
                    TgCard {
                        CardTitle("Rincian")
                        Spacer(Modifier.height(TgSpace.s1_5))
                        DetailRow("Nominal diajukan", l.amountDisplay ?: Fmt.money(l.amount))
                        l.approvedAmount?.let { DetailRow("Nominal disetujui", Fmt.money(it)) }
                        DetailRow("Cicilan", "${l.installments}× " + (l.installmentDisplay ?: Fmt.money(l.installmentAmount)) + " / bulan")
                        periodLabel(l.startPeriod)?.let { DetailRow("Mulai dipotong gaji", it) }
                        l.disbursedAt?.let { DetailRow("Dicairkan", Fmt.dateTime(it)) }
                        if (!l.purpose.isNullOrBlank()) DetailRow("Keperluan", l.purpose)
                        DetailRow("Diajukan", Fmt.dateTime(l.createdAt), divider = false)
                    }
                }
                item(key = "repayments") {
                    TgCard {
                        CardTitle("Riwayat cicilan", subtitle = "Terbayar " + Fmt.money(l.paidAmount))
                        Spacer(Modifier.height(TgSpace.s1_5))
                        if (l.repayments.isEmpty()) MutedText(
                            if (l.status.equals("ACTIVE", true)) "Belum ada cicilan. Cicilan pertama dipotong dari gaji periode berikutnya."
                            else "Belum ada cicilan.",
                        )
                        l.repayments.forEachIndexed { i, r ->
                            if (i > 0) TgSeparator()
                            Row(Modifier.fillMaxWidth().padding(vertical = TgSpace.s2), verticalAlignment = Alignment.CenterVertically) {
                                Column(Modifier.weight(1f).padding(end = TgSpace.s2)) {
                                    Text(r.periodLabel ?: Fmt.date(r.date), style = TgTheme.type.body(4), color = TgTheme.colors.color)
                                    MutedText(listOfNotNull(r.sourceLabel ?: r.source, Fmt.date(r.date)).joinToString(" · "))
                                }
                                Text(r.amountDisplay ?: Fmt.money(r.amount), style = TgTheme.type.body(4).merge(TgTheme.type.tabular), color = TgTheme.colors.color)
                            }
                        }
                        if (l.repayments.isNotEmpty()) {
                            Spacer(Modifier.height(TgSpace.s1_5))
                            DashedDivider()
                            Row(Modifier.fillMaxWidth().padding(top = TgSpace.s2), verticalAlignment = Alignment.CenterVertically) {
                                Text("Sisa pinjaman", style = TgTheme.type.label(4), color = TgTheme.colors.color, modifier = Modifier.weight(1f))
                                Text(l.remainingDisplay ?: Fmt.money(l.remaining), style = TgTheme.type.label(4).merge(TgTheme.type.tabular), color = TgTheme.colors.color)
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
private fun LoanDetailHero(l: LoanItem) {
    val c = TgTheme.colors
    val active = l.status.equals("ACTIVE", true) || l.status.equals("PAID_OFF", true)
    HeroPanel(tint = loanTint(l.status)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(if (active) "Sisa pinjaman" else "Nominal kasbon", style = TgTheme.type.label(3), color = c.colorMuted, modifier = Modifier.weight(1f))
            LoanStatusBadge(l.status, l.statusLabel)
        }
        AmountText(if (active) l.remaining else l.principal, style = TgTheme.type.stat(9), animated = true)
        if (active && l.principal > 0) {
            Spacer(Modifier.height(TgSpace.s2))
            TgProgress((l.paidAmount / l.principal).toFloat(), theme = loanTint(l.status))
            Spacer(Modifier.height(TgSpace.s1))
            Text("Terbayar ${Fmt.money(l.paidAmount)} dari ${Fmt.money(l.principal)}", style = TgTheme.type.small, color = c.colorMuted)
        } else if (l.status.equals("APPROVED", true)) {
            Spacer(Modifier.height(TgSpace.s1))
            Text("Disetujui HR · menunggu pencairan Finance", style = TgTheme.type.small, color = c.colorMuted)
        }
    }
}

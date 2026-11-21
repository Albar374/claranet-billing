package id.pgt.staff.ui.screens.hris

import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.rememberTgEnterState
import id.pgt.staff.ui.ds.motion.shimmerSheen
import androidx.compose.ui.draw.clip
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.layout.Box
import android.net.Uri
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.shape.RoundedCornerShape
import id.pgt.staff.ui.ds.TgRadius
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
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.AccountBalance
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.AttachFile
import androidx.compose.material.icons.outlined.Category
import androidx.compose.material.icons.outlined.PhotoCamera
import androidx.compose.material.icons.outlined.ReceiptLong
import androidx.compose.material.icons.outlined.Send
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
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.pgt.staff.data.Reimbursement
import id.pgt.staff.data.ReimbursementList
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
import id.pgt.staff.ui.ds.TgAvatar
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgField
import id.pgt.staff.ui.ds.TgInput
import id.pgt.staff.ui.ds.TgSelect
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTextArea
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgToastState
import id.pgt.staff.ui.ds.rememberTgToastState
import kotlinx.coroutines.launch
import java.time.LocalDate

/** Alur dana: koordinator → Finance ACC → Finance transfer (bukti transfer bisa dibuka). */
@Composable
fun ReimbursementsScreen(onBack: () -> Unit, onNew: () -> Unit) {
    val d = deps()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val toast = rememberTgToastState()
    val vm = rememberResource("my-reimbursements") { d.api.reimbursements() }
    RefreshOnResume(vm)
    val state by vm.state.collectAsStateWithLifecycle()
    var open by remember { mutableStateOf<Reimbursement?>(null) }

    ReimbursementsContent(state, onBack = onBack, onNew = onNew, onRetry = { vm.load() }, onOpen = { open = it }, toast = toast)

    open?.let { r ->
        ReimbursementSheet(r, onDismiss = { open = null }, showTransferProof = true, onOpenFile = { kind ->
            scope.launch {
                runCatching { Files.openProtected(context, d.api, "staff/reimburse/${r.id}/$kind", "reimburse-${r.id}-$kind") }
                    .onFailure { toast.show(it.message ?: "Gagal membuka file.", tone = TgTint.Red) }
            }
        })
    }
}

@Composable
internal fun ReimbursementsContent(
    state: UiState<ReimbursementList>,
    onBack: () -> Unit,
    onNew: () -> Unit,
    onRetry: () -> Unit,
    onOpen: (Reimbursement) -> Unit,
    toast: TgToastState? = null,
) {
    val enter = rememberTgEnterState()
    HrisScaffold(
        "Reimbursement", onBack, toast,
        bottom = { TgButton("Ajukan reimbursement", onNew, Modifier.fillMaxWidth(), theme = TgTint.Blue, solid = true, size = TgControlSize.S5, iconLeft = Icons.Outlined.Add) },
    ) { mod ->
        StateContent(state, onRetry, mod) { list ->
            LazyColumn(contentPadding = PaddingValues(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5), verticalArrangement = Arrangement.spacedBy(TgSpace.cardGap)) {
                if (list.data.isEmpty()) item {
                    EmptyState("Belum ada reimbursement", "Ajukan penggantian biaya kerja (BBM, parkir, material, dll) dengan foto nota.", icon = Icons.Outlined.ReceiptLong)
                } else item(key = "hero") {
                    val transferred = list.data.filter { it.transferredAt != null }
                    HeroPanel(Modifier.padding(bottom = TgSpace.s1)) {
                        Text("Sudah ditransfer", style = TgTheme.type.label(3), color = TgTheme.colors.colorMuted)
                        AmountText(transferred.sumOf { it.approvedAmount ?: it.amount }, style = TgTheme.type.stat(9), animated = true)
                        Spacer(Modifier.height(TgSpace.s2_5))
                        Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s4)) {
                            HeroStat("Pengajuan", list.data.size.toString())
                            HeroStat("Ditransfer", transferred.size.toString())
                            HeroStat("Diproses", list.data.count { it.transferredAt == null && it.status != "REJECTED" }.toString())
                        }
                    }
                }
                itemsIndexed(list.data, key = { _, it -> it.id }) { i, r ->
                    Box(Modifier.enter3d(i, enter, r.id)) { ReimbursementCard(r, showEmployee = false) { onOpen(r) } }
                }
            }
        }
    }
}

/** Kartu reimbursement: judul + badge status, nominal besar (tabular), keterangan. */
@Composable
fun ReimbursementCard(r: Reimbursement, showEmployee: Boolean, footer: (@Composable () -> Unit)? = null, onClick: () -> Unit) {
    val c = TgTheme.colors
    TgCard(onClick = onClick, onClickLabel = "Lihat detail reimbursement") {
        Row(verticalAlignment = Alignment.Top, horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
            if (showEmployee) TgAvatar(r.employee?.name ?: "-")
            Column(Modifier.weight(1f)) {
                Text(
                    if (showEmployee) r.employee?.name ?: "-" else r.category,
                    style = TgTheme.type.h6, color = c.color, maxLines = 1, overflow = TextOverflow.Ellipsis,
                )
                MutedText((if (showEmployee) "${r.category} · " else "") + Fmt.date(r.transactionDate) + " · " + r.number, maxLines = 2)
            }
            StatusBadge(r.statusLabel, r.status)
        }
        Spacer(Modifier.height(TgSpace.s3))
        AmountText(r.approvedAmount ?: r.amount, style = TgTheme.type.h3)
        if (!r.description.isNullOrBlank()) {
            Spacer(Modifier.height(TgSpace.s1))
            Text(r.description, style = TgTheme.type.body(4), color = c.color, maxLines = 2, overflow = TextOverflow.Ellipsis)
        }
        if (r.status == "REJECTED" && !r.decisionNote.isNullOrBlank()) {
            Spacer(Modifier.height(TgSpace.s2))
            Text("Alasan ditolak: ${r.decisionNote}", style = TgTheme.type.body(3), color = c.tint(TgTint.Red).surface1.color)
        }
        footer?.invoke()
    }
}

@Composable
fun ReimbursementDetail(r: Reimbursement) {
    Column(Modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            CardTitle(r.number, Modifier.weight(1f), subtitle = r.employee?.let { "${it.name}${it.code?.let { k -> " · $k" } ?: ""}" })
            StatusBadge(r.statusLabel, r.status)
        }
        Spacer(Modifier.height(TgSpace.s3))
        // Kepala "struk": nominal besar di tengah, dipisah garis putus-putus dari rincian.
        val c = TgTheme.colors
        Column(
            // Kepala struk: kilau sekali + nominal bergulir saat sheet terbuka.
            Modifier.fillMaxWidth().clip(RoundedCornerShape(TgRadius.r5)).shimmerSheen(r.id, RoundedCornerShape(TgRadius.r5))
                .background(c.color(2), RoundedCornerShape(TgRadius.r5)).padding(vertical = TgSpace.s4, horizontal = TgSpace.s3_5),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Text(if (r.approvedAmount != null) "Nominal disetujui" else "Nominal diajukan", style = TgTheme.type.label(2), color = c.colorMuted)
            AmountText(r.approvedAmount ?: r.amount, style = TgTheme.type.stat(9), animated = true)
            Text(r.category + " · " + Fmt.date(r.transactionDate), style = TgTheme.type.small, color = c.colorMuted)
        }
        Spacer(Modifier.height(TgSpace.s3))
        DashedDivider()
        Spacer(Modifier.height(TgSpace.s1_5))
        DetailRow("Kategori", r.category)
        DetailRow("Tanggal transaksi", Fmt.date(r.transactionDate))
        DetailRow("Nominal diajukan", Fmt.money(r.amount))
        r.approvedAmount?.let { DetailRow("Nominal ditransfer", Fmt.money(it)) }
        if (!r.description.isNullOrBlank()) DetailRow("Keterangan", r.description)
        DetailRow("Rekening tujuan", listOfNotNull(r.bankName, r.accountNumber, r.accountHolder?.let { "a.n. $it" }).joinToString(" · ").ifBlank { "-" })
        r.coordinatorName?.let { DetailRow("Disetujui koordinator", it) }
        r.financeName?.let { DetailRow("Finance", it) }
        r.transferredAt?.let { DetailRow("Ditransfer", Fmt.dateTime(it)) }
        if (!r.decisionNote.isNullOrBlank()) DetailRow("Catatan", r.decisionNote)
        DetailRow("Diajukan", Fmt.dateTime(r.createdAt), divider = false)
    }
}

@Composable
fun ReimbursementFormScreen(onBack: () -> Unit, onDone: () -> Unit) {
    val d = deps()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var categories by remember { mutableStateOf(listOf("Transportasi", "BBM", "Makan", "Parkir & Tol", "Material", "Peralatan", "Pulsa & Internet", "Akomodasi", "Lainnya")) }
    var skipsCoordinator by remember { mutableStateOf(false) }

    var category by rememberSaveable { mutableStateOf("BBM") }
    var date by rememberSaveable { mutableStateOf(LocalDate.now().toString()) }
    var amount by rememberSaveable { mutableStateOf("") }
    var description by rememberSaveable { mutableStateOf("") }
    var bank by rememberSaveable { mutableStateOf("") }
    var account by rememberSaveable { mutableStateOf("") }
    var holder by rememberSaveable { mutableStateOf("") }
    var attachment by rememberSaveable { mutableStateOf<String?>(null) }
    var cameraTarget by rememberSaveable { mutableStateOf<String?>(null) }
    var picking by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var sending by remember { mutableStateOf(false) }
    var confirmDiscard by remember { mutableStateOf(false) }

    LaunchedEffect(Unit) {
        runCatching { d.api.reimbursements() }.onSuccess { list ->
            if (list.categories.isNotEmpty()) categories = list.categories
            skipsCoordinator = list.skipsCoordinator
            list.lastBank?.let { b ->
                if (bank.isBlank()) bank = b.bankName.orEmpty()
                if (account.isBlank()) account = b.accountNumber.orEmpty()
                if (holder.isBlank()) holder = b.accountHolder.orEmpty()
            }
        }
        if (holder.isBlank()) holder = d.me.user.name
    }

    val dirty = amount.isNotBlank() || description.isNotBlank() || attachment != null
    BackHandler(enabled = dirty && !sending) { confirmDiscard = true }
    val back = { if (dirty && !sending) confirmDiscard = true else onBack() }
    val pickFile = rememberLauncherForActivityResult(ActivityResultContracts.OpenDocument()) { uri: Uri? -> if (uri != null) attachment = uri.toString() }
    val takePhoto = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { ok -> if (ok) attachment = cameraTarget }
    fun openCamera() {
        val uri = Files.newPhoto(context).second
        cameraTarget = uri.toString()
        takePhoto.launch(uri)
    }
    val askCamera = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { ok ->
        if (ok) openCamera() else error = "Izin kamera ditolak. Pilih foto nota dari galeri."
    }

    fun submit() {
        val value = amount.toLongOrNull() ?: 0
        error = when {
            value <= 0 -> "Isi nominal yang dibayarkan."
            attachment == null -> "Lampirkan foto nota / bukti belanja."
            bank.isBlank() || account.isBlank() || holder.isBlank() -> "Lengkapi rekening tujuan transfer."
            else -> null
        }
        if (error != null) return
        sending = true
        scope.launch {
            try {
                val file = Files.prepareUpload(context, Uri.parse(attachment))
                d.api.submitReimbursement(
                    mapOf(
                        "category" to category, "transaction_date" to date, "amount" to value.toString(),
                        "description" to description.trim(), "bank_name" to bank.trim(), "account_number" to account.trim(), "account_holder" to holder.trim(),
                    ),
                    file.first, file.second,
                )
                onDone()
            } catch (e: Exception) {
                error = e.message ?: "Pengajuan gagal dikirim."
            } finally { sending = false }
        }
    }

    ReimbursementFormContent(
        values = ReimburseFormValues(category, date, amount, description, bank, account, holder),
        onChange = { v -> category = v.category; amount = v.amount; description = v.description; bank = v.bank; account = v.account; holder = v.holder },
        categories = categories, skipsCoordinator = skipsCoordinator,
        attachmentName = attachment?.let { Files.displayName(context, Uri.parse(it)) ?: "Foto nota" },
        error = error, sending = sending, onBack = back, onSubmit = ::submit, onPickDate = { picking = true },
        onTakePhoto = {
            // Aplikasi mendeklarasikan izin kamera → intent kamera wajib izin yang sudah diberikan.
            val granted = androidx.core.content.ContextCompat.checkSelfPermission(context, android.Manifest.permission.CAMERA) ==
                android.content.pm.PackageManager.PERMISSION_GRANTED
            if (granted) openCamera() else askCamera.launch(android.Manifest.permission.CAMERA)
        },
        onPickFile = { pickFile.launch(arrayOf("image/*", "application/pdf")) },
        onRemoveAttachment = { attachment = null },
    )

    if (picking) DatePickerSheet(date, onDismiss = { picking = false }) { date = it }
    if (confirmDiscard) DiscardDialog(onKeep = { confirmDiscard = false }, onDiscard = { confirmDiscard = false; onBack() })
}

/** Nilai isian formulir reimbursement (lampiran dikelola terpisah karena berupa URI). */
internal data class ReimburseFormValues(
    val category: String,
    val date: String,
    val amount: String,
    val description: String,
    val bank: String,
    val account: String,
    val holder: String,
)

/** Formulir reimbursement tanpa akses API/kamera/izin (dipakai layar asli & pratinjau). */
@Composable
internal fun ReimbursementFormContent(
    values: ReimburseFormValues,
    onChange: (ReimburseFormValues) -> Unit,
    categories: List<String>,
    skipsCoordinator: Boolean,
    attachmentName: String?,
    error: String?,
    sending: Boolean,
    onBack: () -> Unit,
    onSubmit: () -> Unit,
    onPickDate: () -> Unit,
    onTakePhoto: () -> Unit,
    onPickFile: () -> Unit,
    onRemoveAttachment: () -> Unit,
    initialCategoryOpen: Boolean = false,
) {
    HrisScaffold(
        "Ajukan reimbursement", onBack, toast = null,
        bottom = {
            error?.let { Banner(it, Tone.Danger) }
            TgButton("Kirim pengajuan", onSubmit, Modifier.fillMaxWidth(), theme = TgTint.Blue, solid = true, size = TgControlSize.S5, iconLeft = Icons.Outlined.Send, loading = sending)
        },
    ) { mod ->
        Column(
            mod.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
            verticalArrangement = Arrangement.spacedBy(TgSpace.s3),
        ) {
            Banner(
                if (skipsCoordinator) "Pengajuan Anda langsung diperiksa Finance, lalu dana ditransfer ke rekening di bawah."
                else "Disetujui koordinator dulu, lalu Finance ACC dan mentransfer dana ke rekening di bawah.",
                Tone.Info,
            )
            TgCard {
                CardTitle("Pengeluaran")
                Spacer(Modifier.height(TgSpace.s3))
                Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3_5)) {
                    TgField("Kategori", required = true) {
                        TgSelect(
                            categories, values.category, { onChange(values.copy(category = it)) },
                            title = "Kategori biaya", leadingIcon = Icons.Outlined.Category, initiallyOpen = initialCategoryOpen,
                        )
                    }
                    DateField("Tanggal transaksi", values.date, Modifier.fillMaxWidth(), onPickDate)
                    TgField("Nominal (Rp)", required = true, help = values.amount.toDoubleOrNull()?.let { Fmt.money(it) }) {
                        TgInput(
                            values.amount, { v -> onChange(values.copy(amount = v.filter(Char::isDigit).take(10))) },
                            placeholder = "0", keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                            contentDescription = "Nominal dalam rupiah",
                        )
                    }
                    TgField("Keterangan (opsional)") {
                        TgTextArea(
                            values.description, { if (it.length <= 2000) onChange(values.copy(description = it)) },
                            placeholder = "Contoh: BBM survei pelanggan Cibubur", minLines = 2,
                        )
                    }
                }
            }
            TgCard {
                CardTitle("Nota / bukti belanja", subtitle = "Wajib — foto nota atau PDF")
                Spacer(Modifier.height(TgSpace.s3))
                if (attachmentName == null) {
                    Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
                        TgButton("Foto nota", onTakePhoto, Modifier.weight(1f), theme = TgTint.Blue, variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.PhotoCamera)
                        TgButton("Pilih file", onPickFile, Modifier.weight(1f), variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.AttachFile)
                    }
                } else {
                    AttachmentRow(attachmentName, Icons.Outlined.ReceiptLong, onRemoveAttachment)
                }
            }
            TgCard {
                CardTitle("Rekening tujuan")
                Spacer(Modifier.height(TgSpace.s3))
                Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3_5)) {
                    TgField("Bank / e-wallet", required = true) {
                        TgInput(values.bank, { onChange(values.copy(bank = it.take(100))) }, placeholder = "Contoh: BCA", leadingIcon = Icons.Outlined.AccountBalance)
                    }
                    TgField("Nomor rekening", required = true) {
                        TgInput(
                            values.account, { onChange(values.copy(account = it.filter { c -> c.isDigit() || c == '-' }.take(50))) },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                        )
                    }
                    TgField("Atas nama", required = true) {
                        TgInput(values.holder, { onChange(values.copy(holder = it.take(100))) })
                    }
                }
            }
        }
    }
}

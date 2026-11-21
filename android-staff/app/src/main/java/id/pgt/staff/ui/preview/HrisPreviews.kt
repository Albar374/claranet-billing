package id.pgt.staff.ui.preview

import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Surface
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import id.pgt.staff.data.ActionFlags
import id.pgt.staff.data.AppNotification
import id.pgt.staff.data.Approvals
import id.pgt.staff.data.Correction
import id.pgt.staff.data.CorrectionList
import id.pgt.staff.data.Holding
import id.pgt.staff.data.HoldingPage
import id.pgt.staff.data.InventoryItem
import id.pgt.staff.data.ItemRequest
import id.pgt.staff.data.NamedRef
import id.pgt.staff.data.NotificationList
import id.pgt.staff.data.PageMeta
import id.pgt.staff.data.PersonRef
import id.pgt.staff.data.Reimbursement
import id.pgt.staff.data.ReimbursementList
import id.pgt.staff.data.ScheduleDay
import id.pgt.staff.data.ScheduleShift
import id.pgt.staff.data.TicketCustomer
import id.pgt.staff.data.TicketDetail
import id.pgt.staff.data.TicketPage
import id.pgt.staff.data.TicketProgress
import id.pgt.staff.data.TicketSummary
import id.pgt.staff.ui.components.UiState
import id.pgt.staff.ui.screens.hris.ApprovalsContent
import id.pgt.staff.ui.screens.hris.CorrectionFormContent
import id.pgt.staff.ui.screens.hris.CorrectionSheet
import id.pgt.staff.ui.screens.hris.CorrectionsContent
import id.pgt.staff.ui.screens.hris.DatePickerSheet
import id.pgt.staff.ui.screens.hris.DecisionDialog
import id.pgt.staff.ui.screens.hris.DiscardDialog
import id.pgt.staff.ui.screens.hris.NotificationsContent
import id.pgt.staff.ui.screens.hris.ReimburseFormValues
import id.pgt.staff.ui.screens.hris.ReimbursementFormContent
import id.pgt.staff.ui.screens.hris.ReimbursementSheet
import id.pgt.staff.ui.screens.hris.ReimbursementsContent
import id.pgt.staff.ui.screens.hris.ScheduleCard
import id.pgt.staff.ui.screens.hris.TimePickerSheet
import id.pgt.staff.ui.screens.teknisi.CloseTicketDialog
import id.pgt.staff.ui.screens.teknisi.MyItemsContent
import id.pgt.staff.ui.screens.teknisi.PhotoSourceSheet
import id.pgt.staff.ui.screens.teknisi.RequestDialogContent
import id.pgt.staff.ui.screens.teknisi.RequestsContent
import id.pgt.staff.ui.screens.teknisi.TeknisiTabLayout
import id.pgt.staff.ui.screens.teknisi.TicketDetailContent
import id.pgt.staff.ui.screens.teknisi.TicketListContent
import java.time.LocalDate

/** Data contoh (tanpa jaringan) untuk area HRIS & Pekerjaan teknisi. */
internal object HrisSamples {
    private val today: LocalDate = LocalDate.now()
    private fun d(minus: Long) = today.minusDays(minus).toString()
    private fun dt(minus: Long, time: String) = "${d(minus)}T$time:00+07:00"

    val budi = PersonRef(1, "Budi Santoso", "TK-014")
    val sari = PersonRef(2, "Sari Wulandari", "AD-003")

    val corrections = listOf(
        Correction(11, "KRS-2611-0011", d(1), "08:02", "17:05", "HP mati saat jam pulang, lupa absen pulang.", "PENDING", "Menunggu HR", createdAt = dt(1, "19:12"), hasAttachment = true, employee = budi),
        Correction(10, "KRS-2611-0010", d(4), "07:55", null, "GPS tidak terkunci di lokasi pelanggan.", "APPROVED", "Disetujui", reviewerName = "HR Dewi", createdAt = dt(4, "09:30"), employee = budi),
        Correction(9, "KRS-2610-0009", d(9), null, "18:00", "Lembur pemasangan.", "REJECTED", "Ditolak", reviewerName = "HR Dewi", reviewNote = "Tidak ada surat tugas lembur.", createdAt = dt(9, "20:01"), employee = budi),
    )

    val reimbursements = listOf(
        Reimbursement(
            21, "RMB-2611-0021", "BBM", d(0), 85000.0, description = "BBM survei pelanggan Cibubur", bankName = "BCA",
            accountNumber = "1234567890", accountHolder = "Budi Santoso", status = "PENDING_COORDINATOR", statusLabel = "Menunggu koordinator",
            createdAt = dt(0, "10:15"), hasAttachment = true, employee = budi, can = ActionFlags(approve = true, reject = true),
        ),
        Reimbursement(
            20, "RMB-2611-0020", "Material", d(2), 240000.0, approvedAmount = 240000.0, description = "Patch cord & konektor SC 20 pcs",
            bankName = "Mandiri", accountNumber = "1300012345678", accountHolder = "Sari Wulandari", status = "PENDING_FINANCE", statusLabel = "Menunggu Finance",
            coordinatorName = "Koord. Andi", createdAt = dt(2, "14:40"), hasAttachment = true, employee = sari, can = ActionFlags(approve = true, reject = true),
        ),
        Reimbursement(
            19, "RMB-2610-0019", "Parkir & Tol", d(7), 32000.0, approvedAmount = 32000.0, bankName = "BCA", accountNumber = "1234567890",
            accountHolder = "Budi Santoso", status = "TRANSFERRED", statusLabel = "Ditransfer", coordinatorName = "Koord. Andi", financeName = "Finance Rina",
            transferredAt = dt(5, "11:00"), createdAt = dt(7, "08:00"), hasAttachment = true, hasTransferProof = true, employee = budi,
        ),
        Reimbursement(
            18, "RMB-2610-0018", "Makan", d(12), 50000.0, status = "REJECTED", statusLabel = "Ditolak", decisionNote = "Makan tidak termasuk biaya kerja.",
            createdAt = dt(12, "12:00"), hasAttachment = true, employee = budi,
        ),
    )

    val approvals = Approvals(corrections.take(1), reimbursements.take(2))

    val notifications = NotificationList(
        unread = 2,
        data = listOf(
            AppNotification(1, "reimburse", "Reimbursement disetujui koordinator", "RMB-2611-0020 menunggu ACC Finance.", read = false, createdAt = dt(0, "09:00")),
            AppNotification(2, "correction", "Koreksi absen masuk", "Budi Santoso mengajukan koreksi tanggal kemarin.", read = false, createdAt = dt(1, "19:12")),
            AppNotification(3, "schedule", "Jadwal shift diubah", "Mulai Senin Anda masuk shift Pagi 08:00–17:00.", read = true, createdAt = dt(3, "16:20")),
        ),
    )

    val schedule = (0L..6L).map { i ->
        val date = today.plusDays(i)
        val off = date.dayOfWeek.value == 7
        ScheduleDay(
            date.toString(), listOf("Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu", "Minggu")[date.dayOfWeek.value - 1],
            off = off, source = if (i == 3L) "date" else "default", note = if (i == 3L) "Tukar shift dengan Sari" else null,
            shift = if (off) null else ScheduleShift(1, if (i == 3L) "Siang" else "Pagi", if (i == 3L) "13:00" else "08:00", if (i == 3L) "21:00" else "17:00"),
        )
    }

    val tickets = listOf(
        TicketSummary(101, "TKT-2611-0101", "gangguan", "open", "Internet putus total", "high", createdAt = dt(0, "07:45"), customerName = "Ahmad Fauzi", customerId = "PGT-00231", complaintType = "LOS merah"),
        TicketSummary(102, "TKT-2611-0102", "pemasangan", "in_progress", "Pemasangan baru 30 Mbps", "medium", createdAt = dt(1, "10:00"), customerName = "Toko Maju Jaya", customerId = "PGT-00412"),
        TicketSummary(99, "TKT-2611-0099", "gangguan", "pending", null, "low", createdAt = dt(2, "15:30"), customerName = "Rina Kartika", complaintType = "Lambat malam hari"),
        TicketSummary(95, "TKT-2610-0095", "dismantle", "closed", "Cabut perangkat", "low", closedAt = dt(5, "13:00"), createdAt = dt(6, "09:00"), customerName = "Hendra"),
    )
    val ticketPage = TicketPage(tickets, PageMeta(total = 12))

    val holdings = HoldingPage(
        listOf(
            Holding(1, 3, InventoryItem(1, "ONT ZTE F660", "ONT-F660", "unit", "Perangkat")),
            Holding(2, 150, InventoryItem(2, "Kabel drop core 1F", "KBL-DC1", "meter", "Kabel")),
            Holding(3, 20, InventoryItem(3, "Konektor SC/UPC", "KON-SC", "pcs", "Aksesoris")),
        ),
    )

    val requests = listOf(
        ItemRequest(1, "REQ-2611-001", "pending", "ONT ZTE F660", 2, "Untuk pemasangan minggu ini", dt(0, "08:30")),
        ItemRequest(2, "REQ-2611-000", "approved", "Kabel drop core 1F", 300, null, dt(3, "11:10")),
        ItemRequest(3, "REQ-2610-019", "rejected", "Splitter 1:8", 4, "Stok habis", dt(8, "09:00")),
    )

    val inventory = holdings.data.map { it.item }

    val ticketDetail = TicketDetail(
        101, "TKT-2611-0101", "gangguan", "open", "Internet putus total",
        "Pelanggan melaporkan lampu LOS merah sejak pagi. Sudah restart modem.", "high",
        createdAt = dt(0, "07:45"),
        customer = TicketCustomer(7, "Ahmad Fauzi", "PGT-00231", "Jl. Melati No. 12, Cibubur", "081234567890", null, "Home 30 Mbps"),
        complaintType = "LOS merah",
        repairTypes = listOf(NamedRef(1, "Sambung ulang FO", 3)),
        technicians = listOf(NamedRef(1, "Budi Santoso"), NamedRef(2, "Dedi")),
        progresses = listOf(
            TicketProgress(1, "admin", "Admin NOC", "Tiket dibuat dari laporan WhatsApp.", dt(0, "07:45")),
            TicketProgress(2, "teknisi", "Budi Santoso", "Menuju lokasi, estimasi 30 menit.", dt(0, "08:20")),
        ),
        photos = emptyMap(),
    )
    val ticketClosed = ticketDetail.copy(id = 95, number = "TKT-2610-0095", status = "closed", closedAt = dt(0, "13:00"), photos = mapOf("photo_progress_1" to ""))
}

@Composable
private fun Frame(content: @Composable () -> Unit) {
    Surface(Modifier.fillMaxSize(), color = id.pgt.staff.ui.ds.TgTheme.colors.page) { content() }
}

private val noop: () -> Unit = {}

// ── Persetujuan ──────────────────────────────────────────────────────────────
@Composable
private fun PvApprovals(state: UiState<Approvals>, tab: String = "reimburse", decided: Map<String, Boolean> = emptyMap()) = Frame {
    var t by remember { mutableStateOf<String?>(tab) }
    ApprovalsContent(state, t, { t = it }, noop, noop, {}, {}, {}, decided = decided)
}

// ── Koreksi ──────────────────────────────────────────────────────────────────
@Composable
private fun PvCorrections(state: UiState<CorrectionList>) = Frame { CorrectionsContent(state, noop, noop, noop, {}) }

@Composable
private fun PvCorrectionForm(filled: Boolean, error: String? = null, sending: Boolean = false) = Frame {
    var reason by remember { mutableStateOf(if (filled) "HP mati saat jam pulang" else "") }
    CorrectionFormContent(
        date = HrisSamples.corrections[0].date, checkIn = if (filled) "08:02" else "", checkOut = if (filled) "17:05" else "",
        reason = reason, onReason = { reason = it }, attachmentName = if (filled) "surat-tugas.jpg" else null,
        error = error, sending = sending, onBack = noop, onSubmit = noop, onPick = {}, onClearIn = noop, onClearOut = noop,
        onAttach = noop, onRemoveAttachment = noop,
    )
}

// ── Reimbursement ────────────────────────────────────────────────────────────
@Composable
private fun PvReimbursements(state: UiState<ReimbursementList>) = Frame { ReimbursementsContent(state, noop, noop, noop, {}) }

@Composable
private fun PvReimburseForm(filled: Boolean, error: String? = null, categoryOpen: Boolean = false) = Frame {
    var v by remember {
        mutableStateOf(
            ReimburseFormValues(
                "BBM", LocalDate.now().toString(), if (filled) "85000" else "", if (filled) "BBM survei pelanggan Cibubur" else "",
                "BCA", "1234567890", "Budi Santoso",
            ),
        )
    }
    ReimbursementFormContent(
        values = v, onChange = { v = it },
        categories = listOf("Transportasi", "BBM", "Makan", "Parkir & Tol", "Material", "Peralatan", "Pulsa & Internet", "Akomodasi", "Lainnya"),
        skipsCoordinator = false, attachmentName = if (filled) "IMG_20261114_101500.jpg" else null, error = error, sending = false,
        onBack = noop, onSubmit = noop, onPickDate = noop, onTakePhoto = noop, onPickFile = noop, onRemoveAttachment = noop,
        initialCategoryOpen = categoryOpen,
    )
}

// ── Pekerjaan teknisi ────────────────────────────────────────────────────────
@Composable
private fun PvTeknisi(initialTab: Int, body: @Composable (Int) -> Unit) = Frame {
    var tab by remember { mutableIntStateOf(initialTab) }
    TeknisiTabLayout(tab, { tab = it }, body)
}

@Composable
private fun PvTicketList(state: UiState<TicketPage>, status: String? = "open", applied: String = "") {
    var s by remember { mutableStateOf(status) }
    var q by remember { mutableStateOf(applied) }
    TicketListContent(state, s, { s = it }, q, { q = it }, applied, noop, noop, {})
}

@Composable
private fun PvTicketDetail(state: UiState<id.pgt.staff.data.TicketDetail>, uploading: String? = null, closing: Boolean = false) = Frame {
    var progress by remember { mutableStateOf("") }
    TicketDetailContent(state, noop, noop, progress, { progress = it }, false, noop, uploading, {}, closing, noop)
}

object HrisPreviews {
    private val loading = UiState.Loading
    private val error = UiState.Error("Tidak dapat terhubung ke server. Periksa koneksi internet Anda.")

    val all: List<Pair<String, @Composable () -> Unit>> = listOf(
        // Persetujuan
        "hris-approvals-reimburse" to { PvApprovals(UiState.Content(HrisSamples.approvals)) },
        "hris-approvals-koreksi" to { PvApprovals(UiState.Content(HrisSamples.approvals), tab = "koreksi") },
        "hris-approvals-decided" to { PvApprovals(UiState.Content(HrisSamples.approvals), decided = HrisSamples.approvals.reimbursements.take(2).mapIndexed { i, r -> "r${r.id}" to (i == 0) }.toMap()) },
        "hris-approvals-empty" to { PvApprovals(UiState.Content(Approvals())) },
        "hris-approvals-loading" to { PvApprovals(loading) },
        "hris-approvals-error" to { PvApprovals(error) },
        "hris-approvals-reject-dialog" to {
            PvApprovals(UiState.Content(HrisSamples.approvals))
            DecisionDialog(approve = false, onDismiss = noop, initialError = true) {}
        },
        "hris-approvals-approve-dialog" to {
            PvApprovals(UiState.Content(HrisSamples.approvals))
            DecisionDialog(approve = true, onDismiss = noop) {}
        },
        "hris-approvals-reimburse-sheet" to {
            PvApprovals(UiState.Content(HrisSamples.approvals))
            ReimbursementSheet(HrisSamples.reimbursements[1], onDismiss = noop, onOpenFile = {}, showTransferProof = false, onDecide = {})
        },
        "hris-approvals-koreksi-sheet" to {
            PvApprovals(UiState.Content(HrisSamples.approvals), tab = "koreksi")
            CorrectionSheet(HrisSamples.corrections[0], onDismiss = noop, onAttachment = noop, onDecide = {})
        },
        // Notifikasi & jadwal
        "hris-notifications-list" to { Frame { NotificationsContent(UiState.Content(HrisSamples.notifications), noop, noop, noop) {} } },
        "hris-notifications-empty" to { Frame { NotificationsContent(UiState.Content(NotificationList()), noop, noop, noop) {} } },
        "hris-notifications-loading" to { Frame { NotificationsContent(loading, noop, noop, noop) {} } },
        "hris-schedule-card" to { Frame { Box(Modifier.padding(16.dp)) { ScheduleCard(HrisSamples.schedule) } } },
        // Koreksi
        "hris-corrections-list" to { PvCorrections(UiState.Content(CorrectionList(HrisSamples.corrections))) },
        "hris-corrections-empty" to { PvCorrections(UiState.Content(CorrectionList())) },
        "hris-corrections-loading" to { PvCorrections(loading) },
        "hris-corrections-error" to { PvCorrections(error) },
        "hris-corrections-sheet" to {
            PvCorrections(UiState.Content(CorrectionList(HrisSamples.corrections)))
            CorrectionSheet(HrisSamples.corrections[2], onDismiss = noop, onAttachment = noop)
        },
        "hris-correction-form-empty" to { PvCorrectionForm(filled = false) },
        "hris-correction-form-filled" to { PvCorrectionForm(filled = true) },
        "hris-correction-form-error" to { PvCorrectionForm(filled = false, error = "Isi jam masuk dan/atau jam pulang yang benar.") },
        "hris-correction-form-sending" to { PvCorrectionForm(filled = true, sending = true) },
        "hris-correction-form-datepicker" to {
            PvCorrectionForm(filled = true)
            DatePickerSheet(HrisSamples.corrections[0].date, onDismiss = noop) {}
        },
        "hris-correction-form-timepicker" to {
            PvCorrectionForm(filled = true)
            TimePickerSheet("08:02", onDismiss = noop) {}
        },
        "hris-correction-form-discard" to {
            PvCorrectionForm(filled = true)
            DiscardDialog(onKeep = noop, onDiscard = noop)
        },
        // Reimbursement
        "hris-reimburse-list" to { PvReimbursements(UiState.Content(ReimbursementList(HrisSamples.reimbursements))) },
        "hris-reimburse-empty" to { PvReimbursements(UiState.Content(ReimbursementList())) },
        "hris-reimburse-loading" to { PvReimbursements(loading) },
        "hris-reimburse-error" to { PvReimbursements(error) },
        "hris-reimburse-sheet" to {
            PvReimbursements(UiState.Content(ReimbursementList(HrisSamples.reimbursements)))
            ReimbursementSheet(HrisSamples.reimbursements[2], onDismiss = noop, onOpenFile = {}, showTransferProof = true)
        },
        "hris-reimburse-form-empty" to { PvReimburseForm(filled = false) },
        "hris-reimburse-form-filled" to { PvReimburseForm(filled = true) },
        "hris-reimburse-form-error" to { PvReimburseForm(filled = false, error = "Lampirkan foto nota / bukti belanja.") },
        "hris-reimburse-form-category" to { PvReimburseForm(filled = true, categoryOpen = true) },
        "hris-reimburse-form-datepicker" to {
            PvReimburseForm(filled = true)
            DatePickerSheet(LocalDate.now().toString(), onDismiss = noop) {}
        },
        // Pekerjaan teknisi
        "hris-teknisi-tickets" to { PvTeknisi(0) { PvTicketList(UiState.Content(HrisSamples.ticketPage)) } },
        "hris-teknisi-tickets-empty" to { PvTeknisi(0) { PvTicketList(UiState.Content(TicketPage(emptyList()))) } },
        "hris-teknisi-tickets-search-empty" to { PvTeknisi(0) { PvTicketList(UiState.Content(TicketPage(emptyList())), status = null, applied = "xyz") } },
        "hris-teknisi-tickets-loading" to { PvTeknisi(0) { PvTicketList(loading) } },
        "hris-teknisi-tickets-error" to { PvTeknisi(0) { PvTicketList(error) } },
        "hris-teknisi-items" to { PvTeknisi(1) { MyItemsContent(UiState.Content(HrisSamples.holdings), noop) } },
        "hris-teknisi-items-empty" to { PvTeknisi(1) { MyItemsContent(UiState.Content(HoldingPage(emptyList())), noop) } },
        "hris-teknisi-requests" to { PvTeknisi(2) { RequestsContent(UiState.Content(HrisSamples.requests), noop, noop) } },
        "hris-teknisi-requests-empty" to { PvTeknisi(2) { RequestsContent(UiState.Content(emptyList()), noop, noop) } },
        "hris-teknisi-request-dialog" to {
            PvTeknisi(2) { RequestsContent(UiState.Content(HrisSamples.requests), noop, noop) }
            RequestDialogContent(HrisSamples.inventory, null, noop) { _, _, _ -> }
        },
        // Detail tiket
        "hris-ticket-detail" to { PvTicketDetail(UiState.Content(HrisSamples.ticketDetail)) },
        "hris-ticket-detail-uploading" to { PvTicketDetail(UiState.Content(HrisSamples.ticketDetail), uploading = "photo_modem") },
        "hris-ticket-detail-closed" to { PvTicketDetail(UiState.Content(HrisSamples.ticketClosed)) },
        "hris-ticket-detail-loading" to { PvTicketDetail(loading) },
        "hris-ticket-detail-error" to { PvTicketDetail(error) },
        "hris-ticket-detail-photo-sheet" to {
            PvTicketDetail(UiState.Content(HrisSamples.ticketDetail))
            PhotoSourceSheet("Modem / ONT", onDismiss = noop, onCamera = noop, onGallery = noop)
        },
        "hris-ticket-detail-close-dialog" to {
            PvTicketDetail(UiState.Content(HrisSamples.ticketDetail.copy(photos = mapOf("photo_progress_1" to ""))))
            CloseTicketDialog(HrisSamples.ticketDetail.number, onDismiss = noop, onConfirm = noop)
        },
    )
}

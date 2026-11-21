package id.pgt.staff.ui.preview

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.tooling.preview.Preview
import androidx.compose.ui.unit.dp
import id.pgt.staff.data.AbsenConfig
import id.pgt.staff.data.AbsenSummary
import id.pgt.staff.data.AttendanceRecord
import id.pgt.staff.data.Employee
import id.pgt.staff.data.History
import id.pgt.staff.data.HistoryDay
import id.pgt.staff.data.HrAccess
import id.pgt.staff.data.HrEmployee
import id.pgt.staff.data.HrEmployees
import id.pgt.staff.data.HrRecords
import id.pgt.staff.data.HrSummary
import id.pgt.staff.data.Leave
import id.pgt.staff.data.LeaveCounts
import id.pgt.staff.data.LeaveEmployee
import id.pgt.staff.data.LeavePage
import id.pgt.staff.data.LeaveType
import id.pgt.staff.data.MonthStats
import id.pgt.staff.data.NotYetEmployee
import id.pgt.staff.data.Office
import id.pgt.staff.data.ScheduleDay
import id.pgt.staff.data.ScheduleInfo
import id.pgt.staff.data.ScheduleShift
import id.pgt.staff.data.Shift
import id.pgt.staff.data.Today
import id.pgt.staff.data.TodaySummary
import id.pgt.staff.face.LivenessStep
import id.pgt.staff.face.LivenessUi
import id.pgt.staff.location.LocationFix
import id.pgt.staff.ui.components.ErrorState
import id.pgt.staff.ui.components.LoadingSkeleton
import id.pgt.staff.ui.screens.absen.AbsenContent
import id.pgt.staff.ui.screens.absen.AbsenTabLayout
import id.pgt.staff.ui.screens.absen.CancelLeaveDialog
import id.pgt.staff.ui.screens.absen.DiscardLeaveDialog
import id.pgt.staff.ui.screens.absen.FaceBlockedPanel
import id.pgt.staff.ui.screens.absen.FaceCameraControls
import id.pgt.staff.ui.screens.absen.FaceCameraFrame
import id.pgt.staff.ui.screens.absen.FaceFailedPanel
import id.pgt.staff.ui.screens.absen.FaceFlowChrome
import id.pgt.staff.ui.screens.absen.FaceGuideOverlay
import id.pgt.staff.ui.screens.absen.FaceMode
import id.pgt.staff.ui.screens.absen.FacePermissionPanel
import id.pgt.staff.ui.screens.absen.FaceProgressPanel
import id.pgt.staff.ui.screens.absen.FaceSuccessPanel
import id.pgt.staff.ui.screens.absen.HistoryContent
import id.pgt.staff.ui.screens.absen.HistoryLayout
import id.pgt.staff.ui.screens.absen.LeaveFormContent
import id.pgt.staff.ui.screens.absen.LeaveSheetBody
import id.pgt.staff.ui.screens.absen.LeavesLayout
import id.pgt.staff.ui.screens.absen.LeavesList
import id.pgt.staff.ui.screens.hr.HrDecideDialog
import id.pgt.staff.ui.screens.hr.HrEmployeesLayout
import id.pgt.staff.ui.screens.hr.HrEmployeesList
import id.pgt.staff.ui.screens.hr.HrLeaveSheetBody
import id.pgt.staff.ui.screens.hr.HrLeavesLayout
import id.pgt.staff.ui.screens.hr.HrLeavesList
import id.pgt.staff.ui.screens.hr.HrRecordsLayout
import id.pgt.staff.ui.screens.hr.HrRecordsList
import id.pgt.staff.ui.screens.hr.HrTabLayout
import id.pgt.staff.ui.screens.hr.HrTodayContent
import id.pgt.staff.ui.screens.hr.hrTabs
import id.pgt.staff.ui.ds.TgSheet
import id.pgt.staff.ui.ds.rememberTgToastState
import id.pgt.staff.ui.theme.StaffTheme
import java.time.LocalDate
import java.time.YearMonth

/**
 * Preview area Absensi & HR tanpa login/jaringan. Nama: `absen-<layar>-<state>`.
 * Dipasang di galeri preview debug (`--es preview <nama>`) oleh koordinator.
 */
object AbsenPreviews {
    val all: List<Pair<String, @Composable () -> Unit>> = listOf(
        // Tab Absensi
        "absen-tab-checkin" to { AbsenTabPreview(AbsenSample.summaryCheckIn) },
        "absen-tab-checkout" to { AbsenTabPreview(AbsenSample.summaryCheckOut) },
        "absen-tab-complete" to { AbsenTabPreview(AbsenSample.summaryComplete) },
        "absen-tab-dayoff" to { AbsenTabPreview(AbsenSample.summaryDayOff) },
        "absen-tab-noface" to { AbsenTabPreview(AbsenSample.summaryNoFace) },
        "absen-tab-loading" to { AbsenTabLayout(null) { LoadingSkeleton() } },
        "absen-tab-error" to { AbsenTabLayout(null) { ErrorState("Tidak dapat terhubung ke server. Periksa koneksi internet.", onRetry = {}) } },
        // Riwayat
        "absen-history-content" to { HistoryPreview { HistoryContent(AbsenSample.history, YearMonth.now()) } },
        "absen-history-empty" to { HistoryPreview { HistoryContent(AbsenSample.history.copy(stats = MonthStats(), days = emptyList()), YearMonth.now()) } },
        "absen-history-loading" to { HistoryPreview { LoadingSkeleton() } },
        "absen-history-error" to { HistoryPreview { ErrorState("Gagal memuat riwayat.", onRetry = {}) } },
        // Izin & cuti
        "absen-leaves-content" to { LeavesPreview { LeavesList(AbsenSample.leavePage, onOpen = {}) } },
        "absen-leaves-empty" to { LeavesPreview { LeavesList(LeavePage(emptyList()), onOpen = {}) } },
        "absen-leaves-loading" to { LeavesPreview { LoadingSkeleton() } },
        "absen-leaves-sheet" to { LeavesSheetPreview() },
        "absen-leaves-cancel-dialog" to {
            LeavesPreview { LeavesList(AbsenSample.leavePage, onOpen = {}) }
            CancelLeaveDialog(AbsenSample.leavePending, onConfirm = {}, onDismiss = {})
        },
        // Form izin
        "absen-leaveform-empty" to { LeaveFormPreview() },
        "absen-leaveform-filled" to {
            LeaveFormPreview(type = "REIMBURSE", reason = "Beli konektor RJ45 untuk perbaikan pelanggan di Cluster B.", amount = "150000", attachmentName = "nota-toko.jpg")
        },
        "absen-leaveform-error" to { LeaveFormPreview(reasonError = "Alasan wajib diisi.", error = "Tanggal selesai tidak boleh sebelum tanggal mulai.") },
        "absen-leaveform-sending" to { LeaveFormPreview(reason = "Demam sejak semalam.", sending = true) },
        "absen-leaveform-discard" to {
            LeaveFormPreview(reason = "Demam sejak semalam.")
            DiscardLeaveDialog(onDiscard = {}, onDismiss = {})
        },
        // Kamera wajah (overlay; pratinjau kamera diganti latar tiruan)
        "absen-face-loading" to { FacePanelPreview("Absen masuk") { FaceProgressPanel("Menyiapkan…") } },
        "absen-face-camera-scan" to { FaceCameraPreview(FaceMode.Scan, LivenessUi(LivenessStep.Blink, "Kedipkan mata Anda", faceOk = true)) },
        "absen-face-camera-enroll" to { FaceCameraPreview(FaceMode.Enroll, LivenessUi(LivenessStep.Turn, "Toleh kepala ke kiri atau kanan", faceOk = true)) },
        "absen-face-camera-position" to { FaceCameraPreview(FaceMode.Scan, LivenessUi()) },
        "absen-face-permission" to { FacePanelPreview("Absen masuk") { FacePermissionPanel(onGrant = {}, onOpenSettings = {}) } },
        "absen-face-blocked" to { FacePanelPreview("Absen masuk") { FaceBlockedPanel("Absensi sudah lengkap", "Check-in dan check-out hari ini sudah tercatat.", onClose = {}) } },
        "absen-face-submitting" to { FacePanelPreview("Absen masuk") { FaceProgressPanel("Mengirim absensi…") } },
        "absen-face-success" to { FacePanelPreview("Absen masuk") { FaceSuccessPanel(AbsenSample.checkIn, onClose = {}) } },
        "absen-face-success-enroll" to { FacePanelPreview("Rekam wajah") { FaceSuccessPanel(null, onClose = {}) } },
        "absen-face-failed" to {
            FacePanelPreview("Absen masuk") {
                FaceFailedPanel("Absensi belum tercatat", "Anda berada 420 m dari Kantor Pusat (radius 100 m).", onRetry = {}, onClose = {})
            }
        },
        // HR
        "absen-hr-today" to { HrPreview(0) { HrTodayContent(AbsenSample.hrSummary, onCall = {}) } },
        "absen-hr-today-empty" to { HrPreview(0) { HrTodayContent(HrSummary(LocalDate.now().toString(), TodaySummary(total = 12)), onCall = {}) } },
        "absen-hr-today-loading" to { HrPreview(0) { LoadingSkeleton() } },
        "absen-hr-leaves" to { HrPreview(1) { HrLeavesPreviewBody(AbsenSample.hrLeavePage) } },
        "absen-hr-leaves-empty" to { HrPreview(1) { HrLeavesPreviewBody(LeavePage(emptyList(), canReview = true)) } },
        "absen-hr-leaves-sheet" to { HrLeavesSheetPreview() },
        "absen-hr-leaves-approve-dialog" to {
            HrPreview(1) { HrLeavesPreviewBody(AbsenSample.hrLeavePage) }
            HrDecideDialog(AbsenSample.hrLeavePending, approve = true, notes = "", onNotes = {}, sending = false, onConfirm = {}, onDismiss = {})
        },
        "absen-hr-leaves-reject-dialog" to {
            HrPreview(1) { HrLeavesPreviewBody(AbsenSample.hrLeavePage) }
            HrDecideDialog(AbsenSample.hrLeavePending, approve = false, notes = "Kuota cuti habis.", onNotes = {}, sending = false, onConfirm = {}, onDismiss = {})
        },
        "absen-hr-records" to { HrPreview(2) { HrRecordsLayout(LocalDate.now(), {}, {}) { HrRecordsList(HrRecords(LocalDate.now().toString(), AbsenSample.hrLive)) } } },
        "absen-hr-records-empty" to { HrPreview(2) { HrRecordsLayout(LocalDate.now().minusDays(1), {}, {}) { HrRecordsList(HrRecords(LocalDate.now().toString(), emptyList())) } } },
        "absen-hr-employees" to { HrPreview(3) { HrEmployeesLayout("", {}, {}) { HrEmployeesList(AbsenSample.hrEmployees) } } },
        "absen-hr-employees-empty" to { HrPreview(3) { HrEmployeesLayout("zzz", {}, {}) { HrEmployeesList(HrEmployees(emptyList())) } } },
        "absen-hr-error" to { HrPreview(0) { ErrorState("Gagal memuat ringkasan HR.", onRetry = {}) } },
    )
}

// ── Kerangka preview ────────────────────────────────────────────────────────

@Composable
private fun AbsenTabPreview(s: AbsenSummary) {
    AbsenTabLayout(null) {
        Box(Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
            AbsenContent(s, {}, {}, {}, {}, {}, {})
        }
    }
}

@Composable
private fun HistoryPreview(body: @Composable ColumnScope.() -> Unit) =
    HistoryLayout(YearMonth.now(), onPrev = {}, onNext = {}, onBack = {}, body = body)

@Composable
private fun LeavesPreview(body: @Composable ColumnScope.() -> Unit) {
    val toast = rememberTgToastState()
    LeavesLayout(status = null, onStatus = {}, onBack = {}, onNew = {}, toast = toast, body = body)
}

@Composable
private fun LeavesSheetPreview() {
    LeavesPreview { LeavesList(AbsenSample.leavePage, onOpen = {}) }
    TgSheet(onDismiss = {}) {
        LeaveSheetBody(AbsenSample.leavePending, onOpenAttachment = {}, onCancel = {})
    }
}

@Composable
private fun LeaveFormPreview(
    type: String = "SAKIT",
    reason: String = "",
    amount: String = "",
    attachmentName: String? = null,
    reasonError: String? = null,
    error: String? = null,
    sending: Boolean = false,
) {
    val today = LocalDate.now().toString()
    LeaveFormContent(
        types = AbsenSample.leaveTypes, type = type, onType = {},
        start = today, end = today, target = "", onPickDate = {},
        hours = "", onHours = {}, amount = amount, onAmount = {},
        reason = reason, onReason = {}, reasonError = reasonError,
        notes = "", onNotes = {},
        attachmentName = attachmentName, onPickFile = {}, onRemoveFile = {},
        error = error, sending = sending, onSubmit = {}, onBack = {},
    )
}

@Composable
private fun FacePanelPreview(title: String, panel: @Composable () -> Unit) {
    FaceFlowChrome(title, onClose = {}) {
        Box(Modifier.weight(1f)) { panel() }
    }
}

@Composable
private fun FaceCameraPreview(mode: FaceMode, ui: LivenessUi) {
    val s = if (mode == FaceMode.Scan) AbsenSample.summaryMultiShift else AbsenSample.summaryCheckIn
    FaceFlowChrome(if (mode == FaceMode.Enroll) "Rekam wajah" else "Absen masuk", onClose = {}) {
        Column(Modifier.weight(1f).verticalScroll(rememberScrollState()).padding(horizontal = 16.dp)) {
            FaceCameraFrame {
                // Pengganti pratinjau CameraX.
                Box(Modifier.fillMaxSize().background(Brush.verticalGradient(listOf(Color(0xFF3F3F46), Color(0xFF18181B)))))
                FaceGuideOverlay(ui, cameraError = null)
            }
            FaceCameraControls(
                mode = mode,
                step = ui.step,
                sampleLabel = if (mode == FaceMode.Enroll) "Sampel 2 dari 3" else null,
                summary = s,
                location = AbsenSample.fix, locationError = null, locating = false, onRefreshLocation = {},
                shift = s.shifts.firstOrNull(), onShift = {},
                note = "", onNote = {},
            )
        }
    }
}

@Composable
private fun HrPreview(tab: Int, body: @Composable ColumnScope.() -> Unit) {
    HrTabLayout(hrTabs(HrAccess(leaves = true, leavesEdit = true, employees = true, records = true)), tab, onTab = {}, onBack = null, body = body)
}

@Composable
private fun HrLeavesPreviewBody(page: LeavePage) {
    val toast = rememberTgToastState()
    HrLeavesLayout("PENDING", onStatus = {}, toast = toast) {
        HrLeavesList(page, "PENDING", onOpen = {}, onDecide = { _, _ -> })
    }
}

@Composable
private fun HrLeavesSheetPreview() {
    HrPreview(1) { HrLeavesPreviewBody(AbsenSample.hrLeavePage) }
    TgSheet(onDismiss = {}) {
        HrLeaveSheetBody(AbsenSample.hrLeavePending, onOpenAttachment = {})
    }
}

@Preview(showBackground = true, heightDp = 900)
@Composable
private fun AbsenTabStudioPreview() = StaffTheme(dark = false) { AbsenTabPreview(AbsenSample.summaryCheckOut) }

@Preview(showBackground = true, heightDp = 900)
@Composable
private fun FaceCameraStudioPreview() = StaffTheme(dark = true) { FaceCameraPreview(FaceMode.Scan, LivenessUi(LivenessStep.Blink, "Kedipkan mata Anda", faceOk = true)) }

// ── Data contoh ─────────────────────────────────────────────────────────────

private object AbsenSample {
    private val today = LocalDate.now()
    private fun d(minus: Long) = today.minusDays(minus).toString()

    val office = Office(1, "Kantor Pusat", "Jl. Merdeka 10", -6.2, 106.8, 100)
    val shiftPagi = Shift(1, "Pagi", "REGULAR", "08:00", "17:00", 15)
    val shiftSiang = Shift(2, "Siang", "REGULAR", "13:00", "22:00", 15)
    val employee = Employee(7, "Budi Santoso", "PGT-007", "Teknisi Lapangan", shiftPagi, office, faceEnrolled = true, canSelfEnroll = false)

    fun rec(id: Int, type: String, time: String, date: String, status: String = "PRESENT", name: String? = null) = AttendanceRecord(
        id = id, type = type, typeLabel = if (type == "CHECK_IN") "Absen masuk" else "Absen pulang",
        status = status, statusLabel = when (status) { "LATE" -> "Terlambat"; "EARLY_LEAVE" -> "Pulang cepat"; else -> "Tepat waktu" },
        time = time, date = date, office = "Kantor Pusat", shift = "Pagi", distance = 24.0, confidence = 93.0, name = name,
    )

    val checkIn = rec(101, "CHECK_IN", "07:52", d(0))
    val checkOut = rec(102, "CHECK_OUT", "17:05", d(0))

    private val schedule = ScheduleInfo(
        dayOff = false, source = "default",
        upcoming = (0L..4L).map { i ->
            val date = today.plusDays(i)
            val off = date.dayOfWeek.value == 7
            ScheduleDay(date.toString(), date.dayOfWeek.getDisplayName(java.time.format.TextStyle.FULL, java.util.Locale.forLanguageTag("id-ID")),
                off = off, shift = if (off) null else ScheduleShift(1, "Pagi", "08:00", "17:00"))
        },
    )

    private val recent = listOf(
        rec(99, "CHECK_OUT", "17:12", d(1)), rec(98, "CHECK_IN", "08:21", d(1), "LATE"),
        rec(97, "CHECK_OUT", "16:30", d(2), "EARLY_LEAVE"), rec(96, "CHECK_IN", "07:58", d(2)),
    )

    val summaryCheckIn = AbsenSummary(
        employee = employee, today = Today(nextType = "CHECK_IN"), month = MonthStats(14, 2, 1, 1),
        leaves = LeaveCounts(pending = 1), shifts = listOf(shiftPagi), recent = recent, config = AbsenConfig(), schedule = schedule,
    )
    val summaryCheckOut = summaryCheckIn.copy(today = Today(checkIn = checkIn, nextType = "CHECK_OUT"), leaves = LeaveCounts())
    val summaryComplete = summaryCheckIn.copy(today = Today(checkIn = checkIn, checkOut = checkOut, nextType = null))
    val summaryDayOff = summaryCheckIn.copy(schedule = schedule.copy(dayOff = true, note = "Libur pengganti"))
    val summaryNoFace = summaryCheckIn.copy(employee = employee.copy(faceEnrolled = false, canSelfEnroll = true), schedule = null, recent = emptyList())
    val summaryMultiShift = summaryCheckIn.copy(employee = employee.copy(shift = null), shifts = listOf(shiftPagi, shiftSiang))

    val history = History(
        month = YearMonth.now().toString(), label = "", stats = MonthStats(14, 2, 1, 1),
        days = listOf(
            HistoryDay(d(0), checkIn = checkIn),
            HistoryDay(d(1), rec(98, "CHECK_IN", "08:21", d(1), "LATE"), rec(99, "CHECK_OUT", "17:12", d(1))),
            HistoryDay(d(2), rec(96, "CHECK_IN", "07:58", d(2)), rec(97, "CHECK_OUT", "16:30", d(2), "EARLY_LEAVE")),
            HistoryDay(d(3), rec(94, "CHECK_IN", "07:49", d(3)), rec(95, "CHECK_OUT", "17:01", d(3))),
        ),
    )

    val leaveTypes = listOf(
        "SAKIT" to "Sakit", "TAHUNAN" to "Cuti Tahunan", "DARURAT" to "Darurat", "REIMBURSE" to "Reimburse", "LEMBURAN_JAM" to "Lembur (Jam)",
    ).map { LeaveType(it.first, it.second) }

    val leavePending = Leave(
        id = 31, type = "TAHUNAN", typeLabel = "Cuti Tahunan", status = "PENDING", statusLabel = "Menunggu",
        reason = "Acara keluarga di luar kota.", dateStart = today.plusDays(5).toString(), dateEnd = today.plusDays(7).toString(), totalDays = 3,
        requestedAt = "${d(1)} 09:14:00", hasAttachment = true, employee = LeaveEmployee(7, "Budi Santoso", "PGT-007"),
    )
    private val leaveApproved = Leave(
        id = 30, type = "SAKIT", typeLabel = "Sakit", status = "APPROVED", statusLabel = "Disetujui",
        reason = "Demam dan flu.", dateStart = d(20), dateEnd = d(19), totalDays = 2, requestedAt = "${d(20)} 07:02:00", reviewedBy = "Siti (HR)",
    )
    private val leaveRejected = Leave(
        id = 29, type = "REIMBURSE", typeLabel = "Reimburse", status = "REJECTED", statusLabel = "Ditolak",
        reason = "Bensin operasional ke site.", dateStart = d(25), dateEnd = d(25), requestAmount = 75000.0,
        rejectionReason = "Nota tidak terbaca, unggah ulang.", requestedAt = "${d(25)} 18:40:00", reviewedBy = "Siti (HR)",
    )
    val leavePage = LeavePage(listOf(leavePending, leaveApproved, leaveRejected), total = 3)

    val hrLeavePending = leavePending.copy(id = 41, employee = LeaveEmployee(9, "Rina Wulandari", "PGT-009"))
    val hrLeavePage = LeavePage(
        listOf(hrLeavePending, leavePending.copy(id = 42, type = "SAKIT", typeLabel = "Sakit", totalDays = 1, hasAttachment = false, employee = LeaveEmployee(12, "Agus Pratama", "PGT-012"))),
        canReview = true,
    )

    val hrLive = listOf(
        rec(201, "CHECK_IN", "07:45", d(0), name = "Rina Wulandari"),
        rec(202, "CHECK_IN", "08:19", d(0), "LATE", name = "Agus Pratama"),
        rec(203, "CHECK_IN", "07:58", d(0), name = "Budi Santoso"),
    )
    val hrSummary = HrSummary(
        date = d(0), summary = TodaySummary(total = 12, present = 7, late = 2, onLeave = 1, checkedOut = 0, absent = 2), pendingLeaves = 2,
        notYet = listOf(
            NotYetEmployee(15, "Dewi Lestari", "PGT-015", "Admin", "08123456789", "Pagi", "08:00"),
            NotYetEmployee(16, "Joko Susilo", "PGT-016", "Teknisi", null, "Pagi", "08:00"),
        ),
        live = hrLive,
    )
    val hrEmployees = HrEmployees(
        listOf(
            HrEmployee(9, "Rina Wulandari", "PGT-009", "Finance", shift = "Pagi", faceEnrolled = true, checkIn = "07:45", checkInStatus = "PRESENT", checkOut = "17:02"),
            HrEmployee(12, "Agus Pratama", "PGT-012", "Teknisi", shift = "Pagi", faceEnrolled = true, checkIn = "08:19", checkInStatus = "LATE"),
            HrEmployee(16, "Joko Susilo", "PGT-016", "Teknisi", shift = "Pagi", faceEnrolled = false),
        ),
    )

    val fix = LocationFix(-6.2002, 106.8001, 12f, System.currentTimeMillis(), mocked = false)
}

package id.pgt.staff.ui.screens.absen

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.KeyboardArrowLeft
import androidx.compose.material.icons.automirrored.outlined.KeyboardArrowRight
import androidx.compose.material.icons.automirrored.outlined.Login
import androidx.compose.material.icons.automirrored.outlined.Logout
import androidx.compose.material.icons.automirrored.outlined.ReceiptLong
import androidx.compose.material.icons.outlined.CalendarMonth
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.EditCalendar
import androidx.compose.material.icons.outlined.EventNote
import androidx.compose.material.icons.outlined.Face
import androidx.compose.material.icons.outlined.HourglassTop
import androidx.compose.material.icons.outlined.Place
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material.icons.outlined.WbSunny
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.navigation.NavHostController
import id.pgt.staff.Routes
import id.pgt.staff.data.AbsenSummary
import id.pgt.staff.data.AttendanceRecord
import id.pgt.staff.deps
import id.pgt.staff.ui.components.Banner
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.RefreshOnResume
import id.pgt.staff.ui.components.ResourceContent
import id.pgt.staff.ui.components.StatusBadge
import id.pgt.staff.ui.components.TabHeader
import id.pgt.staff.ui.components.Tone
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.components.statusSpec
import id.pgt.staff.ui.components.tint
import id.pgt.staff.ui.ds.TgBadge
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgCardVariant
import id.pgt.staff.ui.ds.TgShapes
import id.pgt.staff.ui.ds.motion.TgAnimatedCounter
import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.pressDepth
import id.pgt.staff.ui.ds.motion.rememberTgHaptics
import id.pgt.staff.ui.ds.motion.tilt3d
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgIconTile
import id.pgt.staff.ui.ds.TgListItem
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSectionHeader
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgYGroup
import id.pgt.staff.ui.screens.hris.ScheduleCard

@Composable
fun AbsenTab(nav: NavHostController, onBack: (() -> Unit)? = null) {
    val d = deps()
    val vm = rememberResource("absen-summary") { d.api.absenSummary() }
    RefreshOnResume(vm)
    // Panaskan mesin wajah sejak tab dibuka agar kamera langsung siap.
    androidx.compose.runtime.LaunchedEffect(Unit) { d.face }

    AbsenTabLayout(onBack) {
        ResourceContent(vm, scrollable = true) { s ->
            AbsenContent(
                s,
                onScan = { nav.navigate(Routes.SCAN) },
                onEnroll = { nav.navigate(Routes.ENROLL) },
                onHistory = { nav.navigate(Routes.HISTORY) },
                onLeaves = { nav.navigate(Routes.LEAVES) },
                onCorrections = { nav.navigate(Routes.CORRECTIONS) },
                onReimbursements = { nav.navigate(Routes.REIMBURSEMENTS) },
            )
        }
    }
}

/** Kerangka tab Absensi (header + isi) — dipakai layar asli & preview. */
@Composable
fun AbsenTabLayout(onBack: (() -> Unit)?, body: @Composable ColumnScope.() -> Unit) {
    Column(Modifier.fillMaxSize().background(TgTheme.colors.page)) {
        if (onBack != null) id.pgt.staff.ui.components.BackTopBar("Absensi", onBack, subtitle = Fmt.todayLong())
        else TabHeader("Absensi", Fmt.todayLong())
        body()
    }
}

/** Isi tab Absensi (stateless, tanpa jaringan). */
@Composable
fun AbsenContent(
    s: AbsenSummary,
    onScan: () -> Unit,
    onEnroll: () -> Unit,
    onHistory: () -> Unit,
    onLeaves: () -> Unit,
    onCorrections: () -> Unit,
    onReimbursements: () -> Unit,
) {
    Column(
        Modifier.fillMaxWidth().padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
        verticalArrangement = Arrangement.spacedBy(TgSpace.cardGap),
    ) {
        TodayAttendanceCard(s, onScan = onScan, onEnroll = onEnroll, onDetail = null)

        StatsCard(
            modifier = Modifier.enter3d(1),
            title = "Bulan ini",
            stats = listOf(
                Stat("${s.month.present}", "Hadir", Tone.Success),
                Stat("${s.month.late}", "Terlambat", Tone.Warning),
                Stat("${s.month.early}", "Pulang cepat", Tone.Orange),
                Stat("${s.month.leave}", "Hari izin", Tone.Info),
            ),
        )

        Column(Modifier.enter3d(2)) {
            TgSectionHeader("Layanan")
            TgYGroup {
                item {
                    TgListItem(
                        "Riwayat absensi", subtitle = "Check-in & check-out per hari",
                        leading = { TgIconTile(Icons.Outlined.CalendarMonth, theme = TgTint.Blue) }, chevron = true,
                        onClick = onHistory,
                    )
                }
                item {
                    TgListItem(
                        "Izin & cuti",
                        subtitle = if (s.leaves.pending > 0) "${s.leaves.pending} pengajuan menunggu persetujuan" else "Ajukan sakit, cuti, lembur",
                        leading = { TgIconTile(Icons.Outlined.EventNote, theme = if (s.leaves.pending > 0) TgTint.Yellow else TgTint.Purple) },
                        trailing = if (s.leaves.pending > 0) ({ TgBadge("${s.leaves.pending}", theme = TgTint.Yellow) }) else null,
                        chevron = true,
                        onClick = onLeaves,
                    )
                }
                // Server lama (tanpa HRIS) tidak mengirim `schedule` → menu HRIS disembunyikan.
                if (s.schedule != null) {
                    item {
                        TgListItem(
                            "Koreksi absensi", subtitle = "Lupa absen atau jam absen salah",
                            leading = { TgIconTile(Icons.Outlined.EditCalendar, theme = TgTint.Teal) }, chevron = true,
                            onClick = onCorrections,
                        )
                    }
                    item {
                        TgListItem(
                            "Reimbursement", subtitle = "Penggantian biaya kerja dengan foto nota",
                            leading = { TgIconTile(Icons.AutoMirrored.Outlined.ReceiptLong, theme = TgTint.Orange) }, chevron = true,
                            onClick = onReimbursements,
                        )
                    }
                }
                item {
                    TgListItem(
                        "Data wajah",
                        subtitle = when {
                            s.employee.faceEnrolled -> "Sudah direkam. Rekam ulang lewat admin HR."
                            s.employee.canSelfEnroll -> "Belum direkam — rekam sekarang"
                            else -> "Belum direkam — hubungi admin HR"
                        },
                        leading = { TgIconTile(Icons.Outlined.Face, theme = if (s.employee.faceEnrolled) TgTint.Green else TgTint.Yellow) },
                        trailing = {
                            if (s.employee.faceEnrolled) TgBadge("Aktif", theme = TgTint.Green, icon = Icons.Outlined.CheckCircle)
                            else TgBadge("Belum", theme = TgTint.Yellow)
                        },
                        chevron = s.employee.canSelfEnroll,
                        onClick = if (s.employee.canSelfEnroll) onEnroll else null,
                    )
                }
            }
        }

        s.schedule?.let { ScheduleCard(it.upcoming) }

        if (s.recent.isNotEmpty()) {
            Column(Modifier.enter3d(3)) {
                TgSectionHeader("Aktivitas terakhir")
                TgYGroup {
                    s.recent.forEach { r -> item { RecordRow(r, showDate = true) } }
                }
            }
        }
    }
}

/** Kartu status absensi hari ini (hero) + tombol aksi berikutnya. */
@Composable
fun TodayAttendanceCard(s: AbsenSummary, onScan: () -> Unit, onEnroll: () -> Unit, onDetail: (() -> Unit)?) {
    val c = TgTheme.colors
    val dayOff = s.schedule?.dayOff == true
    val status: Pair<String, TgTint> = when {
        s.today.nextType == null -> "Selesai" to TgTint.Green
        s.today.nextType == "CHECK_OUT" -> "Sedang bekerja" to TgTint.Blue
        dayOff -> "Libur" to TgTint.Purple
        else -> "Belum masuk" to TgTint.Gray
    }
    // Momen hero: masuk 3D sekali + miring mengikuti jari (±8°, mati saat reduce motion).
    TgCard(
        modifier = Modifier.enter3d(0).tilt3d(maxDegrees = 8f, shape = TgShapes.card),
        onClick = onDetail, variant = TgCardVariant.Elevated,
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Eyebrow("Hari ini", Modifier.weight(1f).semantics { heading() })
            TgBadge(status.first, theme = status.second, icon = if (status.second == TgTint.Green) Icons.Outlined.CheckCircle else null)
        }
        Spacer(Modifier.height(TgSpace.s2))
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                // Jam utama: jam pulang/masuk terakhir bila sudah, selain itu placeholder.
                val main = s.today.checkOut?.time ?: s.today.checkIn?.time
                Text(
                    main?.take(5) ?: "--:--",
                    style = displayNumberStyle(),
                    color = if (main == null) c.color(9) else c.color,
                    maxLines = 1,
                )
                // Shift hari ini dari jadwal (server mengirim satu shift bila sudah dijadwalkan).
                val shift = s.shifts.singleOrNull() ?: s.employee.shift
                Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(top = TgSpace.s1)) {
                    Icon(if (dayOff) Icons.Outlined.WbSunny else Icons.Outlined.Schedule, contentDescription = null, tint = c.colorMuted, modifier = Modifier.size(16.dp))
                    Spacer(Modifier.width(TgSpace.s1_5))
                    Text(
                        when {
                            dayOff -> "Jadwal hari ini: LIBUR"
                            else -> shift?.let { "${it.name} · ${it.startTime.take(5)}–${it.endTime.take(5)}" } ?: "Pilih shift saat absen"
                        },
                        style = TgTheme.type.body(3), color = c.colorMuted, maxLines = 1, overflow = TextOverflow.Ellipsis,
                    )
                }
                s.employee.office?.let {
                    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(top = TgSpace.s1)) {
                        Icon(Icons.Outlined.Place, contentDescription = null, tint = c.colorMuted, modifier = Modifier.size(16.dp))
                        Spacer(Modifier.width(TgSpace.s1_5))
                        Text("${it.name} · ${it.radius} m", style = TgTheme.type.body(3), color = c.colorMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    }
                }
            }
            Spacer(Modifier.width(TgSpace.s3))
            WorkRingBlock(s, status.second)
        }
        Spacer(Modifier.height(TgSpace.s3_5))
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
            TimeSlot("Masuk", s.today.checkIn, Icons.AutoMirrored.Outlined.Login, Modifier.weight(1f))
            TimeSlot("Pulang", s.today.checkOut, Icons.AutoMirrored.Outlined.Logout, Modifier.weight(1f))
        }
        Spacer(Modifier.height(TgSpace.s3_5))
        when {
            !s.employee.faceEnrolled && s.employee.canSelfEnroll ->
                BigAction("Rekam wajah dulu", onEnroll, Icons.Outlined.Face)
            !s.employee.faceEnrolled ->
                Banner("Wajah Anda belum direkam. Minta admin HR merekam wajah Anda sebelum absen.", Tone.Warning)
            dayOff && s.today.nextType == "CHECK_IN" ->
                Banner("Hari ini jadwal Anda libur${s.schedule?.note?.let { " ($it)" } ?: ""}. Hubungi HR / koordinator bila tetap harus bekerja.", Tone.Info)
            s.today.nextType == "CHECK_IN" -> BigAction("Absen masuk", onScan, Icons.AutoMirrored.Outlined.Login)
            s.today.nextType == "CHECK_OUT" -> BigAction("Absen pulang", onScan, Icons.AutoMirrored.Outlined.Logout)
            else -> Banner("Absensi hari ini sudah lengkap.", Tone.Success)
        }
    }
}

/** Cincin progres jam kerja hari ini (jam bekerja dibanding durasi shift). */
@Composable
private fun WorkRingBlock(s: AbsenSummary, tint: TgTint) {
    val c = TgTheme.colors
    val p = workProgress(s)
    val started = s.today.checkIn != null
    ProgressRing(
        ratio = p.ratio,
        color = c.tint(if (tint == TgTint.Gray || tint == TgTint.Purple) TgTint.Blue else tint).palette[8],
        size = 96.dp,
        modifier = Modifier.clearAndSetSemantics {
            contentDescription = if (started) "Sudah bekerja ${durationLabel(p.workedMinutes)} dari ${durationLabel(p.targetMinutes)}"
            else "Target kerja ${durationLabel(p.targetMinutes)}"
        },
    ) {
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
            Text(
                if (started) durationLabel(p.workedMinutes) else "${(p.ratio * 100).toInt()}%",
                style = TgTheme.type.heading(4).merge(TgTheme.type.tabular), color = c.color, maxLines = 1,
            )
            Text("dari ${durationLabel(p.targetMinutes)}", style = TgTheme.type.body(1), color = c.colorMuted, maxLines = 1)
        }
    }
}

@Composable
private fun BigAction(text: String, onClick: () -> Unit, icon: androidx.compose.ui.graphics.vector.ImageVector) {
    // Tombol absen: "step & press" lebih dalam (bayangan turun + skala) + haptik saat ditekan.
    val haptics = rememberTgHaptics()
    TgButton(
        text, { haptics.longPress(); onClick() },
        Modifier.fillMaxWidth().pressDepth(shape = RoundedCornerShape(TgControlSize.S6.radius), restElevation = 4.dp, pressedScale = 0.96f),
        theme = TgTint.Blue, solid = true, size = TgControlSize.S6, iconLeft = icon,
    )
}

@Composable
private fun TimeSlot(label: String, r: AttendanceRecord?, icon: androidx.compose.ui.graphics.vector.ImageVector, modifier: Modifier) {
    val c = TgTheme.colors
    val shape = RoundedCornerShape(TgRadius.r5)
    Column(
        modifier.background(c.color(2), shape)
            .border(1.dp, c.borderColor, shape)
            .padding(TgSpace.s3)
            .clearAndSetSemantics {
                contentDescription = "$label ${r?.let { "pukul ${it.time}, ${it.statusLabel}" } ?: "belum"}"
            },
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(icon, contentDescription = null, tint = c.colorMuted, modifier = Modifier.size(16.dp))
            Spacer(Modifier.width(TgSpace.s1_5))
            Text(label, style = TgTheme.type.label(2), color = c.colorMuted)
        }
        Spacer(Modifier.height(TgSpace.s1))
        Text(
            r?.time?.take(5) ?: "--:--", style = TgTheme.type.heading(7).merge(TgTheme.type.tabular),
            color = if (r == null) c.color(9) else c.color,
        )
        Spacer(Modifier.height(TgSpace.s1_5))
        if (r != null) StatusBadge(r.statusLabel, r.status)
        else TgBadge("Belum", theme = TgTint.Gray, icon = Icons.Outlined.HourglassTop)
    }
}

/** Satu angka statistik. */
class Stat(val value: String, val label: String, val tone: Tone? = null)

/** Kartu statistik: judul + sel angka dipisah garis vertikal. */
@Composable
fun StatsCard(
    stats: List<Stat>,
    title: String? = null,
    footer: String? = null,
    modifier: Modifier = Modifier,
    extra: (@Composable ColumnScope.() -> Unit)? = null,
) {
    val c = TgTheme.colors
    TgCard(modifier) {
        if (title != null) {
            Text(title, style = TgTheme.type.heading(5), color = c.color, modifier = Modifier.semantics { heading() })
            Spacer(Modifier.height(TgSpace.s3_5))
        }
        Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min)) {
            stats.forEachIndexed { i, st ->
                if (i > 0) TgSeparator(Modifier.fillMaxHeight().padding(vertical = TgSpace.s1), vertical = true)
                Column(
                    Modifier.weight(1f).padding(horizontal = TgSpace.s1_5)
                        .clearAndSetSemantics { contentDescription = "${st.label}: ${st.value}" },
                    horizontalAlignment = Alignment.CenterHorizontally,
                ) {
                    val col = st.tone?.let { c.tint(it.tint()).surface1.color } ?: c.color
                    val n = st.value.toIntOrNull()
                    // Angka bergulir sekali (statis saat reduce motion); nilai non-angka tampil apa adanya.
                    if (n != null) TgAnimatedCounter(n, style = TgTheme.type.stat(8), color = col)
                    else Text(st.value, style = TgTheme.type.stat(8), color = col)
                    Spacer(Modifier.height(TgSpace.s1))
                    Text(st.label, style = TgTheme.type.label(1), color = c.colorMuted, textAlign = TextAlign.Center, maxLines = 2)
                }
            }
        }
        extra?.invoke(this)
        if (footer != null) {
            Spacer(Modifier.height(TgSpace.s3))
            Text(footer, style = TgTheme.type.body(3), color = c.colorMuted)
        }
    }
}

/** Navigasi ‹ label › (bulan / tanggal). */
@Composable
fun PeriodNavigator(label: String, prevLabel: String, nextLabel: String, onPrev: () -> Unit, onNext: () -> Unit, nextEnabled: Boolean) {
    Row(
        Modifier.fillMaxWidth().padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s2),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        TgIconButton(Icons.AutoMirrored.Outlined.KeyboardArrowLeft, prevLabel, onPrev, variant = id.pgt.staff.ui.ds.TgButtonVariant.Outlined)
        Text(
            label, style = TgTheme.type.heading(5), color = TgTheme.colors.color, textAlign = TextAlign.Center,
            modifier = Modifier.weight(1f).semantics { heading() },
        )
        TgIconButton(Icons.AutoMirrored.Outlined.KeyboardArrowRight, nextLabel, onNext, variant = id.pgt.staff.ui.ds.TgButtonVariant.Outlined, enabled = nextEnabled)
    }
}

@Composable
fun RecordRow(r: AttendanceRecord, showDate: Boolean = false, showName: Boolean = false) {
    val checkIn = r.type == "CHECK_IN"
    TgListItem(
        title = if (showName) (r.name ?: "-") else r.typeLabel,
        subtitle = listOfNotNull(
            if (showName) r.typeLabel else null,
            if (showDate) Fmt.dayShort(r.date) else null,
            r.office,
            "${r.distance.toInt()} m",
        ).joinToString(" · "),
        leading = {
            TgIconTile(
                if (checkIn) Icons.AutoMirrored.Outlined.Login else Icons.AutoMirrored.Outlined.Logout,
                theme = if (checkIn) TgTint.Blue else TgTint.Gray, size = 36.dp,
            )
        },
        trailing = {
            Column(horizontalAlignment = Alignment.End) {
                Text(r.time, style = TgTheme.type.label(4).merge(TgTheme.type.tabular), color = TgTheme.colors.color)
                Spacer(Modifier.height(TgSpace.s1))
                TgBadge(r.statusLabel, theme = statusSpec(r.status).tone.tint())
            }
        },
    )
}

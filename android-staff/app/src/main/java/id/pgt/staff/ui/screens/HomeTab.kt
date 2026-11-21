package id.pgt.staff.ui.screens

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.ui.graphics.Brush
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.ArrowForward
import androidx.compose.material.icons.outlined.ConfirmationNumber
import androidx.compose.material.icons.outlined.EventNote
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.TaskAlt
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Text
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.navigation.NavHostController
import id.pgt.staff.Routes
import id.pgt.staff.data.AbsenSummary
import id.pgt.staff.data.HrSummary
import id.pgt.staff.data.PayslipSummary
import id.pgt.staff.data.StaffUser
import id.pgt.staff.data.TeknisiDashboard
import id.pgt.staff.deps
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.RefreshOnResume
import id.pgt.staff.ui.components.UiState
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.ds.TgAvatar
import id.pgt.staff.ui.ds.TgBadge
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgIconTile
import id.pgt.staff.ui.ds.TgListItem
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgShapes
import id.pgt.staff.ui.ds.motion.TgAnimatedCounter
import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.tilt3d
import id.pgt.staff.ui.ds.TgSkeleton
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgYGroup
import id.pgt.staff.ui.screens.absen.TodayAttendanceCard
import id.pgt.staff.ui.screens.teknisi.TicketRow

@Composable
fun HomeTab(nav: NavHostController, openTab: (Tab) -> Unit) {
    val d = deps()
    val f = d.me.features
    val absen = if (f.absensi) rememberResource("home-absen") { d.api.absenSummary() } else null
    val tek = if (f.teknisi) rememberResource("home-teknisi") { d.api.teknisiDashboard() } else null
    val hr = if (f.hr) rememberResource("home-hr") { d.api.hrSummary() } else null
    // Null = server belum punya modul HRIS (notifikasi) → baris disembunyikan.
    val notif = rememberResource("home-notif") { runCatching { d.api.notifications().unread }.getOrNull() }
    val pending = if (f.approval) rememberResource("home-approvals") { runCatching { d.api.approvals() }.getOrNull() } else null
    // Slip gaji terakhir (APPROVED/PAID); gagal/belum ada → kartu disembunyikan.
    val pay = if (f.payslip) rememberResource("home-payslip") {
        runCatching { d.api.payslips().data.firstOrNull { it.status?.uppercase() in setOf("PAID", "APPROVED") } }.getOrNull()
    } else null
    RefreshOnResume(absen, tek, hr, notif, pending, pay)
    val latestPay = (pay?.state?.collectAsStateWithLifecycle()?.value as? UiState.Content)?.data

    val notifState by notif.state.collectAsStateWithLifecycle()
    val unread = (notifState as? UiState.Content)?.data
    val waiting = (pending?.state?.collectAsStateWithLifecycle()?.value as? UiState.Content)?.data
    val absenState = absen?.state?.collectAsStateWithLifecycle()?.value
    val hrState = hr?.state?.collectAsStateWithLifecycle()?.value
    val tekState = tek?.state?.collectAsStateWithLifecycle()?.value

    HomeContent(
        user = d.me.user,
        unread = unread,
        waiting = waiting?.let { it.corrections.size + it.reimbursements.size },
        absen = absenState, hr = hrState, tek = tekState,
        onRefresh = { absen?.load(); tek?.load(); hr?.load(); notif.load(); pending?.load(); pay?.load() },
        onRetryAbsen = { absen?.load() }, onRetryHr = { hr?.load() }, onRetryTek = { tek?.load() },
        onApprovals = { nav.navigate(Routes.APPROVALS) },
        onNotifications = { nav.navigate(Routes.NOTIFICATIONS) },
        onScan = { nav.navigate(Routes.SCAN) },
        onEnroll = { nav.navigate(Routes.ENROLL) },
        onAbsenDetail = { openTab(Tab.Absen) },
        onHr = { openTab(Tab.Hr) },
        onTeknisi = { openTab(Tab.Teknisi) },
        onTicket = { id -> nav.navigate(Routes.ticket(id)) },
        payslip = latestPay,
        onPayslip = { id -> nav.navigate(Routes.payslip(id)) },
    )
}

/**
 * Beranda stateless (dipakai layar asli & preview). Kartu null = fitur tidak dimiliki akun;
 * [unread]/[waiting] null = baris disembunyikan.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun HomeContent(
    user: StaffUser,
    unread: Int?,
    waiting: Int?,
    absen: UiState<AbsenSummary>?,
    hr: UiState<HrSummary>?,
    tek: UiState<TeknisiDashboard>?,
    onRefresh: () -> Unit,
    onRetryAbsen: () -> Unit,
    onRetryHr: () -> Unit,
    onRetryTek: () -> Unit,
    onApprovals: () -> Unit,
    onNotifications: () -> Unit,
    onScan: () -> Unit,
    onEnroll: () -> Unit,
    onAbsenDetail: () -> Unit,
    onHr: () -> Unit,
    onTeknisi: () -> Unit,
    onTicket: (Int) -> Unit,
    /** Slip gaji terakhir (null = fitur tidak dimiliki / belum ada slip → kartu disembunyikan). */
    payslip: PayslipSummary? = null,
    onPayslip: (Int) -> Unit = {},
) {
    val c = TgTheme.colors
    PullToRefreshBox(
        isRefreshing = false,
        onRefresh = onRefresh,
        modifier = Modifier.fillMaxSize().background(c.page),
    ) {
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState())
                .padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
            verticalArrangement = Arrangement.spacedBy(TgSpace.cardGap),
        ) {
            // Header sapaan besar: eyebrow tanggal → sapaan → peran.
            Row(Modifier.padding(top = TgSpace.s3, bottom = TgSpace.s2).enter3d(0), verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text(
                        Fmt.todayLong().uppercase(), style = TgTheme.type.label(1).copy(letterSpacing = 1.2.sp),
                        color = c.colorMuted, maxLines = 1,
                    )
                    Spacer(Modifier.height(TgSpace.s1_5))
                    Text(
                        "${Fmt.greeting()},\n${user.name.substringBefore(' ')}",
                        style = TgTheme.type.displaySmall, color = c.color, maxLines = 2,
                        modifier = Modifier.semantics { heading() },
                    )
                    val role = listOfNotNull(user.title, user.employeeCode).joinToString(" · ").ifBlank { user.roles.joinToString(", ") }
                    if (role.isNotBlank()) {
                        Spacer(Modifier.height(TgSpace.s1_5))
                        Text(role, style = TgTheme.type.body(3), color = c.colorMuted, maxLines = 1)
                    }
                }
                Spacer(Modifier.width(TgSpace.s3))
                // Avatar dengan cincin gradien brand.
                Box(
                    Modifier.size(64.dp).border(2.dp, Brush.sweepGradient(listOf(c.tint(TgTint.Blue).c(9), c.tint(TgTint.Purple).c(9), c.tint(TgTint.Teal).c(9), c.tint(TgTint.Blue).c(9))), CircleShape),
                    contentAlignment = Alignment.Center,
                ) { StaffAvatar(user.name, user.avatar, size = 54.dp) }
            }

            // Hero: absensi hari ini (aksi harian utama).
            if (absen != null) {
                // Momen layar: kartu hero miring 3D mengikuti jari (±8°), kembali datar saat dilepas.
                Box(Modifier.enter3d(1).tilt3d(maxDegrees = 8f, shape = TgShapes.card)) {
                    StateCard(absen, "Absensi hari ini", onRetryAbsen) { s ->
                        TodayAttendanceCard(s, onScan = onScan, onEnroll = onEnroll, onDetail = onAbsenDetail)
                    }
                }
            }

            if (unread != null || waiting != null) {
                HomeSection("Perlu perhatian")
                TgYGroup {
                    if (waiting != null) item {
                        TgListItem(
                            "Persetujuan",
                            subtitle = if (waiting > 0) "$waiting pengajuan menunggu keputusan Anda" else "Tidak ada pengajuan menunggu",
                            leading = { TgIconTile(Icons.Outlined.TaskAlt, theme = if (waiting > 0) TgTint.Yellow else TgTint.Green) },
                            trailing = if (waiting > 0) ({ TgBadge("$waiting", theme = TgTint.Yellow) }) else null,
                            chevron = true,
                            onClick = onApprovals,
                        )
                    }
                    if (unread != null) item {
                        TgListItem(
                            "Notifikasi",
                            subtitle = if (unread > 0) "$unread belum dibaca" else "Semua sudah dibaca",
                            leading = { TgIconTile(Icons.Outlined.Notifications, theme = if (unread > 0) TgTint.Blue else TgTint.Gray) },
                            trailing = if (unread > 0) ({ TgBadge("$unread", theme = TgTint.Blue, solid = true) }) else null,
                            chevron = true,
                            onClick = onNotifications,
                        )
                    }
                }
            }

            if (payslip != null) {
                HomeSection("Gaji")
                TgYGroup {
                    item {
                        TgListItem(
                            "Gaji terakhir: " + (payslip.netDisplay ?: Fmt.money(payslip.net)),
                            subtitle = listOfNotNull(payslip.periodLabel ?: payslip.period, payslip.statusLabel).joinToString(" · "),
                            leading = { TgIconTile(Icons.Outlined.Payments, theme = if (payslip.status.equals("PAID", true)) TgTint.Green else TgTint.Blue) },
                            chevron = true,
                            onClick = { onPayslip(payslip.id) },
                        )
                    }
                }
            }

            if (hr != null) {
                HomeSection("Tim")
                StateCard(hr, "Kehadiran tim", onRetryHr) { h ->
                    TgCard(onClick = onHr, onClickLabel = "Buka HR", radius = TgRadius.r6) {
                        CardTitle("Kehadiran hari ini", "${h.summary.total} karyawan wajib absen")
                        Spacer(Modifier.height(TgSpace.s4))
                        Row(Modifier.fillMaxWidth()) {
                            HomeStat(h.summary.present, "Hadir", Modifier.weight(1f), TgTint.Green)
                            HomeStat(h.summary.late, "Terlambat", Modifier.weight(1f), TgTint.Yellow)
                            HomeStat(h.summary.onLeave, "Izin", Modifier.weight(1f), TgTint.Blue)
                            HomeStat(h.summary.absent, "Belum", Modifier.weight(1f), TgTint.Red)
                        }
                        if (h.pendingLeaves > 0) {
                            Spacer(Modifier.height(TgSpace.s3))
                            TgSeparator()
                            TgListItem(
                                title = "${h.pendingLeaves} pengajuan izin menunggu",
                                subtitle = "Tinjau di tab HR",
                                leading = { TgIconTile(Icons.Outlined.EventNote, theme = TgTint.Yellow, size = 36.dp) },
                                chevron = true,
                                modifier = Modifier.padding(top = TgSpace.s1_5),
                            )
                        }
                    }
                }
            }

            if (tek != null) {
                HomeSection("Pekerjaan")
                StateCard(tek, "Pekerjaan", onRetryTek) { t ->
                    TgCard(padding = PaddingValues(0.dp), radius = TgRadius.r6) {
                        Column(Modifier.padding(TgSpace.s4)) {
                            CardTitle("Pekerjaan saya", null)
                            Spacer(Modifier.height(TgSpace.s4))
                            Row(Modifier.fillMaxWidth()) {
                                HomeStat(t.stats.openTickets, "Tiket aktif", Modifier.weight(1f), TgTint.Blue)
                                HomeStat(t.stats.closedTickets, "Selesai", Modifier.weight(1f), TgTint.Green)
                                HomeStat(t.stats.totalPoints, "Poin", Modifier.weight(1f))
                            }
                        }
                        TgSeparator()
                        if (t.recentTickets.isNotEmpty()) {
                            t.recentTickets.take(3).forEachIndexed { i, ticket ->
                                if (i > 0) TgSeparator()
                                Box(Modifier.enter3d(i, key = ticket.id)) { TicketRow(ticket) { onTicket(ticket.id) } }
                            }
                        } else {
                            TgListItem("Tidak ada tiket aktif", leading = { TgIconTile(Icons.Outlined.ConfirmationNumber, theme = TgTint.Gray, size = 36.dp) })
                        }
                        TgSeparator()
                        TgButton(
                            "Lihat semua pekerjaan", onTeknisi,
                            Modifier.fillMaxWidth().padding(TgSpace.s1_5),
                            variant = TgButtonVariant.Chromeless, iconRight = Icons.AutoMirrored.Outlined.ArrowForward,
                        )
                    }
                }
            }
            Spacer(Modifier.height(TgSpace.s2))
        }
    }
}

/** Judul seksi beranda: jarak atas lebih lega agar blok terpisah jelas. */
@Composable
private fun HomeSection(title: String) {
    Text(
        title, style = TgTheme.type.h5, color = TgTheme.colors.color,
        modifier = Modifier.padding(top = TgSpace.s2).semantics { heading() },
    )
}

/** Angka statistik besar (tabular) berwarna tone + label muted. Angka bergulir sekali saat tampil (statis saat reduce motion). */
@Composable
private fun HomeStat(value: Int, label: String, modifier: Modifier = Modifier, tint: TgTint? = null) {
    val c = TgTheme.colors
    Column(modifier.semantics(mergeDescendants = true) {}) {
        TgAnimatedCounter(value, style = TgTheme.type.stat(8), color = tint?.let { c.tint(it).surface1.color } ?: c.color)
        Text(label, style = TgTheme.type.body(2), color = c.colorMuted, maxLines = 1)
    }
}

@Composable
private fun CardTitle(title: String, subtitle: String?) {
    val c = TgTheme.colors
    Text(title, style = TgTheme.type.h6, color = c.color, modifier = Modifier.semantics { heading() })
    if (subtitle != null) Text(subtitle, style = TgTheme.type.body(3), color = c.colorMuted)
}

/** Sama dengan `ResourceCard`, tetapi menerima state langsung (bisa dipreview). */
@Composable
internal fun <T> StateCard(state: UiState<T>, title: String, onRetry: () -> Unit, content: @Composable (T) -> Unit) {
    when (state) {
        UiState.Loading -> TgCard {
            TgSkeleton(Modifier.fillMaxWidth(0.4f), 18.dp)
            Spacer(Modifier.height(TgSpace.s3))
            TgSkeleton(Modifier.fillMaxWidth(), 40.dp)
        }
        is UiState.Error -> TgCard {
            Text(title, style = TgTheme.type.h6, color = TgTheme.colors.color)
            Spacer(Modifier.height(TgSpace.s1_5))
            Text(state.message, style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted)
            Spacer(Modifier.height(TgSpace.s3))
            TgButton("Coba lagi", onRetry, variant = TgButtonVariant.Outlined, size = TgControlSize.S3)
        }
        is UiState.Content -> content(state.data)
    }
}

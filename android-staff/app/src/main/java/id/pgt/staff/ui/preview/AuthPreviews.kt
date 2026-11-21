package id.pgt.staff.ui.preview

import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import id.pgt.staff.ui.ds.TgTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import id.pgt.staff.data.AbsenSummary
import id.pgt.staff.data.AttendanceRecord
import id.pgt.staff.data.Employee
import id.pgt.staff.data.HrSummary
import id.pgt.staff.data.LeaveCounts
import id.pgt.staff.data.MenuItem
import id.pgt.staff.data.MenuSection
import id.pgt.staff.data.MonthStats
import id.pgt.staff.data.Office
import id.pgt.staff.data.PointEntry
import id.pgt.staff.data.Shift
import id.pgt.staff.data.StaffUser
import id.pgt.staff.data.TeknisiDashboard
import id.pgt.staff.data.TeknisiProfile
import id.pgt.staff.data.TeknisiStats
import id.pgt.staff.data.TicketSummary
import id.pgt.staff.data.Today
import id.pgt.staff.data.TodaySummary
import id.pgt.staff.data.WebMenu
import id.pgt.staff.ui.components.UiState
import id.pgt.staff.ui.screens.AccountContent
import id.pgt.staff.ui.screens.HomeContent
import id.pgt.staff.ui.screens.LoginContent
import id.pgt.staff.ui.screens.LogoutConfirmDialog
import id.pgt.staff.ui.screens.MainScaffold
import id.pgt.staff.ui.screens.Tab
import id.pgt.staff.ui.screens.account.ChangePasswordContent
import id.pgt.staff.ui.screens.account.PasswordChangedDialog
import id.pgt.staff.ui.screens.menu.MenuContent
import id.pgt.staff.ui.screens.web.WebChrome
import id.pgt.staff.update.AppVersion
import id.pgt.staff.update.UpdateDialogContent
import id.pgt.staff.update.UpdateState

/** Data contoh area auth (tanpa jaringan). */
private object AuthSample {
    val user = StaffUser(
        id = 1, name = "Rina Kartika Sari", username = "rina.ks", email = "rina@skynet.net.id",
        phone = "0812-3456-7890", roles = listOf("teknisi", "karyawan"),
        employeeCode = "EMP-0042", title = "Teknisi Lapangan",
    )
    val userMinimal = StaffUser(id = 2, name = "Budi", roles = listOf("admin"))

    private val shift = Shift(1, "Pagi", startTime = "08:00", endTime = "17:00")
    private val office = Office(1, "Kantor Pusat Skynet", latitude = -6.2, longitude = 106.8, radius = 150)
    private val checkIn = AttendanceRecord(
        id = 10, type = "CHECK_IN", typeLabel = "Masuk", status = "ON_TIME", statusLabel = "Tepat waktu",
        time = "07:52", date = "2026-11-14",
    )
    val absen = AbsenSummary(
        employee = Employee(1, "Rina Kartika Sari", "EMP-0042", "Teknisi Lapangan", shift, office, faceEnrolled = true),
        today = Today(checkIn = checkIn, nextType = "CHECK_OUT"),
        month = MonthStats(present = 10, late = 1),
        leaves = LeaveCounts(),
        shifts = listOf(shift),
    )
    val hr = HrSummary(
        date = "2026-11-14",
        summary = TodaySummary(total = 24, present = 17, late = 3, onLeave = 2, absent = 2),
        pendingLeaves = 2,
    )
    private val stats = TeknisiStats(openTickets = 4, closedTickets = 37, totalPoints = 412)
    val teknisi = TeknisiDashboard(
        stats = stats,
        recentTickets = listOf(
            TicketSummary(101, "TKT-2611-0101", "gangguan", "in_progress", "Internet putus total", customerName = "Andi Wijaya", createdAt = "2026-11-14 08:15:00"),
            TicketSummary(102, "TKT-2611-0102", "pemasangan", "open", "Pemasangan baru 20 Mbps", customerName = "Toko Sinar", createdAt = "2026-11-13 14:02:00"),
            TicketSummary(98, "TKT-2611-0098", "gangguan", "closed", "Redaman tinggi", customerName = "Sri Lestari", closedAt = "2026-11-12 10:00:00", createdAt = "2026-11-12 09:00:00"),
        ),
    )
    val teknisiEmpty = TeknisiDashboard(stats = TeknisiStats())
    val profile = TeknisiProfile(
        stats = stats,
        pointLogs = listOf(
            PointEntry(1, "gangguan", 10, "Tiket TKT-2611-0098 selesai", "2026-11-12 10:00:00"),
            PointEntry(2, "pemasangan", 25, "Pemasangan baru Toko Sinar", "2026-11-11 16:30:00"),
        ),
    )

    val menu = WebMenu(
        layout = "admin",
        sections = listOf(
            MenuSection(
                "pelanggan", "Pelanggan", "fa-users",
                listOf(
                    MenuItem(
                        "customers", "Pelanggan", "fa-users",
                        children = listOf(
                            MenuItem("customers.index", "Daftar pelanggan", "fa-list", native = "customers"),
                            MenuItem("customers.create", "Tambah pelanggan", "fa-user-plus", native = "customers"),
                            MenuItem("customers.import", "Impor pelanggan", "fa-file-import", path = "/customers/import"),
                        ),
                    ),
                    MenuItem("invoices", "Invoice", "fa-file-invoice", native = "invoices"),
                    MenuItem("payments", "Pembayaran", "fa-money-bill", native = "payments"),
                ),
            ),
            MenuSection(
                "jaringan", "Jaringan", "fa-network-wired",
                listOf(
                    MenuItem("monitor", "Monitoring OLT", "fa-server", nativePage = "olt-monitor"),
                    MenuItem("map", "Peta ODP", "fa-map-marked-alt", nativePage = "odp-map"),
                    MenuItem("routers", "Router MikroTik", "fa-router", native = "routers"),
                ),
            ),
            MenuSection(
                "sdm", "SDM", "fa-user-tie",
                listOf(
                    MenuItem("absen", "Absensi", "fa-face-smile", route = "absen.dashboard", nativeScreen = "absen"),
                    MenuItem("reports", "Laporan", "fa-chart-line", nativePage = "reports"),
                ),
            ),
        ),
    )

    fun version(mandatory: Boolean = false) = AppVersion(
        versionCode = 1_000_000, versionName = "1.5.0",
        minVersionCode = if (mandatory) Int.MAX_VALUE else 0,
        notes = "• Tampilan baru bergaya Tamagui\n• Perbaikan absensi & peta",
        size = 18_400_000,
    )
}

@Composable
private fun Login(
    login: String = "",
    password: String = "",
    showServer: Boolean = false,
    server: String = "https://billing.skynet.net.id",
    loading: Boolean = false,
    error: String? = null,
    loginError: String? = null,
    passwordError: String? = null,
) {
    var srv by remember { mutableStateOf(server) }
    var open by remember { mutableStateOf(showServer) }
    var l by remember { mutableStateOf(login) }
    var p by remember { mutableStateOf(password) }
    var show by remember { mutableStateOf(false) }
    LoginContent(
        server = srv, onServerChange = { srv = it }, showServer = open, onToggleServer = { open = !open },
        login = l, onLoginChange = { l = it }, password = p, onPasswordChange = { p = it },
        showPassword = show, onTogglePassword = { show = !show },
        loading = loading, error = error, loginError = loginError, passwordError = passwordError,
        onSubmit = {},
    )
}

@Composable
private fun Home(
    user: StaffUser = AuthSample.user,
    unread: Int? = 3,
    waiting: Int? = 2,
    absen: UiState<AbsenSummary>? = UiState.Content(AuthSample.absen),
    hr: UiState<HrSummary>? = UiState.Content(AuthSample.hr),
    tek: UiState<TeknisiDashboard>? = UiState.Content(AuthSample.teknisi),
) = HomeContent(
    user = user, unread = unread, waiting = waiting, absen = absen, hr = hr, tek = tek,
    onRefresh = {}, onRetryAbsen = {}, onRetryHr = {}, onRetryTek = {},
    onApprovals = {}, onNotifications = {}, onScan = {}, onEnroll = {}, onAbsenDetail = {},
    onHr = {}, onTeknisi = {}, onTicket = {},
)

@Composable
private fun Menu(
    state: UiState<WebMenu> = UiState.Content(AuthSample.menu),
    query: String = "",
    expanded: Set<String> = emptySet(),
) {
    var q by remember { mutableStateOf(query) }
    var open by remember { mutableStateOf(expanded) }
    MenuContent(
        state = state, hr = true, approval = true,
        query = q, onQueryChange = { q = it },
        expanded = open, onToggle = { k -> open = if (k in open) open - k else open + k },
        onOpen = {}, onReload = {}, onHr = {}, onApprovals = {}, onPassword = {},
    )
}

@Composable
private fun Account(
    user: StaffUser = AuthSample.user,
    profile: UiState<TeknisiProfile>? = null,
    updateMessage: String? = null,
) = AccountContent(
    user = user, serverUrl = "https://billing.skynet.net.id", versionName = "1.4.0",
    profile = profile, onRetryProfile = {}, updateMessage = updateMessage,
    onCheckUpdate = {}, onChangePassword = {}, onLogout = {},
)

@Composable
private fun Password(
    current: String = "",
    new: String = "",
    confirm: String = "",
    currentError: String? = null,
    newError: String? = null,
    confirmError: String? = null,
    error: String? = null,
    sending: Boolean = false,
) {
    var c by remember { mutableStateOf(current) }
    var n by remember { mutableStateOf(new) }
    var k by remember { mutableStateOf(confirm) }
    ChangePasswordContent(
        current = c, onCurrentChange = { c = it }, currentError = currentError,
        new = n, onNewChange = { n = it }, newError = newError,
        confirm = k, onConfirmChange = { k = it }, confirmError = confirmError,
        error = error, sending = sending, onSubmit = {}, onBack = {},
    )
}

@Composable
private fun Web(
    fetching: Boolean = false,
    progress: Int = 0,
    hidden: Boolean = false,
    error: String? = null,
    expired: Boolean = false,
) = WebChrome(
    title = "Laporan Keuangan", onBack = {}, onReload = {}, onOpenExternal = {},
    fetching = fetching, progress = progress, hidden = hidden, error = error, expired = expired,
) {
    if (!hidden && error == null && !expired) Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
        Text("(isi halaman web)", style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted)
    }
}

@Composable
private fun Main(selected: Tab, tabs: List<Tab> = listOf(Tab.Home, Tab.Teknisi, Tab.Absen, Tab.Menu, Tab.Account)) {
    var sel by remember { mutableStateOf(selected) }
    MainScaffold(tabs, sel, onSelect = { sel = it }) { tab ->
        when (tab) {
            Tab.Home -> Home()
            Tab.Menu -> Menu()
            Tab.Account -> Account(profile = UiState.Content(AuthSample.profile))
            else -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { Text(tab.label) }
        }
    }
}

/** Ditaruh di atas latar layar Akun (seperti aslinya). */
@Composable
private fun WithBackground(content: @Composable () -> Unit) {
    Box(Modifier.fillMaxSize()) { Account(); content() }
}

/** Preview area auth: login, kerangka tab, Beranda, Menu, Akun, ganti password, WebView, dialog update. */
object AuthPreviews {
    val all: List<Pair<String, @Composable () -> Unit>> = listOf(
        // Login
        "auth-login-empty" to { Login() },
        "auth-login-filled" to { Login(login = "rina.ks", password = "rahasia123") },
        "auth-login-validation" to { Login(loginError = "Isi username atau email.", passwordError = "Isi password.") },
        "auth-login-error" to { Login(login = "rina.ks", password = "salah", error = "Username atau password salah.") },
        "auth-login-loading" to { Login(login = "rina.ks", password = "rahasia123", loading = true) },
        "auth-login-server" to { Login(showServer = true) },
        "auth-login-server-http" to { Login(showServer = true, server = "http://192.168.1.10") },
        // Kerangka tab (bottom nav)
        "auth-main-home" to { Main(Tab.Home) },
        "auth-main-menu" to { Main(Tab.Menu) },
        "auth-main-account" to { Main(Tab.Account) },
        "auth-main-minimal" to { Main(Tab.Home, listOf(Tab.Home, Tab.Account)) },
        // Beranda
        "auth-home-content" to { Home() },
        "auth-home-loading" to { Home(unread = null, waiting = null, absen = UiState.Loading, hr = UiState.Loading, tek = UiState.Loading) },
        "auth-home-error" to {
            Home(absen = UiState.Error("Tidak dapat terhubung ke server."), hr = UiState.Error("Gagal memuat data."), tek = UiState.Error("Gagal memuat data."))
        },
        "auth-home-empty" to { Home(unread = 0, waiting = 0, absen = null, hr = null, tek = UiState.Content(AuthSample.teknisiEmpty)) },
        "auth-home-minimal" to { Home(user = AuthSample.userMinimal, unread = null, waiting = null, absen = null, hr = null, tek = null) },
        // Menu
        "auth-menu-content" to { Menu() },
        "auth-menu-expanded" to { Menu(expanded = setOf("pelanggan/customers")) },
        "auth-menu-search" to { Menu(query = "pel") },
        "auth-menu-search-empty" to { Menu(query = "zzz") },
        "auth-menu-empty" to { Menu(state = UiState.Content(WebMenu())) },
        "auth-menu-loading" to { Menu(state = UiState.Loading) },
        "auth-menu-error" to { Menu(state = UiState.Error("Tidak dapat terhubung ke server.")) },
        // Akun
        "auth-account-content" to { Account() },
        "auth-account-teknisi" to { Account(profile = UiState.Content(AuthSample.profile), updateMessage = "Aplikasi sudah versi terbaru.") },
        "auth-account-minimal" to { Account(user = AuthSample.userMinimal, profile = UiState.Loading) },
        "auth-account-logout-dialog" to { WithBackground { LogoutConfirmDialog(onConfirm = {}, onDismiss = {}) } },
        // Ganti password
        "auth-password-empty" to { Password() },
        "auth-password-errors" to {
            Password(
                current = "lama", new = "pendek", confirm = "beda",
                newError = "Password baru minimal 8 karakter.", confirmError = "Konfirmasi password tidak sama.",
            )
        },
        "auth-password-server-error" to { Password(current = "lama12345", new = "baru12345", confirm = "baru12345", error = "Password saat ini salah.") },
        "auth-password-sending" to { Password(current = "lama12345", new = "baru12345", confirm = "baru12345", sending = true) },
        "auth-password-success" to {
            Box(Modifier.fillMaxSize()) {
                Password(current = "lama12345", new = "baru12345", confirm = "baru12345")
                PasswordChangedDialog("Password berhasil diganti.", onDone = {})
            }
        },
        // WebView (bar & loader)
        "auth-web-loading" to { Web(hidden = true, fetching = true) },
        "auth-web-progress" to { Web(progress = 45) },
        "auth-web-error" to { Web(error = "Halaman gagal dimuat (net::ERR_INTERNET_DISCONNECTED).") },
        "auth-web-expired" to { Web(expired = true) },
        // Dialog update
        "auth-update-available" to { WithBackground { UpdateDialogContent(UpdateState.Available(AuthSample.version()), {}, {}, {}) } },
        "auth-update-mandatory" to { WithBackground { UpdateDialogContent(UpdateState.Available(AuthSample.version(mandatory = true)), {}, {}, {}) } },
        "auth-update-downloading" to { WithBackground { UpdateDialogContent(UpdateState.Downloading(AuthSample.version(), 0.42f), {}, {}, {}) } },
        "auth-update-installing" to { WithBackground { UpdateDialogContent(UpdateState.Installing(AuthSample.version()), {}, {}, {}) } },
        "auth-update-permission" to { WithBackground { UpdateDialogContent(UpdateState.NeedPermission(AuthSample.version()), {}, {}, {}) } },
        "auth-update-failed" to { WithBackground { UpdateDialogContent(UpdateState.Failed(AuthSample.version(), "Unduhan terputus. Periksa koneksi lalu coba lagi."), {}, {}, {}) } },
    )
}

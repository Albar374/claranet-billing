package id.pgt.staff

import android.net.Uri
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.slideInHorizontally
import androidx.compose.animation.slideOutHorizontally
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.CloudOff
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Surface
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.navigation.NavHostController
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import id.pgt.staff.data.Api
import id.pgt.staff.data.Me
import id.pgt.staff.data.PageLink
import id.pgt.staff.face.FaceEngine
import id.pgt.staff.ui.components.BackTopBar
import id.pgt.staff.ui.components.EmptyState
import id.pgt.staff.ui.components.FullScreenLoading
import id.pgt.staff.ui.components.PrimaryButton
import id.pgt.staff.ui.components.SecondaryButton
import id.pgt.staff.ui.screens.LoginScreen
import id.pgt.staff.ui.screens.MainScreen
import id.pgt.staff.ui.screens.account.ChangePasswordScreen
import id.pgt.staff.ui.screens.cctv.CctvGridScreen
import id.pgt.staff.ui.screens.cctv.CctvLiveScreen
import id.pgt.staff.ui.screens.cctv.CctvPlaybackScreen
import id.pgt.staff.ui.screens.cctv.CctvScreen
import id.pgt.staff.ui.screens.hr.HrTab
import id.pgt.staff.ui.screens.web.WebScreen
import id.pgt.staff.ui.engine.ModuleDetailScreen
import id.pgt.staff.ui.engine.ModuleFormScreen
import id.pgt.staff.ui.engine.ModuleListScreen
import id.pgt.staff.ui.engine.PageScreen
import id.pgt.staff.ui.screens.absen.AbsenTab
import id.pgt.staff.ui.screens.absen.FaceFlowScreen
import id.pgt.staff.ui.screens.absen.FaceMode
import id.pgt.staff.ui.screens.absen.HistoryScreen
import id.pgt.staff.ui.screens.absen.LeaveFormScreen
import id.pgt.staff.ui.screens.absen.LeavesScreen
import id.pgt.staff.ui.screens.hris.ApprovalsScreen
import id.pgt.staff.ui.screens.hris.CorrectionFormScreen
import id.pgt.staff.ui.screens.hris.CorrectionsScreen
import id.pgt.staff.ui.screens.hris.NotificationsScreen
import id.pgt.staff.ui.screens.hris.ReimbursementFormScreen
import id.pgt.staff.ui.screens.hris.ReimbursementsScreen
import id.pgt.staff.ui.screens.payroll.EmploymentScreen
import id.pgt.staff.ui.screens.payroll.LoanDetailScreen
import id.pgt.staff.ui.screens.payroll.LoanFormScreen
import id.pgt.staff.ui.screens.payroll.LoansScreen
import id.pgt.staff.ui.screens.payroll.PayslipDetailScreen
import id.pgt.staff.ui.screens.payroll.PayslipsScreen
import id.pgt.staff.ui.screens.teknisi.TicketDetailScreen
import id.pgt.staff.ui.theme.Motion
import id.pgt.staff.ui.theme.StaffTheme
import id.pgt.staff.update.UpdateDialog

/** Dependensi bersama untuk layar (manual DI). */
class AppDeps(val app: StaffApp, val me: Me) {
    val api: Api get() = app.api
    val face: FaceEngine by lazy { FaceEngine(app) }
    /** Sesi & klien mesin CCTV (token SSO diperbarui otomatis). */
    val cctv: id.pgt.staff.data.CctvRepo by lazy { id.pgt.staff.data.CctvRepo(app.api) }
}

val LocalDeps = staticCompositionLocalOf<AppDeps> { error("AppDeps belum tersedia") }

object Routes {
    const val MAIN = "main"
    const val SCAN = "absen/scan"
    const val ENROLL = "absen/rekam-wajah"
    const val HISTORY = "absen/riwayat"
    const val LEAVES = "absen/izin"
    const val LEAVE_NEW = "absen/izin/baru"
    const val CORRECTIONS = "hris/koreksi"
    const val CORRECTION_NEW = "hris/koreksi/baru"
    const val REIMBURSEMENTS = "hris/reimburse"
    const val REIMBURSEMENT_NEW = "hris/reimburse/baru"
    const val APPROVALS = "hris/persetujuan"
    const val NOTIFICATIONS = "notifikasi"
    const val TICKET = "teknisi/tiket/{id}"
    fun ticket(id: Int) = "teknisi/tiket/$id"
    const val PASSWORD = "akun/password"
    /** Slip gaji karyawan: daftar & detail. */
    const val PAYSLIPS = "gaji"
    const val PAYSLIP = "gaji/{id}"
    fun payslip(id: Int) = "gaji/$id"
    /** Kasbon karyawan: daftar, ajukan, detail (+ riwayat cicilan). */
    const val LOANS = "kasbon"
    const val LOAN_NEW = "kasbon/baru"
    const val LOAN = "kasbon/d/{id}"
    fun loan(id: Int) = "kasbon/d/$id"
    /** Data kepegawaian: profil, kontrak, dokumen. */
    const val EMPLOYMENT = "kepegawaian"
    /** CCTV: daftar kamera, live, grid 2×2, playback (mesin CCTV via SSO). */
    const val CCTV = "cctv"
    const val CCTV_LIVE = "cctv/live/{id}"
    fun cctvLive(id: String) = "cctv/live/${Uri.encode(id)}"
    const val CCTV_GRID = "cctv/grid?ids={ids}"
    fun cctvGrid(ids: List<String>) = "cctv/grid?ids=${Uri.encode(ids.joinToString("|"))}"
    const val CCTV_PLAYBACK = "cctv/playback/{id}"
    fun cctvPlayback(id: String) = "cctv/playback/${Uri.encode(id)}"
    /** HR Management sebagai layar turunan (bila tab HR pindah ke dalam tab Menu). */
    const val HR = "hr"

    /** Halaman billing web di WebView (fallback menu tanpa modul native). */
    const val WEB = "web?path={path}&title={title}"
    fun web(path: String, title: String) = "web?path=${Uri.encode(path)}&title=${Uri.encode(title)}"

    /** Engine modul native: daftar → detail → form. [f] = filter awal (dari `link.f` halaman native). */
    const val MODULE = "m/{module}?title={title}&f={f}"
    fun module(key: String, title: String, f: Map<String, String> = emptyMap()) =
        "m/${Uri.encode(key)}?title=${Uri.encode(title)}" + (if (f.isEmpty()) "" else "&f=${Uri.encode(encodeFilters(f))}")
    const val MODULE_DETAIL = "m/{module}/d/{id}?f={f}"
    fun moduleDetail(key: String, id: String, f: Map<String, String> = emptyMap()) =
        "m/${Uri.encode(key)}/d/${Uri.encode(id)}" + (if (f.isEmpty()) "" else "?f=${Uri.encode(encodeFilters(f))}")

    /** Halaman native (AppPage): dashboard/grafik/peta/monitor/konsol. */
    const val PAGE = "p/{page}?title={title}&f={f}"
    fun page(key: String, title: String, f: Map<String, String> = emptyMap()) =
        "p/${Uri.encode(key)}?title=${Uri.encode(title)}" + (if (f.isEmpty()) "" else "&f=${Uri.encode(encodeFilters(f))}")

    /** Layar Absensi bawaan sebagai layar turunan (item menu `native_screen: absen` tanpa tab Absensi). */
    const val ABSEN = "absen"

    /** Filter → "k=v&k2=v2" (dibawa sebagai satu argumen navigasi). */
    fun encodeFilters(f: Map<String, String>) = f.entries.joinToString("&") { (k, v) -> Uri.encode(k) + "=" + Uri.encode(v) }
    fun decodeFilters(raw: String?): Map<String, String> = raw.orEmpty().split('&').mapNotNull { part ->
        val i = part.indexOf('=')
        if (i <= 0) null else Uri.decode(part.substring(0, i)) to Uri.decode(part.substring(i + 1))
    }.toMap()

    /** Tujuan `link` blok halaman native. */
    fun link(l: PageLink): String? = when {
        l.page != null -> page(l.page, "", l.filters)
        l.module != null && l.id != null -> moduleDetail(l.module, l.id, l.filters)
        l.module != null -> module(l.module, "", l.filters)
        else -> null
    }
    const val MODULE_FORM = "m/{module}/form?id={id}"
    fun moduleForm(key: String, id: String?) = "m/${Uri.encode(key)}/form" + (id?.let { "?id=${Uri.encode(it)}" } ?: "")
}

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        enableEdgeToEdge()
        super.onCreate(savedInstanceState)
        val app = application as StaffApp
        setContent {
            StaffTheme {
                Surface(Modifier.fillMaxSize(), color = MaterialTheme.colorScheme.background) {
                    val auth by app.auth.collectAsStateWithLifecycle()
                    when (val s = auth) {
                        AuthState.Checking -> FullScreenLoading()
                        AuthState.LoggedOut -> LoginScreen(app)
                        is AuthState.Offline -> OfflineScreen(s.message, onRetry = app::refreshSession, onLogout = app::logout)
                        is AuthState.LoggedIn -> {
                            val deps = remember(s.me) { AppDeps(app, s.me) }
                            CompositionLocalProvider(LocalDeps provides deps) { AppNav() }
                        }
                    }
                    UpdateDialog(app)
                }
            }
        }
    }

    override fun onResume() {
        super.onResume()
        val updater = (application as StaffApp).updater
        updater.resumeAfterPermission()
        updater.checkPeriodically()
    }
}

@Composable
private fun AppNav() {
    val nav = rememberNavController()
    val enter = tween<androidx.compose.ui.unit.IntOffset>(Motion.SCREEN, easing = Motion.Ease)
    val exit = tween<androidx.compose.ui.unit.IntOffset>(Motion.SCREEN * 2 / 3, easing = Motion.Ease)
    NavHost(
        navController = nav,
        startDestination = Routes.MAIN,
        enterTransition = { slideInHorizontally(enter) { it / 5 } + fadeIn(tween(Motion.SCREEN)) },
        exitTransition = { fadeOut(tween(Motion.SHORT)) },
        popEnterTransition = { fadeIn(tween(Motion.SHORT)) },
        popExitTransition = { slideOutHorizontally(exit) { it / 5 } + fadeOut(tween(Motion.SHORT)) },
    ) {
        composable(Routes.MAIN) { MainScreen(nav) }
        composable(Routes.SCAN) { FaceFlowScreen(FaceMode.Scan, onClose = { nav.popBackStack() }) }
        composable(Routes.ENROLL) { FaceFlowScreen(FaceMode.Enroll, onClose = { nav.popBackStack() }) }
        composable(Routes.HISTORY) { HistoryScreen(onBack = { nav.popBackStack() }) }
        composable(Routes.LEAVES) { LeavesScreen(onBack = { nav.popBackStack() }, onNew = { nav.navigate(Routes.LEAVE_NEW) }) }
        composable(Routes.LEAVE_NEW) { LeaveFormScreen(onBack = { nav.popBackStack() }, onDone = { nav.popBackStack() }) }
        composable(Routes.CORRECTIONS) { CorrectionsScreen(onBack = { nav.popBackStack() }, onNew = { nav.navigate(Routes.CORRECTION_NEW) }) }
        composable(Routes.CORRECTION_NEW) { CorrectionFormScreen(onBack = { nav.popBackStack() }, onDone = { nav.popBackStack() }) }
        composable(Routes.REIMBURSEMENTS) { ReimbursementsScreen(onBack = { nav.popBackStack() }, onNew = { nav.navigate(Routes.REIMBURSEMENT_NEW) }) }
        composable(Routes.REIMBURSEMENT_NEW) { ReimbursementFormScreen(onBack = { nav.popBackStack() }, onDone = { nav.popBackStack() }) }
        composable(Routes.APPROVALS) { ApprovalsScreen(onBack = { nav.popBackStack() }) }
        composable(Routes.NOTIFICATIONS) {
            // `payslip.*` → Slip Gaji; `hr_loan.*` → detail kasbon (id dari url, bila tidak ada → daftar);
            // `hr_contract.expiring` → Data Kepegawaian.
            val f = deps().me.features
            NotificationsScreen(
                onBack = { nav.popBackStack() },
                onOpenPayslips = if (f.payslip) ({ nav.open(Routes.PAYSLIPS) }) else null,
                onOpenLoan = if (f.kasbon) ({ id: Int? -> nav.open(if (id != null) Routes.loan(id) else Routes.LOANS) }) else null,
                onOpenEmployment = if (f.employment) ({ nav.open(Routes.EMPLOYMENT) }) else null,
            )
        }
        composable(Routes.PAYSLIPS) { PayslipsScreen(onBack = { nav.popBackStack() }, onOpen = { id -> nav.navigate(Routes.payslip(id)) }) }
        composable(Routes.PAYSLIP, arguments = listOf(navArgument("id") { type = NavType.IntType })) {
            PayslipDetailScreen(it.arguments?.getInt("id") ?: 0, onBack = { nav.popBackStack() })
        }
        composable(Routes.LOANS) {
            LoansScreen(onBack = { nav.popBackStack() }, onNew = { nav.navigate(Routes.LOAN_NEW) }, onOpen = { id -> nav.navigate(Routes.loan(id)) })
        }
        composable(Routes.LOAN_NEW) {
            LoanFormScreen(onBack = { nav.popBackStack() }, onDone = { id ->
                nav.popBackStack()
                if (id != null) nav.navigate(Routes.loan(id))
            })
        }
        composable(Routes.LOAN, arguments = listOf(navArgument("id") { type = NavType.IntType })) {
            LoanDetailScreen(it.arguments?.getInt("id") ?: 0, onBack = { nav.popBackStack() })
        }
        composable(Routes.EMPLOYMENT) { EmploymentScreen(onBack = { nav.popBackStack() }) }
        composable(Routes.TICKET, arguments = listOf(navArgument("id") { type = NavType.IntType })) {
            TicketDetailScreen(it.arguments?.getInt("id") ?: 0, onBack = { nav.popBackStack() })
        }
        composable(Routes.PASSWORD) { ChangePasswordScreen(onBack = { nav.popBackStack() }) }
        composable(Routes.CCTV) {
            CctvScreen(onBack = { nav.popBackStack() }, onLive = { id -> nav.navigate(Routes.cctvLive(id)) }, onGrid = { ids -> nav.navigate(Routes.cctvGrid(ids)) })
        }
        composable(Routes.CCTV_LIVE, arguments = listOf(navArgument("id") { type = NavType.StringType })) {
            CctvLiveScreen(it.arguments?.getString("id").orEmpty(), onBack = { nav.popBackStack() }, onPlayback = { id -> nav.navigate(Routes.cctvPlayback(id)) })
        }
        composable(Routes.CCTV_GRID, arguments = listOf(navArgument("ids") { type = NavType.StringType; defaultValue = "" })) {
            val ids = it.arguments?.getString("ids").orEmpty().split('|').filter { s -> s.isNotBlank() }
            CctvGridScreen(ids, onBack = { nav.popBackStack() }, onOpen = { id -> nav.navigate(Routes.cctvLive(id)) })
        }
        composable(Routes.CCTV_PLAYBACK, arguments = listOf(navArgument("id") { type = NavType.StringType })) {
            CctvPlaybackScreen(it.arguments?.getString("id").orEmpty(), onBack = { nav.popBackStack() })
        }
        composable(Routes.HR) { HrScreen(onBack = { nav.popBackStack() }) }
        composable(
            Routes.WEB,
            arguments = listOf(
                navArgument("path") { type = NavType.StringType; defaultValue = "/" },
                navArgument("title") { type = NavType.StringType; defaultValue = "" },
            ),
        ) {
            WebScreen(
                path = it.arguments?.getString("path") ?: "/",
                title = it.arguments?.getString("title").orEmpty(),
                onBack = { nav.popBackStack() },
            )
        }
        composable(
            Routes.MODULE,
            arguments = listOf(
                navArgument("module") { type = NavType.StringType },
                navArgument("title") { type = NavType.StringType; defaultValue = "" },
                navArgument("f") { type = NavType.StringType; nullable = true; defaultValue = null },
            ),
        ) {
            val module = it.arguments?.getString("module").orEmpty()
            ModuleListScreen(
                module = module,
                title = it.arguments?.getString("title").orEmpty(),
                onBack = { nav.popBackStack() },
                onOpen = { key, id -> nav.navigate(Routes.moduleDetail(key, id)) },
                onCreate = { key -> nav.navigate(Routes.moduleForm(key, null)) },
                initialFilters = Routes.decodeFilters(it.arguments?.getString("f")),
            )
        }
        composable(
            Routes.PAGE,
            arguments = listOf(
                navArgument("page") { type = NavType.StringType },
                navArgument("title") { type = NavType.StringType; defaultValue = "" },
                navArgument("f") { type = NavType.StringType; nullable = true; defaultValue = null },
            ),
        ) {
            PageScreen(
                key = it.arguments?.getString("page").orEmpty(),
                title = it.arguments?.getString("title").orEmpty(),
                initialFilters = Routes.decodeFilters(it.arguments?.getString("f")),
                onBack = { nav.popBackStack() },
                onLink = { l -> Routes.link(l)?.let { r -> nav.navigate(r) } },
            )
        }
        composable(Routes.ABSEN) { AbsenScreen(nav) }
        composable(
            Routes.MODULE_DETAIL,
            arguments = listOf(
                navArgument("module") { type = NavType.StringType },
                navArgument("id") { type = NavType.StringType },
                navArgument("f") { type = NavType.StringType; nullable = true; defaultValue = null },
            ),
        ) {
            val module = it.arguments?.getString("module").orEmpty()
            val id = it.arguments?.getString("id").orEmpty()
            ModuleDetailScreen(
                module = module,
                id = id,
                onBack = { nav.popBackStack() },
                onEdit = { nav.navigate(Routes.moduleForm(module, id)) },
                onDeleted = { nav.popBackStack() },
                filters = Routes.decodeFilters(it.arguments?.getString("f")),
            )
        }
        composable(
            Routes.MODULE_FORM,
            arguments = listOf(
                navArgument("module") { type = NavType.StringType },
                navArgument("id") { type = NavType.StringType; nullable = true; defaultValue = null },
            ),
        ) {
            val module = it.arguments?.getString("module").orEmpty()
            val editId = it.arguments?.getString("id")
            ModuleFormScreen(
                module = module,
                id = editId,
                onBack = { nav.popBackStack() },
                onSaved = { savedId ->
                    nav.popBackStack()
                    // Data baru → langsung tampilkan detailnya; edit cukup kembali ke detail.
                    if (editId == null && savedId != null) nav.navigate(Routes.moduleDetail(module, savedId))
                },
            )
        }
    }
}

/** HR Management sebagai layar turunan (dibuka dari tab Menu / Beranda). */
@Composable
private fun HrScreen(onBack: () -> Unit) {
    Scaffold { pad ->
        androidx.compose.foundation.layout.Box(Modifier.fillMaxSize().padding(pad)) { HrTab(onBack = onBack) }
    }
}

/** Absensi sebagai layar turunan (dibuka dari tab Menu bila tab Absensi tidak tampil). */
@Composable
private fun AbsenScreen(nav: NavHostController) {
    Scaffold { pad ->
        androidx.compose.foundation.layout.Box(Modifier.fillMaxSize().padding(pad)) { AbsenTab(nav, onBack = { nav.popBackStack() }) }
    }
}

/** Ada sesi tersimpan tapi server tidak terjangkau. */
@Composable
private fun OfflineScreen(message: String, onRetry: () -> Unit, onLogout: () -> Unit) {
    Column(Modifier.fillMaxSize().padding(24.dp), verticalArrangement = androidx.compose.foundation.layout.Arrangement.Center) {
        EmptyState(title = "Tidak dapat terhubung", body = message, icon = Icons.Outlined.CloudOff)
        PrimaryButton("Coba lagi", onRetry)
        Spacer(Modifier.height(12.dp))
        SecondaryButton("Keluar dari akun", onLogout, Modifier.fillMaxWidth())
    }
}

/** Kembali ke tab utama lalu buka rute. */
fun NavHostController.open(route: String) = navigate(route) { launchSingleTop = true }

@Composable
fun deps(): AppDeps = LocalDeps.current

@Composable
fun context() = LocalContext.current

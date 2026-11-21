package id.pgt.staff.ui.screens

import androidx.compose.animation.AnimatedContent
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.togetherWith
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AccountCircle
import androidx.compose.material.icons.filled.Construction
import androidx.compose.material.icons.filled.Face
import androidx.compose.material.icons.filled.Groups
import androidx.compose.material.icons.filled.Home
import androidx.compose.material.icons.filled.Apps
import androidx.compose.material.icons.outlined.AccountCircle
import androidx.compose.material.icons.outlined.Construction
import androidx.compose.material.icons.outlined.Face
import androidx.compose.material.icons.outlined.Groups
import androidx.compose.material.icons.outlined.Home
import androidx.compose.material.icons.outlined.Apps
import androidx.compose.material3.Scaffold
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import id.pgt.staff.ui.ds.TgBottomNav
import id.pgt.staff.ui.ds.TgNavItem
import id.pgt.staff.ui.ds.TgTheme
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.navigation.NavHostController
import id.pgt.staff.Routes
import id.pgt.staff.deps
import id.pgt.staff.ui.screens.absen.AbsenTab
import id.pgt.staff.ui.screens.hr.HrTab
import id.pgt.staff.ui.screens.menu.MenuTab
import id.pgt.staff.ui.screens.teknisi.TeknisiTab
import id.pgt.staff.ui.ds.motion.LocalTgMotion
import id.pgt.staff.ui.ds.motion.tgScreenTransform

enum class Tab(val label: String, val icon: ImageVector, val selectedIcon: ImageVector) {
    Home("Beranda", Icons.Outlined.Home, Icons.Filled.Home),
    Teknisi("Pekerjaan", Icons.Outlined.Construction, Icons.Filled.Construction),
    Absen("Absensi", Icons.Outlined.Face, Icons.Filled.Face),
    Hr("HR", Icons.Outlined.Groups, Icons.Filled.Groups),
    Menu("Menu", Icons.Outlined.Apps, Icons.Filled.Apps),
    Account("Akun", Icons.Outlined.AccountCircle, Icons.Filled.AccountCircle),
}

/**
 * Kerangka utama: tab bawah sesuai fitur akun (role). Bila akun punya menu billing web,
 * HR Management pindah ke dalam tab Menu (dibuka sebagai layar [Routes.HR]).
 */
@Composable
fun MainScreen(nav: NavHostController) {
    val f = deps().me.features
    val tabs = buildList {
        add(Tab.Home)
        if (f.teknisi) add(Tab.Teknisi)
        if (f.absensi) add(Tab.Absen)
        if (f.hr && !f.menu) add(Tab.Hr)
        if (f.menu) add(Tab.Menu)
        add(Tab.Account)
    }
    var selectedName by rememberSaveable { mutableStateOf(Tab.Home.name) }
    val selected = tabs.firstOrNull { it.name == selectedName } ?: Tab.Home
    // Tab yang tidak tampil di bar bawah (mis. HR di dalam Menu) dibuka sebagai layar turunan.
    val openTab: (Tab) -> Unit = { tab ->
        when {
            tab in tabs -> selectedName = tab.name
            tab == Tab.Hr && f.hr -> nav.navigate(Routes.HR) { launchSingleTop = true }
        }
    }

    MainScaffold(tabs, selected, onSelect = { selectedName = it.name }) { tab ->
        when (tab) {
            Tab.Home -> HomeTab(nav, openTab = openTab)
            Tab.Teknisi -> TeknisiTab(nav)
            Tab.Absen -> AbsenTab(nav)
            Tab.Hr -> HrTab()
            Tab.Menu -> MenuTab(nav, openTab = openTab)
            Tab.Account -> AccountTab(
                onChangePassword = { nav.navigate(Routes.PASSWORD) },
                onPayslips = if (f.payslip) ({ nav.navigate(Routes.PAYSLIPS) }) else null,
                onLoans = if (f.kasbon) ({ nav.navigate(Routes.LOANS) }) else null,
                onEmployment = if (f.employment) ({ nav.navigate(Routes.EMPLOYMENT) }) else null,
                onLeaveBalance = if (f.leaveBalance) ({ nav.navigate(Routes.LEAVES) }) else null,
                onCctv = if (f.cctv) ({ nav.navigate(Routes.CCTV) }) else null,
            )
        }
    }
}

/** Kerangka tab stateless: bar bawah + konten tab terpilih (dipakai layar asli & preview). */
@Composable
fun MainScaffold(tabs: List<Tab>, selected: Tab, onSelect: (Tab) -> Unit, content: @Composable (Tab) -> Unit) {
    val items = remember(tabs) { tabs.map { TgNavItem(it.label, it.icon, it.selectedIcon) } }
    val reduce = LocalTgMotion.current.reduced
    Scaffold(
        containerColor = TgTheme.colors.page,
        bottomBar = {
            TgBottomNav(items, tabs.indexOf(selected).coerceAtLeast(0), onSelect = { onSelect(tabs[it]) })
        },
    ) { padding ->
        AnimatedContent(
            targetState = selected,
            // Transisi tab berkedalaman (scale + fade, arah mengikuti urutan tab); reduce motion = fade singkat.
            transitionSpec = { tgScreenTransform(forward = tabs.indexOf(targetState) >= tabs.indexOf(initialState), reduce = reduce) },
            modifier = Modifier.fillMaxSize().padding(padding),
            label = "tab",
        ) { tab -> content(tab) }
    }
}

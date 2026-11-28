package id.pgt.pelanggan.ui.nav

import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.consumeWindowInsets
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AccountCircle
import androidx.compose.material.icons.filled.ConfirmationNumber
import androidx.compose.material.icons.filled.Home
import androidx.compose.material.icons.automirrored.filled.ReceiptLong
import androidx.compose.material.icons.filled.Router
import androidx.compose.material.icons.outlined.AccountCircle
import androidx.compose.material.icons.outlined.ConfirmationNumber
import androidx.compose.material.icons.outlined.Home
import androidx.compose.material.icons.automirrored.outlined.ReceiptLong
import androidx.compose.material.icons.outlined.Router
import androidx.compose.material3.Icon
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.navigation.NavController
import androidx.navigation.NavGraph.Companion.findStartDestination
import androidx.navigation.NavHostController
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import id.pgt.pelanggan.ui.account.AccountScreen
import id.pgt.pelanggan.ui.account.ChangePasswordScreen
import id.pgt.pelanggan.ui.account.ContractScreen
import id.pgt.pelanggan.ui.auth.AccountPickerScreen
import id.pgt.pelanggan.ui.billing.InvoiceDetailScreen
import id.pgt.pelanggan.ui.billing.InvoicesScreen
import id.pgt.pelanggan.ui.billing.WalletScreen
import id.pgt.pelanggan.ui.boost.BoostScreen
import id.pgt.pelanggan.ui.chat.ChatScreen
import id.pgt.pelanggan.ui.device.DeviceScreen
import id.pgt.pelanggan.ui.home.HomeScreen
import id.pgt.pelanggan.ui.info.AnnouncementsScreen
import id.pgt.pelanggan.ui.info.ContactScreen
import id.pgt.pelanggan.ui.fup.FupScreen
import id.pgt.pelanggan.ui.info.OutageScreen
import id.pgt.pelanggan.ui.loyalty.PoinScreen
import id.pgt.pelanggan.ui.notif.NotificationsScreen
import id.pgt.pelanggan.ui.prepaid.PrepaidScreen
import id.pgt.pelanggan.ui.quality.QualityScreen
import id.pgt.pelanggan.ui.tickets.NewTicketScreen
import id.pgt.pelanggan.ui.tickets.TicketDetailScreen
import id.pgt.pelanggan.ui.tickets.TicketsScreen
import id.pgt.pelanggan.ui.upgrade.UpgradeScreen

private data class Tab(val route: String, val label: String, val icon: ImageVector, val selectedIcon: ImageVector)

private val tabs = listOf(
    Tab(Routes.HOME, "Beranda", Icons.Outlined.Home, Icons.Filled.Home),
    Tab(Routes.INVOICES, "Tagihan", Icons.AutoMirrored.Outlined.ReceiptLong, Icons.AutoMirrored.Filled.ReceiptLong),
    Tab(Routes.TICKETS, "Tiket", Icons.Outlined.ConfirmationNumber, Icons.Filled.ConfirmationNumber),
    Tab(Routes.DEVICE, "Perangkat", Icons.Outlined.Router, Icons.Filled.Router),
    Tab(Routes.ACCOUNT, "Akun", Icons.Outlined.AccountCircle, Icons.Filled.AccountCircle),
)

/** Pindah tab bawah tanpa menumpuk back stack (state tiap tab dipertahankan). */
fun NavController.navigateTab(route: String) = navigate(route) {
    popUpTo(graph.findStartDestination().id) { saveState = true }
    launchSingleTop = true
    restoreState = true
}

/**
 * Graf navigasi setelah login. Bottom bar hanya tampil di 5 rute tab.
 * Layar fitur memakai Scaffold sendiri (lihat ui/common/AppScaffold); inset bawah dikonsumsi di sini.
 */
@Composable
fun AppNav(nav: NavHostController = rememberNavController()) {
    val entry by nav.currentBackStackEntryAsState()
    val current = entry?.destination?.route
    val showBar = current == null || current in Routes.TABS

    Scaffold(
        contentWindowInsets = WindowInsets(0),
        bottomBar = {
            if (showBar) NavigationBar {
                tabs.forEach { t ->
                    val selected = current == t.route
                    NavigationBarItem(
                        selected = selected,
                        onClick = { if (!selected) nav.navigateTab(t.route) },
                        icon = { Icon(if (selected) t.selectedIcon else t.icon, null) },
                        label = { Text(t.label) },
                    )
                }
            }
        },
    ) { inner ->
        NavHost(nav, startDestination = Routes.HOME, modifier = Modifier.padding(inner).consumeWindowInsets(inner)) {
            // Tab
            composable(Routes.HOME) { HomeScreen(nav) }
            composable(Routes.INVOICES) { InvoicesScreen(nav) }
            composable(Routes.TICKETS) { TicketsScreen(nav) }
            composable(Routes.DEVICE) { DeviceScreen(nav) }
            composable(Routes.ACCOUNT) { AccountScreen(nav) }

            // Tagihan
            composable(Routes.INVOICE_DETAIL, arguments = listOf(navArgument(Routes.ARG_INVOICE_ID) { type = NavType.LongType })) {
                InvoiceDetailScreen(nav, it.arguments?.getLong(Routes.ARG_INVOICE_ID) ?: 0L)
            }
            composable(Routes.WALLET) { WalletScreen(nav) }

            // Tiket
            composable(Routes.TICKET_DETAIL, arguments = listOf(navArgument(Routes.ARG_TICKET_ID) { type = NavType.LongType })) {
                TicketDetailScreen(nav, it.arguments?.getLong(Routes.ARG_TICKET_ID) ?: 0L)
            }
            composable(Routes.NEW_TICKET) { NewTicketScreen(nav) }

            // Info
            composable(Routes.NOTIFICATIONS) { NotificationsScreen(nav) }
            composable(Routes.ANNOUNCEMENTS) { AnnouncementsScreen(nav) }
            composable(Routes.CONTACT) { ContactScreen(nav) }
            composable(Routes.OUTAGE) { OutageScreen(nav) }
            composable(Routes.CHAT) { ChatScreen(nav) }

            // Layanan
            composable(Routes.BOOST) { BoostScreen(nav) }
            composable(Routes.UPGRADE) { UpgradeScreen(nav) }
            composable(Routes.QUALITY) { QualityScreen(nav) }
            composable(Routes.PREPAID) { PrepaidScreen(nav) }
            composable(Routes.FUP) { FupScreen(nav) }
            composable(Routes.POIN) { PoinScreen(nav) }

            // Akun
            composable(Routes.CONTRACT) { ContractScreen(nav) }
            composable(Routes.CHANGE_PASSWORD) { ChangePasswordScreen(nav) }
            composable(Routes.SWITCH_ACCOUNT) { AccountPickerScreen(onDone = { nav.popBackStack() }) }
        }
    }
}

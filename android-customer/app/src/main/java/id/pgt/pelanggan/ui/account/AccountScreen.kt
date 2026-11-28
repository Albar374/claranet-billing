package id.pgt.pelanggan.ui.account

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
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
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.KeyboardArrowRight
import androidx.compose.material.icons.automirrored.outlined.Logout
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material.icons.outlined.Campaign
import androidx.compose.material.icons.outlined.CardGiftcard
import androidx.compose.material.icons.outlined.DataUsage
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.Headset
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.People
import androidx.compose.material.icons.outlined.Speed
import androidx.compose.material.icons.outlined.Stars
import androidx.compose.material.icons.outlined.SwapVert
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import id.pgt.pelanggan.AuthState
import id.pgt.pelanggan.BuildConfig
import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.data.CoreApi
import id.pgt.pelanggan.data.Customer
import id.pgt.pelanggan.notify.NotificationSettingsRows
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.ResultView
import id.pgt.pelanggan.ui.common.StatusBadge
import id.pgt.pelanggan.ui.common.formatDate
import id.pgt.pelanggan.ui.common.rememberLoader
import id.pgt.pelanggan.ui.common.rupiah
import id.pgt.pelanggan.ui.common.toast
import id.pgt.pelanggan.ui.nav.Routes
import kotlinx.coroutines.async
import kotlinx.coroutines.coroutineScope

private data class AccountData(val customer: Customer, val config: AppConfig?)

@Composable
fun AccountScreen(nav: NavController) {
    val app = PelangganApp.instance
    val context = LocalContext.current
    val auth by app.auth.collectAsState()
    var forceConfig by remember { mutableStateOf(false) }
    // Ganti akun → id berubah → muat ulang profil & app-config akun baru.
    val currentId = (auth as? AuthState.LoggedIn)?.customer?.id
    val loader = rememberLoader(currentId) {
        coroutineScope {
            val cfg = async { runCatching { AppConfigRepo.get(force = forceConfig) }.getOrNull() }
            val profile = CoreApi.profile()
            app.updateCustomer(profile)
            forceConfig = false
            AccountData(profile, cfg.await())
        }
    }
    var confirmLogout by remember { mutableStateOf(false) }
    var showReferral by remember { mutableStateOf(false) }
    val linkedCount = remember(auth) { app.session.linkedAccounts.size }

    AppScaffold("Akun") { pad ->
        ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.padding(pad).fillMaxSize()) { data ->
            // Profil terbaru dari AuthState (mis. setelah ganti akun) bila id sama.
            val c = (auth as? AuthState.LoggedIn)?.customer?.takeIf { it.id == data.customer.id } ?: data.customer
            // app-config gagal → default aman: Saldo & Gangguan tampil, Kontrak/Ajak Teman/Layanan berbayar disembunyikan.
            val f = data.config?.features
            RefreshBox(loader.refreshing, { forceConfig = true; loader.reload(silent = true) }, Modifier.fillMaxSize()) {
                LazyColumn(
                    Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(16.dp),
                    verticalArrangement = Arrangement.spacedBy(16.dp),
                ) {
                    item { ProfileCard(c) }

                    item {
                        MenuGroup("Akun") {
                            if (f?.wallet != false) MenuRow(Icons.Outlined.AccountBalanceWallet, "Saldo") { nav.navigate(Routes.WALLET) }
                            if (f?.contract == true) MenuRow(Icons.Outlined.Description, "Kontrak Berlangganan") { nav.navigate(Routes.CONTRACT) }
                            if (f?.loyalty == true) MenuRow(Icons.Outlined.Stars, "Poin Loyalitas") { nav.navigate(Routes.POIN) }
                            if (f?.promo == true) MenuRow(Icons.Outlined.CardGiftcard, "Ajak Teman") { showReferral = true }
                            if (linkedCount > 1) MenuRow(Icons.Outlined.People, "Ganti Akun", "$linkedCount akun terhubung") { nav.navigate(Routes.SWITCH_ACCOUNT) }
                            MenuRow(Icons.Outlined.Lock, "Ganti Password") { nav.navigate(Routes.CHANGE_PASSWORD) }
                        }
                    }

                    if (f != null && (f.boost || f.upgrade || f.cuti || f.fup)) item {
                        MenuGroup("Layanan") {
                            if (f.fup) MenuRow(Icons.Outlined.DataUsage, "Kuota & Night Boost") { nav.navigate(Routes.FUP) }
                            if (f.boost) MenuRow(Icons.Outlined.Speed, "Speed Boost") { nav.navigate(Routes.BOOST) }
                            if (f.upgrade || f.cuti) MenuRow(Icons.Outlined.SwapVert, if (f.upgrade) "Ubah Paket" else "Cuti Berlangganan") { nav.navigate(Routes.UPGRADE) }
                        }
                    }

                    item { MenuGroup("Notifikasi") { NotificationSettingsRows() } }

                    item {
                        MenuGroup("Bantuan") {
                            MenuRow(Icons.Outlined.Headset, "Kontak") { nav.navigate(Routes.CONTACT) }
                            MenuRow(Icons.Outlined.Campaign, "Pengumuman") { nav.navigate(Routes.ANNOUNCEMENTS) }
                            if (f?.incidents != false) MenuRow(Icons.Outlined.WarningAmber, "Info Gangguan") { nav.navigate(Routes.OUTAGE) }
                            MenuRow(Icons.Outlined.Info, "Versi aplikasi", "${BuildConfig.VERSION_NAME} · ketuk untuk cek pembaruan") {
                                app.updater.check(manual = true) { msg -> toast(context, msg) }
                            }
                        }
                    }

                    item {
                        Button(
                            onClick = { confirmLogout = true },
                            modifier = Modifier.fillMaxWidth(),
                            colors = ButtonDefaults.buttonColors(
                                containerColor = MaterialTheme.colorScheme.errorContainer,
                                contentColor = MaterialTheme.colorScheme.onErrorContainer,
                            ),
                        ) {
                            Icon(Icons.AutoMirrored.Outlined.Logout, null, Modifier.size(18.dp))
                            Spacer(Modifier.width(8.dp))
                            Text("Keluar")
                        }
                    }
                }
            }
        }
    }

    if (showReferral) ReferralDialog(onDismiss = { showReferral = false })

    if (confirmLogout) AlertDialog(
        onDismissRequest = { confirmLogout = false },
        title = { Text("Keluar dari akun?") },
        text = { Text("Anda perlu masuk kembali dengan nomor WhatsApp untuk memakai aplikasi.") },
        confirmButton = {
            Button(
                onClick = { confirmLogout = false; AppConfigRepo.clear(); app.logout() },
                colors = ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.error),
            ) { Text("Keluar") }
        },
        dismissButton = { TextButton(onClick = { confirmLogout = false }) { Text("Batal") } },
    )
}

@Composable
private fun ProfileCard(c: Customer) {
    Card(
        shape = RoundedCornerShape(16.dp),
        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
        elevation = CardDefaults.cardElevation(1.dp),
        modifier = Modifier.fillMaxWidth(),
    ) {
        Column(Modifier.padding(16.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(
                    Modifier.size(56.dp).background(MaterialTheme.colorScheme.primary, CircleShape),
                    contentAlignment = Alignment.Center,
                ) {
                    Text(initials(c.name), color = MaterialTheme.colorScheme.onPrimary,
                        style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
                }
                Spacer(Modifier.width(14.dp))
                Column(Modifier.weight(1f)) {
                    Text(c.name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold,
                        maxLines = 2, overflow = TextOverflow.Ellipsis)
                    c.customerId?.let { Text("ID $it", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                    Spacer(Modifier.height(4.dp))
                    StatusBadge(c.status)
                }
            }
            Spacer(Modifier.height(12.dp))
            HorizontalDivider()
            Spacer(Modifier.height(4.dp))
            c.pkg?.let { p ->
                Field("Paket", p.name + (p.speed?.takeIf { it.isNotBlank() }?.let { " · $it" } ?: ""))
                Field("Biaya", "${rupiah(p.price)} / bulan")
            }
            (c.whatsapp ?: c.phone)?.takeIf { it.isNotBlank() }?.let { Field("WhatsApp", it) }
            c.email?.takeIf { it.isNotBlank() }?.let { Field("Email", it) }
            c.address?.takeIf { it.isNotBlank() }?.let { Field("Alamat", it) }
            c.zone?.name?.takeIf { it.isNotBlank() }?.let { Field("Area", it) }
            c.joinDate?.let { Field("Pelanggan sejak", formatDate(it)) }
            c.billingDate?.takeIf { it.isNotBlank() }?.let { Field("Tanggal tagihan", "Setiap tanggal $it") }
            if (c.points > 0) Field("Poin", c.points.toString())
        }
    }
}

@Composable
private fun Field(label: String, value: String) {
    Row(Modifier.fillMaxWidth().padding(vertical = 5.dp)) {
        Text(label, Modifier.width(120.dp), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Text(value, Modifier.weight(1f), style = MaterialTheme.typography.bodyMedium)
    }
}

private fun initials(name: String): String =
    name.trim().split(Regex("\\s+")).filter { it.isNotEmpty() }.take(2).joinToString("") { it.first().uppercase() }.ifEmpty { "?" }

@Composable
private fun MenuGroup(title: String, content: @Composable () -> Unit) {
    Column {
        Text(title, style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onSurfaceVariant,
            modifier = Modifier.padding(start = 4.dp, bottom = 6.dp))
        Card(
            shape = RoundedCornerShape(16.dp),
            colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
            elevation = CardDefaults.cardElevation(1.dp),
            modifier = Modifier.fillMaxWidth(),
        ) { Column { content() } }
    }
}

@Composable
private fun MenuRow(icon: ImageVector, label: String, subtitle: String? = null, tint: Color? = null, onClick: () -> Unit) {
    Row(
        Modifier.fillMaxWidth().clickable(onClick = onClick).padding(horizontal = 16.dp, vertical = 14.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(icon, null, tint = tint ?: MaterialTheme.colorScheme.primary)
        Spacer(Modifier.width(14.dp))
        Column(Modifier.weight(1f)) {
            Text(label, style = MaterialTheme.typography.bodyLarge)
            subtitle?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
        }
        Icon(Icons.AutoMirrored.Outlined.KeyboardArrowRight, null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

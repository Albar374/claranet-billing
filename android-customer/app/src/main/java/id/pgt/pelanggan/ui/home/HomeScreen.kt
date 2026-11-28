package id.pgt.pelanggan.ui.home

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.pager.HorizontalPager
import androidx.compose.foundation.pager.rememberPagerState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.ArrowForward
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material.icons.automirrored.outlined.Chat
import androidx.compose.material.icons.outlined.Campaign
import androidx.compose.material.icons.outlined.ConfirmationNumber
import androidx.compose.material.icons.outlined.DataUsage
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.Stars
import androidx.compose.material.icons.outlined.Headset
import androidx.compose.material.icons.outlined.NetworkCheck
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.Timer
import androidx.compose.material.icons.automirrored.outlined.ReceiptLong
import androidx.compose.material.icons.outlined.Router
import androidx.compose.material.icons.outlined.Speed
import androidx.compose.material.icons.outlined.SwapVert
import androidx.compose.material.icons.outlined.TaskAlt
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import coil.compose.AsyncImage
import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.data.Announcement
import id.pgt.pelanggan.data.CoreApi
import id.pgt.pelanggan.data.Dashboard
import id.pgt.pelanggan.data.InvoiceSummary
import id.pgt.pelanggan.data.Slide
import id.pgt.pelanggan.ui.account.AppConfigRepo
import id.pgt.pelanggan.ui.account.AppFeatures
import id.pgt.pelanggan.ui.fup.FupResponse
import id.pgt.pelanggan.ui.fup.fupProgress
import id.pgt.pelanggan.ui.fup.fupSummary
import id.pgt.pelanggan.ui.fup.loadFup
import id.pgt.pelanggan.ui.loyalty.PoinResponse
import id.pgt.pelanggan.ui.loyalty.formatPoin
import id.pgt.pelanggan.ui.loyalty.loadPoin
import id.pgt.pelanggan.ui.prepaid.PrepaidResponse
import id.pgt.pelanggan.ui.prepaid.loadPrepaid
import id.pgt.pelanggan.ui.prepaid.prepaidCountdown
import id.pgt.pelanggan.ui.quality.QualityResponse
import id.pgt.pelanggan.ui.quality.loadQuality
import id.pgt.pelanggan.ui.quality.qualityScoreColor
import id.pgt.pelanggan.ui.quality.qualityStatusText
import id.pgt.pelanggan.ui.common.Brand
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.ResultView
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.StatusBadge
import id.pgt.pelanggan.ui.common.formatDate
import id.pgt.pelanggan.ui.common.formatMonth
import id.pgt.pelanggan.ui.common.greeting
import id.pgt.pelanggan.ui.common.openUrl
import id.pgt.pelanggan.ui.common.plainText
import id.pgt.pelanggan.ui.common.rememberLoader
import id.pgt.pelanggan.ui.common.rupiah
import id.pgt.pelanggan.ui.nav.Routes
import id.pgt.pelanggan.ui.nav.navigateTab
import kotlinx.coroutines.async
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.delay

private data class HomeData(val dashboard: Dashboard, val slides: List<Slide>, val announcements: List<Announcement>)

private data class QuickAction(val label: String, val icon: ImageVector, val route: String, val tab: Boolean = false)

private val quickActions = listOf(
    QuickAction("Tagihan", Icons.AutoMirrored.Outlined.ReceiptLong, Routes.INVOICES, tab = true),
    QuickAction("Saldo", Icons.Outlined.AccountBalanceWallet, Routes.WALLET),
    QuickAction("Lapor", Icons.Outlined.ConfirmationNumber, Routes.NEW_TICKET),
    QuickAction("Perangkat", Icons.Outlined.Router, Routes.DEVICE, tab = true),
    QuickAction("Speed Boost", Icons.Outlined.Speed, Routes.BOOST),
    QuickAction("Ubah Paket", Icons.Outlined.SwapVert, Routes.UPGRADE),
    QuickAction("Gangguan", Icons.Outlined.WarningAmber, Routes.OUTAGE),
    QuickAction("Kontrak", Icons.Outlined.Description, Routes.CONTRACT),
)

@Composable
fun HomeScreen(nav: NavController) {
    val app = PelangganApp.instance
    val loader = rememberLoader {
        coroutineScope {
            val slides = async { runCatching { CoreApi.slides() }.getOrDefault(emptyList()) }
            val ann = async { runCatching { CoreApi.announcements() }.getOrDefault(emptyList()) }
            val dash = CoreApi.dashboard()
            app.updateCustomer(dash.customer)
            HomeData(dash, slides.await(), ann.await())
        }
    }
    // Kartu Chat CS hanya bila app-config features.chat aktif (server lama / gagal → tersembunyi).
    // Kartu Kualitas Koneksi & Paket Prabayar (sejak 1.3.0) idem: features.quality / features.prepaid.
    var features by remember { mutableStateOf(AppConfigRepo.peek()?.features ?: AppFeatures()) }
    LaunchedEffect(Unit) {
        features = runCatching { AppConfigRepo.get() }.getOrNull()?.features ?: AppFeatures()
    }
    val chatOn = features.chat
    // Ringkasan kartu; dimuat ulang bersama tarik-untuk-muat-ulang Beranda. Gagal / fitur mati → kartu tetap generik / tersembunyi.
    var quality by remember { mutableStateOf<QualityResponse?>(null) }
    var prepaid by remember { mutableStateOf<PrepaidResponse?>(null) }
    LaunchedEffect(features.quality, loader.result) {
        if (features.quality && loader.result != null) quality = runCatching { loadQuality() }.getOrNull() ?: quality
    }
    LaunchedEffect(features.prepaid, loader.result) {
        if (features.prepaid && loader.result != null) prepaid = runCatching { loadPrepaid() }.getOrNull() ?: prepaid
    }
    // Sejak 1.4.0: kartu Kuota (FUP) & Poin Loyalitas — features.fup / features.loyalty.
    var fup by remember { mutableStateOf<FupResponse?>(null) }
    var poin by remember { mutableStateOf<PoinResponse?>(null) }
    LaunchedEffect(features.fup, loader.result) {
        if (features.fup && loader.result != null) fup = runCatching { loadFup() }.getOrNull() ?: fup
    }
    LaunchedEffect(features.loyalty, loader.result) {
        if (features.loyalty && loader.result != null) poin = runCatching { loadPoin() }.getOrNull() ?: poin
    }
    fun go(a: QuickAction) {
        if (a.tab) nav.navigateTab(a.route) else nav.navigate(a.route)
    }

    Box(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background)) {
        ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.fillMaxSize().statusBarsPadding()) { data ->
            RefreshBox(loader.refreshing, onRefresh = { loader.reload(silent = true) }, modifier = Modifier.fillMaxSize()) {
                LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(bottom = 24.dp)) {
                    item { Header(data.dashboard, onNotif = { nav.navigate(Routes.NOTIFICATIONS) }) }
                    item {
                        Column(Modifier.padding(horizontal = 16.dp).padding(top = 16.dp), verticalArrangement = Arrangement.spacedBy(16.dp)) {
                            val unpaid = data.dashboard.recentInvoices.firstOrNull { it.isUnpaid }
                            UnpaidCard(unpaid, data.dashboard.stats.unpaid) {
                                if (unpaid != null) nav.navigate(Routes.invoiceDetail(unpaid.id))
                                else nav.navigateTab(Routes.INVOICES)
                            }
                            TicketsCard(data.dashboard.stats.tickets) {
                                nav.navigateTab(Routes.TICKETS)
                            }
                            if (features.prepaid && prepaid?.enabled != false) PrepaidCard(prepaid) { nav.navigate(Routes.PREPAID) }
                            if (features.fup && fup?.let { it.enabled && (it.hasFup || it.night != null) } != false) FupCard(fup) { nav.navigate(Routes.FUP) }
                            if (features.quality && quality?.enabled != false) QualityCard(quality) { nav.navigate(Routes.QUALITY) }
                            if (features.loyalty && poin?.enabled != false) PoinCard(poin) { nav.navigate(Routes.POIN) }
                            if (chatOn) ChatCard { nav.navigate(Routes.CHAT) }
                            QuickGrid(::go)
                            if (data.slides.isNotEmpty()) Slides(data.slides)
                            AnnouncementsPreview(data.announcements) { nav.navigate(Routes.ANNOUNCEMENTS) }
                            TextButton(onClick = { nav.navigate(Routes.CONTACT) }, modifier = Modifier.fillMaxWidth()) {
                                Icon(Icons.Outlined.Headset, null, Modifier.size(18.dp))
                                Spacer(Modifier.width(6.dp))
                                Text("Butuh bantuan? Hubungi kami")
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun Header(d: Dashboard, onNotif: () -> Unit) {
    val c = d.customer
    Column(
        Modifier.fillMaxWidth()
            .background(Brush.verticalGradient(listOf(Brand.primary, Brand.primaryDark)), RoundedCornerShape(bottomStart = 28.dp, bottomEnd = 28.dp))
            .statusBarsPadding().padding(horizontal = 20.dp).padding(top = 12.dp, bottom = 24.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text("${greeting()},", color = Color.White.copy(alpha = 0.85f), style = MaterialTheme.typography.bodyMedium)
                Text(c.name, color = Color.White, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold,
                    maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            IconButton(onClick = onNotif) { Icon(Icons.Outlined.Notifications, "Notifikasi", tint = Color.White) }
        }
        Spacer(Modifier.height(16.dp))
        Column(Modifier.fillMaxWidth().background(Color.White.copy(alpha = 0.14f), RoundedCornerShape(16.dp)).padding(14.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text("ID ${c.customerId ?: c.id}", color = Color.White.copy(alpha = 0.85f), style = MaterialTheme.typography.labelMedium,
                    modifier = Modifier.weight(1f))
                StatusBadge(c.status)
            }
            Spacer(Modifier.height(6.dp))
            Text(c.pkg?.name ?: "Belum ada paket", color = Color.White, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
            val sub = listOfNotNull(
                c.pkg?.speed?.takeIf { it.isNotBlank() }?.let { if (it.any(Char::isLetter)) it else "$it Mbps" },
                c.pkg?.price?.takeIf { it > 0 }?.let { rupiah(it) + "/bulan" },
            ).joinToString(" · ")
            if (sub.isNotBlank()) Text(sub, color = Color.White.copy(alpha = 0.85f), style = MaterialTheme.typography.bodySmall)
        }
    }
}

@Composable
private fun UnpaidCard(inv: InvoiceSummary?, unpaidCount: Int, onClick: () -> Unit) {
    SectionCard(onClick = onClick) {
        if (inv == null) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(Icons.Outlined.TaskAlt, null, tint = Color(0xFF16A34A))
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Text("Tidak ada tagihan", fontWeight = FontWeight.SemiBold)
                    Text("Semua tagihan Anda sudah lunas. Terima kasih!", style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
            return@SectionCard
        }
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text("Tagihan ${formatMonth(inv.periodStart ?: inv.createdAt)}", style = MaterialTheme.typography.labelLarge,
                color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.weight(1f))
            StatusBadge(inv.status)
        }
        Spacer(Modifier.height(6.dp))
        Text(rupiah(inv.totalAmount - inv.paidAmount), style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold)
        inv.dueDate?.let {
            Text("Jatuh tempo ${formatDate(it)}", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        if (unpaidCount > 1) Text("$unpaidCount tagihan belum dibayar", style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.error)
        Spacer(Modifier.height(12.dp))
        Button(onClick = onClick, modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(12.dp)) { Text("Bayar") }
    }
}

@Composable
private fun TicketsCard(count: Int, onClick: () -> Unit) {
    SectionCard(onClick = onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(40.dp).background(MaterialTheme.colorScheme.primaryContainer, CircleShape), contentAlignment = Alignment.Center) {
                Icon(Icons.Outlined.ConfirmationNumber, null, tint = MaterialTheme.colorScheme.onPrimaryContainer)
            }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(if (count > 0) "$count tiket aktif" else "Tidak ada tiket aktif", fontWeight = FontWeight.SemiBold)
                Text(if (count > 0) "Pantau progres penanganan laporan Anda" else "Ada kendala? Laporkan lewat menu Tiket",
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            Icon(Icons.AutoMirrored.Outlined.ArrowForward, null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

@Composable
private fun QualityCard(q: QualityResponse?, onClick: () -> Unit) {
    SectionCard(onClick = onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            val score = q?.score
            Box(Modifier.size(40.dp).background(MaterialTheme.colorScheme.primaryContainer, CircleShape), contentAlignment = Alignment.Center) {
                if (score != null) Text("${score.toInt()}", fontWeight = FontWeight.Bold, color = qualityScoreColor(score))
                else Icon(Icons.Outlined.NetworkCheck, null, tint = MaterialTheme.colorScheme.onPrimaryContainer)
            }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text("Kualitas Koneksi", fontWeight = FontWeight.SemiBold)
                val sub = if (q == null) "Cek skor, putus-sambung & pemakaian 7 hari"
                else listOfNotNull(
                    qualityStatusText(q.status),
                    q.label?.takeIf { it.isNotBlank() },
                    if (q.disconnects7d > 0) "${q.disconnects7d}x putus (7 hari)" else null,
                ).joinToString(" · ")
                Text(sub, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                if (q?.openIncident != null) Text("Ada gangguan di area Anda", style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.error)
            }
            Icon(Icons.AutoMirrored.Outlined.ArrowForward, null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

@Composable
private fun PrepaidCard(p: PrepaidResponse?, onClick: () -> Unit) {
    SectionCard(onClick = onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(40.dp).background(MaterialTheme.colorScheme.primaryContainer, CircleShape), contentAlignment = Alignment.Center) {
                Icon(Icons.Outlined.Timer, null, tint = MaterialTheme.colorScheme.onPrimaryContainer)
            }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                val a = p?.active
                Text(a?.productName ?: "Paket Prabayar", fontWeight = FontWeight.SemiBold)
                val sub = when {
                    p == null -> "Lihat masa aktif & beli paket dari saldo"
                    a == null -> "Tidak ada paket aktif — beli paket sekarang"
                    else -> prepaidCountdown(a.expiresAt, a.daysLeft) ?: "Paket aktif"
                }
                val warn = p != null && (a == null || (a.daysLeft ?: 99) <= 1)
                Text(sub, style = MaterialTheme.typography.bodySmall,
                    color = if (warn) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.onSurfaceVariant)
            }
            Icon(Icons.AutoMirrored.Outlined.ArrowForward, null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

@Composable
private fun FupCard(f: FupResponse?, onClick: () -> Unit) {
    SectionCard(onClick = onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(40.dp).background(MaterialTheme.colorScheme.primaryContainer, CircleShape), contentAlignment = Alignment.Center) {
                Icon(Icons.Outlined.DataUsage, null, tint = MaterialTheme.colorScheme.onPrimaryContainer)
            }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text("Kuota Internet", fontWeight = FontWeight.SemiBold)
                Text(f?.let { fupSummary(it) } ?: "Pantau pemakaian kuota & Night Boost",
                    style = MaterialTheme.typography.bodySmall,
                    color = if (f?.throttled == true) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.onSurfaceVariant)
                val p = f?.let { fupProgress(it) }
                if (p != null) {
                    Spacer(Modifier.height(6.dp))
                    LinearProgressIndicator(
                        progress = { p },
                        modifier = Modifier.fillMaxWidth().height(6.dp).clip(RoundedCornerShape(3.dp)),
                        color = if (f?.throttled == true || p >= 0.8f) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.primary,
                        trackColor = MaterialTheme.colorScheme.surfaceVariant,
                    )
                }
            }
            Spacer(Modifier.width(8.dp))
            Icon(Icons.AutoMirrored.Outlined.ArrowForward, null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

@Composable
private fun PoinCard(p: PoinResponse?, onClick: () -> Unit) {
    SectionCard(onClick = onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(40.dp).background(MaterialTheme.colorScheme.primaryContainer, CircleShape), contentAlignment = Alignment.Center) {
                Icon(Icons.Outlined.Stars, null, tint = MaterialTheme.colorScheme.onPrimaryContainer)
            }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(if (p != null) "${formatPoin(p.balance)} poin" else "Poin Loyalitas", fontWeight = FontWeight.SemiBold)
                val exp = p?.expiring?.takeIf { it.points > 0 }
                Text(
                    when {
                        exp != null -> "${formatPoin(exp.points)} poin segera kedaluwarsa" + (exp.at?.let { " (${formatDate(it)})" } ?: "")
                        else -> "Tukar poin dengan saldo, Speed Boost, atau potongan tagihan"
                    },
                    style = MaterialTheme.typography.bodySmall,
                    color = if (exp != null) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
            Icon(Icons.AutoMirrored.Outlined.ArrowForward, null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

@Composable
private fun ChatCard(onClick: () -> Unit) {
    SectionCard(onClick = onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(40.dp).background(MaterialTheme.colorScheme.primaryContainer, CircleShape), contentAlignment = Alignment.Center) {
                Icon(Icons.AutoMirrored.Outlined.Chat, null, tint = MaterialTheme.colorScheme.onPrimaryContainer)
            }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text("Chat CS", fontWeight = FontWeight.SemiBold)
                Text("Tanya tagihan, gangguan & paket — dijawab cepat, bisa lanjut ke CS",
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            Icon(Icons.AutoMirrored.Outlined.ArrowForward, null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

@Composable
private fun QuickGrid(onClick: (QuickAction) -> Unit) {
    SectionCard {
        quickActions.chunked(4).forEachIndexed { i, row ->
            if (i > 0) Spacer(Modifier.height(12.dp))
            Row(Modifier.fillMaxWidth()) {
                row.forEach { a ->
                    Column(
                        Modifier.weight(1f).clip(RoundedCornerShape(12.dp)).clickable { onClick(a) }.padding(vertical = 6.dp),
                        horizontalAlignment = Alignment.CenterHorizontally,
                    ) {
                        Box(Modifier.size(44.dp).background(MaterialTheme.colorScheme.primaryContainer, RoundedCornerShape(14.dp)),
                            contentAlignment = Alignment.Center) {
                            Icon(a.icon, null, tint = MaterialTheme.colorScheme.onPrimaryContainer)
                        }
                        Spacer(Modifier.height(6.dp))
                        Text(a.label, style = MaterialTheme.typography.labelSmall, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    }
                }
                repeat(4 - row.size) { Spacer(Modifier.weight(1f)) }
            }
        }
    }
}

@Composable
private fun Slides(slides: List<Slide>) {
    val context = LocalContext.current
    val pager = rememberPagerState { slides.size }
    if (slides.size > 1) LaunchedEffect(pager) {
        while (true) {
            delay(5000)
            pager.animateScrollToPage((pager.currentPage + 1) % slides.size)
        }
    }
    Column {
        HorizontalPager(pager, pageSpacing = 12.dp) { i ->
            val s = slides[i]
            val bg = s.bgColor?.let { runCatching { Color(android.graphics.Color.parseColor(it)) }.getOrNull() } ?: Brand.primary
            Box(
                Modifier.fillMaxWidth().aspectRatio(2.2f).clip(RoundedCornerShape(16.dp)).background(bg)
                    .clickable(enabled = !s.buttonUrl.isNullOrBlank()) { s.buttonUrl?.let { openUrl(context, it) } },
            ) {
                if (s.imageUrl != null) {
                    AsyncImage(s.imageUrl, contentDescription = s.title, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxSize())
                } else {
                    Column(Modifier.align(Alignment.CenterStart).padding(18.dp)) {
                        s.title?.let { Text(it, color = Color.White, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold) }
                        s.subtitle?.let { Text(it, color = Color.White.copy(alpha = 0.9f), style = MaterialTheme.typography.bodySmall, maxLines = 2) }
                        s.buttonText?.takeIf { !s.buttonUrl.isNullOrBlank() }?.let {
                            Spacer(Modifier.height(8.dp))
                            Button(onClick = { openUrl(context, s.buttonUrl!!) }, contentPadding = PaddingValues(horizontal = 14.dp, vertical = 4.dp),
                                colors = ButtonDefaults.buttonColors(containerColor = Color.White, contentColor = bg)) { Text(it) }
                        }
                    }
                }
            }
        }
        if (slides.size > 1) Row(Modifier.fillMaxWidth().padding(top = 8.dp), horizontalArrangement = Arrangement.Center) {
            repeat(slides.size) { i ->
                Box(Modifier.padding(horizontal = 3.dp).size(if (i == pager.currentPage) 8.dp else 6.dp).background(
                    if (i == pager.currentPage) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.outlineVariant, CircleShape))
            }
        }
    }
}

@Composable
private fun AnnouncementsPreview(items: List<Announcement>, onAll: () -> Unit) {
    if (items.isEmpty()) return
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Outlined.Campaign, null, tint = MaterialTheme.colorScheme.primary)
            Spacer(Modifier.width(8.dp))
            Text("Pengumuman", fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
            TextButton(onClick = onAll) { Text("Lihat semua") }
        }
        items.take(3).forEachIndexed { i, a ->
            if (i > 0) Spacer(Modifier.height(10.dp))
            Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(8.dp)).clickable(onClick = onAll).padding(vertical = 4.dp)) {
                Text(a.title, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis)
                a.body?.let {
                    Text(plainText(it), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                        maxLines = 2, overflow = TextOverflow.Ellipsis)
                }
                a.publishedAt?.let { Text(formatDate(it), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.outline) }
            }
        }
    }
}

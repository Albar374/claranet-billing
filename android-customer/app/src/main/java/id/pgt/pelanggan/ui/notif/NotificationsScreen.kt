package id.pgt.pelanggan.ui.notif

import android.content.Context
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
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.ReceiptLong
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material.icons.outlined.Bolt
import androidx.compose.material.icons.outlined.ConfirmationNumber
import androidx.compose.material.icons.outlined.DataUsage
import androidx.compose.material.icons.outlined.DoneAll
import androidx.compose.material.icons.outlined.Engineering
import androidx.compose.material.icons.outlined.NetworkCheck
import androidx.compose.material.icons.outlined.Timer
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.NotificationsNone
import androidx.compose.material.icons.outlined.Stars
import androidx.compose.material.icons.outlined.SwapVert
import androidx.compose.material.icons.outlined.ThumbUp
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.safeCall
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.EmptyBox
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.ResultView
import id.pgt.pelanggan.ui.common.formatDateTime
import id.pgt.pelanggan.ui.common.openUrl
import id.pgt.pelanggan.ui.common.toast
import id.pgt.pelanggan.ui.nav.Routes
import id.pgt.pelanggan.ui.nav.navigateTab
import kotlinx.coroutines.launch
import java.time.Instant

@Composable
fun NotificationsScreen(nav: NavController) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()

    var result by remember { mutableStateOf<ApiResult<Unit>?>(null) }
    var items by remember { mutableStateOf<List<AppNotification>>(emptyList()) }
    var unread by remember { mutableIntStateOf(0) }
    var page by remember { mutableIntStateOf(1) }
    var lastPage by remember { mutableIntStateOf(1) }
    var refreshing by remember { mutableStateOf(false) }
    var loadingMore by remember { mutableStateOf(false) }

    suspend fun loadFirst(silent: Boolean) {
        if (silent) refreshing = true else result = null
        when (val r = safeCall { NotifApi.list(1) }) {
            is ApiResult.Success -> {
                items = r.data.data; unread = r.data.unreadCount
                page = r.data.meta.currentPage; lastPage = r.data.meta.lastPage
                result = ApiResult.Success(Unit)
            }
            is ApiResult.Error -> if (silent && result is ApiResult.Success) toast(context, r.message) else result = r
        }
        refreshing = false
    }
    LaunchedEffect(Unit) { loadFirst(false) }

    fun markLocal(id: Long) {
        val now = Instant.now().toString()
        if (items.any { it.id == id && it.unread }) {
            items = items.map { if (it.id == id) it.copy(readAt = now) else it }
            unread = (unread - 1).coerceAtLeast(0)
        }
    }

    AppScaffold(
        "Notifikasi", nav,
        actions = {
            if (unread > 0) TextButton(onClick = {
                scope.launch {
                    when (val r = safeCall { NotifApi.markAllRead() }) {
                        is ApiResult.Success -> {
                            val now = Instant.now().toString()
                            items = items.map { if (it.unread) it.copy(readAt = now) else it }
                            unread = 0
                        }
                        is ApiResult.Error -> toast(context, r.message)
                    }
                }
            }) {
                Icon(Icons.Outlined.DoneAll, null, Modifier.size(18.dp))
                Spacer(Modifier.width(4.dp))
                Text("Tandai semua dibaca")
            }
        },
    ) { pad ->
        ResultView(result, retry = { scope.launch { loadFirst(false) } }, modifier = Modifier.padding(pad).fillMaxSize()) {
            RefreshBox(refreshing, { scope.launch { loadFirst(true) } }, Modifier.padding(pad).fillMaxSize()) {
                LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(bottom = 24.dp)) {
                    if (items.isEmpty()) item("empty") {
                        EmptyBox("Belum ada notifikasi.", Icons.Outlined.NotificationsNone, Modifier.fillMaxWidth().padding(top = 64.dp))
                    }
                    items(items, key = { it.id }) { n ->
                        NotificationRow(n) {
                            if (n.unread) {
                                markLocal(n.id)
                                scope.launch { safeCall { NotifApi.markRead(n.id) } }
                            }
                            openNotification(nav, context, n)
                        }
                        HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant.copy(alpha = 0.5f))
                    }
                    if (page < lastPage) item("more") {
                        Box(Modifier.fillMaxWidth().padding(12.dp), contentAlignment = Alignment.Center) {
                            if (loadingMore) CircularProgressIndicator(Modifier.size(24.dp))
                            else TextButton(onClick = {
                                loadingMore = true
                                scope.launch {
                                    when (val r = safeCall { NotifApi.list(page + 1) }) {
                                        is ApiResult.Success -> {
                                            items = items + r.data.data.filter { n -> items.none { it.id == n.id } }
                                            page = r.data.meta.currentPage; lastPage = r.data.meta.lastPage
                                            unread = r.data.unreadCount
                                        }
                                        is ApiResult.Error -> toast(context, r.message)
                                    }
                                    loadingMore = false
                                }
                            }) { Text("Muat lebih banyak") }
                        }
                    }
                }
            }
        }
    }
}

private fun iconFor(type: String?): ImageVector = when {
    type == null -> Icons.Outlined.Notifications
    type.startsWith("invoice") || type == "payment_matched" -> Icons.AutoMirrored.Outlined.ReceiptLong
    type.startsWith("ticket_tech") -> Icons.Outlined.Engineering
    type.startsWith("ticket") || type == "progress_added" -> Icons.Outlined.ConfirmationNumber
    type == "wallet" -> Icons.Outlined.AccountBalanceWallet
    type == "survey" -> Icons.Outlined.ThumbUp
    type == "incident" -> Icons.Outlined.WarningAmber
    type == "boost" -> Icons.Outlined.Bolt
    type == "package_change" -> Icons.Outlined.SwapVert
    type.startsWith("quality") -> Icons.Outlined.NetworkCheck
    type.startsWith("prepaid") -> Icons.Outlined.Timer
    type.startsWith("fup") -> Icons.Outlined.DataUsage
    type.startsWith("poin") || type.startsWith("loyalty") -> Icons.Outlined.Stars
    else -> Icons.Outlined.Notifications
}

private val TICKET_ID = Regex("/tiket/(\\d+)")
private val INVOICE_ID = Regex("/tagihan/(\\d+)")

/** Arahkan ke layar native sesuai `type` (dan id di `url` bila ada); selain itu buka `url` di browser. */
private fun openNotification(nav: NavController, context: Context, n: AppNotification) {
    val type = n.type.orEmpty()
    val url = n.url.orEmpty()
    when {
        type.startsWith("ticket") || type == "progress_added" -> {
            val id = TICKET_ID.find(url)?.groupValues?.get(1)?.toLongOrNull()
            if (id != null) nav.navigate(Routes.ticketDetail(id)) else nav.navigateTab(Routes.TICKETS)
        }
        type.startsWith("invoice") || type == "payment_matched" -> {
            val id = INVOICE_ID.find(url)?.groupValues?.get(1)?.toLongOrNull()
            if (id != null) nav.navigate(Routes.invoiceDetail(id)) else nav.navigateTab(Routes.INVOICES)
        }
        // Survei menunggu ditampilkan native di atas daftar tiket.
        type == "survey" -> nav.navigateTab(Routes.TICKETS)
        type == "wallet" -> nav.navigate(Routes.WALLET)
        type == "incident" -> nav.navigate(Routes.OUTAGE)
        type == "boost" -> nav.navigate(Routes.BOOST)
        type == "package_change" -> nav.navigate(Routes.UPGRADE)
        type.startsWith("quality") -> nav.navigate(Routes.QUALITY)
        type.startsWith("prepaid") -> nav.navigate(Routes.PREPAID)
        type.startsWith("fup") -> nav.navigate(Routes.FUP)
        type.startsWith("poin") || type.startsWith("loyalty") -> nav.navigate(Routes.POIN)
        url.isNotBlank() -> openUrl(context, url)
    }
}

@Composable
private fun NotificationRow(n: AppNotification, onClick: () -> Unit) {
    val bg = if (n.unread) MaterialTheme.colorScheme.primaryContainer.copy(alpha = 0.35f) else MaterialTheme.colorScheme.background
    Row(
        Modifier.fillMaxWidth().background(bg).clickable(onClick = onClick).padding(horizontal = 16.dp, vertical = 12.dp),
        verticalAlignment = Alignment.Top,
    ) {
        Box(
            Modifier.size(40.dp).background(MaterialTheme.colorScheme.primaryContainer, CircleShape),
            contentAlignment = Alignment.Center,
        ) { Icon(iconFor(n.type), null, tint = MaterialTheme.colorScheme.onPrimaryContainer, modifier = Modifier.size(22.dp)) }
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(
                n.title ?: "Notifikasi", style = MaterialTheme.typography.titleSmall,
                fontWeight = if (n.unread) FontWeight.Bold else FontWeight.Medium, maxLines = 2, overflow = TextOverflow.Ellipsis,
            )
            if (!n.body.isNullOrBlank()) {
                Spacer(Modifier.height(2.dp))
                Text(n.body, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                    maxLines = 3, overflow = TextOverflow.Ellipsis)
            }
            Spacer(Modifier.height(4.dp))
            Text(formatDateTime(n.createdAt), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        if (n.unread) {
            Spacer(Modifier.width(8.dp))
            Box(Modifier.padding(top = 6.dp).size(10.dp).background(MaterialTheme.colorScheme.primary, CircleShape))
        }
    }
}

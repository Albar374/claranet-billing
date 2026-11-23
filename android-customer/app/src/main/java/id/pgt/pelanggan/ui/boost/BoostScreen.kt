package id.pgt.pelanggan.ui.boost

import androidx.compose.foundation.background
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
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material.icons.outlined.Bolt
import androidx.compose.material.icons.outlined.Speed
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.safeCall
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.Brand
import id.pgt.pelanggan.ui.common.EmptyBox
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.ResultView
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.StatusBadge
import id.pgt.pelanggan.ui.common.formatDateTime
import id.pgt.pelanggan.ui.common.rememberLoader
import id.pgt.pelanggan.ui.common.rupiah
import id.pgt.pelanggan.ui.common.toast
import id.pgt.pelanggan.ui.nav.Routes
import kotlinx.coroutines.async
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

private data class BoostData(val index: BoostIndex, val history: BoostHistory?)

@Composable
fun BoostScreen(nav: NavController) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val loader = rememberLoader {
        coroutineScope {
            val h = async { runCatching { BoostApi.history(1) }.getOrNull() }
            BoostData(BoostApi.index(), h.await())
        }
    }
    var confirm by remember { mutableStateOf<BoostProduct?>(null) }
    var buyingId by remember { mutableStateOf<Long?>(null) }

    // Riwayat halaman berikutnya (halaman 1 ikut loader).
    val more = remember { mutableStateListOf<BoostRecord>() }
    var page by remember { mutableStateOf(1) }
    var loadingMore by remember { mutableStateOf(false) }

    AppScaffold("Speed Boost", nav) { pad ->
        ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.padding(pad).fillMaxSize()) { data ->
            val idx = data.index
            RefreshBox(loader.refreshing, { more.clear(); page = 1; loader.reload(silent = true) }, Modifier.fillMaxSize()) {
                if (!idx.enabled) {
                    LazyColumn(Modifier.fillMaxSize()) {
                        item { EmptyBox("Fitur Speed Boost belum tersedia untuk akun Anda.", Icons.Outlined.Speed, Modifier.fillMaxWidth().padding(top = 48.dp)) }
                    }
                } else {
                val history = (data.history?.data.orEmpty()) + more
                val lastPage = data.history?.meta?.lastPage ?: 1
                LazyColumn(
                    Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    item { BalanceCard(idx.balance) { nav.navigate(Routes.WALLET) } }
                    idx.active?.let { a -> item { ActiveCard(a) { loader.reload(silent = true) } } }
                    item { SectionTitle("Pilih paket boost") }
                    if (idx.products.isEmpty()) item {
                        SectionCard { Text("Belum ada paket boost untuk paket internet Anda.", color = MaterialTheme.colorScheme.onSurfaceVariant) }
                    }
                    items(idx.products, key = { "p${it.id}" }) { p ->
                        ProductCard(p, busy = buyingId == p.id, balance = idx.balance,
                            onBuy = { confirm = p }, onTopUp = { nav.navigate(Routes.WALLET) })
                    }
                    if (history.isNotEmpty()) {
                        item { SectionTitle("Riwayat") }
                        items(history, key = { "h${it.id}" }) { HistoryRow(it) }
                        if (page < lastPage && data.history != null) item {
                            TextButton(
                                onClick = {
                                    if (loadingMore) return@TextButton
                                    loadingMore = true
                                    scope.launch {
                                        when (val r = safeCall { BoostApi.history(page + 1) }) {
                                            is ApiResult.Success -> { more.addAll(r.data.data); page += 1 }
                                            is ApiResult.Error -> toast(context, r.message)
                                        }
                                        loadingMore = false
                                    }
                                },
                                modifier = Modifier.fillMaxWidth(),
                            ) { Text(if (loadingMore) "Memuat..." else "Muat lebih banyak") }
                        }
                    }
                }
                }
            }
        }
    }

    confirm?.let { p ->
        AlertDialog(
            onDismissRequest = { confirm = null },
            icon = { Icon(Icons.Outlined.Bolt, null) },
            title = { Text("Beli ${p.name}?") },
            text = {
                Text(buildString {
                    p.speedLabel?.let { append("Kecepatan $it") }
                    p.durationLabel?.let { append(if (isEmpty()) "Durasi $it" else " selama $it") }
                    if (isNotEmpty()) append(".\n")
                    append("Harga ${p.priceLabel ?: rupiah(p.price)} dipotong dari saldo Anda. Boost langsung aktif dan kembali normal otomatis.")
                })
            },
            confirmButton = {
                Button(onClick = {
                    confirm = null
                    buyingId = p.id
                    scope.launch {
                        val r = safeCall { BoostApi.buy(p.id) }
                        buyingId = null
                        when (r) {
                            is ApiResult.Success -> toast(context, r.data.message ?: "Speed Boost aktif.")
                            is ApiResult.Error -> toast(context, r.message)
                        }
                        more.clear(); page = 1
                        loader.reload(silent = true)
                    }
                }) { Text("Beli") }
            },
            dismissButton = { TextButton(onClick = { confirm = null }) { Text("Batal") } },
        )
    }
}

@Composable
private fun SectionTitle(text: String) {
    Text(text, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold, modifier = Modifier.padding(top = 4.dp))
}

@Composable
private fun BalanceCard(balance: Double, onTopUp: () -> Unit) {
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Outlined.AccountBalanceWallet, null, tint = MaterialTheme.colorScheme.primary)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text("Saldo Anda", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(rupiah(balance), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
            }
            OutlinedButton(onClick = onTopUp) { Text("Top Up") }
        }
    }
}

@Composable
private fun ActiveCard(a: BoostRecord, onExpired: () -> Unit) {
    // Hitung mundur lokal dari remaining_seconds saat data dimuat.
    val loadedAt = remember(a.id, a.remainingSeconds) { System.currentTimeMillis() }
    var now by remember { mutableLongStateOf(System.currentTimeMillis()) }
    val left = (a.remainingSeconds - (now - loadedAt) / 1000).coerceAtLeast(0)
    LaunchedEffect(a.id, a.remainingSeconds) {
        while (true) {
            delay(1000)
            now = System.currentTimeMillis()
            if (a.remainingSeconds - (now - loadedAt) / 1000 <= 0) { onExpired(); break }
        }
    }
    Box(
        Modifier.fillMaxWidth()
            .background(Brush.linearGradient(listOf(Brand.primary, Brand.accent)), RoundedCornerShape(16.dp))
            .padding(16.dp),
    ) {
        Column {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.size(36.dp).background(Color.White.copy(alpha = 0.2f), CircleShape), contentAlignment = Alignment.Center) {
                    Icon(Icons.Outlined.Bolt, null, tint = Color.White)
                }
                Spacer(Modifier.width(10.dp))
                Column {
                    Text("Boost aktif", color = Color.White.copy(alpha = 0.85f), style = MaterialTheme.typography.bodySmall)
                    Text(a.name, color = Color.White, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                }
            }
            a.speedLabel?.let {
                Spacer(Modifier.height(8.dp))
                Text(it, color = Color.White, style = MaterialTheme.typography.bodyMedium)
            }
            Spacer(Modifier.height(12.dp))
            Text("Sisa waktu", color = Color.White.copy(alpha = 0.85f), style = MaterialTheme.typography.bodySmall)
            Text(countdown(left), color = Color.White, style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold)
            a.endsAt?.let { Text("Berakhir ${formatDateTime(it)}", color = Color.White.copy(alpha = 0.85f), style = MaterialTheme.typography.bodySmall) }
        }
    }
}

private fun countdown(secs: Long): String {
    val h = secs / 3600
    val m = (secs % 3600) / 60
    val s = secs % 60
    return if (h >= 24) "${h / 24} hari ${h % 24} jam" else "%02d:%02d:%02d".format(h, m, s)
}

@Composable
private fun ProductCard(p: BoostProduct, busy: Boolean, balance: Double, onBuy: () -> Unit, onTopUp: () -> Unit) {
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text(p.name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                val sub = listOfNotNull(p.speedLabel, p.durationLabel).joinToString(" · ")
                if (sub.isNotBlank()) Text(sub, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            Text(p.priceLabel ?: rupiah(p.price), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold,
                color = MaterialTheme.colorScheme.primary)
        }
        p.description?.takeIf { it.isNotBlank() }?.let {
            Spacer(Modifier.height(6.dp))
            Text(it, style = MaterialTheme.typography.bodySmall)
        }
        if (!p.canBuy && !p.reason.isNullOrBlank()) {
            Spacer(Modifier.height(6.dp))
            Text(p.reason, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.error)
        }
        Spacer(Modifier.height(10.dp))
        val lowBalance = balance < p.price
        if (!p.canBuy && lowBalance) {
            OutlinedButton(onClick = onTopUp, modifier = Modifier.fillMaxWidth()) { Text("Top Up Saldo") }
        } else {
            Button(onClick = onBuy, enabled = p.canBuy && !busy, modifier = Modifier.fillMaxWidth()) {
                if (busy) CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
                else Text("Beli")
            }
        }
    }
}

@Composable
private fun HistoryRow(r: BoostRecord) {
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text(r.name, style = MaterialTheme.typography.bodyLarge, fontWeight = FontWeight.Medium)
                Text(
                    listOfNotNull(r.speedLabel, formatDateTime(r.startsAt ?: r.createdAt).takeIf { it.isNotBlank() }).joinToString(" · "),
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
            Column(horizontalAlignment = Alignment.End) {
                Text(r.priceLabel ?: rupiah(r.price), style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.SemiBold)
                Spacer(Modifier.height(2.dp))
                StatusBadge(boostStatus(r.status), label = r.statusLabel)
            }
        }
    }
}

/** Status boost → kunci warna StatusBadge (label tetap dari server). */
private fun boostStatus(s: String): String = when (s) {
    "expired" -> "done"
    "failed" -> "cancelled"
    else -> s
}

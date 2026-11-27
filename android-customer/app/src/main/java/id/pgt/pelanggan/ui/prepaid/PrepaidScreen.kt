package id.pgt.pelanggan.ui.prepaid

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material.icons.outlined.Timer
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
import id.pgt.pelanggan.data.ApiException
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.safeCall
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.Brand
import id.pgt.pelanggan.ui.common.EmptyBox
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.ResultView
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.formatDateTime
import id.pgt.pelanggan.ui.common.rememberLoader
import id.pgt.pelanggan.ui.common.rupiah
import id.pgt.pelanggan.ui.common.toast
import id.pgt.pelanggan.ui.nav.Routes
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.time.Duration
import java.time.OffsetDateTime

/** Ambil data prabayar; server lama (404) / akses ditolak (403) → dianggap fitur mati. */
suspend fun loadPrepaid(): PrepaidResponse = try {
    PrepaidApi.prepaid()
} catch (e: ApiException) {
    if (e.code == 404 || e.code == 403) PrepaidResponse(enabled = false) else throw e
}

/** Sisa waktu menuju [expiresAt] (ISO) → "Sisa 3 hari 4 jam" / "Sisa 5 jam 12 menit" / "Masa aktif berakhir". */
fun prepaidCountdown(expiresAt: String?, daysLeft: Long?, nowMillis: Long = System.currentTimeMillis()): String? {
    val end = runCatching { OffsetDateTime.parse(expiresAt) }.getOrNull()
    if (end == null) return daysLeft?.let { if (it > 0) "Sisa $it hari" else "Berakhir hari ini" }
    val d = Duration.ofMillis(end.toInstant().toEpochMilli() - nowMillis)
    if (d.isNegative || d.isZero) return "Masa aktif berakhir"
    val days = d.toDays()
    val hours = d.toHours() % 24
    val mins = d.toMinutes() % 60
    return when {
        days > 0 -> "Sisa $days hari $hours jam"
        hours > 0 -> "Sisa $hours jam $mins menit"
        else -> "Sisa $mins menit"
    }
}

private val RP_AMOUNT = Regex("Rp\\s?([\\d.,]+)")

@Composable
fun PrepaidScreen(nav: NavController) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val loader = rememberLoader { loadPrepaid() }
    var confirm by remember { mutableStateOf<PrepaidProduct?>(null) }
    var buyingId by remember { mutableStateOf<Long?>(null) }
    /** Pesan + kekurangan saldo (422). */
    var shortfall by remember { mutableStateOf<Pair<String, Double>?>(null) }

    fun buy(p: PrepaidProduct, balance: Double) {
        buyingId = p.id
        scope.launch {
            val r = safeCall { PrepaidApi.buy(p.id) }
            buyingId = null
            when (r) {
                is ApiResult.Success -> {
                    toast(context, r.data.message ?: "Paket ${p.name} aktif.")
                    loader.reload(silent = true)
                }
                is ApiResult.Error -> if (r.code == 422) {
                    val parsed = RP_AMOUNT.find(r.message)?.groupValues?.get(1)?.filter(Char::isDigit)?.toDoubleOrNull()
                    val amount = parsed ?: (p.price - balance).coerceAtLeast(0.0)
                    shortfall = (r.message.takeIf { it.isNotBlank() } ?: "Saldo kurang ${rupiah(amount)}") to amount
                } else toast(context, r.message)
            }
        }
    }

    AppScaffold("Paket Prabayar", nav) { pad ->
        ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.padding(pad).fillMaxSize()) { data ->
            RefreshBox(loader.refreshing, { loader.reload(silent = true) }, Modifier.fillMaxSize()) {
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
                    verticalArrangement = Arrangement.spacedBy(16.dp),
                ) {
                    if (!data.enabled) {
                        EmptyBox("Paket prabayar belum tersedia untuk akun Anda.", Icons.Outlined.Timer,
                            Modifier.fillMaxWidth().padding(top = 48.dp))
                        return@Column
                    }
                    if (!data.isPrepaid) {
                        EmptyBox("Akun Anda berlangganan bulanan (pascabayar). Paket prabayar hanya untuk pelanggan prabayar.",
                            Icons.Outlined.Timer, Modifier.fillMaxWidth().padding(top = 48.dp))
                        return@Column
                    }
                    ActiveCard(data.active)
                    BalanceCard(data.balance) { nav.navigate(Routes.WALLET) }
                    Text("Pilih paket", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
                    if (data.products.isEmpty()) {
                        Text("Belum ada paket yang bisa dibeli. Hubungi kami untuk informasi paket.",
                            style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                    data.products.forEach { p ->
                        ProductCard(p, busy = buyingId == p.id, enabled = buyingId == null) { confirm = p }
                    }
                }
            }
            confirm?.let { p ->
                AlertDialog(
                    onDismissRequest = { confirm = null },
                    title = { Text("Beli ${p.name}?") },
                    text = {
                        Text(buildString {
                            append("Harga ${rupiah(p.price)} dibayar dari saldo (saldo Anda ${rupiah(data.balance)}).\n")
                            append("Masa aktif ${p.days} hari")
                            p.speed?.takeIf { it.isNotBlank() }?.let { append(", kecepatan $it") }
                            append(".")
                        })
                    },
                    confirmButton = { Button(onClick = { confirm = null; buy(p, data.balance) }) { Text("Ya, beli") } },
                    dismissButton = { TextButton(onClick = { confirm = null }) { Text("Batal") } },
                )
            }
        }
    }

    shortfall?.let { (msg, _) ->
        AlertDialog(
            onDismissRequest = { shortfall = null },
            title = { Text("Saldo tidak cukup") },
            text = { Text("${msg.trimEnd('.')}. Isi saldo terlebih dahulu, lalu beli paket lagi.") },
            confirmButton = {
                Button(onClick = { shortfall = null; nav.navigate(Routes.WALLET) }) {
                    Icon(Icons.Outlined.AccountBalanceWallet, null, Modifier.size(18.dp))
                    Spacer(Modifier.width(6.dp))
                    Text("Isi Saldo")
                }
            },
            dismissButton = { TextButton(onClick = { shortfall = null }) { Text("Nanti") } },
        )
    }
}

@Composable
private fun ActiveCard(a: PrepaidActive?) {
    if (a == null) {
        SectionCard {
            Text("Tidak ada paket aktif", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
            Text("Internet Anda tidak aktif. Beli paket di bawah untuk mengaktifkan kembali.",
                style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.error)
        }
        return
    }
    var now by remember { mutableLongStateOf(System.currentTimeMillis()) }
    LaunchedEffect(a.expiresAt) {
        while (true) {
            delay(30_000)
            now = System.currentTimeMillis()
        }
    }
    val countdown = prepaidCountdown(a.expiresAt, a.daysLeft, now)
    val urgent = (a.daysLeft ?: 99) <= 1
    Column(
        Modifier.fillMaxWidth()
            .background(Brush.linearGradient(listOf(Brand.primary, Brand.primaryDark)), RoundedCornerShape(16.dp))
            .padding(16.dp),
    ) {
        Text("Paket aktif", color = Color.White.copy(alpha = 0.85f), style = MaterialTheme.typography.labelMedium)
        Text(a.productName ?: "Paket prabayar", color = Color.White, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
        a.speed?.takeIf { it.isNotBlank() }?.let { Text(it, color = Color.White.copy(alpha = 0.9f), style = MaterialTheme.typography.bodyMedium) }
        Spacer(Modifier.height(12.dp))
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(36.dp).background(Color.White.copy(alpha = 0.18f), CircleShape), contentAlignment = Alignment.Center) {
                Icon(Icons.Outlined.Timer, null, tint = Color.White)
            }
            Spacer(Modifier.width(10.dp))
            Column {
                countdown?.let {
                    Text(it, color = if (urgent) Color(0xFFFDE68A) else Color.White, style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.SemiBold)
                }
                a.expiresAt?.let {
                    Text("Berlaku sampai ${formatDateTime(it)}", color = Color.White.copy(alpha = 0.85f), style = MaterialTheme.typography.bodySmall)
                }
            }
        }
    }
}

@Composable
private fun BalanceCard(balance: Double, onTopup: () -> Unit) {
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Outlined.AccountBalanceWallet, null, tint = MaterialTheme.colorScheme.primary)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text("Saldo", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(rupiah(balance), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
            }
            OutlinedButton(onClick = onTopup) { Text("Isi Saldo") }
        }
    }
}

@Composable
private fun ProductCard(p: PrepaidProduct, busy: Boolean, enabled: Boolean, onBuy: () -> Unit) {
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text(p.name.ifBlank { "Paket" }, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
                Text(
                    listOfNotNull(p.speed?.takeIf { it.isNotBlank() }, "${p.days} hari").joinToString(" · "),
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
                Spacer(Modifier.height(4.dp))
                Text(rupiah(p.price), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold,
                    color = MaterialTheme.colorScheme.primary)
            }
            Button(onClick = onBuy, enabled = enabled) {
                if (busy) CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
                else Text("Beli")
            }
        }
    }
}

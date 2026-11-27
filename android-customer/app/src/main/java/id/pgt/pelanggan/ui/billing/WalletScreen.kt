package id.pgt.pelanggan.ui.billing

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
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
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material.icons.outlined.ArrowDownward
import androidx.compose.material.icons.outlined.ArrowUpward
import androidx.compose.material.icons.outlined.HourglassTop
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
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
import id.pgt.pelanggan.ui.common.formatDateTime
import id.pgt.pelanggan.ui.common.openUrl
import id.pgt.pelanggan.ui.common.rupiah
import id.pgt.pelanggan.ui.common.toast
import id.pgt.pelanggan.ui.nav.Routes
import kotlinx.coroutines.launch

private val GreenIn = Color(0xFF15803D)
private val RedOut = Color(0xFFB91C1C)

@Composable
fun WalletScreen(nav: NavController) {
    val loader = rememberPagedLoader { page ->
        val r = BillingApi.wallet(page)
        Paged(r, r.transactions, r.meta)
    }
    val autoPay = rememberAutoPayState()
    LaunchedEffect(autoPay) { autoPay.reload() }
    // Kembali dari halaman pembayaran top up → halaman 1 menyinkronkan top up pending.
    OnResumeAgain { loader.reload(silent = true); autoPay.reload() }
    val listState = rememberLazyListState()
    val scope = rememberCoroutineScope()
    // Nominal top up diangkat ke sini agar tombol "Isi Saldo" di kartu Bayar Otomatis bisa mengisinya.
    var topupText by rememberSaveable { mutableStateOf("") }

    AppScaffold("Saldo", nav) { pad ->
        ResultView(loader.result, retry = { loader.reload(silent = false) }, modifier = Modifier.padding(pad).fillMaxSize()) { w ->
            RefreshBox(loader.refreshing, { loader.reload(silent = true); autoPay.reload() }, Modifier.fillMaxSize()) {
                LazyColumn(
                    Modifier.fillMaxSize(),
                    state = listState,
                    contentPadding = PaddingValues(16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    if (!w.enabled) {
                        item { EmptyBox("Fitur saldo belum tersedia.", Icons.Outlined.AccountBalanceWallet, Modifier.fillMaxWidth().padding(top = 48.dp)) }
                        return@LazyColumn
                    }
                    item(key = "balance") { BalanceCard(w, autoPay.info?.autoPay ?: w.autoPay) }
                    if (autoPay.info != null) item(key = "autopay") {
                        val t = w.topup
                        AutoPayCard(
                            autoPay,
                            onTopup = t?.let { info ->
                                { short ->
                                    if (info.online) {
                                        // Bulatkan ke atas ke ribuan, dalam batas min–max top up.
                                        val v = (((short + 999) / 1000) * 1000).coerceAtLeast(info.min).coerceAtMost(info.max)
                                        topupText = v.toString()
                                    }
                                    // Indeks item "topup": balance, autopay, [pending], topup.
                                    val idx = 2 + (if (info.pending.isNotEmpty()) 1 else 0)
                                    scope.launch { listState.animateScrollToItem(idx) }
                                }
                            },
                            onChanged = { loader.reload(silent = true) },
                        )
                    }
                    w.topup?.let { t ->
                        if (t.pending.isNotEmpty()) item(key = "pending") { PendingCard(t.pending) }
                        item(key = "topup") { TopupCard(t, topupText, { topupText = it }) { loader.reload(silent = true) } }
                    }
                    item(key = "txh") {
                        Text("Riwayat transaksi", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold,
                            modifier = Modifier.padding(top = 4.dp))
                    }
                    if (loader.items.isEmpty()) item(key = "txempty") {
                        Text("Belum ada transaksi.", color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                    items(loader.items, key = { "tx" + it.id }) { tx ->
                        TxRow(tx, onInvoice = tx.invoiceId?.let { id -> { nav.navigate(Routes.invoiceDetail(id)) } })
                    }
                    item(key = "more") { LoadMoreFooter(loader) }
                }
            }
        }
    }
}

@Composable
private fun BalanceCard(w: WalletResponse, autoPayOn: Boolean) {
    Box(
        Modifier.fillMaxWidth()
            .background(Brush.linearGradient(listOf(Brand.primary, Brand.primaryDark)), RoundedCornerShape(20.dp))
            .padding(20.dp)
    ) {
        Column {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(Icons.Outlined.AccountBalanceWallet, null, tint = Color.White)
                Spacer(Modifier.width(8.dp))
                Text("Saldo Anda", color = Color.White.copy(alpha = 0.85f))
            }
            Spacer(Modifier.height(6.dp))
            Text(rupiah(w.balance), color = Color.White, style = MaterialTheme.typography.headlineMedium, fontWeight = FontWeight.Bold)
            Spacer(Modifier.height(6.dp))
            Text(
                if (autoPayOn) "Bayar otomatis aktif — tagihan baru dibayar dari saldo." else "Saldo dapat dipakai membayar tagihan & layanan.",
                color = Color.White.copy(alpha = 0.85f), style = MaterialTheme.typography.bodySmall,
            )
        }
    }
}

@Composable
private fun PendingCard(pending: List<PendingTopup>) {
    val context = LocalContext.current
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Outlined.HourglassTop, null, tint = Color(0xFFB45309))
            Spacer(Modifier.width(8.dp))
            Text("Top up menunggu pembayaran", fontWeight = FontWeight.SemiBold)
        }
        pending.forEach { p ->
            Spacer(Modifier.height(8.dp))
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text(rupiah(p.amount), fontWeight = FontWeight.SemiBold)
                    Text(
                        p.expiresAt?.let { "Berlaku sampai " + formatDateTime(it) } ?: p.orderId.orEmpty(),
                        style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                    )
                }
                if (!p.paymentUrl.isNullOrBlank()) TextButton(onClick = { openUrl(context, p.paymentUrl) }) { Text("Lanjutkan") }
            }
        }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun TopupCard(t: TopupInfo, text: String, setText: (String) -> Unit, onStarted: () -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    val amount = text.toLongOrNull()
    val error = when {
        text.isBlank() || amount == null -> null
        amount < t.min -> "Minimal ${rupiah(t.min)}"
        amount > t.max -> "Maksimal ${rupiah(t.max)}"
        else -> null
    }

    SectionCard {
        Text("Top up saldo", fontWeight = FontWeight.SemiBold)
        if (!t.instructions.isNullOrBlank()) {
            Spacer(Modifier.height(4.dp))
            Text(t.instructions, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        if (!t.online) return@SectionCard
        Spacer(Modifier.height(12.dp))
        FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            t.presets.forEach { p ->
                FilterChip(selected = amount == p, onClick = { setText(p.toString()) }, label = { Text(rupiah(p)) })
            }
        }
        Spacer(Modifier.height(8.dp))
        OutlinedTextField(
            value = text,
            onValueChange = { v -> setText(v.filter { it.isDigit() }.take(9)) },
            label = { Text("Nominal lain") },
            prefix = { Text("Rp ") },
            singleLine = true,
            isError = error != null,
            supportingText = { Text(error ?: "Antara ${rupiah(t.min)} – ${rupiah(t.max)}") },
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
            modifier = Modifier.fillMaxWidth(),
        )
        Button(
            enabled = !busy && amount != null && error == null,
            modifier = Modifier.fillMaxWidth(),
            onClick = {
                val a = amount ?: return@Button
                busy = true
                scope.launch {
                    when (val r = safeCall { BillingApi.topup(a) }) {
                        is ApiResult.Success -> {
                            val url = r.data.paymentUrl
                            if (!url.isNullOrBlank()) {
                                setText("")
                                openUrl(context, url)
                            } else toast(context, r.data.message ?: "Link pembayaran tidak tersedia.")
                            onStarted()
                        }
                        is ApiResult.Error -> toast(context, r.message)
                    }
                    busy = false
                }
            },
        ) {
            if (busy) CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp, color = Color.White)
            else Text(if (amount != null && error == null) "Top up ${rupiah(amount)}" else "Top up")
        }
        if (t.methods.isNotEmpty()) {
            Spacer(Modifier.height(4.dp))
            Text("Metode: " + t.methods.joinToString(", "), style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

@Composable
private fun TxRow(tx: WalletTx, onInvoice: (() -> Unit)?) {
    val incoming = tx.direction == "in"
    val color = if (incoming) GreenIn else RedOut
    SectionCard(onClick = onInvoice) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(
                Modifier.size(36.dp).background(color.copy(alpha = 0.12f), CircleShape),
                contentAlignment = Alignment.Center,
            ) {
                Icon(if (incoming) Icons.Outlined.ArrowDownward else Icons.Outlined.ArrowUpward, null, tint = color, modifier = Modifier.size(20.dp))
            }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(tx.label ?: tx.type.replaceFirstChar { it.uppercase() }, fontWeight = FontWeight.SemiBold)
                if (!tx.description.isNullOrBlank()) Text(
                    tx.description, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                    maxLines = 2, overflow = TextOverflow.Ellipsis,
                )
                Text(formatDateTime(tx.createdAt), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            Spacer(Modifier.width(8.dp))
            Column(horizontalAlignment = Alignment.End) {
                Text((if (incoming) "+" else "−") + rupiah(tx.amount), color = color, fontWeight = FontWeight.Bold)
                Text("Saldo " + rupiah(tx.balanceAfter), style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        }
    }
}

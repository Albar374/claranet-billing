package id.pgt.pelanggan.ui.billing

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.Arrangement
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
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.AccountBalance
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.CreditCard
import androidx.compose.material.icons.outlined.HourglassTop
import androidx.compose.material.icons.outlined.QrCode2
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedCard
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.getOrNull
import id.pgt.pelanggan.data.safeCall
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.ResultView
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.StatusBadge
import id.pgt.pelanggan.ui.common.formatDate
import id.pgt.pelanggan.ui.common.formatDateTime
import id.pgt.pelanggan.ui.common.formatMonth
import id.pgt.pelanggan.ui.common.openUrl
import id.pgt.pelanggan.ui.common.rememberLoader
import id.pgt.pelanggan.ui.common.rupiah
import id.pgt.pelanggan.ui.common.toast
import id.pgt.pelanggan.ui.nav.Routes
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch

private val DEFAULT_BANKS = listOf("BCA", "BNI", "BRI", "MANDIRI", "CIMB", "PERMATA", "BSI")

/** Tahap pembayaran di layar detail. */
private sealed interface PayStage {
    data object Idle : PayStage
    data class Qris(val pay: PayResponse) : PayStage
    /** Halaman pembayaran dibuka di browser; cek status saat kembali ke aplikasi. */
    data class Browser(val url: String, val label: String) : PayStage
    data class Done(val message: String) : PayStage
}

/** Sudah lunas? Tanya DOKU dulu (menandai lunas bila perlu), lalu status lokal. */
private suspend fun checkPaid(id: Long): Boolean {
    if (safeCall { BillingApi.dokuSync(id) }.getOrNull()?.paid == true) return true
    return safeCall { BillingApi.paymentStatus(id) }.getOrNull()?.paid == true
}

@Composable
fun InvoiceDetailScreen(nav: NavController, invoiceId: Long) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val loader = rememberLoader(invoiceId) { BillingApi.invoice(invoiceId) }
    val wallet = rememberLoader { BillingApi.wallet() }
    val config = rememberLoader { BillingApi.appConfig() }

    var stage by remember { mutableStateOf<PayStage>(PayStage.Idle) }
    var busy by remember { mutableStateOf<String?>(null) }
    var confirmWallet by remember { mutableStateOf(false) }
    var pickBank by remember { mutableStateOf(false) }
    var checking by remember { mutableStateOf(false) }

    fun reloadAll() {
        loader.reload(silent = true)
        wallet.reload(silent = true)
    }

    fun markDone(message: String) {
        stage = PayStage.Done(message)
        reloadAll()
    }

    fun startPay(method: String, bank: String? = null) {
        if (busy != null) return
        busy = method
        scope.launch {
            when (val r = safeCall { BillingApi.pay(invoiceId, method, bank) }) {
                is ApiResult.Success -> {
                    val p = r.data
                    if (p.method == "qris_snap" && !p.qrContent.isNullOrBlank()) {
                        stage = PayStage.Qris(p)
                    } else if (!p.paymentUrl.isNullOrBlank()) {
                        val label = when (p.method) {
                            "va" -> "Virtual Account ${p.bankCode.orEmpty()}".trim()
                            "qris_checkout" -> "QRIS"
                            else -> "DOKU Checkout"
                        }
                        stage = PayStage.Browser(p.paymentUrl, label)
                        openUrl(context, p.paymentUrl)
                    } else {
                        toast(context, "Link pembayaran tidak tersedia. Coba metode lain.")
                    }
                }
                is ApiResult.Error -> toast(context, r.message)
            }
            busy = null
        }
    }

    fun checkNow(silentIfUnpaid: Boolean) {
        if (checking) return
        checking = true
        scope.launch {
            if (checkPaid(invoiceId)) markDone("Pembayaran tagihan berhasil diterima.")
            else if (!silentIfUnpaid) toast(context, "Pembayaran belum diterima. Jika sudah membayar, tunggu sebentar lalu cek lagi.")
            checking = false
        }
    }

    // Kembali dari browser / aplikasi bank → cek status.
    OnResumeAgain {
        when (stage) {
            is PayStage.Browser -> checkNow(silentIfUnpaid = true)
            PayStage.Idle -> reloadAll()
            else -> {}
        }
    }
    // Selama menunggu pembayaran via browser: cek status lokal tiap 5 detik.
    val st = stage
    if (st is PayStage.Browser) {
        LaunchedEffect(st) {
            while (isActive) {
                delay(5_000)
                if (safeCall { BillingApi.paymentStatus(invoiceId) }.getOrNull()?.paid == true) {
                    markDone("Pembayaran tagihan berhasil diterima.")
                    break
                }
            }
        }
    }
    BackHandler(enabled = stage is PayStage.Qris || stage is PayStage.Done) {
        if (stage is PayStage.Done) nav.popBackStack() else stage = PayStage.Idle
    }

    val title = when (stage) {
        is PayStage.Qris -> "Bayar dengan QRIS"
        is PayStage.Done -> "Pembayaran Berhasil"
        else -> "Detail Tagihan"
    }
    AppScaffold(title, nav) { pad ->
        when (val s = stage) {
            is PayStage.Done -> SuccessView(s.message, Modifier.padding(pad)) { nav.popBackStack() }
            is PayStage.Qris -> {
                val inv = loader.result?.getOrNull()
                QrisPanel(
                    invoiceId = invoiceId,
                    invoiceNumber = inv?.number,
                    pay = s.pay,
                    modifier = Modifier.padding(pad),
                    onPaid = { markDone("Pembayaran QRIS berhasil diterima.") },
                    onRegenerate = { stage = PayStage.Idle; startPay("qris") },
                    onCancel = { stage = PayStage.Idle },
                )
            }
            else -> ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.padding(pad).fillMaxSize()) { inv ->
                RefreshBox(loader.refreshing, { reloadAll() }, Modifier.fillMaxSize()) {
                    Column(
                        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp),
                    ) {
                        InvoiceHeader(inv)
                        BreakdownCard(inv)
                        if (inv.isPayable && inv.remaining > 0) {
                            if (s is PayStage.Browser) {
                                WaitingCard(s, checking, onReopen = { openUrl(context, s.url) },
                                    onCheck = { checkNow(silentIfUnpaid = false) },
                                    onOther = { stage = PayStage.Idle })
                            } else {
                                PayOptions(
                                    inv = inv,
                                    wallet = wallet.result?.getOrNull(),
                                    config = config.result?.getOrNull(),
                                    busy = busy,
                                    onWallet = { confirmWallet = true },
                                    onTopup = { nav.navigate(Routes.WALLET) },
                                    onQris = { startPay("qris") },
                                    onVa = { pickBank = true },
                                    onCheckout = { startPay("checkout") },
                                )
                                // Sejak 1.4.0: transfer bank manual dengan kode unik (features.bank_transfer).
                                if (config.result?.getOrNull()?.features?.bankTransfer == true) {
                                    BankTransferCard(invoiceId, inv.remaining, checking, onCheck = { checkNow(silentIfUnpaid = false) })
                                }
                            }
                        }
                        if (!inv.notes.isNullOrBlank()) {
                            SectionCard {
                                Text("Catatan", fontWeight = FontWeight.SemiBold)
                                Spacer(Modifier.height(4.dp))
                                Text(inv.notes, style = MaterialTheme.typography.bodyMedium)
                            }
                        }
                    }
                }
            }
        }
    }

    val inv = loader.result?.getOrNull()
    val w = wallet.result?.getOrNull()
    if (confirmWallet && inv != null && w != null) {
        AlertDialog(
            onDismissRequest = { if (busy == null) confirmWallet = false },
            title = { Text("Bayar pakai Saldo?") },
            text = {
                Text(
                    "Tagihan ${inv.number.orEmpty()} sebesar ${rupiah(inv.remaining)} akan dibayar dari saldo.\n\n" +
                        "Saldo saat ini ${rupiah(w.balance)}, sisa setelah bayar ${rupiah(w.balance - inv.remaining)}."
                )
            },
            confirmButton = {
                Button(enabled = busy == null, onClick = {
                    busy = "wallet"
                    scope.launch {
                        when (val r = safeCall { BillingApi.payWithWallet(invoiceId) }) {
                            is ApiResult.Success -> {
                                confirmWallet = false
                                if (r.data.paid) markDone(r.data.message ?: "Tagihan berhasil dibayar dari saldo.")
                                else { toast(context, r.data.message ?: "Tagihan sudah lunas."); reloadAll() }
                            }
                            is ApiResult.Error -> { toast(context, r.message); wallet.reload(silent = true) }
                        }
                        busy = null
                    }
                }) {
                    if (busy == "wallet") CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp, color = Color.White)
                    else Text("Bayar")
                }
            },
            dismissButton = { TextButton(enabled = busy == null, onClick = { confirmWallet = false }) { Text("Batal") } },
        )
    }

    if (pickBank) {
        val banks = config.result?.getOrNull()?.paymentGateways?.firstOrNull()?.banks?.takeIf { it.isNotEmpty() } ?: DEFAULT_BANKS
        AlertDialog(
            onDismissRequest = { pickBank = false },
            title = { Text("Pilih bank Virtual Account") },
            text = {
                Column(Modifier.verticalScroll(rememberScrollState())) {
                    banks.forEach { b ->
                        TextButton(onClick = { pickBank = false; startPay("va", b) }, modifier = Modifier.fillMaxWidth()) {
                            Text(b, Modifier.fillMaxWidth())
                        }
                    }
                }
            },
            confirmButton = {},
            dismissButton = { TextButton(onClick = { pickBank = false }) { Text("Batal") } },
        )
    }
}

@Composable
private fun InvoiceHeader(inv: Invoice) {
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text(
                    inv.periodStart?.let { "Periode " + formatMonth(it) } ?: "Tagihan",
                    style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold,
                )
                Text(inv.number.orEmpty(), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            StatusBadge(inv.status, label = invoiceStatusLabel(inv.status))
        }
        Spacer(Modifier.height(12.dp))
        Text(if (inv.isPayable) "Total yang harus dibayar" else "Total tagihan",
            style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Text(rupiah(if (inv.isPayable) inv.remaining else inv.total),
            style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold)
        Spacer(Modifier.height(12.dp))
        if (inv.periodStart != null) InfoRow("Masa layanan", listOfNotNull(formatDate(inv.periodStart), inv.periodEnd?.let { formatDate(it) }).joinToString(" – "))
        if (inv.dueDate != null) InfoRow("Jatuh tempo", formatDate(inv.dueDate), if (inv.status == "overdue") Color(0xFFB91C1C) else null)
        if (inv.createdAt != null) InfoRow("Diterbitkan", formatDate(inv.createdAt))
        if (inv.paidAt != null) InfoRow("Dibayar", formatDateTime(inv.paidAt))
        val method = listOfNotNull(inv.paymentMethod, inv.paymentGateway?.uppercase()).filter { it.isNotBlank() }
        if (inv.status == "paid" && method.isNotEmpty()) InfoRow("Metode", method.joinToString(" · ") { it.replace('_', ' ') })
        if (inv.isPayable && !inv.gatewayVaNumber.isNullOrBlank()) InfoRow("No. Virtual Account", inv.gatewayVaNumber)
    }
}

@Composable
private fun BreakdownCard(inv: Invoice) {
    SectionCard {
        Text("Rincian", fontWeight = FontWeight.SemiBold)
        Spacer(Modifier.height(8.dp))
        InfoRow("Biaya langganan", rupiah(inv.subtotal))
        if (inv.discountAmount > 0) InfoRow("Diskon / promo", "−" + rupiah(inv.discountAmount), Color(0xFF15803D))
        if (inv.taxAmount > 0) {
            val pct = inv.taxPercent.let { if (it % 1.0 == 0.0) it.toLong().toString() else it.toString() }
            InfoRow(if (inv.taxPercent > 0) "PPN ($pct%)" else "Pajak", rupiah(inv.taxAmount))
        }
        if (inv.adminFee > 0) InfoRow("Biaya admin", rupiah(inv.adminFee))
        HorizontalDivider(Modifier.padding(vertical = 8.dp))
        InfoRow("Total", rupiah(inv.total), bold = true)
        if (inv.paidAmount > 0) {
            InfoRow("Sudah dibayar", "−" + rupiah(inv.paidAmount), Color(0xFF15803D))
            if (inv.remaining > 0) InfoRow("Sisa tagihan", rupiah(inv.remaining), bold = true)
        }
    }
}

@Composable
private fun InfoRow(label: String, value: String, color: Color? = null, bold: Boolean = false) {
    Row(Modifier.fillMaxWidth().padding(vertical = 3.dp), verticalAlignment = Alignment.Top) {
        Text(label, Modifier.weight(1f), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Text(
            value, style = MaterialTheme.typography.bodyMedium, textAlign = TextAlign.End,
            fontWeight = if (bold) FontWeight.Bold else FontWeight.Medium,
            color = color ?: MaterialTheme.colorScheme.onSurface,
        )
    }
}

@Composable
private fun PayOptions(
    inv: Invoice,
    wallet: WalletResponse?,
    config: BillingAppConfig?,
    busy: String?,
    onWallet: () -> Unit,
    onTopup: () -> Unit,
    onQris: () -> Unit,
    onVa: () -> Unit,
    onCheckout: () -> Unit,
) {
    SectionCard {
        Text("Bayar tagihan", fontWeight = FontWeight.SemiBold)
        Spacer(Modifier.height(8.dp))
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            if (wallet?.enabled == true) {
                val enough = wallet.balance >= inv.remaining
                PayOption(
                    Icons.Outlined.AccountBalanceWallet, "Bayar pakai Saldo",
                    if (enough) "Saldo ${rupiah(wallet.balance)}" else "Saldo ${rupiah(wallet.balance)} belum cukup — ketuk untuk top up",
                    loading = busy == "wallet", enabled = busy == null,
                    onClick = if (enough) onWallet else onTopup,
                )
            }
            // app-config gagal (server lama) → tampilkan semua metode; server menolak bila gateway mati.
            val online = config?.features?.onlinePayment ?: true
            if (online) {
                val methods = config?.paymentGateways?.firstOrNull()?.methods?.takeIf { it.isNotEmpty() }
                    ?: listOf("checkout", "va", "qris")
                if ("qris" in methods) PayOption(Icons.Outlined.QrCode2, "QRIS", "Scan dengan e-wallet / m-banking apa pun",
                    loading = busy == "qris", enabled = busy == null, onClick = onQris)
                if ("va" in methods) PayOption(Icons.Outlined.AccountBalance, "Virtual Account", "Transfer via ATM / m-banking",
                    loading = busy == "va", enabled = busy == null, onClick = onVa)
                if ("checkout" in methods) PayOption(Icons.Outlined.CreditCard, "Metode lain", "Halaman pembayaran DOKU (e-wallet, kartu, dll.)",
                    loading = busy == "checkout", enabled = busy == null, onClick = onCheckout)
            } else if (wallet?.enabled != true) {
                Text(
                    "Pembayaran online belum tersedia. Silakan bayar melalui kasir / admin kami.",
                    style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
        }
    }
}

@Composable
private fun PayOption(icon: ImageVector, title: String, subtitle: String, loading: Boolean, enabled: Boolean, onClick: () -> Unit) {
    OutlinedCard(onClick = onClick, enabled = enabled, modifier = Modifier.fillMaxWidth()) {
        Row(Modifier.padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
            Icon(icon, null, tint = MaterialTheme.colorScheme.primary)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(title, fontWeight = FontWeight.SemiBold)
                Text(subtitle, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            if (loading) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp)
        }
    }
}

@Composable
private fun WaitingCard(stage: PayStage.Browser, checking: Boolean, onReopen: () -> Unit, onCheck: () -> Unit, onOther: () -> Unit) {
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Outlined.HourglassTop, null, tint = MaterialTheme.colorScheme.primary)
            Spacer(Modifier.width(8.dp))
            Text("Menunggu pembayaran (${stage.label})", fontWeight = FontWeight.SemiBold)
        }
        Spacer(Modifier.height(6.dp))
        Text(
            "Selesaikan pembayaran di halaman yang terbuka, lalu kembali ke aplikasi. Status diperbarui otomatis.",
            style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
        Spacer(Modifier.height(12.dp))
        Button(onClick = onCheck, enabled = !checking, modifier = Modifier.fillMaxWidth()) {
            if (checking) CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp, color = Color.White)
            else Text("Saya sudah bayar — cek status")
        }
        OutlinedButton(onClick = onReopen, modifier = Modifier.fillMaxWidth()) { Text("Buka halaman pembayaran lagi") }
        TextButton(onClick = onOther, modifier = Modifier.fillMaxWidth()) { Text("Pilih metode lain") }
    }
}

@Composable
private fun SuccessView(message: String, modifier: Modifier, onBack: () -> Unit) {
    Column(
        modifier.fillMaxSize().padding(32.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center,
    ) {
        Icon(Icons.Outlined.CheckCircle, null, Modifier.size(96.dp), tint = Color(0xFF16A34A))
        Spacer(Modifier.height(16.dp))
        Text("Terima kasih!", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold)
        Spacer(Modifier.height(8.dp))
        Text(message, textAlign = TextAlign.Center, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Spacer(Modifier.height(24.dp))
        Button(onClick = onBack, modifier = Modifier.fillMaxWidth()) { Text("Selesai") }
    }
}

package id.pgt.pelanggan.ui.billing

import androidx.compose.foundation.layout.Arrangement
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
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.ArrowForward
import androidx.compose.material.icons.automirrored.outlined.ReceiptLong
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.getOrNull
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.EmptyBox
import id.pgt.pelanggan.ui.common.ErrorBox
import id.pgt.pelanggan.ui.common.LoadingBox
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.StatusBadge
import id.pgt.pelanggan.ui.common.formatDate
import id.pgt.pelanggan.ui.common.formatMonth
import id.pgt.pelanggan.ui.common.rememberLoader
import id.pgt.pelanggan.ui.common.rupiah
import id.pgt.pelanggan.ui.nav.Routes

private enum class InvoiceFilter(val label: String, val status: String?) {
    ALL("Semua", null), UNPAID("Belum Bayar", "unpaid"), PAID("Lunas", "paid")
}

@Composable
fun InvoicesScreen(nav: NavController) {
    var filter by rememberSaveable { mutableStateOf(InvoiceFilter.ALL) }
    val loader = rememberPagedLoader(filter) { page ->
        val r = BillingApi.invoices(filter.status, page)
        Paged(Unit, r.data, r.meta)
    }
    // Saldo opsional: gagal / fitur mati → kartu disembunyikan.
    val wallet = rememberLoader { BillingApi.wallet() }
    OnResumeAgain {
        loader.reload(silent = true)
        wallet.reload(silent = true)
    }

    AppScaffold("Tagihan") { pad ->
        Column(Modifier.padding(pad).fillMaxSize()) {
            Row(
                Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                InvoiceFilter.entries.forEach { f ->
                    FilterChip(selected = filter == f, onClick = { filter = f }, label = { Text(f.label) })
                }
            }
            RefreshBox(
                refreshing = loader.refreshing,
                onRefresh = { loader.reload(silent = true); wallet.reload(silent = true) },
                modifier = Modifier.fillMaxSize(),
            ) {
                LazyColumn(
                    Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    wallet.result?.getOrNull()?.takeIf { it.enabled }?.let { w ->
                        item(key = "wallet") { WalletHeaderCard(w.balance) { nav.navigate(Routes.WALLET) } }
                    }
                    when (val r = loader.result) {
                        null -> item { LoadingBox(Modifier.fillMaxWidth().padding(top = 48.dp)) }
                        is ApiResult.Error -> item {
                            ErrorBox(r.message, { loader.reload(silent = false) }, Modifier.fillMaxWidth().padding(top = 32.dp))
                        }
                        is ApiResult.Success -> {
                            if (loader.items.isEmpty()) item {
                                EmptyBox(
                                    when (filter) {
                                        InvoiceFilter.UNPAID -> "Tidak ada tagihan yang belum dibayar."
                                        InvoiceFilter.PAID -> "Belum ada tagihan lunas."
                                        InvoiceFilter.ALL -> "Belum ada tagihan."
                                    },
                                    Icons.AutoMirrored.Outlined.ReceiptLong,
                                    Modifier.fillMaxWidth().padding(top = 32.dp),
                                )
                            }
                            items(loader.items, key = { it.id }) { inv ->
                                InvoiceCard(inv) { nav.navigate(Routes.invoiceDetail(inv.id)) }
                            }
                            item(key = "more") { LoadMoreFooter(loader) }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun WalletHeaderCard(balance: Double, onClick: () -> Unit) {
    SectionCard(onClick = onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Outlined.AccountBalanceWallet, null, Modifier.size(32.dp), tint = MaterialTheme.colorScheme.primary)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text("Saldo Anda", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(rupiah(balance), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
            }
            Text("Top up", color = MaterialTheme.colorScheme.primary, fontWeight = FontWeight.SemiBold)
            Icon(Icons.AutoMirrored.Outlined.ArrowForward, null, Modifier.size(18.dp), tint = MaterialTheme.colorScheme.primary)
        }
    }
}

@Composable
private fun InvoiceCard(inv: Invoice, onClick: () -> Unit) {
    SectionCard(onClick = onClick) {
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
        Row(verticalAlignment = Alignment.Bottom) {
            Column(Modifier.weight(1f)) {
                val paid = inv.status == "paid"
                Text(
                    if (paid) "Dibayar ${formatDate(inv.paidAt)}" else "Jatuh tempo ${formatDate(inv.dueDate)}",
                    style = MaterialTheme.typography.bodySmall,
                    color = if (inv.status == "overdue") Color(0xFFB91C1C) else MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
            Text(rupiah(inv.total), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
        }
    }
}

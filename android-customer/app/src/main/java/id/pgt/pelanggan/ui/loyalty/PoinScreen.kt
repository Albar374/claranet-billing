package id.pgt.pelanggan.ui.loyalty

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
import androidx.compose.material.icons.automirrored.outlined.ReceiptLong
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material.icons.outlined.Bolt
import androidx.compose.material.icons.outlined.CardGiftcard
import androidx.compose.material.icons.outlined.Stars
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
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
import id.pgt.pelanggan.ui.common.formatDate
import id.pgt.pelanggan.ui.common.rememberLoader
import id.pgt.pelanggan.ui.common.rupiah
import id.pgt.pelanggan.ui.common.toast
import kotlinx.coroutines.launch
import java.text.NumberFormat
import java.util.Locale

/** Ambil data poin; server lama (404) / akses ditolak (403) → dianggap fitur mati. */
suspend fun loadPoin(): PoinResponse = try {
    PoinApi.poin()
} catch (e: ApiException) {
    if (e.code == 404 || e.code == 403) PoinResponse(enabled = false) else throw e
}

/** 1250 → "1.250". */
fun formatPoin(p: Long): String = NumberFormat.getNumberInstance(Locale.forLanguageTag("id-ID")).format(p)

/** Keterangan nilai hadiah dari jenisnya. */
fun rewardValueText(r: PoinReward): String? = when (r.type) {
    "saldo" -> if (r.value > 0) "Saldo ${rupiah(r.value)}" else "Tambahan saldo"
    "invoice_discount" -> if (r.value > 0) "Potongan tagihan ${rupiah(r.value)}" else "Potongan tagihan"
    "boost" -> "Voucher Speed Boost"
    else -> null
}

private fun rewardIcon(type: String?): ImageVector = when (type) {
    "saldo" -> Icons.Outlined.AccountBalanceWallet
    "boost" -> Icons.Outlined.Bolt
    "invoice_discount" -> Icons.AutoMirrored.Outlined.ReceiptLong
    else -> Icons.Outlined.CardGiftcard
}

@Composable
fun PoinScreen(nav: NavController) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val loader = rememberLoader { loadPoin() }
    var confirm by remember { mutableStateOf<PoinReward?>(null) }
    var redeemingId by remember { mutableStateOf<Long?>(null) }

    fun redeem(r: PoinReward) {
        redeemingId = r.id
        scope.launch {
            val res = safeCall { PoinApi.redeem(r.id) }
            redeemingId = null
            when (res) {
                is ApiResult.Success -> {
                    toast(context, res.data.message ?: "${r.name} berhasil ditukar.")
                    loader.reload(silent = true)
                }
                is ApiResult.Error -> {
                    toast(context, res.message)
                    if (res.code == 422) loader.reload(silent = true)
                }
            }
        }
    }

    AppScaffold("Poin Loyalitas", nav) { pad ->
        ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.padding(pad).fillMaxSize()) { data ->
            RefreshBox(loader.refreshing, { loader.reload(silent = true) }, Modifier.fillMaxSize()) {
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
                    verticalArrangement = Arrangement.spacedBy(16.dp),
                ) {
                    if (!data.enabled) {
                        EmptyBox("Program poin loyalitas belum tersedia untuk akun Anda.", Icons.Outlined.Stars,
                            Modifier.fillMaxWidth().padding(top = 48.dp))
                        return@Column
                    }
                    BalanceCard(data)

                    Text("Tukar poin", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
                    if (data.rewards.isEmpty()) {
                        Text("Belum ada hadiah yang bisa ditukar.", style = MaterialTheme.typography.bodySmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                    data.rewards.forEach { r ->
                        RewardCard(r, data.balance, busy = redeemingId == r.id, enabled = redeemingId == null) { confirm = r }
                    }

                    if (data.rules.isNotEmpty()) RulesCard(data.rules)
                    HistoryCard(data.history)
                }
            }
            confirm?.let { r ->
                AlertDialog(
                    onDismissRequest = { confirm = null },
                    title = { Text("Tukar ${r.name.ifBlank { "hadiah" }}?") },
                    text = {
                        Text(buildString {
                            append("${formatPoin(r.points)} poin akan dipotong dari ${formatPoin(data.balance)} poin Anda.")
                            rewardValueText(r)?.let { append("\nHadiah: $it.") }
                            r.description?.takeIf { it.isNotBlank() }?.let { append("\n\n$it") }
                        })
                    },
                    confirmButton = { Button(onClick = { confirm = null; redeem(r) }) { Text("Ya, tukar") } },
                    dismissButton = { TextButton(onClick = { confirm = null }) { Text("Batal") } },
                )
            }
        }
    }
}

@Composable
private fun BalanceCard(d: PoinResponse) {
    Column(
        Modifier.fillMaxWidth()
            .background(Brush.linearGradient(listOf(Brand.primary, Brand.primaryDark)), RoundedCornerShape(16.dp))
            .padding(16.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(40.dp).background(Color.White.copy(alpha = 0.18f), CircleShape), contentAlignment = Alignment.Center) {
                Icon(Icons.Outlined.Stars, null, tint = Color.White)
            }
            Spacer(Modifier.width(12.dp))
            Column {
                Text("Poin Anda", color = Color.White.copy(alpha = 0.85f), style = MaterialTheme.typography.labelMedium)
                Text("${formatPoin(d.balance)} poin", color = Color.White, style = MaterialTheme.typography.headlineSmall,
                    fontWeight = FontWeight.Bold)
            }
        }
        d.expiring?.takeIf { it.points > 0 }?.let { e ->
            Spacer(Modifier.height(10.dp))
            Text(
                "${formatPoin(e.points)} poin akan kedaluwarsa" + (e.at?.let { " pada ${formatDate(it)}" } ?: ""),
                color = Color(0xFFFDE68A), style = MaterialTheme.typography.bodySmall, fontWeight = FontWeight.Medium,
            )
        }
    }
}

@Composable
private fun RewardCard(r: PoinReward, balance: Long, busy: Boolean, enabled: Boolean, onRedeem: () -> Unit) {
    val enough = balance >= r.points
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(40.dp).background(MaterialTheme.colorScheme.primaryContainer, CircleShape), contentAlignment = Alignment.Center) {
                Icon(rewardIcon(r.type), null, tint = MaterialTheme.colorScheme.onPrimaryContainer)
            }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(r.name.ifBlank { "Hadiah" }, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
                val sub = r.description?.takeIf { it.isNotBlank() } ?: rewardValueText(r)
                sub?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                Spacer(Modifier.height(4.dp))
                Text("${formatPoin(r.points)} poin", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold,
                    color = MaterialTheme.colorScheme.primary)
                if (!enough) Text("Kurang ${formatPoin(r.points - balance)} poin", style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            Button(onClick = onRedeem, enabled = enabled && enough) {
                if (busy) CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
                else Text("Tukar")
            }
        }
    }
}

@Composable
private fun RulesCard(rules: List<String>) {
    SectionCard {
        Text("Cara mendapat poin", fontWeight = FontWeight.SemiBold)
        Spacer(Modifier.height(6.dp))
        rules.forEach { Text("• $it", style = MaterialTheme.typography.bodySmall, modifier = Modifier.padding(vertical = 2.dp)) }
    }
}

@Composable
private fun HistoryCard(history: List<PoinHistory>) {
    SectionCard {
        Text("Riwayat poin", fontWeight = FontWeight.SemiBold)
        Spacer(Modifier.height(6.dp))
        if (history.isEmpty()) {
            Text("Belum ada riwayat poin.", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            return@SectionCard
        }
        history.forEachIndexed { i, h ->
            if (i > 0) HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant.copy(alpha = 0.5f))
            Row(Modifier.fillMaxWidth().padding(vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text(h.description?.takeIf { it.isNotBlank() } ?: if (h.points >= 0) "Poin masuk" else "Poin keluar",
                        style = MaterialTheme.typography.bodyMedium)
                    h.date?.let { Text(formatDate(it), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                }
                Text(
                    (if (h.points >= 0) "+" else "−") + formatPoin(kotlin.math.abs(h.points)),
                    fontWeight = FontWeight.SemiBold,
                    color = if (h.points >= 0) Color(0xFF15803D) else MaterialTheme.colorScheme.error,
                )
            }
        }
    }
}

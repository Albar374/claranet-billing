package id.pgt.pelanggan.ui.fup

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
import androidx.compose.material.icons.outlined.Bedtime
import androidx.compose.material.icons.outlined.DataUsage
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.LinearProgressIndicator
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
import id.pgt.pelanggan.ui.nav.Routes
import kotlinx.coroutines.launch
import java.text.NumberFormat
import java.util.Locale

/** Ambil data FUP; server lama (404) / akses ditolak (403) → dianggap fitur mati. */
suspend fun loadFup(): FupResponse = try {
    FupApi.fup()
} catch (e: ApiException) {
    if (e.code == 404 || e.code == 403) FupResponse(enabled = false) else throw e
}

/** 12.5 → "12,5 GB"; 100.0 → "100 GB". */
fun formatGb(gb: Double): String {
    val f = NumberFormat.getNumberInstance(Locale.forLanguageTag("id-ID")).apply { maximumFractionDigits = 1 }
    return f.format(gb.coerceAtLeast(0.0)) + " GB"
}

/** Persentase pemakaian 0..1 (null bila tanpa batas kuota). */
fun fupProgress(f: FupResponse): Float? {
    val total = f.totalGb ?: return null
    if (total <= 0) return 1f
    return (f.usedGb / total).toFloat().coerceIn(0f, 1f)
}

/** Ringkasan satu baris untuk kartu Beranda. */
fun fupSummary(f: FupResponse): String {
    val total = f.totalGb
    return when {
        f.throttled -> "Kuota habis — kecepatan ${f.throttleSpeed?.takeIf { it.isNotBlank() } ?: "diturunkan"}"
        total != null -> "${formatGb(f.usedGb)} dari ${formatGb(total)} terpakai"
        f.night != null -> "Night Boost ${f.night.start.orEmpty()}–${f.night.end.orEmpty()}"
        else -> "Pantau pemakaian kuota Anda"
    }
}

private val RP_AMOUNT = Regex("Rp\\s?([\\d.,]+)")

@Composable
fun FupScreen(nav: NavController) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val loader = rememberLoader { loadFup() }
    var confirm by remember { mutableStateOf<FupTopup?>(null) }
    var buyingId by remember { mutableStateOf<Long?>(null) }
    var shortfall by remember { mutableStateOf<String?>(null) }

    fun buy(t: FupTopup) {
        buyingId = t.id
        scope.launch {
            val r = safeCall { FupApi.topup(t.id) }
            buyingId = null
            when (r) {
                is ApiResult.Success -> {
                    toast(context, r.data.message ?: "Kuota tambahan ${t.name} aktif.")
                    loader.reload(silent = true)
                }
                is ApiResult.Error -> if (r.code == 422) {
                    val amount = RP_AMOUNT.find(r.message)?.groupValues?.get(1)?.filter(Char::isDigit)?.toDoubleOrNull()
                    shortfall = r.message.takeIf { it.isNotBlank() } ?: amount?.let { "Saldo kurang ${rupiah(it)}" } ?: "Saldo kurang"
                } else toast(context, r.message)
            }
        }
    }

    AppScaffold("Kuota & Night Boost", nav) { pad ->
        ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.padding(pad).fillMaxSize()) { data ->
            RefreshBox(loader.refreshing, { loader.reload(silent = true) }, Modifier.fillMaxSize()) {
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
                    verticalArrangement = Arrangement.spacedBy(16.dp),
                ) {
                    if (!data.enabled || (!data.hasFup && data.night == null)) {
                        EmptyBox("Paket Anda tidak memakai batas kuota (FUP). Internet bisa dipakai tanpa batas.",
                            Icons.Outlined.DataUsage, Modifier.fillMaxWidth().padding(top = 48.dp))
                        return@Column
                    }
                    UsageCard(data)
                    data.night?.let { NightCard(it) }
                    if (data.hasFup && data.quotaGb != null) {
                        Text("Beli kuota tambahan", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
                        if (data.topups.isEmpty()) {
                            Text("Belum ada paket kuota tambahan. Hubungi kami untuk informasi lebih lanjut.",
                                style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        } else {
                            Text("Dibayar dari saldo. Kuota tambahan langsung aktif dan kecepatan kembali normal.",
                                style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                        data.topups.forEach { t ->
                            TopupCard(t, busy = buyingId == t.id, enabled = buyingId == null) { confirm = t }
                        }
                    }
                }
            }
            confirm?.let { t ->
                AlertDialog(
                    onDismissRequest = { confirm = null },
                    title = { Text("Beli ${t.name.ifBlank { "kuota tambahan" }}?") },
                    text = {
                        Text(buildString {
                            append("Tambahan ${formatGb(t.gb)} seharga ${rupiah(t.price)} dibayar dari saldo")
                            if (t.days > 0) append(", berlaku ${t.days} hari")
                            append(".")
                        })
                    },
                    confirmButton = { Button(onClick = { confirm = null; buy(t) }) { Text("Ya, beli") } },
                    dismissButton = { TextButton(onClick = { confirm = null }) { Text("Batal") } },
                )
            }
        }
    }

    shortfall?.let { msg ->
        AlertDialog(
            onDismissRequest = { shortfall = null },
            title = { Text("Saldo tidak cukup") },
            text = { Text("${msg.trimEnd('.')}. Isi saldo terlebih dahulu, lalu beli kuota lagi.") },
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
private fun UsageCard(f: FupResponse) {
    val total = f.totalGb
    val progress = fupProgress(f)
    Column(
        Modifier.fillMaxWidth()
            .background(Brush.linearGradient(listOf(Brand.primary, Brand.primaryDark)), RoundedCornerShape(16.dp))
            .padding(16.dp),
    ) {
        Text("Pemakaian periode ini", color = Color.White.copy(alpha = 0.85f), style = MaterialTheme.typography.labelMedium)
        val period = listOfNotNull(f.period?.start?.let { formatDate(it) }, f.period?.end?.let { formatDate(it) })
        if (period.isNotEmpty()) {
            Text(period.joinToString(" – "), color = Color.White.copy(alpha = 0.85f), style = MaterialTheme.typography.bodySmall)
        }
        Spacer(Modifier.height(8.dp))
        Text(
            if (total != null) "${formatGb(f.usedGb)} / ${formatGb(total)}" else formatGb(f.usedGb),
            color = Color.White, style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold,
        )
        if (progress != null) {
            Spacer(Modifier.height(8.dp))
            LinearProgressIndicator(
                progress = { progress },
                modifier = Modifier.fillMaxWidth().height(10.dp),
                color = when {
                    f.throttled || progress >= 1f -> Color(0xFFFCA5A5)
                    progress >= 0.8f -> Color(0xFFFDE68A)
                    else -> Color.White
                },
                trackColor = Color.White.copy(alpha = 0.25f),
            )
            Spacer(Modifier.height(6.dp))
            val left = (total ?: 0.0) - f.usedGb
            Text(
                if (left > 0) "Sisa ${formatGb(left)}" else "Kuota periode ini sudah habis",
                color = Color.White.copy(alpha = 0.9f), style = MaterialTheme.typography.bodySmall,
            )
            if (f.extraGb > 0) {
                Text("Termasuk kuota tambahan ${formatGb(f.extraGb)}", color = Color.White.copy(alpha = 0.85f),
                    style = MaterialTheme.typography.bodySmall)
            }
        } else {
            Text("Tanpa batas kuota", color = Color.White.copy(alpha = 0.9f), style = MaterialTheme.typography.bodySmall)
        }
        Spacer(Modifier.height(12.dp))
        Column(Modifier.fillMaxWidth().background(Color.White.copy(alpha = 0.14f), RoundedCornerShape(12.dp)).padding(12.dp)) {
            if (f.throttled) {
                Text("Kecepatan diturunkan", color = Color(0xFFFDE68A), style = MaterialTheme.typography.titleSmall,
                    fontWeight = FontWeight.SemiBold)
                Text(
                    buildString {
                        append("Kuota sudah habis, kecepatan saat ini ")
                        append(f.throttleSpeed?.takeIf { it.isNotBlank() } ?: "dibatasi")
                        f.normalSpeed?.takeIf { it.isNotBlank() }?.let { append(" (normal $it)") }
                        append(". Kecepatan kembali normal di periode berikutnya atau setelah membeli kuota tambahan.")
                    },
                    color = Color.White, style = MaterialTheme.typography.bodySmall,
                )
            } else {
                Text("Kecepatan normal", color = Color.White, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
                Text(
                    buildString {
                        append(f.normalSpeed?.takeIf { it.isNotBlank() } ?: "Sesuai paket")
                        f.throttleSpeed?.takeIf { it.isNotBlank() && total != null }?.let {
                            append(" · turun ke $it bila kuota habis")
                        }
                    },
                    color = Color.White.copy(alpha = 0.9f), style = MaterialTheme.typography.bodySmall,
                )
            }
        }
    }
}

@Composable
private fun NightCard(n: FupNight) {
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(40.dp).background(MaterialTheme.colorScheme.primaryContainer, CircleShape), contentAlignment = Alignment.Center) {
                Icon(Icons.Outlined.Bedtime, null, tint = MaterialTheme.colorScheme.onPrimaryContainer)
            }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text("Night Boost", fontWeight = FontWeight.SemiBold)
                Text(
                    listOfNotNull(
                        "${n.start.orEmpty()}–${n.end.orEmpty()}".takeIf { it != "–" },
                        n.speed?.takeIf { it.isNotBlank() },
                    ).joinToString(" · "),
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
            if (n.activeNow) {
                Text("Aktif", style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.SemiBold, color = Color(0xFF15803D),
                    modifier = Modifier.background(Color(0xFFDCFCE7), RoundedCornerShape(50)).padding(horizontal = 10.dp, vertical = 4.dp))
            }
        }
        Spacer(Modifier.height(8.dp))
        Text(
            buildString {
                append("Setiap malam kecepatan internet naik")
                n.speed?.takeIf { it.isNotBlank() }?.let { append(" menjadi $it") }
                append(" otomatis.")
                if (n.uncounted) append(" Pemakaian di jam ini tidak mengurangi kuota.")
            },
            style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
    }
}

@Composable
private fun TopupCard(t: FupTopup, busy: Boolean, enabled: Boolean, onBuy: () -> Unit) {
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text(t.name.ifBlank { "Kuota ${formatGb(t.gb)}" }, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
                Text(
                    listOfNotNull("+${formatGb(t.gb)}", t.days.takeIf { it > 0 }?.let { "$it hari" }).joinToString(" · "),
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
                Spacer(Modifier.height(4.dp))
                Text(rupiah(t.price), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold,
                    color = MaterialTheme.colorScheme.primary)
            }
            Button(onClick = onBuy, enabled = enabled) {
                if (busy) CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
                else Text("Beli")
            }
        }
    }
}

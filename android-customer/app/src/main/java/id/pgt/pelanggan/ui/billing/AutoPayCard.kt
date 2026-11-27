package id.pgt.pelanggan.ui.billing

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Autorenew
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.Stable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.safeCall
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.formatDate
import id.pgt.pelanggan.ui.common.formatDateTime
import id.pgt.pelanggan.ui.common.rupiah
import id.pgt.pelanggan.ui.common.toast
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Job
import kotlinx.coroutines.launch

private val OkGreen = Color(0xFF15803D)
private val WarnAmber = Color(0xFFB45309)

/**
 * Status kartu "Bayar Otomatis" (GET saldo/auto-bayar). [info] null = kartu disembunyikan
 * (belum dimuat, server lama 404, fitur mati, atau gagal muat pertama).
 */
@Stable
class AutoPayState(private val scope: CoroutineScope) {
    var info by mutableStateOf<AutoPayInfo?>(null)
        private set
    var busy by mutableStateOf(false)
        private set
    private var job: Job? = null

    fun reload() {
        job?.cancel()
        job = scope.launch {
            when (val r = safeCall { BillingApi.autoPay() }) {
                is ApiResult.Success -> info = r.data.takeIf { it.enabled }
                // 404 = server belum punya endpoint → sembunyikan. Error lain: pertahankan data lama bila ada.
                is ApiResult.Error -> if (r.code == 404 || r.code == 403) info = null
            }
        }
    }

    /** Optimistic: ubah switch dulu, kembalikan bila gagal. [onChanged] dipanggil setelah server menyimpan. */
    fun toggle(on: Boolean, onError: (String) -> Unit, onChanged: () -> Unit) {
        val before = info ?: return
        if (busy) return
        busy = true
        info = before.copy(autoPay = on)
        job?.cancel()
        scope.launch {
            when (val r = safeCall { BillingApi.setAutoPay(on) }) {
                is ApiResult.Success -> {
                    info = info?.copy(autoPay = r.data.autoPay)
                    onChanged()
                    reload()
                }
                is ApiResult.Error -> {
                    info = info?.copy(autoPay = before.autoPay)
                    onError(r.message)
                }
            }
            busy = false
        }
    }
}

@Composable
fun rememberAutoPayState(): AutoPayState {
    val scope = rememberCoroutineScope()
    return remember { AutoPayState(scope) }
}

/**
 * Kartu "Bayar Otomatis" di layar Saldo. [onTopup] dipanggil dengan nominal saran (kekurangan saldo)
 * untuk mengisi form top up di layar yang sama; null = top up tidak tersedia (tombol disembunyikan).
 */
@Composable
fun AutoPayCard(state: AutoPayState, onTopup: ((Long) -> Unit)?, onChanged: () -> Unit) {
    val info = state.info ?: return
    val context = LocalContext.current
    var confirmOff by remember { mutableStateOf(false) }

    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Outlined.Autorenew, null, tint = MaterialTheme.colorScheme.primary)
            Spacer(Modifier.width(8.dp))
            Column(Modifier.weight(1f)) {
                Text("Bayar Otomatis", fontWeight = FontWeight.SemiBold)
                Text(
                    if (info.autoPay) "Aktif" else "Nonaktif",
                    style = MaterialTheme.typography.labelSmall,
                    color = if (info.autoPay) OkGreen else MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
            Switch(
                checked = info.autoPay,
                enabled = !state.busy,
                onCheckedChange = { on ->
                    if (on) state.toggle(true, { toast(context, it) }, onChanged)
                    else confirmOff = true
                },
            )
        }
        Spacer(Modifier.height(6.dp))
        Text(
            (info.payDayInfo?.takeIf { it.isNotBlank() } ?: "Saldo dipotong otomatis saat tagihan terbit.") +
                " Pastikan saldo cukup — isi saldo bisa via QRIS, VA, atau e-wallet.",
            style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
        )

        info.nextInvoice?.let { n ->
            Spacer(Modifier.height(12.dp))
            HorizontalDivider()
            Spacer(Modifier.height(12.dp))
            Text("Tagihan berikut", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text(n.number?.takeIf { it.isNotBlank() } ?: "Estimasi tagihan", fontWeight = FontWeight.SemiBold,
                        maxLines = 1, overflow = TextOverflow.Ellipsis)
                    if (!n.dueDate.isNullOrBlank()) Text(
                        "Jatuh tempo " + formatDate(n.dueDate),
                        style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                    )
                }
                Spacer(Modifier.width(8.dp))
                Text(rupiah(n.amount), fontWeight = FontWeight.Bold)
            }
            Spacer(Modifier.height(8.dp))
            val short = info.shortfall.toLong().coerceAtLeast(0)
            if (short <= 0) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(Icons.Outlined.CheckCircle, null, tint = OkGreen, modifier = Modifier.size(18.dp))
                    Spacer(Modifier.width(6.dp))
                    Text("Saldo cukup untuk tagihan ini", color = OkGreen, style = MaterialTheme.typography.bodySmall,
                        fontWeight = FontWeight.SemiBold)
                }
            } else {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(Icons.Outlined.ErrorOutline, null, tint = WarnAmber, modifier = Modifier.size(18.dp))
                    Spacer(Modifier.width(6.dp))
                    Text("Saldo kurang ${rupiah(short)}", color = WarnAmber, style = MaterialTheme.typography.bodySmall,
                        fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
                    if (onTopup != null) OutlinedButton(onClick = { onTopup(short) }) { Text("Isi Saldo") }
                }
            }
        }

        if (info.history.isNotEmpty()) {
            Spacer(Modifier.height(12.dp))
            HorizontalDivider()
            Spacer(Modifier.height(12.dp))
            Text("Pembayaran otomatis terakhir", style = MaterialTheme.typography.labelMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant)
            Column(Modifier.padding(top = 4.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                info.history.take(5).forEach { h ->
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(h.invoiceNumber ?: "Tagihan", style = MaterialTheme.typography.bodyMedium,
                                maxLines = 1, overflow = TextOverflow.Ellipsis)
                            if (!h.paidAt.isNullOrBlank()) Text(formatDateTime(h.paidAt), style = MaterialTheme.typography.labelSmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                        Spacer(Modifier.width(8.dp))
                        Text(rupiah(h.amount), fontWeight = FontWeight.SemiBold)
                    }
                }
            }
        }
    }

    if (confirmOff) AlertDialog(
        onDismissRequest = { confirmOff = false },
        title = { Text("Matikan bayar otomatis?") },
        text = { Text("Tagihan berikutnya tidak lagi dibayar otomatis dari saldo. Anda perlu membayarnya sendiri sebelum jatuh tempo.") },
        confirmButton = {
            Button(
                onClick = { confirmOff = false; state.toggle(false, { toast(context, it) }, onChanged) },
                colors = ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.error),
            ) { Text("Matikan") }
        },
        dismissButton = { TextButton(onClick = { confirmOff = false }) { Text("Batal") } },
    )
}

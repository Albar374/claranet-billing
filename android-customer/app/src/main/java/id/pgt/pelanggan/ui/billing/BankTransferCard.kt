package id.pgt.pelanggan.ui.billing

import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.AccountBalance
import androidx.compose.material.icons.outlined.ContentCopy
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.dp
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.safeCall
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.formatDateTime
import id.pgt.pelanggan.ui.common.rupiah
import id.pgt.pelanggan.ui.common.toast

/** Salin teks ke clipboard + toast. */
private fun copyText(context: Context, label: String, text: String) {
    val cm = context.getSystemService(Context.CLIPBOARD_SERVICE) as? ClipboardManager ?: return
    cm.setPrimaryClip(ClipData.newPlainText(label, text))
    toast(context, "$label disalin.")
}

/**
 * Instruksi transfer bank dengan kode unik (sejak 1.4.0) — `GET invoices/{id}/transfer`.
 * Tampil hanya bila app-config `features.bank_transfer` (dicek pemanggil) DAN server mengembalikan `enabled:true`
 * dengan minimal satu rekening; server lama / gagal → kartu tidak tampil (gagal jaringan → tombol coba lagi).
 * [remaining] ikut jadi kunci agar instruksi dimuat ulang setelah pembayaran sebagian.
 */
@Composable
fun BankTransferCard(invoiceId: Long, remaining: Double, checking: Boolean, onCheck: () -> Unit) {
    val context = LocalContext.current
    var info by remember { mutableStateOf<BankTransferInfo?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var attempt by remember { mutableIntStateOf(0) }
    LaunchedEffect(invoiceId, remaining, attempt) {
        error = null
        when (val r = safeCall { BillingApi.bankTransfer(invoiceId) }) {
            is ApiResult.Success -> info = r.data
            is ApiResult.Error -> if (info == null) error = r.message
        }
    }

    val data = info
    if (data == null) {
        val msg = error ?: return
        SectionCard {
            Text("Transfer Bank", fontWeight = FontWeight.SemiBold)
            Text(msg, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            TextButton(onClick = { attempt++ }) { Text("Coba lagi") }
        }
        return
    }
    if (!data.enabled || data.accounts.isEmpty() || data.amount <= 0) return

    val digits = data.amount.toLong().toString()
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Outlined.AccountBalance, null, tint = MaterialTheme.colorScheme.primary)
            Spacer(Modifier.width(8.dp))
            Text("Transfer Bank", fontWeight = FontWeight.SemiBold)
        }
        Spacer(Modifier.height(4.dp))
        Text(
            "Transfer TEPAT sesuai nominal di bawah (termasuk 3 digit kode unik) agar pembayaran terverifikasi otomatis.",
            style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
        Spacer(Modifier.height(12.dp))

        // Nominal persis — kode unik disorot.
        Column(
            Modifier.fillMaxWidth().background(MaterialTheme.colorScheme.primaryContainer.copy(alpha = 0.45f), RoundedCornerShape(12.dp))
                .padding(12.dp),
        ) {
            Text("Nominal transfer", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
            Row(verticalAlignment = Alignment.CenterVertically) {
                val text = rupiah(data.amount)
                val code = data.uniqueCode
                val hl = if (code > 0 && text.length > 3) 3 else 0
                Text(
                    buildAnnotatedString {
                        append(text.dropLast(hl))
                        if (hl > 0) withStyle(SpanStyle(color = Color(0xFFDC2626))) { append(text.takeLast(hl)) }
                    },
                    style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f),
                )
                CopyButton { copyText(context, "Nominal", digits) }
            }
            if (data.uniqueCode > 0) {
                Text(
                    "Sisa tagihan ${rupiah(remaining)} + kode unik ${data.uniqueCode}",
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
        }

        Spacer(Modifier.height(12.dp))
        Text("Ke salah satu rekening", style = MaterialTheme.typography.labelLarge)
        data.accounts.forEach { a ->
            val number = a.number.orEmpty()
            Row(Modifier.fillMaxWidth().padding(vertical = 6.dp), verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text(a.bank?.takeIf { it.isNotBlank() } ?: "Bank", style = MaterialTheme.typography.labelMedium,
                        color = MaterialTheme.colorScheme.primary, fontWeight = FontWeight.SemiBold)
                    Text(number, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                    a.name?.takeIf { it.isNotBlank() }?.let {
                        Text("a.n. $it", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                }
                if (number.isNotBlank()) CopyButton { copyText(context, "Nomor rekening", number.filter { !it.isWhitespace() && it != '-' }) }
            }
        }

        data.expiresAt?.let {
            Spacer(Modifier.height(4.dp))
            Text("Nominal berlaku sampai ${formatDateTime(it)}", style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        data.note?.takeIf { it.isNotBlank() }?.let {
            Spacer(Modifier.height(4.dp))
            Text(it, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        Spacer(Modifier.height(12.dp))
        OutlinedButton(onClick = onCheck, enabled = !checking, modifier = Modifier.fillMaxWidth()) {
            if (checking) CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp)
            else Text("Saya sudah transfer — cek status")
        }
    }
}

@Composable
private fun CopyButton(onClick: () -> Unit) {
    TextButton(onClick = onClick) {
        Icon(Icons.Outlined.ContentCopy, null, Modifier.size(16.dp))
        Spacer(Modifier.width(4.dp))
        Text("Salin")
    }
}

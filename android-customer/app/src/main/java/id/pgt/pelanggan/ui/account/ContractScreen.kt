package id.pgt.pelanggan.ui.account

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
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.Draw
import androidx.compose.material.icons.outlined.PictureAsPdf
import androidx.compose.material3.Button
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LifecycleEventEffect
import androidx.navigation.NavController
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.EmptyBox
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.ResultView
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.StatusBadge
import id.pgt.pelanggan.ui.common.formatDateTime
import id.pgt.pelanggan.ui.common.openUrl
import id.pgt.pelanggan.ui.common.rememberLoader

@Composable
fun ContractScreen(nav: NavController) {
    val context = LocalContext.current
    val loader = rememberLoader { AccountApi.contract() }
    // Kembali dari browser (tanda tangan) → muat ulang status. Resume pertama dilewati (sudah dimuat).
    var resumedOnce by remember { mutableStateOf(false) }
    LifecycleEventEffect(Lifecycle.Event.ON_RESUME) {
        if (resumedOnce) loader.reload(silent = true) else resumedOnce = true
    }

    AppScaffold("Kontrak", nav) { pad ->
        ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.padding(pad).fillMaxSize()) { res ->
            RefreshBox(loader.refreshing, { loader.reload(silent = true) }, Modifier.fillMaxSize()) {
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
                    verticalArrangement = Arrangement.spacedBy(16.dp),
                ) {
                    val k = res.contract
                    if (k == null) {
                        EmptyBox(
                            if (res.enabled) "Kontrak berlangganan Anda belum tersedia. Kami akan mengirimkannya bila sudah siap."
                            else "Fitur kontrak digital belum tersedia.",
                            Icons.Outlined.Description, Modifier.fillMaxWidth().padding(top = 48.dp),
                        )
                    } else {
                        ContractCard(k)
                        if (!k.signUrl.isNullOrBlank()) {
                            Button(onClick = { openUrl(context, k.signUrl) }, modifier = Modifier.fillMaxWidth()) {
                                Icon(Icons.Outlined.Draw, null, Modifier.size(18.dp))
                                Spacer(Modifier.width(8.dp))
                                Text("Tanda tangani sekarang")
                            }
                            Text(
                                "Halaman tanda tangan dibuka di browser. Setelah selesai, kembali ke aplikasi — status diperbarui otomatis.",
                                style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                            )
                        }
                        if (!k.pdfUrl.isNullOrBlank()) {
                            OutlinedButton(onClick = { openUrl(context, k.pdfUrl) }, modifier = Modifier.fillMaxWidth()) {
                                Icon(Icons.Outlined.PictureAsPdf, null, Modifier.size(18.dp))
                                Spacer(Modifier.width(8.dp))
                                Text("Lihat PDF")
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun ContractCard(k: Contract) {
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text("Nomor kontrak", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(k.number ?: "-", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
            }
            StatusBadge(
                when (k.status) { "signed" -> "done"; "sent" -> "pending"; else -> k.status },
                label = k.statusLabel ?: if (k.signed) "Sudah Ditandatangani" else "Belum Ditandatangani",
            )
        }
        Spacer(Modifier.height(12.dp))
        HorizontalDivider()
        Spacer(Modifier.height(4.dp))
        k.createdAt?.let { Row2("Dibuat", formatDateTime(it)) }
        k.sentAt?.let { Row2("Dikirim", formatDateTime(it)) }
        if (k.signed) {
            k.signerName?.let { Row2("Ditandatangani oleh", it) }
            k.signedAt?.let { Row2("Tanggal tanda tangan", formatDateTime(it)) }
        }
    }
}

@Composable
private fun Row2(label: String, value: String) {
    Row(Modifier.fillMaxWidth().padding(vertical = 5.dp)) {
        Text(label, Modifier.weight(1f), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Text(value, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.Medium)
    }
}

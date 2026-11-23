package id.pgt.pelanggan.ui.billing

import android.Manifest
import android.content.pm.PackageManager
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Download
import androidx.compose.material.icons.outlined.Refresh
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
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.FilterQuality
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import id.pgt.pelanggan.data.getOrNull
import id.pgt.pelanggan.data.safeCall
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.rupiah
import id.pgt.pelanggan.ui.common.toast
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import java.time.OffsetDateTime

/**
 * QRIS SNAP: QR dibuat lokal dari `qr_content`, hitung mundur `validity_period`, polling status tiap 5 detik
 * (qris-status ke gateway; bila gagal → payment-status lokal yang juga terisi oleh webhook).
 */
@Composable
internal fun QrisPanel(
    invoiceId: Long,
    invoiceNumber: String?,
    pay: PayResponse,
    modifier: Modifier,
    onPaid: () -> Unit,
    onRegenerate: () -> Unit,
    onCancel: () -> Unit,
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val content = pay.qrContent.orEmpty()
    val qr = remember(content) { runCatching { qrBitmap(content) }.getOrNull() }
    val expiresAt = remember(pay.validityPeriod) {
        pay.validityPeriod?.let { runCatching { OffsetDateTime.parse(it).toInstant().toEpochMilli() }.getOrNull() }
    }
    var now by remember { mutableLongStateOf(System.currentTimeMillis()) }
    val remainingSec = expiresAt?.let { ((it - now) / 1000).coerceAtLeast(0) }
    val expired = remainingSec == 0L
    val paidCallback by rememberUpdatedState(onPaid)

    LaunchedEffect(Unit) {
        while (isActive) { now = System.currentTimeMillis(); delay(1_000) }
    }
    LaunchedEffect(pay) {
        val partner = pay.partnerReferenceNo
        val ref = pay.referenceNo
        while (isActive) {
            delay(5_000)
            // Berhenti polling 2 menit setelah kedaluwarsa (pembayaran di detik terakhir masih tertangkap).
            if (expiresAt != null && System.currentTimeMillis() > expiresAt + 120_000) break
            val gw = if (!partner.isNullOrBlank() && !ref.isNullOrBlank())
                safeCall { BillingApi.qrisStatus(invoiceId, partner, ref) }.getOrNull() else null
            val paid = gw?.paid == true || safeCall { BillingApi.paymentStatus(invoiceId) }.getOrNull()?.paid == true
            if (paid) { paidCallback(); break }
        }
    }

    var saving by remember { mutableStateOf(false) }
    val amount = pay.amount
    fun doSave() {
        val bmp = qr ?: return
        saving = true
        scope.launch {
            val poster = qrPoster(bmp, listOfNotNull("QRIS " + rupiah(amount), invoiceNumber))
            val ok = saveToGallery(context, poster, "QRIS-" + (invoiceNumber ?: invoiceId.toString()).replace(Regex("[^A-Za-z0-9-]"), "-"))
            toast(context, if (ok) "QR disimpan ke galeri." else "Gagal menyimpan QR.")
            saving = false
        }
    }
    val permLauncher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
        if (granted) doSave() else toast(context, "Izin penyimpanan ditolak. Ambil tangkapan layar sebagai gantinya.")
    }

    Column(
        modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        SectionCard {
            Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                Text("Total pembayaran", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(rupiah(amount), style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold)
                if (invoiceNumber != null) Text(invoiceNumber, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Spacer(Modifier.height(16.dp))
                if (qr != null) {
                    Image(
                        bitmap = qr.asImageBitmap(),
                        contentDescription = "Kode QRIS",
                        filterQuality = FilterQuality.None,
                        alpha = if (expired) 0.15f else 1f,
                        modifier = Modifier.widthIn(max = 320.dp).fillMaxWidth().aspectRatio(1f)
                            .clip(RoundedCornerShape(12.dp)).background(Color.White),
                    )
                } else {
                    Text("QR tidak dapat ditampilkan.", color = MaterialTheme.colorScheme.error)
                }
                Spacer(Modifier.height(12.dp))
                when {
                    expired -> Text("QR sudah kedaluwarsa", color = MaterialTheme.colorScheme.error, fontWeight = FontWeight.SemiBold)
                    remainingSec != null -> Text(
                        "Berlaku %02d:%02d".format(remainingSec / 60, remainingSec % 60),
                        fontWeight = FontWeight.SemiBold, color = if (remainingSec < 60) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.primary,
                    )
                }
                if (!expired) {
                    Spacer(Modifier.height(8.dp))
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        CircularProgressIndicator(Modifier.size(14.dp), strokeWidth = 2.dp)
                        Spacer(Modifier.width(8.dp))
                        Text("Menunggu pembayaran…", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                }
            }
        }
        Text(
            "Scan QR di atas dengan aplikasi e-wallet atau m-banking (GoPay, OVO, DANA, ShopeePay, BCA, dll.). " +
                "Untuk membayar dari HP yang sama, simpan QR lalu pilih dari galeri di aplikasi pembayaran.",
            style = MaterialTheme.typography.bodySmall, textAlign = TextAlign.Center,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
        if (expired) {
            Button(onClick = onRegenerate, modifier = Modifier.fillMaxWidth()) {
                Icon(Icons.Outlined.Refresh, null); Spacer(Modifier.width(8.dp)); Text("Buat QR baru")
            }
        } else {
            Button(
                onClick = {
                    val needPerm = needsStoragePermission && ContextCompat.checkSelfPermission(
                        context, Manifest.permission.WRITE_EXTERNAL_STORAGE) != PackageManager.PERMISSION_GRANTED
                    if (needPerm) permLauncher.launch(Manifest.permission.WRITE_EXTERNAL_STORAGE) else doSave()
                },
                enabled = qr != null && !saving,
                modifier = Modifier.fillMaxWidth(),
            ) {
                Icon(Icons.Outlined.Download, null); Spacer(Modifier.width(8.dp)); Text("Simpan QR")
            }
        }
        OutlinedButton(onClick = onCancel, modifier = Modifier.fillMaxWidth()) { Text("Pilih metode lain") }
        TextButton(onClick = {
            scope.launch {
                val p = pay.partnerReferenceNo
                val r = pay.referenceNo
                val gwPaid = !p.isNullOrBlank() && !r.isNullOrBlank() &&
                    safeCall { BillingApi.qrisStatus(invoiceId, p, r) }.getOrNull()?.paid == true
                if (gwPaid || safeCall { BillingApi.paymentStatus(invoiceId) }.getOrNull()?.paid == true) paidCallback()
                else toast(context, "Pembayaran belum diterima.")
            }
        }) { Text("Cek status sekarang") }
    }
}

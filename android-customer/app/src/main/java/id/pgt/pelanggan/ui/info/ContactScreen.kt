package id.pgt.pelanggan.ui.info

import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.Chat
import androidx.compose.material.icons.outlined.Call
import androidx.compose.material.icons.outlined.Email
import androidx.compose.material.icons.outlined.LocationOn
import androidx.compose.material.icons.outlined.Map
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material.icons.outlined.SupportAgent
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import id.pgt.pelanggan.data.CoreApi
import id.pgt.pelanggan.ui.account.AppConfigRepo
import id.pgt.pelanggan.ui.chat.ChatCsButton
import id.pgt.pelanggan.ui.nav.Routes
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.ResultView
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.dialPhone
import id.pgt.pelanggan.ui.common.openUrl
import id.pgt.pelanggan.ui.common.openWhatsApp
import id.pgt.pelanggan.ui.common.rememberLoader
import id.pgt.pelanggan.ui.common.toast

private val WhatsAppGreen = Color(0xFF25D366)

@Composable
fun ContactScreen(nav: NavController) {
    val loader = rememberLoader { CoreApi.contact() }
    val context = LocalContext.current
    var chatOn by remember { mutableStateOf(AppConfigRepo.peek()?.features?.chat == true) }
    LaunchedEffect(Unit) {
        chatOn = runCatching { AppConfigRepo.get() }.getOrNull()?.features?.chat == true
    }
    AppScaffold("Hubungi Kami", nav) { pad ->
        ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.padding(pad).fillMaxSize()) { c ->
            RefreshBox(loader.refreshing, { loader.reload(silent = true) }, Modifier.padding(pad).fillMaxSize()) {
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    c.companyName?.takeIf { it.isNotBlank() }?.let {
                        Text(it, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.SemiBold)
                        Text("Kami siap membantu Anda.", style = MaterialTheme.typography.bodyMedium,
                            color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                    if (chatOn) SectionCard {
                        Text("Chat langsung di aplikasi", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                        Text("Dijawab cepat oleh asisten otomatis, bisa diteruskan ke CS kapan saja.",
                            style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        Spacer(Modifier.height(12.dp))
                        ChatCsButton(onClick = { nav.navigate(Routes.CHAT) }, modifier = Modifier.fillMaxWidth())
                    }
                    ContactCard(
                        icon = Icons.Outlined.SupportAgent, title = c.csName ?: "Customer Service",
                        subtitle = "Gangguan, pertanyaan layanan & teknis", whatsapp = c.csWhatsapp, phone = c.csPhone,
                        waText = "Halo ${c.csName ?: "CS"}, saya butuh bantuan.",
                    )
                    ContactCard(
                        icon = Icons.Outlined.Payments, title = c.paymentName ?: "Admin Pembayaran",
                        subtitle = "Tagihan, pembayaran & konfirmasi transfer", whatsapp = c.paymentWhatsapp, phone = c.paymentPhone,
                        waText = "Halo ${c.paymentName ?: "Admin"}, saya ingin bertanya tentang tagihan.",
                    )
                    val email = c.email?.takeIf { it.isNotBlank() }
                    val address = c.address?.takeIf { it.isNotBlank() }
                    val hours = c.hours?.takeIf { it.isNotBlank() }
                    if (email != null || address != null || hours != null) SectionCard {
                        if (hours != null) InfoRow(Icons.Outlined.Schedule, "Jam operasional", hours)
                        if (email != null) {
                            InfoRow(Icons.Outlined.Email, "Email", email)
                            OutlinedButton(onClick = { sendEmail(context, email) }, modifier = Modifier.padding(start = 34.dp, bottom = 8.dp)) {
                                Text("Kirim email")
                            }
                        }
                        if (address != null) {
                            InfoRow(Icons.Outlined.LocationOn, "Alamat", address)
                            OutlinedButton(
                                onClick = { openUrl(context, "https://www.google.com/maps/search/?api=1&query=" + Uri.encode(address)) },
                                modifier = Modifier.padding(start = 34.dp),
                            ) {
                                Icon(Icons.Outlined.Map, null, Modifier.size(18.dp)); Spacer(Modifier.width(6.dp)); Text("Buka peta")
                            }
                        }
                    }
                }
            }
        }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun ContactCard(icon: ImageVector, title: String, subtitle: String, whatsapp: String?, phone: String?, waText: String) {
    val context = LocalContext.current
    val wa = whatsapp?.takeIf { it.isNotBlank() }
    val tel = phone?.takeIf { it.isNotBlank() } ?: wa
    SectionCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(icon, null, tint = MaterialTheme.colorScheme.primary, modifier = Modifier.size(28.dp))
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(title, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                Text(subtitle, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                val numbers = listOfNotNull(wa?.let { "WA $it" }, phone?.takeIf { it.isNotBlank() && it != wa }?.let { "Telp $it" })
                if (numbers.isNotEmpty()) Text(numbers.joinToString(" · "), style = MaterialTheme.typography.bodySmall)
            }
        }
        Spacer(Modifier.height(12.dp))
        if (wa == null && tel == null) {
            Text("Kontak belum tersedia.", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        } else FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            if (wa != null) Button(
                onClick = { openWhatsApp(context, wa, waText) },
                colors = ButtonDefaults.buttonColors(containerColor = WhatsAppGreen, contentColor = Color.White),
            ) { Icon(Icons.AutoMirrored.Outlined.Chat, null, Modifier.size(18.dp)); Spacer(Modifier.width(6.dp)); Text("WhatsApp") }
            if (tel != null) OutlinedButton(onClick = { dialPhone(context, tel) }) {
                Icon(Icons.Outlined.Call, null, Modifier.size(18.dp)); Spacer(Modifier.width(6.dp)); Text("Telepon")
            }
        }
    }
}

@Composable
private fun InfoRow(icon: ImageVector, label: String, value: String) {
    Row(Modifier.padding(vertical = 6.dp), verticalAlignment = Alignment.Top) {
        Icon(icon, null, tint = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.size(22.dp))
        Spacer(Modifier.width(12.dp))
        Column {
            Text(label, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
            Text(value, style = MaterialTheme.typography.bodyMedium)
        }
    }
}

private fun sendEmail(context: Context, email: String) {
    try {
        context.startActivity(Intent(Intent.ACTION_SENDTO, Uri.parse("mailto:$email")).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
    } catch (_: ActivityNotFoundException) {
        toast(context, "Tidak ada aplikasi email.")
    }
}

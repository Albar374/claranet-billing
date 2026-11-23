package id.pgt.pelanggan.ui.tickets

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Check
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilterChip
import androidx.compose.material3.FilterChipDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.safeCall
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.rememberLoader
import id.pgt.pelanggan.ui.common.toast
import id.pgt.pelanggan.ui.nav.Routes
import kotlinx.coroutines.launch

/**
 * Lapor gangguan: POST /tickets {title, description?, complaint_type_id?}.
 * Catatan: endpoint API pelanggan belum menerima lampiran foto (hanya JSON), jadi tidak ada unggah foto.
 */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun NewTicketScreen(nav: NavController) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val types = rememberLoader { TicketApi.complaintTypes() }
    var typeId by rememberSaveable { mutableStateOf<Long?>(null) }
    var title by rememberSaveable { mutableStateOf("") }
    var description by rememberSaveable { mutableStateOf("") }
    var sending by rememberSaveable { mutableStateOf(false) }
    var titleError by rememberSaveable { mutableStateOf(false) }

    AppScaffold("Lapor Gangguan", nav) { pad ->
        Column(
            Modifier.padding(pad).fillMaxSize().imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp),
        ) {
            SectionCard {
                Text("Jenis keluhan", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
                Spacer(Modifier.height(8.dp))
                when (val r = types.result) {
                    null -> CircularProgressIndicator(Modifier.size(24.dp))
                    is ApiResult.Error -> Text(
                        "Gagal memuat jenis keluhan. ${r.message}", style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.error,
                    )
                    is ApiResult.Success -> if (r.data.isEmpty()) {
                        Text("Tulis keluhan Anda pada kolom di bawah.", style = MaterialTheme.typography.bodySmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant)
                    } else FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        r.data.forEach { t ->
                            val selected = typeId == t.id
                            FilterChip(
                                selected = selected,
                                onClick = {
                                    val prevName = r.data.firstOrNull { it.id == typeId }?.name
                                    typeId = if (selected) null else t.id
                                    // Judul otomatis = nama jenis keluhan selama pelanggan belum menulis judul sendiri.
                                    if (title.isBlank() || title == prevName) title = if (selected) "" else t.name
                                    titleError = false
                                },
                                label = { Text(t.name) },
                                leadingIcon = if (selected) {
                                    { Icon(Icons.Filled.Check, null, Modifier.size(FilterChipDefaults.IconSize)) }
                                } else null,
                            )
                        }
                    }
                }
            }

            SectionCard {
                OutlinedTextField(
                    value = title, onValueChange = { if (it.length <= 200) { title = it; titleError = false } },
                    label = { Text("Judul keluhan") }, placeholder = { Text("Mis. Internet mati sejak pagi") },
                    singleLine = true, isError = titleError,
                    supportingText = if (titleError) { { Text("Judul wajib diisi.") } } else null,
                    modifier = Modifier.fillMaxWidth(),
                )
                Spacer(Modifier.height(8.dp))
                OutlinedTextField(
                    value = description, onValueChange = { if (it.length <= 2000) description = it },
                    label = { Text("Keterangan (opsional)") },
                    placeholder = { Text("Ceritakan kendala, sejak kapan, lampu modem yang menyala, dll.") },
                    minLines = 4, maxLines = 10, modifier = Modifier.fillMaxWidth(),
                    supportingText = { Text("${description.length}/2000") },
                )
            }

            Button(
                onClick = {
                    if (title.isBlank()) { titleError = true; return@Button }
                    sending = true
                    scope.launch {
                        val r = safeCall { TicketApi.create(title.trim(), description.trim(), typeId) }
                        sending = false
                        when (r) {
                            is ApiResult.Success -> {
                                toast(context, "Tiket berhasil dibuat.")
                                nav.navigate(Routes.ticketDetail(r.data.id)) {
                                    popUpTo(Routes.NEW_TICKET) { inclusive = true }
                                }
                            }
                            is ApiResult.Error -> toast(context, r.message)
                        }
                    }
                },
                enabled = !sending && types.result != null,
                modifier = Modifier.fillMaxWidth().height(48.dp),
            ) {
                if (sending) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
                else Text("Kirim Laporan")
            }
            Text(
                "Tim kami akan menindaklanjuti laporan Anda. Perkembangan tiket dapat dipantau di menu Tiket.",
                style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
        }
    }
}

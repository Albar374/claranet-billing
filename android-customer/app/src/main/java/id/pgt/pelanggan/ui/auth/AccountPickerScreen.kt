package id.pgt.pelanggan.ui.auth

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import id.pgt.pelanggan.AuthState
import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.CoreApi
import id.pgt.pelanggan.data.safeCall
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.toast
import kotlinx.coroutines.launch

/**
 * Pilih akun bila satu nomor WA punya beberapa pelanggan (`linked_accounts` dari login).
 * Memilih akun lain → POST switch-account (token baru). [onDone] dipanggil setelah selesai.
 */
@Composable
fun AccountPickerScreen(onDone: () -> Unit) {
    val app = PelangganApp.instance
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val auth by app.auth.collectAsState()
    val currentId = (auth as? AuthState.LoggedIn)?.customer?.id
    val accounts = remember { app.session.linkedAccounts }
    var busyId by remember { mutableStateOf<Long?>(null) }

    AppScaffold("Pilih Akun") { pad ->
        LazyColumn(
            Modifier.fillMaxSize().padding(pad),
            contentPadding = PaddingValues(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            item {
                Text("Nomor Anda terhubung ke beberapa akun pelanggan. Pilih akun yang ingin dikelola.",
                    style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Spacer(Modifier.size(4.dp))
            }
            items(accounts, key = { "${it.company}-${it.id}" }) { acc ->
                val selected = acc.id == currentId
                SectionCard(onClick = {
                    if (busyId != null) return@SectionCard
                    if (selected) { onDone(); return@SectionCard }
                    busyId = acc.id
                    scope.launch {
                        when (val r = safeCall { CoreApi.switchAccount(acc.id, acc.company) }) {
                            is ApiResult.Success -> { app.onLoggedIn(r.data, fromSwitch = true); r.data.message?.let { toast(context, it) }; onDone() }
                            is ApiResult.Error -> toast(context, r.message)
                        }
                        busyId = null
                    }
                }) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Box(
                            Modifier.size(40.dp).background(MaterialTheme.colorScheme.primaryContainer, CircleShape),
                            contentAlignment = Alignment.Center,
                        ) { Text(acc.name.take(1).uppercase(), fontWeight = FontWeight.Bold, color = MaterialTheme.colorScheme.onPrimaryContainer) }
                        Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(acc.name, fontWeight = FontWeight.SemiBold)
                            Text("ID ${acc.customerId ?: acc.id}", style = MaterialTheme.typography.bodySmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                        when {
                            busyId == acc.id -> CircularProgressIndicator(Modifier.size(22.dp), strokeWidth = 2.dp)
                            selected -> Icon(Icons.Filled.CheckCircle, "Akun aktif", tint = MaterialTheme.colorScheme.primary)
                        }
                    }
                }
            }
        }
    }
}

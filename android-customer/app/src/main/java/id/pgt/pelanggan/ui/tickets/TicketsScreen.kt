package id.pgt.pelanggan.ui.tickets

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.ConfirmationNumber
import androidx.compose.material.icons.outlined.ReportProblem
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExtendedFloatingActionButton
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.PrimaryTabRow
import androidx.compose.material3.Tab
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.PagedResponse
import id.pgt.pelanggan.data.safeCall
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.EmptyBox
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.ResultView
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.StatusBadge
import id.pgt.pelanggan.ui.common.formatDateTime
import id.pgt.pelanggan.ui.common.toast
import id.pgt.pelanggan.ui.nav.Routes
import kotlinx.coroutines.launch

/** Filter daftar tiket: open = closed_at kosong, closed = sudah ditutup (server). */
private val FILTERS = listOf("open" to "Aktif", "closed" to "Selesai")

@Composable
@OptIn(ExperimentalMaterial3Api::class)
fun TicketsScreen(nav: NavController) {
    var filter by rememberSaveable { mutableIntStateOf(0) }
    val status = FILTERS[filter].first
    val scope = rememberCoroutineScope()
    val context = LocalContext.current

    var result by remember(status) { mutableStateOf<ApiResult<PagedResponse<Ticket>>?>(null) }
    var extra by remember(status) { mutableStateOf<List<Ticket>>(emptyList()) }
    var page by remember(status) { mutableIntStateOf(1) }
    var lastPage by remember(status) { mutableIntStateOf(1) }
    var refreshing by remember { mutableStateOf(false) }
    var loadingMore by remember { mutableStateOf(false) }
    var surveyKey by remember { mutableIntStateOf(0) }

    suspend fun loadFirst(silent: Boolean) {
        if (silent) refreshing = true else result = null
        val r = safeCall { TicketApi.tickets(status, 1) }
        val keepOld = silent && r is ApiResult.Error && result is ApiResult.Success
        if (!keepOld) result = r
        if (r is ApiResult.Success) {
            extra = emptyList(); page = 1; lastPage = r.data.meta.lastPage
        } else if (keepOld) toast(context, (r as ApiResult.Error).message)
        refreshing = false
    }

    // Muat ulang setiap kali layar tampil lagi (mis. kembali dari Buat Tiket / Detail).
    LaunchedEffect(status) { loadFirst(silent = result != null) }

    AppScaffold(
        "Tiket",
        floatingActionButton = {
            ExtendedFloatingActionButton(
                onClick = { nav.navigate(Routes.NEW_TICKET) },
                icon = { Icon(Icons.Outlined.ReportProblem, null) },
                text = { Text("Lapor Gangguan") },
            )
        },
    ) { pad ->
        Column(Modifier.padding(pad).fillMaxSize()) {
            PrimaryTabRow(selectedTabIndex = filter) {
                FILTERS.forEachIndexed { i, (_, label) ->
                    Tab(selected = filter == i, onClick = { filter = i }, text = { Text(label) })
                }
            }
            ResultView(result, retry = { scope.launch { loadFirst(false) } }) { first ->
                val list = first.data + extra
                RefreshBox(refreshing, { scope.launch { loadFirst(true); surveyKey++ } }, Modifier.fillMaxSize()) {
                    LazyColumn(
                        Modifier.fillMaxSize(),
                        contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 12.dp, bottom = 96.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp),
                    ) {
                        // Survei kepuasan yang menunggu (tiket selesai / NPS) tampil di atas daftar.
                        item("surveys") { PendingSurveys(reloadKey = surveyKey) }
                        if (list.isEmpty()) item("empty") {
                            EmptyBox(
                                if (filter == 0) "Tidak ada tiket aktif.\nAda gangguan? Tekan \"Lapor Gangguan\"."
                                else "Belum ada tiket yang selesai.",
                                Icons.Outlined.ConfirmationNumber, Modifier.fillMaxWidth().padding(top = 32.dp),
                            )
                        }
                        items(list, key = { it.id }) { t -> TicketRow(t) { nav.navigate(Routes.ticketDetail(t.id)) } }
                        if (page < lastPage) item("more") {
                            Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
                                if (loadingMore) CircularProgressIndicator(Modifier.size(24.dp))
                                else TextButton(onClick = {
                                    loadingMore = true
                                    scope.launch {
                                        when (val r = safeCall { TicketApi.tickets(status, page + 1) }) {
                                            is ApiResult.Success -> {
                                                extra = extra + r.data.data.filter { n -> list.none { it.id == n.id } }
                                                page = r.data.meta.currentPage
                                                lastPage = r.data.meta.lastPage
                                            }
                                            is ApiResult.Error -> toast(context, r.message)
                                        }
                                        loadingMore = false
                                    }
                                }) { Text("Muat lebih banyak") }
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun TicketRow(t: Ticket, onClick: () -> Unit) {
    SectionCard(onClick = onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(
                t.ticketNumber ?: "#${t.id}", style = MaterialTheme.typography.labelLarge,
                color = MaterialTheme.colorScheme.primary, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f),
            )
            StatusBadge(t.status)
        }
        Spacer(Modifier.height(6.dp))
        Text(
            t.title ?: t.complaintType ?: "Tiket gangguan", style = MaterialTheme.typography.titleSmall,
            fontWeight = FontWeight.SemiBold, maxLines = 2, overflow = TextOverflow.Ellipsis,
        )
        if (!t.complaintType.isNullOrBlank() && t.complaintType != t.title) {
            Text(t.complaintType, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        Spacer(Modifier.height(6.dp))
        val dates = buildString {
            append("Dibuat ").append(formatDateTime(t.createdAt))
            if (t.closedAt != null) append(" · Selesai ").append(formatDateTime(t.closedAt))
        }
        Text(dates, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

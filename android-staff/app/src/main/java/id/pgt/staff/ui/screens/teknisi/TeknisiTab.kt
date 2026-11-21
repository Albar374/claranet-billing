package id.pgt.staff.ui.screens.teknisi

import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.rememberTgEnterState
import id.pgt.staff.ui.ds.motion.TgAnimatedCounter
import androidx.compose.foundation.lazy.itemsIndexed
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
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.Build
import androidx.compose.material.icons.outlined.ConfirmationNumber
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.LinkOff
import androidx.compose.material.icons.outlined.RequestPage
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material.icons.outlined.WifiTethering
import androidx.compose.material3.Text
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
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.navigation.NavHostController
import id.pgt.staff.Routes
import id.pgt.staff.data.HoldingPage
import id.pgt.staff.data.InventoryItem
import id.pgt.staff.data.ItemRequest
import id.pgt.staff.data.TicketPage
import id.pgt.staff.data.TicketSummary
import id.pgt.staff.deps
import id.pgt.staff.ui.components.EmptyState
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.RefreshOnResume
import id.pgt.staff.ui.components.StatusBadge
import id.pgt.staff.ui.components.TabHeader
import id.pgt.staff.ui.components.UiState
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgDialog
import id.pgt.staff.ui.ds.TgField
import id.pgt.staff.ui.ds.TgIconTile
import id.pgt.staff.ui.ds.TgInput
import id.pgt.staff.ui.ds.TgListItem
import id.pgt.staff.ui.ds.TgSegmented
import id.pgt.staff.ui.ds.TgSelect
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTabs
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgToastHost
import id.pgt.staff.ui.ds.TgToastState
import id.pgt.staff.ui.ds.TgYGroup
import id.pgt.staff.ui.ds.rememberTgToastState
import id.pgt.staff.ui.screens.hris.BottomActionBar
import id.pgt.staff.ui.screens.hris.MutedText
import id.pgt.staff.ui.screens.hris.PriorityBadge
import id.pgt.staff.ui.screens.hris.PriorityStrip
import androidx.compose.foundation.layout.IntrinsicSize
import id.pgt.staff.ui.screens.hris.StateContent
import kotlinx.coroutines.launch

@Composable
fun TeknisiTab(nav: NavHostController) {
    var tab by rememberSaveable { mutableIntStateOf(0) }
    TeknisiTabLayout(tab, onTab = { tab = it }) { selected ->
        when (selected) {
            0 -> TicketList(nav)
            1 -> MyItems()
            else -> Requests()
        }
    }
}

internal val TeknisiTabs = listOf("Tiket", "Barang saya", "Permintaan")

/** Kerangka tab Pekerjaan (judul besar + [TgTabs]); isi per tab lewat [body]. */
@Composable
internal fun TeknisiTabLayout(tab: Int, onTab: (Int) -> Unit, body: @Composable (Int) -> Unit) {
    Column(Modifier.fillMaxSize()) {
        TabHeader("Pekerjaan")
        TgTabs(TeknisiTabs, selected = tab, onSelect = onTab)
        Box(Modifier.weight(1f)) { body(tab) }
    }
}

private val TicketFilters = listOf("open" to "Aktif", "closed" to "Selesai", null to "Semua")

@Composable
private fun TicketList(nav: NavHostController) {
    val d = deps()
    var status by rememberSaveable { mutableStateOf<String?>("open") }
    var query by rememberSaveable { mutableStateOf("") }
    var applied by rememberSaveable { mutableStateOf("") }
    val vm = rememberResource("tickets-$status-$applied") { d.api.tickets(status, null, applied.ifBlank { null }, 1) }
    RefreshOnResume(vm)
    val state by vm.state.collectAsStateWithLifecycle()

    TicketListContent(
        state, status = status, onStatus = { status = it }, query = query, onQuery = { query = it },
        applied = applied, onSearch = { applied = query.trim() }, onRetry = { vm.load() },
        onOpen = { t -> nav.navigate(Routes.ticket(t.id)) },
    )
}

@Composable
internal fun TicketListContent(
    state: UiState<TicketPage>,
    status: String?,
    onStatus: (String?) -> Unit,
    query: String,
    onQuery: (String) -> Unit,
    applied: String,
    onSearch: () -> Unit,
    onRetry: () -> Unit,
    onOpen: (TicketSummary) -> Unit,
) {
    val enter = rememberTgEnterState()
    Column(Modifier.fillMaxSize()) {
        Column(
            Modifier.fillMaxWidth().padding(start = TgSpace.screenEdge, end = TgSpace.screenEdge, top = TgSpace.s3, bottom = TgSpace.s2),
            verticalArrangement = Arrangement.spacedBy(TgSpace.s2_5),
        ) {
            TgInput(
                query, onQuery, placeholder = "Cari nomor tiket atau judul", leadingIcon = Icons.Outlined.Search,
                keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search),
                keyboardActions = KeyboardActions(onSearch = { onSearch() }),
                contentDescription = "Cari tiket",
            )
            TgSegmented(
                TicketFilters.map { it.second },
                selected = TicketFilters.indexOfFirst { it.first == status }.coerceAtLeast(0),
                onSelect = { onStatus(TicketFilters[it].first) },
            )
        }
        StateContent(state, onRetry) { page ->
            LazyColumn(
                contentPadding = PaddingValues(start = TgSpace.screenEdge, end = TgSpace.screenEdge, top = TgSpace.s1_5, bottom = TgSpace.s3_5),
                verticalArrangement = Arrangement.spacedBy(TgSpace.s2_5),
            ) {
                if (page.data.isEmpty()) item {
                    EmptyState(
                        if (status == "open") "Tidak ada tiket aktif" else "Tiket tidak ditemukan",
                        if (applied.isNotBlank()) "Coba kata kunci lain." else "Tiket yang ditugaskan ke Anda akan muncul di sini.",
                        icon = Icons.Outlined.ConfirmationNumber,
                    )
                } else item(key = "count") {
                    Row(Modifier.fillMaxWidth().padding(horizontal = TgSpace.s1), verticalAlignment = Alignment.Bottom) {
                        TgAnimatedCounter(page.meta.total, style = TgTheme.type.h4)
                        Text(
                            " tiket " + when (status) { "open" -> "aktif"; "closed" -> "selesai"; else -> "" }.trim(),
                            style = TgTheme.type.body(4), color = TgTheme.colors.colorMuted, modifier = Modifier.padding(bottom = TgSpace.s1),
                        )
                    }
                }
                itemsIndexed(page.data, key = { _, it -> it.id }) { i, t ->
                    Box(Modifier.enter3d(i, enter, "$status-${t.id}")) { TicketCard(t) { onOpen(t) } }
                }
                if (page.meta.total > page.data.size) item {
                    MutedText(
                        "Menampilkan ${page.data.size} dari ${page.meta.total} tiket. Persempit dengan pencarian.",
                        Modifier.fillMaxWidth().padding(TgSpace.s2),
                    )
                }
            }
        }
    }
}

fun ticketTypeLabel(type: String?) = when (type) {
    "gangguan" -> "Gangguan"
    "pemasangan" -> "Pemasangan"
    "dismantle" -> "Dismantle"
    null -> "Tiket"
    else -> type.replaceFirstChar { it.uppercase() }
}

fun ticketStatusLabel(status: String?) = when (status) {
    "open" -> "Terbuka"
    "in_progress" -> "Dikerjakan"
    "pending" -> "Tertunda"
    "closed" -> "Selesai"
    null -> "-"
    else -> status.replace('_', ' ').replaceFirstChar { it.uppercase() }
}

internal fun ticketIcon(type: String?) = when (type) {
    "pemasangan" -> Icons.Outlined.WifiTethering
    "dismantle" -> Icons.Outlined.LinkOff
    else -> Icons.Outlined.Build
}

internal fun ticketTint(type: String?) = when (type) {
    "pemasangan" -> TgTint.Blue
    "dismantle" -> TgTint.Gray
    else -> TgTint.Orange
}

private fun ticketTitle(t: TicketSummary) = t.title?.ifBlank { null } ?: t.complaintType ?: ticketTypeLabel(t.type)

/** Baris tiket ringkas (dipakai beranda): ikon jenis, judul, nomor·pelanggan·waktu, badge status. */
@Composable
fun TicketRow(t: TicketSummary, onClick: () -> Unit) {
    TgListItem(
        title = ticketTitle(t),
        subtitle = listOfNotNull(t.number, t.customerName, Fmt.dateTime(t.createdAt)).joinToString(" · "),
        leading = { TgIconTile(ticketIcon(t.type), theme = ticketTint(t.type), size = TgControlSize.S3.height) },
        trailing = { StatusBadge(ticketStatusLabel(t.status), if (t.closedAt != null) "CLOSED" else t.status) },
        onClick = onClick,
    )
}

/** Kartu tiket di tab Pekerjaan: jenis + status, judul, pelanggan, prioritas & waktu. */
@Composable
internal fun TicketCard(t: TicketSummary, onClick: () -> Unit) {
    val c = TgTheme.colors
    TgCard(
        onClick = onClick, onClickLabel = "Buka tiket ${t.number ?: ""}",
        padding = PaddingValues(start = TgSpace.s2_5, end = TgSpace.s4, top = TgSpace.s3_5, bottom = TgSpace.s3_5),
    ) {
        Row(Modifier.height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
            PriorityStrip(t.priority)
            Column(Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.Top, horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
                    TgIconTile(ticketIcon(t.type), theme = ticketTint(t.type), size = TgControlSize.S4.height)
                    Column(Modifier.weight(1f)) {
                        MutedText(listOfNotNull(t.number, ticketTypeLabel(t.type)).joinToString(" · "), maxLines = 1)
                        Text(ticketTitle(t), style = TgTheme.type.h6, color = c.color, maxLines = 2, overflow = TextOverflow.Ellipsis)
                    }
                    StatusBadge(ticketStatusLabel(t.status), if (t.closedAt != null) "CLOSED" else t.status)
                }
                t.customerName?.let {
                    Spacer(Modifier.height(TgSpace.s2_5))
                    Text(it + (t.customerId?.let { id -> " · $id" } ?: ""), style = TgTheme.type.body(4), color = c.color, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
                Spacer(Modifier.height(TgSpace.s2_5))
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
                    PriorityBadge(t.priority)
                    Spacer(Modifier.weight(1f))
                    MutedText(Fmt.dateTime(t.createdAt), maxLines = 1)
                }
            }
        }
    }
}

@Composable
private fun MyItems() {
    val d = deps()
    val vm = rememberResource("my-items") { d.api.myItems(null) }
    val state by vm.state.collectAsStateWithLifecycle()
    MyItemsContent(state, onRetry = { vm.load() })
}

@Composable
internal fun MyItemsContent(state: UiState<HoldingPage>, onRetry: () -> Unit) {
    StateContent(state, onRetry) { page ->
        LazyColumn(contentPadding = PaddingValues(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5)) {
            if (page.data.isEmpty()) item {
                EmptyState("Tidak ada barang dipegang", "Barang dari gudang yang Anda bawa akan tampil di sini.", icon = Icons.Outlined.Inventory2)
            } else item {
                TgYGroup {
                    page.data.forEach { h ->
                        item {
                            TgListItem(
                                h.item.name, subtitle = listOfNotNull(h.item.code, h.item.category).joinToString(" · "),
                                leading = { TgIconTile(Icons.Outlined.Inventory2, theme = TgTint.Gray, size = TgControlSize.S3.height) },
                                trailing = {
                                    Text("${h.qty} ${h.item.unit ?: ""}".trim(), style = TgTheme.type.label(4).merge(TgTheme.type.tabular), color = TgTheme.colors.color)
                                },
                            )
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun Requests() {
    val d = deps()
    val scope = rememberCoroutineScope()
    val toast = rememberTgToastState()
    val vm = rememberResource("item-requests") { d.api.itemRequests() }
    val state by vm.state.collectAsStateWithLifecycle()
    var showForm by remember { mutableStateOf(false) }

    RequestsContent(state, onRetry = { vm.load() }, onNew = { showForm = true }, toast = toast)

    if (showForm) RequestDialog(
        onDismiss = { showForm = false },
        onSubmit = { item, qty, note ->
            scope.launch {
                val r = runCatching { d.api.requestItem(item.id, qty, note).message }
                showForm = false
                vm.load()
                toast.show(r.getOrElse { it.message ?: "Permintaan gagal." }, tone = if (r.isSuccess) TgTint.Green else TgTint.Red)
            }
        },
    )
}

@Composable
internal fun RequestsContent(
    state: UiState<List<ItemRequest>>,
    onRetry: () -> Unit,
    onNew: () -> Unit,
    toast: TgToastState? = null,
) {
    Column(Modifier.fillMaxSize()) {
        Box(Modifier.weight(1f)) {
            StateContent(state, onRetry) { list ->
                LazyColumn(contentPadding = PaddingValues(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5), verticalArrangement = Arrangement.spacedBy(TgSpace.cardGap)) {
                    if (list.isEmpty()) item {
                        EmptyState("Belum ada permintaan barang", "Ajukan permintaan barang ke gudang dari sini.", icon = Icons.Outlined.RequestPage)
                    }
                    items(list, key = { it.id }) { r ->
                        TgCard(padding = PaddingValues(TgSpace.s0)) {
                            TgListItem(
                                "${r.itemName ?: "-"} × ${r.quantity}",
                                subtitle = listOfNotNull(r.reference, Fmt.dateTime(r.createdAt), r.note).joinToString(" · "),
                                trailing = { StatusBadge(requestStatusLabel(r.status), r.status) },
                            )
                        }
                    }
                }
            }
            if (toast != null) TgToastHost(toast)
        }
        BottomActionBar {
            TgButton("Minta barang", onNew, Modifier.fillMaxWidth(), theme = TgTint.Blue, solid = true, size = TgControlSize.S5, iconLeft = Icons.Outlined.Add)
        }
    }
}

fun requestStatusLabel(s: String?) = when (s) {
    "pending" -> "Menunggu"
    "approved" -> "Disetujui"
    "rejected" -> "Ditolak"
    "completed", "done" -> "Selesai"
    null -> "-"
    else -> s.replaceFirstChar { it.uppercase() }
}

@Composable
private fun RequestDialog(onDismiss: () -> Unit, onSubmit: (InventoryItem, Int, String?) -> Unit) {
    val d = deps()
    var items by remember { mutableStateOf<List<InventoryItem>?>(null) }
    var loadError by remember { mutableStateOf<String?>(null) }
    LaunchedEffect(Unit) { runCatching { d.api.availableItems() }.onSuccess { items = it }.onFailure { loadError = it.message } }
    RequestDialogContent(items, loadError, onDismiss, onSubmit)
}

/** Dialog permintaan barang tanpa akses API; [items] null = daftar barang masih dimuat. */
@Composable
internal fun RequestDialogContent(
    items: List<InventoryItem>?,
    loadError: String?,
    onDismiss: () -> Unit,
    onSubmit: (InventoryItem, Int, String?) -> Unit,
) {
    var selected by remember { mutableStateOf<InventoryItem?>(null) }
    var search by remember { mutableStateOf("") }
    var qty by remember { mutableStateOf("1") }
    var note by remember { mutableStateOf("") }
    var sending by remember { mutableStateOf(false) }
    val filtered = items.orEmpty().filter { search.isBlank() || it.name.contains(search, true) || it.code?.contains(search, true) == true }.take(50)
    val canSend = selected != null && (qty.toIntOrNull() ?: 0) > 0 && !sending

    TgDialog(
        onDismiss = onDismiss,
        title = "Minta barang ke gudang",
        description = "Permintaan diteruskan ke admin gudang untuk disetujui.",
        icon = Icons.Outlined.Inventory2,
        iconTheme = TgTint.Blue,
        actions = {
            TgButton("Batal", onDismiss, variant = TgButtonVariant.Outlined, size = TgControlSize.S3)
            TgButton(
                "Kirim permintaan", { sending = true; onSubmit(selected!!, qty.toInt(), note.ifBlank { null }) },
                theme = TgTint.Blue, solid = true, size = TgControlSize.S3, enabled = canSend, loading = sending,
            )
        },
    ) {
        Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
            loadError?.let { Text(it, style = TgTheme.type.body(3), color = TgTheme.colors.tint(TgTint.Red).surface1.color) }
            TgField("Cari barang") {
                TgInput(search, { search = it }, placeholder = "Nama atau kode", leadingIcon = Icons.Outlined.Search, size = TgControlSize.S3)
            }
            TgField("Barang", required = true, help = if (items == null && loadError == null) "Memuat daftar barang…" else null) {
                TgSelect(
                    filtered, selected, { selected = it },
                    label = { it.name + (it.code?.let { k -> " · $k" } ?: "") },
                    placeholder = "Pilih barang", title = "Pilih barang", enabled = items != null,
                )
            }
            TgField("Jumlah ${selected?.unit ?: ""}".trim(), required = true) {
                TgInput(qty, { qty = it.filter(Char::isDigit).take(4) }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number))
            }
            TgField("Catatan (opsional)") {
                TgInput(note, { if (it.length <= 500) note = it })
            }
        }
    }
}

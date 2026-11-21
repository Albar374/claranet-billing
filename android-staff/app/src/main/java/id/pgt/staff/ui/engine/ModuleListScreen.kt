package id.pgt.staff.ui.engine

import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.rememberTgEnterState
import id.pgt.staff.ui.ds.TgTopBar
import id.pgt.staff.ui.ds.TgCardVariant
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.WindowInsetsSides
import androidx.compose.foundation.layout.only
import androidx.compose.foundation.layout.systemBars
import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.CalendarMonth
import androidx.compose.material.icons.outlined.Check
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.FilterList
import androidx.compose.material.icons.outlined.Inbox
import androidx.compose.material.icons.outlined.MoreVert
import androidx.compose.material.icons.outlined.Refresh
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material.icons.outlined.SearchOff
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshotFlow
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalFocusManager
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.LifecycleResumeEffect
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.compose.viewModel
import coil.compose.AsyncImage
import id.pgt.staff.data.ModuleAction
import id.pgt.staff.data.ModuleApi
import id.pgt.staff.data.ModuleField
import id.pgt.staff.data.ModuleFormException
import id.pgt.staff.data.ModuleMetric
import id.pgt.staff.data.ModuleRow
import id.pgt.staff.data.ModuleSchema
import id.pgt.staff.data.asText
import id.pgt.staff.data.modules
import id.pgt.staff.deps
import id.pgt.staff.ui.components.BackTopBar
import id.pgt.staff.ui.components.EmptyState
import id.pgt.staff.ui.components.ErrorState
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.Tone
import id.pgt.staff.ui.components.tint
import id.pgt.staff.ui.ds.TgAvatar
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgChip
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgIconTile
import id.pgt.staff.ui.ds.TgInput
import id.pgt.staff.ui.ds.TgListItem
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgShapes
import id.pgt.staff.ui.ds.TgSkeleton
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgSpinner
import id.pgt.staff.ui.ds.TgTabs
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgToastHost
import id.pgt.staff.ui.ds.TgToastState
import id.pgt.staff.ui.ds.TgYGroup
import id.pgt.staff.ui.ds.rememberTgToastState
import id.pgt.staff.ui.ds.tgShadow
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableSharedFlow
import kotlinx.coroutines.launch

private const val PerPage = 20

/** State tampilan daftar modul (dibaca [ModuleListContent]); diimplementasi [ModuleListViewModel] & data pratinjau. */
interface ModuleListState {
    val schema: ModuleSchema?
    val rows: List<ModuleRow>
    val initialError: String?
    val loading: Boolean
    val refreshing: Boolean
    val loadingMore: Boolean
    val moreError: Boolean
    val total: Int
    val query: String
    val summary: List<ModuleMetric>
    val filters: Map<String, String>
    val filterLabels: Map<String, String>
    fun reload(silent: Boolean = false, pull: Boolean = false)
    fun loadMore()
    fun retryMore()
    fun search(q: String)
    fun setFilter(key: String, value: String?, label: String? = null)
}

/** State daftar modul: schema, baris (paging), cari, filter. Bertahan saat rotasi layar. */
class ModuleListViewModel(private val api: ModuleApi, private val module: String, initialFilters: Map<String, String> = emptyMap()) : ViewModel(), ModuleListState {
    override var schema by mutableStateOf<ModuleSchema?>(null)
        private set
    override val rows = mutableStateListOf<ModuleRow>()
    override var initialError by mutableStateOf<String?>(null)
        private set
    override var loading by mutableStateOf(true)
        private set
    override var refreshing by mutableStateOf(false)
        private set
    override var loadingMore by mutableStateOf(false)
        private set
    override var moreError by mutableStateOf(false)
        private set
    override var total by mutableStateOf(0)
        private set
    override var query by mutableStateOf("")
        private set
    /** Ringkasan opsional (`summary`) dari halaman 1. */
    override var summary by mutableStateOf<List<ModuleMetric>>(emptyList())
        private set
    /** Nilai filter aktif (key → nilai) dan label tampilnya. */
    override val filters = mutableStateMapOf<String, String>()
    override val filterLabels = mutableStateMapOf<String, String>()
    val errors = MutableSharedFlow<String>(extraBufferCapacity = 1)

    private var page = 0
    private var lastPage = 1
    private var job: Job? = null
    private var searchJob: Job? = null
    val endReached: Boolean get() = page >= lastPage

    init { filters.putAll(initialFilters); reload() }

    /** Muat ulang dari halaman 1. [silent] = tanpa indikator (kembali ke layar), pertahankan halaman yang sudah dimuat. */
    override fun reload(silent: Boolean, pull: Boolean) {
        job?.cancel()
        val keepPages = if (silent) page.coerceIn(1, 5) else 1
        if (rows.isEmpty() && !silent) loading = true
        if (pull) refreshing = true
        initialError = null; moreError = false
        job = viewModelScope.launch {
            try {
                // Schema selalu diambil ulang di layar daftar agar hak akses (can.*) mengikuti role terbaru.
                if (schema == null || !silent) schema = api.schema(module, force = true)
                val fresh = mutableListOf<ModuleRow>()
                var p = 0; var last = 1; var count = 0
                var metrics = emptyList<ModuleMetric>()
                while (p < keepPages && p < last) {
                    val res = api.list(module, query.ifBlank { null }, p + 1, PerPage, filters.toMap())
                    if (p == 0) metrics = res.summary
                    fresh += res.data; p++; last = res.meta.lastPage.coerceAtLeast(1); count = res.meta.total
                }
                summary = metrics
                rows.clear(); rows.addAll(fresh.distinctBy { it.idText })
                page = p; lastPage = last; total = count
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                val msg = e.message ?: "Gagal memuat data."
                if (rows.isEmpty()) initialError = msg else if (!silent) errors.tryEmit(msg)
            } finally {
                loading = false; refreshing = false
            }
        }
    }

    override fun loadMore() {
        if (loading || loadingMore || refreshing || endReached || moreError || job?.isActive == true) return
        loadingMore = true
        job = viewModelScope.launch {
            try {
                val res = api.list(module, query.ifBlank { null }, page + 1, PerPage, filters.toMap())
                val known = rows.map { it.idText }.toHashSet()
                rows.addAll(res.data.filter { it.idText !in known })
                page += 1; lastPage = res.meta.lastPage.coerceAtLeast(1); total = res.meta.total
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                moreError = true
            } finally { loadingMore = false }
        }
    }

    override fun retryMore() { moreError = false; loadMore() }

    /** Cari dengan jeda 400 ms setelah berhenti mengetik. */
    override fun search(q: String) {
        query = q
        searchJob?.cancel()
        searchJob = viewModelScope.launch { delay(400); rows.clear(); reload() }
    }

    override fun setFilter(key: String, value: String?, label: String?) {
        if (value.isNullOrBlank()) { filters.remove(key); filterLabels.remove(key) }
        else { filters[key] = value; if (label != null) filterLabels[key] = label else filterLabels.remove(key) }
        rows.clear(); reload()
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ModuleListScreen(module: String, title: String, onBack: () -> Unit, onOpen: (module: String, id: String) -> Unit, onCreate: (module: String) -> Unit, initialFilters: Map<String, String> = emptyMap()) {
    val d = deps()
    // Modul aktif: bisa berganti lewat tab (`schema.tabs`, beberapa modul dalam satu item menu).
    var active by rememberSaveable(module) { mutableStateOf(module) }
    // Filter awal (dari `link.f` halaman native) hanya untuk modul yang dibuka, bukan tab saudara.
    val start = if (active == module) initialFilters else emptyMap()
    val vm: ModuleListViewModel = viewModel(key = "module-list-$active-${start.hashCode()}") { ModuleListViewModel(d.api.modules, active, start) }
    val toast = rememberTgToastState()
    var sheetFor by remember { mutableStateOf<ModuleField?>(null) }
    var dateFor by remember { mutableStateOf<ModuleField?>(null) }
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var confirmAction by remember { mutableStateOf<ModuleAction?>(null) }
    var formAction by remember { mutableStateOf<ModuleAction?>(null) }
    var running by remember { mutableStateOf<String?>(null) }

    // Muat ulang diam-diam saat layar kembali terlihat (mis. setelah simpan form / hapus di detail).
    val first = remember(vm) { booleanArrayOf(true) }
    LifecycleResumeEffect(vm) {
        if (!first[0]) vm.reload(silent = true)
        first[0] = false
        onPauseOrDispose { }
    }
    LaunchedEffect(vm) { vm.errors.collect { toast.show(it, tone = TgTint.Red) } }

    /** Aksi global (tanpa baris, id `_`): hasil → toast lalu muat ulang daftar. */
    fun runAction(a: ModuleAction, values: FieldValues? = null, onError: ((String) -> Unit)? = null) {
        running = a.key
        scope.launch {
            try {
                if (a.download) {
                    val saved = Downloads.runAction(context, d.api, active, null, a, values)
                    formAction = null
                    Downloads.announce(scope, toast, context, saved)
                    return@launch
                }
                val payload = values?.payload(context, a.fields, editing = false)
                val res = d.api.modules.action(active, null, a.key, payload, a.fields)
                formAction = null
                vm.reload(pull = true)
                toast.show(res.message?.ifBlank { null } ?: "${a.label} berhasil.", tone = TgTint.Green)
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                val msg = e.message ?: "${a.label} gagal."
                if (e is ModuleFormException && values != null) values.errors.putAll(e.errors)
                if (onError != null) onError(msg) else toast.show(msg, tone = TgTint.Red)
            } finally { running = null }
        }
    }

    ModuleListContent(
        state = vm, title = title, active = active, running = running, toast = toast,
        onBack = onBack, onTab = { active = it }, onOpen = { id -> onOpen(active, id) }, onCreate = { onCreate(active) },
        onGlobalAction = { a ->
            when {
                a.fields.isNotEmpty() -> formAction = a
                a.confirmText != null -> confirmAction = a
                else -> runAction(a)
            }
        },
        onSelectFilter = { sheetFor = it }, onDateFilter = { dateFor = it },
    )

    confirmAction?.let { a ->
        EngineConfirmDialog(a, onConfirm = { confirmAction = null; runAction(a) }, onDismiss = { confirmAction = null })
    }
    formAction?.let { a ->
        ActionFormSheet(active, a, running == a.key, onDismiss = { if (running == null) formAction = null }) { values, onErr -> runAction(a, values, onErr) }
    }

    sheetFor?.let { f ->
        OptionSheet(
            title = f.label, module = active, field = f, multiple = false,
            selected = listOfNotNull(vm.filters[f.key]), allLabel = "Semua",
            onDismiss = { sheetFor = null },
        ) { picked ->
            val o = picked.firstOrNull()
            vm.setFilter(f.key, o?.key, o?.label)
        }
    }
    dateFor?.let { f ->
        EngineDatePicker(vm.filters[f.key], f.min?.asText(), f.max?.asText(), onDismiss = { dateFor = null }) {
            vm.setFilter(f.key, it, Fmt.date(it))
        }
    }
}

/**
 * Tampilan daftar modul (tanpa akses jaringan langsung): top bar, tab modul saudara, kolom cari, chip filter,
 * kartu ringkasan, baris (YGroup) + paging, tombol Tambah. Dipakai [ModuleListScreen] dan galeri pratinjau.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
internal fun ModuleListContent(
    state: ModuleListState,
    title: String,
    active: String,
    running: String?,
    toast: TgToastState,
    onBack: () -> Unit,
    onTab: (String) -> Unit,
    onOpen: (id: String) -> Unit,
    onCreate: () -> Unit,
    onGlobalAction: (ModuleAction) -> Unit,
    onSelectFilter: (ModuleField) -> Unit,
    onDateFilter: (ModuleField) -> Unit,
) {
    val vm = state
    val c = TgTheme.colors
    val listState = rememberLazyListState()
    // Entrance 3D hanya gelombang pertama (indeks < 8, sekali per item) — paging/scroll tanpa animasi.
    val enter = rememberTgEnterState()
    val focus = LocalFocusManager.current
    var text by rememberSaveable { mutableStateOf(vm.query) }
    var menuOpen by remember { mutableStateOf(false) }
    val schema = vm.schema
    val globalActions = schema?.actions.orEmpty().filter { it.isGlobal }
    val canCreate = schema != null && schema.can.create && schema.form != null
    val heading = schema?.title?.ifBlank { null } ?: title

    // Paging: muat halaman berikut saat 5 baris terakhir terlihat.
    LaunchedEffect(listState, vm) {
        snapshotFlow {
            val info = listState.layoutInfo
            (info.visibleItemsInfo.lastOrNull()?.index ?: 0) to info.totalItemsCount
        }.collect { (last, count) -> if (count > 0 && last >= count - 5) vm.loadMore() }
    }

    Box(Modifier.fillMaxSize().background(c.page)) {
        Scaffold(
            containerColor = c.page,
            topBar = {
                // Judul besar yang melipat saat daftar digulir (dibaca di lambda → tanpa recomposition per frame).
                TgTopBar(
                    heading, subtitle = if (vm.total > 0) "${vm.total} data" else null, onBack = onBack, large = true,
                    insets = WindowInsets.systemBars.only(WindowInsetsSides.Top + WindowInsetsSides.Horizontal),
                    collapseFraction = { if (listState.firstVisibleItemIndex > 0) 1f else listState.firstVisibleItemScrollOffset / 160f },
                ) {
                    if (globalActions.isNotEmpty()) TgIconButton(Icons.Outlined.MoreVert, "Aksi lain", { menuOpen = true }, enabled = running == null)
                }
            },
            floatingActionButton = {
                if (canCreate) TgButton(
                    "Tambah", onCreate,
                    Modifier.tgShadow(TgTheme.shadow.md, TgShapes.pill),
                    theme = TgTint.Blue, solid = true, size = TgControlSize.S5, iconLeft = Icons.Outlined.Add, circular = false,
                )
            },
        ) { pad ->
            Column(Modifier.fillMaxSize().padding(pad)) {
                val tabs = schema?.tabs.orEmpty().takeIf { t -> t.size >= 2 && t.any { it.key == active } }
                if (tabs != null) TgTabs(
                    tabs.map { it.label.ifBlank { it.key } },
                    selected = tabs.indexOfFirst { it.key == active }.coerceAtLeast(0),
                    onSelect = { i ->
                        val t = tabs[i]
                        if (t.key != active) {
                            text = ""; focus.clearFocus()
                            onTab(t.key)
                        }
                    },
                    scrollable = tabs.size > 3,
                )
                if (schema?.list?.canSearch != false) {
                    TgInput(
                        value = text, onValueChange = { text = it; vm.search(it.trim()) },
                        placeholder = "Cari ${heading.lowercase()}",
                        leadingIcon = Icons.Outlined.Search,
                        trailing = if (text.isNotEmpty()) ({
                            TgIconButton(Icons.Outlined.Close, "Hapus pencarian", {
                                text = ""; focus.clearFocus()
                                if (vm.query.isNotEmpty()) vm.search("")
                            }, size = TgControlSize.S3)
                        }) else null,
                        keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search),
                        keyboardActions = KeyboardActions(onSearch = { focus.clearFocus() }),
                        contentDescription = "Cari ${heading.lowercase()}",
                        modifier = Modifier.fillMaxWidth().padding(start = TgSpace.screenEdge, end = TgSpace.screenEdge, top = TgSpace.s3),
                    )
                }
                val filters = schema?.list?.filters.orEmpty().filter { !it.hidden }
                if (filters.isNotEmpty()) FilterChips(filters, vm, onSelect = onSelectFilter, onDate = onDateFilter)
                else Spacer(Modifier.height(TgSpace.s2))

                when {
                    vm.loading && vm.rows.isEmpty() -> ListSkeleton()
                    vm.initialError != null -> Box(Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
                        ErrorState(vm.initialError!!, onRetry = { vm.reload() })
                    }
                    else -> PullToRefreshBox(isRefreshing = vm.refreshing, onRefresh = { vm.reload(pull = true) }, modifier = Modifier.fillMaxSize()) {
                        LazyColumn(
                            state = listState, modifier = Modifier.fillMaxSize(),
                            contentPadding = PaddingValues(start = TgSpace.screenEdge, end = TgSpace.screenEdge, top = TgSpace.s1_5, bottom = if (canCreate) 96.dp else TgSpace.s3_5),
                        ) {
                            if (vm.summary.isNotEmpty()) item(key = "summary", contentType = "summary") {
                                SummaryCard(vm.summary, Modifier.enter3d(0, enter, "summary"))
                                Spacer(Modifier.height(TgSpace.s3))
                            }
                            if (vm.rows.isEmpty()) item(key = "empty") {
                                val filtered = vm.query.isNotBlank() || vm.filters.isNotEmpty()
                                if (filtered) EmptyState("Data tidak ditemukan", "Coba kata kunci atau filter lain.", icon = Icons.Outlined.SearchOff)
                                else EmptyState("Belum ada data", if (canCreate) "Ketuk Tambah untuk membuat data baru." else null, icon = Icons.Outlined.Inbox)
                            }
                            val rows = vm.rows
                            itemsIndexed(rows, key = { _, r -> "r-" + r.idText }, contentType = { _, _ -> "row" }) { i, row ->
                                Box(
                                    (if (i < 8) Modifier.enter3d(i + 1, enter, row.idText) else Modifier)
                                        .groupItem(first = i == 0, last = i == rows.lastIndex),
                                ) {
                                    ModuleRowItem(row, schema, onClick = { onOpen(row.idText) })
                                }
                            }
                            if (vm.loadingMore) item(key = "more") {
                                Box(Modifier.fillMaxWidth().padding(TgSpace.s3_5), contentAlignment = Alignment.Center) { TgSpinner() }
                            }
                            if (vm.moreError) item(key = "more-error") {
                                Box(Modifier.fillMaxWidth().padding(top = TgSpace.s2), contentAlignment = Alignment.Center) {
                                    TgButton("Gagal memuat. Coba lagi", { vm.retryMore() }, variant = TgButtonVariant.Chromeless, theme = TgTint.Blue, iconLeft = Icons.Outlined.Refresh)
                                }
                            }
                        }
                    }
                }
            }
        }
        TgToastHost(toast)
    }

    if (menuOpen) EngineActionSheet("Aksi ${heading.lowercase()}", globalActions, onDismiss = { menuOpen = false }, onPick = onGlobalAction)
}

/** Kerangka muat: kartu ringkasan + baris daftar. */
@Composable
private fun ListSkeleton() {
    Column(Modifier.fillMaxWidth().padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s1_5), verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
        TgCard {
            Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
                repeat(3) {
                    Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(TgSpace.s1_5)) {
                        TgSkeleton(Modifier.fillMaxWidth(0.7f), 12.dp)
                        TgSkeleton(Modifier.fillMaxWidth(0.5f), 20.dp)
                    }
                }
            }
        }
        TgYGroup {
            repeat(6) {
                item {
                    Row(Modifier.fillMaxWidth().height(68.dp).padding(horizontal = TgSpace.s3_5), verticalAlignment = Alignment.CenterVertically) {
                        TgSkeleton(Modifier.size(44.dp), 44.dp, androidx.compose.foundation.shape.CircleShape)
                        Spacer(Modifier.width(TgSpace.s3))
                        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(TgSpace.s1_5)) {
                            TgSkeleton(Modifier.fillMaxWidth(0.6f), 14.dp)
                            TgSkeleton(Modifier.fillMaxWidth(0.85f), 12.dp)
                        }
                    }
                }
            }
        }
    }
}

/**
 * Ringkasan angka (`summary`) di atas daftar = hero strip: metrik pertama besar (angka bergulir), sisanya kolom
 * 2–3 per baris di bawah hairline. Satu kartu, tanpa kartu di dalam kartu.
 */
@Composable
private fun SummaryCard(items: List<ModuleMetric>, modifier: Modifier = Modifier) {
    val c = TgTheme.colors
    val lead = items.first()
    val rest = items.drop(1)
    TgCard(modifier, padding = PaddingValues(TgSpace.cardPadding), variant = TgCardVariant.Elevated) {
        Column(Modifier.semantics(mergeDescendants = true) {}) {
            Text(lead.label.uppercase(), style = TgTheme.type.label(1), color = c.colorMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Spacer(Modifier.height(TgSpace.s1))
            RollingNumber(
                lead.text, style = TgTheme.type.stat(8), color = toneText(lead.tone),
            )
        }
        if (rest.isNotEmpty()) {
            Spacer(Modifier.height(TgSpace.s3))
            TgSeparator()
            Spacer(Modifier.height(TgSpace.s3))
            val cols = if (rest.size == 2 || rest.size == 4) 2 else 3
            Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
                rest.chunked(cols).forEach { line ->
                    Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
                        line.forEachIndexed { i, m ->
                            if (i > 0) TgSeparator(Modifier.fillMaxHeight(), vertical = true)
                            Column(Modifier.weight(1f).semantics(mergeDescendants = true) {}) {
                                Text(m.label, style = TgTheme.type.body(2), color = c.colorMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                RollingNumber(m.text, style = TgTheme.type.heading(5).merge(TgTheme.type.tabular), color = toneText(m.tone))
                            }
                        }
                        repeat(cols - line.size) { Spacer(Modifier.weight(1f)) }
                    }
                }
            }
        }
    }
}

@Composable
private fun FilterChips(filters: List<ModuleField>, vm: ModuleListState, onSelect: (ModuleField) -> Unit, onDate: (ModuleField) -> Unit) {
    Row(
        Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s2_5),
        horizontalArrangement = Arrangement.spacedBy(TgSpace.s2),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        filters.forEach { f ->
            val value = vm.filters[f.key]
            when (f.type) {
                "toggle" -> TgChip(
                    f.label, selected = value == "1", onClick = { vm.setFilter(f.key, if (value == "1") null else "1") },
                    icon = if (value == "1") Icons.Outlined.Check else null,
                )
                "date" -> TgChip(
                    if (value != null) "${f.label}: ${Fmt.date(value)}" else f.label,
                    selected = value != null,
                    onClick = { onDate(f) },
                    icon = Icons.Outlined.CalendarMonth,
                    onRemove = if (value != null) ({ vm.setFilter(f.key, null) }) else null,
                )
                else -> {
                    val label = value?.let { v -> vm.filterLabels[f.key] ?: f.options.firstOrNull { it.key == v }?.label ?: v }
                    TgChip(
                        if (label != null) "${f.label}: $label" else f.label,
                        selected = value != null, onClick = { onSelect(f) },
                        icon = Icons.Outlined.FilterList,
                        onRemove = if (value != null) ({ vm.setFilter(f.key, null) }) else null,
                    )
                }
            }
        }
    }
}

@Composable
private fun ModuleRowItem(row: ModuleRow, schema: ModuleSchema?, onClick: () -> Unit) {
    val serverUrl = engineServerUrl()
    val c = TgTheme.colors
    val title = row.title.ifBlank { "#${row.idText}" }
    val toneTint = row.badge?.tone?.let(::toneOf)?.takeIf { it != Tone.Neutral }?.tint()
    EngineRow(
        title,
        subtitle = row.subtitle,
        leading = {
            if (!row.avatar.isNullOrBlank()) TgAvatar(row.title.ifBlank { "#" }, size = 44.dp) {
                AsyncImage(
                    model = absoluteUrl(serverUrl, row.avatar), contentDescription = null, contentScale = ContentScale.Crop,
                    modifier = Modifier.fillMaxSize(),
                )
            } else {
                // Inisial judul (huruf) atau ikon modul (judul angka/kode), warna dari nada badge atau hash judul.
                val letters = row.title.any { it.isLetter() }
                GradientAvatar(
                    if (letters) row.title else null, toneTint ?: hashTint(title),
                    icon = if (letters) null else moduleIcon(schema?.icon),
                )
            }
        },
        trailing = if (row.badge != null || !row.meta.isNullOrBlank()) ({
            Column(horizontalAlignment = Alignment.End, verticalArrangement = Arrangement.spacedBy(TgSpace.s1_5)) {
                row.meta?.takeIf { it.isNotBlank() }?.let {
                    Text(it, style = TgTheme.type.label(2).merge(TgTheme.type.tabular), color = c.colorMuted, maxLines = 1)
                }
                row.badge?.takeIf { it.label.isNotBlank() }?.let { ToneBadge(it.label, it.tone) }
            }
        }) else null,
        chevron = row.badge == null && row.meta.isNullOrBlank(),
        onClick = onClick,
    )
}

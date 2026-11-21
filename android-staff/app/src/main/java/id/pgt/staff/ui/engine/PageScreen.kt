package id.pgt.staff.ui.engine

import id.pgt.staff.ui.ds.TgTopBar
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.WindowInsetsSides
import androidx.compose.foundation.layout.only
import androidx.compose.foundation.layout.systemBars
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.ArrowDropDown
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.Dashboard
import androidx.compose.material.icons.outlined.MoreVert
import androidx.compose.material.icons.outlined.Refresh
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.LifecycleResumeEffect
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.repeatOnLifecycle
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.compose.viewModel
import id.pgt.staff.data.ModuleAction
import id.pgt.staff.data.ModuleApi
import id.pgt.staff.data.ModuleField
import id.pgt.staff.data.ModuleFormException
import id.pgt.staff.data.PageData
import id.pgt.staff.data.PageLink
import id.pgt.staff.data.asText
import id.pgt.staff.data.modules
import id.pgt.staff.deps
import id.pgt.staff.ui.components.BackTopBar
import id.pgt.staff.ui.components.EmptyState
import id.pgt.staff.ui.components.ErrorState
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.LoadingSkeleton
import id.pgt.staff.ui.components.Tone
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.material.icons.outlined.CalendarMonth
import androidx.compose.material.icons.outlined.Check
import androidx.compose.material.icons.outlined.FilterList
import androidx.compose.ui.Alignment
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgChip
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgShapes
import id.pgt.staff.ui.ds.TgSkeleton
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgToastHost
import id.pgt.staff.ui.ds.TgToastState
import id.pgt.staff.ui.ds.rememberTgToastState
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableSharedFlow
import kotlinx.coroutines.launch

/** State tampilan halaman native (dibaca [PageContent]); diimplementasi [PageViewModel] & data pratinjau. */
interface PageState {
    val data: PageData?
    val error: String?
    val loading: Boolean
    val refreshing: Boolean
    val filters: Map<String, String>
    val filterLabels: Map<String, String>
    fun load(silent: Boolean = false, pull: Boolean = false)
    fun setFilter(key: String, value: String?, label: String? = null)
}

/** State halaman native: data blok + filter aktif. Bertahan saat rotasi layar. */
class PageViewModel(private val api: ModuleApi, private val key: String, initialFilters: Map<String, String>) : ViewModel(), PageState {
    override var data by mutableStateOf<PageData?>(null)
        private set
    override var error by mutableStateOf<String?>(null)
        private set
    override var loading by mutableStateOf(true)
        private set
    override var refreshing by mutableStateOf(false)
        private set
    override val filters = mutableStateMapOf<String, String>().apply { putAll(initialFilters) }
    override val filterLabels = mutableStateMapOf<String, String>()
    val errors = MutableSharedFlow<String>(extraBufferCapacity = 1)
    private var job: Job? = null

    init { load() }

    /** [silent] = auto-refresh / kembali ke layar (tanpa indikator, error diam bila data lama ada). */
    override fun load(silent: Boolean, pull: Boolean) {
        if (silent && job?.isActive == true) return
        job?.cancel()
        if (data == null && !silent) loading = true
        if (pull) refreshing = true
        job = viewModelScope.launch {
            try {
                val res = api.page(key, filters.toMap())
                // Nilai filter dari server (default) ikut tampil di chip.
                res.filters.forEach { f -> val v = f.value.asText(); if (v.isNotBlank() && f.key !in filters) filters[f.key] = v }
                data = res
                error = null
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                val msg = e.message ?: "Gagal memuat halaman."
                if (data == null) error = msg else if (!silent) errors.tryEmit(msg)
            } finally {
                loading = false; refreshing = false
            }
        }
    }

    override fun setFilter(key: String, value: String?, label: String?) {
        if (value.isNullOrBlank()) { filters.remove(key); filterLabels.remove(key) }
        else { filters[key] = value; if (label != null) filterLabels[key] = label else filterLabels.remove(key) }
        load(pull = true)
    }
}

/**
 * Halaman native (AppPage): dashboard, grafik, peta, monitor live, konsol, pratinjau.
 * Blok dirender native (lihat PageBlocks.kt); aksi global lewat dialog aksi engine (POST) atau unduhan (GET).
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun PageScreen(key: String, title: String, initialFilters: Map<String, String>, onBack: () -> Unit, onLink: (PageLink) -> Unit) {
    val d = deps()
    val vm: PageViewModel = viewModel(key = "page-$key-${initialFilters.hashCode()}") { PageViewModel(d.api.modules, key, initialFilters) }
    val toast = rememberTgToastState()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var confirmAction by remember { mutableStateOf<ModuleAction?>(null) }
    var formAction by remember { mutableStateOf<ModuleAction?>(null) }
    var running by remember { mutableStateOf<String?>(null) }
    var sheetFor by remember { mutableStateOf<ModuleField?>(null) }
    var dateFor by remember { mutableStateOf<ModuleField?>(null) }
    val data = vm.data
    val actions = data?.actionList.orEmpty()

    LaunchedEffect(vm) { vm.errors.collect { toast.show(it, tone = TgTint.Red) } }
    // Kembali ke layar → muat ulang diam-diam (mis. setelah ubah data di modul lain).
    val first = remember(vm) { booleanArrayOf(true) }
    LifecycleResumeEffect(vm) {
        if (!first[0]) vm.load(silent = true)
        first[0] = false
        onPauseOrDispose { }
    }
    // Monitor live: muat ulang tiap `refresh` detik selama layar tampil (RESUMED).
    val interval = data?.refresh ?: 0
    val lifecycle = LocalLifecycleOwner.current.lifecycle
    LaunchedEffect(vm, interval) {
        if (interval > 0) lifecycle.repeatOnLifecycle(Lifecycle.State.RESUMED) {
            while (true) { delay(interval.coerceAtLeast(3) * 1000L); vm.load(silent = true) }
        }
    }

    fun runAction(a: ModuleAction, values: FieldValues? = null, onError: ((String) -> Unit)? = null) {
        running = a.key
        scope.launch {
            try {
                if (a.download) {
                    val saved = Downloads.runAction(context, d.api, key, null, a, values)
                    formAction = null
                    Downloads.announce(scope, toast, context, saved)
                } else {
                    val payload = values?.payload(context, a.fields, editing = false)
                    val res = d.api.modules.action(key, null, a.key, payload, a.fields)
                    formAction = null
                    vm.load(pull = true)
                    toast.show(res.message?.ifBlank { null } ?: "${a.label} berhasil.", tone = TgTint.Green)
                }
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                val msg = e.message ?: "${a.label} gagal."
                if (e is ModuleFormException && values != null) values.applyErrors(e.errors)
                if (onError != null) onError(msg) else toast.show(msg, tone = TgTint.Red)
            } finally { running = null }
        }
    }

    fun trigger(a: ModuleAction) {
        when {
            a.fields.isNotEmpty() -> formAction = a
            a.confirmText != null -> confirmAction = a
            else -> runAction(a)
        }
    }

    PageContent(vm, title, running, toast, onBack, onLink, onAction = ::trigger, onSelectFilter = { sheetFor = it }, onDateFilter = { dateFor = it })

    confirmAction?.let { a ->
        EngineConfirmDialog(a, onConfirm = { confirmAction = null; runAction(a) }, onDismiss = { confirmAction = null })
    }
    formAction?.let { a ->
        ActionFormSheet(key, a, running == a.key, onDismiss = { if (running == null) formAction = null }) { values, onErr -> runAction(a, values, onErr) }
    }
    sheetFor?.let { f ->
        OptionSheet(
            title = f.label, module = key, field = f, multiple = false,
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

/** Tampilan halaman native: top bar (muat ulang + menu aksi), chip filter, kartu-kartu blok. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
internal fun PageContent(
    state: PageState,
    title: String,
    running: String?,
    toast: TgToastState,
    onBack: () -> Unit,
    onLink: (PageLink) -> Unit,
    onAction: (ModuleAction) -> Unit,
    onSelectFilter: (ModuleField) -> Unit,
    onDateFilter: (ModuleField) -> Unit,
) {
    val vm = state
    val c = TgTheme.colors
    val data = vm.data
    val actions = data?.actionList.orEmpty()
    val interval = data?.refresh ?: 0
    val heading = data?.title?.ifBlank { null } ?: title
    var menuOpen by remember { mutableStateOf(false) }
    val scroll = rememberScrollState()
    Box(Modifier.fillMaxSize().background(c.page)) {
        Scaffold(
            containerColor = c.page,
            topBar = {
                TgTopBar(
                    heading, subtitle = if (interval > 0) "Diperbarui tiap $interval detik" else null, onBack = onBack, large = true,
                    insets = WindowInsets.systemBars.only(WindowInsetsSides.Top + WindowInsetsSides.Horizontal),
                    collapseFraction = { scroll.value / 160f },
                ) {
                    // Monitor live: satu titik berdenyut (berhenti saat layar tidak tampil / reduce motion).
                    if (interval > 0) LiveDot(Modifier.align(Alignment.CenterVertically).semantics { contentDescription = "Live" })
                    TgIconButton(Icons.Outlined.Refresh, "Muat ulang", { vm.load(pull = true) }, enabled = !vm.refreshing)
                    if (actions.isNotEmpty()) TgIconButton(Icons.Outlined.MoreVert, "Aksi", { menuOpen = true }, enabled = running == null)
                }
            },
        ) { pad ->
            Column(Modifier.fillMaxSize().padding(pad)) {
                val filters = data?.filters.orEmpty().filter { !it.hidden }
                if (filters.isNotEmpty()) PageFilterChips(filters, vm, onSelect = onSelectFilter, onDate = onDateFilter)
                when {
                    vm.loading && data == null -> PageSkeleton()
                    data == null -> Box(Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
                        ErrorState(vm.error ?: "Gagal memuat halaman.", onRetry = { vm.load() })
                    }
                    else -> PullToRefreshBox(isRefreshing = vm.refreshing, onRefresh = { vm.load(pull = true) }, modifier = Modifier.fillMaxSize()) {
                        Column(
                            Modifier.fillMaxSize().verticalScroll(scroll)
                                .padding(start = TgSpace.screenEdge, end = TgSpace.screenEdge, top = if (filters.isEmpty()) TgSpace.s3 else TgSpace.s0, bottom = TgSpace.s3_5),
                            verticalArrangement = Arrangement.spacedBy(TgSpace.cardGap),
                        ) {
                            val blocks = data.blockObjects
                            if (blocks.isEmpty()) EmptyState("Belum ada data", "Halaman ini belum menampilkan informasi.", icon = Icons.Outlined.Dashboard)
                            blocks.forEach { b ->
                                PageBlock(b, data, onLink = onLink, onAction = { k -> actions.firstOrNull { it.key == k }?.let(onAction) }, running = running)
                            }
                            Spacer(Modifier.height(TgSpace.s2))
                        }
                    }
                }
            }
        }
        TgToastHost(toast)
    }
    if (menuOpen) EngineActionSheet("Aksi ${heading.lowercase()}", actions, onDismiss = { menuOpen = false }, onPick = onAction)
}

/** Kerangka muat halaman: grid statistik + dua kartu. */
@Composable
private fun PageSkeleton() {
    Column(Modifier.fillMaxWidth().padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3), verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
        repeat(2) {
            Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
                repeat(2) {
                    TgCard(Modifier.weight(1f), padding = PaddingValues(TgSpace.s3)) {
                        TgSkeleton(Modifier.size(32.dp), 32.dp, TgShapes.r4)
                        Spacer(Modifier.height(TgSpace.s2_5))
                        TgSkeleton(Modifier.fillMaxWidth(0.6f), 20.dp)
                    }
                }
            }
        }
        repeat(2) {
            TgCard {
                TgSkeleton(Modifier.fillMaxWidth(0.4f), 18.dp)
                Spacer(Modifier.height(TgSpace.s3))
                TgSkeleton(Modifier.fillMaxWidth(), 140.dp)
            }
        }
    }
}

@Composable
private fun PageFilterChips(filters: List<ModuleField>, vm: PageState, onSelect: (ModuleField) -> Unit, onDate: (ModuleField) -> Unit) {
    Row(
        Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s2_5),
        horizontalArrangement = Arrangement.spacedBy(TgSpace.s2),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        filters.forEach { f ->
            val value = vm.filters[f.key]
            val default = f.default.asText().ifBlank { null }
            when (f.type) {
                "toggle" -> TgChip(
                    f.label, selected = value == "1", onClick = { vm.setFilter(f.key, if (value == "1") "0" else "1") },
                    icon = if (value == "1") Icons.Outlined.Check else null,
                )
                "date", "month" -> {
                    // Filter berdefault (mis. tanggal hari ini) tidak dihapus, hanya diganti.
                    val clear = value != null && default == null
                    TgChip(
                        if (value != null) "${f.label}: ${Fmt.date(value)}" else f.label,
                        selected = value != null, onClick = { onDate(f) }, icon = Icons.Outlined.CalendarMonth,
                        onRemove = if (clear) ({ vm.setFilter(f.key, null) }) else null,
                    )
                }
                else -> {
                    val label = value?.let { v -> vm.filterLabels[f.key] ?: f.options.firstOrNull { it.key == v }?.label ?: v }
                    TgChip(
                        if (label != null) "${f.label}: $label" else f.label,
                        selected = value != null, onClick = { onSelect(f) }, icon = Icons.Outlined.FilterList,
                    )
                }
            }
        }
    }
}

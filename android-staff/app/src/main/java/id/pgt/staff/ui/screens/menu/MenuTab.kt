package id.pgt.staff.ui.screens.menu

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.CloudOff
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.ExpandMore
import androidx.compose.material.icons.outlined.Groups
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material.icons.outlined.SearchOff
import androidx.compose.material.icons.outlined.TaskAlt
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.platform.LocalFocusManager
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.stateDescription
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.navigation.NavHostController
import id.pgt.staff.Routes
import id.pgt.staff.data.MenuItem
import id.pgt.staff.data.MenuSection
import id.pgt.staff.data.WebMenu
import id.pgt.staff.deps
import id.pgt.staff.ui.components.CopyrightFooter
import id.pgt.staff.ui.components.RefreshOnResume
import id.pgt.staff.ui.components.UiState
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgCardVariant
import id.pgt.staff.ui.ds.TgShapes
import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.pressDepth
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgEmptyState
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgIconTile
import id.pgt.staff.ui.ds.TgInput
import id.pgt.staff.ui.ds.TgListItem
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSectionHeader
import id.pgt.staff.ui.ds.TgSkeleton
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgTopBar
import id.pgt.staff.ui.ds.TgYGroup
import id.pgt.staff.ui.screens.Tab

/** Warna ikon per seksi — stabil dari key agar tidak berubah tiap muat ulang. */
private val SectionTints = listOf(TgTint.Blue, TgTint.Green, TgTint.Yellow, TgTint.Orange, TgTint.Purple, TgTint.Teal)

private fun sectionTone(key: String): TgTint = SectionTints[Math.floorMod(key.hashCode(), SectionTints.size)]

/** Item daun hasil pencarian beserta asal seksinya. */
private data class FlatItem(val item: MenuItem, val origin: String, val tone: TgTint)

/**
 * Tab Menu: seluruh menu billing web sesuai role (sumber sama dengan sidebar web).
 * Item ber-modul native (`native`) / halaman native (`native_page`) / layar bawaan (`native_screen`)
 * dibuka native; WebView hanya cadangan untuk item tanpa ketiganya.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun MenuTab(nav: NavHostController, openTab: (Tab) -> Unit) {
    val d = deps()
    val f = d.me.features
    val vm = rememberResource("web-menu") { d.api.menu() }
    RefreshOnResume(vm)
    val state by vm.state.collectAsStateWithLifecycle()
    var query by rememberSaveable { mutableStateOf("") }
    // Key sub-grup yang terbuka, dipisah baris baru (String aman disimpan saat rotasi).
    var expandedRaw by rememberSaveable { mutableStateOf("") }
    val expanded = expandedRaw.split('\n').filter { it.isNotEmpty() }.toSet()
    fun toggle(key: String) {
        expandedRaw = (if (key in expanded) expanded - key else expanded + key).joinToString("\n")
    }

    fun openItem(item: MenuItem) {
        val native = item.native
        val page = item.nativePage
        val path = item.path
        when {
            // Layar bawaan aplikasi (native_screen) — tab bila tampil, selain itu layar turunan.
            item.nativeScreen == "absen" || item.route == "absen.dashboard" ->
                if (f.absensi) openTab(Tab.Absen) else nav.navigate(Routes.ABSEN)
            item.route == "teknisi.dashboard" && f.teknisi -> openTab(Tab.Teknisi)
            // Menu CCTV web → layar CCTV native (live/playback pakai pemutar aplikasi).
            f.cctv && item.route?.startsWith("cctv.") == true -> nav.navigate(Routes.CCTV)
            page != null -> nav.navigate(Routes.page(page, item.label))
            native != null -> nav.navigate(Routes.module(native, item.label))
            // Cadangan saja: server lama / menu tanpa modul native.
            path != null -> nav.navigate(Routes.web(path, item.label))
        }
    }

    MenuContent(
        state = state,
        hr = f.hr, approval = f.approval,
        query = query, onQueryChange = { query = it },
        expanded = expanded, onToggle = ::toggle,
        onOpen = ::openItem,
        onReload = { vm.load() },
        onHr = { nav.navigate(Routes.HR) },
        onApprovals = { nav.navigate(Routes.APPROVALS) },
        onPassword = { nav.navigate(Routes.PASSWORD) },
    )
}


/** Tab Menu stateless (dipakai layar asli & preview). */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun MenuContent(
    state: UiState<WebMenu>,
    hr: Boolean,
    approval: Boolean,
    query: String,
    onQueryChange: (String) -> Unit,
    expanded: Set<String>,
    onToggle: (String) -> Unit,
    onOpen: (MenuItem) -> Unit,
    onReload: () -> Unit,
    onHr: () -> Unit,
    onApprovals: () -> Unit,
    onPassword: () -> Unit,
) {
    val focus = LocalFocusManager.current
    val c = TgTheme.colors
    val layout = (state as? UiState.Content)?.data?.layout
    val subtitle = when (layout) {
        "admin" -> "Billing"
        "teknisi" -> "Portal Teknisi"
        "gudang" -> "Portal Gudang"
        "sales" -> "Portal Sales"
        "reseller" -> "Portal Reseller"
        else -> null
    }

    Column(Modifier.fillMaxSize().background(c.page)) {
        val scroll = rememberScrollState()
        // Large title melipat saat konten digulir.
        TgTopBar("Menu", subtitle = subtitle, large = true, collapseFraction = { (scroll.value / 160f).coerceIn(0f, 1f) })
        when (state) {
            UiState.Loading -> MenuSkeleton()
            is UiState.Error -> Box(Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
                TgEmptyState(
                    "Gagal memuat menu", body = state.message, icon = Icons.Outlined.CloudOff, theme = TgTint.Red,
                    action = { TgButton("Coba lagi", onReload, variant = TgButtonVariant.Outlined) },
                )
            }
            is UiState.Content -> PullToRefreshBox(isRefreshing = state.refreshing, onRefresh = onReload, modifier = Modifier.fillMaxSize()) {
                Column(
                    Modifier.fillMaxSize().verticalScroll(scroll).padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
                    verticalArrangement = Arrangement.spacedBy(TgSpace.s2_5),
                ) {
                    TgInput(
                        value = query, onValueChange = onQueryChange,
                        placeholder = "Cari menu",
                        leadingIcon = Icons.Outlined.Search,
                        contentDescription = "Cari menu",
                        trailing = if (query.isNotEmpty()) {
                            { TgIconButton(Icons.Outlined.Close, "Hapus pencarian", { onQueryChange("") }, size = TgControlSize.S2) }
                        } else null,
                        keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search),
                        keyboardActions = KeyboardActions(onSearch = { focus.clearFocus() }),
                    )

                    val q = query.trim()
                    if (q.isNotEmpty()) {
                        SearchResults(state.data, q, onOpen = onOpen)
                    } else {
                        QuickAccess(hr = hr, approval = approval, onHr = onHr, onApprovals = onApprovals, onPassword = onPassword)
                        state.data.sections.filter { it.items.isNotEmpty() }.forEach { section ->
                            MenuSectionCard(section, expanded, onToggle = onToggle, onOpen = onOpen)
                        }
                        if (state.data.sections.isEmpty()) {
                            TgEmptyState("Belum ada menu", body = "Akun Anda belum memiliki akses menu billing web.")
                        }
                    }
                    Spacer(Modifier.height(TgSpace.s2))
                    CopyrightFooter()
                }
            }
        }
    }
}

@Composable
private fun MenuSkeleton() {
    Column(Modifier.fillMaxWidth().padding(TgSpace.s3_5), verticalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
        TgSkeleton(Modifier.fillMaxWidth(), 44.dp)
        repeat(3) {
            Spacer(Modifier.height(TgSpace.s2))
            TgSkeleton(Modifier.fillMaxWidth(0.35f), 18.dp)
            TgYGroup {
                repeat(3) {
                    item {
                        androidx.compose.foundation.layout.Row(
                            Modifier.fillMaxWidth().padding(TgSpace.s3_5),
                            verticalAlignment = androidx.compose.ui.Alignment.CenterVertically,
                        ) {
                            TgSkeleton(Modifier.size(40.dp), 40.dp)
                            Spacer(Modifier.size(TgSpace.s3))
                            TgSkeleton(Modifier.fillMaxWidth(0.6f), 16.dp)
                        }
                    }
                }
            }
        }
    }
}

/** Satu kartu akses cepat (grid 2 kolom). */
private data class Quick(val title: String, val subtitle: String, val icon: androidx.compose.ui.graphics.vector.ImageVector, val tint: TgTint, val onClick: () -> Unit)

@Composable
private fun QuickAccess(hr: Boolean, approval: Boolean, onHr: () -> Unit, onApprovals: () -> Unit, onPassword: () -> Unit) {
    val items = buildList {
        if (hr) add(Quick("HR Management", "Kehadiran tim, izin & karyawan", Icons.Outlined.Groups, TgTint.Blue, onHr))
        if (approval) add(Quick("Persetujuan", "Koreksi absensi & reimbursement", Icons.Outlined.TaskAlt, TgTint.Yellow, onApprovals))
        add(Quick("Ganti password", "Login aplikasi & web billing", Icons.Outlined.Lock, TgTint.Gray, onPassword))
    }
    TgSectionHeader("Akses cepat")
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
        items.chunked(2).forEachIndexed { r, row ->
            Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
                row.forEachIndexed { i, q -> QuickCard(q, Modifier.weight(1f).fillMaxHeight().enter3d(r * 2 + i, key = q.title)) }
                if (row.size == 1) Spacer(Modifier.weight(1f))
            }
        }
    }
}

@Composable
private fun QuickCard(q: Quick, modifier: Modifier) {
    val c = TgTheme.colors
    // Press depth: kartu turun + bayangan mengecil saat ditekan.
    TgCard(
        modifier.pressDepth(shape = TgShapes.card), onClick = q.onClick, onClickLabel = "Buka ${q.title}",
        variant = TgCardVariant.Elevated, radius = TgRadius.card, padding = PaddingValues(TgSpace.s3_5),
    ) {
        TgIconTile(q.icon, theme = q.tint, size = 44.dp)
        Spacer(Modifier.height(TgSpace.s3))
        Text(q.title, style = TgTheme.type.label(4), color = c.color, maxLines = 1)
        Spacer(Modifier.height(TgSpace.s1))
        Text(q.subtitle, style = TgTheme.type.body(2), color = c.colorMuted, maxLines = 2)
    }
}

@Composable
private fun MenuSectionCard(section: MenuSection, expanded: Set<String>, onToggle: (String) -> Unit, onOpen: (MenuItem) -> Unit) {
    val tone = sectionTone(section.key)
    TgSectionHeader(section.label, Modifier.padding(top = TgSpace.s3_5))
    TgYGroup {
        section.items.forEach { item ->
            if (item.children.isEmpty()) {
                item {
                    TgListItem(
                        item.label,
                        leading = { TgIconTile(faIcon(item.icon), theme = tone) }, chevron = true,
                        onClick = { onOpen(item) },
                    )
                }
            } else {
                item {
                    // Sub-grup (mis. "Pelanggan" → daftar, tambah, impor): buka-tutup di tempat.
                    val groupKey = "${section.key}/${item.key}"
                    val isOpen = groupKey in expanded
                    val rotation by animateFloatAsState(if (isOpen) 180f else 0f, label = "chevron")
                    Column {
                        TgListItem(
                            item.label,
                            subtitle = "${item.children.size} menu",
                            leading = { TgIconTile(faIcon(item.icon), theme = tone) },
                            trailing = {
                                Icon(
                                    Icons.Outlined.ExpandMore, contentDescription = null,
                                    tint = TgTheme.colors.colorMuted, modifier = Modifier.rotate(rotation),
                                )
                            },
                            onClick = { onToggle(groupKey) },
                            modifier = Modifier.semantics { stateDescription = if (isOpen) "Terbuka" else "Tertutup" },
                        )
                        AnimatedVisibility(isOpen) {
                            Column(Modifier.background(TgTheme.colors.color(2))) {
                                item.children.forEach { child ->
                                    TgListItem(
                                        child.label,
                                        modifier = Modifier.padding(start = TgSpace.s3),
                                        leading = { TgIconTile(faIcon(child.icon.ifBlank { item.icon }), theme = tone, size = 32.dp) },
                                        chevron = true,
                                        onClick = { onOpen(child) },
                                    )
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun SearchResults(menu: WebMenu, query: String, onOpen: (MenuItem) -> Unit) {
    val results = remember(menu, query) {
        menu.sections.flatMap { section ->
            val tone = sectionTone(section.key)
            section.items.flatMap { item ->
                if (item.children.isEmpty()) listOf(FlatItem(item, section.label, tone))
                else item.children.map { FlatItem(it.copy(icon = it.icon.ifBlank { item.icon }), "${section.label} · ${item.label}", tone) }
            }
        }.filter { it.item.label.contains(query, ignoreCase = true) || it.origin.contains(query, ignoreCase = true) }
    }

    if (results.isEmpty()) {
        TgEmptyState("Menu tidak ditemukan", body = "Tidak ada menu yang cocok dengan \"$query\".", icon = Icons.Outlined.SearchOff)
        return
    }
    TgSectionHeader("${results.size} hasil", uppercase = true)
    TgYGroup {
        results.forEach { r ->
            item {
                TgListItem(
                    r.item.label, subtitle = r.origin,
                    leading = { TgIconTile(faIcon(r.item.icon), theme = r.tone) }, chevron = true,
                    onClick = { onOpen(r.item) },
                )
            }
        }
    }
}

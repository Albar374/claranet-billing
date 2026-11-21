package id.pgt.staff.ui.ds

import android.app.Activity
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBars
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.ArrowForward
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.CalendarMonth
import androidx.compose.material.icons.outlined.DeleteOutline
import androidx.compose.material.icons.outlined.Face
import androidx.compose.material.icons.outlined.Home
import androidx.compose.material.icons.outlined.Inbox
import androidx.compose.material.icons.outlined.KeyboardArrowDown
import androidx.compose.material.icons.outlined.Menu
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.Person
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material.icons.outlined.Settings
import androidx.compose.material.icons.outlined.Star
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.launch

/**
 * Galeri design system (HANYA build debug). Buka dengan
 * `adb shell am start -n id.pgt.staff.debug/id.pgt.staff.MainActivity --es ds_gallery 1`
 * Opsi: `--es ds_theme dark` (mulai tema gelap), `--es ds_section <nama>` (satu section,
 * nama = file referensi di scratchpad/design/ref, mis. button, select-open, sheet-open).
 */
@Composable
fun DsGallery() {
    val ctx = LocalContext.current
    val intent = remember { (ctx as? Activity)?.intent }
    val startDark = remember { intent?.getStringExtra("ds_theme") == "dark" }
    val only = remember { intent?.getStringExtra("ds_section")?.lowercase()?.removeSuffix("-light")?.removeSuffix("-dark") }
    var dark by remember { mutableStateOf(startDark) }
    TgTheme(dark) {
        val c = TgTheme.colors
        val toast = rememberTgToastState()
        val sections = gallerySections(toast)
        Box(Modifier.fillMaxSize().background(c.page)) {
            Column(Modifier.fillMaxSize()) {
                TgTopBar(
                    if (only != null) "DS · $only" else "Design System",
                    subtitle = "Premium 1.6.0 · Compose · " + if (dark) "gelap" else "terang",
                    large = only == null,
                    insets = WindowInsets.statusBars,
                    actions = {
                        TgButton(if (dark) "Terang" else "Gelap", { dark = !dark }, size = TgControlSize.S3)
                    },
                )
                val shown = if (only == null) sections else sections.filter { only in it.keys }
                // Section `motion`: galeri modul motion/3D (punya scroll sendiri → layar penuh, bukan item list).
                if (only == "motion") {
                    id.pgt.staff.ui.ds.motion.MotionGallery()
                } else LazyColumn(
                    Modifier.fillMaxSize(),
                    contentPadding = androidx.compose.foundation.layout.PaddingValues(TgSpace.s4),
                    verticalArrangement = Arrangement.spacedBy(TgSpace.s6),
                ) {
                    if (shown.isEmpty()) item { TgEmptyState("Section \"$only\" belum ada", body = "Tersedia: " + (sections.flatMap { it.keys } + "motion").joinToString(", ")) }
                    shown.forEach { sec ->
                        item(key = sec.keys.first()) {
                            Section(sec.title) { sec.content(only) }
                        }
                    }
                    item { Spacer(Modifier.navigationBarsPadding()) }
                }
            }
            TgToastHost(toast)
        }
    }
}

/** Satu section galeri; [keys] = nama-nama `ds_section` yang menampilkannya. */
private class GallerySection(
    val title: String,
    val keys: List<String>,
    val content: @Composable (only: String?) -> Unit,
)

private fun gallerySections(toast: TgToastState): List<GallerySection> = listOf(
    GallerySection("Warna", listOf("colors", "colors-p1", "colors-p2", "themes")) { Palettes() },
    GallerySection("Headings", listOf("headings")) { Headings() },
    GallerySection("Text", listOf("text", "typography")) { BodyText() },
    GallerySection("Button", listOf("button")) { Buttons() },
    GallerySection("Card & Surface", listOf("card", "surface")) { Cards() },
    GallerySection("Input", listOf("input", "inputs")) { InputDemo() },
    GallerySection("Field & Label", listOf("field", "label")) { FieldDemo() },
    GallerySection("Select", listOf("select", "select-open")) { SelectDemo(it == "select-open") },
    GallerySection("Switch", listOf("switch")) { SwitchDemo() },
    GallerySection("Checkbox", listOf("checkbox")) { CheckboxDemo() },
    GallerySection("RadioGroup", listOf("radio-group")) { RadioDemo() },
    GallerySection("Tabs", listOf("tabs", "tabs-2")) { TabsDemo() },
    GallerySection("Segmented / ToggleGroup", listOf("toggle-group", "segmented")) { SegmentedDemo() },
    GallerySection("ListItem", listOf("list-item")) { ListItemDemo() },
    GallerySection("YGroup", listOf("group")) { GroupDemo() },
    GallerySection("Separator", listOf("separator")) { SeparatorDemo() },
    GallerySection("Avatar", listOf("avatar")) { AvatarDemo() },
    GallerySection("Badge & Chip", listOf("badge", "chip")) { Chips() },
    GallerySection("Progress", listOf("progress")) { ProgressDemo() },
    GallerySection("Spinner & Skeleton", listOf("spinner", "skeleton")) { SpinnerDemo() },
    GallerySection("Sheet", listOf("sheet", "sheet-open")) { SheetDemo(it == "sheet-open") },
    GallerySection("Dialog", listOf("dialog", "dialog-open")) { DialogDemo(it == "dialog-open") },
    GallerySection("AlertDialog", listOf("alert-dialog", "alert-dialog-open")) { AlertDemo(it == "alert-dialog-open") },
    GallerySection("Toast", listOf("toast", "toast-open")) { ToastDemo(toast, it == "toast-open") },
    GallerySection("Accordion", listOf("accordion")) { AccordionDemo() },
    GallerySection("Popover", listOf("popover", "popover-open")) { PopoverDemo(it == "popover-open") },
    GallerySection("Slider", listOf("slider")) { SliderDemo() },
    GallerySection("Tooltip", listOf("tooltip")) { TooltipDemo() },
    GallerySection("TopBar & BottomNav", listOf("bars", "top-bar", "bottom-nav")) { BarsDemo() },
    GallerySection("Empty state & Section header", listOf("empty-state", "section-header")) { EmptyDemo() },
)

@Composable
private fun Section(title: String, content: @Composable ColumnScope.() -> Unit) {
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
        TgSectionHeader(title, uppercase = true)
        content()
    }
}

@Composable
private fun Palettes() {
    val c = TgTheme.colors
    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
        TgTint.entries.forEach { t ->
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(t.name, style = TgTheme.type.body(1), color = c.colorMuted, modifier = Modifier.width(64.dp))
                c.tint(t).palette.forEach { col ->
                    Box(Modifier.weight(1f).height(22.dp).background(col))
                }
            }
        }
        Spacer(Modifier.height(TgSpace.s2))
        Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
            listOf("page" to c.page, "bg" to c.background, "raised" to c.surfaceRaised, "press" to c.backgroundPress, "border" to c.borderColor, "muted" to c.colorMuted, "color" to c.color).forEach { (n, col) ->
                Column(horizontalAlignment = Alignment.CenterHorizontally, modifier = Modifier.weight(1f)) {
                    Box(Modifier.fillMaxWidth().height(32.dp).clip(TgShapes.r3).background(col).border(1.dp, c.borderColor, TgShapes.r3))
                    Text(n, style = TgTheme.type.body(1), color = c.colorMuted)
                }
            }
        }
        // Token premium 1.6.0: gradien brand, kaca, garis rambut, sorotan.
        Spacer(Modifier.height(TgSpace.s2))
        Box(
            Modifier.fillMaxWidth().height(96.dp).clip(TgShapes.card)
                .background(Brush.linearGradient(c.brandGradient)),
            contentAlignment = Alignment.Center,
        ) {
            Box(
                Modifier.padding(TgSpace.s3).clip(TgShapes.r6).background(c.glass)
                    .border(1.dp, c.glassBorder, TgShapes.r6).tgTopHighlight(TgShapes.r6, c.highlight)
                    .padding(horizontal = TgSpace.s4, vertical = TgSpace.s2),
            ) { Text("brandGradient + glass", style = TgTheme.type.label(3), color = c.color) }
        }
        Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s3), modifier = Modifier.padding(top = TgSpace.s3)) {
            listOf("xs" to TgTheme.shadow.xs, "sm" to TgTheme.shadow.sm, "md" to TgTheme.shadow.md, "lg" to TgTheme.shadow.lg).forEach { (n, sp) ->
                Box(
                    Modifier.weight(1f).height(56.dp).tgShadow(sp, TgShapes.r6).clip(TgShapes.r6).background(c.surfaceRaised)
                        .border(1.dp, c.hairline, TgShapes.r6),
                    contentAlignment = Alignment.Center,
                ) { Text(n, style = TgTheme.type.body(2), color = c.colorMuted) }
            }
        }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun Buttons() {
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
        FlowRow(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2), verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
            TgButtonVariant.entries.forEach { v -> TgButton(v.name, {}, variant = v) }
        }
        FlowRow(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2), verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
            listOf(TgTint.Accent, TgTint.Blue, TgTint.Red, TgTint.Green, TgTint.Yellow, TgTint.Orange, TgTint.Purple).forEach { t ->
                TgButton(t.name, {}, theme = t)
            }
        }
        FlowRow(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2), verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
            listOf(TgTint.Blue, TgTint.Red, TgTint.Green, TgTint.Purple).forEach { t ->
                TgButton("Solid", {}, theme = t, solid = true)
                TgButton("Outline", {}, theme = t, variant = TgButtonVariant.Outlined)
            }
        }
        Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2), verticalAlignment = Alignment.CenterVertically, modifier = Modifier.horizontalScroll(rememberScrollState())) {
            TgControlSize.entries.forEach { s -> TgButton("\$${s.name.drop(1)}", {}, size = s) }
        }
        FlowRow(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2), verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
            TgButton("Tambah", {}, iconLeft = Icons.Outlined.Add, theme = TgTint.Blue, solid = true)
            TgButton("Lanjut", {}, iconRight = Icons.AutoMirrored.Outlined.ArrowForward)
            TgButton("Menyimpan", {}, loading = true, theme = TgTint.Blue, solid = true)
            TgButton("Nonaktif", {}, enabled = false)
            TgButton("Hapus", {}, theme = TgTint.Red, iconLeft = Icons.Outlined.DeleteOutline)
        }
        Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s1_5), verticalAlignment = Alignment.CenterVertically) {
            TgIconButton(Icons.Outlined.Search, "Cari", {})
            TgIconButton(Icons.Outlined.Notifications, "Notifikasi", {}, badge = true)
            TgIconButton(Icons.Outlined.Settings, "Pengaturan", {}, variant = TgButtonVariant.Default)
            TgIconButton(Icons.Outlined.Add, "Tambah", {}, theme = TgTint.Blue, solid = true, variant = TgButtonVariant.Default)
            TgIconButton(Icons.Outlined.Star, "Favorit", {}, variant = TgButtonVariant.Outlined)
        }
        TgButton("Lebar penuh (\$5)", {}, Modifier.fillMaxWidth(), theme = TgTint.Blue, solid = true, size = TgControlSize.S5)
    }
}

@Composable
private fun Cards() {
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
        TgCard(
            header = { Text("Card bordered", style = TgTheme.type.h6) },
            footer = {
                TgButton("Batal", {}, variant = TgButtonVariant.Outlined, size = TgControlSize.S3)
                TgButton("Simpan", {}, theme = TgTint.Blue, solid = true, size = TgControlSize.S3)
            },
        ) { Text("Isi kartu dengan header & footer.", style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted) }
        TgCard(elevate = true, bordered = false) {
            Text("Card elevate", style = TgTheme.type.h6)
            Text("Bayangan facet `elevated`.", style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted)
        }
        TgCard(onClick = {}) {
            Text("Card pressable", style = TgTheme.type.h6)
            Text("Tekan: warna press + skala 0.97.", style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted)
        }
        TgCard(theme = TgTint.Blue) { Text("Card theme=blue", style = TgTheme.type.h6) }
        TgCardVariant.entries.forEach { v ->
            TgCard(variant = v, onClick = {}) {
                Text("variant = ${v.name}", style = TgTheme.type.h6)
                Text("Radius 20, padding 20, garis rambut 1dp.", style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted)
            }
        }
        Box(Modifier.fillMaxWidth().clip(TgShapes.card).background(Brush.linearGradient(TgTheme.colors.brandGradient)).padding(TgSpace.s4)) {
            TgCard(variant = TgCardVariant.Glass) {
                Text("Glass di atas gradien", style = TgTheme.type.h6)
                Text("Permukaan kaca + sorotan atas.", style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted)
            }
        }
    }
}


@Composable
private fun Headings() {
    val t = TgTheme.type
    val c = TgTheme.colors
    Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
        Text("Display 52", style = t.display, color = c.color)
        Text("Display 36", style = t.displaySmall, color = c.color)
        Text("Rp 1.250.000", style = t.stat(9), color = c.color)
        listOf("Heading 1" to t.h1, "Heading 2" to t.h2, "Heading 3" to t.h3, "Heading 4" to t.h4, "Heading 5" to t.h5, "Heading 6" to t.h6).forEach { (n, s) ->
            Text(n, style = s, color = c.color)
        }
    }
}

@Composable
private fun BodyText() {
    val t = TgTheme.type
    val c = TgTheme.colors
    Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
        (1..8).forEach { Text("SizableText \$$it", style = t.body(it), color = c.color) }
        Text("Paragraph (\$4) — teks paragraf standar.", style = t.paragraph, color = c.color)
        Text("Muted \$3 — teks sekunder (\$gray11)", style = t.body(3), color = c.colorMuted)
        Text("Font: sistem (Roboto)", style = t.body(1), color = c.colorMuted)
    }
}

@Composable
private fun InputDemo() {
    var a by remember { mutableStateOf("") }
    var b by remember { mutableStateOf("Nilai terisi") }
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
        TgControlSize.entries.forEach { sz ->
            Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2), verticalAlignment = Alignment.CenterVertically) {
                TgInput("", {}, Modifier.weight(1f), placeholder = "Size \$${sz.name.drop(1)}…", size = sz)
                TgButton("Go", {}, size = sz)
            }
        }
        TgInput(a, { a = it }, placeholder = "Ketik nama…")
        TgInput(b, { b = it }, leadingIcon = Icons.Outlined.Search)
        TgInput("Tidak bisa diubah", {}, enabled = false)
        TgTextArea("", {}, placeholder = "TextArea — tulis catatan…")
    }
}

@Composable
private fun FieldDemo() {
    var name by remember { mutableStateOf("") }
    var on by remember { mutableStateOf(true) }
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
        TgField("Nama", help = "Ditampilkan di profil Anda.", required = true) { TgInput(name, { name = it }, placeholder = "Nama lengkap") }
        TgField("Email", error = "Format email tidak valid") { TgInput("budi@", {}, isError = true) }
        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
            TgLabel("Notifikasi")
            TgSwitch(on, { on = it })
        }
        TgButton("Buat akun", {}, Modifier.fillMaxWidth(), theme = TgTint.Accent)
    }
}

@Composable
private fun SelectDemo(open: Boolean) {
    var sel by remember { mutableStateOf<String?>("Apel") }
    TgField("Buah") {
        TgSelect(
            listOf("Apel", "Pir", "Blackberry", "Persik", "Aprikot", "Melon", "Pepaya"), sel, { sel = it },
            title = "Pilih buah", initiallyOpen = open,
        )
    }
}

@Composable
private fun SwitchDemo() {
    var s1 by remember { mutableStateOf(false) }
    var s2 by remember { mutableStateOf(true) }
    var s3 by remember { mutableStateOf(true) }
    Column {
        TgSwitch(s1, { s1 = it }, label = "Accept")
        TgSwitch(s2, { s2 = it }, label = "Accept")
        TgSwitch(s3, { s3 = it }, label = "theme=Blue", theme = TgTint.Blue)
        TgSwitch(true, null, label = "Nonaktif", enabled = false)
        TgSwitch(s1, { s1 = it }, contentDescription = "Notifikasi (tanpa label, ada contentDescription)")
    }
}

@Composable
private fun CheckboxDemo() {
    var c1 by remember { mutableStateOf(true) }
    var c2 by remember { mutableStateOf(false) }
    var c3 by remember { mutableStateOf(true) }
    Column {
        TgCheckbox(c1, { c1 = it }, label = "Accept terms and conditions")
        TgCheckbox(c2, { c2 = it }, label = "Accept terms and conditions")
        TgCheckbox(c3, { c3 = it }, label = "theme=Blue", theme = TgTint.Blue)
        TgCheckbox(false, null, label = "Nonaktif", enabled = false)
    }
}

@Composable
private fun RadioDemo() {
    var r by remember { mutableStateOf("Second value") }
    TgRadioGroup(listOf("Second value", "Third value", "Fourth value"), r, { r = it })
}

@Composable
private fun TabsDemo() {
    var t by remember { mutableIntStateOf(0) }
    var t2 by remember { mutableIntStateOf(0) }
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
        TgCard(padding = PaddingValues(0.dp)) {
            TgTabs(listOf(TgTabItem("Profile"), TgTabItem("Connections", count = 3), TgTabItem("Notifications")), t, { t = it })
            Text("Isi tab ${t + 1}", style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted, modifier = Modifier.padding(TgSpace.s4))
        }
        TgTabs(listOf("Hari ini", "Minggu ini", "Bulan ini", "Tahun ini", "Semua waktu"), t2, { t2 = it }, scrollable = true)
    }
}

@Composable
private fun SegmentedDemo() {
    var s by remember { mutableIntStateOf(1) }
    TgSegmented(listOf("Harian", "Mingguan", "Bulanan"), s, { s = it })
}

@Composable
private fun ListItemDemo() {
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
        TgListItem("Star", leading = { Icon(Icons.Outlined.Star, null) }, onClick = {})
        TgListItem("Riwayat absensi", subtitle = "30 hari terakhir", leading = { TgIconTile(Icons.Outlined.CalendarMonth, theme = TgTint.Blue, size = 36.dp) }, chevron = true, onClick = {})
        TgListItem("Pengaturan", subtitle = "Subtitle", leading = { Icon(Icons.Outlined.Settings, null) }, trailing = { TgBadge("Baru", theme = TgTint.Purple) }, onClick = {})
    }
}

@Composable
private fun GroupDemo() {
    TgYGroup {
        item { TgListItem("First", leading = { Icon(Icons.Outlined.Star, null) }, onClick = {}) }
        item { TgListItem("Second", subtitle = "Second subtitle", leading = { Icon(Icons.Outlined.Face, null) }, chevron = true, onClick = {}) }
        item { TgListItem("Third", leading = { Icon(Icons.Outlined.Settings, null) }, onClick = {}) }
    }
}

@Composable
private fun SeparatorDemo() {
    val c = TgTheme.colors
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
        Text("Tamagui", style = TgTheme.type.h6, color = c.color)
        Text("Pustaka komponen lintas platform.", style = TgTheme.type.body(3), color = c.colorMuted)
        TgSeparator()
        Row(Modifier.height(20.dp), horizontalArrangement = Arrangement.spacedBy(TgSpace.s3), verticalAlignment = Alignment.CenterVertically) {
            Text("Blog", style = TgTheme.type.body(3), color = c.color); TgSeparator(vertical = true)
            Text("Docs", style = TgTheme.type.body(3), color = c.color); TgSeparator(vertical = true)
            Text("Source", style = TgTheme.type.body(3), color = c.color)
        }
    }
}

@Composable
private fun AvatarDemo() {
    Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s3), verticalAlignment = Alignment.CenterVertically) {
        TgAvatar("Budi Santoso")
        TgAvatar("Siti Aminah", theme = TgTint.Green)
        TgAvatar("Rudi", size = 56.dp, theme = TgTint.Purple)
        TgAvatar("", theme = TgTint.Gray)
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun Chips() {
    var f by remember { mutableStateOf(setOf("Hadir")) }
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
        FlowRow(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2), verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
            listOf(TgTint.Gray, TgTint.Blue, TgTint.Green, TgTint.Yellow, TgTint.Orange, TgTint.Red, TgTint.Purple).forEach { TgBadge(it.name, theme = it) }
            TgBadge("Solid", theme = TgTint.Blue, solid = true)
        }
        FlowRow(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2), verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
            listOf("Hadir", "Terlambat", "Izin").forEach { l ->
                TgChip(l, selected = l in f, onClick = { f = if (l in f) f - l else f + l })
            }
            TgChip("Filter: Juni", onRemove = {})
        }
    }
}

@Composable
private fun ProgressDemo() {
    var p by remember { mutableFloatStateOf(0.6f) }
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
        TgProgress(p)
        TgProgress(0.7f, theme = TgTint.Green)
        TgProgress(null, theme = TgTint.Blue)
        TgButton("Progress: ${(p * 100).toInt()}", { p = if (p >= 1f) 0f else (p + 0.2f).coerceAtMost(1f) }, size = TgControlSize.S3)
    }
}

@Composable
private fun SpinnerDemo() {
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
        Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s4), verticalAlignment = Alignment.CenterVertically) {
            TgSpinner(); TgSpinner(large = true); TgSpinner(large = true, color = TgTheme.colors.tint(TgTint.Green).c(9))
        }
        TgSkeleton(Modifier.fillMaxWidth(0.6f), 18.dp)
        TgSkeleton(Modifier.fillMaxWidth(), 14.dp)
    }
}

@Composable
private fun SheetDemo(open: Boolean) {
    var sheet by remember { mutableStateOf(open) }
    TgButton("Open", { sheet = true })
    if (sheet) TgSheet(onDismiss = { sheet = false }, title = "Pilih aksi") {
        TgYGroup {
            item { TgListItem("Ajukan izin", leading = { Icon(Icons.Outlined.CalendarMonth, null) }, onClick = { sheet = false }) }
            item { TgListItem("Koreksi absensi", leading = { Icon(Icons.Outlined.Face, null) }, onClick = { sheet = false }) }
        }
        Spacer(Modifier.height(TgSpace.s3))
        TgButton("Tutup", { sheet = false }, Modifier.fillMaxWidth(), variant = TgButtonVariant.Outlined)
        Spacer(Modifier.navigationBarsPadding())
    }
}

@Composable
private fun DialogDemo(open: Boolean) {
    var dialog by remember { mutableStateOf(open) }
    TgButton("Show Dialog", { dialog = true })
    if (dialog) TgDialog(
        onDismiss = { dialog = false },
        title = "Edit profile",
        description = "Ubah profil Anda di sini. Klik simpan bila selesai.",
        actions = {
            TgButton("Batal", { dialog = false }, variant = TgButtonVariant.Outlined, size = TgControlSize.S3)
            TgButton("Simpan", { dialog = false }, theme = TgTint.Accent, size = TgControlSize.S3)
        },
    ) {
        var v by remember { mutableStateOf("Budi") }
        TgField("Nama") { TgInput(v, { v = it }) }
    }
}

@Composable
private fun AlertDemo(open: Boolean) {
    var alert by remember { mutableStateOf(open) }
    TgButton("Show Alert", { alert = true })
    if (alert) TgAlertDialog(
        title = "Yakin?",
        description = "Tindakan ini tidak bisa dibatalkan dan menghapus data dari server.",
        confirmText = "Hapus",
        onConfirm = { alert = false },
        onDismiss = { alert = false },
        destructive = true,
        icon = Icons.Outlined.DeleteOutline,
    )
}

@Composable
private fun ToastDemo(toast: TgToastState, open: Boolean) {
    val scope = rememberCoroutineScope()
    LaunchedEffect(open) {
        if (open) toast.show("Tersimpan!", "Data izin berhasil dikirim.", TgTint.Green, durationMs = 600_000)
    }
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
        Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
            TgButton("Tampilkan toast", { scope.launch { toast.show("Tersimpan", "Data izin berhasil dikirim.", TgTint.Green) } })
            TgButton("Dengan aksi", { scope.launch { toast.show("Koneksi terputus", null, TgTint.Red, actionLabel = "Ulangi") } })
        }
        TgToastPreview("Absen masuk tercatat", "08:01 · Kantor Pusat", TgTint.Green)
        TgToastPreview("Peringatan", "Lokasi di luar radius kantor.", TgTint.Yellow, action = "Detail")
    }
}

@Composable
private fun EmptyDemo() {
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
        TgCard { TgEmptyState("Belum ada data", body = "Pengajuan yang Anda buat akan tampil di sini.", icon = Icons.Outlined.Inbox, action = { TgButton("Buat pengajuan", {}, theme = TgTint.Blue, solid = true, iconLeft = Icons.Outlined.Add) }) }
        TgSectionHeader("Section header", subtitle = "Dengan aksi", action = { TgButton("Lihat semua", {}, variant = TgButtonVariant.Chromeless, size = TgControlSize.S3) })
    }
}

@Composable
private fun BarsDemo() {
    var nav by remember { mutableIntStateOf(0) }
    val shape = RoundedCornerShape(TgRadius.r5)
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
        Box(Modifier.clip(shape).border(1.dp, TgTheme.colors.borderColor, shape)) {
            TgTopBar("Riwayat Absensi", subtitle = "Juni 2026", onBack = {}, actions = { TgIconButton(Icons.Outlined.Search, "Cari", {}) })
        }
        Box(Modifier.clip(shape).border(1.dp, TgTheme.colors.borderColor, shape)) {
            TgTopBar("Beranda", subtitle = "Selamat pagi, Budi", large = true, actions = { TgIconButton(Icons.Outlined.Notifications, "Notifikasi", {}, badge = true) })
        }
        // Large title yang melipat (geser slider = simulasi gulir).
        var frac by remember { mutableFloatStateOf(0f) }
        Box(Modifier.clip(shape).border(1.dp, TgTheme.colors.borderColor, shape)) {
            TgTopBar("Absensi", subtitle = "Kamis, 12 Juni", large = true, collapseFraction = { frac }, actions = { TgIconButton(Icons.Outlined.Search, "Cari", {}) })
        }
        TgSlider(frac, { frac = it }, contentDescription = "Simulasi gulir")
        Box(Modifier.clip(shape).border(1.dp, TgTheme.colors.borderColor, shape)) {
            TgBottomNav(
                listOf(TgNavItem("Beranda", Icons.Outlined.Home), TgNavItem("Absensi", Icons.Outlined.Face), TgNavItem("Menu", Icons.Outlined.Menu, badge = true), TgNavItem("Akun", Icons.Outlined.Person)),
                nav, { nav = it }, insets = WindowInsets(0),
            )
        }
    }
}

@Composable
private fun AccordionDemo() {
    TgAccordion(initiallyOpen = setOf(0)) {
        item("1. Mandi air dingin") { Text("Mandi air dingin di pagi hari menyegarkan badan.", style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted) }
        item("2. Makan 4 butir telur") { Text("Sumber protein untuk sarapan.", style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted) }
        item("3. Absen tepat waktu") { Text("Absen masuk sebelum 08.00.", style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted) }
    }
}

@Composable
private fun PopoverDemo(open: Boolean) {
    var shown by remember { mutableStateOf(open) }
    TgPopover(
        expanded = shown,
        onDismiss = { shown = false },
        anchor = { TgButton("Buka popover", { shown = !shown }, iconRight = Icons.Outlined.KeyboardArrowDown) },
    ) {
        Text("Ubah nama", style = TgTheme.type.h6)
        Spacer(Modifier.height(TgSpace.s2))
        var v by remember { mutableStateOf("Budi") }
        TgField("Nama") { TgInput(v, { v = it }) }
        Spacer(Modifier.height(TgSpace.s3))
        TgButton("Simpan", { shown = false }, Modifier.fillMaxWidth(), theme = TgTint.Accent, size = TgControlSize.S3)
    }
}

@Composable
private fun SliderDemo() {
    var a by remember { mutableFloatStateOf(0.3f) }
    var b by remember { mutableFloatStateOf(50f) }
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
        TgSlider(a, { a = it }, contentDescription = "Volume")
        Text("Radius: ${b.toInt()} m", style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted)
        TgSlider(b, { b = it }, valueRange = 0f..200f, steps = 7, theme = TgTint.Blue, contentDescription = "Radius")
        TgSlider(0.6f, {}, enabled = false)
    }
}

@Composable
private fun TooltipDemo() {
    Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s3), verticalAlignment = Alignment.CenterVertically) {
        TgTooltip("Cari data (tekan lama)") { TgIconButton(Icons.Outlined.Search, "Cari", {}, variant = TgButtonVariant.Default) }
        TgTooltip("Pengaturan akun") { TgIconButton(Icons.Outlined.Settings, "Pengaturan", {}, variant = TgButtonVariant.Outlined) }
        Text("Tekan lama ikon untuk tooltip", style = TgTheme.type.body(2), color = TgTheme.colors.colorMuted)
    }
}

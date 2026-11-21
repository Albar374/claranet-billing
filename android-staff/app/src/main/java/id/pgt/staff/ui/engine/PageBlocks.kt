package id.pgt.staff.ui.engine

import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.rememberTgEnterState
import id.pgt.staff.ui.ds.motion.pressDepth
import id.pgt.staff.ui.ds.motion.tilt3d
import id.pgt.staff.ui.ds.TgCardVariant
import android.annotation.SuppressLint
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.selection.SelectionContainer
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.KeyboardArrowRight
import androidx.compose.material.icons.outlined.Apps
import androidx.compose.material.icons.outlined.Bolt
import androidx.compose.material.icons.outlined.Download
import androidx.compose.material.icons.outlined.Terminal
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import coil.compose.AsyncImage
import id.pgt.staff.data.ModuleAction
import id.pgt.staff.data.PageData
import id.pgt.staff.data.PageLink
import id.pgt.staff.data.arr
import id.pgt.staff.data.asText
import id.pgt.staff.data.int
import id.pgt.staff.data.num
import id.pgt.staff.data.obj
import id.pgt.staff.data.objs
import id.pgt.staff.data.str
import id.pgt.staff.ui.components.Banner
import id.pgt.staff.ui.components.Tone
import id.pgt.staff.ui.components.tint
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgIconTile
import id.pgt.staff.ui.ds.TgListItem
import id.pgt.staff.ui.ds.TgProgress
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgShapes
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.screens.menu.faIcon
import kotlinx.serialization.json.JsonObject

/** Ikon FA dari server → Material (peta ikon menu, cadangan pencocokan kata kunci). */
fun blockIcon(fa: String?): ImageVector {
    if (fa.isNullOrBlank()) return Icons.Outlined.Apps
    val icon = faIcon(fa)
    return if (icon == Icons.Outlined.Apps) moduleIcon(fa) else icon
}

fun actionIcon(a: ModuleAction): ImageVector = when {
    !a.icon.isNullOrBlank() -> blockIcon(a.icon)
    a.download -> Icons.Outlined.Download
    else -> Icons.Outlined.Bolt
}

/** Warna utama nada blok (teks/garis/marker): $color10 tema nada; null = biru (aksen). */
@Composable
fun toneColor(tone: String?, fallback: Color = TgTheme.colors.tint(TgTint.Blue).c(10)): Color =
    if (tone.isNullOrBlank()) fallback else when (tone.lowercase()) {
        "primary" -> TgTheme.colors.tint(TgTint.Blue).c(10)
        else -> TgTheme.colors.tint(toneOf(tone).tint()).c(10)
    }

/** Tema DS untuk nada blok (primary/info → biru; tak dikenal → abu). */
fun blockTint(tone: String?): TgTint = if (tone?.lowercase() == "primary") TgTint.Blue else toneOf(tone).tint()

/** Satu blok halaman. Tipe tak dikenal dilewati (server lebih baru dari aplikasi). */
@Composable
fun PageBlock(b: JsonObject, page: PageData, onLink: (PageLink) -> Unit, onAction: (String) -> Unit, running: String?) {
    val title = b.str("title")
    when (b.str("type")) {
        "stats" -> StatsBlock(title, b, onLink)
        "chart" -> BlockCard(title) { ChartBlock(b) }
        "table" -> BlockCard(title, padded = false) { TableBlock(b) }
        "list" -> BlockCard(title, padded = false) { ListBlock(b, onLink) }
        "kv" -> BlockCard(title, padded = false) { KvBlock(b) }
        "map" -> BlockCard(title, padded = false) { MapBlock(b, onLink) }
        "text" -> TextBlock(title, b)
        "html" -> BlockCard(title, padded = false) { HtmlBlock(b) }
        "console" -> BlockCard(title, padded = false, icon = Icons.Outlined.Terminal) { ConsoleBlock(b) }
        "progress" -> BlockCard(title) { ProgressBlock(b) }
        "image" -> BlockCard(title, padded = false) { ImageBlock(b) }
        "actions" -> ActionsBlock(title, b, page, onAction, running)
        else -> Unit
    }
}

/** Kartu blok: TgCard radius $5, judul heading $5 (+ ikon opsional); [padded]=false untuk isi selebar kartu. */
@Composable
private fun BlockCard(title: String?, padded: Boolean = true, icon: ImageVector? = null, content: @Composable () -> Unit) {
    val c = TgTheme.colors
    TgCard(padding = if (padded) PaddingValues(TgSpace.s3_5) else PaddingValues(0.dp)) {
        if (title != null) {
            Row(
                if (padded) Modifier.padding(bottom = TgSpace.s2_5) else Modifier.padding(start = TgSpace.s3_5, end = TgSpace.s3_5, top = TgSpace.s3, bottom = TgSpace.s2_5),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                if (icon != null) {
                    Icon(icon, contentDescription = null, tint = c.colorMuted, modifier = Modifier.size(18.dp))
                    Spacer(Modifier.width(TgSpace.s2))
                }
                Text(title, style = TgTheme.type.heading(5), color = c.color, modifier = Modifier.semantics { heading() })
            }
        }
        content()
    }
}

@Composable
private fun BlockTitle(title: String?) {
    if (title != null) Text(
        title, style = TgTheme.type.heading(5), color = TgTheme.colors.color,
        modifier = Modifier.padding(top = TgSpace.s1_5).semantics { heading() },
    )
}

// ── stats ─────────────────────────────────────────────────────────────────────
/**
 * Kartu statistik: ikon tile + label, angka besar tabular yang bergulir sekali saat terlihat, petunjuk muted.
 * Jumlah ganjil → kartu pertama selebar penuh (hero, angka lebih besar). Kartu bertautan = elevate + chevron.
 */
@Composable
private fun StatsBlock(title: String?, b: JsonObject, onLink: (PageLink) -> Unit) {
    val items = b.objs("items")
    if (items.isEmpty()) return
    val hero = items.size % 2 == 1 && items.size > 1
    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
        BlockTitle(title)
        if (hero) StatCard(items.first(), onLink, Modifier.fillMaxWidth(), hero = true, index = 0)
        val offset = if (hero) 1 else 0
        (if (hero) items.drop(1) else items).chunked(2).forEachIndexed { li, line ->
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
                line.forEachIndexed { k, s ->
                    val idx = offset + li * 2 + k
                    // Tilt 3D hanya untuk satu kartu (hero, atau kartu pertama) — satu momen per blok.
                    StatCard(s, onLink, Modifier.weight(1f), hero = false, index = idx, tilt = !hero && idx == 0)
                }
                if (line.size == 1) Spacer(Modifier.weight(1f))
            }
        }
    }
}

@Composable
private fun StatCard(s: JsonObject, onLink: (PageLink) -> Unit, modifier: Modifier, hero: Boolean, index: Int, tilt: Boolean = hero) {
    val c = TgTheme.colors
    val link = PageLink.of(s["link"])
    val toneStr = s.str("tone")
    val tint = if (toneStr == null) TgTint.Blue else blockTint(toneStr)
    val label = s.str("label") ?: ""
    val depth = when {
        tilt -> Modifier.tilt3d(maxDegrees = 8f, shape = TgShapes.card)
        link != null -> Modifier.pressDepth(shape = TgShapes.card, restElevation = 0.dp, pressedElevation = 0.dp)
        else -> Modifier
    }
    TgCard(
        modifier.enter3d(index).then(depth), onClick = link?.let { { onLink(it) } }, onClickLabel = link?.let { "Buka $label" },
        padding = PaddingValues(TgSpace.s3_5),
        variant = if (hero || link != null) TgCardVariant.Elevated else TgCardVariant.Default,
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            TgIconTile(blockIcon(s.str("icon")), theme = tint, size = if (hero) 40.dp else 32.dp)
            Spacer(Modifier.width(TgSpace.s2_5))
            Text(
                label, style = TgTheme.type.body(2), color = c.colorMuted,
                maxLines = 2, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f),
            )
            if (link != null) Icon(Icons.AutoMirrored.Outlined.KeyboardArrowRight, contentDescription = null, tint = c.colorMuted, modifier = Modifier.size(18.dp))
        }
        Spacer(Modifier.height(if (hero) TgSpace.s3_5 else TgSpace.s3))
        RollingNumber(
            s.str("display") ?: s["value"].asText().ifBlank { "-" },
            style = TgTheme.type.stat(if (hero) 9 else 7),
            color = if (toneStr != null && tint != TgTint.Gray && tint != TgTint.Blue) c.tint(tint).c(11) else c.color,
        )
        s.str("hint")?.let {
            Spacer(Modifier.height(TgSpace.s1))
            Text(it, style = TgTheme.type.body(1), color = c.colorMuted, maxLines = 2)
        }
    }
}

// ── table ─────────────────────────────────────────────────────────────────────
@Composable
private fun TableBlock(b: JsonObject) {
    val c = TgTheme.colors
    val cols = b.objs("columns").map { Triple(it.str("key") ?: "", it.str("label") ?: "", it.str("align") == "end") }
    val rows = b.objs("rows")
    if (rows.isEmpty() || cols.isEmpty()) {
        EmptyLine(b.str("empty") ?: "Tidak ada data.")
        return
    }
    // Lebar kolom dari panjang teks terpanjang (dibatasi) → tabel lebar bisa digeser horizontal.
    val widths = remember(b) {
        cols.map { (key, label, _) ->
            val longest = maxOf(label.length, rows.maxOf { (it[key].asText()).length })
            (longest * 8 + 24).coerceIn(72, 260).dp
        }
    }
    Box(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState())) {
        Column(Modifier.padding(bottom = TgSpace.s1_5)) {
            TgSeparator()
            Row(Modifier.background(c.color(2)).padding(horizontal = TgSpace.s2_5, vertical = TgSpace.s2_5)) {
                cols.forEachIndexed { i, (_, label, end) ->
                    Text(
                        label.uppercase(), style = TgTheme.type.label(1), color = c.colorMuted, maxLines = 1, overflow = TextOverflow.Ellipsis,
                        textAlign = if (end) TextAlign.End else TextAlign.Start, modifier = Modifier.width(widths[i]).padding(horizontal = TgSpace.s1_5),
                    )
                }
            }
            TgSeparator()
            rows.forEachIndexed { r, row ->
                if (r > 0) TgSeparator()
                Row(
                    Modifier.background(if (r % 2 == 1) c.color(2).copy(alpha = 0.6f) else Color.Transparent).heightIn(min = 48.dp)
                        .padding(horizontal = TgSpace.s2_5, vertical = TgSpace.s2_5),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    cols.forEachIndexed { i, (key, _, end) ->
                        // Kolom pertama = kunci baris (semibold); angka rata kanan tabular.
                        Text(
                            row[key].asText().ifBlank { "-" },
                            style = TgTheme.type.body(3).merge(TgTheme.type.tabular).let { st -> if (i == 0) st.copy(fontWeight = FontWeight.SemiBold) else st },
                            color = c.color,
                            textAlign = if (end) TextAlign.End else TextAlign.Start, modifier = Modifier.width(widths[i]).padding(horizontal = TgSpace.s1_5),
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun EmptyLine(text: String) {
    Text(text, style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted, modifier = Modifier.padding(horizontal = TgSpace.s3_5, vertical = TgSpace.s3))
}

// ── list ──────────────────────────────────────────────────────────────────────
@Composable
private fun ListBlock(b: JsonObject, onLink: (PageLink) -> Unit) {
    val items = b.objs("items")
    val c = TgTheme.colors
    if (items.isEmpty()) {
        EmptyLine(b.str("empty") ?: "Tidak ada data.")
        return
    }
    TgSeparator()
    items.forEachIndexed { i, it ->
        if (i > 0) TgSeparator(Modifier.padding(start = TgSpace.s3_5))
        val link = PageLink.of(it["link"])
        val badge = it.obj("badge")
        val meta = it.str("meta")
        TgListItem(
            it.str("title") ?: "-",
            subtitle = it.str("subtitle"),
            leading = it.str("icon")?.let { ic -> { TgIconTile(blockIcon(ic), theme = badge?.str("tone")?.let(::toneOf)?.takeIf { t -> t != Tone.Neutral }?.tint() ?: TgTint.Blue, size = 36.dp) } },
            trailing = if (badge != null || meta != null) ({
                Column(horizontalAlignment = Alignment.End, verticalArrangement = Arrangement.spacedBy(TgSpace.s1_5)) {
                    meta?.let { m -> Text(m, style = TgTheme.type.body(2).merge(TgTheme.type.tabular), color = c.colorMuted, maxLines = 1) }
                    badge?.str("label")?.let { l -> ToneBadge(l, badge.str("tone")) }
                }
            }) else null,
            chevron = link != null && badge == null && meta == null,
            onClick = link?.let { l -> { onLink(l) } },
        )
    }
}

// ── kv ────────────────────────────────────────────────────────────────────────
@Composable
private fun KvBlock(b: JsonObject) {
    val c = TgTheme.colors
    TgSeparator()
    b.objs("items").forEachIndexed { i, it ->
        if (i > 0) TgSeparator(Modifier.padding(start = TgSpace.s3_5))
        Row(
            Modifier.fillMaxWidth().heightIn(min = 48.dp).padding(horizontal = TgSpace.s3_5, vertical = TgSpace.s2_5)
                .semantics(mergeDescendants = true) {},
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Text(it.str("label") ?: "", style = TgTheme.type.body(3), color = c.colorMuted, modifier = Modifier.weight(1f))
            Spacer(Modifier.width(TgSpace.s3))
            Text(
                it.str("display") ?: it["value"].asText().ifBlank { "-" }, style = TgTheme.type.body(3).merge(TgTheme.type.tabular), textAlign = TextAlign.End,
                fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1.2f),
                color = it.str("tone")?.let { t -> toneText(t) } ?: c.color,
            )
        }
    }
}

// ── text ──────────────────────────────────────────────────────────────────────
@Composable
private fun TextBlock(title: String?, b: JsonObject) {
    val text = b.str("text") ?: return
    val tone = b.str("tone")
    if (tone != null && tone != "neutral") {
        Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
            BlockTitle(title)
            Banner(text, toneOf(tone))
        }
    } else BlockCard(title) {
        SelectionContainer { Text(text, style = TgTheme.type.paragraph, color = TgTheme.colors.color) }
    }
}

// ── html: pratinjau statis lokal (tanpa JS & tanpa navigasi) ─────────────────
@SuppressLint("SetJavaScriptEnabled")
@Composable
private fun HtmlBlock(b: JsonObject) {
    val html = b.str("html") ?: return
    val height = (b.int("height") ?: 360).coerceIn(120, 1200)
    val bg = TgTheme.colors.background
    AndroidView(
        factory = { ctx ->
            WebView(ctx).apply {
                settings.javaScriptEnabled = false
                settings.allowFileAccess = false
                settings.allowContentAccess = false
                settings.domStorageEnabled = false
                settings.loadWithOverviewMode = true
                settings.useWideViewPort = true
                settings.builtInZoomControls = true
                settings.displayZoomControls = false
                setBackgroundColor(android.graphics.Color.WHITE)
                // Pratinjau, bukan browser: semua navigasi (klik tautan, form) diblokir.
                webViewClient = object : WebViewClient() {
                    override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean = true
                }
            }
        },
        update = { wv ->
            if (wv.tag != html) {
                wv.tag = html
                wv.loadDataWithBaseURL(null, html, "text/html", "utf-8", null)
            }
        },
        onRelease = { it.destroy() },
        modifier = Modifier.fillMaxWidth().height(height.dp).background(bg)
            .clip(RoundedCornerShape(bottomStart = TgRadius.r5, bottomEnd = TgRadius.r5)),
    )
}

// ── console ───────────────────────────────────────────────────────────────────
@Composable
private fun ConsoleBlock(b: JsonObject) {
    val lines = b.arr("lines").map { it.asText() }
    val height = (b.int("height") ?: 280).coerceIn(120, 1000)
    val v = rememberScrollState()
    // Terminal: selalu gelap (palet gray tema gelap) di light & dark; teks $gray12 gelap (kontras tinggi).
    val gray = TgTheme.colors.tint(TgTint.Gray)
    val bg = if (TgTheme.colors.isDark) gray.c(1) else gray.c(12)
    val fg = if (TgTheme.colors.isDark) gray.c(12) else gray.c(1)
    // Log/terminal: tampilkan baris terbaru (gulir ke bawah setiap isi berubah).
    LaunchedEffect(lines.size, lines.lastOrNull()) { v.scrollTo(v.maxValue) }
    Box(
        Modifier.fillMaxWidth().heightIn(max = height.dp)
            .clip(RoundedCornerShape(bottomStart = TgRadius.r5, bottomEnd = TgRadius.r5))
            .background(bg).verticalScroll(v)
            .horizontalScroll(rememberScrollState()).padding(TgSpace.s3),
    ) {
        SelectionContainer {
            Text(
                if (lines.isEmpty()) "(kosong)" else lines.joinToString("\n"),
                style = TgTheme.type.body(2).copy(fontFamily = FontFamily.Monospace),
                color = fg, softWrap = false,
            )
        }
    }
}

// ── progress ──────────────────────────────────────────────────────────────────
@Composable
private fun ProgressBlock(b: JsonObject) {
    val c = TgTheme.colors
    // Bar tumbuh sekali saat blok pertama kali terlihat (reduce motion → langsung penuh).
    val reveal = rememberReveal(durationMs = 900)
    Column(Modifier.then(reveal.modifier), verticalArrangement = Arrangement.spacedBy(TgSpace.s3_5)) {
        b.objs("items").forEach {
            val value = (it.num("value") ?: 0.0).coerceIn(0.0, 100.0)
            val tone = it.str("tone")
            val label = it.str("label") ?: ""
            val display = it.str("display") ?: "${value.toInt()}%"
            Column(Modifier.semantics(mergeDescendants = true) {}) {
                Row(Modifier.fillMaxWidth()) {
                    Text(label, style = TgTheme.type.body(3), color = c.color, modifier = Modifier.weight(1f))
                    Text(display, style = TgTheme.type.label(3).merge(TgTheme.type.tabular), color = c.color)
                }
                Spacer(Modifier.height(TgSpace.s1_5))
                val tint = blockTint(tone ?: when {
                    value >= 90 -> "danger"
                    value >= 75 -> "warning"
                    else -> "primary"
                })
                TgProgress((value / 100.0).toFloat() * reveal.progress.value, Modifier.fillMaxWidth(), theme = tint)
            }
        }
    }
}

// ── image ─────────────────────────────────────────────────────────────────────
@Composable
private fun ImageBlock(b: JsonObject) {
    val url = b.str("url") ?: return
    val serverUrl = engineServerUrl()
    val height = (b.int("height") ?: 200).coerceIn(60, 1000)
    // data-URL (mis. QR WhatsApp base64) → byte array; Coil 2 tidak memuat skema data: sendiri.
    val model: Any = remember(url) {
        if (url.startsWith("data:", ignoreCase = true) && url.contains(";base64,")) {
            runCatching { android.util.Base64.decode(url.substringAfter(";base64,"), android.util.Base64.DEFAULT) }
                .getOrDefault(url)
        } else absoluteUrl(serverUrl, url)
    }
    AsyncImage(
        model = model, contentDescription = b.str("title") ?: "Gambar", contentScale = ContentScale.Fit,
        modifier = Modifier.fillMaxWidth().height(height.dp)
            .clip(RoundedCornerShape(bottomStart = TgRadius.r5, bottomEnd = TgRadius.r5))
            .background(TgTheme.colors.color(2)).padding(TgSpace.s2),
    )
}

// ── actions ───────────────────────────────────────────────────────────────────
@Composable
private fun ActionsBlock(title: String?, b: JsonObject, page: PageData, onAction: (String) -> Unit, running: String?) {
    val keys = b.arr("items").map { it.asText() }
    val actions = keys.mapNotNull { k -> page.actionList.firstOrNull { it.key == k } }
    if (actions.isEmpty()) return
    BlockCard(title) {
        Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
            actions.forEach { a ->
                val tone = toneOf(a.tone)
                TgButton(
                    a.label.ifBlank { a.key }, { onAction(a.key) }, Modifier.fillMaxWidth(),
                    theme = if (tone == Tone.Neutral) TgTint.Neutral else tone.tint(), variant = TgButtonVariant.Outlined, size = TgControlSize.S5,
                    iconLeft = actionIcon(a), enabled = running == null, loading = running == a.key,
                )
            }
        }
    }
}

/** Dipakai blok klik di daftar (tanpa efek bila tidak ada tautan). */
internal fun Modifier.clickableIf(enabled: Boolean, onClick: () -> Unit): Modifier = if (enabled) clickable(onClick = onClick) else this

package id.pgt.staff.ui.ds

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.KeyboardArrowRight
import androidx.compose.material3.Icon
import androidx.compose.material3.LocalContentColor
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.getValue
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Shape
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp

// ── Card ────────────────────────────────────────────────────────────────────

/**
 * Varian kartu premium 1.6.0:
 * - [Default]: satu tingkat di atas halaman (putih / #111419) + garis rambut 1dp — "barely there".
 * - [Elevated]: [Default] + bayangan berlapis lembut (ambient + key).
 * - [Glass]: permukaan kaca tembus pandang + border kaca + sorotan atas (di atas latar bergambar/gradien).
 * - [Outlined]: transparan + border tegas.
 * - [Filled]: isi lembut `$color3`, tanpa border (blok sekunder di dalam kartu).
 */
enum class TgCardVariant { Default, Elevated, Glass, Outlined, Filled }

/**
 * `<Card>`: latar satu tingkat di atas halaman, radius 20dp ([TgRadius.card]), padding lega 20dp.
 * [variant] menentukan gaya; bila null diturunkan dari flag lama ([elevate] → Elevated,
 * [bordered] → Default, selain itu Filled). [onClick] = kartu tekan (warna press + turun 1dp
 * + skala 0.985). Efek 3D (tilt/parallax) dipasang layar lewat [modifier].
 */
@Composable
fun TgCard(
    modifier: Modifier = Modifier,
    onClick: (() -> Unit)? = null,
    bordered: Boolean = true,
    elevate: Boolean = false,
    theme: TgTint = TgTint.Neutral,
    radius: Dp = TgRadius.card,
    padding: PaddingValues = PaddingValues(TgSpace.cardPadding),
    onClickLabel: String? = null,
    header: (@Composable ColumnScope.() -> Unit)? = null,
    footer: (@Composable RowScope.() -> Unit)? = null,
    variant: TgCardVariant? = null,
    content: @Composable ColumnScope.() -> Unit,
) {
    val c = TgTheme.colors
    val th = c.tint(theme).base
    val v = variant ?: when {
        elevate -> TgCardVariant.Elevated
        bordered -> TgCardVariant.Default
        else -> TgCardVariant.Filled
    }
    val neutral = theme == TgTint.Neutral
    val shape = RoundedCornerShape(radius)
    val source = rememberSource()
    val state = rememberTgInteraction(source)
    val interactive = onClick != null
    val rest = when (v) {
        TgCardVariant.Glass -> if (neutral) c.glass else th.background.copy(alpha = 0.78f)
        TgCardVariant.Outlined -> Color.Transparent
        TgCardVariant.Filled -> if (neutral) c.color(3) else th.background
        TgCardVariant.Elevated -> if (neutral) c.surfaceRaised else th.background
        TgCardVariant.Default -> th.background
    }
    val bg by animatedStateColor(
        rest,
        if (interactive) th.backgroundHover else rest,
        if (interactive) th.backgroundPress else rest,
        rest,
        state,
    )
    val border = when {
        v == TgCardVariant.Filled -> Color.Transparent
        v == TgCardVariant.Glass -> c.glassBorder
        v == TgCardVariant.Outlined -> th.borderColorHover
        state.pressed && interactive -> th.borderColorPress
        neutral -> c.hairline
        else -> th.borderColor
    }
    val highlight = when (v) {
        TgCardVariant.Glass -> c.highlight
        TgCardVariant.Default, TgCardVariant.Elevated -> if (c.isDark) c.highlight else Color.Transparent
        else -> Color.Transparent
    }
    val shadow = when (v) {
        TgCardVariant.Elevated -> TgTheme.shadow.sm
        TgCardVariant.Glass -> TgTheme.shadow.md
        else -> null
    }
    val inset = TgSpace.cardPadding
    Column(
        modifier
            .fillMaxWidth()
            .let { if (interactive) it.tgPressDepth(state.pressed, 0.985f, 1.dp) else it }
            .let { if (shadow != null) it.tgShadow(shadow, shape) else it }
            .clip(shape)
            .background(bg, shape)
            .border(1.dp, border, shape)
            .tgTopHighlight(shape, highlight)
            .tgFocusRing(state.focused, shape, th.outlineColor)
            .let { if (onClick != null) it.tgClickable(source, true, Role.Button, onClickLabel, onClick) else it },
    ) {
        CompositionLocalProvider(LocalContentColor provides th.color) {
            if (header != null) Column(Modifier.fillMaxWidth().padding(start = inset, end = inset, top = inset), content = header)
            Column(Modifier.fillMaxWidth().padding(padding), content = content)
            if (footer != null) {
                Row(
                    Modifier.fillMaxWidth().padding(start = inset, end = inset, bottom = inset),
                    horizontalArrangement = Arrangement.spacedBy(TgSpace.s2, Alignment.End),
                    verticalAlignment = Alignment.CenterVertically,
                    content = footer,
                )
            }
        }
    }
}

// ── YGroup + ListItem ───────────────────────────────────────────────────────

/** Posisi item dalam [TgYGroup] → menentukan sudut membulat & garis pemisah. */
internal class TgGroupPos(val first: Boolean, val last: Boolean)

internal val LocalGroupPos = staticCompositionLocalOf<TgGroupPos?> { null }

/** Pemisah antar-item dalam [TgYGroup] dipasang otomatis bila [separators] true. */
class TgYGroupScope internal constructor(private val items: MutableList<@Composable () -> Unit>) {
    fun item(content: @Composable () -> Unit) { items += content }
}

/**
 * `<YGroup bordered separator={<Separator/>}>`: daftar bersudut (radius $5) dengan
 * border tema; item pertama/terakhir mewarisi sudut, item tengah persegi.
 */
@Composable
fun TgYGroup(
    modifier: Modifier = Modifier,
    bordered: Boolean = true,
    separators: Boolean = true,
    radius: Dp = TgRadius.card,
    content: TgYGroupScope.() -> Unit,
) {
    val c = TgTheme.colors
    val items = mutableListOf<@Composable () -> Unit>().also { TgYGroupScope(it).content() }
    val shape = RoundedCornerShape(radius)
    Column(
        modifier.fillMaxWidth().clip(shape).background(c.background, shape)
            .let { if (bordered) it.border(1.dp, c.hairline, shape).tgTopHighlight(shape, if (c.isDark) c.highlight else Color.Transparent) else it },
    ) {
        items.forEachIndexed { i, item ->
            if (i > 0 && separators) TgSeparator()
            CompositionLocalProvider(LocalGroupPos provides TgGroupPos(i == 0, i == items.lastIndex)) { item() }
        }
    }
}

/**
 * `<ListItem title subTitle icon iconAfter>`: baris daftar min 56dp (≥48 sentuh),
 * latar tema `background` dengan hover/press, judul $4 + subjudul muted $3.
 * Di dalam [TgYGroup] latar transparan & sudut ikut grup.
 */
@Composable
fun TgListItem(
    title: String,
    modifier: Modifier = Modifier,
    subtitle: String? = null,
    leading: (@Composable () -> Unit)? = null,
    trailing: (@Composable () -> Unit)? = null,
    chevron: Boolean = false,
    onClick: (() -> Unit)? = null,
    enabled: Boolean = true,
    titleMaxLines: Int = 2,
    subtitleMaxLines: Int = 2,
    selected: Boolean = false,
) {
    val c = TgTheme.colors
    val th = c.neutral.base
    val inGroup = LocalGroupPos.current != null
    val source = rememberSource()
    val state = rememberTgInteraction(source)
    val base = when {
        selected -> th.backgroundPress
        inGroup -> Color.Transparent
        else -> Color.Transparent
    }
    val bg by animatedStateColor(
        base,
        if (onClick != null) th.backgroundHover else base,
        if (onClick != null) th.backgroundPress else base,
        if (onClick != null) th.backgroundFocus else base,
        state,
    )
    Row(
        modifier
            .fillMaxWidth()
            .alpha(if (enabled) 1f else 0.5f)
            .background(bg)
            .tgFocusRing(state.focused, RoundedCornerShape(0.dp), th.outlineColor)
            .let { if (onClick != null) it.tgClickable(source, enabled, Role.Button, onClick = onClick) else it }
            .heightIn(min = 56.dp)
            .padding(horizontal = TgSpace.s3_5, vertical = TgSpace.s2_5),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        if (leading != null) {
            CompositionLocalProvider(LocalContentColor provides c.colorMuted) { leading() }
            Spacer(Modifier.width(TgSpace.s3))
        }
        Column(Modifier.weight(1f)) {
            Text(title, style = TgTheme.type.body(4), color = c.color, maxLines = titleMaxLines, overflow = TextOverflow.Ellipsis)
            if (!subtitle.isNullOrBlank()) {
                Text(subtitle, style = TgTheme.type.body(3), color = c.colorMuted, maxLines = subtitleMaxLines, overflow = TextOverflow.Ellipsis)
            }
        }
        if (trailing != null) {
            Spacer(Modifier.width(TgSpace.s2))
            CompositionLocalProvider(LocalContentColor provides c.colorMuted) { trailing() }
        }
        if (chevron) {
            Icon(Icons.AutoMirrored.Outlined.KeyboardArrowRight, contentDescription = null, tint = c.colorMuted, modifier = Modifier.size(20.dp))
        }
    }
}

/** Kotak ikon kecil bertema (leading ListItem / menu). */
@Composable
fun TgIconTile(
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    modifier: Modifier = Modifier,
    theme: TgTint = TgTint.Blue,
    size: Dp = 40.dp,
    shape: Shape = TgShapes.r4,
) {
    val set = TgTheme.colors.tint(theme)
    val th = set.surface1
    // Premium: gradien diagonal halus (color3 → color4) + sorotan tepi atas.
    Box(
        modifier.size(size).clip(shape)
            .background(Brush.linearGradient(listOf(set.c(2), set.c(4))))
            .tgTopHighlight(shape, if (TgTheme.colors.isDark) Color(0x1AFFFFFF) else Color(0x99FFFFFF)),
        contentAlignment = Alignment.Center,
    ) {
        Icon(icon, contentDescription = null, tint = th.color, modifier = Modifier.size(size * 0.5f))
    }
}

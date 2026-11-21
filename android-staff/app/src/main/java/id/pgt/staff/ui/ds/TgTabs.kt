package id.pgt.staff.ui.ds

import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.animateDpAsState
import androidx.compose.animation.core.tween
import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.offset
import androidx.compose.ui.unit.IntOffset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.selection.selectableGroup
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.onGloballyPositioned
import androidx.compose.ui.layout.positionInParent
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp

/** Satu tab: label + ikon opsional + badge hitungan opsional. */
class TgTabItem(val label: String, val icon: ImageVector? = null, val count: Int? = null)

/**
 * `<Tabs>` gaya Tamagui: daftar trigger berlatar `background` (hover/press), garis
 * bawah tipis, indikator aktif 2dp `$color12` yang bergeser beranimasi.
 * [scrollable] untuk banyak tab (lebar mengikuti isi).
 */
@Composable
fun TgTabs(
    tabs: List<TgTabItem>,
    selected: Int,
    onSelect: (Int) -> Unit,
    modifier: Modifier = Modifier,
    scrollable: Boolean = false,
) {
    val c = TgTheme.colors
    val density = LocalDensity.current
    val xs = remember(tabs.size) { mutableStateListOf<Dp>().apply { repeat(tabs.size) { add(0.dp) } } }
    val ws = remember(tabs.size) { mutableStateListOf<Dp>().apply { repeat(tabs.size) { add(0.dp) } } }
    val sel = selected.coerceIn(0, (tabs.size - 1).coerceAtLeast(0))
    val indX by animateDpAsState(xs.getOrElse(sel) { 0.dp }, tween(TgMotion.MEDIUM), label = "indX")
    val indW by animateDpAsState(ws.getOrElse(sel) { 0.dp }, tween(TgMotion.MEDIUM), label = "indW")
    Column(modifier.fillMaxWidth()) {
        Box {
            Row(
                Modifier
                    .let { if (scrollable) it.horizontalScroll(rememberScrollState()) else it.fillMaxWidth() }
                    .selectableGroup()
                    .height(IntrinsicSize.Min),
            ) {
                tabs.forEachIndexed { i, tab ->
                    val active = i == sel
                    val source = rememberSource()
                    val state = rememberTgInteraction(source)
                    val bg by animatedStateColor(c.page, c.backgroundHover, c.backgroundPress, c.backgroundFocus, state)
                    val fg by animateColorAsState(if (active) c.color else c.colorMuted, tween(TgMotion.QUICK), label = "fg")
                    Row(
                        Modifier
                            .let { if (scrollable) it else it.weight(1f) }
                            .onGloballyPositioned {
                                with(density) {
                                    xs[i] = it.positionInParent().x.toDp()
                                    ws[i] = it.size.width.toDp()
                                }
                            }
                            .background(bg)
                            .tgFocusRing(state.focused, RoundedCornerShape(0.dp), c.outlineColor)
                            .tgClickable(source, true, Role.Tab) { onSelect(i) }
                            .semantics { this.selected = active }
                            .heightIn(min = TgSize.touch)
                            .padding(horizontal = TgSpace.s3_5),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(TgSpace.s2, Alignment.CenterHorizontally),
                    ) {
                        if (tab.icon != null) Icon(tab.icon, contentDescription = null, tint = fg, modifier = Modifier.size(18.dp))
                        Text(
                            tab.label,
                            style = TgTheme.type.body(3).copy(fontWeight = if (active) FontWeight.SemiBold else FontWeight.Medium),
                            color = fg, maxLines = 1, overflow = TextOverflow.Ellipsis,
                        )
                        if (tab.count != null) TgBadge(tab.count.toString(), theme = if (active) TgTint.Blue else TgTint.Gray)
                    }
                }
            }
        }
        Box(Modifier.fillMaxWidth().height(2.dp)) {
            Box(Modifier.fillMaxWidth().height(1.dp).align(Alignment.BottomStart).background(c.borderColor))
            if (indW > 0.dp) Box(Modifier.offset { IntOffset(indX.roundToPx(), 0) }.width(indW).height(2.dp).background(c.color(12)))
        }
    }
}

/** Overload ringkas berbasis label. */
@JvmName("TgTabsLabels")
@Composable
fun TgTabs(labels: List<String>, selected: Int, onSelect: (Int) -> Unit, modifier: Modifier = Modifier, scrollable: Boolean = false) {
    val items = remember(labels) { labels.map { TgTabItem(it) } }
    TgTabs(items, selected, onSelect, modifier, scrollable)
}

/**
 * Kontrol segmen (gaya ToggleGroup Tamagui): wadah `$color3` radius $4, segmen aktif
 * latar halaman + bayangan kecil.
 */
@Composable
fun TgSegmented(
    options: List<String>,
    selected: Int,
    onSelect: (Int) -> Unit,
    modifier: Modifier = Modifier,
) {
    val c = TgTheme.colors
    val outer = RoundedCornerShape(TgRadius.r4)
    val inner = RoundedCornerShape(TgRadius.r3)
    Row(
        modifier.fillMaxWidth().clip(outer).background(c.color(3)).padding(3.dp).selectableGroup(),
        horizontalArrangement = Arrangement.spacedBy(3.dp),
    ) {
        options.forEachIndexed { i, label ->
            val active = i == selected
            val source = rememberSource()
            val state = rememberTgInteraction(source)
            val bg by animateColorAsState(
                when { active -> c.page; state.pressed -> c.color(4); else -> c.color(3) },
                tween(TgMotion.QUICK), label = "seg",
            )
            Box(
                Modifier.weight(1f)
                    .let { if (active) it.tgShadow(TgTheme.shadow.sm, inner) else it }
                    .clip(inner).background(bg)
                    .tgFocusRing(state.focused, inner, c.outlineColor)
                    .tgClickable(source, true, Role.Tab) { onSelect(i) }
                    .semantics { this.selected = active }
                    .heightIn(min = 42.dp)
                    .padding(horizontal = TgSpace.s2),
                contentAlignment = Alignment.Center,
            ) {
                Text(
                    label,
                    style = TgTheme.type.body(3).copy(fontWeight = if (active) FontWeight.SemiBold else FontWeight.Medium),
                    color = if (active) c.color else c.colorMuted, maxLines = 1, overflow = TextOverflow.Ellipsis,
                )
            }
        }
    }
}

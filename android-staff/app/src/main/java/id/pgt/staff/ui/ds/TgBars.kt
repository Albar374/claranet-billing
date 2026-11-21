package id.pgt.staff.ui.ds

import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.Spring
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.spring
import androidx.compose.animation.core.tween
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBars
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.layout.windowInsetsPadding
import androidx.compose.foundation.selection.selectableGroup
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.ArrowBack
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.layout
import androidx.compose.ui.layout.onSizeChanged
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.IntOffset
import androidx.compose.ui.unit.dp
import androidx.compose.foundation.layout.offset
import kotlin.math.roundToInt
import androidx.compose.animation.core.snap
import id.pgt.staff.ui.ds.motion.LocalTgMotionEnabled

/**
 * Bilah atas premium: latar halaman, judul display (Plus Jakarta Sans), tombol kembali bulat
 * (ghost), aksi kanan, garis rambut bawah.
 *
 * [large] = judul tab utama. Bila [collapseFraction] diberikan (0 = terbuka, 1 = terlipat;
 * mis. `{ (listState.firstVisibleItemScrollOffset / 160f).coerceAtMost(1f) }` atau 1 bila
 * index > 0), judul besar (displaySmall) tampil di bawah baris dan menyusut/memudar saat
 * gulir, judul kecil muncul di baris, dan garis bawah baru tampil saat terlipat. Lambda dibaca
 * di fase layout/draw → tidak me-recompose bilah per frame.
 * [glass] = latar kaca tembus pandang (untuk konten yang bergulir di belakang bilah).
 */
@Composable
fun TgTopBar(
    title: String,
    modifier: Modifier = Modifier,
    subtitle: String? = null,
    onBack: (() -> Unit)? = null,
    large: Boolean = false,
    insets: WindowInsets? = null,
    divider: Boolean = true,
    collapseFraction: (() -> Float)? = null,
    glass: Boolean = false,
    actions: @Composable RowScope.() -> Unit = {},
) {
    val c = TgTheme.colors
    val collapsing = large && collapseFraction != null
    val frac: () -> Float = { collapseFraction?.invoke()?.coerceIn(0f, 1f) ?: 0f }
    Column(
        modifier.fillMaxWidth().background(if (glass) c.glass else c.page)
            .let { if (insets != null) it.windowInsetsPadding(insets) else it },
    ) {
        Row(
            Modifier.fillMaxWidth().heightIn(min = if (large && !collapsing) 64.dp else 56.dp)
                .padding(
                    start = if (onBack != null) TgSpace.s1_5 else TgSpace.screenEdge, end = TgSpace.s1_5,
                    top = if (large && !collapsing) TgSpace.s2 else 0.dp, bottom = if (large && !collapsing) TgSpace.s2 else 0.dp,
                ),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            if (onBack != null) {
                TgIconButton(Icons.AutoMirrored.Outlined.ArrowBack, "Kembali", onBack, variant = TgButtonVariant.Ghost)
                Spacer(Modifier.width(TgSpace.s1_5))
            }
            Column(
                Modifier.weight(1f)
                    .let { if (collapsing) it.graphicsLayer { alpha = ((frac() - 0.55f) / 0.45f).coerceIn(0f, 1f) } else it.semantics { heading() } },
            ) {
                Text(
                    title,
                    style = if (large && !collapsing) TgTheme.type.h4 else TgTheme.type.heading(5),
                    color = c.color, maxLines = 1, overflow = TextOverflow.Ellipsis,
                )
                if (subtitle != null && !collapsing) {
                    Text(subtitle, style = TgTheme.type.body(if (large) 3 else 2), color = c.colorMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
            }
            Row(verticalAlignment = Alignment.CenterVertically, content = actions)
        }
        if (collapsing) {
            // Judul besar: tinggi menyusut sesuai fraksi (layout), memudar + bergeser (layer grafis).
            Column(
                Modifier.fillMaxWidth()
                    .layout { m, cons ->
                        val p = m.measure(cons)
                        val h = (p.height * (1f - frac())).roundToInt()
                        layout(p.width, h) { p.placeRelative(0, 0) }
                    }
                    .graphicsLayer {
                        val f = frac()
                        alpha = (1f - f * 1.6f).coerceIn(0f, 1f)
                        translationY = -8.dp.toPx() * f
                        clip = true
                    }
                    .padding(start = TgSpace.screenEdge, end = TgSpace.screenEdge, bottom = TgSpace.s3)
                    .semantics { heading() },
            ) {
                Text(title, style = TgTheme.type.displaySmall, color = c.color, maxLines = 2, overflow = TextOverflow.Ellipsis)
                if (subtitle != null) {
                    Spacer(Modifier.height(TgSpace.s1_5))
                    Text(subtitle, style = TgTheme.type.body(4), color = c.colorMuted, maxLines = 2, overflow = TextOverflow.Ellipsis)
                }
            }
            if (divider) {
                TgSeparator(Modifier.graphicsLayer { alpha = frac() }, color = c.hairline)
            }
        } else if (divider) {
            TgSeparator(color = c.hairline)
        }
    }
}

/** Item navigasi bawah. */
class TgNavItem(
    val label: String,
    val icon: ImageVector,
    val selectedIcon: ImageVector = icon,
    val badge: Boolean = false,
)

/**
 * Navigasi bawah premium: pil KACA melayang (radius penuh, border kaca + sorotan atas,
 * bayangan berlapis) dengan indikator aktif yang BERGERAK (spring lembut, tanpa overshoot
 * berlebih) di belakang ikon. Posisi indikator dibaca di lambda `offset {}` → tanpa
 * recomposition per frame. [floating] = false → bilah datar gaya 1.5 (garis atas, latar halaman).
 * Tinggi pil 64dp + margin 12dp + inset navigasi.
 */
@Composable
fun TgBottomNav(
    items: List<TgNavItem>,
    selected: Int,
    onSelect: (Int) -> Unit,
    modifier: Modifier = Modifier,
    insets: WindowInsets = WindowInsets.navigationBars,
    floating: Boolean = true,
) {
    val c = TgTheme.colors
    val blue = c.tint(TgTint.Blue)
    val indicatorColor = if (c.isDark) blue.surface1.background else blue.c(3)
    val activeColor = blue.surface1.color
    val count = items.size.coerceAtLeast(1)
    val pos = animateFloatAsState(
        selected.toFloat(),
        if (LocalTgMotionEnabled.current) spring(dampingRatio = 0.82f, stiffness = Spring.StiffnessMediumLow) else snap(),
        label = "navIndicator",
    )
    var rowWidth by remember { mutableIntStateOf(0) }
    val pillShape = RoundedCornerShape(50)

    val bar = @Composable { barModifier: Modifier ->
        Box(barModifier.onSizeChanged { rowWidth = it.width }) {
            // Indikator bergerak: pil lembut selebar 1 item (dikurangi 8dp kiri-kanan).
            if (selected in items.indices && rowWidth > 0) {
                val itemW = with(LocalDensity.current) { (rowWidth / count).toDp() }
                Box(
                    Modifier
                        .offset { IntOffset((pos.value * rowWidth / count).roundToInt(), 0) }
                        .width(itemW).height(64.dp)
                        .padding(horizontal = 6.dp, vertical = 6.dp)
                        .clip(pillShape)
                        .background(indicatorColor),
                )
            }
            Row(Modifier.fillMaxWidth().height(64.dp).selectableGroup(), verticalAlignment = Alignment.CenterVertically) {
                items.forEachIndexed { i, item ->
                    val active = i == selected
                    val source = rememberSource()
                    val state = rememberTgInteraction(source)
                    val tint by animateColorAsState(if (active) activeColor else c.colorMuted, tween(TgEase.IN, easing = TgEase.standard), label = "navTint")
                    Column(
                        Modifier.weight(1f).heightIn(min = 56.dp)
                            .tgClickable(source, true, Role.Tab) { onSelect(i) }
                            .semantics { this.selected = active },
                        horizontalAlignment = Alignment.CenterHorizontally,
                        verticalArrangement = Arrangement.Center,
                    ) {
                        Box(Modifier.tgPressScale(state.pressed, 0.9f), contentAlignment = Alignment.Center) {
                            Icon(
                                if (active) item.selectedIcon else item.icon, contentDescription = null,
                                tint = tint, modifier = Modifier.size(22.dp),
                            )
                            if (item.badge) Box(Modifier.align(Alignment.TopEnd).size(8.dp).clip(CircleShape).background(c.tint(TgTint.Red).solid.background))
                        }
                        Spacer(Modifier.height(3.dp))
                        Text(
                            item.label,
                            style = TgTheme.type.body(1).copy(fontWeight = if (active) FontWeight.SemiBold else FontWeight.Medium),
                            color = tint, maxLines = 1, overflow = TextOverflow.Ellipsis,
                        )
                    }
                }
            }
        }
    }

    if (floating) {
        Box(
            modifier.fillMaxWidth().windowInsetsPadding(insets)
                .padding(start = TgSpace.s3_5, end = TgSpace.s3_5, bottom = TgSpace.s2_5, top = TgSpace.s1_5),
            contentAlignment = Alignment.Center,
        ) {
            bar(
                Modifier.widthIn(max = 520.dp).fillMaxWidth()
                    .tgShadow(TgTheme.shadow.md, pillShape)
                    .clip(pillShape)
                    .background(c.glass.copy(alpha = if (c.isDark) 0.94f else 0.92f))
                    .border(1.dp, c.glassBorder, pillShape)
                    .tgTopHighlight(pillShape, c.highlight)
                    .padding(horizontal = 4.dp),
            )
        }
    } else {
        Column(modifier.fillMaxWidth().background(c.page).windowInsetsPadding(insets)) {
            TgSeparator(color = c.hairline)
            bar(Modifier.fillMaxWidth())
        }
    }
}

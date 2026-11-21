package id.pgt.staff.ui.ds

import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.tween
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.LocalContentColor
import androidx.compose.material3.Text
import androidx.compose.material3.minimumInteractiveComponentSize
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.Immutable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.graphics.lerp
import androidx.compose.ui.graphics.Shape
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.stateDescription
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp

/**
 * Varian tombol Tamagui:
 * - [Default]: isi tema `Button` (surface2) — abu lembut / warna lembut / solid.
 * - [Outlined]: transparan + border tema.
 * - [Ghost]: transparan, latar muncul saat hover/press (varian `quiet`).
 * - [Chromeless]: tanpa latar & border, hanya teks/ikon (redup saat ditekan).
 */
enum class TgButtonVariant { Default, Outlined, Ghost, Chromeless }

@Immutable
internal class TgButtonColors(
    val bg: Color, val bgHover: Color, val bgPress: Color, val bgFocus: Color,
    val border: Color, val content: Color, val outline: Color, val pressOpacity: Float,
)

@Composable
internal fun tgButtonColors(theme: TgTint, solid: Boolean, variant: TgButtonVariant): TgButtonColors {
    val c = TgTheme.colors
    return remember(c, theme, solid, variant) {
        val set = c.tint(theme)
        val th = when {
            theme == TgTint.Accent -> set.base
            solid -> set.solid
            // Tombol default di docs tamagui.dev = isi lembut ($color3, level surface1).
            else -> set.surface1
        }
        // Teks varian transparan harus kontras dgn latar halaman → pakai warna tema non-solid.
        val transparentContent = if (theme == TgTint.Accent) c.color else set.surface2.color
        val clear = Color.Transparent
        when (variant) {
            TgButtonVariant.Default -> TgButtonColors(
                th.background, th.backgroundHover, th.backgroundPress, th.backgroundFocus,
                clear, th.color, th.outlineColor, 1f,
            )
            TgButtonVariant.Outlined -> TgButtonColors(
                clear, set.base.backgroundHover.copy(alpha = 0.6f), set.base.backgroundPress, clear,
                if (theme == TgTint.Accent) c.borderColor else set.surface2.borderColor, transparentContent, th.outlineColor, 1f,
            )
            TgButtonVariant.Ghost -> TgButtonColors(
                clear, set.surface1.backgroundHover, set.surface1.backgroundPress, set.surface1.background,
                clear, transparentContent, th.outlineColor, 1f,
            )
            TgButtonVariant.Chromeless -> TgButtonColors(
                clear, clear, clear, clear, clear, transparentContent, th.outlineColor, 0.7f,
            )
        }
    }
}

/**
 * Tombol gaya Tamagui `<Button>`.
 *
 * @param theme tema warna (`theme="blue"` dst). [TgTint.Accent] = tombol terbalik hitam/putih.
 * @param solid pakai tema `<warna>_accent` (isi pekat, teks terang) — untuk aksi utama.
 * @param size ukuran $2…$6 (default $4: visual 40dp — [TgControlSize.buttonHeight]). Area sentuh selalu ≥48dp.
 * Premium 1.6.0: solid = gradien halus + sorotan atas + bayangan cahaya; tekan = turun 1dp & skala 0.975.
 */
@Composable
fun TgButton(
    text: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    theme: TgTint = TgTint.Neutral,
    solid: Boolean = false,
    variant: TgButtonVariant = TgButtonVariant.Default,
    size: TgControlSize = TgControlSize.S4,
    iconLeft: ImageVector? = null,
    iconRight: ImageVector? = null,
    enabled: Boolean = true,
    loading: Boolean = false,
    circular: Boolean = false,
) {
    TgButtonFrame(
        onClick = onClick, modifier = modifier, theme = theme, solid = solid, variant = variant,
        size = size, enabled = enabled, loading = loading, circular = circular,
        loadingLabel = text,
    ) {
        if (loading) {
            TgSpinner(Modifier.size(size.icon), color = LocalContentColor.current, strokeWidth = 2.dp)
        } else if (iconLeft != null) {
            Icon(iconLeft, contentDescription = null, modifier = Modifier.size(size.icon))
        }
        Text(
            text,
            style = TgTheme.type.label(size.fontStep),
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
        )
        if (iconRight != null && !loading) Icon(iconRight, contentDescription = null, modifier = Modifier.size(size.icon))
    }
}

/** Bingkai tombol dengan isi bebas (ikon/teks). Dipakai [TgButton], [TgIconButton]. */
@Composable
fun TgButtonFrame(
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    theme: TgTint = TgTint.Neutral,
    solid: Boolean = false,
    variant: TgButtonVariant = TgButtonVariant.Default,
    size: TgControlSize = TgControlSize.S4,
    enabled: Boolean = true,
    loading: Boolean = false,
    circular: Boolean = false,
    loadingLabel: String? = null,
    interactionSource: MutableInteractionSource? = null,
    content: @Composable RowScope.() -> Unit,
) {
    val source = interactionSource ?: rememberSource()
    val state = rememberTgInteraction(source)
    val colors = tgButtonColors(theme, solid, variant)
    val bg by animatedStateColor(colors.bg, colors.bgHover, colors.bgPress, colors.bgFocus, state)
    val shape: Shape = if (circular) CircleShape else RoundedCornerShape(size.radius)
    val active = enabled && !loading
    // Premium: isi pekat (solid / Accent) = gradien vertikal halus + sorotan tepi atas + bayangan ber-cahaya.
    val filled = variant == TgButtonVariant.Default && (solid || theme == TgTint.Accent)
    val dark = TgTheme.colors.isDark
    val pressed = state.pressed && active
    val depth = animateFloatAsState(
        if (pressed) 1f else 0f,
        tween(if (pressed) TgEase.PRESS else TgEase.OUT, easing = TgEase.standard), label = "tgBtnDepth",
    )
    val glow = colors.bg.copy(alpha = if (dark) 0.55f else 0.5f)
    Row(
        modifier
            .minimumInteractiveComponentSize()
            .graphicsLayer {
                val v = depth.value
                val sc = 1f - 0.025f * v
                scaleX = sc; scaleY = sc
                translationY = 1.dp.toPx() * v
                if (filled && enabled) {
                    shadowElevation = (6f - 4.5f * v).dp.toPx()
                    this.shape = shape
                    clip = false
                    ambientShadowColor = glow
                    spotShadowColor = glow
                }
            }
            .alpha(if (!enabled) 0.4f else if (state.pressed && colors.pressOpacity < 1f) colors.pressOpacity else 1f)
            .clip(shape)
            .then(
                if (filled) Modifier.background(Brush.verticalGradient(listOf(bg, lerp(bg, Color.Black, 0.10f))), shape)
                else Modifier.background(bg, shape)
            )
            .border(1.dp, colors.border, shape)
            .then(if (filled) Modifier.tgTopHighlight(shape, Color.White.copy(alpha = if (dark) 0.22f else 0.30f)) else Modifier)
            .tgFocusRing(state.focused, shape, colors.outline)
            .tgClickable(source, active, Role.Button, onClick = onClick)
            .semantics { if (loading) stateDescription = "Memuat" + (loadingLabel?.let { " $it" } ?: "") }
            .heightIn(min = size.buttonHeight)
            .let { if (circular) it.widthIn(min = size.buttonHeight) else it }
            .padding(horizontal = if (circular) 0.dp else size.paddingH),
        horizontalArrangement = Arrangement.spacedBy(size.gap, Alignment.CenterHorizontally),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        CompositionLocalProvider(LocalContentColor provides colors.content, content = { content() })
    }
}

/** Tombol ikon bulat (Tamagui `<Button circular icon={…} />`). [contentDescription] wajib untuk pembaca layar. */
@Composable
fun TgIconButton(
    icon: ImageVector,
    contentDescription: String?,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    theme: TgTint = TgTint.Neutral,
    variant: TgButtonVariant = TgButtonVariant.Ghost,
    size: TgControlSize = TgControlSize.S4,
    solid: Boolean = false,
    enabled: Boolean = true,
    tint: Color = Color.Unspecified,
    badge: Boolean = false,
) {
    TgButtonFrame(
        onClick = onClick,
        modifier = modifier.semantics { if (contentDescription != null) this.contentDescription = contentDescription },
        theme = theme, solid = solid, variant = variant, size = size, enabled = enabled, circular = true,
    ) {
        Box {
            Icon(
                icon, contentDescription = null,
                tint = if (tint == Color.Unspecified) LocalContentColor.current else tint,
                modifier = Modifier.size(size.icon + 4.dp),
            )
            if (badge) {
                Box(
                    Modifier.align(Alignment.TopEnd).size(8.dp).clip(CircleShape)
                        .background(TgTheme.colors.tint(TgTint.Red).solid.background)
                )
            }
        }
    }
}

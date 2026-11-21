package id.pgt.staff.ui.ds

import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.tween
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsFocusedAsState
import androidx.compose.foundation.interaction.collectIsHoveredAsState
import androidx.compose.foundation.interaction.collectIsPressedAsState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.Immutable
import androidx.compose.runtime.State
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Shape
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp

/** Durasi animasi gaya Tamagui (`quick`/`fast`). */
internal object TgMotion {
    const val PRESS = 100
    const val QUICK = 160
    const val MEDIUM = 250
}

/** Keadaan interaksi satu kontrol. */
@Immutable
class TgInteractionState(val pressed: Boolean, val hovered: Boolean, val focused: Boolean)

@Composable
fun rememberTgInteraction(source: MutableInteractionSource): TgInteractionState {
    val pressed by source.collectIsPressedAsState()
    val hovered by source.collectIsHoveredAsState()
    val focused by source.collectIsFocusedAsState()
    return TgInteractionState(pressed, hovered, focused)
}

/** Warna background sesuai state (press > hover > focus > normal), dianimasikan singkat. */
@Composable
internal fun animatedStateColor(
    normal: Color,
    hover: Color,
    press: Color,
    focus: Color,
    state: TgInteractionState,
): State<Color> {
    val target = when {
        state.pressed -> press
        state.hovered -> hover
        state.focused -> focus
        else -> normal
    }
    return animateColorAsState(target, tween(TgMotion.PRESS), label = "tgBg")
}

/**
 * Skala saat ditekan (`pressStyle: { scale: 0.97 }`), dijalankan di layer grafis
 * (tanpa relayout / recomposition anak).
 */
@Composable
internal fun Modifier.tgPressScale(pressed: Boolean, scale: Float = 0.97f): Modifier {
    val s = animateFloatAsState(if (pressed) scale else 1f, tween(TgMotion.PRESS, easing = TgEase.standard), label = "tgScale")
    return graphicsLayer { scaleX = s.value; scaleY = s.value }
}

/** Cincin fokus 2dp `outlineColor` (focus-visible) — hanya untuk navigasi keyboard/D-pad. */
internal fun Modifier.tgFocusRing(focused: Boolean, shape: Shape, color: Color): Modifier =
    if (focused) border(2.dp, color, shape) else this

/**
 * Bayangan berlapis murah (RenderNode platform): lapisan ambient (lebar, lembut) lalu key
 * (dekat, tegas), warna ber-tint dari [TgShadowSpec].
 */
fun Modifier.tgShadow(spec: TgShadowSpec, shape: Shape): Modifier {
    val ambient = if (spec.ambientElevation > 0.dp) {
        shadow(spec.ambientElevation, shape, clip = false, ambientColor = spec.ambientColor, spotColor = spec.ambientColor)
    } else this
    return ambient.shadow(spec.elevation, shape, clip = false, ambientColor = spec.color, spotColor = spec.color)
}

/**
 * Sorotan tepi 1dp "cahaya dari atas": garis gradien [color] → transparan (setengah atas bentuk).
 * Dipakai tombol solid, kartu glass/elevated di gelap, bar melayang.
 */
fun Modifier.tgTopHighlight(shape: Shape, color: Color, width: Dp = 1.dp): Modifier =
    if (color.alpha == 0f) this
    else border(width, Brush.verticalGradient(0f to color, 0.5f to color.copy(alpha = 0f), 1f to Color.Transparent), shape)

/**
 * Tekan "step & press" (taste): turun 1dp + skala 0.985 di layer grafis (tanpa relayout).
 * State dibaca di dalam lambda graphicsLayer → tidak memicu recomposition per frame.
 */
@Composable
internal fun Modifier.tgPressDepth(pressed: Boolean, scale: Float = 0.975f, sink: Dp = 1.dp): Modifier {
    val t = animateFloatAsState(if (pressed) 1f else 0f, tween(if (pressed) TgEase.PRESS else TgEase.OUT, easing = TgEase.standard), label = "tgDepth")
    return graphicsLayer {
        val v = t.value
        val s = 1f - (1f - scale) * v
        scaleX = s; scaleY = s
        translationY = sink.toPx() * v
    }
}

/** clickable tanpa ripple Material (Tamagui memakai warna press + skala). */
internal fun Modifier.tgClickable(
    source: MutableInteractionSource,
    enabled: Boolean,
    role: Role?,
    onClickLabel: String? = null,
    onClick: () -> Unit,
): Modifier = clickable(
    interactionSource = source,
    indication = null,
    enabled = enabled,
    onClickLabel = onClickLabel,
    role = role,
    onClick = onClick,
)

@Composable
internal fun rememberSource(): MutableInteractionSource = remember { MutableInteractionSource() }

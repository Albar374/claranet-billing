package id.pgt.staff.ui.ds.motion

import androidx.compose.animation.Crossfade
import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.tween
import androidx.compose.foundation.ScrollState
import androidx.compose.foundation.gestures.awaitEachGesture
import androidx.compose.foundation.gestures.awaitFirstDown
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsPressedAsState
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.lazy.LazyListState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.derivedStateOf
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.composed
import androidx.compose.ui.draw.drawWithContent
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Shape
import androidx.compose.ui.graphics.drawOutline
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.input.pointer.PointerEventPass
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgTheme
import kotlinx.coroutines.launch
import kotlin.math.abs
import kotlin.math.max

/** Jarak kamera standar 3D (brief: 12f * density). */
internal const val TG_CAMERA = 12f

/**
 * Tilt 3D mengikuti posisi sentuh/drag (maks ±[maxDegrees]), dengan highlight specular yang
 * bergerak ke arah jari; kembali ke 0 dengan spring saat dilepas. Tidak mengonsumsi event
 * (klik/scroll anak tetap berjalan). Mati saat reduce motion.
 *
 * @param shape bentuk kartu — highlight digambar di dalam outline ini.
 */
fun Modifier.tilt3d(
    maxDegrees: Float = 10f,
    shape: Shape = RoundedCornerShape(TgRadius.r5),
    specular: Boolean = true,
    enabled: Boolean = true,
): Modifier = composed {
    val motion = LocalTgMotion.current
    if (!enabled || motion.reduced) return@composed this
    val max = maxDegrees.coerceIn(0f, 12f)
    val rx = remember { Animatable(0f) }
    val ry = remember { Animatable(0f) }
    val lx = remember { Animatable(0.5f) }
    val ly = remember { Animatable(0.3f) }
    val scope = rememberCoroutineScope()
    val glare = if (TgTheme.colors.isDark) 0.16f else 0.30f

    fun aim(x: Float, y: Float, w: Int, h: Int) {
        if (w <= 0 || h <= 0) return
        val fx = (x / w).coerceIn(0f, 1f)
        val fy = (y / h).coerceIn(0f, 1f)
        scope.launch { rx.animateTo((0.5f - fy) * 2f * max, TgSprings.snappy()) }
        scope.launch { ry.animateTo((fx - 0.5f) * 2f * max, TgSprings.snappy()) }
        scope.launch { lx.animateTo(fx, TgSprings.snappy()) }
        scope.launch { ly.animateTo(fy, TgSprings.snappy()) }
    }

    fun release() {
        scope.launch { rx.animateTo(0f, TgSprings.gentle()) }
        scope.launch { ry.animateTo(0f, TgSprings.gentle()) }
    }

    this
        .pointerInput(max) {
            awaitEachGesture {
                val down = awaitFirstDown(requireUnconsumed = false, pass = PointerEventPass.Initial)
                aim(down.position.x, down.position.y, size.width, size.height)
                while (true) {
                    val ev = awaitPointerEvent(PointerEventPass.Initial)
                    val ch = ev.changes.firstOrNull { it.id == down.id } ?: break
                    if (!ch.pressed) break
                    aim(ch.position.x, ch.position.y, size.width, size.height)
                }
                release()
            }
        }
        .graphicsLayer {
            rotationX = rx.value
            rotationY = ry.value
            cameraDistance = TG_CAMERA * density
        }
        .then(
            if (!specular) Modifier else Modifier.drawWithContent {
                drawContent()
                val amount = ((abs(rx.value) + abs(ry.value)) / (max * 1.4f)).coerceIn(0f, 1f)
                if (amount > 0.01f) {
                    val c = Offset(lx.value * size.width, ly.value * size.height)
                    val brush = Brush.radialGradient(
                        0f to Color.White.copy(alpha = glare * amount),
                        1f to Color.Transparent,
                        center = c,
                        radius = max(size.width, size.height) * 0.75f,
                    )
                    drawOutline(shape.createOutline(size, layoutDirection, this), brush)
                }
            },
        )
}

/**
 * "Step & press": elemen turun saat ditekan — bayangan mengecil, sedikit turun, skala 0.97.
 * Berikan [interactionSource] yang sama dengan `clickable` agar sinkron; tanpa itu, press
 * dideteksi sendiri dari pointer (tanpa mengonsumsi event).
 */
fun Modifier.pressDepth(
    interactionSource: MutableInteractionSource? = null,
    shape: Shape = RoundedCornerShape(TgRadius.r5),
    restElevation: Dp = 6.dp,
    pressedElevation: Dp = 1.dp,
    pressedScale: Float = 0.97f,
): Modifier = composed {
    val motion = LocalTgMotion.current
    val shadow = TgTheme.colors.shadowColor
    val p = remember { Animatable(0f) }
    val scope = rememberCoroutineScope()
    val spec = TgSprings.snappy<Float>()
    val base = if (interactionSource != null) {
        val pressed by interactionSource.collectIsPressedAsState()
        LaunchedEffect(pressed) {
            if (motion.enabled) p.animateTo(if (pressed) 1f else 0f, spec) else p.snapTo(if (pressed) 1f else 0f)
        }
        this
    } else {
        this.pointerInput(Unit) {
            awaitEachGesture {
                awaitFirstDown(requireUnconsumed = false, pass = PointerEventPass.Initial)
                scope.launch { if (motion.enabled) p.animateTo(1f, spec) else p.snapTo(1f) }
                do {
                    val ev = awaitPointerEvent(PointerEventPass.Initial)
                } while (ev.changes.any { it.pressed })
                scope.launch { if (motion.enabled) p.animateTo(0f, spec) else p.snapTo(0f) }
            }
        }
    }
    base.graphicsLayer {
        val v = p.value
        val s = 1f - (1f - pressedScale) * v
        scaleX = s
        scaleY = s
        translationY = v * 1.5.dp.toPx()
        shadowElevation = (restElevation.toPx() + (pressedElevation.toPx() - restElevation.toPx()) * v)
        this.shape = shape
        clip = false
        ambientShadowColor = shadow
        spotShadowColor = shadow
    }
}

/** Parallax terhadap [ScrollState] (hero di dalam Column scroll). factor 0.3–0.5 disarankan. */
fun Modifier.parallax(scrollState: ScrollState, factor: Float = 0.4f, fade: Boolean = false): Modifier = composed {
    if (LocalTgMotion.current.reduced) return@composed this
    graphicsLayer {
        val v = scrollState.value.toFloat()
        translationY = v * factor
        if (fade && size.height > 0f) alpha = (1f - v / size.height).coerceIn(0f, 1f)
    }
}

/** Parallax untuk item pertama [LazyListState] (header/hero di dalam LazyColumn). */
fun Modifier.parallax(listState: LazyListState, factor: Float = 0.4f, fade: Boolean = false): Modifier = composed {
    if (LocalTgMotion.current.reduced) return@composed this
    graphicsLayer {
        val v = if (listState.firstVisibleItemIndex == 0) listState.firstVisibleItemScrollOffset.toFloat() else size.height
        translationY = v * factor
        if (fade && size.height > 0f) alpha = (1f - v / size.height).coerceIn(0f, 1f)
    }
}

/** Rotasi Y 0↔180° (bouncy). Untuk isi dua sisi, pakai [TgFlipCard]. */
fun Modifier.flip3d(flipped: Boolean): Modifier = composed {
    val motion = LocalTgMotion.current
    val r by animateFloatAsState(
        if (flipped) 180f else 0f,
        if (motion.enabled) TgSprings.bouncy() else tween(0),
        label = "flip3d",
    )
    graphicsLayer {
        rotationY = r
        cameraDistance = TG_CAMERA * density
    }
}

/** Kartu dua sisi. Reduce motion ⇒ crossfade. Sisi belakang otomatis tidak terbalik. */
@Composable
fun TgFlipCard(
    flipped: Boolean,
    modifier: Modifier = Modifier,
    front: @Composable () -> Unit,
    back: @Composable () -> Unit,
) {
    val motion = LocalTgMotion.current
    if (motion.reduced) {
        Crossfade(flipped, modifier, animationSpec = tween(TgDurations.QUICK), label = "flipFade") {
            if (it) back() else front()
        }
        return
    }
    val r = animateFloatAsState(if (flipped) 180f else 0f, TgSprings.bouncy(), label = "flip")
    val showBack by remember { derivedStateOf { r.value > 90f } }
    Box(
        modifier.graphicsLayer {
            rotationY = r.value
            cameraDistance = TG_CAMERA * density
        },
        contentAlignment = Alignment.Center,
    ) {
        if (showBack) {
            Box(Modifier.graphicsLayer { rotationY = 180f }) { back() }
        } else {
            front()
        }
    }
}

/**
 * Melayang halus (naik-turun + rotasi tipis) untuk SATU elemen hero. Berhenti saat reduce
 * motion, saat layar tidak RESUMED, atau [active] = false.
 */
fun Modifier.floatIdle(amplitude: Dp = 6.dp, periodMs: Int = TgDurations.FLOAT_PERIOD, active: Boolean = true): Modifier = composed {
    val t = rememberLoopProgress(periodMs, active)
    graphicsLayer {
        val ph = t.value * 2f * Math.PI.toFloat()
        translationY = kotlin.math.sin(ph) * amplitude.toPx()
        rotationZ = kotlin.math.sin(ph + 1.2f) * 0.6f
    }
}

/**
 * Kilau diagonal SEKALI (mis. kartu saldo/hero saat muncul). Ganti [key] untuk mengulang.
 */
fun Modifier.shimmerSheen(
    key: Any? = Unit,
    shape: Shape = RoundedCornerShape(TgRadius.r5),
    delayMs: Int = 250,
    durationMs: Int = TgDurations.SHEEN,
): Modifier = composed {
    val motion = LocalTgMotion.current
    if (motion.reduced) return@composed this
    val p = remember(key) { Animatable(0f) }
    val glare = if (TgTheme.colors.isDark) 0.14f else 0.45f
    LaunchedEffect(key) {
        p.snapTo(0f)
        p.animateTo(1f, tween(durationMs, delayMs, TgEasing.Standard))
    }
    drawWithContent {
        drawContent()
        val v = p.value
        if (v <= 0f || v >= 1f) return@drawWithContent
        val w = size.width
        val h = size.height
        val travel = w + h
        val x = -h + travel * v
        val band = (w * 0.18f).coerceAtLeast(24f)
        val brush = Brush.linearGradient(
            0f to Color.Transparent,
            0.5f to Color.White.copy(alpha = glare),
            1f to Color.Transparent,
            start = Offset(x - band, 0f),
            end = Offset(x + band, h * 0.35f),
        )
        drawOutline(shape.createOutline(size, layoutDirection, this), brush)
    }
}

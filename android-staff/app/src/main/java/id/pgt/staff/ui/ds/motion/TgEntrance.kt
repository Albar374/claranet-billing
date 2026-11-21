package id.pgt.staff.ui.ds.motion

import android.os.SystemClock
import androidx.compose.animation.AnimatedContent
import androidx.compose.animation.AnimatedContentTransitionScope
import androidx.compose.animation.AnimatedVisibilityScope
import androidx.compose.animation.ContentTransform
import androidx.compose.animation.EnterExitState
import androidx.compose.animation.EnterTransition
import androidx.compose.animation.ExitTransition
import androidx.compose.animation.SizeTransform
import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.scaleIn
import androidx.compose.animation.scaleOut
import androidx.compose.animation.slideInVertically
import androidx.compose.animation.slideOutVertically
import androidx.compose.animation.togetherWith
import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.pager.HorizontalPager
import androidx.compose.foundation.pager.PagerState
import androidx.compose.foundation.pager.rememberPagerState
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.SideEffect
import androidx.compose.runtime.Stable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.key
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.composed
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.TransformOrigin
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import id.pgt.staff.ui.ds.TgTabs
import id.pgt.staff.ui.ds.TgTheme
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

// ---------------------------------------------------------------------------------------------
// Entrance 3D bertahap
// ---------------------------------------------------------------------------------------------

/**
 * Ingatan "sudah tampil" untuk satu daftar, agar item LazyColumn hanya beranimasi sekali
 * (scroll balik tidak memutar ulang). Stagger hanya berlaku pada gelombang pertama
 * (≈600 ms sejak state dibuat); item yang muncul belakangan karena scroll masuk tanpa jeda.
 */
@Stable
class TgEnterState internal constructor() {
    internal val seen = HashSet<Any>()
    internal val born = SystemClock.uptimeMillis()
    internal fun inFirstWave() = SystemClock.uptimeMillis() - born < 600
}

@Composable
fun rememberTgEnterState(): TgEnterState = remember { TgEnterState() }

/**
 * Item masuk: rotationX 12°→0 + fade + translateY 24dp, stagger per [index].
 * Untuk LazyColumn berikan [state] (dari [rememberTgEnterState]) + [key] stabil per item.
 * Reduce motion ⇒ fade singkat.
 */
fun Modifier.enter3d(
    index: Int = 0,
    state: TgEnterState? = null,
    key: Any = index,
    distance: Dp = 24.dp,
    degrees: Float = 12f,
): Modifier = composed {
    val motion = LocalTgMotion.current
    val already = state?.seen?.contains(key) == true
    val p = remember(key) { Animatable(if (already) 1f else 0f) }
    LaunchedEffect(key) {
        if (p.value >= 1f) return@LaunchedEffect
        state?.seen?.add(key)
        if (!motion.enabled) {
            p.animateTo(1f, tween(TgDurations.QUICK))
            return@LaunchedEffect
        }
        val wave = state?.inFirstWave() ?: true
        if (wave) delay(index.coerceIn(0, TgDurations.STAGGER_MAX) * TgDurations.STAGGER.toLong())
        p.animateTo(1f, TgSprings.gentle())
    }
    val reduced = motion.reduced
    graphicsLayer {
        val v = p.value
        alpha = v.coerceIn(0f, 1f)
        if (!reduced) {
            val inv = 1f - v
            translationY = inv * distance.toPx()
            rotationX = inv * degrees
            transformOrigin = TransformOrigin(0.5f, 0f)
            cameraDistance = TG_CAMERA * density
        }
    }
}

/** Column yang memasukkan anak-anaknya bertahap dengan [enter3d]. Untuk daftar pendek (≤ ~12). */
@Composable
fun <T> TgStaggered(
    items: List<T>,
    modifier: Modifier = Modifier,
    verticalArrangement: Arrangement.Vertical = Arrangement.spacedBy(12.dp),
    itemKey: (T) -> Any = { it as Any },
    itemContent: @Composable (index: Int, item: T) -> Unit,
) {
    val state = rememberTgEnterState()
    Column(modifier, verticalArrangement = verticalArrangement) {
        items.forEachIndexed { i, item ->
            val k = itemKey(item)
            key(k) {
                androidx.compose.foundation.layout.Box(Modifier.enter3d(i, state, k)) { itemContent(i, item) }
            }
        }
    }
}

// ---------------------------------------------------------------------------------------------
// Angka bergulir
// ---------------------------------------------------------------------------------------------

/**
 * Angka statistik bergulir per digit (naik ⇒ digit masuk dari bawah). Saat pertama tampil
 * bergulir dari 0 bila [countUpOnStart]. TalkBack membaca nilai akhir saja.
 */
@Composable
fun TgAnimatedCounter(
    value: Long,
    modifier: Modifier = Modifier,
    style: TextStyle = TgTheme.type.h3,
    color: Color = TgTheme.colors.color,
    countUpOnStart: Boolean = true,
    format: (Long) -> String = { it.toString() },
) {
    val motion = LocalTgMotion.current
    val st = style.merge(TgTheme.type.tabular)
    val shown = remember { mutableLongStateOf(if (countUpOnStart && motion.enabled) 0L else value) }
    LaunchedEffect(value) {
        if (shown.longValue != value && countUpOnStart && motion.enabled && shown.longValue == 0L) delay(120)
        shown.longValue = value
    }
    val last = remember { mutableLongStateOf(shown.longValue) }
    val now = shown.longValue
    val up = now >= last.longValue
    SideEffect { last.longValue = now }
    val finalText = format(value)
    val text = format(now)
    if (motion.reduced) {
        Text(finalText, modifier, style = st, color = color)
        return
    }
    Row(modifier.clearAndSetSemantics { contentDescription = finalText }, verticalAlignment = Alignment.CenterVertically) {
        val n = text.length
        for (i in 0 until n) {
            val ch = text[i]
            key(n - i) {
                AnimatedContent(
                    targetState = ch,
                    transitionSpec = {
                        if (initialState.isDigit() && targetState.isDigit()) {
                            (slideInVertically(TgSprings.snappy()) { h -> if (up) h else -h } + fadeIn(tween(TgDurations.QUICK)))
                                .togetherWith(slideOutVertically(TgSprings.snappy()) { h -> if (up) -h else h } + fadeOut(tween(TgDurations.PRESS)))
                                .using(SizeTransform(clip = true))
                        } else {
                            fadeIn(tween(TgDurations.QUICK)) togetherWith fadeOut(tween(TgDurations.PRESS))
                        }
                    },
                    label = "digit",
                ) { c -> Text(c.toString(), style = st, color = color) }
            }
        }
    }
}

/** Overload Int. */
@Composable
fun TgAnimatedCounter(
    value: Int,
    modifier: Modifier = Modifier,
    style: TextStyle = TgTheme.type.h3,
    color: Color = TgTheme.colors.color,
    countUpOnStart: Boolean = true,
    format: (Long) -> String = { it.toString() },
) = TgAnimatedCounter(value.toLong(), modifier, style, color, countUpOnStart, format)

// ---------------------------------------------------------------------------------------------
// Transisi layar "depth"
// ---------------------------------------------------------------------------------------------

/** Masuk: fade + scale 0.94→1 (maju) atau 1.04→1 (mundur). Reduce ⇒ fade 120 ms. */
fun tgScreenEnter(forward: Boolean = true, reduce: Boolean = false): EnterTransition =
    if (reduce) fadeIn(tween(120))
    else fadeIn(tween(TgDurations.MEDIUM, 60, TgEasing.Standard)) +
        scaleIn(tween(TgDurations.SCREEN, easing = TgEasing.Emphasized), initialScale = if (forward) 0.94f else 1.04f)

/** Keluar: fade + scale 1→1.03 (maju, terdorong ke belakang kamera) atau 0.96 (mundur). */
fun tgScreenExit(forward: Boolean = true, reduce: Boolean = false): ExitTransition =
    if (reduce) fadeOut(tween(90))
    else fadeOut(tween(TgDurations.QUICK, easing = TgEasing.Standard)) +
        scaleOut(tween(TgDurations.SCREEN, easing = TgEasing.Standard), targetScale = if (forward) 1.03f else 0.96f)

/** Untuk `AnimatedContent(transitionSpec = { tgScreenTransform(forward, reduce) })`. */
fun <S> AnimatedContentTransitionScope<S>.tgScreenTransform(forward: Boolean = true, reduce: Boolean = false): ContentTransform =
    (tgScreenEnter(forward, reduce) togetherWith tgScreenExit(forward, reduce)).apply { targetContentZIndex = if (forward) 1f else 0f }

/**
 * Tambahan rotationY tipis (±6°) yang mengikuti fase masuk/keluar — pasang pada root konten
 * di dalam AnimatedContent/AnimatedVisibility/NavHost: `Modifier.tgScreenDepth(this)`.
 */
@Composable
fun Modifier.tgScreenDepth(scope: AnimatedVisibilityScope, forward: Boolean = true, degrees: Float = 6f): Modifier {
    if (LocalTgMotion.current.reduced) return this
    val r by scope.transition.animateFloat(
        transitionSpec = { tween(TgDurations.SCREEN, easing = TgEasing.Emphasized) },
        label = "screenDepth",
    ) { s ->
        when (s) {
            EnterExitState.PreEnter -> if (forward) degrees else -degrees
            EnterExitState.Visible -> 0f
            EnterExitState.PostExit -> if (forward) -degrees else degrees
        }
    }
    return graphicsLayer {
        rotationY = r
        cameraDistance = TG_CAMERA * density
    }
}

// ---------------------------------------------------------------------------------------------
// Pager kubus 3D
// ---------------------------------------------------------------------------------------------

/**
 * Efek kubus untuk halaman [page] di dalam HorizontalPager. Pasang di root konten halaman.
 * Reduce motion ⇒ geser datar biasa.
 */
fun Modifier.cubePage(pagerState: PagerState, page: Int, maxDegrees: Float = 60f): Modifier = composed {
    if (LocalTgMotion.current.reduced) return@composed this
    graphicsLayer {
        val offset = (pagerState.currentPage - page) + pagerState.currentPageOffsetFraction
        val pos = (-offset).coerceIn(-1f, 1f) // <0 = di kiri layar
        transformOrigin = TransformOrigin(if (pos < 0f) 1f else 0f, 0.5f)
        rotationY = maxDegrees * pos
        cameraDistance = 16f * density
        alpha = 1f - kotlin.math.abs(pos) * 0.25f
    }
}

/** Tab (TgTabs) + HorizontalPager berefek kubus; tab dan swipe tersinkron. */
@OptIn(ExperimentalFoundationApi::class)
@Composable
fun TgCubeTabs(
    tabs: List<String>,
    modifier: Modifier = Modifier,
    pagerState: PagerState = rememberPagerState { tabs.size },
    content: @Composable (page: Int) -> Unit,
) {
    val scope = rememberCoroutineScope()
    val motion = LocalTgMotion.current
    Column(modifier) {
        TgTabs(
            labels = tabs,
            selected = pagerState.targetPage,
            onSelect = { i ->
                scope.launch { if (motion.enabled) pagerState.animateScrollToPage(i) else pagerState.scrollToPage(i) }
            },
        )
        HorizontalPager(state = pagerState, modifier = Modifier.fillMaxWidth()) { page ->
            androidx.compose.foundation.layout.Box(Modifier.fillMaxWidth().cubePage(pagerState, page)) { content(page) }
        }
    }
}

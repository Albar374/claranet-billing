package id.pgt.staff.ui.ds.motion

import android.database.ContentObserver
import android.os.Handler
import android.os.Looper
import android.provider.Settings
import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.AnimationSpec
import androidx.compose.animation.core.CubicBezierEasing
import androidx.compose.animation.core.Easing
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.Spring
import androidx.compose.animation.core.SpringSpec
import androidx.compose.animation.core.spring
import androidx.compose.animation.core.tween
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.Immutable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.State
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.platform.LocalContext
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.compose.collectAsStateWithLifecycle

/**
 * Pegas (spring) bersama. Selaras dengan `TgMotion` DS (PRESS 100 / QUICK 160 / MEDIUM 250 ms):
 * - [gentle]  : entrance, hero, kembali ke diam (tanpa pantulan terasa).
 * - [snappy]  : respons sentuh (tilt mengikuti jari, press depth).
 * - [bouncy]  : momen kecil berkesan (flip, sukses) — pakai hemat.
 */
object TgSprings {
    fun <T> gentle(visibilityThreshold: T? = null): SpringSpec<T> =
        spring(dampingRatio = 0.9f, stiffness = 220f, visibilityThreshold = visibilityThreshold)

    fun <T> snappy(visibilityThreshold: T? = null): SpringSpec<T> =
        spring(dampingRatio = 0.82f, stiffness = Spring.StiffnessMediumLow * 2.2f, visibilityThreshold = visibilityThreshold)

    fun <T> bouncy(visibilityThreshold: T? = null): SpringSpec<T> =
        spring(dampingRatio = 0.62f, stiffness = 300f, visibilityThreshold = visibilityThreshold)
}

/** Durasi (ms). PRESS/QUICK/MEDIUM = token Tamagui DS; sisanya untuk momen & latar. */
object TgDurations {
    const val PRESS = 100
    const val QUICK = 160
    const val MEDIUM = 250
    const val SCREEN = 320
    const val ENTER = 420
    const val SHEEN = 1100
    const val STAGGER = 45
    const val STAGGER_MAX = 8 // item ke-9 dst. tidak menunggu lebih lama
    const val FLOAT_PERIOD = 4200
    const val AURORA_PERIOD = 22000
    const val ORB_PERIOD = 14000
}

/** Kurva premium (ease-out kuat, tanpa "linear murahan"). */
object TgEasing {
    /** Masuk: cepat di awal, mengendap halus (≈ easeOutExpo lembut). */
    val Emphasized: Easing = CubicBezierEasing(0.16f, 1f, 0.3f, 1f)
    /** Keluar: menjauh cepat. */
    val Exit: Easing = CubicBezierEasing(0.7f, 0f, 0.84f, 0f)
    /** Standar UI. */
    val Standard: Easing = CubicBezierEasing(0.2f, 0f, 0f, 1f)
    val Linear: Easing = LinearEasing
}

/**
 * Konfigurasi motion aktif. `enabled = false` saat pengguna mematikan animasi sistem
 * (ANIMATOR_DURATION_SCALE = 0): efek 3D/parallax/loop mati, transisi menjadi fade singkat.
 */
@Immutable
data class TgMotionConfig(
    val enabled: Boolean = true,
    /** Skala durasi sistem (1 = normal). */
    val durationScale: Float = 1f,
) {
    val reduced: Boolean get() = !enabled

    /** tween yang menghormati reduce motion (durasi 0 ⇒ instan). */
    fun <T> tween(durationMs: Int, easing: Easing = TgEasing.Standard): AnimationSpec<T> =
        if (enabled) androidx.compose.animation.core.tween(durationMs, easing = easing)
        else androidx.compose.animation.core.tween(0)
}

val LocalTgMotion = staticCompositionLocalOf { TgMotionConfig() }

/** Pintasan boolean (nama di brief bersama). */
val LocalTgMotionEnabled = staticCompositionLocalOf { true }

/** Membaca `Settings.Global.ANIMATOR_DURATION_SCALE` dan mendengarkan perubahannya. */
@Composable
fun rememberAnimatorDurationScale(): Float {
    val context = LocalContext.current
    val resolver = context.contentResolver
    fun read(): Float = try {
        Settings.Global.getFloat(resolver, Settings.Global.ANIMATOR_DURATION_SCALE, 1f)
    } catch (_: Throwable) {
        1f
    }
    val state = remember { mutableStateOf(read()) }
    DisposableEffect(resolver) {
        val observer = object : ContentObserver(Handler(Looper.getMainLooper())) {
            override fun onChange(selfChange: Boolean) {
                state.value = read()
            }
        }
        val uri = Settings.Global.getUriFor(Settings.Global.ANIMATOR_DURATION_SCALE)
        runCatching { resolver.registerContentObserver(uri, false, observer) }
        onDispose { runCatching { resolver.unregisterContentObserver(observer) } }
    }
    return state.value
}

/** `true` bila pengguna mematikan animasi (Developer options / "Remove animations"). */
@Composable
fun rememberReduceMotion(): Boolean = rememberAnimatorDurationScale() == 0f

/**
 * Pasang sekali di root (mis. di dalam `TgTheme`). `forceReduce` untuk preview/tes.
 */
@Composable
fun TgMotionProvider(forceReduce: Boolean = false, content: @Composable () -> Unit) {
    val scale = rememberAnimatorDurationScale()
    val enabled = !forceReduce && scale != 0f
    val config = remember(enabled, scale) { TgMotionConfig(enabled, scale) }
    CompositionLocalProvider(
        LocalTgMotion provides config,
        LocalTgMotionEnabled provides enabled,
        content = content,
    )
}

/** Layar sedang RESUMED (terlihat) — loop hero berhenti saat tidak. */
@Composable
internal fun rememberIsResumed(): Boolean {
    val owner = LocalLifecycleOwner.current
    val state by owner.lifecycle.currentStateFlow.collectAsStateWithLifecycle()
    return state.isAtLeast(Lifecycle.State.RESUMED)
}

/**
 * Progres loop 0→1 berulang (linear). Hanya berjalan bila [active], motion aktif, dan layar RESUMED;
 * berhenti (membeku) selain itu. Baca `.value` di lambda draw/graphicsLayer.
 */
@Composable
internal fun rememberLoopProgress(periodMs: Int, active: Boolean = true, initial: Float = 0f): State<Float> {
    val motion = LocalTgMotion.current
    val resumed = rememberIsResumed()
    val anim = remember { Animatable(initial) }
    val run = active && motion.enabled && resumed
    LaunchedEffect(run, periodMs) {
        if (!run) return@LaunchedEffect
        while (true) {
            val start = anim.value
            val remaining = ((1f - start) * periodMs).toInt().coerceAtLeast(1)
            anim.animateTo(1f, tween(remaining, easing = LinearEasing))
            anim.snapTo(0f)
        }
    }
    return anim.asState()
}

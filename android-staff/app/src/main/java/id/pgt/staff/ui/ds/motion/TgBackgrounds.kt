package id.pgt.staff.ui.ds.motion

import android.os.Build
import androidx.compose.foundation.border
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.State
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.composed
import androidx.compose.ui.draw.blur
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.draw.drawWithCache
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Shape
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.graphics.drawscope.rotate
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import kotlin.math.PI
import kotlin.math.cos
import kotlin.math.max
import kotlin.math.sin

/** Warna mesh default dari tema (Blue/Purple/Teal/Pink), lebih redup di dark. */
@Composable
fun tgMeshColors(): List<Color> {
    val c = TgTheme.colors
    val a = if (c.isDark) 0.42f else 0.30f
    return listOf(
        c.tint(TgTint.Blue).c(9).copy(alpha = a),
        c.tint(TgTint.Purple).c(9).copy(alpha = a * 0.9f),
        c.tint(TgTint.Teal).c(8).copy(alpha = a * 0.8f),
        c.tint(TgTint.Pink).c(8).copy(alpha = a * 0.6f),
    )
}

private val PHASES = floatArrayOf(0f, 0.27f, 0.53f, 0.78f, 0.15f, 0.65f)
private val ANCHORS = arrayOf(Offset(0.15f, 0.1f), Offset(0.9f, 0.2f), Offset(0.25f, 0.85f), Offset(0.85f, 0.9f), Offset(0.5f, 0.5f), Offset(0.6f, 0.05f))

/**
 * Latar gradien mesh bergerak lambat (blob radial berkeliling), digambar di draw phase
 * (tanpa recomposition per frame). Reduce motion / [animate]=false ⇒ statis.
 */
fun Modifier.tgMeshGradient(
    colors: List<Color>? = null,
    base: Color? = null,
    animate: Boolean = true,
    periodMs: Int = TgDurations.AURORA_PERIOD,
    drift: Float = 0.12f,
): Modifier = composed {
    val cols = colors ?: tgMeshColors()
    val bg = base ?: TgTheme.colors.page
    val t: State<Float> = if (animate) rememberLoopProgress(periodMs) else remember { mutableFloatStateOf(0f) }
    drawBehind {
        drawRect(bg)
        val r = max(size.width, size.height) * 0.75f
        val tt = t.value * 2f * PI.toFloat()
        cols.forEachIndexed { i, col ->
            val a = ANCHORS[i % ANCHORS.size]
            val ph = PHASES[i % PHASES.size] * 2f * PI.toFloat()
            val cx = (a.x + drift * sin(tt + ph)) * size.width
            val cy = (a.y + drift * cos(tt * (if (i % 2 == 0) 1f else -1f) + ph)) * size.height
            val center = Offset(cx, cy)
            drawCircle(Brush.radialGradient(listOf(col, col.copy(alpha = 0f)), center, r), r, center)
        }
    }
}

/** Composable mesh gradient (mengisi [modifier]). */
@Composable
fun TgMeshGradient(modifier: Modifier = Modifier, colors: List<Color>? = null, animate: Boolean = true) {
    Box(modifier.tgMeshGradient(colors, animate = animate))
}

/**
 * Latar "aurora" untuk hero login/beranda: mesh bergerak + pita cahaya miring + fade ke
 * warna halaman di bawah agar konten tetap kontras.
 */
@Composable
fun TgAuroraBackground(
    modifier: Modifier = Modifier,
    colors: List<Color>? = null,
    animate: Boolean = true,
    content: @Composable BoxScope.() -> Unit = {},
) {
    val page = TgTheme.colors.page
    val dark = TgTheme.colors.isDark
    val t = if (animate) rememberLoopProgress(TgDurations.AURORA_PERIOD * 2, initial = 0.3f) else remember { mutableFloatStateOf(0.3f) }
    val ribbon = (if (dark) Color.White.copy(alpha = 0.06f) else Color.White.copy(alpha = 0.35f))
    Box(
        modifier
            .tgMeshGradient(colors, animate = animate)
            .drawBehind {
                val sh = sin(t.value * 2f * PI.toFloat())
                rotate(-18f + sh * 4f, pivot = Offset(size.width / 2f, size.height * 0.3f)) {
                    val bandH = size.height * 0.22f
                    drawRect(
                        Brush.verticalGradient(
                            listOf(Color.Transparent, ribbon, Color.Transparent),
                            startY = size.height * 0.15f + sh * bandH * 0.3f,
                            endY = size.height * 0.15f + bandH + sh * bandH * 0.3f,
                        ),
                        topLeft = Offset(-size.width * 0.5f, 0f),
                        size = Size(size.width * 2f, size.height),
                    )
                }
                drawRect(Brush.verticalGradient(0.55f to Color.Transparent, 1f to page))
            },
        content = content,
    )
}

/**
 * Bola 3D bergradien radial dengan specular yang mengorbit pelan (kesan berputar) + bayangan
 * lantai; isi opsional (logo/ikon) di tengah ikut bergoyang tipis. Untuk SATU hero per layar.
 */
@Composable
fun TgOrb3D(
    modifier: Modifier = Modifier,
    size: Dp = 120.dp,
    tint: TgTint = TgTint.Blue,
    floating: Boolean = true,
    contentDescription: String? = null,
    content: (@Composable BoxScope.() -> Unit)? = null,
) {
    val set = TgTheme.colors.tint(tint)
    val dark = TgTheme.colors.isDark
    val light = set.c(if (dark) 11 else 7)
    val mid = set.c(9)
    val deep = set.c(if (dark) 3 else 11)
    val shadow = TgTheme.colors.shadowColor
    val t = rememberLoopProgress(TgDurations.ORB_PERIOD)
    val sem = if (contentDescription != null) Modifier.semantics { this.contentDescription = contentDescription } else Modifier
    Box(modifier.size(size).then(sem), contentAlignment = Alignment.Center) {
        // bayangan lantai
        Box(
            Modifier.matchParentSize().drawBehind {
                val w = this.size.width
                val h = this.size.height
                drawOval(
                    Brush.radialGradient(listOf(shadow.copy(alpha = 0.35f), Color.Transparent), Offset(w / 2f, h * 0.96f), w * 0.4f),
                    topLeft = Offset(w * 0.15f, h * 0.9f),
                    size = Size(w * 0.7f, h * 0.12f),
                )
            },
        )
        Box(
            Modifier
                .matchParentSize()
                .then(if (floating) Modifier.floatIdle(amplitude = 5.dp) else Modifier)
                .drawWithCache {
                    val r = this.size.minDimension * 0.42f
                    val c = Offset(this.size.width / 2f, this.size.height * 0.46f)
                    val body = Brush.radialGradient(
                        0f to light, 0.55f to mid, 1f to deep,
                        center = Offset(c.x - r * 0.35f, c.y - r * 0.4f), radius = r * 1.6f,
                    )
                    val rim = Brush.radialGradient(
                        0.75f to Color.Transparent, 1f to Color.White.copy(alpha = if (dark) 0.10f else 0.25f),
                        center = c, radius = r,
                    )
                    onDrawBehind {
                        drawCircle(body, r, c)
                        // pita "lintang" yang berputar pelan → kesan rotasi bola
                        val ang = t.value * 360f
                        rotate(ang, c) {
                            drawCircle(
                                Brush.sweepGradient(
                                    listOf(Color.Transparent, Color.White.copy(alpha = 0.10f), Color.Transparent, Color.Black.copy(alpha = 0.08f), Color.Transparent),
                                    c,
                                ),
                                r, c,
                            )
                        }
                        drawCircle(rim, r, c)
                        // specular mengorbit kecil
                        val sa = t.value * 2f * PI.toFloat()
                        val sp = Offset(c.x - r * 0.38f + cos(sa) * r * 0.06f, c.y - r * 0.42f + sin(sa) * r * 0.05f)
                        drawCircle(
                            Brush.radialGradient(listOf(Color.White.copy(alpha = 0.85f), Color.White.copy(alpha = 0f)), sp, r * 0.32f),
                            r * 0.32f, sp,
                        )
                    }
                },
            contentAlignment = Alignment.Center,
        ) {
            if (content != null) {
                Box(
                    Modifier.graphicsLayer {
                        rotationY = sin(t.value * 2f * PI.toFloat()) * 8f
                        cameraDistance = TG_CAMERA * density
                    },
                    contentAlignment = Alignment.Center,
                    content = content,
                )
            }
        }
    }
}

/**
 * Permukaan kaca: latar semi transparan + border highlight gradien. Jika [backdrop] diberikan,
 * backdrop digambar di belakang dan di-blur (RenderEffect, API 31+); di bawah API 31 latar dibuat
 * lebih pekat sebagai fallback agar teks tetap kontras.
 */
@Composable
fun TgGlassSurface(
    modifier: Modifier = Modifier,
    shape: Shape = RoundedCornerShape(TgRadius.r6),
    blurRadius: Dp = 24.dp,
    backdrop: (@Composable BoxScope.() -> Unit)? = null,
    content: @Composable BoxScope.() -> Unit,
) {
    val c = TgTheme.colors
    val canBlur = Build.VERSION.SDK_INT >= Build.VERSION_CODES.S
    val fillAlpha = when {
        backdrop != null && canBlur -> if (c.isDark) 0.45f else 0.55f
        else -> if (c.isDark) 0.72f else 0.78f
    }
    val edge = Brush.linearGradient(
        listOf(Color.White.copy(alpha = if (c.isDark) 0.22f else 0.75f), Color.White.copy(alpha = if (c.isDark) 0.04f else 0.15f)),
    )
    Box(modifier.clip(shape)) {
        if (backdrop != null) {
            Box(Modifier.matchParentSize().then(if (canBlur) Modifier.blur(blurRadius) else Modifier), content = backdrop)
        }
        Box(
            Modifier
                .matchParentSize()
                .background(c.background.copy(alpha = fillAlpha), shape)
                .border(1.dp, edge, shape),
        )
        Box(content = content)
    }
}

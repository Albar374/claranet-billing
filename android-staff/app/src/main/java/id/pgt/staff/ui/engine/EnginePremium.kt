package id.pgt.staff.ui.engine

import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.tween
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.KeyboardArrowRight
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawWithCache
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Shape
import androidx.compose.ui.graphics.lerp
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.boundsInWindow
import androidx.compose.ui.layout.onGloballyPositioned
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.motion.LocalTgMotionEnabled
import id.pgt.staff.ui.ds.motion.TgEasing
import id.pgt.staff.ui.ds.motion.pressDepth
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.animateFloat
import androidx.compose.runtime.State
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.graphics.RectangleShape
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.compose.currentStateAsState
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.animatedStateColor
import id.pgt.staff.ui.ds.rememberSource
import id.pgt.staff.ui.ds.rememberTgInteraction
import id.pgt.staff.ui.ds.tgClickable
import id.pgt.staff.ui.ds.tgFocusRing
import java.text.NumberFormat
import java.util.Locale
import kotlin.math.abs
import kotlin.math.roundToLong

/*
 * Bagian "premium" mesin modul: avatar bergradien, baris daftar, hero, angka bergulir, pemicu animasi saat terlihat.
 * Gate gerak = modul motion bersama (`LocalTgMotionEnabled`, mengikuti "Hapus animasi" sistem).
 */

/** Kurva masuk tenang tanpa overshoot (token motion `TgEasing.Emphasized`). */
internal val EngineEaseEnter = TgEasing.Emphasized

/** false bila sistem mematikan animasi → parallax/3D/loop mati, angka & grafik langsung final. */
@Composable
internal fun rememberEngineMotion(): Boolean = LocalTgMotionEnabled.current

/** Panggil [onVisible] sekali saat elemen pertama kali terlihat di jendela (bukan terpotong scroll). */
internal fun Modifier.onFirstVisible(done: Boolean, onVisible: () -> Unit): Modifier =
    if (done) this else onGloballyPositioned { if (it.boundsInWindow().height > 0f) onVisible() }

/**
 * Progres 0→1 yang berjalan sekali saat kanvas pertama kali terlihat. Kembalian `progress` dibaca di dalam
 * lambda gambar (Canvas/graphicsLayer) → tanpa recomposition per frame. Reduce motion → langsung 1.
 */
internal class Reveal(val progress: Animatable<Float, *>, val modifier: Modifier)

@Composable
internal fun rememberReveal(durationMs: Int = 900, delayMs: Int = 0): Reveal {
    val motion = rememberEngineMotion()
    val anim = remember { Animatable(if (motion) 0f else 1f) }
    var visible by remember { mutableStateOf(!motion) }
    LaunchedEffect(visible) {
        if (visible && anim.value < 1f) anim.animateTo(1f, tween(durationMs, delayMs, EngineEaseEnter))
    }
    return Reveal(anim, Modifier.onFirstVisible(visible) { visible = true })
}

private val AvatarTints = listOf(TgTint.Blue, TgTint.Green, TgTint.Orange, TgTint.Purple, TgTint.Teal, TgTint.Pink)

/** Tint stabil dari teks (judul baris) — avatar berwarna tanpa bergantung data warna server. */
internal fun hashTint(key: String): TgTint = AvatarTints[abs(key.hashCode() % AvatarTints.size)]

internal fun initialsOf(name: String): String =
    name.trim().split(Regex("\\s+")).filter { it.firstOrNull()?.isLetterOrDigit() == true }.take(2)
        .mapNotNull { it.firstOrNull()?.uppercaseChar() }.joinToString("")

/**
 * Avatar bergradien: isi linear $9 → campuran $9/$11 (diagonal), kilau lembut di atas, inisial (atau ikon) warna
 * kontras `solid.color`. Brush dibuat sekali per ukuran (`drawWithCache`) → murah di daftar panjang.
 */
@Composable
internal fun GradientAvatar(
    name: String?,
    tint: TgTint,
    modifier: Modifier = Modifier,
    size: Dp = 44.dp,
    icon: ImageVector? = null,
    shape: Shape = CircleShape,
) {
    val set = TgTheme.colors.tint(tint)
    val top = set.c(9)
    val bottom = lerp(set.c(9), set.c(11), 0.55f)
    val fg = set.solid.color
    val initials = remember(name) { name?.let(::initialsOf).orEmpty() }
    Box(
        modifier.size(size).clip(shape).drawWithCache {
            val fill = Brush.linearGradient(listOf(top, bottom), Offset.Zero, Offset(this.size.width, this.size.height))
            val gloss = Brush.verticalGradient(0f to Color.White.copy(alpha = 0.22f), 0.55f to Color.Transparent)
            onDrawBehind {
                drawRect(fill)
                drawRect(gloss)
            }
        },
        contentAlignment = Alignment.Center,
    ) {
        if (icon != null || initials.isEmpty()) {
            Icon(icon ?: Icons.Outlined.Description, contentDescription = null, tint = fg, modifier = Modifier.size(size * 0.48f))
        } else {
            Text(
                initials, color = fg,
                style = TgTheme.type.heading(if (size >= 56.dp) 6 else if (size >= 44.dp) 4 else 3),
            )
        }
    }
}

/**
 * Baris daftar premium (pengganti TgListItem di daftar modul): judul semibold, subjudul muted, area kanan bebas.
 * Latar transparan (mengikuti [groupItem]), warna tekan/hover DS, cincin fokus, ≥ 64dp.
 */
@Composable
internal fun EngineRow(
    title: String,
    subtitle: String?,
    leading: @Composable () -> Unit,
    trailing: (@Composable () -> Unit)?,
    chevron: Boolean,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
) {
    val c = TgTheme.colors
    val th = c.neutral.base
    val source = rememberSource()
    val state = rememberTgInteraction(source)
    val bg by animatedStateColor(Color.Transparent, th.backgroundHover, th.backgroundPress, th.backgroundFocus, state)
    Row(
        modifier.fillMaxWidth()
            // "Step & press" tanpa bayangan (baris di dalam grup bersudut): skala .985 + turun 1,5dp.
            .pressDepth(source, RectangleShape, restElevation = 0.dp, pressedElevation = 0.dp, pressedScale = 0.985f)
            .background(bg)
            .tgFocusRing(state.focused, androidx.compose.foundation.shape.RoundedCornerShape(0.dp), th.outlineColor)
            .tgClickable(source, true, Role.Button, onClick = onClick)
            .heightIn(min = 68.dp)
            .padding(horizontal = TgSpace.s3_5, vertical = TgSpace.s3),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        leading()
        Spacer(Modifier.width(TgSpace.s3))
        Column(Modifier.weight(1f)) {
            Text(
                title, style = TgTheme.type.body(4).copy(fontWeight = FontWeight.SemiBold), color = c.color,
                maxLines = 2, overflow = TextOverflow.Ellipsis,
            )
            if (!subtitle.isNullOrBlank()) Text(
                subtitle, style = TgTheme.type.body(3), color = c.colorMuted,
                maxLines = 2, overflow = TextOverflow.Ellipsis, modifier = Modifier.padding(top = 2.dp),
            )
        }
        if (trailing != null) {
            Spacer(Modifier.width(TgSpace.s2))
            trailing()
        }
        if (chevron) Icon(
            Icons.AutoMirrored.Outlined.KeyboardArrowRight, contentDescription = null, tint = c.colorMuted,
            modifier = Modifier.padding(start = TgSpace.s1_5).size(20.dp),
        )
    }
}

// ── Angka bergulir ────────────────────────────────────────────────────────────

private val IdLocale = Locale.forLanguageTag("id-ID")
private val NumberRun = Regex("-?\\d[\\d.,]*")

/** Teks tampil yang memuat tepat satu angka (format id-ID) → (prefix, nilai, desimal, sufiks); selain itu null. */
internal class CountText(val prefix: String, val value: Double, val decimals: Int, val suffix: String, val grouped: Boolean) {
    fun format(v: Double): String {
        val nf = NumberFormat.getNumberInstance(IdLocale).apply {
            minimumFractionDigits = decimals; maximumFractionDigits = decimals; isGroupingUsed = grouped
        }
        val n = if (decimals == 0) nf.format(v.roundToLong()) else nf.format(v)
        return prefix + n + suffix
    }

    companion object {
        fun parse(text: String): CountText? {
            val runs = NumberRun.findAll(text).toList()
            if (runs.size != 1) return null
            val m = runs[0]
            var raw = m.value.trimEnd('.', ',')
            // id-ID: titik = ribuan, koma = desimal. "1.250.000" / "98,5" / "12".
            val commaIdx = raw.lastIndexOf(',')
            val decimals = if (commaIdx >= 0) raw.length - commaIdx - 1 else 0
            val grouped = raw.contains('.')
            // "1.5" (gaya en) → anggap desimal bila hanya satu titik dan ≠ 3 digit setelahnya.
            val dot = raw.indexOf('.')
            val enDecimal = commaIdx < 0 && dot >= 0 && raw.count { it == '.' } == 1 && raw.length - dot - 1 != 3
            if (enDecimal) return null
            raw = raw.replace(".", "").replace(',', '.')
            val v = raw.toDoubleOrNull() ?: return null
            if (decimals > 3) return null
            val end = m.range.first + m.value.trimEnd('.', ',').length
            return CountText(text.substring(0, m.range.first), v, decimals, text.substring(end), grouped)
        }
    }
}

/**
 * Angka yang bergulir dari 0 ke nilainya sekali saat pertama terlihat (900ms, ease-out); format/prefix/sufiks
 * dari teks server dipertahankan. Teks tanpa satu angka jelas, atau reduce motion → tampil apa adanya.
 * TalkBack selalu membaca nilai akhir.
 */
@Composable
internal fun RollingNumber(
    text: String,
    style: androidx.compose.ui.text.TextStyle,
    color: Color,
    modifier: Modifier = Modifier,
) {
    val parsed = remember(text) { CountText.parse(text) }
    val reveal = rememberReveal(durationMs = 900)
    val p = reveal.progress.value
    val shown = if (parsed == null || p >= 1f) text else parsed.format(parsed.value * p)
    Text(
        shown, style = style, color = color, maxLines = 1, overflow = TextOverflow.Ellipsis,
        modifier = modifier.then(reveal.modifier).clearAndSetSemantics { contentDescription = text },
    )
}

/**
 * Titik "live" untuk halaman monitor (`refresh` > 0): inti hijau + cincin berdenyut. Satu-satunya loop di layar;
 * berhenti saat layar tidak RESUMED atau reduce motion (cincin statis).
 */
@Composable
internal fun LiveDot(modifier: Modifier = Modifier) {
    val green = TgTheme.colors.tint(TgTint.Green).c(9)
    val motion = rememberEngineMotion()
    val lifecycle = LocalLifecycleOwner.current.lifecycle
    val stateNow by lifecycle.currentStateAsState()
    val running = motion && stateNow.isAtLeast(Lifecycle.State.RESUMED)
    val pulse: State<Float>? = if (running) {
        rememberInfiniteTransition(label = "live").animateFloat(
            0f, 1f, infiniteRepeatable(tween(1600, easing = LinearEasing), RepeatMode.Restart), label = "livePulse",
        )
    } else null
    Box(
        modifier.size(18.dp).drawBehind {
            val r = size.minDimension / 2f
            val p = pulse?.value ?: 0.35f
            drawCircle(green.copy(alpha = (1f - p) * 0.45f), radius = r * (0.45f + 0.55f * p))
            drawCircle(green, radius = r * 0.4f)
        },
    )
}

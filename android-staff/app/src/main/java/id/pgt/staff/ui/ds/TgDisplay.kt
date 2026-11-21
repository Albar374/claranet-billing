package id.pgt.staff.ui.ds

import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Check
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.Inbox
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.material3.minimumInteractiveComponentSize
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawWithCache
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.semantics.ProgressBarRangeInfo
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.progressBarRangeInfo
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import id.pgt.staff.ui.ds.motion.LocalTgMotionEnabled

// ── Spinner ─────────────────────────────────────────────────────────────────

/** `<Spinner>` (ActivityIndicator): busur berputar. Default warna `$color`. */
@Composable
fun TgSpinner(
    modifier: Modifier = Modifier,
    large: Boolean = false,
    color: Color = Color.Unspecified,
    strokeWidth: Dp = if (large) 3.dp else 2.5.dp,
) {
    val c = if (color == Color.Unspecified) TgTheme.colors.color(9) else color
    val t = rememberInfiniteTransition(label = "spin")
    val angle by t.animateFloat(0f, 360f, infiniteRepeatable(tween(800, easing = LinearEasing)), label = "a")
    Canvas(
        modifier.size(if (large) 36.dp else 20.dp)
            .semantics { contentDescription = "Memuat" }
            .graphicsLayer { rotationZ = angle },
    ) {
        val sw = strokeWidth.toPx()
        drawArc(c.copy(alpha = 0.18f), 0f, 360f, false, style = Stroke(sw))
        drawArc(c, -90f, 100f, false, style = Stroke(sw, cap = StrokeCap.Round))
    }
}

// ── Progress ────────────────────────────────────────────────────────────────

/**
 * `<Progress value>`: track bulat `background` tema Progress (surface1) + indikator.
 * [value] 0…1; null = indeterminate.
 */
@Composable
fun TgProgress(
    value: Float?,
    modifier: Modifier = Modifier,
    theme: TgTint = TgTint.Neutral,
    height: Dp = 8.dp,
) {
    val c = TgTheme.colors
    val set = c.tint(theme)
    val track = set.surface1.background
    val fill = if (theme == TgTint.Neutral) c.color(12) else set.c(9)
    Box(
        modifier.fillMaxWidth().height(height).clip(TgShapes.pill).background(track)
            .semantics {
                progressBarRangeInfo = if (value == null) ProgressBarRangeInfo.Indeterminate
                else ProgressBarRangeInfo(value.coerceIn(0f, 1f), 0f..1f)
            },
    ) {
        if (value != null) {
            val v by animateFloatAsState(value.coerceIn(0f, 1f), tween(TgMotion.MEDIUM), label = "p")
            Box(Modifier.fillMaxHeight().fillMaxWidth(v).clip(TgShapes.pill).background(fill))
        } else {
            val t = rememberInfiniteTransition(label = "ind")
            val x by t.animateFloat(-0.4f, 1f, infiniteRepeatable(tween(1100, easing = LinearEasing)), label = "x")
            Canvas(Modifier.fillMaxWidth().fillMaxHeight()) {
                val w = size.width * 0.4f
                drawRoundRect(fill, topLeft = androidx.compose.ui.geometry.Offset(x * size.width, 0f),
                    size = androidx.compose.ui.geometry.Size(w, size.height),
                    cornerRadius = androidx.compose.ui.geometry.CornerRadius(size.height / 2))
            }
        }
    }
}

// ── Skeleton ────────────────────────────────────────────────────────────────

/**
 * Placeholder muat premium: blok `$color3` dengan kilau (shimmer) diagonal yang menyapu
 * pelan (1.4 s, linear). Posisi kilau dibaca di fase draw (drawWithCache) sehingga tidak ada
 * recomposition/relayout per frame. [shimmer] = false: blok diam (mis. reduce motion).
 */
@Composable
fun TgSkeleton(
    modifier: Modifier = Modifier,
    height: Dp = 16.dp,
    shape: androidx.compose.ui.graphics.Shape = TgShapes.r4,
    shimmer: Boolean = true,
) {
    val shimmer = shimmer && LocalTgMotionEnabled.current
    val c = TgTheme.colors
    val base = c.color(3)
    val shine = if (c.isDark) Color.White.copy(alpha = 0.06f) else Color.White.copy(alpha = 0.75f)
    val progress = if (shimmer) {
        val t = rememberInfiniteTransition(label = "skeleton")
        t.animateFloat(0f, 1f, infiniteRepeatable(tween(1400, easing = LinearEasing), RepeatMode.Restart), label = "shimmer")
    } else null
    Box(
        modifier.height(height).clip(shape).background(base)
            .drawWithCache {
                val w = size.width
                val band = maxOf(w * 0.6f, 120f)
                onDrawBehind {
                    val p = progress?.value ?: return@onDrawBehind
                    val x = -band + (w + 2 * band) * p
                    drawRect(
                        Brush.linearGradient(
                            0f to Color.Transparent, 0.5f to shine, 1f to Color.Transparent,
                            start = androidx.compose.ui.geometry.Offset(x - band / 2, 0f),
                            end = androidx.compose.ui.geometry.Offset(x + band / 2, size.height),
                        ),
                    )
                }
            },
    )
}

// ── Separator ───────────────────────────────────────────────────────────────

/** `<Separator>`: garis 1dp warna `background-focus`. */
@Composable
fun TgSeparator(modifier: Modifier = Modifier, vertical: Boolean = false, color: Color = TgTheme.colors.separator) {
    if (vertical) Box(modifier.fillMaxHeight().width(1.dp).background(color))
    else Box(modifier.fillMaxWidth().height(1.dp).background(color))
}

// ── Avatar ──────────────────────────────────────────────────────────────────

/** `<Avatar circular>` dengan fallback inisial (gambar dimuat di luar DS bila perlu lewat [image]). */
@Composable
fun TgAvatar(
    name: String,
    modifier: Modifier = Modifier,
    size: Dp = 40.dp,
    theme: TgTint = TgTint.Blue,
    image: (@Composable () -> Unit)? = null,
) {
    val set = TgTheme.colors.tint(theme)
    val initials = remember(name) {
        name.trim().split(Regex("\\s+")).take(2).mapNotNull { it.firstOrNull()?.uppercaseChar() }.joinToString("")
    }
    Box(
        modifier.size(size).clip(CircleShape).background(set.surface2.background)
            .semantics { contentDescription = name },
        contentAlignment = Alignment.Center,
    ) {
        if (image != null) image()
        else Text(
            initials.ifEmpty { "?" },
            color = set.surface2.color,
            style = TgTheme.type.heading(if (size >= 56.dp) 6 else 3),
        )
    }
}

// ── Badge & Chip ────────────────────────────────────────────────────────────

/** Badge pil kecil: latar & teks tema warna level surface1 (kontras ≥4.5:1). */
@Composable
fun TgBadge(
    text: String,
    modifier: Modifier = Modifier,
    theme: TgTint = TgTint.Gray,
    icon: ImageVector? = null,
    solid: Boolean = false,
) {
    val set = TgTheme.colors.tint(theme)
    val th = if (solid) set.solid else set.surface1
    // Premium: pil 22dp, garis rambut tint (non-solid) / sorotan atas (solid), angka tabular.
    Row(
        modifier.heightIn(min = 22.dp).clip(TgShapes.pill).background(th.background)
            .then(
                if (solid) Modifier.tgTopHighlight(TgShapes.pill, Color.White.copy(alpha = 0.25f))
                else Modifier.border(1.dp, set.c(5).copy(alpha = 0.55f), TgShapes.pill)
            )
            .padding(horizontal = TgSpace.s2_5, vertical = 2.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(TgSpace.s1_5),
    ) {
        if (icon != null) Icon(icon, contentDescription = null, tint = th.color, modifier = Modifier.size(14.dp))
        Text(text, color = th.color, style = TgTheme.type.body(1).copy(fontWeight = FontWeight.SemiBold, fontFeatureSettings = "tnum"), maxLines = 1)
    }
}

/**
 * Chip pilihan/filter (gaya ToggleGroup item Tamagui): border tema, terpilih = tema
 * warna level surface2 + ikon centang. [onRemove] menampilkan tombol hapus.
 */
@Composable
fun TgChip(
    text: String,
    modifier: Modifier = Modifier,
    selected: Boolean = false,
    onClick: (() -> Unit)? = null,
    theme: TgTint = TgTint.Blue,
    icon: ImageVector? = null,
    onRemove: (() -> Unit)? = null,
    enabled: Boolean = true,
) {
    val c = TgTheme.colors
    val th = if (selected) c.tint(theme).surface1 else c.neutral.base
    val source = remember { MutableInteractionSource() }
    val state = rememberTgInteraction(source)
    val rest = if (selected) th.background else c.surfaceRaised
    val bg by animatedStateColor(rest, th.backgroundHover, th.backgroundPress, th.backgroundFocus, state)
    val shape = TgShapes.pill
    Row(
        modifier
            .minimumInteractiveComponentSize()
            .tgPressDepth(state.pressed, 0.96f, 0.dp)
            .let { if (!enabled) it.graphicsLayer { alpha = 0.45f } else it }
            .clip(shape).background(bg).border(1.dp, if (selected) c.tint(theme).c(7) else c.hairline, shape)
            .tgFocusRing(state.focused, shape, th.outlineColor)
            .let {
                if (onClick != null) it.tgClickable(source, enabled, Role.Checkbox, onClick = onClick)
                    .semantics { this.selected = selected } else it
            }
            .heightIn(min = TgSize.s2 + 4.dp)
            .padding(start = TgSpace.s3, end = if (onRemove != null) TgSpace.s1_5 else TgSpace.s3),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(TgSpace.s1_5),
    ) {
        val leading = if (selected) Icons.Outlined.Check else icon
        if (leading != null) Icon(leading, contentDescription = null, tint = th.color, modifier = Modifier.size(16.dp))
        Text(text, color = th.color, style = TgTheme.type.body(3).copy(fontWeight = FontWeight.Medium), maxLines = 1, overflow = TextOverflow.Ellipsis)
        if (onRemove != null) {
            Box(
                Modifier.size(28.dp).clip(CircleShape)
                    .tgClickable(remember { MutableInteractionSource() }, enabled, Role.Button, "Hapus $text", onRemove)
                    .semantics { contentDescription = "Hapus $text" },
                contentAlignment = Alignment.Center,
            ) { Icon(Icons.Outlined.Close, contentDescription = null, tint = th.color, modifier = Modifier.size(14.dp)) }
        }
    }
}

// ── Empty state & section header ───────────────────────────────────────────

/**
 * Pesan kosong/gagal terpusat premium: "ilustrasi" ikon berupa lingkaran gradien lembut
 * (color2 ke color5 tema; Neutral = biru brand lembut) dengan halo cincin konsentris + sorotan
 * atas; judul H5, isi muted, aksi. Tidak beranimasi (aman di daftar panjang).
 */
@Composable
fun TgEmptyState(
    title: String,
    modifier: Modifier = Modifier,
    body: String? = null,
    icon: ImageVector = Icons.Outlined.Inbox,
    theme: TgTint = TgTint.Neutral,
    action: (@Composable () -> Unit)? = null,
) {
    val c = TgTheme.colors
    val set = c.tint(theme)
    Column(
        modifier.fillMaxWidth().padding(horizontal = TgSpace.s6, vertical = TgSpace.s8),
        horizontalAlignment = Alignment.CenterHorizontally,
    ) {
        val art = if (theme == TgTint.Neutral) c.tint(TgTint.Blue) else set
        Box(Modifier.size(112.dp), contentAlignment = Alignment.Center) {
            Canvas(Modifier.matchParentSize()) {
                val r = size.minDimension / 2
                drawCircle(art.c(3).copy(alpha = 0.45f), r)
                drawCircle(art.c(4).copy(alpha = 0.5f), r * 0.78f)
                drawCircle(art.c(6).copy(alpha = 0.6f), r * 0.78f, style = Stroke(1.dp.toPx()))
            }
            Box(
                Modifier.size(64.dp).clip(CircleShape)
                    .background(Brush.linearGradient(listOf(art.c(2), art.c(5))))
                    .tgTopHighlight(CircleShape, if (c.isDark) Color(0x24FFFFFF) else Color(0xCCFFFFFF)),
                contentAlignment = Alignment.Center,
            ) {
                Icon(icon, contentDescription = null, tint = art.surface1.color, modifier = Modifier.size(28.dp))
            }
        }
        Spacer(Modifier.height(TgSpace.s4))
        Text(title, style = TgTheme.type.h5, color = c.color, textAlign = TextAlign.Center)
        if (!body.isNullOrBlank()) {
            Spacer(Modifier.height(TgSpace.s2))
            Text(body, style = TgTheme.type.body(4), color = c.colorMuted, textAlign = TextAlign.Center)
        }
        if (action != null) { Spacer(Modifier.height(TgSpace.s5)); action() }
    }
}

/** Judul seksi (gaya `ListItem` header / H6) dengan slot aksi kanan. */
@Composable
fun TgSectionHeader(
    title: String,
    modifier: Modifier = Modifier,
    subtitle: String? = null,
    uppercase: Boolean = false,
    action: (@Composable RowScope.() -> Unit)? = null,
) {
    val c = TgTheme.colors
    Row(modifier.fillMaxWidth().heightIn(min = 40.dp), verticalAlignment = Alignment.CenterVertically) {
        Column(Modifier.weight(1f)) {
            if (uppercase) {
                Text(title.uppercase(), style = TgTheme.type.label(1), color = c.colorMuted)
            } else {
                Text(title, style = TgTheme.type.h6, color = c.color)
            }
            if (subtitle != null) Text(subtitle, style = TgTheme.type.body(2), color = c.colorMuted)
        }
        action?.invoke(this)
    }
}

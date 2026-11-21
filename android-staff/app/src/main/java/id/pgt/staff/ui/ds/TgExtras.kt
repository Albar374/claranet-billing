package id.pgt.staff.ui.ds

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.MutableTransitionState
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.tween
import androidx.compose.animation.expandVertically
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.scaleIn
import androidx.compose.animation.scaleOut
import androidx.compose.animation.shrinkVertically
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.gestures.detectHorizontalDragGestures
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.KeyboardArrowDown
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.LocalContentColor
import androidx.compose.material3.Text
import androidx.compose.material3.TooltipBox
import androidx.compose.material3.TooltipDefaults
import androidx.compose.material3.rememberTooltipState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.focus.onFocusChanged
import androidx.compose.foundation.focusable
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.layout.onSizeChanged
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.semantics.ProgressBarRangeInfo
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.disabled
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.progressBarRangeInfo
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.setProgress
import androidx.compose.ui.semantics.stateDescription
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.IntOffset
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Popup
import androidx.compose.ui.window.PopupProperties
import kotlin.math.roundToInt

// ── Accordion ───────────────────────────────────────────────────────────────

/** Isi [TgAccordion]: satu `item` per bagian yang bisa dibuka-tutup. */
class TgAccordionScope internal constructor() {
    internal val items = mutableListOf<Pair<String, @Composable ColumnScope.() -> Unit>>()
    fun item(title: String, content: @Composable ColumnScope.() -> Unit) { items += title to content }
}

/**
 * `<Accordion>` Tamagui: grup bersudut ber-border; trigger padding $4 dengan latar
 * `background` (hover/press/focus) + chevron berputar; konten padding $4 dibuka beranimasi.
 * [multiple] = boleh lebih dari satu bagian terbuka.
 */
@Composable
fun TgAccordion(
    modifier: Modifier = Modifier,
    multiple: Boolean = false,
    initiallyOpen: Set<Int> = emptySet(),
    content: TgAccordionScope.() -> Unit,
) {
    val c = TgTheme.colors
    val scope = TgAccordionScope().apply(content)
    var open by remember { mutableStateOf(initiallyOpen) }
    val shape = RoundedCornerShape(TgRadius.r5)
    Column(modifier.fillMaxWidth().clip(shape).background(c.background, shape).border(1.dp, c.borderColor, shape)) {
        scope.items.forEachIndexed { i, (title, body) ->
            if (i > 0) TgSeparator()
            val isOpen = i in open
            val source = rememberSource()
            val state = rememberTgInteraction(source)
            val bg by animatedStateColor(c.background, c.backgroundHover, c.backgroundPress, c.backgroundFocus, state)
            val rot by animateFloatAsState(if (isOpen) 180f else 0f, tween(TgMotion.MEDIUM), label = "chev")
            Row(
                Modifier.fillMaxWidth().background(bg)
                    .tgClickable(source, true, Role.Button) {
                        open = when {
                            isOpen -> open - i
                            multiple -> open + i
                            else -> setOf(i)
                        }
                    }
                    .semantics { heading(); stateDescription = if (isOpen) "Terbuka" else "Tertutup" }
                    .heightIn(min = TgSize.touch)
                    .padding(horizontal = TgSpace.s4, vertical = TgSpace.s3),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Text(title, style = TgTheme.type.body(4).copy(fontWeight = FontWeight.Medium), color = c.color, modifier = Modifier.weight(1f))
                Icon(Icons.Outlined.KeyboardArrowDown, null, tint = c.colorMuted, modifier = Modifier.size(20.dp).rotate(rot))
            }
            AnimatedVisibility(isOpen, enter = expandVertically(tween(TgMotion.MEDIUM)) + fadeIn(), exit = shrinkVertically(tween(TgMotion.QUICK)) + fadeOut()) {
                CompositionLocalProvider(LocalContentColor provides c.color) {
                    Column(Modifier.fillMaxWidth().padding(start = TgSpace.s4, end = TgSpace.s4, bottom = TgSpace.s4), content = body)
                }
            }
        }
    }
}

// ── Popover ─────────────────────────────────────────────────────────────────

/**
 * `<Popover>` Tamagui: panel `background` + border, radius $4, padding $4, bayangan lg,
 * muncul di bawah [anchor] (skala 0.95→1 + fade). Tutup dengan ketuk di luar / back.
 */
@Composable
fun TgPopover(
    expanded: Boolean,
    onDismiss: () -> Unit,
    modifier: Modifier = Modifier,
    anchor: @Composable () -> Unit,
    content: @Composable ColumnScope.() -> Unit,
) {
    val c = TgTheme.colors
    var anchorH by remember { mutableIntStateOf(0) }
    val gap = with(LocalDensity.current) { TgSpace.s2.roundToPx() }
    val visible = remember { MutableTransitionState(false) }
    visible.targetState = expanded
    Box(modifier) {
        Box(Modifier.onSizeChanged { anchorH = it.height }) { anchor() }
        if (visible.currentState || visible.targetState) {
            Popup(
                alignment = Alignment.TopStart,
                offset = IntOffset(0, anchorH + gap),
                onDismissRequest = onDismiss,
                properties = PopupProperties(focusable = true),
            ) {
                val shape = RoundedCornerShape(TgRadius.r4)
                AnimatedVisibility(visible, enter = fadeIn(tween(TgMotion.QUICK)) + scaleIn(initialScale = 0.95f), exit = fadeOut(tween(TgMotion.QUICK)) + scaleOut(targetScale = 0.95f)) {
                    Column(
                        Modifier.padding(TgSpace.s2).widthIn(min = 160.dp, max = 320.dp)
                            .tgShadow(TgTheme.shadow.lg, shape)
                            .clip(shape).background(c.background, shape).border(1.dp, c.borderColor, shape)
                            .padding(TgSpace.s4),
                    ) {
                        CompositionLocalProvider(LocalContentColor provides c.color) { content() }
                    }
                }
            }
        }
    }
}

// ── Slider ──────────────────────────────────────────────────────────────────

/**
 * `<Slider>` Tamagui: track 6dp pil `background-press`, bagian aktif `$color`
 * (atau warna tema), thumb 20dp ber-border 2dp. Ketuk/seret; TalkBack bisa mengatur nilai.
 * [steps] = jumlah titik antara (0 = kontinu).
 */
@Composable
fun TgSlider(
    value: Float,
    onValueChange: (Float) -> Unit,
    modifier: Modifier = Modifier,
    valueRange: ClosedFloatingPointRange<Float> = 0f..1f,
    steps: Int = 0,
    enabled: Boolean = true,
    theme: TgTint = TgTint.Neutral,
    contentDescription: String? = null,
    onValueChangeFinished: (() -> Unit)? = null,
) {
    val c = TgTheme.colors
    val set = c.tint(theme)
    val active = when (theme) {
        TgTint.Neutral -> c.color
        TgTint.Accent -> set.base.background
        else -> set.solid.background
    }
    val onChange by rememberUpdatedState(onValueChange)
    val span = valueRange.endInclusive - valueRange.start
    fun snap(v: Float): Float {
        val cl = v.coerceIn(valueRange.start, valueRange.endInclusive)
        if (steps <= 0 || span == 0f) return cl
        val step = span / (steps + 1)
        return valueRange.start + ((cl - valueRange.start) / step).roundToInt() * step
    }
    val fraction = if (span == 0f) 0f else ((value - valueRange.start) / span).coerceIn(0f, 1f)
    val thumb = 20.dp
    var focused by remember { mutableStateOf(false) }
    val source = rememberSource()
    val state = rememberTgInteraction(source)
    BoxWithConstraints(
        modifier.fillMaxWidth().heightIn(min = TgSize.touch)
            .alpha(if (enabled) 1f else 0.45f)
            .semantics {
                if (contentDescription != null) this.contentDescription = contentDescription
                progressBarRangeInfo = ProgressBarRangeInfo(value, valueRange, steps)
                if (!enabled) disabled()
                else setProgress { t -> onChange(snap(t)); onValueChangeFinished?.invoke(); true }
            }
            .onFocusChanged { focused = it.isFocused }
            .focusable(enabled, source)
            .let { m ->
                if (!enabled) m else m
                    .pointerInput(valueRange, steps) {
                        detectTapGestures { o ->
                            val w = size.width.toFloat()
                            onChange(snap(valueRange.start + (o.x / w).coerceIn(0f, 1f) * span)); onValueChangeFinished?.invoke()
                        }
                    }
                    .pointerInput(valueRange, steps) {
                        detectHorizontalDragGestures(
                            onDragEnd = { onValueChangeFinished?.invoke() },
                        ) { change, _ ->
                            val w = size.width.toFloat()
                            onChange(snap(valueRange.start + (change.position.x / w).coerceIn(0f, 1f) * span))
                        }
                    }
            },
        contentAlignment = Alignment.CenterStart,
    ) {
        val trackW = maxWidth
        Box(Modifier.fillMaxWidth().height(6.dp).clip(TgShapes.pill).background(c.backgroundPress))
        Box(Modifier.fillMaxWidth(fraction).height(6.dp).clip(TgShapes.pill).background(active))
        val x = (trackW - thumb) * fraction
        Box(
            Modifier.offset { IntOffset(x.roundToPx(), 0) }.size(thumb)
                .tgPressScale(state.pressed, 1.1f)
                .tgShadow(TgTheme.shadow.sm, CircleShape)
                .clip(CircleShape).background(c.background)
                .border(2.dp, if (focused) c.color(8) else c.borderColor, CircleShape)
                .tgFocusRing(focused, CircleShape, c.outlineColor),
        )
    }
}

// ── Tooltip ─────────────────────────────────────────────────────────────────

/**
 * `<Tooltip>` Tamagui (tema `Tooltip` = terbalik): gelembung gelap kecil radius $3,
 * teks $2 putih, muncul di atas [content] saat ditekan lama (mobile) / hover.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun TgTooltip(
    text: String,
    modifier: Modifier = Modifier,
    content: @Composable () -> Unit,
) {
    val inv = TgTheme.colors.tint(TgTint.Accent).base
    TooltipBox(
        positionProvider = TooltipDefaults.rememberPlainTooltipPositionProvider(TgSpace.s2),
        tooltip = {
            Box(
                Modifier.widthIn(max = 240.dp)
                    .tgShadow(TgTheme.shadow.md, RoundedCornerShape(TgRadius.r3))
                    .clip(RoundedCornerShape(TgRadius.r3)).background(inv.background)
                    .padding(horizontal = TgSpace.s2_5, vertical = TgSpace.s1_5),
            ) { Text(text, style = TgTheme.type.body(2).copy(fontWeight = FontWeight.Medium), color = inv.color) }
        },
        state = rememberTooltipState(),
        modifier = modifier,
        content = content,
    )
}

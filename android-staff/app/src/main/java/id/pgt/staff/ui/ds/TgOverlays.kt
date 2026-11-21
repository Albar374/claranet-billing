package id.pgt.staff.ui.ds

import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.spring
import androidx.compose.animation.core.tween
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Check
import androidx.compose.material.icons.outlined.KeyboardArrowDown
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.LocalContentColor
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.Text
import androidx.compose.material3.rememberModalBottomSheetState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.SideEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.paneTitle
import androidx.compose.ui.semantics.role
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.stateDescription
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import androidx.compose.ui.window.DialogWindowProvider
import androidx.compose.ui.platform.LocalView
import kotlinx.coroutines.launch

// ── Sheet ───────────────────────────────────────────────────────────────────

/** Titik henti sheet: [Fit] = setinggi isi (langsung terbuka penuh), [Half] = mulai setengah, bisa ditarik penuh. */
enum class TgSheetSnap { Fit, Half }

/**
 * `<Sheet modal>` Tamagui: overlay gelap, latar `background`, sudut atas radius $6 (16dp),
 * handle pil (`$color5`) di atas. Gestur seret, back, & IME memakai ModalBottomSheet.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun TgSheet(
    onDismiss: () -> Unit,
    modifier: Modifier = Modifier,
    title: String? = null,
    snap: TgSheetSnap = TgSheetSnap.Fit,
    content: @Composable ColumnScope.() -> Unit,
) {
    val c = TgTheme.colors
    val state = rememberModalBottomSheetState(skipPartiallyExpanded = snap == TgSheetSnap.Fit)
    ModalBottomSheet(
        onDismissRequest = onDismiss,
        modifier = modifier,
        sheetState = state,
        shape = TgShapes.sheetTop,
        containerColor = c.surfaceRaised,
        contentColor = c.color,
        tonalElevation = 0.dp,
        scrimColor = c.overlay,
        dragHandle = { TgSheetHandle() },
    ) {
        CompositionLocalProvider(LocalContentColor provides c.color) {
            Column(
                Modifier.fillMaxWidth().padding(horizontal = TgSpace.screenEdge).padding(bottom = TgSpace.s4)
                    .semantics { if (title != null) paneTitle = title },
            ) {
                if (title != null) {
                    Text(title, style = TgTheme.type.h6, color = c.color, modifier = Modifier.padding(bottom = TgSpace.s3))
                }
                content()
            }
        }
    }
}

/** Handle sheet premium: pil ramping 40×5dp `$color6` + sorotan tepi atas sheet. */
@Composable
fun TgSheetHandle() {
    val c = TgTheme.colors
    Box(
        Modifier.fillMaxWidth().tgTopHighlight(TgShapes.sheetTop, c.highlight)
            .padding(top = TgSpace.s2_5, bottom = TgSpace.s2_5),
        contentAlignment = Alignment.Center,
    ) {
        Box(Modifier.size(width = 40.dp, height = 5.dp).clip(TgShapes.pill).background(c.color(6)))
    }
}

// ── Dialog ──────────────────────────────────────────────────────────────────

/**
 * Dialog premium: panel terangkat radius 28dp + garis rambut + sorotan atas + bayangan
 * berlapis; scrim jendela lebih halus (dim 0.32 terang / 0.55 gelap); masuk dengan spring
 * (skala 0.92→1, naik 24dp, fade). Efek 3D tambahan dapat dipasang lewat [modifier].
 */
@Composable
fun TgDialog(
    onDismiss: () -> Unit,
    modifier: Modifier = Modifier,
    title: String? = null,
    description: String? = null,
    icon: ImageVector? = null,
    iconTheme: TgTint = TgTint.Neutral,
    dismissOnOutside: Boolean = true,
    actions: (@Composable () -> Unit)? = null,
    content: (@Composable ColumnScope.() -> Unit)? = null,
) {
    val c = TgTheme.colors
    val shape = TgShapes.panel
    val anim = remember { Animatable(0f) }
    LaunchedEffect(Unit) { anim.animateTo(1f, spring(dampingRatio = 0.82f, stiffness = 420f)) }
    Dialog(onDismissRequest = onDismiss, properties = DialogProperties(dismissOnClickOutside = dismissOnOutside)) {
        val dim = if (c.isDark) 0.55f else 0.32f
        (LocalView.current.parent as? DialogWindowProvider)?.window?.let { w -> SideEffect { w.setDimAmount(dim) } }
        Column(
            modifier
                .fillMaxWidth()
                .graphicsLayer {
                    val v = anim.value
                    val s = 0.92f + 0.08f * v
                    scaleX = s; scaleY = s
                    translationY = 24.dp.toPx() * (1f - v)
                    alpha = (v * 1.6f).coerceIn(0f, 1f)
                }
                .tgShadow(TgTheme.shadow.lg, shape)
                .clip(shape)
                .background(c.surfaceRaised, shape)
                .border(1.dp, c.hairline, shape)
                .tgTopHighlight(shape, c.highlight)
                .padding(TgSpace.s5)
                .semantics { if (title != null) paneTitle = title },
        ) {
            CompositionLocalProvider(LocalContentColor provides c.color) {
                if (icon != null) {
                    TgIconTile(icon, theme = if (iconTheme == TgTint.Neutral) TgTint.Gray else iconTheme, size = 48.dp, shape = RoundedCornerShape(16.dp))
                    Spacer(Modifier.height(TgSpace.s3_5))
                }
                if (title != null) Text(title, style = TgTheme.type.h5, color = c.color)
                if (!description.isNullOrBlank()) {
                    Spacer(Modifier.height(TgSpace.s2))
                    Text(description, style = TgTheme.type.body(4), color = c.colorMuted)
                }
                if (content != null) {
                    Spacer(Modifier.height(TgSpace.s3_5))
                    content()
                }
                if (actions != null) {
                    Spacer(Modifier.height(TgSpace.s5))
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(TgSpace.s2, Alignment.End), verticalAlignment = Alignment.CenterVertically) {
                        actions()
                    }
                }
            }
        }
    }
}

/**
 * `<AlertDialog>`: konfirmasi dengan tombol Batal (outlined) + aksi (solid; merah bila [destructive]).
 * Tidak tertutup dengan ketuk di luar.
 */
@Composable
fun TgAlertDialog(
    title: String,
    onDismiss: () -> Unit,
    confirmText: String,
    onConfirm: () -> Unit,
    modifier: Modifier = Modifier,
    description: String? = null,
    dismissText: String? = "Batal",
    destructive: Boolean = false,
    loading: Boolean = false,
    icon: ImageVector? = null,
    content: (@Composable ColumnScope.() -> Unit)? = null,
) {
    TgDialog(
        onDismiss = onDismiss,
        modifier = modifier,
        title = title,
        description = description,
        icon = icon,
        iconTheme = if (destructive) TgTint.Red else TgTint.Blue,
        dismissOnOutside = false,
        content = content,
        actions = {
            if (dismissText != null) TgButton(dismissText, onDismiss, variant = TgButtonVariant.Outlined, size = TgControlSize.S3, enabled = !loading)
            TgButton(confirmText, onConfirm, theme = if (destructive) TgTint.Red else TgTint.Blue, solid = true, size = TgControlSize.S3, loading = loading)
        },
    )
}

// ── Select ──────────────────────────────────────────────────────────────────

/**
 * `<Select>` dengan adaptasi Sheet (perilaku native Tamagui): pemicu berbentuk Input
 * + chevron; opsi tampil di [TgSheet] dengan tanda centang pada pilihan aktif.
 */
@Composable
fun <T> TgSelect(
    options: List<T>,
    selected: T?,
    onSelect: (T) -> Unit,
    modifier: Modifier = Modifier,
    label: (T) -> String = { it.toString() },
    placeholder: String = "Pilih…",
    title: String? = null,
    enabled: Boolean = true,
    isError: Boolean = false,
    size: TgControlSize = TgControlSize.S4,
    leadingIcon: ImageVector? = null,
    initiallyOpen: Boolean = false,
) {
    val c = TgTheme.colors
    var open by remember { mutableStateOf(initiallyOpen) }
    val th = c.neutral.surface1
    val shape = RoundedCornerShape(size.radius)
    val source = rememberSource()
    val state = rememberTgInteraction(source)
    val rest = if (c.isDark) th.background else c.surfaceRaised
    val bg by animatedStateColor(rest, th.backgroundHover, th.backgroundPress, rest, state)
    val text = selected?.let(label)
    Row(
        modifier.fillMaxWidth()
            .alpha(if (enabled) 1f else 0.5f)
            .padding(2.dp)
            .clip(shape).background(bg, shape)
            .border(1.dp, if (isError) c.tint(TgTint.Red).c(9) else th.borderColor, shape)
            .tgFocusRing(state.focused, shape, th.outlineColor)
            .tgClickable(source, enabled, Role.DropdownList, title ?: placeholder) { open = true }
            .semantics { stateDescription = text ?: placeholder }
            .heightIn(min = size.height - 4.dp)
            .padding(horizontal = size.paddingH - 2.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(size.gap),
    ) {
        if (leadingIcon != null) Icon(leadingIcon, null, tint = c.colorMuted, modifier = Modifier.size(size.icon + 2.dp))
        Text(
            text ?: placeholder,
            style = TgTheme.type.body(size.fontStep),
            color = if (text == null) c.colorMuted else th.color,
            maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f),
        )
        Icon(Icons.Outlined.KeyboardArrowDown, null, tint = c.colorMuted, modifier = Modifier.size(20.dp))
    }
    if (open) {
        val scope = rememberCoroutineScope()
        TgSheet(onDismiss = { open = false }, title = title, snap = if (options.size > 8) TgSheetSnap.Half else TgSheetSnap.Fit) {
            Column(Modifier.verticalScroll(rememberScrollState())) { TgYGroup {
                options.forEach { o ->
                    item {
                        val isSel = o == selected
                        TgListItem(
                            title = label(o),
                            selected = isSel,
                            trailing = if (isSel) ({ Icon(Icons.Outlined.Check, null, tint = c.tint(TgTint.Blue).surface2.color) }) else null,
                            onClick = { scope.launch { onSelect(o); open = false } },
                            modifier = Modifier.semantics { this.selected = isSel },
                        )
                    }
                }
            } }
            Spacer(Modifier.navigationBarsPadding())
        }
    }
}

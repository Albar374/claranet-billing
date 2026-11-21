package id.pgt.staff.ui.ds

import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.Spring
import androidx.compose.animation.core.animateDpAsState
import androidx.compose.animation.core.spring
import androidx.compose.animation.core.tween
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.offset
import androidx.compose.ui.unit.IntOffset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.selection.selectable
import androidx.compose.foundation.selection.selectableGroup
import androidx.compose.foundation.selection.toggleable
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Check
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.material3.minimumInteractiveComponentSize
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp

/*
 * Catatan aksesibilitas: border kontrol tak tercentang memakai `$color8` (bukan
 * `borderColor` $color4) agar kontras komponen UI ≥3:1 (WCAG 1.4.11).
 */

@Composable
private fun ToggleRow(
    modifier: Modifier,
    label: String?,
    control: @Composable () -> Unit,
) {
    Row(
        modifier.heightIn(min = TgSize.touch),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(TgSpace.s2_5),
    ) {
        control()
        if (label != null) Text(label, style = TgTheme.type.body(4), color = TgTheme.colors.color, modifier = Modifier.weight(1f, fill = false))
    }
}

/**
 * `<Switch>`: track pil (abu `$color5` saat mati, tema solid saat aktif), thumb putih
 * dengan bayangan berlapis, geser pegas. Seluruh baris (dengan [label]) dapat disentuh.
 * Tanpa [label], beri [contentDescription] agar TalkBack menyebut fungsi sakelar
 * (mis. "Notifikasi"); layar yang sudah memberi label di sebelahnya boleh membiarkannya null.
 */
@Composable
fun TgSwitch(
    checked: Boolean,
    onCheckedChange: ((Boolean) -> Unit)?,
    modifier: Modifier = Modifier,
    label: String? = null,
    enabled: Boolean = true,
    theme: TgTint = TgTint.Accent,
    contentDescription: String? = null,
) {
    val c = TgTheme.colors
    val on = if (theme == TgTint.Accent) c.tint(theme).base else c.tint(theme).solid
    val source = remember { MutableInteractionSource() }
    val state = rememberTgInteraction(source)
    val trackH = 28.dp
    val trackW = 50.dp
    val thumb = 24.dp
    val track by animateColorAsState(if (checked) on.background else if (state.hovered) c.color(6) else c.color(5), tween(TgMotion.QUICK), label = "track")
    val x by animateDpAsState(if (checked) trackW - thumb - 2.dp else 2.dp, spring(dampingRatio = 0.75f, stiffness = Spring.StiffnessMediumLow), label = "thumb")
    val described = if (label == null && contentDescription != null) Modifier.semantics { this.contentDescription = contentDescription } else Modifier
    val toggle = if (onCheckedChange != null) Modifier.toggleable(checked, source, null, enabled, Role.Switch, onCheckedChange) else Modifier
    val rowMod = modifier.alpha(if (enabled) 1f else 0.45f)
    ToggleRow(if (label != null) rowMod.then(toggle) else rowMod, label) {
        Box(
            (if (label == null) Modifier.minimumInteractiveComponentSize().then(described).then(toggle) else Modifier)
                .size(trackW, trackH)
                .clip(CircleShape)
                .background(track)
                .tgFocusRing(state.focused, CircleShape, on.outlineColor),
        ) {
            Box(
                Modifier.offset { IntOffset(x.roundToPx(), 2.dp.roundToPx()) }.size(thumb)
                    .tgPressScale(state.pressed, 0.92f)
                    .tgShadow(TgTheme.shadow.xs, CircleShape)
                    .clip(CircleShape)
                    .background(if (checked) on.color else Color.White),
            )
        }
    }
}

/** `<Checkbox>`: kotak 22dp radius 5, tercentang = tema solid + ikon centang. */
@Composable
fun TgCheckbox(
    checked: Boolean,
    onCheckedChange: ((Boolean) -> Unit)?,
    modifier: Modifier = Modifier,
    label: String? = null,
    enabled: Boolean = true,
    theme: TgTint = TgTint.Accent,
    size: TgControlSize = TgControlSize.S4,
) {
    val c = TgTheme.colors
    val on = if (theme == TgTint.Accent) c.tint(theme).base else c.tint(theme).solid
    val source = remember { MutableInteractionSource() }
    val state = rememberTgInteraction(source)
    val shape = RoundedCornerShape(TgRadius.r2)
    val bg by animateColorAsState(
        if (checked) on.background else if (state.pressed) c.backgroundPress else c.background,
        tween(TgMotion.QUICK), label = "cb",
    )
    val toggle = if (onCheckedChange != null) Modifier.toggleable(checked, source, null, enabled, Role.Checkbox, onCheckedChange) else Modifier
    val rowMod = modifier.alpha(if (enabled) 1f else 0.45f)
    ToggleRow(if (label != null) rowMod.then(toggle) else rowMod, label) {
        Box(
            (if (label == null) Modifier.minimumInteractiveComponentSize().then(toggle) else Modifier)
                .size(size.square)
                .tgPressScale(state.pressed, 0.92f)
                .clip(shape)
                .background(bg)
                .border(1.dp, if (checked) on.background else c.color(8), shape)
                .tgFocusRing(state.focused, shape, on.outlineColor),
            contentAlignment = Alignment.Center,
        ) {
            if (checked) Icon(Icons.Outlined.Check, contentDescription = null, tint = on.color, modifier = Modifier.size(size.square - 6.dp))
        }
    }
}

/** Satu butir radio (lingkaran + indikator 50%). Biasanya dipakai lewat [TgRadioGroup]. */
@Composable
fun TgRadio(
    selected: Boolean,
    onClick: (() -> Unit)?,
    modifier: Modifier = Modifier,
    label: String? = null,
    enabled: Boolean = true,
    theme: TgTint = TgTint.Accent,
    size: TgControlSize = TgControlSize.S4,
) {
    val c = TgTheme.colors
    val on = if (theme == TgTint.Accent) c.tint(theme).base else c.tint(theme).solid
    val source = remember { MutableInteractionSource() }
    val state = rememberTgInteraction(source)
    val dot by animateDpAsState(if (selected) size.square / 2 else 0.dp, tween(TgMotion.QUICK), label = "dot")
    val select = if (onClick != null) Modifier.selectable(selected, source, null, enabled, Role.RadioButton, onClick) else Modifier
    val rowMod = modifier.alpha(if (enabled) 1f else 0.45f)
    ToggleRow(if (label != null) rowMod.then(select) else rowMod, label) {
        Box(
            (if (label == null) Modifier.minimumInteractiveComponentSize().then(select) else Modifier)
                .size(size.square)
                .tgPressScale(state.pressed, 0.92f)
                .clip(CircleShape)
                .background(if (state.pressed) c.backgroundPress else c.background)
                .border(if (selected) 1.5.dp else 1.dp, if (selected) on.background else c.color(8), CircleShape)
                .tgFocusRing(state.focused, CircleShape, on.outlineColor),
            contentAlignment = Alignment.Center,
        ) {
            if (dot > 0.dp) Box(Modifier.size(dot).clip(CircleShape).background(on.background))
        }
    }
}

/** `<RadioGroup>`: daftar opsi vertikal (atau horizontal) dengan semantics selectableGroup. */
@Composable
fun <T> TgRadioGroup(
    options: List<T>,
    selected: T?,
    onSelect: (T) -> Unit,
    modifier: Modifier = Modifier,
    label: (T) -> String = { it.toString() },
    horizontal: Boolean = false,
    enabled: Boolean = true,
    theme: TgTint = TgTint.Accent,
) {
    if (horizontal) {
        Row(modifier.selectableGroup(), horizontalArrangement = Arrangement.spacedBy(TgSpace.s4)) {
            options.forEach { o -> TgRadio(o == selected, { onSelect(o) }, label = label(o), enabled = enabled, theme = theme) }
        }
    } else {
        Column(modifier.selectableGroup()) {
            options.forEach { o ->
                TgRadio(o == selected, { onSelect(o) }, Modifier.padding(vertical = 0.dp), label = label(o), enabled = enabled, theme = theme)
            }
        }
    }
}

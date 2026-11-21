package id.pgt.staff.ui.ds

import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.tween
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsFocusedAsState
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material3.Icon
import androidx.compose.material3.LocalContentColor
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.error
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp

/**
 * Input premium: latar terangkat (putih di terang / `$color3` di gelap), border `$color5`,
 * radius 12dp; fokus = border biru brand 1.5dp + cincin lembut 3dp yang memudar masuk (140ms).
 * Tinggi $4 = 44dp (≥48dp area sentuh termasuk padding layout di [TgField]).
 */
@Composable
fun TgInput(
    value: String,
    onValueChange: (String) -> Unit,
    modifier: Modifier = Modifier,
    placeholder: String? = null,
    size: TgControlSize = TgControlSize.S4,
    enabled: Boolean = true,
    readOnly: Boolean = false,
    isError: Boolean = false,
    singleLine: Boolean = true,
    minLines: Int = 1,
    maxLines: Int = if (singleLine) 1 else Int.MAX_VALUE,
    leadingIcon: ImageVector? = null,
    trailing: (@Composable () -> Unit)? = null,
    keyboardOptions: KeyboardOptions = KeyboardOptions.Default,
    keyboardActions: KeyboardActions = KeyboardActions.Default,
    visualTransformation: VisualTransformation = VisualTransformation.None,
    contentDescription: String? = null,
    interactionSource: MutableInteractionSource? = null,
) {
    val c = TgTheme.colors
    val th = c.neutral.surface1
    val red = c.tint(TgTint.Red)
    val source = interactionSource ?: remember { MutableInteractionSource() }
    val focused by source.collectIsFocusedAsState()
    val shape = RoundedCornerShape(size.radius)
    val blue = c.tint(TgTint.Blue)
    val borderTarget = when {
        isError -> red.c(9)
        focused -> if (c.isDark) blue.c(10) else c.brand
        else -> th.borderColor
    }
    val border by animateColorAsState(borderTarget, tween(TgEase.IN, easing = TgEase.standard), label = "inputBorder")
    // Cincin fokus lembut 3dp yang memudar masuk (dibaca di fase draw → tanpa recomposition).
    val ring = animateFloatAsState(if (focused || isError) 1f else 0f, tween(140, easing = TgEase.standard), label = "inputRing")
    val ringColor = (if (isError) red.c(9) else blue.c(9)).copy(alpha = if (c.isDark) 0.35f else 0.22f)
    val ringRadius = size.radius + 3.dp
    val textStyle = TgTheme.type.body(size.fontStep).copy(color = th.color)
    BasicTextField(
        value = value,
        onValueChange = onValueChange,
        modifier = modifier
            .fillMaxWidth()
            .alpha(if (enabled) 1f else 0.5f)
            .semantics {
                if (contentDescription != null) this.contentDescription = contentDescription
                if (isError) error("Isian tidak valid")
            },
        enabled = enabled,
        readOnly = readOnly,
        textStyle = textStyle,
        keyboardOptions = keyboardOptions,
        keyboardActions = keyboardActions,
        singleLine = singleLine,
        minLines = minLines,
        maxLines = maxLines,
        visualTransformation = visualTransformation,
        interactionSource = source,
        cursorBrush = SolidColor(c.color),
        decorationBox = { inner ->
            Row(
                Modifier
                    .drawBehind {
                        val v = ring.value
                        if (v > 0f) drawRoundRect(ringColor.copy(alpha = ringColor.alpha * v), cornerRadius = CornerRadius(ringRadius.toPx()))
                    }
                    .padding(3.dp)
                    .background(if (c.isDark) th.background else c.surfaceRaised, shape)
                    .border(if (focused) 1.5.dp else 1.dp, border, shape)
                    .heightIn(min = size.height - 6.dp)
                    // Tombol trailing (≥48dp) sudah mengisi tinggi baris → tanpa padding vertikal agar tinggi field seragam.
                    .padding(
                        start = size.paddingH - 2.dp,
                        end = if (trailing != null) TgSpace.s1 else size.paddingH - 2.dp,
                        top = if (trailing != null) 0.dp else TgSpace.s2,
                        bottom = if (trailing != null) 0.dp else TgSpace.s2,
                    ),
                verticalAlignment = if (singleLine) Alignment.CenterVertically else Alignment.Top,
                horizontalArrangement = Arrangement.spacedBy(size.gap),
            ) {
                if (leadingIcon != null) Icon(leadingIcon, contentDescription = null, tint = c.colorMuted, modifier = Modifier.size(size.icon + 2.dp))
                Box(Modifier.weight(1f), contentAlignment = if (singleLine) Alignment.CenterStart else Alignment.TopStart) {
                    if (value.isEmpty() && placeholder != null) {
                        Text(placeholder, style = textStyle.copy(color = c.colorMuted), maxLines = if (singleLine) 1 else Int.MAX_VALUE)
                    }
                    inner()
                }
                if (trailing != null) CompositionLocalProvider(LocalContentColor provides c.colorMuted) { trailing() }
            }
        },
    )
}

/** `<TextArea>`: [TgInput] multi-baris (min 3 baris). */
@Composable
fun TgTextArea(
    value: String,
    onValueChange: (String) -> Unit,
    modifier: Modifier = Modifier,
    placeholder: String? = null,
    minLines: Int = 3,
    maxLines: Int = 8,
    enabled: Boolean = true,
    isError: Boolean = false,
    keyboardOptions: KeyboardOptions = KeyboardOptions.Default,
    contentDescription: String? = null,
) {
    TgInput(
        value = value, onValueChange = onValueChange, modifier = modifier, placeholder = placeholder,
        enabled = enabled, isError = isError, singleLine = false, minLines = minLines, maxLines = maxLines,
        keyboardOptions = keyboardOptions, contentDescription = contentDescription,
    )
}

/** `<Label>`: teks label kontrol ($3, medium). [required] menambah tanda * merah. */
@Composable
fun TgLabel(text: String, modifier: Modifier = Modifier, required: Boolean = false) {
    val c = TgTheme.colors
    Row(modifier) {
        Text(text, style = TgTheme.type.body(3).copy(fontWeight = FontWeight.Medium), color = c.color)
        if (required) Text(" *", style = TgTheme.type.body(3), color = c.tint(TgTint.Red).surface1.color)
    }
}

/**
 * Field form: [TgLabel] + kontrol + teks bantuan / error (error diumumkan pembaca layar).
 */
@Composable
fun TgField(
    label: String?,
    modifier: Modifier = Modifier,
    help: String? = null,
    error: String? = null,
    required: Boolean = false,
    content: @Composable () -> Unit,
) {
    val c = TgTheme.colors
    Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(TgSpace.s1_5)) {
        if (label != null) TgLabel(label, required = required)
        content()
        if (!error.isNullOrBlank()) {
            val red = c.tint(TgTint.Red).surface1.color
            Row(
                Modifier.semantics { liveRegion = LiveRegionMode.Polite },
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(TgSpace.s1_5),
            ) {
                Icon(Icons.Outlined.ErrorOutline, contentDescription = null, tint = red, modifier = Modifier.size(14.dp))
                Text(error, style = TgTheme.type.body(2), color = red)
            }
        } else if (!help.isNullOrBlank()) {
            Text(help, style = TgTheme.type.body(2), color = c.colorMuted)
        }
    }
}

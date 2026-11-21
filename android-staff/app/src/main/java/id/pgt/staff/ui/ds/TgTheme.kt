package id.pgt.staff.ui.ds

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.ColorScheme
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Shapes
import androidx.compose.material3.Typography
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.ReadOnlyComposable
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.sp
import id.pgt.staff.ui.ds.motion.TgMotionProvider

val LocalTgColors = staticCompositionLocalOf { TgColorsLight }
val LocalTgType = staticCompositionLocalOf { TgTypeDefault }
val LocalTgShadow = staticCompositionLocalOf { TgShadowLight }

/**
 * Tema design system bergaya Tamagui (config v5). Menyediakan token lewat
 * CompositionLocal statis dan memetakan token ke [MaterialTheme] supaya komponen
 * Material yang masih dipakai layar ikut serasi.
 */
@Composable
fun TgTheme(dark: Boolean = isSystemInDarkTheme(), content: @Composable () -> Unit) {
    val colors = if (dark) TgColorsDark else TgColorsLight
    CompositionLocalProvider(
        LocalTgColors provides colors,
        LocalTgType provides TgTypeDefault,
        LocalTgShadow provides if (dark) TgShadowDark else TgShadowLight,
    ) {
        // Penyedia motion (deteksi reduce motion sistem) membungkus seluruh aplikasi.
        TgMotionProvider {
            MaterialTheme(
                colorScheme = if (dark) MaterialDark else MaterialLight,
                typography = MaterialType,
                shapes = MaterialShapes,
                content = content,
            )
        }
    }
}

/** Akses token: `TgTheme.colors.background`, `TgTheme.type.h4`, `TgTheme.space.s3`… */
object TgTheme {
    val colors: TgColors @Composable @ReadOnlyComposable get() = LocalTgColors.current
    val type: TgType @Composable @ReadOnlyComposable get() = LocalTgType.current
    val shadow: TgShadow @Composable @ReadOnlyComposable get() = LocalTgShadow.current
    val space get() = TgSpace
    val size get() = TgSize
    val radius get() = TgRadius
}

// ── Pemetaan ke Material3 ───────────────────────────────────────────────────

private fun materialScheme(c: TgColors): ColorScheme {
    val blue = c.tint(TgTint.Blue)
    val red = c.tint(TgTint.Red)
    val green = c.tint(TgTint.Green)
    val accent = c.tint(TgTint.Accent)
    // Semua slot diisi eksplisit → lightColorScheme dipakai untuk kedua skema.
    return lightColorScheme(
        primary = blue.solid.background, onPrimary = blue.solid.color,
        primaryContainer = blue.surface2.background, onPrimaryContainer = blue.surface2.color,
        inversePrimary = blue.c(9),
        secondary = accent.base.background, onSecondary = accent.base.color,
        secondaryContainer = c.neutral.surface2.background, onSecondaryContainer = c.neutral.surface2.color,
        tertiary = green.solid.background, onTertiary = green.solid.color,
        tertiaryContainer = green.surface2.background, onTertiaryContainer = green.surface2.color,
        background = c.page, onBackground = c.color,
        surface = c.page, onSurface = c.color,
        surfaceVariant = c.color(3), onSurfaceVariant = c.colorMuted,
        surfaceTint = c.page,
        inverseSurface = accent.base.background, inverseOnSurface = accent.base.color,
        error = red.solid.background, onError = red.solid.color,
        errorContainer = red.surface2.background, onErrorContainer = red.surface2.color,
        outline = c.borderColor, outlineVariant = c.color(3),
        scrim = c.overlay,
        surfaceBright = c.page, surfaceContainer = c.background,
        surfaceContainerHigh = c.background, surfaceContainerHighest = c.color(3),
        surfaceContainerLow = c.background, surfaceContainerLowest = c.page,
        surfaceDim = c.color(3),
    )
}

private val MaterialLight = materialScheme(TgColorsLight)
private val MaterialDark = materialScheme(TgColorsDark)

private val MaterialType = TgTypeDefault.let { t ->
    Typography(
        displayLarge = t.heading(12), displayMedium = t.heading(11), displaySmall = t.heading(10),
        headlineLarge = t.heading(9), headlineMedium = t.heading(8), headlineSmall = t.heading(8),
        titleLarge = t.heading(7), titleMedium = t.heading(5), titleSmall = t.heading(3),
        bodyLarge = t.body(5), bodyMedium = t.body(3), bodySmall = t.body(1),
        labelLarge = t.label(3), labelMedium = t.body(1).copy(fontWeight = FontWeight.Medium),
        labelSmall = t.body(1).copy(fontSize = 11.sp, lineHeight = 16.sp, fontWeight = FontWeight.Medium),
    )
}

private val MaterialShapes = Shapes(
    extraSmall = RoundedCornerShape(TgRadius.r2),
    small = RoundedCornerShape(TgRadius.r4),
    medium = RoundedCornerShape(TgRadius.r5),
    large = RoundedCornerShape(TgRadius.r6),
    extraLarge = RoundedCornerShape(TgRadius.r6),
)

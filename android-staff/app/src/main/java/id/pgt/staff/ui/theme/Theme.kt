package id.pgt.staff.ui.theme

import android.app.Activity
import android.content.Context
import android.content.ContextWrapper
import androidx.compose.animation.core.CubicBezierEasing
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.Immutable
import androidx.compose.runtime.remember
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.TextStyle
import id.pgt.staff.BuildConfig
import id.pgt.staff.ui.ds.DsGallery
import id.pgt.staff.ui.preview.PreviewGallery
import id.pgt.staff.ui.ds.TgColors
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgColorsDark
import id.pgt.staff.ui.ds.TgColorsLight

/**
 * Tema aplikasi = design system Tamagui (paket `ui.ds`). File ini mempertahankan API
 * lama (StaffTheme, LocalStatus, TabularStyle, Motion) agar semua layar tetap jalan.
 */

/** Warna status — selalu dipasangkan dengan ikon + teks. Diturunkan dari palet Tamagui. */
@Immutable
data class StatusColors(
    val successBg: Color, val success: Color,
    val warningBg: Color, val warning: Color,
    val orangeBg: Color, val orange: Color,
    val dangerBg: Color, val danger: Color,
    val neutralBg: Color, val neutral: Color,
    val infoBg: Color, val info: Color,
    /** Panel gelap (hero/aksen terbalik Tamagui). */
    val ink: Color, val onInk: Color, val onInkMuted: Color,
)

/** Badge status = tema warna level surface1 (`$color3` + teks color11 yang dijamin ≥4.5:1). */
private fun statusFrom(c: TgColors): StatusColors {
    fun bg(t: TgTint) = c.tint(t).surface1.background
    fun fg(t: TgTint) = c.tint(t).surface1.color
    val ink = if (c.isDark) c.color(3) else c.tint(TgTint.Accent).base.background
    return StatusColors(
        bg(TgTint.Green), fg(TgTint.Green),
        bg(TgTint.Yellow), fg(TgTint.Yellow),
        bg(TgTint.Orange), fg(TgTint.Orange),
        bg(TgTint.Red), fg(TgTint.Red),
        bg(TgTint.Gray), fg(TgTint.Gray),
        bg(TgTint.Blue), fg(TgTint.Blue),
        ink, Color.White, if (c.isDark) c.colorMuted else Color(0xFFB4B4B4),
    )
}

private val LightStatus = statusFrom(TgColorsLight)
private val DarkStatus = statusFrom(TgColorsDark)

val LocalStatus = staticCompositionLocalOf { LightStatus }

/** Angka tabular untuk jam & hitungan. */
val TabularStyle = TextStyle(fontFeatureSettings = "tnum")

/** Token gerak: ease-out tanpa pantulan. */
object Motion {
    val Ease = CubicBezierEasing(0.2f, 0.8f, 0.2f, 1f)
    const val PRESS = 100
    const val SHORT = 160
    const val PANEL = 220
    const val SCREEN = 250
}

/** true setelah StaffTheme terluar memproses hook debug (cegah rekursi bila StaffTheme bersarang). */
private val LocalDebugHooksDone = staticCompositionLocalOf { false }

/**
 * Tema root aplikasi. Hook khusus build debug (extra intent MainActivity):
 * - `--es ds_gallery 1` → galeri design system;
 * - `--es preview <nama|list>` (+ `--es preview_theme dark`) → galeri preview layar.
 * Di rilis `BuildConfig.DEBUG` = false → cabang & kelas galeri dibuang R8.
 */
@Composable
fun StaffTheme(dark: Boolean = isSystemInDarkTheme(), content: @Composable () -> Unit) {
    TgTheme(dark) {
        CompositionLocalProvider(LocalStatus provides if (dark) DarkStatus else LightStatus) {
            if (BuildConfig.DEBUG && !LocalDebugHooksDone.current) {
                val ctx = LocalContext.current
                val intent = remember { ctx.findActivity()?.intent }
                val gallery = remember { intent?.hasExtra("ds_gallery") == true }
                val preview = remember { intent?.getStringExtra("preview") }
                val previewDark = remember { intent?.getStringExtra("preview_theme") == "dark" }
                CompositionLocalProvider(LocalDebugHooksDone provides true) {
                    when {
                        gallery -> DsGallery()
                        preview != null -> PreviewGallery(preview, previewDark)
                        else -> content()
                    }
                }
            } else {
                content()
            }
        }
    }
}

private tailrec fun Context.findActivity(): Activity? = when (this) {
    is Activity -> this
    is ContextWrapper -> baseContext.findActivity()
    else -> null
}

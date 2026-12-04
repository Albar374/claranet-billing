package id.pgt.pelanggan.ui.common

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.material3.ColorScheme
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color
import id.pgt.pelanggan.BuildConfig

/** Warna merek per flavor (BuildConfig.BRAND). skynet = ungu portal, clara = biru logo ClaraNET, pgt = navy + amber. */
object Brand {
    private val clara = BuildConfig.BRAND == "clara"
    private val pgt = BuildConfig.BRAND == "pgt"
    val primary = if (pgt) Color(0xFF1E3A8A) else if (clara) Color(0xFF0284C7) else Color(0xFF7C3AED)
    val primaryDark = if (pgt) Color(0xFF172554) else if (clara) Color(0xFF075985) else Color(0xFF5B21B6)
    val primaryLight = if (pgt) Color(0xFFDBEAFE) else if (clara) Color(0xFFE0F2FE) else Color(0xFFEDE9FE)
    val primaryNight = if (pgt) Color(0xFF93C5FD) else if (clara) Color(0xFF7DD3FC) else Color(0xFFC4B5FD)
    val accent = if (pgt) Color(0xFFF59E0B) else if (clara) Color(0xFFF97316) else Color(0xFFDB2777)
}

/** Warna status (latar, teks) untuk [StatusBadge]. */
object StatusColors {
    val success = Color(0xFFDCFCE7) to Color(0xFF166534)
    val warning = Color(0xFFFEF3C7) to Color(0xFF92400E)
    val danger = Color(0xFFFEE2E2) to Color(0xFF991B1B)
    val info = Color(0xFFDBEAFE) to Color(0xFF1E40AF)
    val neutral = Color(0xFFF3F4F6) to Color(0xFF374151)
}

private fun light(): ColorScheme = lightColorScheme(
    primary = Brand.primary,
    onPrimary = Color.White,
    primaryContainer = Brand.primaryLight,
    onPrimaryContainer = Brand.primaryDark,
    secondary = Brand.primaryDark,
    tertiary = Brand.accent,
    background = Color(0xFFF6F7FB),
    surface = Color.White,
    surfaceVariant = Color(0xFFF1F2F6),
    surfaceContainer = Color(0xFFF1F2F6),
    surfaceContainerLow = Color.White,
)

private fun dark(): ColorScheme = darkColorScheme(
    primary = Brand.primaryNight,
    onPrimary = Color(0xFF1E1B2E),
    primaryContainer = Brand.primaryDark,
    onPrimaryContainer = Color.White,
    secondary = Brand.primaryNight,
    tertiary = Brand.accent,
)

@Composable
fun PelangganTheme(dark: Boolean = isSystemInDarkTheme(), content: @Composable () -> Unit) {
    MaterialTheme(colorScheme = if (dark) dark() else light(), content = content)
}

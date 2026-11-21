package id.pgt.staff.ui.ds

import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.runtime.Immutable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Shape
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.LineHeightStyle
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.TextUnit
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.em
import androidx.compose.ui.unit.sp
import id.pgt.staff.R

/*
 * Tipografi PREMIUM 1.6.0.
 * - Heading/display: Plus Jakarta Sans (600/700/800) — geometris hangat, karakter brand.
 * - Body/label/angka: Inter (400/500/600/700, opsz 14) — sangat terbaca, punya fitur `tnum`.
 * Keduanya SIL Open Font License 1.1; di-instance statis + subset Latin/Latin-ext
 * (scratchpad/ds-fonts/mk.py) → total ±600 KB. Teks lisensi: res/raw/ofl_inter.txt dan
 * res/raw/ofl_plus_jakarta_sans.txt (dijaga dari shrinkResources oleh res/raw/keep.xml).
 * Skala ukuran tetap v5 (12,13,14,15,16,18,22,26,30,40,46,52) agar layout layar tidak bergeser,
 * ditambah [TgType.display]/[TgType.displaySmall]. Heading: tracking negatif (−1%…−3%) dan
 * line-height lebih rapat; body tracking 0, line-height ±1.5.
 */

/** Keluarga font DS (boleh dipakai layar untuk kasus khusus). */
object TgFonts {
    val text: FontFamily = FontFamily(
        Font(R.font.inter_regular, FontWeight.Normal),
        Font(R.font.inter_medium, FontWeight.Medium),
        Font(R.font.inter_semibold, FontWeight.SemiBold),
        Font(R.font.inter_bold, FontWeight.Bold),
    )
    val display: FontFamily = FontFamily(
        Font(R.font.jakarta_semibold, FontWeight.SemiBold),
        Font(R.font.jakarta_bold, FontWeight.Bold),
        Font(R.font.jakarta_extrabold, FontWeight.ExtraBold),
    )
}

private val FONT_SIZES = intArrayOf(12, 13, 14, 15, 16, 18, 22, 26, 30, 40, 46, 52)

private fun jsRound(v: Double): Int = kotlin.math.floor(v + 0.5).toInt()

private fun bodyLine(size: Int): Int = jsRound(size * (1.5 - maxOf(0.0, (size - 20) * 0.004)))
/** Heading lebih rapat dari v5 (size·1.12+5) → size·1.08+4. */
private fun headingLine(size: Int): Int = jsRound(size * 1.08 + 4)
private fun headingWeight(step: Int) = when {
    step >= 9 -> FontWeight.ExtraBold
    step >= 6 -> FontWeight.Bold
    else -> FontWeight.SemiBold
}
/** Tracking heading: makin besar makin rapat. */
private fun headingTracking(size: Int): TextUnit = when {
    size >= 40 -> (-0.03).em
    size >= 26 -> (-0.025).em
    size >= 18 -> (-0.018).em
    else -> (-0.01).em
}

/** Teks terpusat vertikal tanpa padding font ekstra. */
private val CenteredLine = LineHeightStyle(LineHeightStyle.Alignment.Center, LineHeightStyle.Trim.None)

private fun style(
    size: Int,
    line: Int,
    weight: FontWeight,
    family: FontFamily = TgFonts.text,
    tracking: TextUnit = 0.sp,
) = TextStyle(
    fontFamily = family,
    fontSize = size.sp,
    lineHeight = line.sp,
    fontWeight = weight,
    letterSpacing = tracking,
    lineHeightStyle = CenteredLine,
)

@Immutable
class TgType internal constructor() {
    /** `<SizableText size="$n">` / `<Paragraph>`; n = 1…12. */
    private val bodies = List(12) { i -> style(FONT_SIZES[i], bodyLine(FONT_SIZES[i]), FontWeight.Normal) }
    private val headings = List(12) { i ->
        style(FONT_SIZES[i], headingLine(FONT_SIZES[i]), headingWeight(i + 1), TgFonts.display, headingTracking(FONT_SIZES[i]))
    }

    fun body(step: Int): TextStyle = bodies[(step - 1).coerceIn(0, 11)]
    fun heading(step: Int): TextStyle = headings[(step - 1).coerceIn(0, 11)]

    /** H1…H6 = heading $10, $9, $8, $7, $6, $5. */
    val h1 = heading(10)
    val h2 = heading(9)
    val h3 = heading(8)
    val h4 = heading(7)
    val h5 = heading(6)
    val h6 = heading(5)

    /** Display hero (52/54, 800, −3.5%) — sekali per layar (judul hero / angka utama). */
    val display = style(52, 54, FontWeight.ExtraBold, TgFonts.display, (-0.035).em)
    /** Display kecil (36/40, 800, −3%). */
    val displaySmall = style(36, 40, FontWeight.ExtraBold, TgFonts.display, (-0.03).em)

    /** Paragraph default = $4 (15/23). */
    val paragraph = body(4)
    val small = body(3)
    val caption = body(1)

    /** Label/teks tombol: body + bobot 600, tracking −0.5%. */
    fun label(step: Int): TextStyle = body(step).copy(fontWeight = FontWeight.SemiBold, letterSpacing = (-0.005).em)

    /** Angka tabular untuk jam & hitungan (gabungkan: `style.merge(type.tabular)`). */
    val tabular = TextStyle(fontFeatureSettings = "tnum")

    /** Angka statistik besar: font display, tabular (step 7…12 = 22…52sp). */
    fun stat(step: Int = 9): TextStyle = heading(step).copy(fontFeatureSettings = "tnum")
}

internal val TgTypeDefault = TgType()

/**
 * Bayangan berlapis (premium 1.6.0): lapisan *key* (elevasi kecil, tegas) + lapisan *ambient*
 * (elevasi besar, lembut), keduanya bayangan platform (RenderNode, murah) ber-tint navy.
 * Warna bayangan berlaku di API 28+; API 26–27 memakai hitam bawaan sistem.
 */
@Immutable
class TgShadowSpec(
    val elevation: Dp,
    val color: Color,
    /** Elevasi lapisan ambient (0 = satu lapis seperti 1.5). */
    val ambientElevation: Dp = 0.dp,
    val ambientColor: Color = color,
)

@Immutable
class TgShadow internal constructor(c: TgColors) {
    private val key = if (c.isDark) Color.Black else Color(0xFF0B1530)
    private val amb = if (c.isDark) Color.Black else Color(0xFF1B2A4E)

    /** Level 0.5 — kontrol kecil (thumb switch, chip terpilih). */
    val xs = TgShadowSpec(1.dp, key.copy(alpha = 0.5f), 3.dp, amb.copy(alpha = 0.25f))
    /** Level 1 — kartu elevated. */
    val sm = TgShadowSpec(1.dp, key.copy(alpha = 0.55f), 10.dp, amb.copy(alpha = 0.35f))
    /** Level 2 — toast, bar navigasi melayang, popover. */
    val md = TgShadowSpec(3.dp, key.copy(alpha = 0.6f), 20.dp, amb.copy(alpha = 0.45f))
    /** Level 3 — dialog, sheet. */
    val lg = TgShadowSpec(6.dp, key.copy(alpha = 0.65f), 36.dp, amb.copy(alpha = 0.55f))

    /** Bayangan berwarna (cahaya) untuk elemen solid berwarna, mis. tombol brand. */
    fun glow(color: Color, elevation: Dp = 10.dp): TgShadowSpec =
        TgShadowSpec(1.dp, key.copy(alpha = 0.4f), elevation, color)
}

internal val TgShadowLight = TgShadow(TgColorsLight)
internal val TgShadowDark = TgShadow(TgColorsDark)

/** Bentuk yang sering dipakai (dibuat sekali). */
object TgShapes {
    val r2: Shape = RoundedCornerShape(TgRadius.r2)
    val r3: Shape = RoundedCornerShape(TgRadius.r3)
    val r4: Shape = RoundedCornerShape(TgRadius.r4)
    val r5: Shape = RoundedCornerShape(TgRadius.r5)
    val r6: Shape = RoundedCornerShape(TgRadius.r6)
    /** Kartu premium (20dp). */
    val card: Shape = RoundedCornerShape(TgRadius.card)
    /** Dialog / panel besar (28dp). */
    val panel: Shape = RoundedCornerShape(TgRadius.panel)
    val pill: Shape = RoundedCornerShape(50)
    val sheetTop: Shape = RoundedCornerShape(topStart = TgRadius.panel, topEnd = TgRadius.panel)
}

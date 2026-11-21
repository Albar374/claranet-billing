package id.pgt.staff.ui.ds

import androidx.compose.runtime.Immutable
import androidx.compose.ui.graphics.Color

/**
 * Satu tema Tamagui yang sudah di-resolve (mis. `light_blue_Button`): nilai semantik
 * yang dibaca komponen — background(+Hover/Press/Focus), borderColor(+…), color(+…),
 * placeholderColor, outlineColor (cincin fokus).
 */
@Immutable
class TgThemeColors(
    val background: Color,
    val backgroundHover: Color,
    val backgroundPress: Color,
    val backgroundFocus: Color,
    val borderColor: Color,
    val borderColorHover: Color,
    val borderColorPress: Color,
    val borderColorFocus: Color,
    val color: Color,
    val colorHover: Color,
    val colorPress: Color,
    val colorFocus: Color,
    val placeholderColor: Color,
    val outlineColor: Color,
)

/**
 * Satu warna Tamagui (neutral/blue/red/…) untuk satu skema terang/gelap:
 * palet 12 langkah + tema per level, mengikuti template v5
 * (code/core/config-v5/src/v5/v5-templates.ts): base, surface1 (Input/TextArea),
 * surface2 (Button/Switch), solid (= tema `<warna>_accent`, terbalik).
 */
@Immutable
class TgTintSet(
    /** color1…color12 (indeks 0…11). */
    val palette: List<Color>,
    val base: TgThemeColors,
    val surface1: TgThemeColors,
    val surface2: TgThemeColors,
    val solid: TgThemeColors,
) {
    /** `$colorN` Tamagui, n = 1…12. */
    fun c(n: Int): Color = palette[n - 1]
}

/** Nama tema warna Tamagui yang tersedia di DS. */
enum class TgTint { Neutral, Accent, Gray, Blue, Red, Green, Yellow, Orange, Purple, Pink, Teal }

/**
 * Semua warna DS untuk satu skema. Dibuat sekali per skema (singleton), dibagikan via
 * `LocalTgColors` (static) → membaca warna tidak memicu recomposition.
 *
 * 1.6.0 (premium): netral slate (lihat [TgPremiumPalette]), halaman satu tingkat di bawah
 * kartu (terang: kartu putih di atas #F4F6F9; gelap: kartu #111419 di atas #050608),
 * plus token kedalaman: [hairline], [highlight], [glass], [glassBorder], [brand], [brandGradient].
 */
@Immutable
class TgColors internal constructor(
    val isDark: Boolean,
    private val tints: List<TgTintSet>,
    /** shadow1…shadow8 (alpha bertingkat, ber-tint navy di terang). */
    val shadows: List<Color>,
    /** `$shadowColor` tema (= shadow3). */
    val shadowColor: Color,
    pageColor: Color? = null,
) {
    fun tint(t: TgTint): TgTintSet = tints[t.ordinal]

    val neutral: TgTintSet get() = tints[0]
    private val n get() = tints[0].base

    /** `$colorN` tema dasar. */
    fun color(n: Int): Color = tints[0].palette[n - 1]

    /** Latar halaman (kanvas). Komponen (kartu, grup) memakai [background] satu tingkat di atasnya. */
    val page: Color = pageColor ?: tints[0].palette[0]
    val background: Color = n.background
    val backgroundHover: Color = n.backgroundHover
    val backgroundPress: Color = n.backgroundPress
    val backgroundFocus: Color = n.backgroundFocus
    val borderColor: Color = n.borderColor
    val borderColorHover: Color = n.borderColorHover
    val borderColorPress: Color = n.borderColorPress
    val borderColorFocus: Color = n.borderColorFocus
    val color: Color = n.color
    val colorHover: Color = n.colorHover
    val colorPress: Color = n.colorPress
    val placeholderColor: Color = n.placeholderColor
    val outlineColor: Color = n.outlineColor

    /** Teks sekunder: `$gray11` (kontras ≥4.5:1 di halaman & kartu, kedua skema). */
    val colorMuted: Color = tints[TgTint.Gray.ordinal].c(11)

    /** Garis pemisah tipis (hairline ink ±9%). */
    val separator: Color = if (isDark) Color(0x14FFFFFF) else Color(0x170D1220)

    /** Scrim Sheet/Dialog — lebih halus dari 1.5 (navy 30% / hitam 55%). */
    val overlay: Color = if (isDark) Color(0x8C000000) else Color(0x4D0B1530)

    // ── Token premium 1.6.0 ─────────────────────────────────────────────────

    /** Garis rambut 1dp untuk kartu/border premium (ink 9% / putih 8%). */
    val hairline: Color = separator

    /** Sorotan tepi atas 1dp (cahaya dari atas): putih 70% di terang, putih 8% di gelap. */
    val highlight: Color = if (isDark) Color(0x14FFFFFF) else Color(0xB3FFFFFF)

    /** Permukaan kaca (tembus pandang) untuk bar melayang, toast, kartu `Glass`. */
    val glass: Color = if (isDark) Color(0xC7161A20) else Color(0xC2FFFFFF)

    /** Border kaca (ink 8% / putih 12%). */
    val glassBorder: Color = if (isDark) Color(0x1FFFFFFF) else Color(0x140D1220)

    /** Permukaan terangkat (kartu elevated, dialog, sheet). */
    val surfaceRaised: Color = if (isDark) tints[0].palette[2] else Color.White

    /** Biru brand #0D74CE (identitas; teks putih di atasnya 4.9:1). */
    val brand: Color = Color(0xFF0D74CE)

    /** Gradien brand (atas-kiri → bawah-kanan). Teks putih aman (≥4.5:1) pada stop ke-2 dan ke-3. */
    val brandGradient: List<Color> = listOf(Color(0xFF0F78D4), Color(0xFF0D74CE), Color(0xFF0A5CA8))

    /** Warna cahaya aksen untuk bayangan berwarna tombol solid. */
    val brandGlow: Color = Color(0xFF0D74CE).copy(alpha = if (isDark) 0.55f else 0.45f)

    /** Gradien halus latar halaman gelap (atas sedikit lebih terang) — opsional untuk layar. */
    val pageGradient: List<Color> = if (isDark) listOf(Color(0xFF0B0E13), Color(0xFF050608)) else listOf(Color(0xFFF7F9FC), Color(0xFFF1F4F8))
}

internal val TgColorsLight = TgColors(false, TgPremiumPalette.lightTints(), TgPremiumPalette.lightShadows, TgPremiumPalette.lightShadows[2], TgPremiumPalette.lightPage)
internal val TgColorsDark = TgColors(true, TgPremiumPalette.darkTints(), TgPremiumPalette.darkShadows, TgPremiumPalette.darkShadows[2], TgPremiumPalette.darkPage)

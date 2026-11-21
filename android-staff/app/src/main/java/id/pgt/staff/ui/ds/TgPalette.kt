package id.pgt.staff.ui.ds

import androidx.compose.ui.graphics.Color

/*
 * Palet PREMIUM 1.6.0 — menggantikan neutral/accent/gray Tamagui (abu datar) dengan netral
 * "slate" dingin yang kaya (ink kebiruan, tidak pernah #000), selaras dengan aksen brand
 * #0D74CE. Tema per level (base/surface1/surface2/solid) dibangun dengan template yang sama
 * dengan generator Tamagui v5 (lihat TgGenerated.kt) sehingga semua komponen tetap konsisten.
 * Warna lain (blue/red/green/…) tetap dari TgGenerated; hanya `solid` biru gelap diganti
 * ke biru brand agar identitas sama di terang & gelap.
 * Kontras diverifikasi skrip scratchpad/ds-fonts/contrast.py (≥4.5:1 untuk teks).
 */

private fun hex(vararg v: Long) = v.map { Color(it) }

private fun a(c: Color, alpha: Float) = c.copy(alpha = alpha)

/** Template level tema skema terang (p = palet 12 langkah, indeks 1-based lewat [get]). */
private class P(val p: List<Color>) { operator fun get(n: Int) = p[n - 1] }

private fun lightBase(p: P) = TgThemeColors(p[2], p[1], p[3], p[3], p[4], p[3], p[5], p[4], p[12], p[12], p[12], a(p[12], 0.8f), p[9], a(p[6], 0.6f))
private fun lightS1(p: P) = TgThemeColors(p[3], p[2], p[4], p[5], p[5], p[4], p[6], p[5], p[11], p[11], p[11], p[12], p[9], a(p[6], 0.6f))
private fun lightS2(p: P) = TgThemeColors(p[4], p[3], p[5], p[7], p[6], p[5], p[7], p[6], p[11], p[11], p[11], p[12], p[9], a(p[6], 0.6f))
private fun lightSolid(p: P) = TgThemeColors(p[11], p[12], p[10], p[10], p[9], p[10], p[8], p[9], p[1], p[1], p[1], a(p[1], 0.8f), p[4], a(p[6], 0.6f))

private fun darkBase(p: P) = TgThemeColors(p[2], p[3], p[1], p[3], p[4], p[5], p[3], p[4], p[12], a(p[12], 0.8f), p[12], p[11], p[9], a(p[6], 0.6f))
private fun darkS1(p: P) = TgThemeColors(p[3], p[4], p[2], p[5], p[5], p[6], p[4], p[5], p[11], p[12], p[11], p[10], p[9], a(p[6], 0.6f))
private fun darkS2(p: P) = TgThemeColors(p[4], p[5], p[3], p[7], p[6], p[7], p[5], p[6], p[11], p[12], p[11], p[10], p[9], a(p[6], 0.6f))
private fun darkSolid(p: P) = TgThemeColors(p[11], p[10], p[12], p[10], p[9], p[8], p[10], p[9], p[1], a(p[1], 0.8f), p[1], p[2], p[4], a(p[6], 0.6f))

internal object TgPremiumPalette {
    // ── Netral slate ────────────────────────────────────────────────────────
    /** Terang: p1/p2 putih (kartu), p12 = ink #0D1220. Halaman memakai [lightPage]. */
    val lightNeutralP = hex(
        0xFFFFFFFF, 0xFFFFFFFF, 0xFFF2F4F7, 0xFFE7EAF0, 0xFFDDE1E8, 0xFFCED4DD,
        0xFFB7BFCB, 0xFF8E97A6, 0xFF646D7E, 0xFF4F5767, 0xFF2A3140, 0xFF0D1220,
    )
    /** Gelap: hitam pekat kebiruan, surface naik bertahap. Halaman memakai [darkPage]. */
    val darkNeutralP = hex(
        0xFF0A0C10, 0xFF111419, 0xFF171B21, 0xFF1F242B, 0xFF272D35, 0xFF323942,
        0xFF444C57, 0xFF5E6773, 0xFF7C8592, 0xFFA3ABB7, 0xFFCDD3DC, 0xFFF3F5F9,
    )
    /** Abu (teks sekunder = gray11). */
    val lightGrayP = hex(
        0xFFFCFCFD, 0xFFF8F9FB, 0xFFF0F2F5, 0xFFE8EBF0, 0xFFE0E4EA, 0xFFD7DCE3,
        0xFFCBD1DA, 0xFFB4BCC8, 0xFF8A93A2, 0xFF7F8897, 0xFF566070, 0xFF1C212B,
    )
    val darkGrayP = hex(
        0xFF0E1014, 0xFF14171C, 0xFF1A1E24, 0xFF21252C, 0xFF282D35, 0xFF323840,
        0xFF3F4650, 0xFF59616C, 0xFF69717D, 0xFF78808C, 0xFFA9B1BC, 0xFFEDF0F4,
    )

    val lightPage = Color(0xFFF4F6F9)
    val darkPage = Color(0xFF050608)

    val lightNeutral = P(lightNeutralP).let { TgTintSet(it.p, lightBase(it), lightS1(it), lightS2(it), lightBase(P(darkNeutralP))) }
    val lightAccent = P(darkNeutralP).let { d -> lightBase(d).let { b -> TgTintSet(d.p, b, b, b, lightBase(P(lightNeutralP))) } }
    val lightGray = P(lightGrayP).let { TgTintSet(it.p, lightBase(it), lightS1(it), lightS2(it), lightSolid(it)) }

    val darkNeutral = P(darkNeutralP).let { TgTintSet(it.p, darkBase(it), darkS1(it), darkS2(it), darkBase(P(lightNeutralP))) }
    val darkAccent = P(lightNeutralP).let { l -> darkBase(l).let { b -> TgTintSet(l.p, b, b, b, darkBase(P(darkNeutralP))) } }
    val darkGray = P(darkGrayP).let { TgTintSet(it.p, darkBase(it), darkS1(it), darkS2(it), darkSolid(it)) }

    // ── Biru brand #0D74CE juga di skema gelap (teks putih 4.9:1) ─────────────
    private val brand = Color(0xFF0D74CE)
    private val brandHover = Color(0xFF1A82DC)
    private val brandPress = Color(0xFF0A62B0)
    val darkBlue = TgGen.darkBlue.let { b ->
        TgTintSet(
            b.palette, b.base, b.surface1, b.surface2,
            TgThemeColors(
                brand, brandHover, brandPress, brandHover,
                Color(0xFF2A8BE0), brandHover, brandPress, Color(0xFF2A8BE0),
                Color.White, Color.White, Color.White, Color(0xCCFFFFFF),
                Color(0xFFC2E5FF), Color(0x993D9EFF),
            ),
        )
    }

    /** Bayangan ber-tint navy (terang) / hitam (gelap), alpha bertingkat shadow1…8. */
    private fun tinted(rgb: Long, alphas: IntArray) = alphas.map { Color((it.toLong() shl 24) or rgb) }
    val lightShadows = tinted(0x0B1530, intArrayOf(0x0A, 0x14, 0x1F, 0x38, 0x54, 0x70, 0x99, 0xBF))
    val darkShadows = tinted(0x000000, intArrayOf(0x26, 0x3B, 0x54, 0x73, 0xA6, 0xCC, 0xE6, 0xFF))

    fun lightTints(): List<TgTintSet> = TgGen.lightTints.toMutableList().also {
        it[TgTint.Neutral.ordinal] = lightNeutral
        it[TgTint.Accent.ordinal] = lightAccent
        it[TgTint.Gray.ordinal] = lightGray
    }

    fun darkTints(): List<TgTintSet> = TgGen.darkTints.toMutableList().also {
        it[TgTint.Neutral.ordinal] = darkNeutral
        it[TgTint.Accent.ordinal] = darkAccent
        it[TgTint.Gray.ordinal] = darkGray
        it[TgTint.Blue.ordinal] = darkBlue
    }
}

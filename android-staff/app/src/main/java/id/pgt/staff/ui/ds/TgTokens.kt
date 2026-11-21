package id.pgt.staff.ui.ds

import androidx.compose.runtime.Immutable
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp

/*
 * Token skala Tamagui config v5 (code/core/themes/src/v5-tokens.ts).
 * Nilai px web = dp di Android. Semua nilai konstan → dibaca tanpa recomposition.
 */

/** `size` token: tinggi kontrol per tingkat ($0.25 … $20). */
@Immutable
object TgSize {
    val s0 = 0.dp
    val s0_25 = 2.dp
    val s0_5 = 4.dp
    val s0_75 = 8.dp
    val s1 = 20.dp
    val s1_5 = 24.dp
    val s2 = 28.dp
    val s2_5 = 32.dp
    val s3 = 36.dp
    val s3_5 = 40.dp
    val s4 = 44.dp
    val s4_5 = 48.dp
    val s5 = 52.dp
    val s6 = 64.dp
    val s7 = 74.dp
    val s8 = 84.dp
    val s9 = 94.dp
    val s10 = 104.dp
    val s11 = 124.dp
    val s12 = 144.dp
    val s13 = 164.dp
    val s14 = 184.dp
    val s15 = 204.dp
    val s16 = 224.dp

    /** Target sentuh minimum aksesibilitas (bukan token Tamagui). */
    val touch = 48.dp
}

/**
 * `space` token = sizeToSpace(size) (code/core/themes/src/utils.ts):
 * ≤16 → round(v·0.333), selebihnya floor(v·0.7 − 12).
 */
@Immutable
object TgSpace {
    val s0 = 0.dp
    val s0_25 = 0.5.dp
    val s0_5 = 1.dp
    val s0_75 = 1.5.dp
    val s1 = 2.dp
    val s1_5 = 4.dp
    val s2 = 7.dp
    val s2_5 = 10.dp
    val s3 = 13.dp
    val s3_5 = 16.dp
    val s4 = 18.dp
    val s4_5 = 21.dp
    val s5 = 24.dp
    val s6 = 32.dp
    val s7 = 39.dp
    val s8 = 46.dp
    val s9 = 53.dp
    val s10 = 60.dp

    /** Alias `$true` (= $4) seperti konvensi Tamagui. */
    val true_ = s4

    /** Premium 1.6.0: padding kartu (20dp). */
    val cardPadding = 20.dp
    /** Premium 1.6.0: tepi konten layar (sama di semua layar, 20dp). */
    val screenEdge = 20.dp
    /** Premium 1.6.0: jarak antar kartu (12dp). */
    val cardGap = 12.dp
}

/** `radius` token v5. */
@Immutable
object TgRadius {
    val r0 = 0.dp
    val r1 = 3.dp
    val r2 = 5.dp
    val r3 = 7.dp
    val r4 = 9.dp
    val r5 = 10.dp
    val r6 = 16.dp
    val r7 = 19.dp
    val r8 = 22.dp
    val r9 = 26.dp
    val r10 = 34.dp
    val r11 = 42.dp
    val r12 = 50.dp
    val full = 1000.dp

    /** Premium 1.6.0: radius kartu (20dp) — lebih lega dari r5. */
    val card = 20.dp
    /** Premium 1.6.0: dialog/sheet/toast (28dp). */
    val panel = 28.dp
    /** Premium 1.6.0: kontrol (tombol/input) default (12dp). */
    val control = 12.dp
}

/** `zIndex` token v5 (untuk Modifier.zIndex). */
@Immutable
object TgZIndex {
    const val z0 = 0f
    const val z1 = 100f
    const val z2 = 200f
    const val z3 = 300f
    const val z4 = 400f
    const val z5 = 500f
}

/**
 * Ukuran kontrol $2…$6 gaya Tamagui (tinggi = token `size`, radius = token `radius`
 * setingkat, padding horisontal = token `space` satu tingkat di bawah, font = token
 * font setingkat) — pola `getButtonSized` Tamagui. Default = $4 (44dp).
 * Catatan: `defaultSizing` v5 (code/core/config/src/v5-base.ts:50-99) memakai skala
 * xs…xl 24–48px; skala $ dipakai karena lebih dekat ke tampilan docs & target sentuh.
 */
enum class TgControlSize(
    val height: Dp,
    val paddingH: Dp,
    val gap: Dp,
    val radius: Dp,
    val icon: Dp,
    /** Sisi kotak (checkbox/radio) dan tinggi track switch. */
    val square: Dp,
    internal val fontStep: Int,
    /**
     * Premium 1.6.0: tinggi VISUAL tombol (lebih ramping dari [height]); area sentuh tetap >=48dp
     * lewat minimumInteractiveComponentSize. Input/select tetap memakai [height].
     */
    val buttonHeight: Dp,
) {
    S2(TgSize.s2, TgSpace.s2, TgSpace.s1_5, TgRadius.r3, 12.dp, 18.dp, 2, 28.dp),
    S3(TgSize.s3, TgSpace.s2_5, TgSpace.s1_5, TgRadius.r4, 14.dp, 20.dp, 3, 34.dp),
    S4(TgSize.s4, TgSpace.s3_5, TgSpace.s2, TgRadius.control, 16.dp, 22.dp, 4, 40.dp),
    S5(TgSize.s5, TgSpace.s4, TgSpace.s2, 14.dp, 18.dp, 26.dp, 5, 46.dp),
    S6(TgSize.s6, TgSpace.s5, TgSpace.s2_5, TgRadius.r6, 22.dp, 30.dp, 6, 56.dp),
}

/** Token gerak premium (taste: ease-out tanpa overshoot untuk UI; spring lembut untuk indikator/entrance). */
object TgEase {
    /** UI step (warna/press): cubic-bezier(.2,.8,.2,1). */
    val standard = androidx.compose.animation.core.CubicBezierEasing(0.2f, 0.8f, 0.2f, 1f)
    /** Entrance yang mengendap: cubic-bezier(.22,1,.36,1). */
    val enter = androidx.compose.animation.core.CubicBezierEasing(0.22f, 1f, 0.36f, 1f)
    const val PRESS = 90
    const val IN = 150
    const val OUT = 120
    const val SLIDE = 240
    const val PANEL = 200
}

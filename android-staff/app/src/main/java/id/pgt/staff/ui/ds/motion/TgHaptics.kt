package id.pgt.staff.ui.ds.motion

import androidx.compose.runtime.Composable
import androidx.compose.runtime.Stable
import androidx.compose.runtime.remember
import androidx.compose.ui.hapticfeedback.HapticFeedback
import androidx.compose.ui.hapticfeedback.HapticFeedbackType
import androidx.compose.ui.platform.LocalHapticFeedback

/**
 * Haptik ringan & konsisten. `tick` = pilihan/tab/segmen berubah; `confirm` = aksi berhasil
 * (absen tercatat, simpan); `reject` = gagal/validasi; `longPress` = buka menu konteks.
 * Sistem sendiri menghormati setelan getar pengguna.
 */
@Stable
class TgHaptics internal constructor(private val haptic: HapticFeedback) {
    fun tick() = haptic.performHapticFeedback(HapticFeedbackType.SegmentTick)
    fun confirm() = haptic.performHapticFeedback(HapticFeedbackType.Confirm)
    fun reject() = haptic.performHapticFeedback(HapticFeedbackType.Reject)
    fun longPress() = haptic.performHapticFeedback(HapticFeedbackType.LongPress)
}

@Composable
fun rememberTgHaptics(): TgHaptics {
    val h = LocalHapticFeedback.current
    return remember(h) { TgHaptics(h) }
}

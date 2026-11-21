package id.pgt.staff.ui.preview

import androidx.compose.runtime.Composable

/**
 * Daftar entri galeri preview layar (build debug saja, lihat [PreviewGallery]).
 * Nama = kunci untuk `adb shell am start -n id.pgt.staff.debug/id.pgt.staff.MainActivity --es preview <nama>`.
 *
 * Gabungan preview semua area (nama unik `<area>-<layar>-<state>`).
 */
object PreviewRegistry {
    val all: List<Pair<String, @Composable () -> Unit>> by lazy {
        AuthPreviews.all + AbsenPreviews.all + HrisPreviews.all + EnginePreviews.all
    }
}

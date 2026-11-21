package id.pgt.staff.ui.preview

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.statusBars
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgEmptyState
import id.pgt.staff.ui.ds.TgListItem
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTopBar
import id.pgt.staff.ui.ds.TgYGroup
import id.pgt.staff.ui.theme.StaffTheme

/**
 * Galeri preview layar (HANYA build debug; dipanggil dari `StaffTheme`).
 * - `--es preview <nama>` → satu entri [PreviewRegistry] full-screen, dibungkus `StaffTheme(dark)`.
 * - `--es preview list` → daftar nama (ketuk untuk membuka).
 * - `--es preview_theme dark` → tema gelap.
 */
@Composable
fun PreviewGallery(name: String, dark: Boolean) {
    var current by remember { mutableStateOf(name) }
    var isDark by remember { mutableStateOf(dark) }
    val entry = remember(current) { PreviewRegistry.all.firstOrNull { it.first == current } }
    StaffTheme(isDark) {
        Box(Modifier.fillMaxSize().background(TgTheme.colors.page)) {
            if (current != "list" && entry != null) {
                entry.second()
            } else {
                PreviewList(
                    missing = current.takeIf { it != "list" },
                    dark = isDark,
                    onToggleTheme = { isDark = !isDark },
                    onOpen = { current = it },
                )
            }
        }
    }
}

@Composable
private fun PreviewList(missing: String?, dark: Boolean, onToggleTheme: () -> Unit, onOpen: (String) -> Unit) {
    Column(Modifier.fillMaxSize()) {
        TgTopBar(
            "Preview layar",
            subtitle = "${PreviewRegistry.all.size} entri · " + if (dark) "gelap" else "terang",
            large = true,
            insets = WindowInsets.statusBars,
            actions = { TgButton(if (dark) "Terang" else "Gelap", onToggleTheme, size = TgControlSize.S3) },
        )
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(TgSpace.s4).navigationBarsPadding()) {
            if (missing != null) {
                TgEmptyState("Preview \"$missing\" tidak ditemukan", body = "Pilih salah satu nama di bawah.")
            }
            if (PreviewRegistry.all.isEmpty()) {
                TgEmptyState("Registry kosong", body = "PreviewRegistry.all belum diisi.")
            } else {
                TgYGroup {
                    PreviewRegistry.all.forEach { (n, _) ->
                        item { TgListItem(n, chevron = true, onClick = { onOpen(n) }) }
                    }
                }
            }
        }
    }
}

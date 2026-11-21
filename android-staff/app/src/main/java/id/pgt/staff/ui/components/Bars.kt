package id.pgt.staff.ui.components

import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.WindowInsetsSides
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.only
import androidx.compose.foundation.layout.systemBars
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgTopBar

/** Judul tab utama = [TgTopBar] besar (inset atas sudah ditangani Scaffold induk). */
@Composable
fun TabHeader(title: String, subtitle: String? = null, actions: @Composable RowScope.() -> Unit = {}) {
    TgTopBar(title = title, subtitle = subtitle, large = true, actions = actions)
}

/** Top bar layar turunan = [TgTopBar] dengan tombol kembali + inset status bar. */
@Composable
fun BackTopBar(title: String, onBack: () -> Unit, subtitle: String? = null, actions: @Composable RowScope.() -> Unit = {}) {
    TgTopBar(
        title = title,
        subtitle = subtitle,
        onBack = onBack,
        insets = WindowInsets.systemBars.only(WindowInsetsSides.Top + WindowInsetsSides.Horizontal),
        actions = actions,
    )
}

/** Isi kartu dari resource: skeleton kecil saat muat, pesan + coba lagi saat gagal. */
@Composable
fun <T> ResourceCard(vm: ResourceViewModel<T>, title: String? = null, content: @Composable (T) -> Unit) {
    val state by vm.state.collectAsStateWithLifecycle()
    when (val s = state) {
        UiState.Loading -> AppCard {
            SkeletonBlock(Modifier.fillMaxWidth(0.4f), 18.dp)
            Spacer(Modifier.height(12.dp))
            SkeletonBlock(height = 40.dp)
        }
        is UiState.Error -> AppCard {
            if (title != null) Text(title, style = TgTheme.type.heading(5), color = TgTheme.colors.color)
            Text(s.message, style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted)
            Spacer(Modifier.height(8.dp))
            TgButton("Coba lagi", { vm.load() }, theme = TgTint.Blue, variant = TgButtonVariant.Outlined, size = TgControlSize.S3)
        }
        is UiState.Content -> content(s.data)
    }
}

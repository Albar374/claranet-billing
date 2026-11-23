package id.pgt.pelanggan.ui.common

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.outlined.CloudOff
import androidx.compose.material.icons.outlined.Inbox
import androidx.compose.material.icons.outlined.Construction
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.Stable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.foundation.layout.RowScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.safeCall
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Job
import kotlinx.coroutines.launch

// ── Status muat ─────────────────────────────────────────────────────────────
@Composable
fun LoadingBox(modifier: Modifier = Modifier.fillMaxSize()) {
    Box(modifier.padding(24.dp), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
}

@Composable
fun ErrorBox(message: String, retry: (() -> Unit)? = null, modifier: Modifier = Modifier.fillMaxSize()) {
    CenterMessage(Icons.Outlined.CloudOff, message, modifier) {
        if (retry != null) {
            Spacer(Modifier.height(16.dp))
            Button(onClick = retry) { Text("Coba lagi") }
        }
    }
}

@Composable
fun EmptyBox(message: String = "Belum ada data.", icon: ImageVector = Icons.Outlined.Inbox, modifier: Modifier = Modifier.fillMaxSize()) {
    CenterMessage(icon, message, modifier)
}

@Composable
private fun CenterMessage(icon: ImageVector, message: String, modifier: Modifier, extra: @Composable ColumnScope.() -> Unit = {}) {
    Column(
        modifier.padding(32.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center,
    ) {
        Icon(icon, null, Modifier.size(48.dp), tint = MaterialTheme.colorScheme.onSurfaceVariant)
        Spacer(Modifier.height(12.dp))
        Text(message, textAlign = TextAlign.Center, color = MaterialTheme.colorScheme.onSurfaceVariant)
        extra()
    }
}

/** Placeholder layar yang belum dibuat. */
@Composable
fun ComingSoon(title: String, nav: NavController? = null) {
    AppScaffold(title, nav) { pad ->
        Box(Modifier.fillMaxSize().padding(pad), contentAlignment = Alignment.Center) {
            CenterMessage(Icons.Outlined.Construction, "Segera hadir", Modifier)
        }
    }
}

// ── Kerangka layar ─────────────────────────────────────────────────────────
/**
 * Scaffold + TopAppBar standar. [nav] != null → tombol kembali. Dipakai semua layar fitur
 * (bottom nav & inset bawah sudah diurus AppNav).
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun AppScaffold(
    title: String,
    nav: NavController? = null,
    showBack: Boolean = nav?.previousBackStackEntry != null,
    actions: @Composable RowScope.() -> Unit = {},
    floatingActionButton: @Composable () -> Unit = {},
    content: @Composable (PaddingValues) -> Unit,
) {
    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text(title, fontWeight = FontWeight.SemiBold) },
                navigationIcon = {
                    if (showBack && nav != null) IconButton(onClick = { nav.popBackStack() }) {
                        Icon(Icons.AutoMirrored.Filled.ArrowBack, "Kembali")
                    }
                },
                actions = actions,
            )
        },
        floatingActionButton = floatingActionButton,
        containerColor = MaterialTheme.colorScheme.background,
        content = content,
    )
}

/** Tarik-untuk-muat-ulang. Konten di dalamnya harus bisa di-scroll (LazyColumn / verticalScroll). */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun RefreshBox(refreshing: Boolean, onRefresh: () -> Unit, modifier: Modifier = Modifier, content: @Composable BoxScope.() -> Unit) {
    PullToRefreshBox(isRefreshing = refreshing, onRefresh = onRefresh, modifier = modifier, content = content)
}

/** Kartu putih membulat standar. */
@Composable
fun SectionCard(modifier: Modifier = Modifier, onClick: (() -> Unit)? = null, content: @Composable ColumnScope.() -> Unit) {
    val colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)
    val shape = RoundedCornerShape(16.dp)
    if (onClick != null) {
        Card(onClick = onClick, modifier = modifier.fillMaxWidth(), shape = shape, colors = colors,
            elevation = CardDefaults.cardElevation(1.dp)) { Column(Modifier.padding(16.dp), content = content) }
    } else {
        Card(modifier = modifier.fillMaxWidth(), shape = shape, colors = colors,
            elevation = CardDefaults.cardElevation(1.dp)) { Column(Modifier.padding(16.dp), content = content) }
    }
}

// ── Badge status ───────────────────────────────────────────────────────────
/** Label & warna untuk status pelanggan/tagihan/tiket dari server. */
fun statusStyle(status: String?): Triple<String, Color, Color> {
    val s = status?.lowercase().orEmpty()
    val (pair, label) = when (s) {
        "active", "aktif" -> StatusColors.success to "Aktif"
        "paid", "lunas" -> StatusColors.success to "Lunas"
        "resolved", "closed", "selesai", "done" -> StatusColors.success to "Selesai"
        "unpaid", "belum_bayar" -> StatusColors.warning to "Belum dibayar"
        "pending", "waiting", "menunggu" -> StatusColors.warning to "Menunggu"
        "open", "baru", "new" -> StatusColors.info to "Dibuka"
        "in_progress", "progress", "proses", "on_progress", "assigned" -> StatusColors.info to "Diproses"
        "overdue", "jatuh_tempo" -> StatusColors.danger to "Jatuh tempo"
        "isolir", "isolated", "suspended", "suspend", "blocked" -> StatusColors.danger to "Terisolir"
        "inactive", "nonaktif", "terminated", "cancelled", "canceled", "batal" -> StatusColors.neutral to
            (if (s.startsWith("cancel") || s == "batal") "Dibatalkan" else "Nonaktif")
        else -> StatusColors.neutral to (status?.replace('_', ' ')?.replaceFirstChar { it.uppercase() } ?: "-")
    }
    return Triple(label, pair.first, pair.second)
}

@Composable
fun StatusBadge(status: String?, modifier: Modifier = Modifier, label: String? = null) {
    val (text, bg, fg) = statusStyle(status)
    Text(
        label ?: text,
        modifier = modifier.background(bg, RoundedCornerShape(50)).padding(horizontal = 10.dp, vertical = 3.dp),
        color = fg, style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.SemiBold,
    )
}

// ── Pemuat data ────────────────────────────────────────────────────────────
/**
 * Pemuat data sederhana untuk layar: `val l = rememberLoader { BillingApi.invoices() }`.
 * [result] null = memuat pertama kali; [refreshing] = muat ulang (data lama tetap tampil).
 */
@Stable
class Loader<T>(private val scope: CoroutineScope, private val load: suspend () -> T) {
    var result by mutableStateOf<ApiResult<T>?>(null)
        private set
    var refreshing by mutableStateOf(false)
        private set
    private var job: Job? = null

    fun reload(silent: Boolean = result != null) {
        job?.cancel()
        refreshing = silent
        if (!silent) result = null
        job = scope.launch {
            val r = safeCall { load() }
            // Muat ulang gagal tapi data lama ada → tetap tampilkan data lama.
            if (!(r is ApiResult.Error && result is ApiResult.Success && silent)) result = r
            refreshing = false
        }
    }
}

@Composable
fun <T> rememberLoader(vararg keys: Any?, load: suspend () -> T): Loader<T> {
    val scope = rememberCoroutineScope()
    val loader = remember(*keys) { Loader(scope, load) }
    LaunchedEffect(loader) { loader.reload(silent = false) }
    return loader
}

/** Tampilkan [result]: memuat → [LoadingBox], error → [ErrorBox] (retry), sukses → [content]. */
@Composable
fun <T> ResultView(result: ApiResult<T>?, retry: () -> Unit, modifier: Modifier = Modifier.fillMaxSize(), content: @Composable (T) -> Unit) {
    when (result) {
        null -> LoadingBox(modifier)
        is ApiResult.Error -> Box(modifier.verticalScroll(rememberScrollState())) { ErrorBox(result.message, retry, Modifier.fillMaxWidth().padding(top = 48.dp)) }
        is ApiResult.Success -> content(result.data)
    }
}

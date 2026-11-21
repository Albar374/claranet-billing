package id.pgt.staff.ui.components

import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.material3.pulltorefresh.PullToRefreshDefaults
import androidx.compose.material3.pulltorefresh.rememberPullToRefreshState
import androidx.compose.ui.Alignment
import id.pgt.staff.ui.ds.TgTheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Modifier
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.compose.viewModel
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

/** State satu layar data: Loading → Content / Error. `refreshing` = muat ulang dengan data lama tetap tampil. */
sealed interface UiState<out T> {
    data object Loading : UiState<Nothing>
    data class Content<T>(val data: T, val refreshing: Boolean = false) : UiState<T>
    data class Error(val message: String) : UiState<Nothing>
}

/** ViewModel generik untuk layar "muat data dari API" — bertahan saat rotasi layar. */
class ResourceViewModel<T>(private val loader: suspend () -> T) : ViewModel() {
    private val _state = MutableStateFlow<UiState<T>>(UiState.Loading)
    val state: StateFlow<UiState<T>> = _state.asStateFlow()
    private var job: Job? = null
    val errors = kotlinx.coroutines.flow.MutableSharedFlow<String>(extraBufferCapacity = 1)

    init { load() }

    fun load(silent: Boolean = false) {
        job?.cancel()
        val current = _state.value
        _state.value = if (current is UiState.Content) current.copy(refreshing = !silent) else UiState.Loading
        job = viewModelScope.launch {
            _state.value = try {
                UiState.Content(loader())
            } catch (e: kotlinx.coroutines.CancellationException) {
                throw e
            } catch (e: Exception) {
                if (current is UiState.Content) {
                    // Data lama tetap tampil; pesan error lewat snackbar layar.
                    if (!silent) errors.tryEmit(e.message ?: "Gagal memuat data.")
                    current.copy(refreshing = false)
                } else UiState.Error(e.message ?: "Gagal memuat data.")
            }
        }
    }

    /** Polling ringan (mis. live feed HR) selama layar terlihat. */
    fun poll(intervalMs: Long) = viewModelScope.launch {
        while (true) { delay(intervalMs); if (job?.isActive != true) load(silent = true) }
    }
}

@Composable
fun <T> rememberResource(key: String, loader: suspend () -> T): ResourceViewModel<T> =
    viewModel(key = key) { ResourceViewModel(loader) }

/**
 * Menampilkan state resource: skeleton saat muat awal, error + coba lagi, atau konten
 * dengan tarik-untuk-muat-ulang. [scrollable] = bungkus konten dengan scroll vertikal.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun <T> ResourceContent(
    vm: ResourceViewModel<T>,
    modifier: Modifier = Modifier,
    scrollable: Boolean = false,
    skeletonCards: Int = 3,
    content: @Composable (T) -> Unit,
) {
    val state by vm.state.collectAsStateWithLifecycle()
    when (val s = state) {
        UiState.Loading -> LoadingSkeleton(modifier, skeletonCards)
        is UiState.Error -> Box(modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
            ErrorState(s.message, onRetry = { vm.load() })
        }
        is UiState.Content -> {
            val ptr = rememberPullToRefreshState()
            val c = TgTheme.colors
            PullToRefreshBox(
                isRefreshing = s.refreshing,
                onRefresh = { vm.load() },
                modifier = modifier.fillMaxSize(),
                state = ptr,
                indicator = {
                    // Indikator gaya Tamagui: lingkaran `background`, spinner `$color`.
                    PullToRefreshDefaults.Indicator(
                        state = ptr,
                        isRefreshing = s.refreshing,
                        modifier = Modifier.align(Alignment.TopCenter),
                        containerColor = c.background,
                        color = c.color,
                    )
                },
            ) {
                if (scrollable) Box(Modifier.fillMaxSize().verticalScroll(rememberScrollState())) { content(s.data) }
                else content(s.data)
            }
        }
    }
}

/** Muat ulang diam-diam saat layar kembali terlihat (mis. setelah absen / kembali dari detail). */
@Composable
fun RefreshOnResume(vararg vms: ResourceViewModel<*>?) {
    val first = androidx.compose.runtime.remember { booleanArrayOf(true) }
    androidx.lifecycle.compose.LifecycleResumeEffect(Unit) {
        if (!first[0]) vms.forEach { it?.load(silent = true) }
        first[0] = false
        onPauseOrDispose { }
    }
}

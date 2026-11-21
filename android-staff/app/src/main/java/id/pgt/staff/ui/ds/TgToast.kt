package id.pgt.staff.ui.ds

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.spring
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.scaleIn
import androidx.compose.animation.slideInVertically
import androidx.compose.animation.slideOutVertically
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.Stable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.CompletableDeferred
import kotlinx.coroutines.TimeoutCancellationException
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.coroutines.withTimeout

/** Isi satu toast. [tone] = tema warna ikon (Neutral = tanpa ikon). */
class TgToastData internal constructor(
    val title: String,
    val message: String?,
    val tone: TgTint,
    val actionLabel: String?,
    internal val result: CompletableDeferred<Boolean>,
)

/**
 * State toast (antre satu per satu). Pakai dari coroutine:
 * `scope.launch { toast.show("Tersimpan", tone = TgTint.Green) }` → true bila aksi ditekan.
 */
@Stable
class TgToastState {
    var current by mutableStateOf<TgToastData?>(null)
        private set
    private val mutex = Mutex()

    suspend fun show(
        title: String,
        message: String? = null,
        tone: TgTint = TgTint.Neutral,
        actionLabel: String? = null,
        durationMs: Long = if (actionLabel != null) 6000 else 3500,
    ): Boolean = mutex.withLock {
        val data = TgToastData(title, message, tone, actionLabel, CompletableDeferred())
        current = data
        try {
            withTimeout(durationMs) { data.result.await() }
        } catch (e: TimeoutCancellationException) {
            false
        } finally {
            current = null
        }
    }

    fun dismiss(action: Boolean = false) { current?.result?.complete(action) }
}

@Composable
fun rememberTgToastState(): TgToastState = remember { TgToastState() }

/** Toast global opsional (disediakan host level aplikasi). */
val LocalTgToast = staticCompositionLocalOf<TgToastState?> { null }

/**
 * Host toast gaya Tamagui: kartu `background` radius $6, border, bayangan md, muncul
 * dari atas (posisi default native Tamagui). Letakkan di dalam Box layar paling luar.
 */
@Composable
fun BoxScope.TgToastHost(state: TgToastState, modifier: Modifier = Modifier, bottom: Boolean = false) {
    val data = state.current
    AnimatedVisibility(
        visible = data != null,
        modifier = modifier.align(if (bottom) Alignment.BottomCenter else Alignment.TopCenter)
            .let { if (bottom) it else it.statusBarsPadding() }
            .padding(TgSpace.s3_5),
        enter = slideInVertically(spring(dampingRatio = 0.8f, stiffness = 420f)) { if (bottom) it else -it } +
            fadeIn(tween(TgEase.PANEL)) + scaleIn(spring(dampingRatio = 0.8f, stiffness = 420f), initialScale = 0.92f),
        exit = slideOutVertically(tween(TgEase.PANEL, easing = TgEase.standard)) { if (bottom) it / 2 else -it / 2 } + fadeOut(tween(TgEase.OUT)),
    ) {
        val last = remember { mutableStateOf<TgToastData?>(null) }
        if (data != null) last.value = data
        last.value?.let { TgToastCard(it, onClose = { state.dismiss(false) }, onAction = { state.dismiss(true) }) }
    }
}

@Composable
private fun TgToastCard(data: TgToastData, onClose: () -> Unit, onAction: () -> Unit) {
    val c = TgTheme.colors
    val shape = RoundedCornerShape(TgRadius.card)
    val icon = when (data.tone) {
        TgTint.Green -> Icons.Outlined.CheckCircle
        TgTint.Red -> Icons.Outlined.ErrorOutline
        TgTint.Yellow, TgTint.Orange -> Icons.Outlined.WarningAmber
        TgTint.Neutral -> null
        else -> Icons.Outlined.Info
    }
    Row(
        Modifier.widthIn(max = 480.dp).fillMaxWidth()
            .tgShadow(TgTheme.shadow.md, shape)
            .clip(shape).background(c.glass.copy(alpha = if (c.isDark) 0.96f else 0.94f)).border(1.dp, c.glassBorder, shape)
            .tgTopHighlight(shape, c.highlight)
            .padding(start = TgSpace.s4, end = TgSpace.s1_5, top = TgSpace.s1_5, bottom = TgSpace.s1_5)
            .semantics { liveRegion = LiveRegionMode.Polite },
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(TgSpace.s3),
    ) {
        if (icon != null) TgIconTile(icon, theme = data.tone, size = 36.dp, shape = RoundedCornerShape(12.dp))
        Column(Modifier.weight(1f).padding(vertical = TgSpace.s2)) {
            Text(data.title, style = TgTheme.type.body(4).copy(fontWeight = FontWeight.SemiBold), color = c.color)
            if (!data.message.isNullOrBlank()) Text(data.message, style = TgTheme.type.body(2), color = c.color(11))
        }
        if (data.actionLabel != null) {
            TgButton(data.actionLabel, onAction, size = TgControlSize.S3, variant = TgButtonVariant.Default)
        }
        TgIconButton(Icons.Outlined.Close, "Tutup notifikasi", onClose, size = TgControlSize.S3, variant = TgButtonVariant.Chromeless)
    }
}

/** Pratinjau statis kartu toast (galeri). */
@Composable
internal fun TgToastPreview(title: String, message: String?, tone: TgTint, action: String? = null) {
    Box { TgToastCard(TgToastData(title, message, tone, action, CompletableDeferred()), {}, {}) }
}

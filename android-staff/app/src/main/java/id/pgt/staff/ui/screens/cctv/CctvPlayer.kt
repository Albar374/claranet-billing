package id.pgt.staff.ui.screens.cctv

import android.app.Activity
import android.content.Context
import android.content.ContextWrapper
import android.content.pm.ActivityInfo
import android.graphics.BitmapFactory
import android.view.ViewGroup
import androidx.annotation.OptIn
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Refresh
import androidx.compose.material.icons.outlined.VideocamOff
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.WindowInsetsControllerCompat
import androidx.lifecycle.compose.LifecycleStartEffect
import androidx.media3.common.MediaItem
import androidx.media3.common.MimeTypes
import androidx.media3.common.PlaybackException
import androidx.media3.common.Player
import androidx.media3.common.util.UnstableApi
import androidx.media3.datasource.HttpDataSource
import androidx.media3.exoplayer.ExoPlayer
import androidx.media3.ui.AspectRatioFrameLayout
import androidx.media3.ui.PlayerView
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgSpinner
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.currentCoroutineContext
import kotlinx.coroutines.delay
import kotlinx.coroutines.ensureActive
import kotlinx.coroutines.isActive
import kotlinx.coroutines.Job
import kotlinx.coroutines.withContext
import okhttp3.OkHttpClient
import okhttp3.Request
import java.io.BufferedInputStream
import java.io.ByteArrayOutputStream

/** Status pemutar untuk overlay & label. */
sealed interface CctvPlayState {
    data object Loading : CctvPlayState
    data object Playing : CctvPlayState
    data class Error(val message: String) : CctvPlayState
}

/** Jumlah percobaan sambung ulang otomatis sebelum menampilkan error + tombol coba lagi. */
private const val AUTO_RETRY = 3

/**
 * Pemutar HLS (Media3 ExoPlayer) untuk live & playback.
 * [source] mengembalikan URL ber-token; `force = true` = minta token baru (setelah 401).
 * [explain] dipanggil saat error untuk mendapat alasan dari mesin (mis. kamera tidak mengirim frame).
 */
@OptIn(UnstableApi::class)
@Composable
fun CctvHlsPlayer(
    key: Any,
    source: suspend (force: Boolean) -> String,
    modifier: Modifier = Modifier,
    controls: Boolean = false,
    muted: Boolean = true,
    live: Boolean = true,
    explain: (suspend () -> String?)? = null,
    onState: (CctvPlayState) -> Unit = {},
) {
    // Sumber berubah (kamera/kualitas/segmen) → pemutar dibuat ulang bersih.
    androidx.compose.runtime.key(key) { HlsPlayerInner(source, modifier, controls, muted, live, explain, onState) }
}

@OptIn(UnstableApi::class)
@Composable
private fun HlsPlayerInner(
    source: suspend (force: Boolean) -> String,
    modifier: Modifier,
    controls: Boolean,
    muted: Boolean,
    live: Boolean,
    explain: (suspend () -> String?)?,
    onState: (CctvPlayState) -> Unit,
) {
    val context = LocalContext.current
    val player = remember { ExoPlayer.Builder(context).build().apply { playWhenReady = true } }
    var state by remember { mutableStateOf<CctvPlayState>(CctvPlayState.Loading) }
    var attempt by remember { mutableIntStateOf(0) }
    var forceToken by remember { mutableStateOf(false) }
    var errors by remember { mutableIntStateOf(0) }
    val currentOnState by rememberUpdatedState(onState)
    val currentSource by rememberUpdatedState(source)
    val currentExplain by rememberUpdatedState(explain)

    fun update(s: CctvPlayState) { state = s; currentOnState(s) }

    DisposableEffect(player) { onDispose { player.release() } }
    LaunchedEffect(muted) { player.volume = if (muted) 0f else 1f }

    DisposableEffect(player) {
        val listener = object : Player.Listener {
            override fun onPlaybackStateChanged(playbackState: Int) {
                if (playbackState == Player.STATE_READY) { errors = 0; update(CctvPlayState.Playing) }
                else if (playbackState == Player.STATE_BUFFERING && state !is CctvPlayState.Playing) update(CctvPlayState.Loading)
            }

            override fun onPlayerError(error: PlaybackException) {
                if (error.errorCode == PlaybackException.ERROR_CODE_BEHIND_LIVE_WINDOW) {
                    player.seekToDefaultPosition(); player.prepare(); return
                }
                val http = generateSequence(error.cause) { it.cause }.filterIsInstance<HttpDataSource.InvalidResponseCodeException>().firstOrNull()
                forceToken = http?.responseCode == 401
                errors++
                attempt++
            }
        }
        player.addListener(listener)
        onDispose { player.removeListener(listener) }
    }

    LaunchedEffect(attempt) {
        if (attempt > 0) {
            if (errors > AUTO_RETRY) {
                val why = runCatching { currentExplain?.invoke() }.getOrNull()
                update(CctvPlayState.Error(why ?: "Stream kamera terputus. Periksa koneksi kamera lalu coba lagi."))
                return@LaunchedEffect
            }
            update(CctvPlayState.Loading)
            if (!forceToken) delay(2500L * errors)
        } else update(CctvPlayState.Loading)
        val url = try {
            currentSource(forceToken)
        } catch (e: Exception) {
            if (e is kotlinx.coroutines.CancellationException) throw e
            update(CctvPlayState.Error(e.message ?: "Gagal menyiapkan stream.")); return@LaunchedEffect
        }
        forceToken = false
        val item = MediaItem.Builder().setUri(url).setMimeType(MimeTypes.APPLICATION_M3U8).build()
        player.setMediaItem(item)
        player.prepare()
        player.playWhenReady = true
    }

    // Aplikasi ke latar belakang → jeda; kembali → live lompat ke posisi terbaru.
    LifecycleStartEffect(player) {
        if (live && player.mediaItemCount > 0) player.seekToDefaultPosition()
        player.play()
        onStopOrDispose { player.pause() }
    }

    Box(modifier.background(Color.Black), contentAlignment = Alignment.Center) {
        AndroidView(
            factory = { ctx ->
                PlayerView(ctx).apply {
                    layoutParams = ViewGroup.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT)
                    useController = controls
                    resizeMode = AspectRatioFrameLayout.RESIZE_MODE_FIT
                    setShutterBackgroundColor(android.graphics.Color.BLACK)
                    setShowBuffering(PlayerView.SHOW_BUFFERING_NEVER)
                    this.player = player
                }
            },
            update = { it.player = player; it.useController = controls },
            modifier = Modifier.fillMaxSize(),
        )
        PlayerOverlay(state, onRetry = { errors = 0; attempt++ })
    }
}

/** Overlay status: spinner saat memuat, pesan + tombol coba lagi saat error. */
@Composable
internal fun PlayerOverlay(state: CctvPlayState, onRetry: () -> Unit) {
    when (state) {
        CctvPlayState.Loading -> TgSpinner(color = Color.White)
        is CctvPlayState.Error -> Column(
            Modifier.fillMaxSize().background(Color.Black.copy(alpha = 0.7f)).padding(12.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(8.dp, Alignment.CenterVertically),
        ) {
            Icon(Icons.Outlined.VideocamOff, contentDescription = null, tint = Color.White, modifier = Modifier.size(28.dp))
            Text(state.message, color = Color.White, textAlign = TextAlign.Center, maxLines = 3)
            TgButton("Coba lagi", onRetry, size = TgControlSize.S3, iconLeft = Icons.Outlined.Refresh)
        }
        CctvPlayState.Playing -> Unit
    }
}

/**
 * Penampil MJPEG (multipart JPEG) — mode cadangan bila HLS gagal / kamera bertipe MJPEG.
 * Frame JPEG dipisah dari aliran dengan penanda SOI (FFD8) … EOI (FFD9).
 */
@Composable
fun CctvMjpegView(
    key: Any,
    client: OkHttpClient,
    source: suspend (force: Boolean) -> String,
    modifier: Modifier = Modifier,
    onState: (CctvPlayState) -> Unit = {},
) {
    var frame by remember(key) { mutableStateOf<ImageBitmap?>(null) }
    var state by remember(key) { mutableStateOf<CctvPlayState>(CctvPlayState.Loading) }
    var attempt by remember(key) { mutableIntStateOf(0) }
    val currentOnState by rememberUpdatedState(onState)

    LaunchedEffect(key, attempt) {
        var failures = 0
        var force = false
        while (currentCoroutineContext().isActive) {
            state = CctvPlayState.Loading; currentOnState(state)
            val result = runCatching {
                val url = source(force)
                force = false
                withContext(Dispatchers.IO) {
                    val call = client.newCall(Request.Builder().url(url).build())
                    currentCoroutineContext()[Job]?.invokeOnCompletion { call.cancel() }
                    call.execute().use { res ->
                        if (res.code == 401) { force = true; throw IllegalStateException("401") }
                        if (!res.isSuccessful) throw IllegalStateException("Stream MJPEG gagal (${res.code}).")
                        val input = BufferedInputStream(res.body!!.byteStream(), 64 * 1024)
                        val buf = ByteArrayOutputStream(256 * 1024)
                        var prev = -1
                        var inFrame = false
                        while (true) {
                            currentCoroutineContext().ensureActive()
                            val b = input.read()
                            if (b < 0) break
                            if (!inFrame) {
                                if (prev == 0xFF && b == 0xD8) { inFrame = true; buf.reset(); buf.write(0xFF); buf.write(0xD8) }
                            } else {
                                buf.write(b)
                                if (prev == 0xFF && b == 0xD9) {
                                    val bytes = buf.toByteArray()
                                    BitmapFactory.decodeByteArray(bytes, 0, bytes.size)?.let { bmp ->
                                        frame = bmp.asImageBitmap()
                                        if (state !is CctvPlayState.Playing) { state = CctvPlayState.Playing; currentOnState(state); failures = 0 }
                                    }
                                    inFrame = false
                                } else if (buf.size() > 8 * 1024 * 1024) inFrame = false
                            }
                            prev = b
                        }
                    }
                }
            }
            currentCoroutineContext().ensureActive()
            if (!force) failures++
            if (failures > AUTO_RETRY) {
                state = CctvPlayState.Error(result.exceptionOrNull()?.message?.takeIf { it != "401" } ?: "Stream kamera terputus.")
                currentOnState(state)
                break
            }
            if (!force) delay(2000L * failures)
        }
    }

    Box(modifier.background(Color.Black), contentAlignment = Alignment.Center) {
        frame?.let { Image(it, contentDescription = null, contentScale = ContentScale.Fit, modifier = Modifier.fillMaxSize()) }
        PlayerOverlay(if (state is CctvPlayState.Playing && frame == null) CctvPlayState.Loading else state, onRetry = { attempt++ })
    }
}

internal fun Context.findActivity(): Activity? {
    var c: Context? = this
    while (c is ContextWrapper) { if (c is Activity) return c; c = c.baseContext }
    return null
}

/** Mode layar penuh: lanskap + sembunyikan bar sistem. Dipulihkan saat keluar (bukan saat rotasi). */
@Composable
fun CctvFullscreenEffect(enabled: Boolean) {
    val activity = LocalContext.current.findActivity() ?: return
    DisposableEffect(enabled) {
        val window = activity.window
        val ctrl = WindowCompat.getInsetsController(window, window.decorView)
        if (enabled) {
            activity.requestedOrientation = ActivityInfo.SCREEN_ORIENTATION_SENSOR_LANDSCAPE
            ctrl.systemBarsBehavior = WindowInsetsControllerCompat.BEHAVIOR_SHOW_TRANSIENT_BARS_BY_SWIPE
            ctrl.hide(WindowInsetsCompat.Type.systemBars())
        }
        onDispose {
            if (enabled && !activity.isChangingConfigurations) {
                activity.requestedOrientation = ActivityInfo.SCREEN_ORIENTATION_UNSPECIFIED
                ctrl.show(WindowInsetsCompat.Type.systemBars())
            }
        }
    }
}

/** Layar tetap menyala selama melihat CCTV. */
@Composable
fun KeepScreenOn() {
    val view = LocalView.current
    DisposableEffect(view) {
        view.keepScreenOn = true
        onDispose { view.keepScreenOn = false }
    }
}

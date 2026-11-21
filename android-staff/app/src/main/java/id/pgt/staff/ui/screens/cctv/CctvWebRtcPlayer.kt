package id.pgt.staff.ui.screens.cctv

import android.annotation.SuppressLint
import android.content.Context
import android.graphics.Bitmap
import android.os.Handler
import android.os.Looper
import android.view.ViewGroup
import android.webkit.JavascriptInterface
import android.webkit.RenderProcessGoneDetail
import android.webkit.WebChromeClient
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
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
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.viewinterop.AndroidView
import androidx.lifecycle.compose.LifecycleStartEffect
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.delay
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import kotlinx.serialization.json.putJsonArray
import okhttp3.HttpUrl.Companion.toHttpUrlOrNull

/** Batas tunggu gambar pertama di JS (~6 dtk, +4 dtk bila sudah tersambung) dan pengaman Kotlin bila halaman macet. */
private const val RTC_FRAME_TIMEOUT_MS = 6000L
private const val RTC_WATCHDOG_MS = 13000L
/** Sambung ulang WebRTC setelah sempat tampil, sebelum menyerah ke HLS. */
private const val RTC_RECONNECTS = 2

@Volatile private var rtcHtml: String? = null

private fun loadRtcHtml(context: Context): String =
    rtcHtml ?: context.assets.open("cctv_webrtc.html").bufferedReader().use { it.readText() }.also { rtcHtml = it }

/** Origin (scheme://host[:port]/) dari URL gerbang → dipakai sebagai base halaman agar fetch same-origin. */
private fun originOf(url: String): String? =
    url.toHttpUrlOrNull()?.newBuilder()?.encodedPath("/")?.query(null)?.fragment(null)?.build()?.toString()

/**
 * Live WebRTC (go2rtc) di WebView: halaman aset `cctv_webrtc.html` membuat RTCPeerConnection recvonly
 * dan mengirim offer ke `{rtcUrl}/api/webrtc`. Halaman dimuat dengan base = origin gerbang (sama dengan
 * host billing), jadi POST sinyal bersifat same-origin — go2rtc tidak perlu header CORS.
 *
 * [onFallback] dipanggil (sekali) bila WebRTC tidak bisa dipakai: gagal sambung, tidak ada gambar ~6 dtk,
 * 401 berulang, atau putus berulang — pemanggil lalu beralih ke HLS.
 */
@Composable
fun CctvWebRtcPlayer(
    key: Any,
    rtcUrl: String,
    src: String,
    token: suspend (force: Boolean) -> String,
    modifier: Modifier = Modifier,
    muted: Boolean = true,
    onState: (CctvPlayState) -> Unit = {},
    onFallback: (reason: String) -> Unit,
) {
    androidx.compose.runtime.key(key) { WebRtcInner(rtcUrl, src, token, modifier, muted, onState, onFallback) }
}

@SuppressLint("SetJavaScriptEnabled", "JavascriptInterface")
@Composable
private fun WebRtcInner(
    rtcUrl: String,
    src: String,
    token: suspend (force: Boolean) -> String,
    modifier: Modifier,
    muted: Boolean,
    onState: (CctvPlayState) -> Unit,
    onFallback: (String) -> Unit,
) {
    val context = LocalContext.current
    var state by remember { mutableStateOf<CctvPlayState>(CctvPlayState.Loading) }
    var attempt by remember { mutableIntStateOf(0) }
    var paused by remember { mutableStateOf(false) }
    val ctl = remember { RtcControl() }
    val currentOnState by rememberUpdatedState(onState)
    val currentOnFallback by rememberUpdatedState(onFallback)
    val currentToken by rememberUpdatedState(token)
    val currentMuted by rememberUpdatedState(muted)

    fun update(s: CctvPlayState) { state = s; currentOnState(s) }
    fun giveUp(reason: String) {
        if (ctl.gaveUp || ctl.disposed) return
        ctl.gaveUp = true
        android.util.Log.i("CctvRtc", "fallback ke HLS: $reason")
        currentOnFallback(reason)
    }

    // Pesan dari JS (thread binder) → thread utama; pesan dari muatan lama (gen berbeda) diabaikan.
    val onJs: (Int, String, String) -> Unit = remember {
        { gen, s, detail ->
            if (!ctl.disposed && !ctl.gaveUp && gen == ctl.gen) when (s) {
                "connecting" -> if (state !is CctvPlayState.Playing) update(CctvPlayState.Loading)
                "playing" -> { ctl.everPlayed = true; update(CctvPlayState.Playing) }
                "http401" -> if (!ctl.retried401) { ctl.retried401 = true; ctl.forceToken = true; attempt++ } else giveUp("401 berulang")
                "failed" -> if (ctl.everPlayed && ctl.reconnects < RTC_RECONNECTS) { ctl.reconnects++; update(CctvPlayState.Loading); attempt++ } else giveUp(detail.ifBlank { "gagal" })
            }
        }
    }

    val webView = remember {
        WebView(context).apply {
            layoutParams = ViewGroup.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT)
            setBackgroundColor(android.graphics.Color.BLACK)
            isFocusable = false
            isFocusableInTouchMode = false
            isVerticalScrollBarEnabled = false
            isHorizontalScrollBarEnabled = false
            settings.apply {
                javaScriptEnabled = true
                domStorageEnabled = true
                mediaPlaybackRequiresUserGesture = false
                allowFileAccess = false
                allowContentAccess = false
                setSupportZoom(false)
                cacheMode = WebSettings.LOAD_NO_CACHE
                mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
            }
            webViewClient = object : WebViewClient() {
                // Halaman tidak boleh berpindah ke URL lain.
                override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest) = true

                override fun onRenderProcessGone(view: WebView, detail: RenderProcessGoneDetail): Boolean {
                    ctl.disposed = true
                    currentOnFallback("renderer WebView berhenti")
                    return true
                }
            }
            webChromeClient = object : WebChromeClient() {
                // Tanpa ini WebView menampilkan ikon "play" abu-abu sebelum frame pertama.
                override fun getDefaultVideoPoster(): Bitmap = Bitmap.createBitmap(1, 1, Bitmap.Config.ARGB_8888)
            }
            val main = Handler(Looper.getMainLooper())
            addJavascriptInterface(object {
                @JavascriptInterface
                fun state(gen: Int, s: String?, detail: String?) { main.post { onJs(gen, s.orEmpty(), detail.orEmpty()) } }
            }, "CctvNative")
        }
    }

    DisposableEffect(webView) {
        onDispose {
            ctl.disposed = true
            runCatching {
                webView.evaluateJavascript("window.cctvStop&&cctvStop()", null)
                webView.removeJavascriptInterface("CctvNative")
                webView.loadUrl("about:blank")
                webView.destroy()
            }
        }
    }

    LaunchedEffect(muted) { if (ctl.loaded) webView.evaluateJavascript("window.cctvMute&&cctvMute($muted)", null) }

    // Aplikasi ke latar belakang → tutup PeerConnection; kembali → sambung ulang.
    LifecycleStartEffect(webView) {
        paused = false
        onStopOrDispose { paused = true }
    }

    LaunchedEffect(attempt, paused) {
        if (paused) {
            ctl.gen++
            webView.evaluateJavascript("window.cctvStop&&cctvStop()", null)
            return@LaunchedEffect
        }
        update(CctvPlayState.Loading)
        val origin = originOf(rtcUrl) ?: run { giveUp("rtc_url tidak valid"); return@LaunchedEffect }
        val tok = try {
            currentToken(ctl.forceToken)
        } catch (e: Exception) {
            if (e is CancellationException) throw e
            giveUp(e.message ?: "token gagal"); return@LaunchedEffect
        }
        ctl.forceToken = false
        val gen = ++ctl.gen
        val cfg = buildJsonObject {
            put("gen", gen)
            put("rtcUrl", rtcUrl)
            put("src", src)
            put("token", tok)
            put("muted", currentMuted)
            put("timeoutMs", RTC_FRAME_TIMEOUT_MS)
            put("iceWaitMs", 2000)
            // Tanpa STUN: klien cukup kandidat host; go2rtc (kandidat publik) belajar alamat NAT klien
            // dari pemeriksaan konektivitas (peer-reflexive). Pengumpulan ICE jadi instan.
            putJsonArray("iceServers") { }
        }.toString().replace("<", "\\u003c") // aman di dalam <script>
        val html = loadRtcHtml(context).replace("__CCTV_CFG__", cfg)
        webView.loadDataWithBaseURL(origin, html, "text/html", "utf-8", null)
        ctl.loaded = true
        // Pengaman bila halaman/JS tidak pernah melapor (mis. WebView lama).
        delay(RTC_WATCHDOG_MS)
        if (state !is CctvPlayState.Playing) giveUp("tidak ada respons WebRTC")
    }

    Box(modifier.background(Color.Black), contentAlignment = Alignment.Center) {
        AndroidView(factory = { webView }, modifier = Modifier.fillMaxSize())
        if (state is CctvPlayState.Loading) PlayerOverlay(state, onRetry = {})
    }
}

/** Status mutable non-UI pemutar WebRTC (dibaca dari callback JS di thread utama). */
private class RtcControl {
    var gen = 0
    var loaded = false
    var disposed = false
    var gaveUp = false
    var everPlayed = false
    var retried401 = false
    var forceToken = false
    var reconnects = 0
}

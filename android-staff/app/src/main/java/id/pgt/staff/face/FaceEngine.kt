package id.pgt.staff.face

import android.annotation.SuppressLint
import android.content.Context
import android.graphics.Bitmap
import android.os.Handler
import android.os.Looper
import android.util.Base64
import android.view.ViewGroup
import android.webkit.JavascriptInterface
import android.webkit.WebResourceRequest
import android.webkit.WebResourceResponse
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.webkit.WebViewAssetLoader
import id.pgt.staff.data.AppJson
import kotlinx.coroutines.CompletableDeferred
import kotlinx.coroutines.withTimeout
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.doubleOrNull
import kotlinx.serialization.json.float
import kotlinx.serialization.json.jsonObject
import java.io.ByteArrayOutputStream
import java.util.concurrent.ConcurrentHashMap
import java.util.concurrent.atomic.AtomicInteger

class FaceException(message: String) : Exception(message)

data class FaceDescriptor(val values: FloatArray, val score: Double)

/**
 * Menghitung descriptor wajah 128 dimensi dengan face-api.js (model sama dengan web
 * billing) di WebView tersembunyi. Model dimuat dari aset APK, jadi berjalan offline.
 * WebView harus menempel ke jendela agar WebGL aktif; [attach] dipanggil oleh layar kamera.
 */
class FaceEngine(context: Context) {
    companion object {
        const val MODEL = "face-api-js-v1"
        private const val ORIGIN = "https://appassets.androidplatform.net"
    }

    private val main = Handler(Looper.getMainLooper())
    private val ready = CompletableDeferred<String>()
    private val pending = ConcurrentHashMap<Int, CompletableDeferred<String>>()
    private val ids = AtomicInteger()

    @SuppressLint("SetJavaScriptEnabled")
    val webView: WebView = WebView(context.applicationContext).apply {
        val loader = WebViewAssetLoader.Builder()
            .addPathHandler("/assets/", WebViewAssetLoader.AssetsPathHandler(context.applicationContext))
            .build()
        settings.javaScriptEnabled = true
        settings.allowFileAccess = false
        settings.allowContentAccess = false
        webViewClient = object : WebViewClient() {
            override fun shouldInterceptRequest(view: WebView, request: WebResourceRequest): WebResourceResponse? =
                loader.shouldInterceptRequest(request.url)
            // Hanya halaman aset lokal; jangan pernah memuat situs luar.
            override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest) = true
        }
        addJavascriptInterface(Bridge(), "FaceNative")
        loadUrl("$ORIGIN/assets/face/index.html")
    }

    private inner class Bridge {
        @JavascriptInterface fun onReady(backend: String) { ready.complete(backend) }
        @JavascriptInterface fun onError(message: String) { ready.completeExceptionally(FaceException("Model wajah gagal dimuat: $message")) }
        @JavascriptInterface fun onResult(id: Int, json: String) { pending.remove(id)?.complete(json) }
    }

    /** Tempelkan WebView (1px, tak terlihat) ke layar agar WebGL tersedia. */
    fun attach(parent: ViewGroup) {
        (webView.parent as? ViewGroup)?.removeView(webView)
        parent.addView(webView, ViewGroup.LayoutParams(1, 1))
        webView.alpha = 0f
    }

    fun detach() {
        (webView.parent as? ViewGroup)?.removeView(webView)
    }

    suspend fun awaitReady(): String = withTimeout(45_000) { ready.await() }

    suspend fun describe(bitmap: Bitmap): FaceDescriptor {
        awaitReady()
        val jpeg = ByteArrayOutputStream().use { out ->
            bitmap.compress(Bitmap.CompressFormat.JPEG, 90, out)
            Base64.encodeToString(out.toByteArray(), Base64.NO_WRAP)
        }
        val id = ids.incrementAndGet()
        val result = CompletableDeferred<String>()
        pending[id] = result
        main.post { webView.evaluateJavascript("describeFace($id, '$jpeg')", null) }
        val json = try {
            withTimeout(20_000) { result.await() }
        } finally {
            pending.remove(id)
        }
        val obj = AppJson.parseToJsonElement(json).jsonObject
        (obj["error"] as? JsonPrimitive)?.let {
            throw FaceException(
                if (it.content == "no_face") "Wajah tidak terdeteksi. Hadapkan wajah ke kamera dengan cahaya cukup."
                else "Gagal memproses wajah: ${it.content}"
            )
        }
        val values = (obj["descriptor"] as JsonArray).map { it.jsonPrimitive().float }.toFloatArray()
        if (values.size != 128) throw FaceException("Descriptor wajah tidak valid.")
        return FaceDescriptor(values, (obj["score"] as? JsonPrimitive)?.doubleOrNull ?: 0.0)
    }

    private fun kotlinx.serialization.json.JsonElement.jsonPrimitive() = this as JsonPrimitive
}

package id.pgt.staff.ui.screens.web

import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgEmptyState
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgProgress
import id.pgt.staff.ui.ds.TgSpinner
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgTopBar
import androidx.compose.foundation.layout.WindowInsetsSides
import androidx.compose.foundation.layout.only
import androidx.compose.foundation.layout.systemBars
import androidx.compose.material.icons.outlined.CloudOff
import androidx.compose.ui.unit.dp
import android.Manifest
import android.annotation.SuppressLint
import android.app.Activity
import android.app.DownloadManager
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.net.Uri
import android.os.Build
import android.os.Environment
import android.view.View
import android.view.ViewGroup
import android.webkit.CookieManager
import android.webkit.GeolocationPermissions
import android.webkit.PermissionRequest
import android.webkit.URLUtil
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.Toast
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.LockClock
import androidx.compose.material.icons.outlined.OpenInBrowser
import androidx.compose.material.icons.outlined.Refresh
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner
import id.pgt.staff.BuildConfig
import id.pgt.staff.deps
import id.pgt.staff.ui.components.BackTopBar
import id.pgt.staff.ui.components.EmptyState
import id.pgt.staff.ui.components.ErrorState
import id.pgt.staff.ui.components.SecondaryButton
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.launch

/** Callback WebView yang menunggu hasil izin / pemilih file dari sistem. */
private class PendingWeb {
    var file: ValueCallback<Array<Uri>>? = null
    var geoOrigin: String? = null
    var geo: GeolocationPermissions.Callback? = null
    var permission: PermissionRequest? = null
}

/**
 * Halaman billing web di WebView (fallback menu tanpa modul native). Login lewat tiket SSO
 * sekali-pakai dari API — tanpa halaman /login; web menyembunyikan sidebar/header sendiri
 * (mode in-app). Bila sesi web habis (kembali ke /login), tiket baru diminta otomatis sekali.
 */
@SuppressLint("SetJavaScriptEnabled")
@Composable
fun WebScreen(path: String, title: String, onBack: () -> Unit) {
    val d = deps()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val host = remember { Uri.parse(d.api.serverUrl).host.orEmpty() }
    val pending = remember { PendingWeb() }

    // Path terakhir yang berhasil dibuka — tujuan SSO ulang (bertahan saat rotasi).
    var lastPath by rememberSaveable { mutableStateOf(path.ifBlank { "/" }) }
    var pageTitle by remember { mutableStateOf("") }
    var progress by remember { mutableIntStateOf(0) }
    var fetching by remember { mutableStateOf(false) }
    var hidden by remember { mutableStateOf(true) }
    var error by remember { mutableStateOf<String?>(null) }
    var expired by remember { mutableStateOf(false) }
    // SSO ulang otomatis hanya sekali; reset saat pengguna menekan "Muat ulang".
    var reSsoUsed by remember { mutableStateOf(false) }
    // true sejak tiket diminta sampai halaman /app/sso mulai dimuat: event /login lama diabaikan.
    var loginPending by remember { mutableStateOf(false) }

    fun toast(msg: String) = Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
    fun granted(permission: String) = ContextCompat.checkSelfPermission(context, permission) == PackageManager.PERMISSION_GRANTED

    fun sameHost(uri: Uri) = uri.host.equals(host, ignoreCase = true)
    fun isLogin(url: String?): Boolean {
        val uri = url?.let(Uri::parse) ?: return false
        return sameHost(uri) && uri.path?.trimEnd('/') == "/login"
    }
    fun isSso(url: String?): Boolean {
        val uri = url?.let(Uri::parse) ?: return false
        return sameHost(uri) && uri.path?.startsWith("/app/sso") == true
    }

    fun openExternal(url: String) {
        try {
            val intent = if (url.startsWith("intent:")) {
                Intent.parseUri(url, Intent.URI_INTENT_SCHEME).apply {
                    addCategory(Intent.CATEGORY_BROWSABLE); component = null; selector = null
                }
            } else Intent(Intent.ACTION_VIEW, Uri.parse(url))
            try {
                context.startActivity(intent)
            } catch (e: ActivityNotFoundException) {
                // intent:// dengan alamat cadangan (mis. aplikasi belum terpasang) → buka di browser.
                val fallback = intent.getStringExtra("browser_fallback_url") ?: throw e
                context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(fallback)))
            }
        } catch (e: ActivityNotFoundException) {
            toast("Tidak ada aplikasi untuk membuka tautan ini.")
        } catch (e: Exception) {
            toast("Tautan tidak dapat dibuka.")
        }
    }

    val fileLauncher = rememberLauncherForActivityResult(ActivityResultContracts.StartActivityForResult()) { r ->
        val clip = r.data?.clipData
        val uris: Array<Uri>? = if (r.resultCode == Activity.RESULT_OK && clip != null && clip.itemCount > 0) {
            Array(clip.itemCount) { clip.getItemAt(it).uri }
        } else WebChromeClient.FileChooserParams.parseResult(r.resultCode, r.data)
        pending.file?.onReceiveValue(uris)
        pending.file = null
    }
    val locationLauncher = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { result ->
        val ok = result.values.any { it }
        pending.geo?.invoke(pending.geoOrigin, ok, false)
        if (!ok) toast("Izin lokasi dibutuhkan halaman ini.")
        pending.geo = null; pending.geoOrigin = null
    }
    val cameraLauncher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { ok ->
        pending.permission?.let { req ->
            if (ok) req.grant(arrayOf(PermissionRequest.RESOURCE_VIDEO_CAPTURE)) else req.deny()
        }
        pending.permission = null
    }

    fun download(url: String, userAgent: String?, contentDisposition: String?, mimeType: String?) {
        if (url.startsWith("blob:") || url.startsWith("data:")) {
            toast("Unduhan jenis ini belum didukung aplikasi. Buka halaman di browser.")
            return
        }
        try {
            val name = URLUtil.guessFileName(url, contentDisposition, mimeType)
            val req = DownloadManager.Request(Uri.parse(url)).apply {
                CookieManager.getInstance().getCookie(url)?.let { addRequestHeader("Cookie", it) }
                if (!userAgent.isNullOrBlank()) addRequestHeader("User-Agent", userAgent)
                if (!mimeType.isNullOrBlank()) setMimeType(mimeType)
                setTitle(name)
                setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
                // Android 10+ boleh ke folder Download publik tanpa izin penyimpanan.
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, name)
                else setDestinationInExternalFilesDir(context, Environment.DIRECTORY_DOWNLOADS, name)
            }
            (context.getSystemService(Context.DOWNLOAD_SERVICE) as DownloadManager).enqueue(req)
            toast("Mengunduh $name…")
        } catch (e: Exception) {
            toast("Unduhan gagal dimulai.")
        }
    }

    val webView = remember {
        WebView(context).apply {
            layoutParams = ViewGroup.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT)
            WebView.setWebContentsDebuggingEnabled(BuildConfig.DEBUG)
            settings.apply {
                javaScriptEnabled = true
                domStorageEnabled = true
                setGeolocationEnabled(true)
                setSupportZoom(true)
                builtInZoomControls = true
                displayZoomControls = false
                useWideViewPort = true
                loadWithOverviewMode = true
                mediaPlaybackRequiresUserGesture = false
                allowFileAccess = false
                mixedContentMode = WebSettings.MIXED_CONTENT_COMPATIBILITY_MODE
                userAgentString = "$userAgentString MySkynetApp/${BuildConfig.VERSION_NAME}"
            }
            CookieManager.getInstance().setAcceptCookie(true)
            CookieManager.getInstance().setAcceptThirdPartyCookies(this, true)
        }
    }

    /** Minta tiket SSO untuk [target] lalu muat di WebView. */
    fun sso(target: String) {
        error = null; expired = false; hidden = true; loginPending = true; fetching = true; progress = 0
        scope.launch {
            try {
                val url = d.api.webLoginUrl(target)
                webView.loadUrl(url)
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                error = e.message ?: "Halaman web tidak dapat dibuka."
            } finally { fetching = false }
        }
    }

    fun handleLogin(view: WebView) {
        if (loginPending) return
        loginPending = true
        view.stopLoading()
        hidden = true
        if (!reSsoUsed) {
            reSsoUsed = true
            sso(lastPath)
        } else expired = true
    }

    fun reload() {
        reSsoUsed = false
        if (error != null || expired || webView.url == null) sso(lastPath) else webView.reload()
    }

    DisposableEffect(webView) {
        webView.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean {
                // Navigasi iframe dibiarkan; hanya halaman utama yang dipilah.
                if (!request.isForMainFrame) return false
                val uri = request.url
                return when (uri.scheme?.lowercase()) {
                    "http", "https" -> if (sameHost(uri)) false else { openExternal(uri.toString()); true }
                    "about", "blob", "data", "javascript", "file" -> false
                    // tel:, mailto:, whatsapp:, intent:, geo:, … → aplikasi lain.
                    else -> { openExternal(uri.toString()); true }
                }
            }

            override fun onPageStarted(view: WebView, url: String?, favicon: Bitmap?) {
                when {
                    isSso(url) -> loginPending = false
                    isLogin(url) -> handleLogin(view)
                }
            }

            override fun doUpdateVisitedHistory(view: WebView, url: String?, isReload: Boolean) {
                if (isLogin(url)) handleLogin(view)
            }

            override fun onPageCommitVisible(view: WebView, url: String?) {
                if (error == null && !expired && !isLogin(url) && !isSso(url)) hidden = false
            }

            override fun onPageFinished(view: WebView, url: String?) {
                CookieManager.getInstance().flush()
                if (isLogin(url)) { handleLogin(view); return }
                val uri = url?.let(Uri::parse) ?: return
                if (sameHost(uri) && !isSso(url)) {
                    lastPath = (uri.encodedPath ?: "/") + (uri.encodedQuery?.let { "?$it" } ?: "")
                    if (error == null && !expired) hidden = false
                }
            }

            override fun onReceivedError(view: WebView, request: WebResourceRequest, err: WebResourceError) {
                if (!request.isForMainFrame) return
                hidden = true
                error = "Halaman tidak dapat dimuat (${err.description}). Periksa koneksi internet Anda."
            }
        }
        webView.webChromeClient = object : WebChromeClient() {
            override fun onProgressChanged(view: WebView, newProgress: Int) { progress = newProgress }

            override fun onReceivedTitle(view: WebView, title: String?) {
                val t = title?.trim().orEmpty()
                if (t.isEmpty() || t.startsWith("http") || t.contains("/app/sso")) return
                pageTitle = t.substringBeforeLast(" - ").trim()
            }

            override fun onShowFileChooser(view: WebView, callback: ValueCallback<Array<Uri>>, params: WebChromeClient.FileChooserParams): Boolean {
                pending.file?.onReceiveValue(null)
                pending.file = callback
                return try {
                    fileLauncher.launch(params.createIntent())
                    true
                } catch (e: ActivityNotFoundException) {
                    pending.file?.onReceiveValue(null)
                    pending.file = null
                    toast("Tidak ada aplikasi pemilih file.")
                    true
                }
            }

            // Web punya gerbang lokasi wajib → teruskan izin lokasi aplikasi.
            override fun onGeolocationPermissionsShowPrompt(origin: String?, callback: GeolocationPermissions.Callback?) {
                if (granted(Manifest.permission.ACCESS_FINE_LOCATION) || granted(Manifest.permission.ACCESS_COARSE_LOCATION)) {
                    callback?.invoke(origin, true, false)
                } else {
                    pending.geo?.invoke(pending.geoOrigin, false, false)
                    pending.geo = callback; pending.geoOrigin = origin
                    locationLauncher.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION))
                }
            }

            override fun onPermissionRequest(request: PermissionRequest) {
                if (PermissionRequest.RESOURCE_VIDEO_CAPTURE !in request.resources) { request.deny(); return }
                if (granted(Manifest.permission.CAMERA)) {
                    request.grant(arrayOf(PermissionRequest.RESOURCE_VIDEO_CAPTURE))
                } else {
                    pending.permission?.deny()
                    pending.permission = request
                    cameraLauncher.launch(Manifest.permission.CAMERA)
                }
            }

            override fun onPermissionRequestCanceled(request: PermissionRequest) {
                if (pending.permission == request) pending.permission = null
            }
        }
        webView.setDownloadListener { url, userAgent, contentDisposition, mimeType, _ ->
            download(url, userAgent, contentDisposition, mimeType)
        }
        onDispose { }
    }

    // WebView ikut siklus hidup layar; dihancurkan saat layar ditutup.
    val lifecycle = LocalLifecycleOwner.current.lifecycle
    DisposableEffect(lifecycle, webView) {
        val observer = LifecycleEventObserver { _, event ->
            when (event) {
                Lifecycle.Event.ON_RESUME -> webView.onResume()
                Lifecycle.Event.ON_PAUSE -> { webView.onPause(); CookieManager.getInstance().flush() }
                else -> Unit
            }
        }
        lifecycle.addObserver(observer)
        onDispose {
            lifecycle.removeObserver(observer)
            pending.file?.onReceiveValue(null); pending.file = null
            pending.geo?.invoke(pending.geoOrigin, false, false); pending.geo = null
            pending.permission?.deny(); pending.permission = null
            webView.stopLoading()
            (webView.parent as? ViewGroup)?.removeView(webView)
            webView.destroy()
        }
    }

    LaunchedEffect(webView) { sso(lastPath) }

    BackHandler {
        if (!hidden && error == null && !expired && webView.canGoBack()) webView.goBack() else onBack()
    }

    WebChrome(
        title = pageTitle.ifBlank { title }.ifBlank { "Billing" },
        onBack = onBack,
        onReload = ::reload,
        onOpenExternal = { openExternal(d.api.serverUrl + lastPath) },
        fetching = fetching, progress = progress, hidden = hidden, error = error, expired = expired,
    ) {
        AndroidView(
            factory = { webView },
            modifier = Modifier.fillMaxSize(),
            update = { it.visibility = if (hidden) View.INVISIBLE else View.VISIBLE },
        )
    }
}

/**
 * Bingkai WebView stateless: top bar + overlay status (galat / sesi habis / memuat) + bar progres.
 * [web] = isi halaman (AndroidView WebView di layar asli; placeholder di preview).
 */
@Composable
fun WebChrome(
    title: String,
    onBack: () -> Unit,
    onReload: () -> Unit,
    onOpenExternal: () -> Unit,
    fetching: Boolean,
    progress: Int,
    hidden: Boolean,
    error: String?,
    expired: Boolean,
    web: @Composable () -> Unit,
) {
    Scaffold(
        topBar = {
            TgTopBar(
                title, onBack = onBack,
                insets = WindowInsets.systemBars.only(WindowInsetsSides.Top + WindowInsetsSides.Horizontal),
                actions = {
                    TgIconButton(Icons.Outlined.Refresh, "Muat ulang", onReload)
                    TgIconButton(Icons.Outlined.OpenInBrowser, "Buka di browser", onOpenExternal)
                },
            )
        },
        containerColor = TgTheme.colors.page,
        contentWindowInsets = WindowInsets(0, 0, 0, 0),
    ) { pad ->
        Box(Modifier.fillMaxSize().padding(pad).navigationBarsPadding().imePadding()) {
            web()
            when {
                error != null -> TgEmptyState(
                    "Halaman gagal dimuat", Modifier.align(Alignment.Center), body = error,
                    icon = Icons.Outlined.CloudOff, theme = TgTint.Red,
                    action = { TgButton("Coba lagi", onReload, variant = TgButtonVariant.Outlined) },
                )
                expired -> TgEmptyState(
                    "Sesi web berakhir", Modifier.align(Alignment.Center),
                    body = "Halaman meminta login ulang. Muat ulang untuk masuk kembali secara otomatis.",
                    icon = Icons.Outlined.LockClock, theme = TgTint.Yellow,
                    action = { TgButton("Muat ulang", onReload, variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.Refresh) },
                )
                hidden -> TgSpinner(Modifier.align(Alignment.Center), large = true)
            }
            if (fetching) {
                TgProgress(null, Modifier.fillMaxWidth().align(Alignment.TopCenter), theme = TgTint.Blue, height = 3.dp)
            } else if (progress in 1..99 && error == null && !expired) {
                TgProgress(progress / 100f, Modifier.fillMaxWidth().align(Alignment.TopCenter), theme = TgTint.Blue, height = 3.dp)
            }
        }
    }
}

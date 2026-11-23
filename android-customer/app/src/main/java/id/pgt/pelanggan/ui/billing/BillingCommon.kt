package id.pgt.pelanggan.ui.billing

import android.content.ContentValues
import android.content.Context
import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Paint
import android.os.Build
import android.os.Environment
import android.provider.MediaStore
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.Stable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LifecycleEventEffect
import com.google.zxing.BarcodeFormat
import com.google.zxing.EncodeHintType
import com.google.zxing.qrcode.QRCodeWriter
import com.google.zxing.qrcode.decoder.ErrorCorrectionLevel
import id.pgt.pelanggan.BuildConfig
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.PageMeta
import id.pgt.pelanggan.data.safeCall
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

// ── Paginasi ────────────────────────────────────────────────────────────────
/** Satu halaman: [header] = data pendamping (mis. saldo) yang dipakai hanya dari halaman 1. */
data class Paged<H, T>(val header: H, val items: List<T>, val meta: PageMeta)

/**
 * Daftar berhalaman + tarik-untuk-muat-ulang. [result] null = muat pertama; error halaman 1 → [result] Error.
 * Error halaman berikutnya → [moreError] (tombol "Muat lagi").
 */
@Stable
class PagedLoader<H, T>(private val scope: CoroutineScope, private val fetch: suspend (page: Int) -> Paged<H, T>) {
    var result by mutableStateOf<ApiResult<H>?>(null)
        private set
    var items by mutableStateOf<List<T>>(emptyList())
        private set
    var refreshing by mutableStateOf(false)
        private set
    var loadingMore by mutableStateOf(false)
        private set
    var moreError by mutableStateOf<String?>(null)
        private set
    private var page = 1
    private var lastPage = 1
    private var job: Job? = null

    val hasMore: Boolean get() = page < lastPage

    fun reload(silent: Boolean = result != null) {
        job?.cancel()
        loadingMore = false
        refreshing = silent
        if (!silent) result = null
        job = scope.launch {
            when (val r = safeCall { fetch(1) }) {
                is ApiResult.Success -> {
                    page = r.data.meta.currentPage.coerceAtLeast(1)
                    lastPage = r.data.meta.lastPage.coerceAtLeast(1)
                    items = r.data.items
                    moreError = null
                    result = ApiResult.Success(r.data.header)
                }
                is ApiResult.Error -> if (!(silent && result is ApiResult.Success)) result = r
            }
            refreshing = false
        }
    }

    fun loadMore() {
        if (loadingMore || !hasMore || refreshing) return
        loadingMore = true
        moreError = null
        job = scope.launch {
            when (val r = safeCall { fetch(page + 1) }) {
                is ApiResult.Success -> {
                    page = r.data.meta.currentPage.coerceAtLeast(page + 1)
                    lastPage = r.data.meta.lastPage
                    items = items + r.data.items
                }
                is ApiResult.Error -> moreError = r.message
            }
            loadingMore = false
        }
    }
}

@Composable
fun <H, T> rememberPagedLoader(vararg keys: Any?, fetch: suspend (page: Int) -> Paged<H, T>): PagedLoader<H, T> {
    val scope = rememberCoroutineScope()
    val loader = remember(*keys) { PagedLoader(scope, fetch) }
    LaunchedEffect(loader) { loader.reload(silent = false) }
    return loader
}

/** Item terakhir LazyColumn: otomatis memuat halaman berikutnya saat terlihat. */
@Composable
fun LoadMoreFooter(loader: PagedLoader<*, *>) {
    if (!loader.hasMore) return
    Box(Modifier.fillMaxWidth().padding(12.dp), contentAlignment = Alignment.Center) {
        val err = loader.moreError
        if (err != null) {
            TextButton(onClick = { loader.loadMore() }) { Text("Gagal memuat. Muat lagi") }
        } else {
            LaunchedEffect(loader.items.size) { loader.loadMore() }
            CircularProgressIndicator(Modifier.size(24.dp))
        }
    }
}

/** Jalankan [action] setiap layar kembali tampil (mis. setelah dari browser pembayaran), tidak saat pertama kali. */
@Composable
fun OnResumeAgain(action: () -> Unit) {
    var first by remember { mutableStateOf(true) }
    LifecycleEventEffect(Lifecycle.Event.ON_RESUME) {
        if (first) first = false else action()
    }
}

// ── Status tagihan ──────────────────────────────────────────────────────────
fun invoiceStatusLabel(status: String): String? = when (status) {
    "partial" -> "Dibayar sebagian"
    else -> null
}

// ── QR ──────────────────────────────────────────────────────────────────────
/** QR hitam di atas putih, [size] px persegi (margin 2 modul). */
fun qrBitmap(content: String, size: Int = 720): Bitmap {
    val hints = mapOf(
        EncodeHintType.MARGIN to 2,
        EncodeHintType.ERROR_CORRECTION to ErrorCorrectionLevel.M,
        EncodeHintType.CHARACTER_SET to "UTF-8",
    )
    val m = QRCodeWriter().encode(content, BarcodeFormat.QR_CODE, size, size, hints)
    val w = m.width
    val h = m.height
    val px = IntArray(w * h)
    for (y in 0 until h) {
        val off = y * w
        for (x in 0 until w) px[off + x] = if (m.get(x, y)) Color.BLACK else Color.WHITE
    }
    return Bitmap.createBitmap(px, w, h, Bitmap.Config.ARGB_8888)
}

/** QR + keterangan (nominal, nomor tagihan) di bawahnya — untuk disimpan ke galeri. */
fun qrPoster(qr: Bitmap, lines: List<String>): Bitmap {
    val pad = 32
    val lineH = 44
    val out = Bitmap.createBitmap(qr.width + pad * 2, qr.height + pad * 2 + lines.size * lineH, Bitmap.Config.ARGB_8888)
    val c = Canvas(out)
    c.drawColor(Color.WHITE)
    c.drawBitmap(qr, pad.toFloat(), pad.toFloat(), null)
    val paint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        color = Color.BLACK
        textSize = 32f
        textAlign = Paint.Align.CENTER
        isFakeBoldText = true
    }
    lines.forEachIndexed { i, s ->
        c.drawText(s, out.width / 2f, (qr.height + pad + lineH * (i + 1) - 8).toFloat(), paint)
    }
    return out
}

/** Perlu izin WRITE_EXTERNAL_STORAGE (Android 9 ke bawah). */
val needsStoragePermission: Boolean get() = Build.VERSION.SDK_INT < Build.VERSION_CODES.Q

/** Simpan PNG ke galeri (Pictures/<nama aplikasi>). true bila berhasil. */
suspend fun saveToGallery(context: Context, bitmap: Bitmap, name: String): Boolean = withContext(Dispatchers.IO) {
    runCatching {
        val resolver = context.contentResolver
        val folder = BuildConfig.APP_NAME.replace(Regex("[^A-Za-z0-9 ]"), "").trim().ifBlank { "Pelanggan" }
        val values = ContentValues().apply {
            put(MediaStore.Images.Media.DISPLAY_NAME, "$name.png")
            put(MediaStore.Images.Media.MIME_TYPE, "image/png")
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                put(MediaStore.Images.Media.RELATIVE_PATH, Environment.DIRECTORY_PICTURES + "/" + folder)
                put(MediaStore.Images.Media.IS_PENDING, 1)
            } else {
                @Suppress("DEPRECATION")
                val dir = java.io.File(Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_PICTURES), folder)
                dir.mkdirs()
                @Suppress("DEPRECATION")
                put(MediaStore.Images.Media.DATA, java.io.File(dir, "$name.png").absolutePath)
            }
        }
        val uri = resolver.insert(MediaStore.Images.Media.EXTERNAL_CONTENT_URI, values) ?: return@runCatching false
        resolver.openOutputStream(uri)?.use { bitmap.compress(Bitmap.CompressFormat.PNG, 100, it) } ?: return@runCatching false
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            resolver.update(uri, ContentValues().apply { put(MediaStore.Images.Media.IS_PENDING, 0) }, null, null)
        }
        true
    }.getOrDefault(false)
}

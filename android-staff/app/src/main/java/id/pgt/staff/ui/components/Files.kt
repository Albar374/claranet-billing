package id.pgt.staff.ui.components

import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.ImageDecoder
import android.net.Uri
import android.os.Build
import android.provider.OpenableColumns
import androidx.core.content.FileProvider
import id.pgt.staff.data.Api
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.io.File

object Files {
    fun cacheFile(context: Context, name: String): File =
        File(context.cacheDir, "share").apply { mkdirs() }.let { File(it, name) }

    fun uriFor(context: Context, file: File): Uri = FileProvider.getUriForFile(context, "${context.packageName}.files", file)

    /** File kosong untuk kamera (TakePicture). */
    fun newPhoto(context: Context): Pair<File, Uri> {
        val f = cacheFile(context, "foto-${System.currentTimeMillis()}.jpg")
        return f to uriFor(context, f)
    }

    fun displayName(context: Context, uri: Uri): String? =
        context.contentResolver.query(uri, arrayOf(OpenableColumns.DISPLAY_NAME), null, null, null)?.use {
            if (it.moveToFirst()) it.getString(0) else null
        }

    /** Salin isi Uri ke cache (untuk diunggah). Gambar dikompres ≤1600px JPEG agar hemat kuota. */
    suspend fun prepareUpload(context: Context, uri: Uri): Pair<File, String> = withContext(Dispatchers.IO) {
        val mime = context.contentResolver.getType(uri) ?: "application/octet-stream"
        if (mime.startsWith("image/")) {
            compressImage(context, uri) to "image/jpeg"
        } else {
            val name = displayName(context, uri) ?: "lampiran"
            val out = cacheFile(context, "${System.currentTimeMillis()}-$name")
            context.contentResolver.openInputStream(uri)!!.use { input -> out.outputStream().use { input.copyTo(it) } }
            out to mime
        }
    }

    fun compressImage(context: Context, uri: Uri, maxSide: Int = 1600): File {
        val bitmap: Bitmap = if (Build.VERSION.SDK_INT >= 28) {
            ImageDecoder.decodeBitmap(ImageDecoder.createSource(context.contentResolver, uri)) { dec, info, _ ->
                val (w, h) = info.size.width to info.size.height
                val scale = maxSide.toFloat() / maxOf(w, h)
                if (scale < 1f) dec.setTargetSize((w * scale).toInt(), (h * scale).toInt())
                dec.allocator = ImageDecoder.ALLOCATOR_SOFTWARE
            }
        } else {
            val raw = context.contentResolver.openInputStream(uri)!!.use { BitmapFactory.decodeStream(it) }
            val scale = maxSide.toFloat() / maxOf(raw.width, raw.height)
            if (scale < 1f) Bitmap.createScaledBitmap(raw, (raw.width * scale).toInt(), (raw.height * scale).toInt(), true) else raw
        }
        val out = cacheFile(context, "upload-${System.currentTimeMillis()}.jpg")
        out.outputStream().use { bitmap.compress(Bitmap.CompressFormat.JPEG, 80, it) }
        return out
    }

    /** Unduh lampiran terlindungi lalu buka dengan aplikasi penampil di perangkat. */
    suspend fun openProtected(context: Context, api: Api, path: String, name: String) {
        val file = api.download(path, cacheFile(context, name))
        val mime = when {
            name.endsWith(".pdf") -> "application/pdf"
            else -> {
                val opts = BitmapFactory.Options().apply { inJustDecodeBounds = true }
                BitmapFactory.decodeFile(file.path, opts)
                if (opts.outMimeType != null) opts.outMimeType else if (file.readBytes().take(4) == listOf<Byte>(0x25, 0x50, 0x44, 0x46)) "application/pdf" else "*/*"
            }
        }
        val intent = Intent(Intent.ACTION_VIEW).setDataAndType(uriFor(context, file), mime).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
        try { context.startActivity(intent) } catch (e: ActivityNotFoundException) {
            throw IllegalStateException("Tidak ada aplikasi untuk membuka lampiran ini.")
        }
    }
}

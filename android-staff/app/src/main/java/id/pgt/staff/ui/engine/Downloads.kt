package id.pgt.staff.ui.engine

import android.content.ActivityNotFoundException
import android.content.ContentValues
import android.content.Context
import android.content.Intent
import android.os.Build
import android.os.Environment
import android.provider.MediaStore
import android.webkit.MimeTypeMap
import id.pgt.staff.BuildConfig
import id.pgt.staff.data.Api
import id.pgt.staff.data.DownloadedFile
import id.pgt.staff.data.ModuleAction
import id.pgt.staff.data.modules
import id.pgt.staff.ui.components.Files
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgToastState
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File

/**
 * Unduhan native (pengganti DownloadManager WebView): berkas diunduh dengan token API ke cache,
 * disalin ke folder Download publik (MediaStore, Android 10+) lalu bisa dibuka dengan aplikasi lain
 * lewat FileProvider.
 */
object Downloads {
    private val SUBDIR = BuildConfig.APP_NAME

    /** Folder cache unik per unduhan (nama file asli tetap, tanpa bentrok). */
    fun tempDir(context: Context): File = File(context.cacheDir, "share/unduhan-${System.currentTimeMillis()}")

    /** Jalankan aksi `download` modul/halaman; [values] = isian aksi (dikirim sebagai query). */
    suspend fun runAction(context: Context, api: Api, module: String, id: String?, action: ModuleAction, values: FieldValues?): Saved {
        val params = values?.payload(context, action.fields, editing = false)?.parts.orEmpty()
        val file = api.modules.download(module, id, action.key, params, tempDir(context))
        return save(context, file)
    }

    /** Unduh URL berkas server (lampiran field `file`) lalu simpan. */
    suspend fun fromUrl(context: Context, api: Api, url: String, fallbackName: String): Saved =
        save(context, api.downloadUrl(url, tempDir(context), fallbackName))

    data class Saved(val file: DownloadedFile, val location: String?)

    /** Salin ke Download/<nama aplikasi>. Gagal menyalin tidak menggagalkan unduhan (berkas tetap bisa dibuka). */
    suspend fun save(context: Context, f: DownloadedFile): Saved = withContext(Dispatchers.IO) {
        val mime = mimeOf(f)
        val location = runCatching {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                val resolver = context.contentResolver
                val values = ContentValues().apply {
                    put(MediaStore.Downloads.DISPLAY_NAME, f.name)
                    put(MediaStore.Downloads.MIME_TYPE, mime)
                    put(MediaStore.Downloads.RELATIVE_PATH, Environment.DIRECTORY_DOWNLOADS + "/" + SUBDIR)
                    put(MediaStore.Downloads.IS_PENDING, 1)
                }
                val uri = resolver.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values) ?: error("MediaStore")
                try {
                    resolver.openOutputStream(uri)!!.use { out -> f.file.inputStream().use { it.copyTo(out) } }
                    resolver.update(uri, ContentValues().apply { put(MediaStore.Downloads.IS_PENDING, 0) }, null, null)
                } catch (e: Exception) {
                    resolver.delete(uri, null, null); throw e
                }
                "Download/$SUBDIR"
            } else {
                // Android 8–9: tanpa izin penyimpanan → folder Download khusus aplikasi.
                val dir = File(context.getExternalFilesDir(Environment.DIRECTORY_DOWNLOADS), SUBDIR).apply { mkdirs() }
                f.file.copyTo(File(dir, f.name), overwrite = true)
                dir.absolutePath
            }
        }.getOrNull()
        Saved(f.copy(mime = mime), location)
    }

    /** MIME dari server; bila generik, tebak dari ekstensi. */
    fun mimeOf(f: DownloadedFile): String {
        val m = f.mime.lowercase()
        if (m.isNotBlank() && m != "application/octet-stream" && m != "binary/octet-stream") return m
        val ext = f.name.substringAfterLast('.', "").lowercase()
        return MimeTypeMap.getSingleton().getMimeTypeFromExtension(ext) ?: "application/octet-stream"
    }

    /** Buka berkas dengan aplikasi penampil; false bila tidak ada aplikasi yang cocok. */
    fun open(context: Context, f: DownloadedFile): Boolean {
        val uri = Files.uriFor(context, f.file)
        val intent = Intent(Intent.ACTION_VIEW).setDataAndType(uri, mimeOf(f))
            .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION or Intent.FLAG_ACTIVITY_NEW_TASK)
        return try {
            context.startActivity(Intent.createChooser(intent, "Buka ${f.name}").addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)); true
        } catch (e: ActivityNotFoundException) {
            false
        }
    }

    /** Toast "Tersimpan …" + tombol Buka (tidak menahan coroutine pemanggil). */
    fun announce(scope: CoroutineScope, toast: TgToastState, context: Context, saved: Saved) {
        scope.launch {
            val opened = toast.show(
                "Berkas tersimpan",
                message = saved.file.name + (saved.location?.let { " · $it" } ?: ""),
                tone = TgTint.Green, actionLabel = "Buka", durationMs = 8000,
            )
            if (opened && !open(context, saved.file)) {
                toast.show("Tidak ada aplikasi untuk membuka berkas ini.", tone = TgTint.Red)
            }
        }
    }
}

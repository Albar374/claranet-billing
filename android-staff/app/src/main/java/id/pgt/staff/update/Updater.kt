package id.pgt.staff.update

import android.app.PendingIntent
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.pm.PackageInstaller
import android.net.Uri
import android.os.Build
import android.provider.Settings
import id.pgt.staff.BuildConfig
import id.pgt.staff.StaffApp
import id.pgt.staff.data.AppJson
import id.pgt.staff.data.SessionStore
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import okhttp3.OkHttpClient
import okhttp3.Request
import java.io.File
import java.io.IOException
import java.security.MessageDigest
import java.util.concurrent.TimeUnit

@Serializable
data class AppVersion(
    @SerialName("version_code") val versionCode: Int,
    @SerialName("version_name") val versionName: String = "",
    @SerialName("min_version_code") val minVersionCode: Int = 0,
    val notes: String = "",
    val sha256: String = "",
    val size: Long = 0,
    @SerialName("download_path") val downloadPath: String = "/aplikasi-staf/download",
) {
    /** Versi terpasang sudah tidak didukung server → update wajib. */
    val mandatory: Boolean get() = BuildConfig.VERSION_CODE < minVersionCode
}

sealed interface UpdateState {
    data object Idle : UpdateState
    data class Available(val version: AppVersion) : UpdateState
    data class Downloading(val version: AppVersion, val progress: Float) : UpdateState
    /** Izin "instal aplikasi tak dikenal" belum diberikan; APK sudah siap. */
    data class NeedPermission(val version: AppVersion) : UpdateState
    data class Installing(val version: AppVersion) : UpdateState
    data class Failed(val version: AppVersion?, val message: String) : UpdateState
}

/**
 * Auto-update di dalam aplikasi: cek /api/staff/app-version, unduh APK ke cache,
 * verifikasi sha256, lalu pasang lewat PackageInstaller. Android tetap menampilkan
 * konfirmasi pemasangan (aplikasi non-Play Store tidak bisa memasang diam-diam).
 */
class Updater(private val app: StaffApp, private val session: SessionStore, private val scope: CoroutineScope) {
    private val http = OkHttpClient.Builder()
        .connectTimeout(15, TimeUnit.SECONDS)
        .readTimeout(60, TimeUnit.SECONDS)
        .build()

    private val _state = MutableStateFlow<UpdateState>(UpdateState.Idle)
    val state: StateFlow<UpdateState> = _state.asStateFlow()

    private var lastCheck = 0L
    private var dismissedCode = 0
    private var job: Job? = null

    private val apkFile get() = File(File(app.cacheDir, "update").apply { mkdirs() }, BuildConfig.APK_FILE)

    /** Cek otomatis (saat buka / kembali ke aplikasi) paling sering tiap 30 menit. */
    fun checkPeriodically() {
        if (System.currentTimeMillis() - lastCheck < 30 * 60_000L) return
        check(manual = false)
    }

    /** @param manual dari tombol "Cek pembaruan": hasil "sudah terbaru" & error ikut ditampilkan. */
    fun check(manual: Boolean, onResult: ((String) -> Unit)? = null) {
        if (job?.isActive == true) return
        job = scope.launch {
            lastCheck = System.currentTimeMillis()
            val version = try {
                fetchVersion()
            } catch (e: IOException) {
                if (manual) onResult?.invoke(e.message ?: "Gagal memeriksa pembaruan.")
                return@launch
            }
            when {
                version == null || version.versionCode <= BuildConfig.VERSION_CODE -> {
                    if (manual) onResult?.invoke("Aplikasi sudah versi terbaru (${BuildConfig.VERSION_NAME}).")
                    cleanup()
                }
                !manual && !version.mandatory && dismissedCode == version.versionCode -> Unit
                else -> _state.value = UpdateState.Available(version)
            }
        }
    }

    fun dismiss() {
        val s = _state.value
        val version = versionOf(s)
        if (version?.mandatory == true) return
        dismissedCode = version?.versionCode ?: 0
        job?.cancel()
        _state.value = UpdateState.Idle
    }

    fun start(version: AppVersion) {
        job?.cancel()
        job = scope.launch {
            try {
                if (!verified(apkFile, version)) download(version)
                install(version)
            } catch (e: IOException) {
                _state.value = UpdateState.Failed(version, e.message ?: "Gagal mengunduh pembaruan.")
            }
        }
    }

    /** Dipanggil saat kembali dari layar izin pengaturan. */
    fun resumeAfterPermission() {
        val s = _state.value
        if (s is UpdateState.NeedPermission && canInstall()) scope.launch { install(s.version) }
    }

    fun openPermissionSettings(context: Context) {
        context.startActivity(
            Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:${context.packageName}"))
                .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
        )
    }

    internal fun onInstallResult(status: Int, message: String?, confirm: Intent?) {
        val version = versionOf(_state.value)
        when (status) {
            PackageInstaller.STATUS_PENDING_USER_ACTION -> confirm?.let {
                app.startActivity(it.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
            }
            PackageInstaller.STATUS_SUCCESS -> { _state.value = UpdateState.Idle; cleanup() }
            PackageInstaller.STATUS_FAILURE_ABORTED ->
                _state.value = version?.let { UpdateState.Available(it) } ?: UpdateState.Idle
            else -> _state.value = UpdateState.Failed(
                version,
                when (status) {
                    PackageInstaller.STATUS_FAILURE_CONFLICT, PackageInstaller.STATUS_FAILURE_INCOMPATIBLE ->
                        "Pembaruan tidak cocok dengan aplikasi terpasang. Hapus aplikasi lalu pasang ulang dari halaman login billing."
                    PackageInstaller.STATUS_FAILURE_STORAGE -> "Penyimpanan HP penuh. Kosongkan ruang lalu coba lagi."
                    else -> message?.takeIf { it.isNotBlank() } ?: "Pemasangan gagal."
                },
            )
        }
    }

    private fun versionOf(s: UpdateState): AppVersion? = when (s) {
        is UpdateState.Available -> s.version
        is UpdateState.Downloading -> s.version
        is UpdateState.NeedPermission -> s.version
        is UpdateState.Installing -> s.version
        is UpdateState.Failed -> s.version
        UpdateState.Idle -> null
    }

    private fun base() = session.serverUrl.trimEnd('/')

    private suspend fun fetchVersion(): AppVersion? = withContext(Dispatchers.IO) {
        val req = Request.Builder().url("${base()}/api/staff/app-version").header("Accept", "application/json").build()
        val res = try {
            http.newCall(req).execute()
        } catch (e: IOException) {
            throw IOException("Tidak dapat terhubung ke server untuk memeriksa pembaruan.")
        }
        res.use {
            when {
                it.code == 404 -> null // server belum menyediakan APK / versi lama billing
                !it.isSuccessful -> throw IOException("Server menolak pemeriksaan pembaruan (${it.code}).")
                else -> AppJson.decodeFromString(AppVersion.serializer(), it.body?.string().orEmpty())
            }
        }
    }

    private suspend fun download(version: AppVersion) = withContext(Dispatchers.IO) {
        _state.value = UpdateState.Downloading(version, 0f)
        val tmp = File(apkFile.parentFile, BuildConfig.APK_FILE + ".part")
        val req = Request.Builder().url(base() + version.downloadPath).build()
        val res = try {
            http.newCall(req).execute()
        } catch (e: IOException) {
            throw IOException("Unduhan terputus. Periksa koneksi lalu coba lagi.")
        }
        res.use {
            if (!it.isSuccessful) throw IOException("Unduhan gagal (${it.code}).")
            val body = it.body ?: throw IOException("Unduhan kosong.")
            val total = body.contentLength().takeIf { n -> n > 0 } ?: version.size
            body.byteStream().use { input ->
                tmp.outputStream().use { out ->
                    val buf = ByteArray(64 * 1024)
                    var done = 0L
                    var lastEmit = 0L
                    while (isActive) {
                        val n = try { input.read(buf) } catch (e: IOException) { throw IOException("Unduhan terputus. Periksa koneksi lalu coba lagi.") }
                        if (n < 0) break
                        out.write(buf, 0, n)
                        done += n
                        if (total > 0 && done - lastEmit > 256 * 1024) {
                            lastEmit = done
                            _state.value = UpdateState.Downloading(version, (done.toFloat() / total).coerceIn(0f, 1f))
                        }
                    }
                }
            }
        }
        if (!verified(tmp, version)) {
            tmp.delete()
            throw IOException("File pembaruan rusak (checksum tidak cocok). Coba lagi.")
        }
        apkFile.delete()
        tmp.renameTo(apkFile)
    }

    private suspend fun verified(file: File, version: AppVersion): Boolean = withContext(Dispatchers.IO) {
        if (!file.exists() || file.length() == 0L) return@withContext false
        // Tanpa checksum: unduhan baru diterima, cache lama tidak dipercaya (selalu unduh ulang).
        if (version.sha256.isBlank()) return@withContext file != apkFile
        val md = MessageDigest.getInstance("SHA-256")
        file.inputStream().use { input ->
            val buf = ByteArray(64 * 1024)
            while (true) { val n = input.read(buf); if (n < 0) break; md.update(buf, 0, n) }
        }
        md.digest().joinToString("") { "%02x".format(it) }.equals(version.sha256, ignoreCase = true)
    }

    private fun canInstall() = app.packageManager.canRequestPackageInstalls()

    private suspend fun install(version: AppVersion) {
        if (!canInstall()) {
            _state.value = UpdateState.NeedPermission(version)
            return
        }
        _state.value = UpdateState.Installing(version)
        withContext(Dispatchers.IO) {
            val installer = app.packageManager.packageInstaller
            val params = PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL).apply {
                setAppPackageName(app.packageName)
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
                    setRequireUserAction(PackageInstaller.SessionParams.USER_ACTION_NOT_REQUIRED)
                }
            }
            val id = installer.createSession(params)
            installer.openSession(id).use { s ->
                apkFile.inputStream().use { input ->
                    s.openWrite("base.apk", 0, apkFile.length()).use { out ->
                        input.copyTo(out, 64 * 1024)
                        s.fsync(out)
                    }
                }
                val flags = PendingIntent.FLAG_UPDATE_CURRENT or
                    (if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) PendingIntent.FLAG_MUTABLE else 0)
                val pi = PendingIntent.getBroadcast(
                    app, id, Intent(app, InstallResultReceiver::class.java).setPackage(app.packageName), flags,
                )
                s.commit(pi.intentSender)
            }
        }
    }

    private fun cleanup() {
        File(app.cacheDir, "update").listFiles()?.forEach { it.delete() }
    }
}

/** Menerima hasil PackageInstaller (minta konfirmasi user / sukses / gagal). */
class InstallResultReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        val app = context.applicationContext as StaffApp
        val status = intent.getIntExtra(PackageInstaller.EXTRA_STATUS, PackageInstaller.STATUS_FAILURE)
        val confirm: Intent? = if (Build.VERSION.SDK_INT >= 33) {
            intent.getParcelableExtra(Intent.EXTRA_INTENT, Intent::class.java)
        } else {
            @Suppress("DEPRECATION") intent.getParcelableExtra(Intent.EXTRA_INTENT)
        }
        app.updater.onInstallResult(status, intent.getStringExtra(PackageInstaller.EXTRA_STATUS_MESSAGE), confirm)
    }
}

package id.pgt.pelanggan.update

import id.pgt.pelanggan.BuildConfig
import id.pgt.pelanggan.data.ApiException
import id.pgt.pelanggan.data.AppVersionInfo
import id.pgt.pelanggan.data.CoreApi
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Job
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

/**
 * Cek versi via GET /api/pelanggan/app-version?app=pelanggan (pengaturan `customer_app_version_code`,
 * `customer_app_min_version_code`, `customer_app_apk_url` di billing — terpisah dari APK aplikasi lama). Bila ada versi lebih baru →
 * [available] berisi info → [UpdateDialog] tampil dengan tautan unduh (dibuka di browser).
 */
class UpdateChecker(private val scope: CoroutineScope) {
    private val _available = MutableStateFlow<AppVersionInfo?>(null)
    val available: StateFlow<AppVersionInfo?> = _available.asStateFlow()

    private var lastCheck = 0L
    private var dismissedCode = 0
    private var job: Job? = null

    /** Otomatis saat aplikasi dibuka/kembali ke depan, paling sering tiap 30 menit. */
    fun checkPeriodically() {
        if (System.currentTimeMillis() - lastCheck < 30 * 60_000L) return
        check(manual = false)
    }

    /** @param onResult (manual) pesan "sudah terbaru"/error untuk ditampilkan sebagai toast. */
    fun check(manual: Boolean, onResult: ((String) -> Unit)? = null) {
        if (job?.isActive == true) return
        job = scope.launch {
            lastCheck = System.currentTimeMillis()
            val v = try {
                CoreApi.appVersion()
            } catch (e: ApiException) {
                if (manual) onResult?.invoke(if (e.code == 404) "Server belum menyediakan info versi." else e.message ?: "Gagal memeriksa pembaruan.")
                return@launch
            }
            when {
                v.latestVersionCode <= BuildConfig.VERSION_CODE || v.apkUrl.isBlank() ->
                    if (manual) onResult?.invoke("Aplikasi sudah versi terbaru (${BuildConfig.VERSION_NAME}).")
                !manual && !isMandatory(v) && dismissedCode == v.latestVersionCode -> Unit
                else -> _available.value = v
            }
        }
    }

    fun dismiss() {
        val v = _available.value ?: return
        if (isMandatory(v)) return
        dismissedCode = v.latestVersionCode
        _available.value = null
    }

    companion object {
        /** Versi terpasang di bawah versi minimum server → wajib update. */
        fun isMandatory(v: AppVersionInfo) = BuildConfig.VERSION_CODE < v.minVersionCode
    }
}

package id.pgt.pelanggan.ui.account

import id.pgt.pelanggan.PelangganApp
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock

/**
 * Cache memori `GET app-config` (saklar menu). Diambil sekali per akun aktif (perusahaan + id pelanggan);
 * ganti akun / login ulang → diambil lagi. Gagal → null (pemanggil memakai default aman).
 */
object AppConfigRepo {
    private val mutex = Mutex()
    private var key: String? = null
    private var cached: AppConfig? = null

    private fun currentKey(): String {
        val s = PelangganApp.instance.session
        return "${s.company}:${s.customer?.id}:${s.token?.substringBefore('|')}"
    }

    /** Nilai tersimpan untuk akun aktif tanpa jaringan (null bila belum pernah diambil). */
    fun peek(): AppConfig? = cached?.takeIf { key == currentKey() }

    suspend fun get(force: Boolean = false): AppConfig = mutex.withLock {
        val k = currentKey()
        val hit = cached
        if (!force && hit != null && key == k) return@withLock hit
        val fresh = AccountApi.appConfig()
        cached = fresh
        key = k
        fresh
    }

    fun clear() {
        cached = null
        key = null
    }
}

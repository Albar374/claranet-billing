package id.pgt.pelanggan

import android.app.Application
import id.pgt.pelanggan.data.ApiClient
import id.pgt.pelanggan.data.ApiException
import id.pgt.pelanggan.data.AuthResponse
import id.pgt.pelanggan.data.CoreApi
import id.pgt.pelanggan.data.Customer
import id.pgt.pelanggan.data.SessionStore
import id.pgt.pelanggan.notify.NotificationPoller
import id.pgt.pelanggan.notify.NotifyChannels
import id.pgt.pelanggan.update.UpdateChecker
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

/** Status sesi aplikasi. */
sealed interface AuthState {
    data object Checking : AuthState
    data object LoggedOut : AuthState
    /** [pickAccount] = true → tampilkan pemilih akun dulu (nomor WA punya beberapa akun). */
    data class LoggedIn(val customer: Customer, val pickAccount: Boolean = false) : AuthState
    /** Token ada tapi server tak terjangkau dan belum ada data tersimpan. */
    data class Offline(val message: String) : AuthState
}

class PelangganApp : Application() {
    lateinit var session: SessionStore
        private set
    lateinit var api: ApiClient
        private set
    lateinit var updater: UpdateChecker
        private set

    val scope = CoroutineScope(SupervisorJob() + Dispatchers.Main.immediate)
    private val _auth = MutableStateFlow<AuthState>(AuthState.Checking)
    val auth: StateFlow<AuthState> = _auth.asStateFlow()

    override fun onCreate() {
        super.onCreate()
        instance = this
        session = SessionStore(this)
        api = ApiClient(session)
        updater = UpdateChecker(scope)
        NotifyChannels.ensure(this)
        scope.launch { api.unauthorized.collect { clearSession() } }
        refreshSession()
        // Hanya pastikan jadwal (proses juga bisa dibuat WorkManager di latar); poll segera ada di MainActivity.onResume.
        NotificationPoller.schedule(this)
    }

    /** Validasi token tersimpan ke server (GET profile). Offline → pakai data tersimpan. */
    fun refreshSession() {
        if (session.token == null) {
            _auth.value = AuthState.LoggedOut
            return
        }
        val cached = session.customer
        _auth.value = if (cached != null) AuthState.LoggedIn(cached) else AuthState.Checking
        scope.launch {
            try {
                val fresh = CoreApi.profile()
                session.customer = fresh
                updateCustomer(fresh)
                if (_auth.value !is AuthState.LoggedIn) _auth.value = AuthState.LoggedIn(fresh)
            } catch (e: ApiException) {
                when {
                    e.code == 401 || e.code == 403 -> clearSession()
                    cached == null -> _auth.value = AuthState.Offline(e.message ?: "Server tidak terjangkau.")
                }
            }
        }
    }

    /** Simpan hasil verify-otp / login / switch-account. */
    fun onLoggedIn(res: AuthResponse, fromSwitch: Boolean = false) {
        session.token = res.token
        res.company?.let { session.company = it }
        session.customer = res.customer
        // switch-account mengirim daftar tanpa field company & hanya dari DB yang sama → simpan daftar login awal.
        if (!fromSwitch) session.linkedAccounts = res.linkedAccounts
        _auth.value = AuthState.LoggedIn(res.customer, pickAccount = !fromSwitch && res.linkedAccounts.size > 1)
        // Akun (mungkin) berganti → state poller notifikasi mengikuti akun baru.
        NotificationPoller.onSessionChanged(this)
    }

    /** Selesai memilih akun (atau tetap di akun yang ada). */
    fun accountPicked() {
        (_auth.value as? AuthState.LoggedIn)?.let { _auth.value = it.copy(pickAccount = false) }
    }

    /** Perbarui ringkasan pelanggan (mis. dari dashboard/profil). */
    fun updateCustomer(c: Customer) {
        session.customer = c
        (_auth.value as? AuthState.LoggedIn)?.let { _auth.value = it.copy(customer = c) }
    }

    fun logout() {
        val token = session.token
        clearSession()
        if (token != null) scope.launch { runCatching { CoreApi.logout(token) } }
    }

    private fun clearSession() {
        session.clear()
        _auth.value = AuthState.LoggedOut
        NotificationPoller.onSessionChanged(this)
    }

    companion object {
        lateinit var instance: PelangganApp
            private set
    }
}

package id.pgt.staff

import android.app.Application
import android.webkit.CookieManager
import id.pgt.staff.data.Api
import id.pgt.staff.data.ApiException
import id.pgt.staff.data.Me
import id.pgt.staff.data.SessionStore
import id.pgt.staff.update.Updater
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

/** Status sesi aplikasi. */
sealed interface AuthState {
    data object Checking : AuthState
    data object LoggedOut : AuthState
    data class LoggedIn(val me: Me) : AuthState
    /** Token tersimpan tapi server tidak terjangkau — tampilkan opsi coba lagi. */
    data class Offline(val message: String) : AuthState
}

class StaffApp : Application() {
    lateinit var session: SessionStore
        private set
    lateinit var api: Api
        private set
    lateinit var updater: Updater
        private set

    private val scope = CoroutineScope(SupervisorJob())
    private val _auth = MutableStateFlow<AuthState>(AuthState.Checking)
    val auth: StateFlow<AuthState> = _auth.asStateFlow()

    override fun onCreate() {
        super.onCreate()
        session = SessionStore(this)
        api = Api(session)
        updater = Updater(this, session, scope)
        scope.launch { api.unauthorized.collect { clearSession() } }
        refreshSession()
    }

    fun refreshSession() {
        if (session.token == null) {
            _auth.value = AuthState.LoggedOut
            return
        }
        _auth.value = AuthState.Checking
        scope.launch {
            _auth.value = try {
                AuthState.LoggedIn(api.me())
            } catch (e: ApiException) {
                if (e.code == 401 || e.code == 403) {
                    session.token = null
                    AuthState.LoggedOut
                } else AuthState.Offline(e.message ?: "Server tidak terjangkau.")
            }
        }
    }

    fun onLoggedIn(me: Me) {
        session.token = me.token
        _auth.value = AuthState.LoggedIn(me.copy(token = null))
    }

    /** Perbarui data akun di sesi aktif (mis. setelah ganti foto profil); token tetap. */
    fun updateMe(me: Me) {
        if (_auth.value is AuthState.LoggedIn) _auth.value = AuthState.LoggedIn(me.copy(token = null))
    }

    fun logout() {
        val token = session.token
        clearSession()
        if (token != null) scope.launch { runCatching { api.logout(token) } }
    }

    private fun clearSession() {
        session.token = null
        // Sesi web di WebView (cookie Laravel) ikut dibuang agar akun berikutnya tidak mewarisinya.
        runCatching { CookieManager.getInstance().removeAllCookies(null); CookieManager.getInstance().flush() }
        _auth.value = AuthState.LoggedOut
    }
}

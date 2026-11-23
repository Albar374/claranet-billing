package id.pgt.pelanggan

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.runtime.getValue
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.pgt.pelanggan.ui.auth.AccountPickerScreen
import id.pgt.pelanggan.ui.auth.LoginScreen
import id.pgt.pelanggan.ui.auth.SplashScreen
import id.pgt.pelanggan.ui.common.PelangganTheme
import id.pgt.pelanggan.ui.nav.AppNav
import id.pgt.pelanggan.update.UpdateDialog

/**
 * Akar UI: Splash (cek sesi) → Login → [pemilih akun bila multi-akun] → AppNav (bottom nav 5 tab).
 * Saat sesi berganti (logout / 401) seluruh graf navigasi dibuang otomatis.
 */
class MainActivity : ComponentActivity() {
    private val app get() = application as PelangganApp

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContent {
            PelangganTheme {
                val auth by app.auth.collectAsStateWithLifecycle()
                when (val s = auth) {
                    AuthState.Checking -> SplashScreen()
                    is AuthState.Offline -> SplashScreen(s.message, onRetry = app::refreshSession, onLogout = app::logout)
                    AuthState.LoggedOut -> LoginScreen()
                    is AuthState.LoggedIn ->
                        if (s.pickAccount) AccountPickerScreen(onDone = app::accountPicked)
                        else AppNav()
                }
                UpdateDialog()
            }
        }
    }

    override fun onResume() {
        super.onResume()
        app.updater.checkPeriodically()
    }
}

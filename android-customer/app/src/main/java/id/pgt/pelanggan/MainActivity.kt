package id.pgt.pelanggan

import android.content.Intent
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.runtime.getValue
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.navigation.compose.rememberNavController
import id.pgt.pelanggan.ui.auth.AccountPickerScreen
import id.pgt.pelanggan.ui.auth.LoginScreen
import id.pgt.pelanggan.ui.auth.SplashScreen
import id.pgt.pelanggan.ui.common.PelangganTheme
import id.pgt.pelanggan.notify.NotifTarget
import id.pgt.pelanggan.notify.NotifTargetHandler
import id.pgt.pelanggan.notify.NotificationPermissionPrompt
import id.pgt.pelanggan.notify.NotificationPoller
import id.pgt.pelanggan.notify.PendingNotifNav
import id.pgt.pelanggan.ui.nav.AppNav
import id.pgt.pelanggan.update.UpdateDialog

/**
 * Akar UI: Splash (cek sesi) → Login → [pemilih akun bila multi-akun] → AppNav (bottom nav 5 tab).
 * Saat sesi berganti (logout / 401) seluruh graf navigasi dibuang otomatis.
 * Notifikasi HP yang diketuk → extra intent → [PendingNotifNav] → AppNav membuka layar tujuan.
 */
class MainActivity : ComponentActivity() {
    private val app get() = application as PelangganApp

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        // Dibuka dari notifikasi HP (bukan pemulihan setelah rotasi/proses dibunuh).
        if (savedInstanceState == null) PendingNotifNav.post(NotifTarget.consume(intent))
        setContent {
            PelangganTheme {
                val auth by app.auth.collectAsStateWithLifecycle()
                when (val s = auth) {
                    AuthState.Checking -> SplashScreen()
                    is AuthState.Offline -> SplashScreen(s.message, onRetry = app::refreshSession, onLogout = app::logout)
                    AuthState.LoggedOut -> LoginScreen()
                    is AuthState.LoggedIn ->
                        if (s.pickAccount) AccountPickerScreen(onDone = app::accountPicked)
                        else {
                            val nav = rememberNavController()
                            AppNav(nav)
                            NotifTargetHandler(nav)
                            NotificationPermissionPrompt()
                        }
                }
                UpdateDialog()
            }
        }
    }

    override fun onResume() {
        super.onResume()
        app.updater.checkPeriodically()
        NotificationPoller.runNow(this)
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        PendingNotifNav.post(NotifTarget.consume(intent))
    }
}

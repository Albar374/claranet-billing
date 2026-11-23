package id.pgt.pelanggan.notify

import android.Manifest
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.provider.Settings
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.KeyboardArrowRight
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.NotificationsOff
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LifecycleEventEffect
import androidx.navigation.NavHostController
import id.pgt.pelanggan.PelangganApp
import kotlinx.coroutines.flow.first

private const val EXPLAIN =
    "Dapatkan pemberitahuan tagihan baru, pembayaran diterima, perkembangan tiket, dan info gangguan jaringan langsung di HP Anda."

/**
 * Dialog penjelasan sebelum meminta izin POST_NOTIFICATIONS (Android 13+). Tampil sekali setelah login;
 * "Nanti saja" tidak ditanya lagi (bisa diaktifkan dari layar Akun).
 */
@Composable
fun NotificationPermissionPrompt() {
    if (Build.VERSION.SDK_INT < 33) return
    val context = LocalContext.current
    val prefs = remember { NotifyPrefs(context) }
    var show by remember { mutableStateOf(prefs.userEnabled && !prefs.permissionAsked && !NotificationPoller.canPost(context)) }
    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { }
    if (!show) return
    AlertDialog(
        onDismissRequest = { prefs.permissionAsked = true; show = false },
        icon = { Icon(Icons.Outlined.Notifications, null) },
        title = { Text("Aktifkan notifikasi?") },
        text = { Text(EXPLAIN) },
        confirmButton = {
            Button(onClick = {
                prefs.permissionAsked = true
                show = false
                launcher.launch(Manifest.permission.POST_NOTIFICATIONS)
            }) { Text("Izinkan") }
        },
        dismissButton = { TextButton(onClick = { prefs.permissionAsked = true; show = false }) { Text("Nanti saja") } },
    )
}

/** Jalankan navigasi dari notifikasi yang diketuk setelah graf navigasi siap. */
@Composable
fun NotifTargetHandler(nav: NavHostController) {
    val target by PendingNotifNav.target.collectAsState()
    LaunchedEffect(target) {
        val t = target ?: return@LaunchedEffect
        nav.currentBackStackEntryFlow.first()
        PendingNotifNav.clear()
        // Notifikasi milik akun lain (sudah ganti akun) → cukup buka aplikasi.
        val current = NotifyPrefs.accountKey(PelangganApp.instance.session)
        if (t.account != null && t.account != current) return@LaunchedEffect
        runCatching { nav.openNotifTarget(t) }
    }
}

/** Baris pengaturan untuk grup "Notifikasi" di layar Akun: sakelar + status izin sistem. */
@Composable
fun NotificationSettingsRows() {
    val context = LocalContext.current
    val prefs = remember { NotifyPrefs(context) }
    var enabled by remember { mutableStateOf(prefs.userEnabled) }
    var allowed by remember { mutableStateOf(NotificationPoller.canPost(context)) }
    LifecycleEventEffect(Lifecycle.Event.ON_RESUME) { allowed = NotificationPoller.canPost(context) }
    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { ok ->
        allowed = NotificationPoller.canPost(context)
        if (!ok) openNotificationSettings(context)
    }

    fun toggle(on: Boolean) {
        enabled = on
        NotificationPoller.setUserEnabled(context, on)
        if (on && !allowed) {
            if (Build.VERSION.SDK_INT >= 33) launcher.launch(Manifest.permission.POST_NOTIFICATIONS)
            else openNotificationSettings(context)
        }
    }

    Row(
        Modifier.fillMaxWidth().clickable { toggle(!enabled) }.padding(horizontal = 16.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(Icons.Outlined.Notifications, null, tint = MaterialTheme.colorScheme.primary)
        Spacer(Modifier.width(14.dp))
        Column(Modifier.weight(1f)) {
            Text("Notifikasi", style = MaterialTheme.typography.bodyLarge)
            val sub = when {
                !enabled -> "Mati"
                !prefs.serverEnabled -> "Belum diaktifkan oleh penyedia layanan"
                else -> "Tagihan, pembayaran, tiket & gangguan"
            }
            Text(sub, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        Switch(checked = enabled, onCheckedChange = { toggle(it) })
    }
    if (enabled) {
        HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant.copy(alpha = 0.5f))
        Row(
            Modifier.fillMaxWidth().clickable { openNotificationSettings(context) }.padding(horizontal = 16.dp, vertical = 14.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Icon(
                if (allowed) Icons.Outlined.CheckCircle else Icons.Outlined.NotificationsOff, null,
                tint = if (allowed) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.error,
            )
            Spacer(Modifier.width(14.dp))
            Column(Modifier.weight(1f)) {
                Text(if (allowed) "Izin notifikasi diberikan" else "Izin notifikasi ditolak", style = MaterialTheme.typography.bodyLarge)
                Text(
                    if (allowed) "Atur jenis notifikasi di pengaturan sistem" else "Ketuk untuk membuka pengaturan dan mengizinkan",
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
            Icon(Icons.AutoMirrored.Outlined.KeyboardArrowRight, null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

/** Buka pengaturan notifikasi aplikasi ini (fallback: detail aplikasi). */
fun openNotificationSettings(context: Context) {
    val intent = Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS)
        .putExtra(Settings.EXTRA_APP_PACKAGE, context.packageName)
        .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
    try {
        context.startActivity(intent)
    } catch (_: ActivityNotFoundException) {
        runCatching {
            context.startActivity(
                Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:${context.packageName}"))
                    .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            )
        }
    }
}

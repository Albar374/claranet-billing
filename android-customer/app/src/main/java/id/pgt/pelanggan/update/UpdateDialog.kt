package id.pgt.pelanggan.update

import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.SystemUpdate
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.DialogProperties
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.pgt.pelanggan.BuildConfig
import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.ui.common.openUrl

/** Dialog "Versi baru tersedia" — dipasang sekali di MainActivity, tampil di atas layar mana pun. */
@Composable
fun UpdateDialog() {
    val updater = PelangganApp.instance.updater
    val v by updater.available.collectAsStateWithLifecycle()
    val info = v ?: return
    val context = LocalContext.current
    val mandatory = UpdateChecker.isMandatory(info)

    AlertDialog(
        onDismissRequest = { if (!mandatory) updater.dismiss() },
        properties = DialogProperties(dismissOnClickOutside = false, dismissOnBackPress = !mandatory),
        icon = { Icon(Icons.Outlined.SystemUpdate, null) },
        title = { Text("Versi baru tersedia") },
        text = {
            Column(Modifier.heightIn(max = 280.dp).verticalScroll(rememberScrollState())) {
                Text(
                    "Versi ${info.latestVersion.ifBlank { info.latestVersionCode.toString() }} (terpasang ${BuildConfig.VERSION_NAME}).",
                    style = MaterialTheme.typography.bodyMedium,
                )
                if (mandatory) Text(
                    "Pembaruan ini wajib dipasang agar aplikasi tetap bisa dipakai.",
                    color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodyMedium,
                )
                if (info.releaseNotes.isNotBlank()) Text(
                    info.releaseNotes, style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
        },
        confirmButton = { Button(onClick = { openUrl(context, info.apkUrl) }) { Text("Unduh") } },
        dismissButton = if (mandatory) null else ({ TextButton(onClick = updater::dismiss) { Text("Nanti") } }),
    )
}

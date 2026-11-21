package id.pgt.staff.update

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.SystemUpdate
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.pgt.staff.BuildConfig
import id.pgt.staff.StaffApp
import id.pgt.staff.ui.ds.TgBadge
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgDialog
import id.pgt.staff.ui.ds.TgProgress
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint

/** Dialog pembaruan aplikasi — tampil di atas layar mana pun (termasuk login). */
@Composable
fun UpdateDialog(app: StaffApp) {
    val updater = app.updater
    val state by updater.state.collectAsStateWithLifecycle()
    val context = LocalContext.current
    UpdateDialogContent(
        state = state,
        onStart = { updater.start(it) },
        onOpenSettings = { updater.openPermissionSettings(context) },
        onDismiss = updater::dismiss,
    )
}

/** Tampilan dialog pembaruan stateless (dipakai dialog asli & preview). Idle = tidak tampil. */
@Composable
fun UpdateDialogContent(
    state: UpdateState,
    onStart: (AppVersion) -> Unit,
    onOpenSettings: () -> Unit,
    onDismiss: () -> Unit,
) {
    val s = state
    if (s == UpdateState.Idle) return

    val version = when (s) {
        is UpdateState.Available -> s.version
        is UpdateState.Downloading -> s.version
        is UpdateState.NeedPermission -> s.version
        is UpdateState.Installing -> s.version
        is UpdateState.Failed -> s.version
        UpdateState.Idle -> null
    }
    val mandatory = version?.mandatory == true
    val busy = s is UpdateState.Downloading || s is UpdateState.Installing
    val failed = s is UpdateState.Failed
    val c = TgTheme.colors

    TgDialog(
        // Back hanya menutup bila tidak wajib & tidak sedang mengunduh/memasang; ketuk luar tidak menutup.
        onDismiss = { if (!mandatory && !busy) onDismiss() },
        title = if (failed) "Pembaruan gagal" else "Pembaruan tersedia",
        icon = if (failed) Icons.Outlined.ErrorOutline else Icons.Outlined.SystemUpdate,
        iconTheme = if (failed) TgTint.Red else TgTint.Blue,
        dismissOnOutside = false,
        content = {
            if (version != null) {
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
                    Text(
                        "Versi ${version.versionName.ifBlank { version.versionCode.toString() }} " +
                            "(terpasang ${BuildConfig.VERSION_NAME})" +
                            (if (version.size > 0) " · ${"%.1f".format(version.size / 1_048_576.0)} MB" else ""),
                        style = TgTheme.type.body(3), color = c.colorMuted, modifier = Modifier.weight(1f, fill = false),
                    )
                    if (mandatory) TgBadge("Wajib", theme = TgTint.Red, solid = true)
                }
            }
            if (mandatory) {
                Spacer(Modifier.height(TgSpace.s2))
                Text(
                    "Versi ini wajib dipasang agar aplikasi tetap bisa dipakai.",
                    style = TgTheme.type.body(3), color = c.tint(TgTint.Red).surface1.color,
                )
            }
            if (!version?.notes.isNullOrBlank() && !failed) {
                Spacer(Modifier.height(TgSpace.s3))
                val shape = RoundedCornerShape(TgRadius.r4)
                Text(
                    version!!.notes, style = TgTheme.type.body(3), color = c.color,
                    modifier = Modifier.fillMaxWidth().heightIn(max = 180.dp)
                        .background(c.color(2), shape).border(1.dp, c.borderColor, shape)
                        .verticalScroll(rememberScrollState()).padding(TgSpace.s3),
                )
            }
            Spacer(Modifier.height(TgSpace.s3))
            when (s) {
                is UpdateState.Downloading -> {
                    TgProgress(s.progress, Modifier.fillMaxWidth(), theme = TgTint.Blue)
                    Spacer(Modifier.height(TgSpace.s2))
                    Text(
                        "Mengunduh… ${(s.progress * 100).toInt()}%",
                        style = TgTheme.type.body(2).merge(TgTheme.type.tabular), color = c.colorMuted,
                        modifier = Modifier.semantics { liveRegion = LiveRegionMode.Polite },
                    )
                }
                is UpdateState.Installing -> {
                    TgProgress(null, Modifier.fillMaxWidth(), theme = TgTint.Blue)
                    Spacer(Modifier.height(TgSpace.s2))
                    Text("Memasang… ketuk \"Update\" bila Android meminta konfirmasi.", style = TgTheme.type.body(2), color = c.colorMuted)
                }
                is UpdateState.NeedPermission -> Text(
                    "Izinkan ${BuildConfig.APP_NAME} memasang aplikasi: tekan \"Buka pengaturan\", aktifkan " +
                        "\"Izinkan dari sumber ini\", lalu kembali ke aplikasi.",
                    style = TgTheme.type.body(3), color = c.color,
                )
                is UpdateState.Failed -> Text(s.message, style = TgTheme.type.body(3), color = c.color)
                else -> Text("Pembaruan diunduh dan dipasang langsung dari aplikasi.", style = TgTheme.type.body(2), color = c.colorMuted)
            }
        },
        actions = {
            if (!mandatory && !busy) {
                TgButton(if (failed) "Tutup" else "Nanti", onDismiss, variant = TgButtonVariant.Outlined, size = TgControlSize.S3)
            }
            when (s) {
                is UpdateState.Available -> TgButton("Update sekarang", { onStart(s.version) }, theme = TgTint.Blue, solid = true, size = TgControlSize.S3)
                is UpdateState.NeedPermission -> TgButton("Buka pengaturan", onOpenSettings, theme = TgTint.Blue, solid = true, size = TgControlSize.S3)
                is UpdateState.Failed -> if (s.version != null) TgButton("Coba lagi", { onStart(s.version) }, theme = TgTint.Blue, solid = true, size = TgControlSize.S3)
                else -> Unit
            }
        },
    )
}

package id.pgt.staff.ui.screens.account

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.statusBars
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.background
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.Visibility
import androidx.compose.material.icons.outlined.VisibilityOff
import androidx.compose.material3.Scaffold
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalFocusManager
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import id.pgt.staff.data.ApiException
import id.pgt.staff.deps
import id.pgt.staff.ui.components.Banner
import id.pgt.staff.ui.components.Tone
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgDialog
import id.pgt.staff.ui.ds.TgField
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgInput
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgTopBar
import id.pgt.staff.ui.ds.motion.enter3d
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.launch

private const val MIN_LENGTH = 8

/** Ganti password sendiri. Sesi lain (HP lain & browser) dikeluarkan server; aplikasi ini tetap masuk. */
@Composable
fun ChangePasswordScreen(onBack: () -> Unit) {
    val d = deps()
    val scope = rememberCoroutineScope()
    val focus = LocalFocusManager.current
    // Password sengaja tidak disimpan ke saved state (tidak ikut bundle saat proses dimatikan).
    var current by remember { mutableStateOf("") }
    var new by remember { mutableStateOf("") }
    var confirm by remember { mutableStateOf("") }
    var currentError by remember { mutableStateOf<String?>(null) }
    var newError by remember { mutableStateOf<String?>(null) }
    var confirmError by remember { mutableStateOf<String?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var sending by remember { mutableStateOf(false) }
    var success by remember { mutableStateOf<String?>(null) }

    fun submit() {
        currentError = if (current.isEmpty()) "Password saat ini wajib diisi." else null
        newError = when {
            new.isEmpty() -> "Password baru wajib diisi."
            new.length < MIN_LENGTH -> "Password baru minimal $MIN_LENGTH karakter."
            new == current -> "Password baru harus berbeda dari password saat ini."
            else -> null
        }
        confirmError = when {
            confirm.isEmpty() -> "Ulangi password baru."
            confirm != new -> "Konfirmasi password tidak sama."
            else -> null
        }
        if (currentError != null || newError != null || confirmError != null) return
        focus.clearFocus()
        sending = true; error = null
        scope.launch {
            try {
                val res = d.api.changePassword(current, new, confirm)
                success = res.message.ifBlank { "Password berhasil diganti." }
            } catch (e: CancellationException) {
                throw e
            } catch (e: ApiException) {
                error = e.message ?: "Password gagal diganti."
            } catch (e: Exception) {
                error = e.message ?: "Password gagal diganti."
            } finally { sending = false }
        }
    }

    ChangePasswordContent(
        current = current, onCurrentChange = { current = it; currentError = null }, currentError = currentError,
        new = new, onNewChange = { new = it; newError = null }, newError = newError,
        confirm = confirm, onConfirmChange = { confirm = it; confirmError = null }, confirmError = confirmError,
        error = error, sending = sending,
        onSubmit = ::submit, onBack = onBack,
    )

    success?.let { msg ->
        PasswordChangedDialog(msg, onDone = { success = null; onBack() })
    }
}

/** Form ganti password stateless (dipakai layar asli & preview). */
@Composable
fun ChangePasswordContent(
    current: String,
    onCurrentChange: (String) -> Unit,
    currentError: String?,
    new: String,
    onNewChange: (String) -> Unit,
    newError: String?,
    confirm: String,
    onConfirmChange: (String) -> Unit,
    confirmError: String?,
    error: String?,
    sending: Boolean,
    onSubmit: () -> Unit,
    onBack: () -> Unit,
) {
    val focus = LocalFocusManager.current
    val c = TgTheme.colors
    Scaffold(
        containerColor = c.page,
        topBar = { TgTopBar("Ganti password", onBack = onBack, insets = WindowInsets.statusBars) },
        bottomBar = {
            Column(Modifier.background(c.page).navigationBarsPadding().imePadding()) {
                TgSeparator()
                TgButton(
                    "Simpan password", onSubmit,
                    Modifier.fillMaxWidth().padding(TgSpace.s3_5),
                    theme = TgTint.Blue, solid = true, size = TgControlSize.S5,
                    loading = sending, iconLeft = Icons.Outlined.Lock,
                )
            }
        },
    ) { pad ->
        Column(
            Modifier.fillMaxSize().padding(pad).verticalScroll(rememberScrollState()).padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
            verticalArrangement = Arrangement.spacedBy(TgSpace.s3_5),
        ) {
            Banner("Setelah diganti, akun Anda di perangkat lain dan di browser akan keluar otomatis. Aplikasi ini tetap masuk.", Tone.Info)
            TgCard(Modifier.enter3d(0), radius = id.pgt.staff.ui.ds.TgRadius.card, padding = androidx.compose.foundation.layout.PaddingValues(TgSpace.cardPadding)) {
                Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3_5)) {
                    PasswordField(
                        "Password saat ini", current, onCurrentChange, currentError,
                        imeAction = ImeAction.Next, onIme = { focus.moveFocus(androidx.compose.ui.focus.FocusDirection.Down) },
                    )
                    PasswordField(
                        "Password baru", new, onNewChange, newError,
                        supporting = "Minimal $MIN_LENGTH karakter.",
                        imeAction = ImeAction.Next, onIme = { focus.moveFocus(androidx.compose.ui.focus.FocusDirection.Down) },
                    )
                    PasswordField(
                        "Ulangi password baru", confirm, onConfirmChange, confirmError,
                        imeAction = ImeAction.Done, onIme = onSubmit,
                    )
                }
            }
            error?.let { Banner(it, Tone.Danger) }
        }
    }
}

/** Dialog sukses ganti password (tidak bisa ditutup selain lewat "Selesai"). */
@Composable
fun PasswordChangedDialog(message: String, onDone: () -> Unit) {
    TgDialog(
        onDismiss = {},
        title = "Password diubah",
        description = message,
        icon = Icons.Outlined.CheckCircle,
        iconTheme = TgTint.Green,
        dismissOnOutside = false,
        actions = { TgButton("Selesai", onDone, theme = TgTint.Blue, solid = true, size = TgControlSize.S3) },
    )
}

@Composable
private fun PasswordField(
    label: String,
    value: String,
    onChange: (String) -> Unit,
    error: String?,
    supporting: String? = null,
    imeAction: ImeAction,
    onIme: () -> Unit,
) {
    var visible by remember { mutableStateOf(false) }
    TgField(label, help = supporting, error = error) {
        TgInput(
            value = value, onValueChange = { if (it.length <= 128) onChange(it) },
            isError = error != null,
            contentDescription = label,
            leadingIcon = Icons.Outlined.Lock,
            visualTransformation = if (visible) VisualTransformation.None else PasswordVisualTransformation(),
            trailing = {
                TgIconButton(
                    if (visible) Icons.Outlined.VisibilityOff else Icons.Outlined.Visibility,
                    contentDescription = if (visible) "Sembunyikan password" else "Tampilkan password",
                    onClick = { visible = !visible }, size = TgControlSize.S2,
                )
            },
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, imeAction = imeAction),
            keyboardActions = KeyboardActions(onNext = { onIme() }, onDone = { onIme() }),
        )
    }
}

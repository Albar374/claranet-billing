package id.pgt.pelanggan.ui.account

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Visibility
import androidx.compose.material.icons.outlined.VisibilityOff
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.safeCall
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.toast
import kotlinx.coroutines.launch

/** POST change-password {current_password, new_password (min 6)}. */
@Composable
fun ChangePasswordScreen(nav: NavController) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var current by remember { mutableStateOf("") }
    var new by remember { mutableStateOf("") }
    var confirm by remember { mutableStateOf("") }
    var show by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }

    val newError = if (new.isNotEmpty() && new.length < 6) "Minimal 6 karakter." else null
    val confirmError = if (confirm.isNotEmpty() && confirm != new) "Konfirmasi tidak sama." else null
    val valid = current.isNotEmpty() && new.length >= 6 && confirm == new && !busy

    fun submit() {
        if (!valid) return
        busy = true
        error = null
        scope.launch {
            val r = safeCall { AccountApi.changePassword(current, new) }
            busy = false
            when (r) {
                is ApiResult.Success -> {
                    toast(context, r.data.message ?: "Password berhasil diubah.")
                    nav.popBackStack()
                }
                is ApiResult.Error -> error = r.message
            }
        }
    }

    val transform = if (show) VisualTransformation.None else PasswordVisualTransformation()
    val eye: @Composable () -> Unit = {
        IconButton(onClick = { show = !show }) {
            Icon(if (show) Icons.Outlined.VisibilityOff else Icons.Outlined.Visibility, if (show) "Sembunyikan" else "Tampilkan")
        }
    }

    AppScaffold("Ganti Password", nav) { pad ->
        Column(
            Modifier.padding(pad).fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp),
        ) {
            SectionCard {
                Text(
                    "Password dipakai untuk masuk lewat nomor HP + password (aplikasi & portal pelanggan). Masuk lewat kode OTP WhatsApp tetap bisa.",
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
                Column(Modifier.padding(top = 12.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(
                        value = current, onValueChange = { current = it; error = null }, singleLine = true,
                        label = { Text("Password saat ini") }, visualTransformation = transform, trailingIcon = eye,
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, imeAction = ImeAction.Next),
                        modifier = Modifier.fillMaxWidth(),
                    )
                    OutlinedTextField(
                        value = new, onValueChange = { new = it; error = null }, singleLine = true,
                        label = { Text("Password baru") }, visualTransformation = transform,
                        isError = newError != null, supportingText = { Text(newError ?: "Minimal 6 karakter") },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, imeAction = ImeAction.Next),
                        modifier = Modifier.fillMaxWidth(),
                    )
                    OutlinedTextField(
                        value = confirm, onValueChange = { confirm = it; error = null }, singleLine = true,
                        label = { Text("Ulangi password baru") }, visualTransformation = transform,
                        isError = confirmError != null, supportingText = confirmError?.let { e -> { Text(e) } },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, imeAction = ImeAction.Done),
                        modifier = Modifier.fillMaxWidth(),
                    )
                }
                error?.let { Text(it, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodyMedium) }
            }
            Button(onClick = ::submit, enabled = valid, modifier = Modifier.fillMaxWidth()) {
                if (busy) CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
                else Text("Simpan Password")
            }
        }
    }
}

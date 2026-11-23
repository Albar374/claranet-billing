package id.pgt.pelanggan.ui.auth

import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.combinedClickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.Phone
import androidx.compose.material.icons.outlined.Visibility
import androidx.compose.material.icons.outlined.VisibilityOff
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.SecondaryTabRow
import androidx.compose.material3.Tab
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.TextRange
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.TextFieldValue
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import id.pgt.pelanggan.BuildConfig
import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.R
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.CoreApi
import id.pgt.pelanggan.data.SessionStore
import id.pgt.pelanggan.data.safeCall
import id.pgt.pelanggan.ui.common.Brand
import id.pgt.pelanggan.ui.common.openUrl
import id.pgt.pelanggan.ui.common.toast
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

private const val RESEND_SECONDS = 60

/**
 * Login pelanggan:
 * - Tab "Kode OTP": nomor WhatsApp → POST request-otp → isi 6 digit → POST verify-otp.
 * - Tab "Password": nomor HP + password portal → POST login.
 * Tekan lama logo → ganti alamat server (untuk uji).
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun LoginScreen() {
    val app = PelangganApp.instance
    val context = LocalContext.current
    val scope = rememberCoroutineScope()

    var mode by rememberSaveable { mutableIntStateOf(0) } // 0 = OTP, 1 = password
    var phone by rememberSaveable { mutableStateOf(app.session.lastPhone) }
    var password by rememberSaveable { mutableStateOf("") }
    var showPassword by remember { mutableStateOf(false) }
    /** Nomor ternormalisasi dari server; != null → langkah isi OTP. */
    var otpPhone by rememberSaveable { mutableStateOf<String?>(null) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var showServer by remember { mutableStateOf(false) }

    fun requestOtp() {
        if (phone.filter { it.isDigit() }.length < 9) { error = "Masukkan nomor WhatsApp yang terdaftar."; return }
        busy = true; error = null
        scope.launch {
            when (val r = safeCall { CoreApi.requestOtp(phone.trim()) }) {
                is ApiResult.Success -> {
                    app.session.lastPhone = phone.trim()
                    otpPhone = r.data.phone ?: phone.filter { it.isDigit() }
                    r.data.message?.let { toast(context, it) }
                }
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }

    fun loginPassword() {
        if (phone.filter { it.isDigit() }.length < 9 || password.isBlank()) { error = "Isi nomor HP dan password."; return }
        busy = true; error = null
        scope.launch {
            when (val r = safeCall { CoreApi.login(phone.trim(), password) }) {
                is ApiResult.Success -> { app.session.lastPhone = phone.trim(); app.onLoggedIn(r.data) }
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }

    Box(Modifier.fillMaxSize().background(Brush.verticalGradient(0f to Brand.primary, 0.45f to Brand.primaryDark, 0.45f to MaterialTheme.colorScheme.background))) {
        Column(
            Modifier.fillMaxSize().statusBarsPadding().navigationBarsPadding().imePadding()
                .verticalScroll(rememberScrollState()).padding(horizontal = 20.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Spacer(Modifier.height(36.dp))
            Logo(onLongPress = { showServer = true })
            Spacer(Modifier.height(14.dp))
            Text(BuildConfig.APP_NAME, color = Color.White, style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold)
            Text("Kelola layanan internet Anda", color = Color.White.copy(alpha = 0.85f), style = MaterialTheme.typography.bodyMedium)
            if (app.session.isCustomServer) {
                Text("Server uji: ${app.session.serverUrl}", color = Color.White.copy(alpha = 0.8f), style = MaterialTheme.typography.labelSmall)
            }
            Spacer(Modifier.height(24.dp))

            Card(
                shape = RoundedCornerShape(20.dp),
                colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
                elevation = CardDefaults.cardElevation(4.dp),
                modifier = Modifier.fillMaxWidth(),
            ) {
                Column(Modifier.padding(20.dp)) {
                    val otp = otpPhone
                    if (otp != null) {
                        OtpStep(
                            phoneDisplay = phone, phone = otp,
                            onBack = { otpPhone = null; error = null },
                            onResend = { requestOtp() },
                            busyResend = busy,
                        )
                        return@Column
                    }
                    SecondaryTabRow(selectedTabIndex = mode, containerColor = Color.Transparent) {
                        Tab(selected = mode == 0, onClick = { mode = 0; error = null }, text = { Text("Kode OTP") })
                        Tab(selected = mode == 1, onClick = { mode = 1; error = null }, text = { Text("Password") })
                    }
                    Spacer(Modifier.height(16.dp))
                    OutlinedTextField(
                        value = phone, onValueChange = { phone = it.filter { c -> c.isDigit() || c == '+' }.take(16) },
                        label = { Text(if (mode == 0) "Nomor WhatsApp" else "Nomor HP") },
                        placeholder = { Text("08xxxxxxxxxx") },
                        leadingIcon = { Icon(Icons.Outlined.Phone, null) },
                        singleLine = true,
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone, imeAction = if (mode == 0) ImeAction.Done else ImeAction.Next),
                        keyboardActions = KeyboardActions(onDone = { if (mode == 0) requestOtp() }),
                        modifier = Modifier.fillMaxWidth(),
                    )
                    if (mode == 1) {
                        Spacer(Modifier.height(12.dp))
                        OutlinedTextField(
                            value = password, onValueChange = { password = it },
                            label = { Text("Password") },
                            leadingIcon = { Icon(Icons.Outlined.Lock, null) },
                            trailingIcon = {
                                IconButton(onClick = { showPassword = !showPassword }) {
                                    Icon(if (showPassword) Icons.Outlined.VisibilityOff else Icons.Outlined.Visibility,
                                        if (showPassword) "Sembunyikan password" else "Tampilkan password")
                                }
                            },
                            visualTransformation = if (showPassword) VisualTransformation.None else PasswordVisualTransformation(),
                            singleLine = true,
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, imeAction = ImeAction.Done),
                            keyboardActions = KeyboardActions(onDone = { loginPassword() }),
                            modifier = Modifier.fillMaxWidth(),
                        )
                    } else {
                        Spacer(Modifier.height(8.dp))
                        Text("Kode OTP akan dikirim ke WhatsApp nomor yang terdaftar di layanan Anda.",
                            style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                    error?.let {
                        Spacer(Modifier.height(10.dp))
                        Text(it, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall)
                    }
                    Spacer(Modifier.height(16.dp))
                    Button(
                        onClick = { if (mode == 0) requestOtp() else loginPassword() },
                        enabled = !busy, modifier = Modifier.fillMaxWidth().height(48.dp), shape = RoundedCornerShape(12.dp),
                    ) {
                        if (busy) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
                        else Text(if (mode == 0) "Kirim Kode OTP" else "Masuk")
                    }
                }
            }

            Spacer(Modifier.height(20.dp))
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text("Belum berlangganan?", style = MaterialTheme.typography.bodyMedium)
                TextButton(onClick = { openUrl(context, "/daftar") }) { Text("Daftar online", fontWeight = FontWeight.SemiBold) }
            }
            Text("Versi ${BuildConfig.VERSION_NAME}", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            Spacer(Modifier.height(24.dp))
        }
    }

    if (showServer) ServerDialog(onDismiss = { showServer = false })
}

@OptIn(ExperimentalFoundationApi::class)
@Composable
private fun Logo(onLongPress: () -> Unit) {
    Box(
        Modifier.size(96.dp).background(Color.White, RoundedCornerShape(24.dp))
            .combinedClickable(interactionSource = remember { MutableInteractionSource() }, indication = null,
                onClick = {}, onLongClick = onLongPress)
            .padding(14.dp),
        contentAlignment = Alignment.Center,
    ) {
        Image(painterResource(R.drawable.skynet_logo), contentDescription = BuildConfig.APP_NAME)
    }
}

/** Langkah isi kode OTP 6 digit + kirim ulang dengan hitung mundur. */
@Composable
private fun OtpStep(phoneDisplay: String, phone: String, onBack: () -> Unit, onResend: () -> Unit, busyResend: Boolean) {
    val app = PelangganApp.instance
    val scope = rememberCoroutineScope()
    var code by remember { mutableStateOf(TextFieldValue("")) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var countdown by remember { mutableIntStateOf(RESEND_SECONDS) }
    var resendKey by remember { mutableIntStateOf(0) }
    val focus = remember { FocusRequester() }

    LaunchedEffect(resendKey) {
        countdown = RESEND_SECONDS
        while (countdown > 0) { delay(1000); countdown-- }
    }
    LaunchedEffect(Unit) { runCatching { focus.requestFocus() } }

    fun verify(otp: String) {
        if (otp.length != 6 || busy) return
        busy = true; error = null
        scope.launch {
            when (val r = safeCall { CoreApi.verifyOtp(phone, otp) }) {
                is ApiResult.Success -> app.onLoggedIn(r.data)
                is ApiResult.Error -> { error = r.message; code = TextFieldValue("") }
            }
            busy = false
        }
    }

    Text("Masukkan Kode OTP", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
    Spacer(Modifier.height(4.dp))
    Text("Kode 6 digit telah dikirim ke WhatsApp $phoneDisplay.", style = MaterialTheme.typography.bodySmall,
        color = MaterialTheme.colorScheme.onSurfaceVariant)
    Spacer(Modifier.height(18.dp))

    BasicTextField(
        value = code,
        onValueChange = {
            val digits = it.text.filter { c -> c.isDigit() }.take(6)
            code = TextFieldValue(digits, TextRange(digits.length))
            if (digits.length == 6) verify(digits)
        },
        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.NumberPassword, imeAction = ImeAction.Done),
        keyboardActions = KeyboardActions(onDone = { verify(code.text) }),
        singleLine = true,
        modifier = Modifier.fillMaxWidth().focusRequester(focus),
        decorationBox = {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                repeat(6) { i ->
                    val ch = code.text.getOrNull(i)?.toString().orEmpty()
                    val active = i == code.text.length
                    Box(
                        Modifier.width(44.dp).height(52.dp)
                            .background(
                                if (active) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.surfaceVariant,
                                RoundedCornerShape(12.dp),
                            ),
                        contentAlignment = Alignment.Center,
                    ) { Text(ch, fontSize = 22.sp, fontWeight = FontWeight.Bold, textAlign = TextAlign.Center) }
                }
            }
        },
    )
    error?.let {
        Spacer(Modifier.height(10.dp))
        Text(it, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall)
    }
    Spacer(Modifier.height(16.dp))
    Button(onClick = { verify(code.text) }, enabled = !busy && code.text.length == 6,
        modifier = Modifier.fillMaxWidth().height(48.dp), shape = RoundedCornerShape(12.dp)) {
        if (busy) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
        else Text("Verifikasi")
    }
    Spacer(Modifier.height(8.dp))
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
        TextButton(onClick = onBack) { Text("Ganti nomor") }
        if (countdown > 0) {
            Text("Kirim ulang dalam ${countdown}d", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        } else {
            TextButton(onClick = { onResend(); resendKey++ }, enabled = !busyResend) { Text("Kirim ulang kode") }
        }
    }
}

/** Ganti alamat server (tersembunyi: tekan lama logo). Kosong / default → kembali ke DEFAULT_SERVER. */
@Composable
private fun ServerDialog(onDismiss: () -> Unit) {
    val session = PelangganApp.instance.session
    var url by remember { mutableStateOf(session.serverUrl) }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Alamat server") },
        text = {
            Column {
                Text("Hanya untuk pengujian. Bawaan: ${BuildConfig.DEFAULT_SERVER}", style = MaterialTheme.typography.bodySmall)
                Spacer(Modifier.height(12.dp))
                OutlinedTextField(url, { url = it.trim() }, singleLine = true, label = { Text("URL server") },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Uri), modifier = Modifier.fillMaxWidth())
            }
        },
        confirmButton = {
            TextButton(onClick = { session.serverUrl = SessionStore.normalizeServer(url); onDismiss() }) { Text("Simpan") }
        },
        dismissButton = {
            TextButton(onClick = { session.serverUrl = ""; onDismiss() }) { Text("Pakai bawaan") }
        },
    )
}

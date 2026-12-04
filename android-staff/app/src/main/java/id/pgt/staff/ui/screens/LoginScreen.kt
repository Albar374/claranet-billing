package id.pgt.staff.ui.screens

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.ui.draw.shadow
import id.pgt.staff.ui.ds.motion.floatIdle
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.requiredSize
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Dns
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.Person
import androidx.compose.material.icons.outlined.Visibility
import androidx.compose.material.icons.outlined.VisibilityOff
import androidx.compose.material3.Text
import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.keyframes
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.ui.graphics.graphicsLayer
import id.pgt.staff.ui.ds.motion.LocalTgMotion
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.autofill.ContentType
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawWithCache
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.res.colorResource
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.contentType
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import id.pgt.staff.BuildConfig
import id.pgt.staff.R
import id.pgt.staff.StaffApp
import id.pgt.staff.data.SessionStore
import id.pgt.staff.ui.components.Banner
import id.pgt.staff.ui.components.CopyrightFooter
import id.pgt.staff.ui.components.Tone
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgCardVariant
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.motion.TgAuroraBackground
import id.pgt.staff.ui.ds.motion.TgOrb3D
import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.parallax
import id.pgt.staff.ui.ds.TgField
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgInput
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgShapes
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.tgShadow
import kotlinx.coroutines.launch

@Composable
fun LoginScreen(app: StaffApp) {
    val scope = rememberCoroutineScope()
    var server by rememberSaveable { mutableStateOf(app.session.serverUrl) }
    var showServer by rememberSaveable { mutableStateOf(false) }
    var login by rememberSaveable { mutableStateOf(app.session.lastLogin) }
    var password by rememberSaveable { mutableStateOf("") }
    var showPassword by rememberSaveable { mutableStateOf(false) }
    var loading by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var loginError by remember { mutableStateOf<String?>(null) }
    var passwordError by remember { mutableStateOf<String?>(null) }

    fun submit() {
        loginError = if (login.isBlank()) "Isi username atau email." else null
        passwordError = if (password.isBlank()) "Isi password." else null
        if (loginError != null || passwordError != null) return
        loading = true; error = null
        scope.launch {
            try {
                app.session.serverUrl = server
                server = app.session.serverUrl
                val me = app.api.login(login.trim(), password)
                app.session.lastLogin = login.trim()
                app.onLoggedIn(me)
            } catch (e: Exception) {
                error = e.message ?: "Login gagal."
            } finally {
                loading = false
            }
        }
    }

    LoginContent(
        server = server, onServerChange = { server = it },
        showServer = showServer, onToggleServer = { showServer = !showServer },
        login = login, onLoginChange = { login = it; loginError = null },
        password = password, onPasswordChange = { password = it; passwordError = null },
        showPassword = showPassword, onTogglePassword = { showPassword = !showPassword },
        loading = loading, error = error, loginError = loginError, passwordError = passwordError,
        onSubmit = ::submit,
    )
}


/** Tampilan login stateless (dipakai layar asli & preview). Gaya Tamagui: logo, kartu form, mode server. */
@Composable
fun LoginContent(
    server: String,
    onServerChange: (String) -> Unit,
    showServer: Boolean,
    onToggleServer: () -> Unit,
    login: String,
    onLoginChange: (String) -> Unit,
    password: String,
    onPasswordChange: (String) -> Unit,
    showPassword: Boolean,
    onTogglePassword: () -> Unit,
    loading: Boolean,
    error: String?,
    loginError: String?,
    passwordError: String?,
    onSubmit: () -> Unit,
) {
    val c = TgTheme.colors
    val passwordFocus = remember { FocusRequester() }

    val scroll = rememberScrollState()
    // Guncangan ringan (±6dp, ~360ms) setiap kali pesan error baru muncul; mati saat reduce motion.
    val shake = remember { Animatable(0f) }
    val reduce = LocalTgMotion.current.reduced
    LaunchedEffect(error) {
        if (error != null && !reduce) {
            shake.snapTo(0f)
            shake.animateTo(0f, keyframes {
                durationMillis = 360
                -6f at 50; 6f at 120; -4f at 190; 3f at 260; 0f at 360
            })
        }
    }

    Box(Modifier.fillMaxSize().background(c.page)) {
        // Momen hero: aurora bergerak lambat di belakang separuh atas (statis saat reduce motion).
        TgAuroraBackground(Modifier.fillMaxWidth().height(380.dp).parallax(scroll, 0.3f))
        Box(
            Modifier.fillMaxSize().safeDrawingPadding().imePadding(),
            contentAlignment = Alignment.TopCenter,
        ) {
        Column(
            Modifier.widthIn(max = 440.dp).fillMaxWidth().verticalScroll(scroll)
                .padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s5),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            // Hero: logo Skynet di panel putih yang melayang (satu loop di layar ini). Panel tetap putih
            // di mode gelap karena teks logo hitam.
            Box(
                Modifier.enter3d(0).floatIdle()
                    .shadow(16.dp, RoundedCornerShape(32.dp), clip = false)
                    .clip(RoundedCornerShape(32.dp))
                    .background(Color.White)
                    .padding(horizontal = 18.dp, vertical = 14.dp),
            ) {
                Image(
                    painterResource(R.drawable.skynet_logo), contentDescription = "Logo ${BuildConfig.APP_NAME}",
                    modifier = Modifier.width(156.dp).aspectRatio(1124f / 1022f),
                )
            }
            Spacer(Modifier.height(TgSpace.s3))
            Text(
                BuildConfig.APP_NAME.uppercase().let { if (it.endsWith(" STAF")) it else "$it STAFF" }, style = TgTheme.type.label(1).copy(letterSpacing = 1.5.sp),
                color = c.colorMuted, textAlign = TextAlign.Center, modifier = Modifier.enter3d(1),
            )
            Spacer(Modifier.height(TgSpace.s2))
            Text(
                "Masuk ke akun Anda", style = TgTheme.type.displaySmall, color = c.color, textAlign = TextAlign.Center,
                modifier = Modifier.enter3d(1).semantics { heading() },
            )
            Spacer(Modifier.height(TgSpace.s2))
            Text(
                "Pakai akun billing Anda. Absensi, pekerjaan, dan HR tampil sesuai peran.",
                style = TgTheme.type.paragraph, color = c.colorMuted, textAlign = TextAlign.Center,
                modifier = Modifier.enter3d(2),
            )
            Spacer(Modifier.height(TgSpace.s6))

            // Kartu form kaca di atas aurora, masuk dengan entrance 3D (rotationX 12° → 0).
            TgCard(
                Modifier.fillMaxWidth().enter3d(3, degrees = 14f), variant = TgCardVariant.Glass,
                radius = TgRadius.card, padding = androidx.compose.foundation.layout.PaddingValues(TgSpace.cardPadding),
            ) {
                Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s3_5)) {
                    TgField("Username atau email", error = loginError) {
                        TgInput(
                            value = login, onValueChange = onLoginChange,
                            placeholder = "nama@perusahaan.id",
                            leadingIcon = Icons.Outlined.Person,
                            isError = loginError != null,
                            contentDescription = "Username atau email",
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email, imeAction = ImeAction.Next),
                            keyboardActions = KeyboardActions(onNext = { passwordFocus.requestFocus() }),
                            modifier = Modifier.semantics { contentType = ContentType.Username },
                        )
                    }
                    TgField("Password", error = passwordError) {
                        TgInput(
                            value = password, onValueChange = onPasswordChange,
                            placeholder = "Password",
                            leadingIcon = Icons.Outlined.Lock,
                            isError = passwordError != null,
                            contentDescription = "Password",
                            visualTransformation = if (showPassword) VisualTransformation.None else PasswordVisualTransformation(),
                            trailing = {
                                TgIconButton(
                                    if (showPassword) Icons.Outlined.VisibilityOff else Icons.Outlined.Visibility,
                                    contentDescription = if (showPassword) "Sembunyikan password" else "Tampilkan password",
                                    onClick = onTogglePassword, size = TgControlSize.S2,
                                )
                            },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, imeAction = ImeAction.Done),
                            keyboardActions = KeyboardActions(onDone = { onSubmit() }),
                            modifier = Modifier.focusRequester(passwordFocus).semantics { contentType = ContentType.Password },
                        )
                    }
                    AnimatedVisibility(error != null) {
                        Banner(error.orEmpty(), Tone.Danger, Modifier.graphicsLayer { translationX = shake.value * density })
                    }
                    TgButton(
                        "Masuk", onSubmit, Modifier.fillMaxWidth(),
                        theme = TgTint.Blue, solid = true, size = TgControlSize.S5, loading = loading,
                    )
                }
            }

            Spacer(Modifier.height(TgSpace.s3_5))
            // Mode server: alamat billing aktif + panel ganti server.
            TgCard(Modifier.fillMaxWidth().enter3d(4), radius = TgRadius.card, padding = androidx.compose.foundation.layout.PaddingValues(horizontal = TgSpace.s3_5, vertical = TgSpace.s2)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    androidx.compose.material3.Icon(Icons.Outlined.Dns, contentDescription = null, tint = c.colorMuted, modifier = Modifier.size(18.dp))
                    Spacer(Modifier.width(TgSpace.s2_5))
                    Column(Modifier.weight(1f)) {
                        Text("Server", style = TgTheme.type.body(1), color = c.colorMuted)
                        Text(
                            SessionStore.normalizeServer(server).removePrefix("https://").removePrefix("http://"),
                            style = TgTheme.type.body(3), color = c.color, maxLines = 1,
                        )
                    }
                    TgButton(
                        if (showServer) "Tutup" else "Ganti server", onToggleServer,
                        variant = TgButtonVariant.Chromeless, size = TgControlSize.S3,
                    )
                }
                AnimatedVisibility(showServer) {
                    Column(Modifier.padding(top = TgSpace.s2), verticalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
                        TgSeparator()
                        TgField("Alamat server billing") {
                            TgInput(
                                value = server, onValueChange = onServerChange,
                                placeholder = "https://billing.perusahaan.id",
                                contentDescription = "Alamat server billing",
                                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Uri, imeAction = ImeAction.Done),
                            )
                        }
                        if (SessionStore.normalizeServer(server).startsWith("http://")) {
                            Banner("Server memakai HTTP tanpa enkripsi. Gunakan hanya di jaringan kantor (LAN/VPN).", Tone.Warning)
                        }
                        Spacer(Modifier.height(TgSpace.s1_5))
                    }
                }
            }
            Spacer(Modifier.height(TgSpace.s6))
            Text("Versi ${BuildConfig.VERSION_NAME}", style = TgTheme.type.body(1), color = c.colorMuted)
            CopyrightFooter()
        }
    }
    }
}

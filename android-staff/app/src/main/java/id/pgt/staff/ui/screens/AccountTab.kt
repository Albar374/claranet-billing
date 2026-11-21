package id.pgt.staff.ui.screens

import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.clickable
import androidx.compose.material.icons.outlined.Delete
import androidx.compose.material.icons.outlined.Videocam
import androidx.compose.material.icons.outlined.PhotoCamera
import androidx.compose.material.icons.outlined.PhotoLibrary
import androidx.compose.material3.Icon
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import coil.compose.AsyncImage
import id.pgt.staff.data.Me
import id.pgt.staff.ui.components.Files
import id.pgt.staff.ui.ds.TgSheet
import id.pgt.staff.ui.ds.TgSpinner
import id.pgt.staff.ui.ds.TgToastHost
import id.pgt.staff.ui.ds.rememberTgToastState
import java.io.File
import kotlinx.coroutines.launch
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.ui.graphics.Brush
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.Logout
import androidx.compose.material.icons.outlined.Badge
import androidx.compose.material.icons.outlined.BeachAccess
import androidx.compose.material.icons.outlined.Dns
import androidx.compose.material.icons.outlined.Savings
import androidx.compose.material.icons.outlined.Flip
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.MilitaryTech
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.SystemUpdate
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.layout.SubcomposeLayout
import androidx.compose.ui.unit.Constraints
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.pgt.staff.BuildConfig
import id.pgt.staff.data.StaffUser
import id.pgt.staff.data.TeknisiProfile
import id.pgt.staff.deps
import id.pgt.staff.ui.components.CopyrightFooter
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.UiState
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.ds.TgAlertDialog
import id.pgt.staff.ui.ds.TgAvatar
import id.pgt.staff.ui.ds.TgBadge
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgCardVariant
import id.pgt.staff.ui.ds.TgShapes
import id.pgt.staff.ui.ds.motion.TgFlipCard
import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.shimmerSheen
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgIconTile
import id.pgt.staff.ui.ds.TgListItem
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSectionHeader
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgTopBar
import id.pgt.staff.ui.ds.TgYGroup

@Composable
fun AccountTab(
    onChangePassword: () -> Unit,
    onPayslips: (() -> Unit)? = null,
    onLoans: (() -> Unit)? = null,
    onEmployment: (() -> Unit)? = null,
    onLeaveBalance: (() -> Unit)? = null,
    onCctv: (() -> Unit)? = null,
) {
    val d = deps()
    // Saldo cuti ringkas di baris Akun (gagal/404 → teks bawaan).
    val leaveVm = if (onLeaveBalance != null) rememberResource("account-leave-balance") { runCatching { d.api.leaveBalance() }.getOrNull() } else null
    val leave = (leaveVm?.state?.collectAsStateWithLifecycle()?.value as? UiState.Content)?.data
    val leaveText = leave?.let { b ->
        fun n(v: Double) = if (v == Math.floor(v)) v.toLong().toString() else v.toString()
        "Sisa ${n(b.remaining)} dari ${n(b.entitlement)} hari" + (b.year?.let { " ($it)" } ?: "")
    }
    var confirmLogout by remember { mutableStateOf(false) }
    var updateMessage by remember { mutableStateOf<String?>(null) }
    val profile = if (d.me.features.teknisi) rememberResource("teknisi-profile") { d.api.teknisiProfile() } else null
    val profileState = profile?.state?.collectAsStateWithLifecycle()?.value

    // Foto profil: kamera / galeri → kompres → POST /api/staff/avatar → sesi diperbarui.
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val toast = rememberTgToastState()
    var avatarSheet by remember { mutableStateOf(false) }
    var avatarBusy by remember { mutableStateOf(false) }
    var pendingPhoto by rememberSaveable { mutableStateOf<String?>(null) }

    fun applyAvatar(call: suspend () -> Me, ok: String) {
        avatarBusy = true
        scope.launch {
            val r = runCatching { call() }
            avatarBusy = false
            r.onSuccess { d.app.updateMe(it); toast.show(ok, tone = TgTint.Green) }
                .onFailure { toast.show(it.message ?: "Gagal memperbarui foto profil.", tone = TgTint.Red) }
        }
    }
    fun uploadFrom(uri: Uri) = scope.launch {
        val file = runCatching { Files.compressImage(context, uri, maxSide = 1024) }.getOrNull()
        if (file == null) toast.show("Foto gagal diproses.", tone = TgTint.Red)
        else applyAvatar({ d.api.uploadAvatar(file) }, "Foto profil diperbarui.")
    }
    val camera = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { ok ->
        val path = pendingPhoto
        pendingPhoto = null
        if (ok && path != null) uploadFrom(Uri.fromFile(File(path)))
    }
    val gallery = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri ->
        if (uri != null) uploadFrom(uri)
    }

    Box(Modifier.fillMaxSize()) {
        AccountContent(
            user = d.me.user,
            serverUrl = d.app.session.serverUrl,
            versionName = BuildConfig.VERSION_NAME,
            profile = profileState,
            onRetryProfile = { profile?.load() },
            updateMessage = updateMessage,
            onCheckUpdate = { updateMessage = "Memeriksa…"; d.app.updater.check(manual = true) { updateMessage = it } },
            onChangePassword = onChangePassword,
            onLogout = { confirmLogout = true },
            onPayslips = onPayslips,
            onLoans = onLoans,
            onEmployment = onEmployment,
            onLeaveBalance = onLeaveBalance,
            leaveBalanceText = leaveText,
            onCctv = onCctv,
            avatarBusy = avatarBusy,
            onAvatar = { avatarSheet = true },
        )
        TgToastHost(toast)
    }

    if (avatarSheet) AvatarSourceSheet(
        hasPhoto = d.me.user.avatar != null,
        onDismiss = { avatarSheet = false },
        onCamera = {
            avatarSheet = false
            val (file, uri) = Files.newPhoto(context)
            pendingPhoto = file.path
            camera.launch(uri)
        },
        onGallery = {
            avatarSheet = false
            gallery.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly))
        },
        onRemove = {
            avatarSheet = false
            applyAvatar({ d.api.deleteAvatar() }, "Foto profil dihapus.")
        },
    )

    if (confirmLogout) LogoutConfirmDialog(
        onConfirm = { confirmLogout = false; d.app.logout() },
        onDismiss = { confirmLogout = false },
    )
}

/** Tab Akun stateless (dipakai layar asli & preview). [profile] null = bukan akun teknisi. */
@Composable
fun AccountContent(
    user: StaffUser,
    serverUrl: String,
    versionName: String,
    profile: UiState<TeknisiProfile>?,
    onRetryProfile: () -> Unit,
    updateMessage: String?,
    onCheckUpdate: () -> Unit,
    onChangePassword: () -> Unit,
    onLogout: () -> Unit,
    avatarBusy: Boolean = false,
    onAvatar: (() -> Unit)? = null,
    /** Null = akun tanpa profil karyawan (fitur slip gaji) → baris disembunyikan. */
    onPayslips: (() -> Unit)? = null,
    /** Null = fitur tidak aktif untuk akun ini (baris disembunyikan). */
    onLoans: (() -> Unit)? = null,
    onEmployment: (() -> Unit)? = null,
    onLeaveBalance: (() -> Unit)? = null,
    /** Mis. "Sisa 8 dari 12 hari (2026)". */
    leaveBalanceText: String? = null,
    /** Null = akun tanpa akses CCTV (baris disembunyikan). */
    onCctv: (() -> Unit)? = null,
) {
    val u = user
    val c = TgTheme.colors
    Column(Modifier.fillMaxSize().background(c.page)) {
        val scroll = rememberScrollState()
        TgTopBar("Akun", large = true, collapseFraction = { (scroll.value / 160f).coerceIn(0f, 1f) })
        Column(
            Modifier.fillMaxSize().verticalScroll(scroll).padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
            verticalArrangement = Arrangement.spacedBy(TgSpace.cardGap),
        ) {
            val details = listOfNotNull(
                u.username?.let { "Username" to it },
                u.email?.let { "Email" to it },
                u.phone?.let { "Telepon" to it },
                u.employeeCode?.let { "Kode karyawan" to it },
                u.title?.let { "Jabatan" to it },
            )
            // Momen layar: kartu profil dua sisi — depan = identitas, belakang = data akun (flip 3D;
            // reduce motion = crossfade).
            var flipped by rememberSaveable { mutableStateOf(false) }
            EqualHeightFlipCard(
                flipped = flipped && details.isNotEmpty(),
                modifier = Modifier.fillMaxWidth().enter3d(0),
                front = { minH ->
                    ProfileFront(u, minH, canFlip = details.isNotEmpty(), onFlip = { flipped = true }, avatarBusy = avatarBusy, onAvatar = onAvatar)
                },
                back = { minH -> ProfileBack(details, minH, onBack = { flipped = false }) },
            )

            if (profile != null) {
                TgSectionHeader("Poin teknisi", Modifier.padding(top = TgSpace.s2))
                StateCard(profile, "Poin teknisi", onRetryProfile) { p ->
                    TgYGroup {
                        item {
                            TgListItem(
                                "${p.stats.totalPoints} poin", subtitle = "${p.stats.closedTickets} tiket selesai",
                                leading = { TgIconTile(Icons.Outlined.MilitaryTech, theme = TgTint.Yellow) },
                            )
                        }
                        p.pointLogs.take(5).forEach { log ->
                            item {
                                TgListItem(
                                    log.description ?: "-", subtitle = Fmt.dateTime(log.createdAt),
                                    trailing = { TgBadge("+${log.points}", theme = TgTint.Green) },
                                )
                            }
                        }
                    }
                }
            }

            if (onPayslips != null || onLoans != null || onEmployment != null || onLeaveBalance != null) {
                TgSectionHeader("Kepegawaian", Modifier.padding(top = TgSpace.s2))
                TgYGroup {
                    if (onPayslips != null) item {
                        TgListItem(
                            "Slip Gaji", subtitle = "Rincian gaji, slip PDF & bukti potong 1721-A1",
                            leading = { TgIconTile(Icons.Outlined.Payments, theme = TgTint.Green) }, chevron = true, onClick = onPayslips,
                        )
                    }
                    if (onLoans != null) item {
                        TgListItem(
                            "Kasbon", subtitle = "Ajukan pinjaman & pantau cicilan potong gaji",
                            leading = { TgIconTile(Icons.Outlined.Savings, theme = TgTint.Teal) }, chevron = true, onClick = onLoans,
                        )
                    }
                    if (onLeaveBalance != null) item {
                        TgListItem(
                            "Saldo Cuti", subtitle = leaveBalanceText ?: "Sisa cuti tahunan Anda",
                            leading = { TgIconTile(Icons.Outlined.BeachAccess, theme = TgTint.Yellow) }, chevron = true, onClick = onLeaveBalance,
                        )
                    }
                    if (onEmployment != null) item {
                        TgListItem(
                            "Data Kepegawaian", subtitle = "Profil, kontrak kerja & dokumen",
                            leading = { TgIconTile(Icons.Outlined.Badge, theme = TgTint.Purple) }, chevron = true, onClick = onEmployment,
                        )
                    }
                }
            }

            if (onCctv != null) {
                TgSectionHeader("Pemantauan", Modifier.padding(top = TgSpace.s2))
                TgYGroup {
                    item {
                        TgListItem(
                            "CCTV", subtitle = "Live kamera, grid 2×2 & playback rekaman",
                            leading = { TgIconTile(Icons.Outlined.Videocam, theme = TgTint.Red) }, chevron = true, onClick = onCctv,
                        )
                    }
                }
            }

            TgSectionHeader("Keamanan", Modifier.padding(top = TgSpace.s2))
            TgYGroup {
                item {
                    TgListItem(
                        "Ganti password", subtitle = "Ubah password login aplikasi & web billing",
                        leading = { TgIconTile(Icons.Outlined.Lock, theme = TgTint.Blue) }, chevron = true, onClick = onChangePassword,
                    )
                }
            }

            TgSectionHeader("Aplikasi", Modifier.padding(top = TgSpace.s2))
            TgYGroup {
                item { TgListItem("Server", subtitle = serverUrl, leading = { TgIconTile(Icons.Outlined.Dns, theme = TgTint.Gray) }) }
                item { TgListItem("Versi aplikasi", subtitle = versionName, leading = { TgIconTile(Icons.Outlined.Info, theme = TgTint.Gray) }) }
                item {
                    TgListItem(
                        "Cek pembaruan", subtitle = updateMessage ?: "Unduh & pasang versi terbaru langsung dari aplikasi",
                        leading = { TgIconTile(Icons.Outlined.SystemUpdate, theme = TgTint.Blue) }, chevron = true,
                        onClick = onCheckUpdate,
                    )
                }
            }
            Spacer(Modifier.height(TgSpace.s1_5))
            TgButton(
                "Keluar", onLogout, Modifier.fillMaxWidth(),
                theme = TgTint.Red, variant = TgButtonVariant.Outlined, size = TgControlSize.S5,
                iconLeft = Icons.AutoMirrored.Outlined.Logout,
            )
            Spacer(Modifier.height(TgSpace.s2))
            TgSeparator()
            CopyrightFooter()
        }
    }
}

/**
 * [TgFlipCard] yang tingginya = sisi tertinggi (depan/belakang diukur dulu tanpa ditampilkan),
 * sehingga tidak terpotong pada font sistem besar dan tidak "melompat" saat dibalik.
 */
@Composable
private fun EqualHeightFlipCard(
    flipped: Boolean,
    modifier: Modifier,
    front: @Composable (Dp) -> Unit,
    back: @Composable (Dp) -> Unit,
) {
    SubcomposeLayout(modifier) { cs ->
        val loose = cs.copy(minHeight = 0, maxHeight = Constraints.Infinity)
        val hf = subcompose("measure-front") { front(0.dp) }.maxOfOrNull { it.measure(loose).height } ?: 0
        val hb = subcompose("measure-back") { back(0.dp) }.maxOfOrNull { it.measure(loose).height } ?: 0
        val h = maxOf(hf, hb).toDp()
        val placeables = subcompose("card") {
            TgFlipCard(flipped, Modifier.fillMaxWidth(), front = { front(h) }, back = { back(h) })
        }.map { it.measure(loose) }
        val height = placeables.maxOfOrNull { it.height } ?: 0
        layout(cs.maxWidth, height) { placeables.forEach { it.place(0, 0) } }
    }
}

/** Sisi depan kartu profil: pita gradien, avatar bercincin, nama, jabatan, peran. */
@Composable
private fun ProfileFront(
    u: StaffUser,
    minHeight: Dp,
    canFlip: Boolean,
    onFlip: () -> Unit,
    avatarBusy: Boolean = false,
    onAvatar: (() -> Unit)? = null,
) {
    val c = TgTheme.colors
    val band = Brush.linearGradient(listOf(c.tint(TgTint.Blue).c(9), c.tint(TgTint.Purple).c(9), c.tint(TgTint.Teal).c(9)))
    val ring = Brush.sweepGradient(listOf(c.tint(TgTint.Blue).c(9), c.tint(TgTint.Purple).c(9), c.tint(TgTint.Teal).c(9), c.tint(TgTint.Blue).c(9)))
    TgCard(Modifier.heightIn(min = minHeight), variant = TgCardVariant.Elevated, radius = TgRadius.card, padding = PaddingValues(0.dp)) {
        Box(Modifier.fillMaxWidth()) {
            Box(Modifier.fillMaxWidth().height(96.dp).background(band).shimmerSheen(shape = TgShapes.card))
            // Avatar bercincin; ketuk untuk ganti foto (kamera/galeri/hapus) bila [onAvatar] ada.
            Box(Modifier.align(Alignment.TopCenter).padding(top = 44.dp).size(104.dp)) {
                Box(
                    Modifier.align(Alignment.Center).size(100.dp)
                        .background(c.background, CircleShape).border(3.dp, ring, CircleShape)
                        .clip(CircleShape)
                        .then(
                            if (onAvatar != null && !avatarBusy) Modifier.clickable(onClickLabel = "Ganti foto profil", onClick = onAvatar)
                            else Modifier
                        ),
                    contentAlignment = Alignment.Center,
                ) {
                    StaffAvatar(u.name, u.avatar, size = 88.dp)
                    if (avatarBusy) Box(
                        Modifier.size(88.dp).background(Color.Black.copy(alpha = 0.45f), CircleShape),
                        contentAlignment = Alignment.Center,
                    ) { TgSpinner(color = Color.White) }
                }
                if (onAvatar != null) Box(
                    Modifier.align(Alignment.BottomEnd).size(34.dp)
                        .background(c.tint(TgTint.Blue).c(9), CircleShape).border(2.dp, c.background, CircleShape),
                    contentAlignment = Alignment.Center,
                ) { Icon(Icons.Outlined.PhotoCamera, contentDescription = null, tint = Color.White, modifier = Modifier.size(18.dp)) }
            }
        }
        Column(
            Modifier.fillMaxWidth().padding(horizontal = TgSpace.s4, vertical = TgSpace.s3),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Text(u.name, style = TgTheme.type.h4, color = c.color, textAlign = TextAlign.Center, maxLines = 2, modifier = Modifier.semantics { heading() })
            val sub = listOfNotNull(u.title, u.employeeCode).joinToString(" · ")
            if (sub.isNotBlank()) {
                Spacer(Modifier.height(TgSpace.s1))
                Text(sub, style = TgTheme.type.body(3), color = c.colorMuted, textAlign = TextAlign.Center, maxLines = 1)
            }
            Spacer(Modifier.height(TgSpace.s2_5))
            val roles = u.roles.ifEmpty { listOf("-") }
            Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s1_5)) {
                roles.take(3).forEach { TgBadge(it, theme = TgTint.Blue) }
            }
            if (canFlip) {
                Spacer(Modifier.height(TgSpace.s2))
                TgButton(
                    "Lihat data akun", onFlip, variant = TgButtonVariant.Chromeless, size = TgControlSize.S3,
                    iconRight = Icons.Outlined.Flip,
                )
            }
        }
    }
}

/** Sisi belakang kartu profil: data akun. */
@Composable
private fun ProfileBack(details: List<Pair<String, String>>, minHeight: Dp, onBack: () -> Unit) {
    val c = TgTheme.colors
    TgCard(Modifier.heightIn(min = minHeight), variant = TgCardVariant.Elevated, radius = TgRadius.card, padding = PaddingValues(TgSpace.s4)) {
        Text("Data akun", style = TgTheme.type.h5, color = c.color, modifier = Modifier.semantics { heading() })
        Spacer(Modifier.height(TgSpace.s2))
        Column {
            details.forEachIndexed { i, (k, v) ->
                if (i > 0) TgSeparator()
                Row(
                    Modifier.fillMaxWidth().heightIn(min = 44.dp).padding(vertical = TgSpace.s2).semantics(mergeDescendants = true) {},
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Text(k, style = TgTheme.type.body(3), color = c.colorMuted, modifier = Modifier.weight(1f))
                    Spacer(Modifier.width(TgSpace.s2))
                    Text(v, style = TgTheme.type.body(3), color = c.color, textAlign = TextAlign.End)
                }
            }
        }
        TgButton(
            "Kembali ke profil", onBack, Modifier.align(Alignment.CenterHorizontally),
            variant = TgButtonVariant.Chromeless, size = TgControlSize.S3, iconLeft = Icons.Outlined.Flip,
        )
    }
}

/** Avatar akun: foto profil (bila ada) atau inisial nama. */
@Composable
internal fun StaffAvatar(name: String, url: String?, size: Dp, modifier: Modifier = Modifier) {
    TgAvatar(
        name, modifier, size = size,
        image = url?.let { u ->
            { AsyncImage(model = u, contentDescription = null, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxSize()) }
        },
    )
}

/** Pilihan sumber foto profil. */
@Composable
internal fun AvatarSourceSheet(
    hasPhoto: Boolean,
    onDismiss: () -> Unit,
    onCamera: () -> Unit,
    onGallery: () -> Unit,
    onRemove: () -> Unit,
) {
    TgSheet(onDismiss = onDismiss, title = "Foto profil") {
        Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
            TgButton("Ambil foto", onCamera, Modifier.fillMaxWidth(), theme = TgTint.Blue, solid = true, size = TgControlSize.S5, iconLeft = Icons.Outlined.PhotoCamera)
            TgButton("Pilih dari galeri", onGallery, Modifier.fillMaxWidth(), variant = TgButtonVariant.Outlined, size = TgControlSize.S5, iconLeft = Icons.Outlined.PhotoLibrary)
            if (hasPhoto) TgButton(
                "Hapus foto", onRemove, Modifier.fillMaxWidth(),
                theme = TgTint.Red, variant = TgButtonVariant.Chromeless, size = TgControlSize.S5, iconLeft = Icons.Outlined.Delete,
            )
        }
    }
}

/** Konfirmasi keluar dari akun. */
@Composable
fun LogoutConfirmDialog(onConfirm: () -> Unit, onDismiss: () -> Unit) {
    TgAlertDialog(
        title = "Keluar dari akun?",
        onDismiss = onDismiss,
        confirmText = "Keluar",
        onConfirm = onConfirm,
        description = "Anda perlu login lagi untuk absen dan melihat tiket.",
        destructive = true,
        icon = Icons.AutoMirrored.Outlined.Logout,
    )
}

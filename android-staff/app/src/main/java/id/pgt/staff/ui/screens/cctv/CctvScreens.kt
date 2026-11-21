package id.pgt.staff.ui.screens.cctv

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.combinedClickable
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.grid.GridCells
import androidx.compose.foundation.lazy.grid.GridItemSpan
import androidx.compose.foundation.lazy.grid.LazyVerticalGrid
import androidx.compose.foundation.lazy.grid.items
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.VolumeOff
import androidx.compose.material.icons.automirrored.outlined.VolumeUp
import androidx.compose.material.icons.outlined.CalendarMonth
import androidx.compose.material.icons.outlined.ChevronLeft
import androidx.compose.material.icons.outlined.ChevronRight
import androidx.compose.material.icons.outlined.CloudOff
import androidx.compose.material.icons.outlined.Fullscreen
import androidx.compose.material.icons.outlined.FullscreenExit
import androidx.compose.material.icons.outlined.GridView
import androidx.compose.material.icons.outlined.History
import androidx.compose.material.icons.outlined.Home
import androidx.compose.material.icons.outlined.KeyboardArrowDown
import androidx.compose.material.icons.outlined.KeyboardArrowLeft
import androidx.compose.material.icons.outlined.KeyboardArrowRight
import androidx.compose.material.icons.outlined.KeyboardArrowUp
import androidx.compose.material.icons.outlined.PlayArrow
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material.icons.outlined.Videocam
import androidx.compose.material.icons.outlined.VideocamOff
import androidx.compose.material.icons.outlined.ZoomIn
import androidx.compose.material.icons.outlined.ZoomOut
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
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
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import coil.compose.AsyncImage
import id.pgt.staff.data.ApiException
import id.pgt.staff.data.CctvCamera
import id.pgt.staff.data.CctvGroup
import id.pgt.staff.data.CctvPlaybackInfo
import id.pgt.staff.data.CctvRepo
import id.pgt.staff.data.CctvSession
import id.pgt.staff.deps
import id.pgt.staff.ui.components.UiState
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.ds.TgBadge
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgChip
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgEmptyState
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgIconTile
import id.pgt.staff.ui.ds.TgInput
import id.pgt.staff.ui.ds.TgSegmented
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.rememberTgToastState
import id.pgt.staff.ui.screens.hris.CardTitle
import id.pgt.staff.ui.screens.hris.DatePickerSheet
import id.pgt.staff.ui.screens.hris.HrisScaffold
import id.pgt.staff.ui.screens.hris.MutedText
import id.pgt.staff.ui.screens.hris.StateContent
import kotlinx.coroutines.launch
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale

private val Black = Color.Black

/** Data layar daftar CCTV. [error] = kamera gagal dimuat (mesin mati) walau sesi berhasil. */
internal data class CctvHome(
    val session: CctvSession,
    val cameras: List<CctvCamera>,
    val groups: List<CctvGroup>,
    val error: String? = null,
)

private fun statusTint(c: CctvCamera) = when {
    !c.enabled -> TgTint.Gray
    c.online -> TgTint.Green
    c.status.equals("starting", true) -> TgTint.Yellow
    else -> TgTint.Red
}

private fun statusLabel(c: CctvCamera) = when {
    !c.enabled -> "Nonaktif"
    c.online -> "Online"
    c.status.equals("starting", true) -> "Memulai"
    else -> "Offline"
}

// ════════════════════════════════ Daftar kamera ════════════════════════════════

/** Daftar kamera per grup (site) + thumbnail + status + pencarian. Tekan lama = pilih untuk grid 2×2. */
@OptIn(ExperimentalFoundationApi::class)
@Composable
fun CctvScreen(onBack: () -> Unit, onLive: (String) -> Unit, onGrid: (List<String>) -> Unit) {
    val repo = deps().cctv
    val vm = rememberResource("cctv-home") {
        val s = repo.session(force = true)
        if (!s.enabled) CctvHome(s, emptyList(), emptyList(), "Fitur CCTV dinonaktifkan di server.")
        else try {
            val cams = repo.loadCameras()
            CctvHome(s, cams, repo.groups())
        } catch (e: ApiException) {
            CctvHome(s, emptyList(), emptyList(), e.message)
        }
    }
    val state by vm.state.collectAsStateWithLifecycle()
    var query by rememberSaveable { mutableStateOf("") }
    var group by rememberSaveable { mutableStateOf<String?>(null) }
    var selectedRaw by rememberSaveable { mutableStateOf("") }
    val selected = selectedRaw.split('\n').filter { it.isNotEmpty() }
    val toast = rememberTgToastState()
    val scope = rememberCoroutineScope()

    val home = (state as? UiState.Content)?.data
    val online = home?.cameras?.count { it.online } ?: 0
    val total = home?.cameras?.size ?: 0
    val filtered = home?.cameras.orEmpty().filter { c ->
        (group == null || c.groupName == group) &&
            (query.isBlank() || c.name.contains(query, true) || c.site.contains(query, true) || c.recorderName.contains(query, true))
    }

    HrisScaffold(
        "CCTV", onBack, toast,
        subtitle = if (home != null && home.error == null) "$online online · ${total - online} offline" else null,
        actions = {
            TgIconButton(Icons.Outlined.GridView, contentDescription = "Grid 2×2", badge = selected.isNotEmpty(), onClick = {
                val ids = selected.ifEmpty { filtered.filter { it.enabled }.take(4).map { it.id } }
                if (ids.isEmpty()) scope.launch { toast.show("Belum ada kamera untuk ditampilkan.") } else onGrid(ids)
            })
        },
    ) { mod ->
        StateContent(state, onRetry = { vm.load() }, modifier = mod) { h ->
            LazyVerticalGrid(
                columns = GridCells.Fixed(2),
                contentPadding = PaddingValues(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
                horizontalArrangement = Arrangement.spacedBy(TgSpace.s3),
                verticalArrangement = Arrangement.spacedBy(TgSpace.s3),
                modifier = Modifier.fillMaxSize(),
            ) {
                val full: (androidx.compose.foundation.lazy.grid.LazyGridItemSpanScope.() -> GridItemSpan) = { GridItemSpan(maxLineSpan) }
                if (h.error != null || !h.session.online) item(key = "banner", span = full) {
                    TgCard(theme = TgTint.Red) {
                        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
                            TgIconTile(Icons.Outlined.CloudOff, theme = TgTint.Red)
                            Column(Modifier.weight(1f)) {
                                CardTitle("Server CCTV tidak terhubung")
                                MutedText(h.error ?: "Mesin CCTV sedang tidak merespons. Tarik untuk memuat ulang atau hubungi admin.")
                            }
                        }
                    }
                }
                item(key = "search", span = full) {
                    TgInput(query, { query = it }, placeholder = "Cari kamera, grup, perekam…", leadingIcon = Icons.Outlined.Search, modifier = Modifier.fillMaxWidth())
                }
                val groupNames = (h.groups.map { it.name } + h.cameras.map { it.groupName }).distinct().sorted()
                if (groupNames.size > 1) item(key = "groups", span = full) {
                    LazyRow(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
                        item { TgChip("Semua (${h.cameras.size})", selected = group == null, onClick = { group = null }) }
                        items(groupNames) { g ->
                            val n = h.cameras.count { it.groupName == g }
                            TgChip("$g ($n)", selected = group == g, onClick = { group = if (group == g) null else g })
                        }
                    }
                }
                if (selected.isNotEmpty()) item(key = "sel", span = full) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        MutedText("${selected.size}/4 kamera dipilih untuk grid", Modifier.weight(1f))
                        TgButton("Batal", { selectedRaw = "" }, variant = TgButtonVariant.Ghost, size = TgControlSize.S3)
                        TgButton("Buka grid", { onGrid(selected) }, theme = TgTint.Blue, solid = true, size = TgControlSize.S3)
                    }
                }
                if (filtered.isEmpty() && h.error == null) item(key = "empty", span = full) {
                    TgEmptyState(
                        if (h.cameras.isEmpty()) "Belum ada kamera" else "Kamera tidak ditemukan",
                        body = if (h.cameras.isEmpty()) "Tidak ada kamera yang boleh Anda lihat." else "Ubah kata kunci atau filter grup.",
                        icon = Icons.Outlined.VideocamOff,
                    )
                }
                filtered.groupBy { it.groupName }.toSortedMap().forEach { (g, cams) ->
                    item(key = "g-$g", span = full) {
                        Row(Modifier.padding(top = TgSpace.s2), verticalAlignment = Alignment.CenterVertically) {
                            Text(g, style = TgTheme.type.h6, color = TgTheme.colors.color, modifier = Modifier.weight(1f))
                            MutedText("${cams.count { it.online }}/${cams.size} online")
                        }
                    }
                    items(cams, key = { "c-" + it.id }) { cam ->
                        val isSel = cam.id in selected
                        CameraCard(
                            cam, repo, selected = isSel,
                            modifier = Modifier.combinedClickable(
                                onClick = {
                                    if (selected.isNotEmpty()) selectedRaw = toggleSel(selected, cam.id).joinToString("\n")
                                    else onLive(cam.id)
                                },
                                onLongClick = { selectedRaw = toggleSel(selected, cam.id).joinToString("\n") },
                            ),
                        )
                    }
                }
                item(key = "end", span = full) { Spacer(Modifier.height(TgSpace.s4)) }
            }
        }
    }
}

private fun toggleSel(sel: List<String>, id: String): List<String> =
    if (id in sel) sel - id else (sel + id).takeLast(4)

/** Kartu kamera: thumbnail (gambar dari rekaman terakhir bila ada) + nama + status. */
@Composable
private fun CameraCard(cam: CctvCamera, repo: CctvRepo, selected: Boolean, modifier: Modifier = Modifier) {
    val c = TgTheme.colors
    val shape = RoundedCornerShape(14.dp)
    // Dibulatkan per menit agar Coil bisa memakai cache selama daftar digulir.
    val minute = System.currentTimeMillis() / 60_000
    val thumb = remember(cam.id, minute) {
        if (cam.enableRecording) repo.mediaUrlNow(repo.snapshotAtPath(cam.id), mapOf("time" to (minute * 60 - 30).toString())) else null
    }
    Column(
        modifier
            .background(c.background, shape)
            .border(if (selected) 2.dp else 1.dp, if (selected) c.tint(TgTint.Blue).surface1.color else c.borderColor, shape),
    ) {
        Box(Modifier.fillMaxWidth().aspectRatio(16f / 9f).background(Black, RoundedCornerShape(topStart = 14.dp, topEnd = 14.dp)), contentAlignment = Alignment.Center) {
            Icon(if (cam.online) Icons.Outlined.Videocam else Icons.Outlined.VideocamOff, contentDescription = null, tint = Color.White.copy(alpha = 0.5f), modifier = Modifier.size(28.dp))
            if (thumb != null) AsyncImage(
                model = thumb, contentDescription = null, contentScale = ContentScale.Crop,
                modifier = Modifier.fillMaxSize(),
            )
            Row(
                Modifier.align(Alignment.TopStart).padding(6.dp).background(Black.copy(alpha = 0.55f), RoundedCornerShape(8.dp)).padding(horizontal = 6.dp, vertical = 2.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Box(Modifier.size(7.dp).background(c.tint(statusTint(cam)).surface1.color, CircleShape))
                Spacer(Modifier.width(4.dp))
                Text(statusLabel(cam), style = TgTheme.type.body(1), color = Color.White)
            }
            if (selected) Box(Modifier.align(Alignment.TopEnd).padding(6.dp).size(10.dp).background(c.tint(TgTint.Blue).surface1.color, CircleShape))
        }
        Column(Modifier.padding(horizontal = 10.dp, vertical = 8.dp)) {
            Text(cam.name.ifBlank { cam.id }, style = TgTheme.type.label(3), color = c.color, maxLines = 1, overflow = TextOverflow.Ellipsis)
            MutedText(cam.recorderName.ifBlank { cam.groupName }, maxLines = 1)
        }
    }
}

// ════════════════════════════════ Live satu kamera ════════════════════════════════

/** Live satu kamera: HLS (Media3) atau MJPEG cadangan, kualitas Sub/Utama, layar penuh lanskap, PTZ. */
@Composable
fun CctvLiveScreen(cameraId: String, onBack: () -> Unit, onPlayback: (String) -> Unit) {
    val repo = deps().cctv
    val vm = rememberResource("cctv-cam-$cameraId") {
        repo.session()
        repo.camera(cameraId) ?: throw ApiException("Kamera tidak ditemukan atau Anda tidak memiliki akses.")
    }
    val state by vm.state.collectAsStateWithLifecycle()
    val toast = rememberTgToastState()
    var fullscreen by rememberSaveable { mutableStateOf(false) }
    KeepScreenOn()
    CctvFullscreenEffect(fullscreen)
    BackHandler(enabled = fullscreen) { fullscreen = false }

    val cam = (state as? UiState.Content)?.data
    if (cam == null) {
        HrisScaffold("Live", onBack, toast) { mod -> StateContent(state, onRetry = { vm.load() }, modifier = mod) { } }
        return
    }
    val session = repo.cachedSession
    var quality by rememberSaveable { mutableIntStateOf(if (cam.singleProfile == "sub") 0 else 1) }
    var mjpeg by rememberSaveable { mutableStateOf(cam.isMjpeg) }
    /** false = paksa HLS (pengguna memilih "HLS" walau WebRTC tersedia). */
    var allowRtc by rememberSaveable { mutableStateOf(true) }
    /** Dinaikkan saat pengguna memilih "WebRTC" lagi → coba ulang walau baru gagal. */
    var rtcRetry by rememberSaveable { mutableIntStateOf(0) }
    var muted by rememberSaveable { mutableStateOf(true) }
    var playState by remember { mutableStateOf<CctvPlayState>(CctvPlayState.Loading) }
    val canPtz = session?.can?.ptz == true && cam.enablePTZ
    val rtcAvailable = repo.rtcBase(session) != null && cam.rtc != null && !cam.isMjpeg
    DisposableLeave(repo, cam.id)

    // Layar penuh: nama kamera di kiri atas → label mode/suara dipindah ke kiri bawah.
    val player: @Composable (Modifier) -> Unit = { m ->
        LivePlayer(
            repo, cam, sub = quality == 0, mjpeg = mjpeg, modifier = m, allowRtc = allowRtc, rtcRetry = rtcRetry,
            badgeAlignment = if (fullscreen) Alignment.BottomStart else Alignment.TopStart,
            muted = muted, onToggleMute = { muted = !muted }, onState = { playState = it },
        )
    }

    if (fullscreen) {
        Box(Modifier.fillMaxSize().background(Black)) {
            player(Modifier.fillMaxSize())
            Row(Modifier.align(Alignment.TopStart).padding(12.dp).background(Black.copy(alpha = 0.5f), RoundedCornerShape(10.dp)).padding(horizontal = 10.dp, vertical = 4.dp)) {
                Text(cam.name, color = Color.White, style = TgTheme.type.label(3))
            }
            TgIconButton(
                Icons.Outlined.FullscreenExit, contentDescription = "Keluar layar penuh", onClick = { fullscreen = false },
                tint = Color.White, modifier = Modifier.align(Alignment.TopEnd).padding(8.dp),
            )
            if (canPtz) PtzPad(repo, cam.id, toast, dark = true, modifier = Modifier.align(Alignment.BottomEnd).padding(16.dp))
        }
        return
    }

    HrisScaffold(cam.name.ifBlank { "Live" }, onBack, toast, subtitle = cam.groupName, actions = {
        TgIconButton(Icons.Outlined.Fullscreen, contentDescription = "Layar penuh", onClick = { fullscreen = true })
    }) { mod ->
        LazyColumn(
            mod.fillMaxSize(),
            contentPadding = PaddingValues(bottom = TgSpace.s5),
            verticalArrangement = Arrangement.spacedBy(TgSpace.cardGap),
        ) {
            item(key = "player") { player(Modifier.fillMaxWidth().aspectRatio(16f / 9f)) }
            item(key = "controls") {
                TgCard(Modifier.padding(horizontal = TgSpace.screenEdge)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        CardTitle("Kamera", Modifier.weight(1f), subtitle = listOfNotNull(cam.recorderName.ifBlank { null }, cam.videoCodec.ifBlank { null }?.uppercase()).joinToString(" · ").ifBlank { null })
                        val playing = playState is CctvPlayState.Playing
                        TgBadge(if (playing) "Live" else statusLabel(cam), theme = if (playing) TgTint.Green else statusTint(cam))
                    }
                    (playState as? CctvPlayState.Error)?.let { Spacer(Modifier.height(TgSpace.s1_5)); MutedText(it.message) }
                    Spacer(Modifier.height(TgSpace.s3))
                    MutedText("Kualitas")
                    Spacer(Modifier.height(TgSpace.s1_5))
                    TgSegmented(listOf("Sub (hemat)", "Utama (HD)"), quality, { quality = it }, Modifier.fillMaxWidth())
                    Spacer(Modifier.height(TgSpace.s3))
                    MutedText("Mode")
                    Spacer(Modifier.height(TgSpace.s1_5))
                    if (rtcAvailable) {
                        val sel = if (mjpeg) 2 else if (allowRtc) 0 else 1
                        TgSegmented(listOf("WebRTC", "HLS", "MJPEG"), sel, {
                            when (it) {
                                0 -> { repo.clearRtcFailed(cam.id); mjpeg = false; allowRtc = true; rtcRetry++ }
                                1 -> { mjpeg = false; allowRtc = false }
                                else -> mjpeg = true
                            }
                        }, Modifier.fillMaxWidth())
                    } else TgSegmented(listOf("HLS", "MJPEG"), if (mjpeg) 1 else 0, { mjpeg = it == 1 }, Modifier.fillMaxWidth())
                    Spacer(Modifier.height(TgSpace.s3))
                    Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
                        TgButton("Layar penuh", { fullscreen = true }, Modifier.weight(1f), iconLeft = Icons.Outlined.Fullscreen, variant = TgButtonVariant.Outlined)
                        if (session?.can?.playback != false) TgButton("Playback", { onPlayback(cam.id) }, Modifier.weight(1f), iconLeft = Icons.Outlined.History, theme = TgTint.Blue, solid = true)
                    }
                }
            }
            if (canPtz) item(key = "ptz") {
                TgCard(Modifier.padding(horizontal = TgSpace.screenEdge)) {
                    CardTitle("Kendali PTZ", subtitle = "Tahan tombol arah untuk menggerakkan kamera")
                    Spacer(Modifier.height(TgSpace.s3))
                    Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) { PtzPad(repo, cam.id, toast, dark = false) }
                }
            }
        }
    }
}

/** Beri tahu mesin bahwa penonton pergi saat layar ditutup (sesi stream bisa dihentikan lebih cepat). */
@Composable
private fun DisposableLeave(repo: CctvRepo, id: String) {
    androidx.compose.runtime.DisposableEffect(id) {
        onDispose { kotlinx.coroutines.CoroutineScope(kotlinx.coroutines.Dispatchers.IO).launch { repo.leave(id) } }
    }
}

/**
 * Pemutar live satu petak. Urutan: WebRTC (go2rtc, bila sesi punya `rtc_url` dan kamera punya `rtc`)
 * → HLS profil sub/main; atau MJPEG bila dipilih. WebRTC gagal → otomatis HLS dan diingat ±5 menit.
 * Label mode kecil ("WebRTC"/"HLS"/"MJPEG") tampil di pojok; tombol suara bila [onToggleMute] diberikan.
 */
@Composable
private fun LivePlayer(
    repo: CctvRepo,
    cam: CctvCamera,
    sub: Boolean,
    mjpeg: Boolean,
    modifier: Modifier,
    allowRtc: Boolean = true,
    rtcRetry: Int = 0,
    muted: Boolean = true,
    onToggleMute: (() -> Unit)? = null,
    badgeAlignment: Alignment = Alignment.TopStart,
    onState: (CctvPlayState) -> Unit = {},
) {
    val rtcBase = repo.rtcBase()
    val rtcSrc = cam.rtc?.stream(sub)
    val failKey = "${cam.id}|${if (sub) "sub" else "main"}"
    var rtcDead by remember(failKey, rtcRetry) { mutableStateOf(repo.rtcFailedRecently(failKey)) }
    val useRtc = !mjpeg && allowRtc && rtcBase != null && rtcSrc != null && !rtcDead
    val modeLabel = when { mjpeg -> "MJPEG"; useRtc -> "WebRTC"; else -> "HLS" }

    Box(modifier) {
        when {
            mjpeg -> CctvMjpegView(
                key = "mjpeg-${cam.id}", client = repo.streamHttp,
                source = { force -> repo.mediaUrl(repo.mjpegPath(cam.id), force = force) },
                modifier = Modifier.fillMaxSize(), onState = onState,
            )
            useRtc -> CctvWebRtcPlayer(
                key = "rtc-${cam.id}-$sub-$rtcRetry",
                rtcUrl = rtcBase!!, src = rtcSrc!!,
                token = { force -> repo.session(force).token },
                modifier = Modifier.fillMaxSize(), muted = muted, onState = onState,
                onFallback = { repo.markRtcFailed(failKey); rtcDead = true },
            )
            else -> CctvHlsPlayer(
                key = "hls-${cam.id}-$sub",
                source = { force -> repo.mediaUrl(repo.livePath(cam.id), mapOf("profile" to if (sub) "sub" else "main"), force) },
                explain = {
                    // Alasan dari mesin (mis. kamera tidak mengirim frame) untuk ditampilkan ke pengguna.
                    try { repo.startStream(cam.id); null } catch (e: ApiException) { e.message }
                },
                modifier = Modifier.fillMaxSize(), muted = muted, onState = onState,
            )
        }
        Row(
            Modifier.align(badgeAlignment).padding(if (badgeAlignment == Alignment.TopStart) 6.dp else 16.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(6.dp),
        ) {
            Text(
                modeLabel, color = Color.White, style = TgTheme.type.body(1),
                modifier = Modifier.background(if (useRtc) Color(0xCC1B7F3B) else Black.copy(alpha = 0.55f), RoundedCornerShape(6.dp)).padding(horizontal = 6.dp, vertical = 1.dp),
            )
            if (onToggleMute != null && !mjpeg) TgIconButton(
                if (muted) Icons.AutoMirrored.Outlined.VolumeOff else Icons.AutoMirrored.Outlined.VolumeUp,
                contentDescription = if (muted) "Nyalakan suara" else "Matikan suara",
                onClick = onToggleMute, tint = Color.White, size = TgControlSize.S3,
                modifier = Modifier.background(Black.copy(alpha = 0.45f), CircleShape),
            )
        }
    }
}

/** Pad PTZ: tahan = gerak, lepas = berhenti. */
@Composable
private fun PtzPad(repo: CctvRepo, id: String, toast: id.pgt.staff.ui.ds.TgToastState, dark: Boolean, modifier: Modifier = Modifier) {
    val scope = rememberCoroutineScope()
    fun send(action: String) = scope.launch {
        try { repo.ptz(id, action) } catch (e: ApiException) { if (action != "stop") toast.show(e.message ?: "PTZ gagal.", tone = TgTint.Red) }
    }
    @Composable
    fun ptzKey(icon: ImageVector, label: String, action: String, hold: Boolean = true) {
        val bg = if (dark) Black.copy(alpha = 0.45f) else TgTheme.colors.color(3)
        val fg = if (dark) Color.White else TgTheme.colors.color
        Box(
            Modifier.size(52.dp).background(bg, CircleShape).pointerInput(action) {
                detectTapGestures(onPress = {
                    send(action)
                    val released = tryAwaitRelease()
                    if (hold || !released) send("stop")
                })
            },
            contentAlignment = Alignment.Center,
        ) { Icon(icon, contentDescription = label, tint = fg) }
    }
    Column(modifier, horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(6.dp)) {
        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            ptzKey(Icons.Outlined.ZoomOut, "Perkecil", "zoomOut"); ptzKey(Icons.Outlined.KeyboardArrowUp, "Atas", "up"); ptzKey(Icons.Outlined.ZoomIn, "Perbesar", "zoomIn")
        }
        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            ptzKey(Icons.Outlined.KeyboardArrowLeft, "Kiri", "left"); ptzKey(Icons.Outlined.Home, "Posisi awal", "home", hold = false); ptzKey(Icons.Outlined.KeyboardArrowRight, "Kanan", "right")
        }
        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            Spacer(Modifier.size(52.dp)); ptzKey(Icons.Outlined.KeyboardArrowDown, "Bawah", "down"); Spacer(Modifier.size(52.dp))
        }
    }
}

// ════════════════════════════════ Grid 2×2 ════════════════════════════════

/** Video wall 2×2 (profil sub). Ketuk petak = buka live kamera tsb. */
@Composable
fun CctvGridScreen(ids: List<String>, onBack: () -> Unit, onOpen: (String) -> Unit) {
    val repo = deps().cctv
    val vm = rememberResource("cctv-grid-" + ids.joinToString(",")) {
        repo.session()
        val all = repo.cameras.ifEmpty { repo.loadCameras() }
        ids.mapNotNull { id -> all.firstOrNull { it.id == id } }
    }
    val state by vm.state.collectAsStateWithLifecycle()
    var fullscreen by rememberSaveable { mutableStateOf(false) }
    KeepScreenOn()
    CctvFullscreenEffect(fullscreen)
    BackHandler(enabled = fullscreen) { fullscreen = false }

    val wall: @Composable (List<CctvCamera>, Modifier) -> Unit = { cams, m ->
        Column(m.background(Black), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            for (row in 0 until 2) {
                Row(Modifier.weight(1f).fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(2.dp)) {
                    for (col in 0 until 2) {
                        val cam = cams.getOrNull(row * 2 + col)
                        Box(Modifier.weight(1f).fillMaxSize()) {
                            if (cam == null) Box(Modifier.fillMaxSize().background(Color(0xFF111111)))
                            else {
                                LivePlayer(repo, cam, sub = true, mjpeg = cam.isMjpeg, modifier = Modifier.fillMaxSize())
                                Text(
                                    cam.name, color = Color.White, style = TgTheme.type.body(1), maxLines = 1, overflow = TextOverflow.Ellipsis,
                                    modifier = Modifier.align(Alignment.BottomStart).padding(4.dp).background(Black.copy(alpha = 0.5f), RoundedCornerShape(6.dp)).padding(horizontal = 6.dp, vertical = 2.dp),
                                )
                                // Lapisan ketuk di atas pemutar (PlayerView menelan sentuhan).
                                Box(Modifier.fillMaxSize().pointerInput(cam.id) { detectTapGestures(onDoubleTap = { fullscreen = !fullscreen }, onTap = { onOpen(cam.id) }) })
                            }
                        }
                    }
                }
            }
        }
    }

    val cams = (state as? UiState.Content)?.data
    if (fullscreen && cams != null) {
        Box(Modifier.fillMaxSize().background(Black)) {
            wall(cams, Modifier.fillMaxSize())
            TgIconButton(Icons.Outlined.FullscreenExit, contentDescription = "Keluar layar penuh", onClick = { fullscreen = false }, tint = Color.White, modifier = Modifier.align(Alignment.TopEnd).padding(8.dp))
        }
        return
    }
    HrisScaffold("Grid 2×2", onBack, null, subtitle = "Ketuk = buka · ketuk 2× = layar penuh", actions = {
        TgIconButton(Icons.Outlined.Fullscreen, contentDescription = "Layar penuh", onClick = { fullscreen = true })
    }) { mod ->
        StateContent(state, onRetry = { vm.load() }, modifier = mod) { list ->
            if (list.isEmpty()) TgEmptyState("Kamera tidak tersedia", body = "Kamera yang dipilih tidak ditemukan.", icon = Icons.Outlined.VideocamOff)
            else Column(Modifier.fillMaxSize()) { wall(list, Modifier.fillMaxWidth().aspectRatio(16f / 9f)) }
        }
    }
}

// ════════════════════════════════ Playback ════════════════════════════════

/** Satu potongan rekaman yang bisa diputar (blok bersambung dipecah per maks. 1 jam). */
private data class Clip(val start: Long, val end: Long)

private fun clipsOf(info: CctvPlaybackInfo): List<Clip> = info.segmentMappings.flatMap { seg ->
    val end = seg.ts + kotlin.math.ceil(seg.duration).toLong()
    generateSequence(seg.ts) { it + 3600 }.takeWhile { it < end }.map { s -> Clip(s, minOf(s + 3600, end)) }.toList()
}.sortedByDescending { it.start }

private val hm = DateTimeFormatter.ofPattern("HH:mm:ss", Locale("id", "ID"))
private fun clock(unix: Long) = Instant.ofEpochSecond(unix).atZone(ZoneId.systemDefault()).format(hm)
private fun dur(sec: Long) = if (sec >= 3600) "${sec / 3600} j ${(sec % 3600) / 60} mnt" else if (sec >= 60) "${sec / 60} mnt" else "$sec dtk"

/** Playback sederhana: pilih tanggal → daftar potongan rekaman → putar (HLS VOD). */
@Composable
fun CctvPlaybackScreen(cameraId: String, onBack: () -> Unit) {
    val repo = deps().cctv
    var date by rememberSaveable { mutableStateOf(LocalDate.now().toString()) }
    var picking by remember { mutableStateOf(false) }
    var reload by remember { mutableIntStateOf(0) }
    var info by remember { mutableStateOf<UiState<CctvPlaybackInfo>>(UiState.Loading) }
    var clipStart by rememberSaveable { mutableStateOf<Long?>(null) }
    var clipEnd by rememberSaveable { mutableStateOf<Long?>(null) }
    var cam by remember { mutableStateOf<CctvCamera?>(null) }
    var fullscreen by rememberSaveable { mutableStateOf(false) }
    KeepScreenOn()
    CctvFullscreenEffect(fullscreen)
    BackHandler(enabled = fullscreen) { fullscreen = false }

    LaunchedEffect(cameraId) { cam = runCatching { repo.camera(cameraId) }.getOrNull() }
    LaunchedEffect(date, reload) {
        info = UiState.Loading
        info = try { UiState.Content(repo.playbackInfo(cameraId, date)) } catch (e: ApiException) { UiState.Error(e.message ?: "Gagal memuat rekaman.") }
    }

    val playing = clipStart?.let { s -> clipEnd?.let { e -> Clip(s, e) } }
    val player: @Composable (Modifier) -> Unit = { m ->
        if (playing == null) Box(m.background(Black), contentAlignment = Alignment.Center) {
            Column(horizontalAlignment = Alignment.CenterHorizontally) {
                Icon(Icons.Outlined.PlayArrow, contentDescription = null, tint = Color.White.copy(alpha = 0.6f), modifier = Modifier.size(36.dp))
                Text("Pilih potongan rekaman di bawah", color = Color.White.copy(alpha = 0.8f), style = TgTheme.type.small)
            }
        } else CctvHlsPlayer(
            key = "pb-$cameraId-${playing.start}",
            source = { force ->
                repo.mediaUrl(repo.playbackPath(cameraId), mapOf("date" to date, "start" to playing.start.toString(), "end" to playing.end.toString()), force)
            },
            controls = true, muted = false, live = false, modifier = m,
        )
    }

    if (fullscreen) {
        Box(Modifier.fillMaxSize().background(Black)) {
            player(Modifier.fillMaxSize())
            TgIconButton(Icons.Outlined.FullscreenExit, contentDescription = "Keluar layar penuh", onClick = { fullscreen = false }, tint = Color.White, modifier = Modifier.align(Alignment.TopEnd).statusBarsPadding().padding(8.dp))
        }
        return
    }

    HrisScaffold("Playback", onBack, null, subtitle = cam?.name, actions = {
        if (playing != null) TgIconButton(Icons.Outlined.Fullscreen, contentDescription = "Layar penuh", onClick = { fullscreen = true })
    }) { mod ->
        Column(mod.fillMaxSize()) {
            player(Modifier.fillMaxWidth().aspectRatio(16f / 9f))
            Row(
                Modifier.fillMaxWidth().padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3),
                verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(TgSpace.s2),
            ) {
                TgIconButton(Icons.Outlined.ChevronLeft, contentDescription = "Hari sebelumnya", onClick = { date = LocalDate.parse(date).minusDays(1).toString() }, variant = TgButtonVariant.Outlined)
                TgButton(
                    id.pgt.staff.ui.components.Fmt.date(date), { picking = true }, Modifier.weight(1f),
                    iconLeft = Icons.Outlined.CalendarMonth, variant = TgButtonVariant.Outlined,
                )
                TgIconButton(
                    Icons.Outlined.ChevronRight, contentDescription = "Hari berikutnya", variant = TgButtonVariant.Outlined,
                    enabled = LocalDate.parse(date) < LocalDate.now(),
                    onClick = { date = LocalDate.parse(date).plusDays(1).toString() },
                )
            }
            TgSeparator()
            StateContent(info, onRetry = { reload++ }, modifier = Modifier.weight(1f)) { pb ->
                val clips = clipsOf(pb)
                LazyColumn(
                    contentPadding = PaddingValues(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3),
                    verticalArrangement = Arrangement.spacedBy(TgSpace.s2),
                    modifier = Modifier.fillMaxSize(),
                ) {
                    if (!pb.hasRecording || clips.isEmpty()) item {
                        TgEmptyState("Tidak ada rekaman", body = "Kamera ini tidak merekam pada tanggal tersebut.", icon = Icons.Outlined.VideocamOff)
                    } else item {
                        MutedText("${clips.size} potongan · penyimpanan kamera ${"%.1f".format(pb.diskUsageBytes / 1_073_741_824.0)} GB")
                    }
                    items(clips, key = { it.start }) { clip ->
                        val active = playing == clip
                        TgCard(
                            onClick = { clipStart = clip.start; clipEnd = clip.end },
                            theme = if (active) TgTint.Blue else TgTint.Neutral,
                            padding = PaddingValues(horizontal = 14.dp, vertical = 10.dp),
                        ) {
                            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
                                TgIconTile(Icons.Outlined.PlayArrow, theme = if (active) TgTint.Blue else TgTint.Gray, size = 36.dp)
                                Column(Modifier.weight(1f)) {
                                    Text("${clock(clip.start)} – ${clock(clip.end)}", style = TgTheme.type.label(3), color = TgTheme.colors.color)
                                    MutedText(dur(clip.end - clip.start))
                                }
                                if (active) TgBadge("Diputar", theme = TgTint.Blue)
                            }
                        }
                    }
                }
            }
        }
    }
    if (picking) DatePickerSheet(date, maxToday = true, onDismiss = { picking = false }, onPick = { date = it; clipStart = null; clipEnd = null })
}

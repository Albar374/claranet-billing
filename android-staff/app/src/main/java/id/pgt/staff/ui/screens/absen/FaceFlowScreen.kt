package id.pgt.staff.ui.screens.absen

import android.Manifest
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.net.Uri
import android.provider.Settings
import android.util.Size
import android.widget.FrameLayout
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.camera.core.CameraSelector
import androidx.camera.core.ImageAnalysis
import androidx.camera.core.Preview
import androidx.camera.core.resolutionselector.ResolutionSelector
import androidx.camera.core.resolutionselector.ResolutionStrategy
import androidx.camera.lifecycle.ProcessCameraProvider
import androidx.camera.view.PreviewView
import androidx.compose.animation.AnimatedContent
import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.togetherWith
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.GpsFixed
import androidx.compose.material.icons.outlined.GpsOff
import androidx.compose.material.icons.outlined.NoPhotography
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size as GSize
import androidx.compose.ui.graphics.BlendMode
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.CompositingStrategy
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.hapticfeedback.HapticFeedbackType
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalHapticFeedback
import androidx.compose.ui.platform.LocalLifecycleOwner
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import id.pgt.staff.data.AbsenSummary
import id.pgt.staff.data.AttendanceRecord
import id.pgt.staff.data.FaceSampleDto
import id.pgt.staff.data.ScanResult
import id.pgt.staff.data.Shift
import id.pgt.staff.deps
import id.pgt.staff.face.FaceDescriptor
import id.pgt.staff.face.FaceEngine
import id.pgt.staff.face.LivenessAnalyzer
import id.pgt.staff.face.LivenessStep
import id.pgt.staff.face.LivenessUi
import id.pgt.staff.location.LocationFix
import id.pgt.staff.location.Locator
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.StatusBadge
import id.pgt.staff.ui.theme.LocalStatus
import id.pgt.staff.ui.theme.TabularStyle
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.material.icons.outlined.Check
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.selected
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonFrame
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgShapes
import id.pgt.staff.ui.ds.TgSize
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgSpinner
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import kotlinx.coroutines.launch
import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.FastOutSlowInEasing
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.foundation.layout.requiredSize
import androidx.compose.ui.geometry.Rect
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.drawscope.clipPath
import androidx.compose.ui.graphics.drawscope.rotate
import id.pgt.staff.ui.ds.motion.LocalTgMotion
import id.pgt.staff.ui.ds.motion.TgDurations
import id.pgt.staff.ui.ds.motion.TgFlipCard
import id.pgt.staff.ui.ds.motion.TgSprings
import java.util.concurrent.Executors

enum class FaceMode { Scan, Enroll }

private sealed interface Phase {
    data object Loading : Phase
    data class Blocked(val title: String, val body: String) : Phase
    data object Permission : Phase
    data object Camera : Phase
    data object Submitting : Phase
    data class Success(val result: ScanResult?) : Phase
    data class Failed(val message: String) : Phase
}

/**
 * Alur kamera absensi (masuk/pulang) & rekam wajah: izin → lokasi GPS → liveness
 * (kedip + toleh) → descriptor face-api.js → kirim ke server. Semua validasi akhir
 * (jarak kantor, kecocokan wajah, duplikat) tetap di server.
 */
@Composable
fun FaceFlowScreen(mode: FaceMode, onClose: () -> Unit) {
    val d = deps()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val haptic = LocalHapticFeedback.current

    var phase by remember { mutableStateOf<Phase>(Phase.Loading) }
    var summary by remember { mutableStateOf<AbsenSummary?>(null) }
    var shift by remember { mutableStateOf<Shift?>(null) }
    var note by remember { mutableStateOf("") }
    var location by remember { mutableStateOf<LocationFix?>(null) }
    var locationError by remember { mutableStateOf<String?>(null) }
    var locating by remember { mutableStateOf(false) }
    var live by remember { mutableStateOf(LivenessUi()) }
    var attempt by remember { mutableIntStateOf(0) }
    val samples = remember { mutableStateListOf<FaceDescriptor>() }
    val engine: FaceEngine = d.face

    fun hasPermissions() = listOf(Manifest.permission.CAMERA, Manifest.permission.ACCESS_FINE_LOCATION)
        .all { ContextCompat.checkSelfPermission(context, it) == PackageManager.PERMISSION_GRANTED }

    fun refreshLocation() {
        if (mode != FaceMode.Scan || locating) return
        locating = true; locationError = null
        scope.launch {
            try { location = Locator.current(context) } catch (e: Exception) { locationError = e.message }
            finally { locating = false }
        }
    }

    fun startCamera() {
        samples.clear()
        attempt++
        live = LivenessUi()
        phase = Phase.Camera
        refreshLocation()
    }

    val permissionLauncher = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) {
        if (hasPermissions()) startCamera() else phase = Phase.Permission
    }

    // 1. Muat status terbaru (jenis absen berikutnya, shift, kantor).
    LaunchedEffect(Unit) {
        try {
            val s = d.api.absenSummary()
            summary = s
            shift = s.employee.shift ?: s.shifts.singleOrNull()
            phase = when {
                mode == FaceMode.Scan && !s.employee.faceEnrolled -> Phase.Blocked("Wajah belum direkam", "Rekam wajah terlebih dahulu sebelum absensi.")
                mode == FaceMode.Scan && s.today.nextType == null -> Phase.Blocked("Absensi sudah lengkap", "Check-in dan check-out hari ini sudah tercatat.")
                mode == FaceMode.Scan && s.shifts.isEmpty() && s.employee.shift == null -> Phase.Blocked("Belum ada shift", "Admin HR belum membuat shift kerja aktif.")
                mode == FaceMode.Enroll && !s.employee.canSelfEnroll -> Phase.Blocked("Rekam wajah lewat admin", "Wajah sudah direkam atau rekam mandiri dimatikan. Hubungi admin HR untuk rekam ulang.")
                hasPermissions() -> { startCamera(); Phase.Camera }
                else -> Phase.Permission
            }
        } catch (e: Exception) {
            phase = Phase.Failed(e.message ?: "Gagal memuat data absensi.")
        }
    }

    fun submitScan(face: FaceDescriptor) {
        val s = summary ?: return
        val sh = shift ?: run { phase = Phase.Failed("Pilih shift terlebih dahulu."); return }
        phase = Phase.Submitting
        scope.launch {
            try {
                // Lokasi harus segar (server menolak lokasi lebih tua dari batas pengaturan).
                var fix = location
                if (fix == null || fix.ageMs > (s.config.gpsMaxAge * 1000L) / 2) fix = Locator.current(context).also { location = it }
                if (fix.mocked) throw IllegalStateException("Lokasi palsu (mock location) terdeteksi. Matikan aplikasi fake GPS lalu coba lagi.")
                val res = d.api.scan(
                    type = s.today.nextType ?: "CHECK_IN", shiftId = sh.id, descriptor = face.values, model = FaceEngine.MODEL,
                    livenessScore = 1.0, lat = fix.latitude, lng = fix.longitude, accuracy = fix.accuracy,
                    capturedAtMs = fix.capturedAtMs, mocked = fix.mocked, note = note.takeIf { it.isNotBlank() },
                )
                haptic.performHapticFeedback(HapticFeedbackType.Confirm)
                phase = Phase.Success(res)
            } catch (e: Exception) {
                haptic.performHapticFeedback(HapticFeedbackType.Reject)
                phase = Phase.Failed(e.message ?: "Absensi gagal.")
            }
        }
    }

    fun submitEnroll() {
        phase = Phase.Submitting
        scope.launch {
            try {
                d.api.enroll(samples.map { FaceSampleDto(it.values, it.score, 1.0, FaceEngine.MODEL) })
                haptic.performHapticFeedback(HapticFeedbackType.Confirm)
                phase = Phase.Success(null)
            } catch (e: Exception) {
                haptic.performHapticFeedback(HapticFeedbackType.Reject)
                phase = Phase.Failed(e.message ?: "Rekam wajah gagal.")
            }
        }
    }

    val needed = if (mode == FaceMode.Enroll) (summary?.config?.enrollSamples ?: 3).coerceIn(1, 10) else 1

    val title = when {
        mode == FaceMode.Enroll -> "Rekam wajah"
        summary?.today?.nextType == "CHECK_OUT" -> "Absen pulang"
        else -> "Absen masuk"
    }
    FaceFlowChrome(
        title = title,
        onClose = onClose,
        background = {
            // WebView face-api.js harus menempel ke jendela agar WebGL aktif.
            AndroidView(
                factory = { FrameLayout(it).also { fl -> engine.attach(fl) } },
                onRelease = { engine.detach() },
                modifier = Modifier.size(1.dp),
            )
        },
    ) {
        AnimatedContent(
            targetState = phase,
            contentKey = { it::class },
            transitionSpec = { fadeIn(tween(200)) togetherWith fadeOut(tween(120)) },
            modifier = Modifier.weight(1f),
            label = "phase",
        ) { p ->
            when (p) {
                Phase.Loading, Phase.Submitting -> FaceProgressPanel(
                    if (p == Phase.Loading) "Menyiapkan…" else if (mode == FaceMode.Scan) "Mengirim absensi…" else "Menyimpan data wajah…",
                )
                is Phase.Blocked -> FaceBlockedPanel(p.title, p.body, onClose)
                Phase.Permission -> FacePermissionPanel(
                    onGrant = {
                        permissionLauncher.launch(arrayOf(Manifest.permission.CAMERA, Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION))
                    },
                    onOpenSettings = {
                        context.startActivity(Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.fromParts("package", context.packageName, null)))
                    },
                )
                Phase.Camera -> Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp)) {
                    androidx.compose.runtime.key(attempt) {
                        CameraWithGuide(
                            ui = live,
                            onUi = { live = it },
                            onFrame = { bmp, analyzer ->
                                scope.launch {
                                    try {
                                        val face = engine.describe(bmp)
                                        haptic.performHapticFeedback(HapticFeedbackType.SegmentTick)
                                        if (mode == FaceMode.Scan) submitScan(face)
                                        else {
                                            samples.add(face)
                                            if (samples.size >= needed) submitEnroll()
                                            else { analyzer.sample = samples.size; analyzer.nextSample() }
                                        }
                                    } catch (e: Exception) {
                                        live = live.copy(hint = e.message ?: "Gagal memproses wajah.")
                                        analyzer.nextSample()
                                    }
                                }
                            },
                        )
                    }
                    FaceCameraControls(
                        mode = mode,
                        step = live.step,
                        sampleLabel = if (mode == FaceMode.Enroll) "Sampel ${samples.size + 1} dari $needed" else null,
                        summary = summary,
                        location = location, locationError = locationError, locating = locating, onRefreshLocation = ::refreshLocation,
                        shift = shift, onShift = { shift = it },
                        note = note, onNote = { if (it.length <= 500) note = it },
                    )
                }
                is Phase.Success -> FaceSuccessPanel(p.result?.record, onClose)
                is Phase.Failed -> FaceFailedPanel(
                    if (mode == FaceMode.Scan) "Absensi belum tercatat" else "Rekam wajah gagal", p.message,
                    onRetry = { if (summary == null) onClose() else if (hasPermissions()) startCamera() else phase = Phase.Permission },
                    onClose = onClose,
                )
            }
        }
    }
}

// ── Tampilan (stateless) — dipakai layar asli & preview ─────────────────────

/** Warna di atas latar gelap (ink) — dari token DS, sama di light & dark. */
private object OnInk {
    val text = Color.White
    val muted @Composable get() = LocalStatus.current.onInkMuted
    val surface = Color.White.copy(alpha = 0.08f)
    val surfaceStrong = Color.White.copy(alpha = 0.16f)
    val border = Color.White.copy(alpha = 0.14f)
    val ok @Composable get() = TgTheme.colors.tint(TgTint.Green).palette[8]
    val bad @Composable get() = TgTheme.colors.tint(TgTint.Red).palette[8]
}

/** Latar gelap + header (tutup, judul, tanggal) untuk alur kamera wajah. */
@Composable
internal fun FaceFlowChrome(
    title: String,
    onClose: () -> Unit,
    background: @Composable BoxScope.() -> Unit = {},
    content: @Composable ColumnScope.() -> Unit,
) {
    Box(Modifier.fillMaxSize().background(LocalStatus.current.ink)) {
        background()
        Column(Modifier.fillMaxSize().statusBarsPadding().navigationBarsPadding()) {
            Row(
                Modifier.fillMaxWidth().padding(horizontal = TgSpace.s2, vertical = TgSpace.s2),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                TgIconButton(Icons.Outlined.Close, "Tutup", onClose, tint = OnInk.text)
                Spacer(Modifier.width(TgSpace.s1_5))
                Column(Modifier.weight(1f)) {
                    Text(title, style = TgTheme.type.heading(6), color = OnInk.text, modifier = Modifier.semantics { heading() })
                    Text(Fmt.todayLong(), style = TgTheme.type.body(2), color = OnInk.muted)
                }
            }
            content()
        }
    }
}

@Composable
internal fun FaceProgressPanel(text: String) {
    CenterOnInk {
        TgSpinner(large = true, color = OnInk.text)
        Spacer(Modifier.height(TgSpace.s3_5))
        Text(text, style = TgTheme.type.body(4), color = OnInk.text, modifier = Modifier.semantics { liveRegion = LiveRegionMode.Polite })
    }
}

@Composable
internal fun FaceBlockedPanel(title: String, body: String, onClose: () -> Unit) {
    ResultPanel(Icons.Outlined.ErrorOutline, title, body, ok = false) {
        InkPrimary("Kembali", onClose)
    }
}

@Composable
internal fun FacePermissionPanel(onGrant: () -> Unit, onOpenSettings: () -> Unit) {
    ResultPanel(
        Icons.Outlined.NoPhotography, "Izin kamera & lokasi diperlukan",
        "Kamera dipakai untuk verifikasi wajah dan lokasi untuk memastikan Anda di area kantor.", ok = false,
    ) {
        InkPrimary("Berikan izin", onGrant)
        InkSecondary("Buka pengaturan aplikasi", onOpenSettings)
    }
}

@Composable
internal fun FaceSuccessPanel(r: AttendanceRecord?, onClose: () -> Unit) {
    ResultPanel(
        Icons.Outlined.CheckCircle,
        if (r != null) "${r.typeLabel} berhasil" else "Wajah berhasil direkam",
        if (r != null) "Tercatat pukul ${r.time} di ${r.office ?: "-"} (jarak ${r.distance.toInt()} m, kecocokan wajah ${r.confidence.toInt()}%)."
        else "Sekarang Anda bisa absen dengan wajah ini, di aplikasi maupun di web.",
        ok = true,
        celebrate = true,
        hero = r?.let { rec -> { Text(rec.time.take(5), style = displayNumberStyle(), color = Color.White, modifier = Modifier.padding(bottom = TgSpace.s1)) } },
    ) {
        if (r != null) Box(Modifier.padding(bottom = TgSpace.s3_5)) { StatusBadge(r.statusLabel, r.status) }
        InkPrimary("Selesai", onClose)
    }
}

@Composable
internal fun FaceFailedPanel(title: String, message: String, onRetry: () -> Unit, onClose: () -> Unit) {
    ResultPanel(Icons.Outlined.ErrorOutline, title, message, ok = false, shake = true) {
        InkPrimary("Coba lagi", onRetry)
        InkSecondary("Batal", onClose)
    }
}

/** Tombol utama di atas latar gelap: biru solid ukuran $5. */
@Composable
private fun InkPrimary(text: String, onClick: () -> Unit) {
    TgButton(text, onClick, Modifier.fillMaxWidth(), theme = TgTint.Blue, solid = true, size = TgControlSize.S5)
}

@Composable
private fun InkSecondary(text: String, onClick: () -> Unit) {
    TgButtonFrame(onClick, Modifier.fillMaxWidth().padding(top = TgSpace.s2), variant = TgButtonVariant.Chromeless, size = TgControlSize.S5) {
        Text(text, style = TgTheme.type.label(4), color = OnInk.text)
    }
}

/** Kontrol di bawah kamera: stepper liveness, lokasi, pilihan shift, catatan. */
@Composable
internal fun FaceCameraControls(
    mode: FaceMode,
    step: LivenessStep,
    sampleLabel: String?,
    summary: AbsenSummary?,
    location: LocationFix?, locationError: String?, locating: Boolean, onRefreshLocation: () -> Unit,
    shift: Shift?, onShift: (Shift) -> Unit,
    note: String, onNote: (String) -> Unit,
) {
    Spacer(Modifier.height(TgSpace.s3_5))
    StepRow(step, sampleLabel)
    if (mode == FaceMode.Scan) {
        Spacer(Modifier.height(TgSpace.s3))
        LocationLine(summary, location, locationError, locating, onRefreshLocation)
        val s = summary
        if (s != null && s.employee.shift == null && s.shifts.size > 1) {
            Spacer(Modifier.height(TgSpace.s3))
            Text("Shift", style = TgTheme.type.label(3), color = OnInk.text)
            Row(
                Modifier.padding(top = TgSpace.s1_5).horizontalScroll(rememberScrollState()),
                horizontalArrangement = Arrangement.spacedBy(TgSpace.s2),
            ) {
                s.shifts.forEach { sh ->
                    val sel = shift?.id == sh.id
                    TgButtonFrame(
                        onClick = { onShift(sh) },
                        theme = if (sel) TgTint.Blue else TgTint.Neutral,
                        solid = sel,
                        variant = if (sel) TgButtonVariant.Default else TgButtonVariant.Outlined,
                        size = TgControlSize.S3,
                        modifier = Modifier.semantics { selected = sel },
                    ) {
                        Text("${sh.name} ${sh.startTime}", style = TgTheme.type.label(3).merge(TgTheme.type.tabular), color = OnInk.text)
                    }
                }
            }
        }
        Spacer(Modifier.height(TgSpace.s3))
        Text("Catatan (opsional)", style = TgTheme.type.label(3), color = OnInk.text)
        Spacer(Modifier.height(TgSpace.s1_5))
        val shape = RoundedCornerShape(TgRadius.r4)
        BasicTextField(
            value = note, onValueChange = onNote, singleLine = true,
            textStyle = TgTheme.type.body(4).copy(color = OnInk.text),
            cursorBrush = SolidColor(OnInk.text),
            modifier = Modifier.fillMaxWidth().heightIn(min = TgSize.touch)
                .clip(shape).background(OnInk.surface).border(1.dp, OnInk.border, shape)
                .semantics { contentDescription = "Catatan (opsional)" },
            decorationBox = { inner ->
                Box(Modifier.padding(horizontal = TgSpace.s3, vertical = TgSpace.s3), contentAlignment = Alignment.CenterStart) {
                    if (note.isEmpty()) Text("Tulis catatan untuk HR", style = TgTheme.type.body(4), color = OnInk.muted)
                    inner()
                }
            },
        )
    }
    Spacer(Modifier.height(TgSpace.s3_5))
}

@Composable
private fun CameraWithGuide(ui: LivenessUi, onUi: (LivenessUi) -> Unit, onFrame: (Bitmap, LivenessAnalyzer) -> Unit) {
    val context = LocalContext.current
    val owner = LocalLifecycleOwner.current
    val previewView = remember {
        PreviewView(context).apply {
            scaleType = PreviewView.ScaleType.FILL_CENTER
            implementationMode = PreviewView.ImplementationMode.COMPATIBLE
        }
    }
    val main = remember { android.os.Handler(android.os.Looper.getMainLooper()) }
    var analyzerRef by remember { mutableStateOf<LivenessAnalyzer?>(null) }
    val analyzer = remember {
        lateinit var a: LivenessAnalyzer
        a = LivenessAnalyzer(
            onUi = { u -> main.post { onUi(u) } },
            onCapture = { bmp -> main.post { onFrame(bmp, a) } },
        )
        a.also { analyzerRef = it }
    }
    var cameraError by remember { mutableStateOf<String?>(null) }

    DisposableEffect(owner) {
        val executor = Executors.newSingleThreadExecutor()
        val future = ProcessCameraProvider.getInstance(context)
        future.addListener({
            try {
                val provider = future.get()
                val preview = Preview.Builder().build().also { it.surfaceProvider = previewView.surfaceProvider }
                val analysis = ImageAnalysis.Builder()
                    .setResolutionSelector(
                        ResolutionSelector.Builder()
                            .setResolutionStrategy(ResolutionStrategy(Size(640, 480), ResolutionStrategy.FALLBACK_RULE_CLOSEST_HIGHER_THEN_LOWER))
                            .build()
                    )
                    .setBackpressureStrategy(ImageAnalysis.STRATEGY_KEEP_ONLY_LATEST)
                    .setOutputImageFormat(ImageAnalysis.OUTPUT_IMAGE_FORMAT_RGBA_8888)
                    .build()
                analysis.setAnalyzer(executor, analyzer)
                val selector = if (provider.hasCamera(CameraSelector.DEFAULT_FRONT_CAMERA)) CameraSelector.DEFAULT_FRONT_CAMERA else CameraSelector.DEFAULT_BACK_CAMERA
                provider.unbindAll()
                provider.bindToLifecycle(owner, selector, preview, analysis)
            } catch (e: Exception) {
                cameraError = "Kamera tidak dapat dibuka: ${e.message}"
            }
        }, ContextCompat.getMainExecutor(context))
        onDispose {
            runCatching { future.get().unbindAll() }
            analyzer.close()
            executor.shutdown()
        }
    }

    FaceCameraFrame {
        AndroidView(factory = { previewView }, modifier = Modifier.fillMaxSize())
        FaceGuideOverlay(ui, cameraError)
    }
}

/** Bingkai area kamera (rasio 3:4, sudut membulat). */
@Composable
internal fun FaceCameraFrame(content: @Composable BoxScope.() -> Unit) {
    val shape = RoundedCornerShape(TgRadius.r8)
    Box(
        Modifier.fillMaxWidth().aspectRatio(3f / 4f).clip(shape).background(Color.Black).border(1.dp, OnInk.border, shape),
        content = content,
    )
}

/** Lapisan panduan di atas pratinjau kamera: oval, area luar digelapkan, petunjuk liveness. */
@Composable
internal fun FaceGuideOverlay(ui: LivenessUi, cameraError: String?) {
    val motion = LocalTgMotion.current
    val okColor = OnInk.ok
    val guide by animateColorAsState(if (ui.faceOk) okColor else Color.White.copy(alpha = 0.75f), tween(150), label = "guide")
    Box(Modifier.fillMaxSize()) {
        // Bingkai oval + area luar digelapkan.
        Canvas(Modifier.fillMaxSize().graphicsLayer { compositingStrategy = CompositingStrategy.Offscreen }) {
            val w = size.width * 0.66f
            val h = size.height * 0.66f
            val tl = Offset((size.width - w) / 2, (size.height - h) / 2.4f)
            drawRect(Color.Black.copy(alpha = 0.45f))
            drawOval(Color.Transparent, tl, GSize(w, h), blendMode = BlendMode.Clear)
            drawOval(guide, tl, GSize(w, h), style = Stroke(width = 3.dp.toPx()))
        }
        // Lapisan gerak ringan di kanvas terpisah (tanpa blur/RenderEffect, tanpa offscreen):
        // busur kilau berputar di tepi oval + garis pindai di dalam oval. Mati saat reduce motion.
        if (motion.enabled && cameraError == null) GuideMotionLayer(guide)
        // Petunjuk liveness = pil di bawah oval.
        Row(
            Modifier.align(Alignment.BottomCenter).padding(TgSpace.s3_5)
                .clip(TgShapes.pill).background(Color.Black.copy(alpha = 0.6f))
                .padding(horizontal = TgSpace.s3_5, vertical = TgSpace.s2_5)
                .semantics(mergeDescendants = true) { liveRegion = LiveRegionMode.Polite },
            verticalAlignment = Alignment.CenterVertically,
        ) {
            if (ui.faceOk) {
                Icon(Icons.Outlined.CheckCircle, contentDescription = null, tint = okColor, modifier = Modifier.size(18.dp))
                Spacer(Modifier.width(TgSpace.s2))
            }
            AnimatedContent(
                ui.hint,
                transitionSpec = { fadeIn(tween(if (motion.enabled) TgDurations.QUICK else 0)) togetherWith fadeOut(tween(if (motion.enabled) TgDurations.PRESS else 0)) },
                label = "hint",
            ) { hint -> Text(hint, color = Color.White, style = TgTheme.type.label(3), textAlign = TextAlign.Center) }
        }
        cameraError?.let {
            Text(it, color = Color.White, style = TgTheme.type.body(4), textAlign = TextAlign.Center, modifier = Modifier.align(Alignment.Center).padding(TgSpace.s5))
        }
    }
}

/** Busur kilau berputar pada oval + garis pindai (hanya draw-phase; geometri sama dgn oval panduan). */
@Composable
private fun GuideMotionLayer(guide: Color) {
    val loop = rememberInfiniteTransition(label = "guideLoop")
    val angle by loop.animateFloat(0f, 360f, infiniteRepeatable(tween(2400, easing = LinearEasing)), label = "ring")
    val scan by loop.animateFloat(0f, 1f, infiniteRepeatable(tween(1800, easing = FastOutSlowInEasing), RepeatMode.Reverse), label = "scan")
    Canvas(Modifier.fillMaxSize()) {
        val w = size.width * 0.66f
        val h = size.height * 0.66f
        val tl = Offset((size.width - w) / 2, (size.height - h) / 2.4f)
        val center = Offset(tl.x + w / 2, tl.y + h / 2)
        val sweep = Brush.sweepGradient(
            0f to Color.Transparent, 0.18f to guide.copy(alpha = 0f), 0.24f to Color.White, 0.30f to guide.copy(alpha = 0f), 1f to Color.Transparent,
            center = center,
        )
        rotate(angle, center) {
            drawOval(sweep, tl, GSize(w, h), style = Stroke(width = 5.dp.toPx()))
        }
        val oval = Path().apply { addOval(Rect(tl, GSize(w, h))) }
        clipPath(oval) {
            val y = tl.y + h * (0.08f + 0.84f * scan)
            val band = 28.dp.toPx()
            drawRect(
                Brush.verticalGradient(listOf(Color.Transparent, guide.copy(alpha = 0.22f)), startY = y - band, endY = y),
                Offset(tl.x, y - band), GSize(w, band),
            )
            drawLine(guide.copy(alpha = 0.75f), Offset(tl.x, y), Offset(tl.x + w, y), strokeWidth = 1.5.dp.toPx())
        }
    }
}

/** Stepper liveness: 3 langkah bernomor terhubung garis (selesai = centang hijau, aktif = cincin putih). */
@Composable
private fun StepRow(step: LivenessStep, extra: String?) {
    val steps = listOf("Wajah di bingkai" to LivenessStep.Position, "Kedip" to LivenessStep.Blink, "Toleh kepala" to LivenessStep.Turn)
    val ok = OnInk.ok
    val current = steps.indexOfFirst { it.second == step }.let { if (it < 0) steps.size else it }
    Column(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(TgRadius.r6)).background(OnInk.surface).padding(TgSpace.s3)
            .semantics(mergeDescendants = true) {
                contentDescription = "Langkah ${minOf(current + 1, steps.size)} dari ${steps.size}: ${steps.getOrNull(current)?.first ?: "selesai"}"
            },
    ) {
        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.Top) {
            steps.forEachIndexed { i, (label, s) ->
                val done = step.ordinal > s.ordinal
                val active = step == s
                Column(Modifier.weight(1f), horizontalAlignment = Alignment.CenterHorizontally) {
                    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                        // Garis kiri (kecuali langkah pertama).
                        val leftLine by animateColorAsState(
                            if (i == 0) Color.Transparent else if (step.ordinal >= s.ordinal) ok else OnInk.border, tween(TgDurations.MEDIUM), label = "l$i",
                        )
                        val rightLine by animateColorAsState(
                            if (i == steps.lastIndex) Color.Transparent else if (done) ok else OnInk.border, tween(TgDurations.MEDIUM), label = "r$i",
                        )
                        Box(Modifier.weight(1f).height(2.dp).background(leftLine))
                        // Langkah selesai = lingkaran berbalik 3D (depan nomor -> belakang centang hijau).
                        TgFlipCard(
                            flipped = done,
                            modifier = Modifier.size(28.dp),
                            front = {
                                Box(
                                    Modifier.size(28.dp).clip(CircleShape)
                                        .background(if (active) OnInk.surfaceStrong else Color.Transparent)
                                        .border(2.dp, if (active) Color.White else OnInk.border, CircleShape),
                                    contentAlignment = Alignment.Center,
                                ) { Text("${i + 1}", style = TgTheme.type.label(2), color = if (active) Color.White else OnInk.muted) }
                            },
                            back = {
                                Box(Modifier.size(28.dp).clip(CircleShape).background(ok), contentAlignment = Alignment.Center) {
                                    Icon(Icons.Outlined.Check, contentDescription = null, tint = Color.Black, modifier = Modifier.size(16.dp))
                                }
                            },
                        )
                        Box(Modifier.weight(1f).height(2.dp).background(rightLine))
                    }
                    Spacer(Modifier.height(TgSpace.s1_5))
                    Text(
                        label, style = TgTheme.type.label(1), textAlign = TextAlign.Center, maxLines = 1,
                        color = if (done || active) Color.White else OnInk.muted,
                    )
                }
            }
        }
        if (extra != null) {
            Spacer(Modifier.height(TgSpace.s2_5))
            Text(extra, color = OnInk.muted, style = TgTheme.type.body(2), modifier = Modifier.fillMaxWidth(), textAlign = TextAlign.Center)
        }
    }
}

@Composable
private fun LocationLine(s: AbsenSummary?, fix: LocationFix?, error: String?, locating: Boolean, onRetry: () -> Unit) {
    val office = s?.employee?.office
    val muted = OnInk.muted
    Row(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(TgRadius.r6)).background(OnInk.surface)
            .padding(start = TgSpace.s3, top = TgSpace.s2_5, bottom = TgSpace.s2_5, end = TgSpace.s1_5),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(Modifier.size(36.dp).clip(CircleShape).background(OnInk.surfaceStrong), contentAlignment = Alignment.Center) {
            Icon(if (error != null) Icons.Outlined.GpsOff else Icons.Outlined.GpsFixed, contentDescription = null, tint = Color.White, modifier = Modifier.size(20.dp))
        }
        Spacer(Modifier.width(TgSpace.s3))
        Column(Modifier.weight(1f).semantics(mergeDescendants = true) { liveRegion = LiveRegionMode.Polite }) {
            when {
                locating -> Text("Mencari lokasi…", color = Color.White, style = TgTheme.type.body(3))
                error != null -> Text(error, color = Color.White, style = TgTheme.type.body(3))
                fix != null -> {
                    val dist = office?.let { Locator.distance(fix.latitude, fix.longitude, it.latitude, it.longitude) }
                    Text(
                        if (office != null && dist != null) "${Fmt.meters(dist)} dari ${office.name}" else "Lokasi didapat",
                        color = Color.White, style = TgTheme.type.label(3).merge(TgTheme.type.tabular),
                    )
                    Text(
                        "Akurasi ±${fix.accuracy.toInt()} m" + (office?.let { " · radius ${it.radius} m" } ?: ""),
                        color = muted, style = TgTheme.type.body(2),
                    )
                    if (fix.mocked) Text("Mock location terdeteksi — absen akan ditolak.", color = OnInk.bad, style = TgTheme.type.label(2))
                }
                else -> Text("Lokasi belum diambil", color = Color.White, style = TgTheme.type.body(3))
            }
        }
        if (locating) Box(Modifier.size(TgSize.touch), contentAlignment = Alignment.Center) { TgSpinner(color = Color.White) }
        else TgButtonFrame(onRetry, variant = TgButtonVariant.Chromeless, size = TgControlSize.S3) {
            Text("Perbarui", style = TgTheme.type.label(3), color = Color.White)
        }
    }
}

/** Konfeti ringan: 24 partikel, +-1.3 dtk, sekali (hanya di panel sukses; kamera sudah tidak aktif). */
@Composable
private fun ConfettiBurst(modifier: Modifier) {
    val c = TgTheme.colors
    val colors = listOf(
        c.tint(TgTint.Green).palette[8], c.tint(TgTint.Blue).palette[8], c.tint(TgTint.Yellow).palette[8],
        c.tint(TgTint.Pink).palette[8], Color.White,
    )
    val parts = remember {
        val rnd = java.util.Random(7)
        List(24) {
            val a = (it / 24f) * 2f * Math.PI.toFloat() + rnd.nextFloat() * 0.3f
            floatArrayOf(a, 0.55f + rnd.nextFloat() * 0.45f, rnd.nextFloat() * 360f, (it % 5).toFloat(), 0.6f + rnd.nextFloat() * 0.6f)
        }
    }
    val t = remember { Animatable(0f) }
    LaunchedEffect(Unit) { t.animateTo(1f, tween(1300, easing = LinearEasing)) }
    Canvas(modifier) {
        val p = t.value
        if (p >= 1f) return@Canvas
        val r = size.minDimension / 2
        val ease = 1f - (1f - p) * (1f - p) * (1f - p)
        parts.forEach { f ->
            val dist = r * f[1] * ease
            val x = center.x + kotlin.math.cos(f[0]) * dist
            val y = center.y + kotlin.math.sin(f[0]) * dist + r * 0.35f * p * p // gravitasi ringan
            val w = 7.dp.toPx() * f[4]
            rotate(f[2] + 540f * p, Offset(x, y)) {
                drawRect(colors[f[3].toInt()].copy(alpha = 1f - p), Offset(x - w / 2, y - w / 4), GSize(w, w / 2))
            }
        }
    }
}

@Composable
private fun CenterOnInk(content: @Composable ColumnScope.() -> Unit) {
    Column(Modifier.fillMaxSize().padding(TgSpace.s5), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Center, content = content)
}

@Composable
private fun ResultPanel(
    icon: androidx.compose.ui.graphics.vector.ImageVector, title: String, body: String, ok: Boolean,
    hero: (@Composable () -> Unit)? = null,
    celebrate: Boolean = false,
    shake: Boolean = false,
    actions: @Composable ColumnScope.() -> Unit,
) {
    val tone = if (ok) OnInk.ok else OnInk.bad
    val motion = LocalTgMotion.current
    // Ikon masuk 3D: skala 0.6->1 + rotationY 90->0 (pegas), sekali. Gagal = goyang horizontal kecil.
    val pop = remember { Animatable(if (motion.enabled) 0f else 1f) }
    val shakeX = remember { Animatable(0f) }
    LaunchedEffect(Unit) {
        if (!motion.enabled) return@LaunchedEffect
        launch { pop.animateTo(1f, TgSprings.bouncy()) }
        if (shake) {
            kotlinx.coroutines.delay(180)
            repeat(3) { shakeX.animateTo(7f, tween(45)); shakeX.animateTo(-7f, tween(45)) }
            shakeX.animateTo(0f, tween(45))
        }
    }
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(TgSpace.s5),
        verticalArrangement = Arrangement.Center, horizontalAlignment = Alignment.CenterHorizontally,
    ) {
        Box(contentAlignment = Alignment.Center) {
            if (celebrate && motion.enabled) ConfettiBurst(Modifier.requiredSize(320.dp))
            Box(
                Modifier.size(88.dp)
                    .graphicsLayer {
                        val p = pop.value
                        val sc = 0.6f + 0.4f * p
                        scaleX = sc; scaleY = sc
                        alpha = p.coerceIn(0f, 1f)
                        rotationY = 90f * (1f - p)
                        cameraDistance = 12f * density
                        translationX = shakeX.value * density
                    }
                    .clip(CircleShape).background(tone.copy(alpha = 0.18f))
                    .border(1.dp, tone.copy(alpha = 0.35f), CircleShape),
                contentAlignment = Alignment.Center,
            ) {
                Icon(icon, contentDescription = null, tint = tone, modifier = Modifier.size(48.dp))
            }
        }
        Spacer(Modifier.height(TgSpace.s4))
        hero?.invoke()
        Text(title, style = TgTheme.type.heading(7), color = Color.White, textAlign = TextAlign.Center, modifier = Modifier.semantics { heading() })
        Spacer(Modifier.height(TgSpace.s2))
        Text(
            body, style = TgTheme.type.body(4), color = OnInk.muted, textAlign = TextAlign.Center,
            modifier = Modifier.semantics { liveRegion = LiveRegionMode.Polite },
        )
        Spacer(Modifier.height(TgSpace.s5))
        Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally, content = actions)
    }
}

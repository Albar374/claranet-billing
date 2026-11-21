package id.pgt.staff.face

import android.graphics.Bitmap
import android.graphics.Matrix
import androidx.camera.core.ImageAnalysis
import androidx.camera.core.ImageProxy
import com.google.android.gms.tasks.Tasks
import com.google.mlkit.vision.common.InputImage
import com.google.mlkit.vision.face.Face
import com.google.mlkit.vision.face.FaceDetection
import com.google.mlkit.vision.face.FaceDetectorOptions
import kotlin.math.abs

enum class LivenessStep { Position, Blink, Turn, Capture, Done }

/** Petunjuk & progres yang ditampilkan di layar kamera. */
data class LivenessUi(
    val step: LivenessStep = LivenessStep.Position,
    val hint: String = "Posisikan wajah di dalam bingkai",
    val faceOk: Boolean = false,
    val sample: Int = 0,
)

/**
 * Deteksi keaktifan (liveness) native dengan ML Kit — padanan web billing:
 * wajah di bingkai → kedip → toleh kepala → kembali menghadap depan, lalu frame terbaik
 * diambil untuk descriptor. Wajah harus sama (tracking id) dari awal sampai frame diambil,
 * jadi foto/layar yang ditukar di tengah proses akan mengulang dari awal.
 */
class LivenessAnalyzer(
    private val onUi: (LivenessUi) -> Unit,
    private val onCapture: (Bitmap) -> Unit,
) : ImageAnalysis.Analyzer {

    private val detector = FaceDetection.getClient(
        FaceDetectorOptions.Builder()
            .setPerformanceMode(FaceDetectorOptions.PERFORMANCE_MODE_FAST)
            .setClassificationMode(FaceDetectorOptions.CLASSIFICATION_MODE_ALL)
            .setMinFaceSize(0.25f)
            .enableTracking()
            .build()
    )

    @Volatile var paused = false
    @Volatile var sample = 0

    private var step = LivenessStep.Position
    private var trackingId: Int? = null
    private var stableFrames = 0
    private var eyesClosedSeen = false
    private var turnedSeen = false
    private var lastHint = ""

    /** Mulai sampel berikutnya: wajib kedip & toleh lagi agar variasi sampel cukup. */
    fun nextSample() {
        step = LivenessStep.Position
        stableFrames = 0
        eyesClosedSeen = false
        turnedSeen = false
        paused = false
    }

    fun reset() {
        trackingId = null
        nextSample()
    }

    override fun analyze(image: ImageProxy) {
        if (paused) { image.close(); return }
        val bitmap = try { image.toUprightBitmap() } finally { image.close() }
        val faces = try {
            Tasks.await(detector.process(InputImage.fromBitmap(bitmap, 0)))
        } catch (e: Exception) {
            return
        }
        handle(faces, bitmap)
    }

    private fun emit(hint: String, faceOk: Boolean) {
        val key = "$step|$hint|$faceOk|$sample"
        if (key == lastHint) return
        lastHint = key
        onUi(LivenessUi(step, hint, faceOk, sample))
    }

    private fun handle(faces: List<Face>, frame: Bitmap) {
        if (faces.isEmpty()) {
            stableFrames = 0
            emit("Wajah belum terlihat. Hadapkan wajah ke kamera.", false); return
        }
        if (faces.size > 1) {
            stableFrames = 0
            emit("Hanya satu wajah yang boleh terlihat di kamera.", false); return
        }
        val face = faces[0]
        if (trackingId != null && face.trackingId != null && face.trackingId != trackingId) {
            // Wajah berganti di tengah proses → ulangi.
            trackingId = face.trackingId
            nextSample()
            emit("Wajah berubah. Ulangi dari awal.", false); return
        }
        trackingId = face.trackingId ?: trackingId

        val box = face.boundingBox
        val widthRatio = box.width().toFloat() / frame.width
        val cx = box.centerX().toFloat() / frame.width
        val cy = box.centerY().toFloat() / frame.height
        val yaw = face.headEulerAngleY
        val roll = face.headEulerAngleZ
        val left = face.leftEyeOpenProbability ?: 1f
        val right = face.rightEyeOpenProbability ?: 1f
        val eyesOpen = left > 0.6f && right > 0.6f
        val frontal = abs(yaw) < 10 && abs(roll) < 12

        when (step) {
            LivenessStep.Position -> {
                val hint = when {
                    widthRatio < 0.28f -> "Dekatkan wajah ke kamera"
                    widthRatio > 0.85f -> "Jauhkan sedikit wajah dari kamera"
                    abs(cx - 0.5f) > 0.18f || abs(cy - 0.5f) > 0.22f -> "Posisikan wajah di tengah bingkai"
                    !frontal -> "Hadapkan wajah lurus ke kamera"
                    !eyesOpen -> "Buka mata Anda"
                    else -> null
                }
                if (hint != null) { stableFrames = 0; emit(hint, false); return }
                if (++stableFrames >= 6) step = LivenessStep.Blink
                emit("Tahan posisi…", true)
            }
            LivenessStep.Blink -> {
                if (left < 0.3f && right < 0.3f) eyesClosedSeen = true
                if (eyesClosedSeen && eyesOpen) step = LivenessStep.Turn
                emit(if (step == LivenessStep.Turn) "Bagus. Tolehkan kepala ke kiri atau kanan" else "Kedipkan mata", true)
            }
            LivenessStep.Turn -> {
                if (abs(yaw) > 20) turnedSeen = true
                if (turnedSeen && frontal) step = LivenessStep.Capture
                emit(if (turnedSeen) "Kembali menghadap kamera" else "Tolehkan kepala ke kiri atau kanan", true)
            }
            LivenessStep.Capture -> {
                if (!frontal || !eyesOpen || widthRatio < 0.28f) {
                    emit("Hadapkan wajah lurus ke kamera", true); return
                }
                paused = true
                step = LivenessStep.Done
                emit("Memproses wajah…", true)
                onCapture(frame)
            }
            LivenessStep.Done -> Unit
        }
    }

    fun close() = detector.close()
}

/** Frame kamera → bitmap tegak (rotasi sensor diterapkan). */
private fun ImageProxy.toUprightBitmap(): Bitmap {
    val raw = toBitmap()
    val rotation = imageInfo.rotationDegrees
    if (rotation == 0) return raw
    val m = Matrix().apply { postRotate(rotation.toFloat()) }
    return Bitmap.createBitmap(raw, 0, 0, raw.width, raw.height, m, true)
}

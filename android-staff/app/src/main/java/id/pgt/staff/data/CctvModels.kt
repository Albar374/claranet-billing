package id.pgt.staff.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// ── CCTV: sesi SSO dari billing (GET /api/staff/cctv/session) ────────────────
@Serializable
data class CctvSession(
    val enabled: Boolean = false,
    val online: Boolean = false,
    /** Absolut, mis. "https://host/cctv-engine" — API mesin di `$base_url/api/...`. */
    @SerialName("base_url") val baseUrl: String = "",
    val token: String = "",
    /** Unix detik. */
    val exp: Long = 0,
    /** admin | teknisi | guest */
    val role: String = "guest",
    val can: CctvCan = CctvCan(),
    /** Gerbang WebRTC go2rtc, mis. "https://host/cctv-rtc"; null = WebRTC dimatikan di server. */
    @SerialName("rtc_url") val rtcUrl: String? = null,
)

@Serializable
data class CctvCan(
    @SerialName("edit_cameras") val editCameras: Boolean = false,
    val ptz: Boolean = false,
    val playback: Boolean = true,
)

// ── Data mesin CCTV (langsung dari mesin) ───────────────────────────────────
/** Kamera (GET /api/cameras). Hanya field yang dipakai aplikasi; sisanya diabaikan. */
@Serializable
data class CctvCamera(
    val id: String,
    val name: String = "",
    /** Grup kamera = field `site`. */
    val site: String = "",
    /** online | offline | starting */
    val status: String = "offline",
    val enabled: Boolean = true,
    val sourceType: String = "RTSP",
    /** "HLS Stable" | "HLS Low Latency" | "MJPEG" */
    val streamType: String = "HLS Stable",
    val enablePTZ: Boolean = false,
    val enableRecording: Boolean = false,
    val recorderName: String = "",
    val videoCodec: String = "",
    val gridProfile: String? = null,
    val singleProfile: String? = null,
    /** Nama stream go2rtc untuk WebRTC; null = WebRTC tidak tersedia untuk kamera ini. */
    val rtc: CctvRtc? = null,
) {
    val online: Boolean get() = status.equals("online", true)
    val isMjpeg: Boolean get() = streamType.equals("MJPEG", true) || sourceType.equals("MJPEG", true)
    val groupName: String get() = site.ifBlank { "Tanpa grup" }
}

/** Nama stream go2rtc per profil (`rtc: { main, sub }` di payload kamera). */
@Serializable
data class CctvRtc(
    val main: String? = null,
    val sub: String? = null,
) {
    /** Nama stream untuk profil yang diminta; sub kosong → pakai main. */
    fun stream(sub: Boolean): String? = (if (sub) this.sub?.ifBlank { null } ?: main else main ?: this.sub)?.ifBlank { null }
}

/** Grup kamera (GET /api/groups). */
@Serializable
data class CctvGroup(
    val name: String,
    val gridProfile: String? = null,
    val singleProfile: String? = null,
    val cameraCount: Int? = null,
)

/** Blok rekaman bersambung pada satu hari (GET /api/streams/{id}/playback-info). */
@Serializable
data class CctvSegment(
    /** Awal blok (unix detik). */
    val ts: Long,
    /** Posisi blok di playlist playback seharian (detik). */
    val offset: Double = 0.0,
    /** Durasi blok (detik). */
    val duration: Double = 0.0,
)

@Serializable
data class CctvPlaybackInfo(
    val hasRecording: Boolean = false,
    val firstSegmentUnixTime: Long? = null,
    val lastSegmentUnixTime: Long? = null,
    val segmentMappings: List<CctvSegment> = emptyList(),
    val diskUsageBytes: Long = 0,
)

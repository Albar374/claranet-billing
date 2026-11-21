package id.pgt.staff.data

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.coroutines.withContext
import kotlinx.serialization.builtins.ListSerializer
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.put
import okhttp3.HttpUrl
import okhttp3.HttpUrl.Companion.toHttpUrl
import okhttp3.HttpUrl.Companion.toHttpUrlOrNull
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import okhttp3.Response
import java.io.IOException
import java.util.UUID
import java.util.concurrent.TimeUnit

/**
 * Klien mesin CCTV. Token SSO diambil dari billing (`/api/staff/cctv/session`), lalu aplikasi
 * memanggil mesin langsung di `base_url` (Bearer untuk JSON, `?token=` untuk URL media).
 * Token diperbarui otomatis bila hampir kedaluwarsa atau mesin membalas 401.
 */
class CctvRepo(private val api: Api) {
    private val http = OkHttpClient.Builder()
        .connectTimeout(10, TimeUnit.SECONDS)
        .readTimeout(30, TimeUnit.SECONDS)
        .build()

    /** Klien untuk aliran MJPEG (tanpa batas baca). */
    val streamHttp: OkHttpClient = http.newBuilder().readTimeout(0, TimeUnit.SECONDS).build()

    private val lock = Mutex()
    @Volatile private var current: CctvSession? = null

    /** Penanda penonton (dipakai mesin untuk menghitung viewer & membersihkan sesi stream). */
    val viewerId: String = "app-" + UUID.randomUUID().toString().take(12)

    /** Kamera terakhir dimuat — dipakai layar Live/Playback tanpa memuat ulang. */
    @Volatile var cameras: List<CctvCamera> = emptyList()
        private set

    val cachedSession: CctvSession? get() = current

    /** Sesi aktif; diperbarui bila belum ada / sisa < 2 menit / [force]. */
    suspend fun session(force: Boolean = false): CctvSession = lock.withLock {
        val now = System.currentTimeMillis() / 1000
        val s = current
        if (!force && s != null && s.token.isNotBlank() && (s.exp == 0L || s.exp - now > 120)) return@withLock s
        api.cctvSession().also { current = it }
    }

    private fun base(s: CctvSession): String {
        val b = s.baseUrl.trimEnd('/')
        if (b.isBlank()) throw ApiException("Server CCTV belum dikonfigurasi.")
        return b
    }

    private fun engineUrl(s: CctvSession, path: String, query: Map<String, String?> = emptyMap(), withToken: Boolean = false): HttpUrl {
        val builder = runCatching { (base(s) + path).toHttpUrl() }.getOrElse { throw ApiException("Alamat server CCTV tidak valid.") }.newBuilder()
        query.forEach { (k, v) -> if (!v.isNullOrBlank()) builder.addQueryParameter(k, v) }
        if (withToken) builder.addQueryParameter("token", s.token).addQueryParameter("vid", viewerId)
        return builder.build()
    }

    /** URL media (HLS/MJPEG/gambar) dengan token — dari sesi saat ini (panggil [session] dulu). */
    suspend fun mediaUrl(path: String, query: Map<String, String?> = emptyMap(), force: Boolean = false): String =
        engineUrl(session(force), path, query, withToken = true).toString()

    /** URL media tanpa suspend (sesi harus sudah dimuat), null bila belum ada sesi. */
    fun mediaUrlNow(path: String, query: Map<String, String?> = emptyMap()): String? =
        current?.let { runCatching { engineUrl(it, path, query, withToken = true).toString() }.getOrNull() }

    private suspend fun call(method: String, path: String, body: JsonObject? = null, query: Map<String, String?> = emptyMap()): String {
        suspend fun once(s: CctvSession): Pair<Int, String> = withContext(Dispatchers.IO) {
            val rb = body?.toString()?.toRequestBody("application/json".toMediaType())
            val req = Request.Builder().url(engineUrl(s, path, query))
                .header("Accept", "application/json")
                .header("Authorization", "Bearer ${s.token}")
                .header("X-CCTV-Viewer-Id", viewerId)
                .method(method, if (method == "GET") null else (rb ?: "{}".toRequestBody("application/json".toMediaType())))
                .build()
            val res: Response = try {
                http.newCall(req).execute()
            } catch (e: IOException) {
                throw ApiException("Server CCTV tidak terhubung. Periksa koneksi lalu coba lagi.")
            }
            res.use { it.code to (it.body?.string().orEmpty()) }
        }
        var (code, text) = once(session())
        // Token kedaluwarsa / dicabut → minta token baru sekali lalu ulangi.
        if (code == 401) {
            val r = once(session(force = true)); code = r.first; text = r.second
        }
        if (code in 200..299) return text
        throw ApiException(engineError(text, code), code)
    }

    private fun engineError(body: String, code: Int): String {
        val obj = runCatching { AppJson.parseToJsonElement(body).jsonObject }.getOrNull()
        val msg = (obj?.get("error") as? JsonPrimitive)?.contentOrNull ?: (obj?.get("message") as? JsonPrimitive)?.contentOrNull
        return when {
            !msg.isNullOrBlank() -> msg
            code == 401 -> "Sesi CCTV berakhir. Coba lagi."
            code == 403 -> "Akun Anda tidak diizinkan untuk aksi ini."
            code == 404 -> "Data CCTV tidak ditemukan."
            code == 502 || code == 503 || code == 504 -> "Server CCTV tidak terhubung ($code)."
            else -> "Permintaan CCTV gagal ($code)."
        }
    }

    // ── Endpoint mesin ──────────────────────────────────────────────────────
    suspend fun loadCameras(): List<CctvCamera> =
        AppJson.decodeFromString(ListSerializer(CctvCamera.serializer()), call("GET", "/api/cameras")).also { cameras = it }

    suspend fun groups(): List<CctvGroup> =
        runCatching { AppJson.decodeFromString(ListSerializer(CctvGroup.serializer()), call("GET", "/api/groups")) }.getOrDefault(emptyList())

    suspend fun camera(id: String): CctvCamera? = cameras.firstOrNull { it.id == id } ?: loadCameras().firstOrNull { it.id == id }

    /** Siapkan stream (HLS/MJPEG) sebelum pemutar membuka playlist; balasan error berisi alasan kamera. */
    suspend fun startStream(id: String) { call("POST", "/api/streams/${enc(id)}/start") }

    suspend fun leave(id: String) { runCatching { call("POST", "/api/streams/${enc(id)}/leave", query = mapOf("vid" to viewerId)) } }

    /** Perintah PTZ ONVIF: up/down/left/right/zoomIn/zoomOut/home/stop. */
    suspend fun ptz(id: String, action: String) {
        call("POST", "/api/cameras/${enc(id)}/ptz", buildJsonObject { put("action", action) })
    }

    suspend fun playbackInfo(id: String, date: String): CctvPlaybackInfo =
        AppJson.decodeFromString(CctvPlaybackInfo.serializer(), call("GET", "/api/streams/${enc(id)}/playback-info", query = mapOf("date" to date)))

    // ── WebRTC (go2rtc lewat nginx `/cctv-rtc`) ─────────────────────────────
    /** URL absolut gerbang WebRTC dari sesi (tanpa garis miring akhir), null bila dimatikan. Path relatif diselesaikan terhadap base_url. */
    fun rtcBase(s: CctvSession? = current): String? {
        val raw = s?.rtcUrl?.trim()?.takeIf { it.isNotEmpty() } ?: return null
        val abs = raw.toHttpUrlOrNull() ?: s.baseUrl.toHttpUrlOrNull()?.resolve(raw) ?: return null
        return abs.toString().trimEnd('/')
    }

    /** Kamera/profil yang WebRTC-nya baru gagal → langsung HLS selama [RTC_FAIL_TTL_MS] (tidak mencoba ulang tiap buka layar). */
    private val rtcFailed = java.util.concurrent.ConcurrentHashMap<String, Long>()

    fun rtcFailedRecently(key: String): Boolean {
        val t = rtcFailed[key] ?: return false
        if (System.currentTimeMillis() - t < RTC_FAIL_TTL_MS) return true
        rtcFailed.remove(key); return false
    }

    fun markRtcFailed(key: String) { rtcFailed[key] = System.currentTimeMillis() }

    fun clearRtcFailed(cameraId: String) { rtcFailed.keys.removeAll { it.startsWith("$cameraId|") } }

    // ── Jalur media ─────────────────────────────────────────────────────────
    fun livePath(id: String) = "/api/streams/${enc(id)}/index.m3u8"
    fun mjpegPath(id: String) = "/api/streams/${enc(id)}/video.mjpg"
    fun playbackPath(id: String) = "/api/streams/${enc(id)}/playback.m3u8"
    fun snapshotAtPath(id: String) = "/api/streams/${enc(id)}/snapshot-at"

    private companion object { const val RTC_FAIL_TTL_MS = 5 * 60_000L }

    private fun enc(s: String) = java.net.URLEncoder.encode(s, "UTF-8").replace("+", "%20")
}

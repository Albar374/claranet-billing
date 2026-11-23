package id.pgt.pelanggan.data

import android.os.Build
import id.pgt.pelanggan.BuildConfig
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableSharedFlow
import kotlinx.coroutines.flow.SharedFlow
import kotlinx.coroutines.flow.asSharedFlow
import kotlinx.coroutines.withContext
import kotlinx.serialization.KSerializer
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.booleanOrNull
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.serializer
import okhttp3.HttpUrl
import okhttp3.HttpUrl.Companion.toHttpUrl
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import java.io.IOException
import java.net.SocketTimeoutException
import java.net.UnknownHostException
import java.util.concurrent.TimeUnit
import javax.net.ssl.SSLException

/** Error yang pesannya siap ditampilkan ke pelanggan. [code] = HTTP status (0 = jaringan/lokal). */
class ApiException(message: String, val code: Int = 0) : Exception(message)

/** JSON longgar: field baru dari server tidak merusak aplikasi lama. */
val AppJson = Json {
    ignoreUnknownKeys = true
    coerceInputValues = true
    explicitNulls = false
    isLenient = true
}

/**
 * Satu-satunya pintu ke API pelanggan billing (`<server>/api/pelanggan/...`).
 *
 * - Base URL = server tersimpan di [SessionStore] (atau BuildConfig.DEFAULT_SERVER).
 * - Token Sanctum dikirim sebagai `Authorization: Bearer <token>`. Middleware `api.company`
 *   di server menentukan perusahaan (DB A/B) dari DB tempat token tersimpan; tanpa token
 *   header `X-Company: a|b` dipakai, jadi header itu selalu dikirim bila perusahaan sudah diketahui.
 * - 401 saat membawa token → [unauthorized] dipancarkan → aplikasi kembali ke login.
 * - Balasan 2xx dengan `"success": false` diperlakukan sebagai error.
 *
 * Path yang diberikan RELATIF terhadap `/api/pelanggan/`, mis. `get<Foo>("invoices")`.
 * Untuk path di luar itu awali dengan `/`, mis. `get<Foo>("/api/lainnya")`.
 */
class ApiClient(private val session: SessionStore) {
    val http: OkHttpClient = OkHttpClient.Builder()
        .connectTimeout(15, TimeUnit.SECONDS)
        .readTimeout(45, TimeUnit.SECONDS)
        .writeTimeout(90, TimeUnit.SECONDS)
        .build()

    private val userAgent =
        "PGTPelanggan/${BuildConfig.VERSION_NAME} (${BuildConfig.BRAND}; Android ${Build.VERSION.RELEASE}; ${Build.MANUFACTURER} ${Build.MODEL})"

    private val _unauthorized = MutableSharedFlow<Unit>(extraBufferCapacity = 1)
    /** Dipancarkan saat token ditolak server (401). */
    val unauthorized: SharedFlow<Unit> = _unauthorized.asSharedFlow()

    /** Alamat server aktif tanpa garis miring di akhir. */
    val serverUrl: String get() = session.serverUrl.trimEnd('/')

    fun url(path: String, query: Map<String, Any?> = emptyMap()): HttpUrl {
        val full = if (path.startsWith("/")) "$serverUrl$path" else "$serverUrl/api/pelanggan/${path.trimStart('/')}"
        val builder = runCatching { full.toHttpUrl() }.getOrElse {
            throw ApiException("Alamat server tidak valid: $serverUrl")
        }.newBuilder()
        query.forEach { (k, v) -> if (v != null && v.toString().isNotBlank()) builder.addQueryParameter(k, v.toString()) }
        return builder.build()
    }

    /** Jalankan request mentah; mengembalikan body sukses (String). Dipakai helper di bawah. */
    suspend fun execute(request: Request, sendToken: Boolean = true): String = withContext(Dispatchers.IO) {
        val token = if (sendToken) session.token else null
        val req = request.newBuilder()
            .header("Accept", "application/json")
            .header("User-Agent", userAgent)
            .apply {
                if (token != null) header("Authorization", "Bearer $token")
                session.company?.let { header("X-Company", it) }
            }
            .build()
        val response = try {
            http.newCall(req).execute()
        } catch (e: IOException) {
            throw ApiException(networkMessage(e))
        }
        response.use { res ->
            val body = try { res.body?.string().orEmpty() } catch (e: IOException) { throw ApiException(networkMessage(e)) }
            if (res.isSuccessful) {
                successFalseMessage(body)?.let { throw ApiException(it, res.code) }
                return@withContext body
            }
            if (res.code == 401 && token != null) {
                _unauthorized.tryEmit(Unit)
                throw ApiException("Sesi Anda berakhir. Silakan masuk kembali.", 401)
            }
            throw ApiException(errorMessage(body, res.code), res.code)
        }
    }

    // ── Helper bertipe ──────────────────────────────────────────────────────
    suspend fun <T> get(path: String, ser: KSerializer<T>, query: Map<String, Any?> = emptyMap()): T =
        decode(ser, execute(Request.Builder().url(url(path, query)).get().build()))

    suspend fun <T> send(method: String, path: String, ser: KSerializer<T>, body: RequestBody?): T =
        decode(ser, execute(Request.Builder().url(url(path)).method(method, body ?: EMPTY_JSON.toBody()).build()))

    suspend inline fun <reified T> get(path: String, query: Map<String, Any?> = emptyMap()): T = get(path, serializer<T>(), query)
    suspend inline fun <reified T> post(path: String, body: JsonElement = EMPTY_JSON): T = send("POST", path, serializer<T>(), body.toBody())
    suspend inline fun <reified T> put(path: String, body: JsonElement = EMPTY_JSON): T = send("PUT", path, serializer<T>(), body.toBody())
    suspend inline fun <reified T> delete(path: String, body: JsonElement = EMPTY_JSON): T = send("DELETE", path, serializer<T>(), body.toBody())
    suspend inline fun <reified T> postMultipart(path: String, body: MultipartBody): T = send("POST", path, serializer<T>(), body)

    private fun <T> decode(ser: KSerializer<T>, body: String): T = try {
        AppJson.decodeFromString(ser, body.ifBlank { "{}" })
    } catch (e: Exception) {
        throw ApiException("Respons server tidak dikenali. Pastikan aplikasi dan server sudah versi terbaru.")
    }

    private fun successFalseMessage(body: String): String? {
        val obj = runCatching { AppJson.parseToJsonElement(body) as? JsonObject }.getOrNull() ?: return null
        val success = (obj["success"] as? JsonPrimitive)?.booleanOrNull
        if (success != false) return null
        return (obj["message"] as? JsonPrimitive)?.contentOrNull?.takeIf { it.isNotBlank() } ?: "Permintaan gagal."
    }

    private fun networkMessage(e: IOException): String = when (e) {
        is SocketTimeoutException -> "Koneksi ke server terlalu lama. Coba lagi."
        is UnknownHostException -> "Tidak ada koneksi internet atau server tidak ditemukan."
        is SSLException -> "Koneksi aman ke server gagal. Periksa tanggal & jam HP Anda."
        else -> "Tidak dapat terhubung ke server. Periksa koneksi internet lalu coba lagi."
    }

    private fun errorMessage(body: String, code: Int): String {
        val obj = runCatching { AppJson.parseToJsonElement(body) as? JsonObject }.getOrNull()
        val first = (obj?.get("errors") as? JsonObject)?.values?.firstOrNull()
        val fromErrors = ((first as? JsonArray)?.firstOrNull() as? JsonPrimitive)?.contentOrNull
            ?: (first as? JsonPrimitive)?.contentOrNull
        val message = fromErrors ?: (obj?.get("message") as? JsonPrimitive)?.contentOrNull
        return when {
            !message.isNullOrBlank() && message != "Server Error" && !message.startsWith("No query results") -> message
            code == 403 -> "Anda tidak memiliki akses."
            code == 404 -> "Data tidak ditemukan atau fitur belum tersedia di server ini."
            code == 419 || code == 401 -> "Sesi tidak valid. Silakan masuk kembali."
            code == 422 -> "Data yang dikirim belum benar."
            code == 429 -> "Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi."
            code >= 500 -> "Server sedang bermasalah ($code). Coba lagi nanti."
            else -> "Permintaan gagal ($code)."
        }
    }

    companion object {
        val EMPTY_JSON = JsonObject(emptyMap())
        private val JSON_TYPE = "application/json; charset=utf-8".toMediaType()
        fun JsonElement.toBody(): RequestBody = toString().toRequestBody(JSON_TYPE)
    }
}

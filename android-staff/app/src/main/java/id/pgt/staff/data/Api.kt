package id.pgt.staff.data

import android.os.Build
import id.pgt.staff.BuildConfig
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableSharedFlow
import kotlinx.coroutines.flow.asSharedFlow
import kotlinx.coroutines.withContext
import kotlinx.serialization.KSerializer
import kotlinx.serialization.builtins.ListSerializer
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonArray
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.put
import kotlinx.serialization.serializer
import okhttp3.HttpUrl.Companion.toHttpUrl
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import java.io.File
import java.io.IOException
import java.util.concurrent.TimeUnit

/** Pesan error yang siap ditampilkan ke user. */
class ApiException(message: String, val code: Int = 0) : Exception(message)

val AppJson = Json {
    ignoreUnknownKeys = true
    coerceInputValues = true
    explicitNulls = false
    isLenient = true
}

/** Satu-satunya pintu ke API billing (/api/staff, /api/teknisi). */
class Api(private val session: SessionStore) {
    private val http = OkHttpClient.Builder()
        .connectTimeout(15, TimeUnit.SECONDS)
        .readTimeout(60, TimeUnit.SECONDS)
        .writeTimeout(120, TimeUnit.SECONDS)
        .build()

    private val userAgent = "PGTStaff/${BuildConfig.VERSION_NAME} (Android ${Build.VERSION.RELEASE}; ${Build.MANUFACTURER} ${Build.MODEL})"

    /** Dipancarkan saat token ditolak server (401) → aplikasi kembali ke login. */
    private val _unauthorized = MutableSharedFlow<Unit>(extraBufferCapacity = 1)
    val unauthorized = _unauthorized.asSharedFlow()

    private fun url(path: String, query: Map<String, String?> = emptyMap()): okhttp3.HttpUrl {
        val base = session.serverUrl.trimEnd('/')
        val builder = runCatching { "$base/api/$path".toHttpUrl() }.getOrElse {
            throw ApiException("Alamat server tidak valid: $base")
        }.newBuilder()
        query.forEach { (k, v) -> if (!v.isNullOrBlank()) builder.addQueryParameter(k, v) }
        return builder.build()
    }

    private suspend fun execute(request: Request, sendToken: Boolean = true): String = withContext(Dispatchers.IO) {
        val req = request.newBuilder()
            .header("Accept", "application/json")
            .header("User-Agent", userAgent)
            .apply { if (sendToken) session.token?.let { header("Authorization", "Bearer $it") } }
            .build()
        val response = try {
            http.newCall(req).execute()
        } catch (e: IOException) {
            throw ApiException("Tidak dapat terhubung ke server. Periksa koneksi internet lalu coba lagi.")
        }
        response.use { res ->
            val body = res.body?.string().orEmpty()
            if (res.isSuccessful) return@withContext body
            if (res.code == 401 && sendToken && session.token != null) {
                _unauthorized.tryEmit(Unit)
                throw ApiException("Sesi berakhir. Silakan login kembali.", 401)
            }
            throw ApiException(errorMessage(body, res.code), res.code)
        }
    }

    private fun errorMessage(body: String, code: Int): String {
        val obj = runCatching { AppJson.parseToJsonElement(body).jsonObject }.getOrNull()
        val first = (obj?.get("errors") as? JsonObject)?.values?.firstOrNull()
        val fromErrors = ((first as? JsonArray)?.firstOrNull() as? JsonPrimitive)?.contentOrNull
            ?: (first as? JsonPrimitive)?.contentOrNull
        val message = fromErrors ?: (obj?.get("message") as? JsonPrimitive)?.contentOrNull
        return when {
            !message.isNullOrBlank() && message != "Server Error" -> message
            code == 403 -> "Anda tidak memiliki akses."
            code == 404 -> "Data tidak ditemukan atau fitur belum tersedia di server ini."
            code == 429 -> "Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi."
            code >= 500 -> "Server sedang bermasalah ($code). Coba lagi nanti."
            else -> "Permintaan gagal ($code)."
        }
    }

    private suspend fun <T> get(path: String, ser: KSerializer<T>, query: Map<String, String?> = emptyMap()): T =
        AppJson.decodeFromString(ser, execute(Request.Builder().url(url(path, query)).get().build()))

    private suspend fun <T> send(method: String, path: String, ser: KSerializer<T>, body: RequestBody): T =
        AppJson.decodeFromString(ser, execute(Request.Builder().url(url(path)).method(method, body).build()))

    private fun json(el: JsonElement) = el.toString().toRequestBody("application/json".toMediaType())

    private suspend inline fun <reified T> get(path: String, query: Map<String, String?> = emptyMap()): T = get(path, serializer(), query)
    private suspend inline fun <reified T> post(path: String, body: JsonElement = JsonObject(emptyMap())): T = send("POST", path, serializer(), json(body))
    private suspend inline fun <reified T> postMultipart(path: String, body: MultipartBody): T = send("POST", path, serializer(), body)

    /** Unduh file terlindungi (lampiran izin) ke cache. */
    suspend fun download(path: String, target: File): File = withContext(Dispatchers.IO) {
        val req = Request.Builder().url(url(path)).header("User-Agent", userAgent)
            .apply { session.token?.let { header("Authorization", "Bearer $it") } }.build()
        val res = try { http.newCall(req).execute() } catch (e: IOException) { throw ApiException("Gagal mengunduh lampiran.") }
        res.use {
            if (!it.isSuccessful) throw ApiException(errorMessage(it.body?.string().orEmpty(), it.code), it.code)
            target.outputStream().use { out -> it.body!!.byteStream().copyTo(out) }
            it.header("Content-Type")
        }
        target
    }

    // ── Akun ────────────────────────────────────────────────────────────────
    suspend fun login(login: String, password: String): Me = post(
        "staff/login",
        buildJsonObject {
            put("login", login); put("password", password); put("device", "${Build.MANUFACTURER} ${Build.MODEL}")
        },
    )

    suspend fun me(): Me = get("staff/me")
    /** Token diberikan eksplisit: sesi lokal sudah dihapus saat permintaan ini berjalan. */
    suspend fun logout(token: String) {
        val req = Request.Builder().url(url("staff/logout")).post(json(JsonObject(emptyMap())))
            .header("Authorization", "Bearer $token").build()
        execute(req, sendToken = false)
    }

    /** Ganti password sendiri. Token lain & sesi web dikeluarkan server; token ini tetap aktif. */
    suspend fun changePassword(current: String, new: String, confirm: String): Message = post("staff/password", buildJsonObject {
        put("current_password", current); put("password", new); put("password_confirmation", confirm)
    })

    /** Ganti foto profil sendiri (JPEG hasil kompres). Balasan = data akun terbaru. */
    suspend fun uploadAvatar(file: File): Me {
        val body = MultipartBody.Builder().setType(MultipartBody.FORM)
            .addFormDataPart("avatar", file.name, file.asRequestBody("image/jpeg".toMediaType())).build()
        return postMultipart("staff/avatar", body)
    }

    /** Hapus foto profil (kembali ke inisial). */
    suspend fun deleteAvatar(): Me = send("DELETE", "staff/avatar", Me.serializer(), json(JsonObject(emptyMap())))

    // ── CCTV (SSO) ──────────────────────────────────────────────────────────
    /** Token mesin CCTV + base_url; mesin dipanggil langsung oleh [CctvRepo]. */
    suspend fun cctvSession(): CctvSession = get("staff/cctv/session")

    // ── Menu billing web ────────────────────────────────────────────────────
    suspend fun menu(): WebMenu = get("staff/menu")

    /**
     * URL absolut sekali-pakai (2 menit) untuk membuka [path] web di WebView tanpa login ulang
     * (tidak melewati halaman /login → tanpa captcha/Turnstile). Dibangun dari alamat server
     * aplikasi, bukan APP_URL server.
     */
    suspend fun webLoginUrl(path: String?): String {
        val s: WebSession = post("staff/web-session", buildJsonObject { if (!path.isNullOrBlank()) put("path", path) })
        return session.serverUrl.trimEnd('/') + s.path
    }

    /** Alamat server aplikasi (untuk mencocokkan link internal di WebView). */
    val serverUrl: String get() = session.serverUrl.trimEnd('/')

    // ── Absensi saya ────────────────────────────────────────────────────────
    suspend fun absenSummary(): AbsenSummary = get("staff/absen")

    suspend fun scan(
        type: String, shiftId: Int, descriptor: FloatArray, model: String, livenessScore: Double,
        lat: Double, lng: Double, accuracy: Float, capturedAtMs: Long, mocked: Boolean, note: String?,
    ): ScanResult = post("staff/absen/scan", buildJsonObject {
        put("attendance_type", type)
        put("shift_id", shiftId)
        put("descriptor", buildJsonArray { descriptor.forEach { add(JsonPrimitive(it)) } })
        put("descriptor_model", model)
        put("liveness_passed", true)
        put("liveness_score", livenessScore)
        put("latitude", lat)
        put("longitude", lng)
        put("accuracy", accuracy)
        put("location_captured_at", capturedAtMs)
        put("is_mocked", mocked)
        if (!note.isNullOrBlank()) put("note", note)
    })

    suspend fun enroll(samples: List<FaceSampleDto>): Message = post("staff/absen/rekam-wajah", buildJsonObject {
        put("samples", buildJsonArray {
            samples.forEach { s ->
                add(buildJsonObject {
                    put("descriptor", buildJsonArray { s.descriptor.forEach { add(JsonPrimitive(it)) } })
                    put("confidence", s.confidence)
                    put("livenessScore", s.livenessScore)
                    put("descriptorModel", s.model)
                })
            }
        })
    })

    suspend fun history(month: String): History = get("staff/absen/riwayat", mapOf("month" to month))
    suspend fun leaveTypes(): List<LeaveType> = get("staff/absen/izin/jenis", ListSerializer(LeaveType.serializer()))
    suspend fun myLeaves(status: String?, page: Int = 1): LeavePage = get("staff/absen/izin", mapOf("status" to status, "page" to page.toString()))

    suspend fun submitLeave(fields: Map<String, String?>, attachment: File?, mime: String?): Message {
        val body = MultipartBody.Builder().setType(MultipartBody.FORM).apply {
            fields.forEach { (k, v) -> if (!v.isNullOrBlank()) addFormDataPart(k, v) }
            if (attachment != null) addFormDataPart("attachment", attachment.name, attachment.asRequestBody((mime ?: "application/octet-stream").toMediaType()))
        }.build()
        return postMultipart("staff/absen/izin", body)
    }

    suspend fun cancelLeave(id: Int): Message = send("DELETE", "staff/absen/izin/$id", serializer(), ByteArray(0).toRequestBody())

    // ── HR ──────────────────────────────────────────────────────────────────
    suspend fun hrSummary(): HrSummary = get("staff/hr")
    suspend fun hrRecords(date: String, q: String?): HrRecords = get("staff/hr/absensi", mapOf("date" to date, "q" to q))
    suspend fun hrEmployees(q: String?): HrEmployees = get("staff/hr/karyawan", mapOf("q" to q))
    suspend fun hrLeaves(status: String?, page: Int = 1): LeavePage = get("staff/hr/izin", mapOf("status" to status, "page" to page.toString()))
    suspend fun hrReview(id: Int, approve: Boolean, notes: String?): Message = post("staff/hr/izin/$id/review", buildJsonObject {
        put("action", if (approve) "APPROVE" else "REJECT")
        if (!notes.isNullOrBlank()) {
            put("notes", notes)
            if (!approve) put("rejection_reason", notes)
        }
    })

    // ── HRIS: koreksi, reimbursement, persetujuan, notifikasi ──────────────
    private fun multipart(fields: Map<String, String?>, file: File?, mime: String?): MultipartBody =
        MultipartBody.Builder().setType(MultipartBody.FORM).apply {
            fields.forEach { (k, v) -> if (!v.isNullOrBlank()) addFormDataPart(k, v) }
            if (file != null) addFormDataPart("attachment", file.name, file.asRequestBody((mime ?: "application/octet-stream").toMediaType()))
        }.build()

    suspend fun corrections(): CorrectionList = get("staff/koreksi")
    suspend fun submitCorrection(fields: Map<String, String?>, file: File?, mime: String?): Message = postMultipart("staff/koreksi", multipart(fields, file, mime))
    suspend fun reimbursements(): ReimbursementList = get("staff/reimburse")
    suspend fun submitReimbursement(fields: Map<String, String?>, file: File, mime: String?): Message = postMultipart("staff/reimburse", multipart(fields, file, mime))
    suspend fun approvals(): Approvals = get("staff/persetujuan")
    suspend fun reviewCorrection(id: Int, approve: Boolean, note: String?): Message = post("staff/persetujuan/koreksi/$id", buildJsonObject {
        put("action", if (approve) "APPROVE" else "REJECT"); if (!note.isNullOrBlank()) put("note", note)
    })
    suspend fun reviewReimbursement(id: Int, approve: Boolean, note: String?): Message = post("staff/persetujuan/reimburse/$id", buildJsonObject {
        put("action", if (approve) "APPROVE" else "REJECT"); if (!note.isNullOrBlank()) put("note", note)
    })
    suspend fun notifications(): NotificationList = get("staff/notifikasi")
    suspend fun readNotification(id: Int): UnreadCount = post("staff/notifikasi/$id/baca")
    suspend fun readAllNotifications(): UnreadCount = post("staff/notifikasi/baca-semua")

    // ── Slip gaji ───────────────────────────────────────────────────────────
    suspend fun payslips(): PayslipList = get("staff/gaji")
    suspend fun payslip(id: Int): PayslipDetail = get("staff/gaji/$id")

    /**
     * Unduh PDF slip ke [dir]. [pdfPath] dari server (`/api/staff/gaji/{id}/pdf`) dinormalisasi
     * (prefix `/api/` dibuang karena [url] menambahkannya); selain itu pakai rute bawaan.
     */
    suspend fun payslipPdf(id: Int, pdfPath: String?, dir: File, fallbackName: String): DownloadedFile {
        val path = pdfPath?.trim()?.removePrefix("/")?.removePrefix("api/")?.takeIf { it.startsWith("staff/gaji/") }
            ?: "staff/gaji/$id/pdf"
        return rawDownload(path, emptyList(), dir, fallbackName)
    }

    // ── HR × Finance v2: kasbon, saldo cuti, kepegawaian, bukti potong A1 ──
    /** GET tahan bungkus: `{"data":{...}}` dibuka, objek polos dipakai apa adanya. */
    private suspend fun <T> getObject(path: String, ser: KSerializer<T>): T = unwrap(ser, execute(Request.Builder().url(url(path)).get().build()))

    private fun <T> unwrap(ser: KSerializer<T>, body: String): T {
        val el = AppJson.parseToJsonElement(body)
        val inner = (el as? JsonObject)?.get("data") as? JsonObject
        return AppJson.decodeFromJsonElement(ser, inner ?: el)
    }

    /** Path API dari server (`/api/staff/...`) → relatif terhadap [url]; null bila bukan path staff. */
    private fun staffPath(raw: String?, prefix: String): String? =
        raw?.trim()?.removePrefix("/")?.removePrefix("api/")?.takeIf { it.startsWith(prefix) }

    suspend fun loans(): LoanList = get("staff/kasbon")
    suspend fun loan(id: Int): LoanItem = getObject("staff/kasbon/$id", LoanItem.serializer())
    suspend fun submitLoan(amount: Long, installments: Int, purpose: String): LoanItem = unwrap(
        LoanItem.serializer(),
        execute(Request.Builder().url(url("staff/kasbon")).post(json(buildJsonObject {
            put("amount", amount); put("installments", installments); put("purpose", purpose)
        })).build()),
    )
    suspend fun cancelLoan(id: Int): LoanItem = unwrap(
        LoanItem.serializer(),
        execute(Request.Builder().url(url("staff/kasbon/$id/batal")).post(json(JsonObject(emptyMap()))).build()),
    )

    suspend fun leaveBalance(): LeaveBalance = getObject("staff/cuti/saldo", LeaveBalance.serializer())

    suspend fun employment(): Employment = get("staff/kepegawaian")
    suspend fun employmentDocument(doc: EmploymentDocument, dir: File, fallbackName: String): DownloadedFile =
        rawDownload(staffPath(doc.downloadPath, "staff/kepegawaian/") ?: "staff/kepegawaian/dokumen/${doc.id}", emptyList(), dir, fallbackName)

    suspend fun taxSlipsA1(): TaxSlipA1List = get("staff/gaji/a1")
    suspend fun taxSlipA1Pdf(a1: TaxSlipA1, dir: File, fallbackName: String): DownloadedFile =
        rawDownload(staffPath(a1.pdfPath, "staff/gaji/") ?: "staff/gaji/a1/${a1.year}/pdf", emptyList(), dir, fallbackName)

    // ── Portal teknisi (/api/teknisi) ───────────────────────────────────────
    suspend fun teknisiDashboard(): TeknisiDashboard = get("teknisi/dashboard")
    suspend fun tickets(status: String?, type: String?, q: String?, page: Int): TicketPage =
        get("teknisi/tickets", mapOf("status" to status, "type" to type, "q" to q, "page" to page.toString()))
    suspend fun ticket(id: Int): TicketDetail = get("teknisi/tickets/$id")
    suspend fun addProgress(id: Int, message: String): Message = post("teknisi/tickets/$id/progress", buildJsonObject { put("message", message) })
    suspend fun uploadTicketPhoto(id: Int, field: String, file: File): Message {
        val body = MultipartBody.Builder().setType(MultipartBody.FORM)
            .addFormDataPart(field, file.name, file.asRequestBody("image/jpeg".toMediaType())).build()
        return postMultipart("teknisi/tickets/$id/photos", body)
    }
    suspend fun closeTicket(id: Int): Message = post("teknisi/tickets/$id/close")
    suspend fun myItems(q: String?): HoldingPage = get("teknisi/my-items", mapOf("q" to q))
    suspend fun availableItems(): List<InventoryItem> = get("teknisi/available-items", ListSerializer(InventoryItem.serializer()))
    suspend fun itemRequests(): List<ItemRequest> = get("teknisi/requests", ListSerializer(ItemRequest.serializer()))
    suspend fun requestItem(itemId: Int, qty: Int, note: String?): Message = post("teknisi/requests", buildJsonObject {
        put("item_id", itemId); put("quantity", qty); if (!note.isNullOrBlank()) put("note", note)
    })
    suspend fun teknisiProfile(): TeknisiProfile = get("teknisi/profile")

    // ── Mesin modul native (/api/staff/m) — body mentah, didekode di ModuleApi ──
    suspend fun rawGet(path: String, query: Map<String, String?> = emptyMap()): String =
        execute(Request.Builder().url(url(path, query)).get().build())

    /** Tulis JSON. 422 dilempar sebagai [ApiValidationException] (body utuh → error per field). */
    suspend fun rawSend(method: String, path: String, jsonBody: JsonElement? = null): String =
        executeForm(Request.Builder().url(url(path)).method(method, json(jsonBody ?: JsonObject(emptyMap()))).build())

    /** Tulis multipart; [fields] boleh berulang (mis. `roles[]`), [files] = nama field → (file, mime). */
    suspend fun rawMultipart(method: String, path: String, fields: List<Pair<String, String>>, files: Map<String, Pair<File, String?>>): String {
        val body = MultipartBody.Builder().setType(MultipartBody.FORM).apply {
            fields.forEach { (k, v) -> addFormDataPart(k, v) }
            files.forEach { (k, f) -> addFormDataPart(k, f.first.name, f.first.asRequestBody((f.second ?: "application/octet-stream").toMediaType())) }
        }.build()
        return executeForm(Request.Builder().url(url(path)).method(method, body).build())
    }

    /**
     * Unduh berkas dari API (aksi `download` modul/halaman) ke [dir]. Nama dari `Content-Disposition`
     * (`filename*=UTF-8''…` atau `filename="…"`), cadangan [fallbackName]. Error → [ApiException] berisi pesan JSON server.
     */
    suspend fun rawDownload(path: String, query: List<Pair<String, String>>, dir: File, fallbackName: String): DownloadedFile =
        fetchFile(url(path).newBuilder().apply { query.forEach { (k, v) -> addQueryParameter(k, v) } }.build(), dir, fallbackName, sendToken = true)

    /**
     * Unduh URL absolut (lampiran/berkas di server billing) ke [dir]. Token hanya dikirim bila host sama
     * dengan server aplikasi (jangan bocorkan token ke host lain).
     */
    suspend fun downloadUrl(absolute: String, dir: File, fallbackName: String): DownloadedFile {
        val target = runCatching { absolute.toHttpUrl() }.getOrElse { throw ApiException("Alamat berkas tidak valid.") }
        val server = runCatching { session.serverUrl.trimEnd('/').toHttpUrl() }.getOrNull()
        return fetchFile(target, dir, fallbackName, sendToken = server != null && server.host.equals(target.host, ignoreCase = true))
    }

    private suspend fun fetchFile(target: okhttp3.HttpUrl, dir: File, fallbackName: String, sendToken: Boolean): DownloadedFile = withContext(Dispatchers.IO) {
        val req = Request.Builder().url(target)
            .header("Accept", "*/*")
            .header("User-Agent", userAgent)
            .apply { if (sendToken) session.token?.let { header("Authorization", "Bearer $it") } }
            .get().build()
        val res = try { http.newCall(req).execute() } catch (e: IOException) {
            throw ApiException("Tidak dapat terhubung ke server. Periksa koneksi internet lalu coba lagi.")
        }
        res.use {
            if (!it.isSuccessful) {
                if (it.code == 401 && sendToken && session.token != null) {
                    _unauthorized.tryEmit(Unit)
                    throw ApiException("Sesi berakhir. Silakan login kembali.", 401)
                }
                throw ApiException(errorMessage(it.body?.string().orEmpty(), it.code), it.code)
            }
            val mime = it.header("Content-Type")?.substringBefore(';')?.trim()?.ifBlank { null } ?: "application/octet-stream"
            val name = sanitizeFileName(fileNameFrom(it.header("Content-Disposition")) ?: target.pathSegments.lastOrNull()?.takeIf { s -> s.contains('.') } ?: fallbackName)
            dir.mkdirs()
            val file = File(dir, name)
            file.outputStream().use { out -> it.body!!.byteStream().copyTo(out) }
            DownloadedFile(file, name, mime)
        }
    }

    /**
     * Sama dengan execute() (header, token, 401 → login), kecuali 422 dilempar sebagai
     * [ApiValidationException] berisi body agar error bisa ditempel ke field.
     */
    private suspend fun executeForm(request: Request): String = withContext(Dispatchers.IO) {
        val req = request.newBuilder()
            .header("Accept", "application/json")
            .header("User-Agent", userAgent)
            .apply { session.token?.let { header("Authorization", "Bearer $it") } }
            .build()
        val response = try {
            http.newCall(req).execute()
        } catch (e: IOException) {
            throw ApiException("Tidak dapat terhubung ke server. Periksa koneksi internet lalu coba lagi.")
        }
        response.use { res ->
            val body = res.body?.string().orEmpty()
            if (res.isSuccessful) return@withContext body
            if (res.code == 401 && session.token != null) {
                _unauthorized.tryEmit(Unit)
                throw ApiException("Sesi berakhir. Silakan login kembali.", 401)
            }
            if (res.code == 422) throw ApiValidationException(errorMessage(body, 422), body)
            throw ApiException(errorMessage(body, res.code), res.code)
        }
    }
}

data class FaceSampleDto(val descriptor: FloatArray, val confidence: Double, val livenessScore: Double, val model: String)

/** Berkas hasil unduhan (di cache aplikasi) + nama tampil & tipe MIME. */
data class DownloadedFile(val file: File, val name: String, val mime: String)

/** Nama file dari header `Content-Disposition` (RFC 6266: `filename*` diutamakan). */
fun fileNameFrom(disposition: String?): String? {
    if (disposition.isNullOrBlank()) return null
    Regex("filename\\*\\s*=\\s*([^']*)'[^']*'([^;]+)", RegexOption.IGNORE_CASE).find(disposition)?.let { m ->
        return runCatching { java.net.URLDecoder.decode(m.groupValues[2].trim().trim('"'), m.groupValues[1].ifBlank { "UTF-8" }) }.getOrNull()?.ifBlank { null }
    }
    Regex("filename\\s*=\\s*\"([^\"]*)\"", RegexOption.IGNORE_CASE).find(disposition)?.let { return it.groupValues[1].ifBlank { null } }
    Regex("filename\\s*=\\s*([^;]+)", RegexOption.IGNORE_CASE).find(disposition)?.let { return it.groupValues[1].trim().ifBlank { null } }
    return null
}

/** Buang karakter yang tidak boleh di nama file / path traversal. */
fun sanitizeFileName(name: String): String =
    name.substringAfterLast('/').substringAfterLast('\\').replace(Regex("[\\u0000-\\u001f:*?\"<>|]"), "_").trim().trimStart('.').ifBlank { "berkas" }.take(120)

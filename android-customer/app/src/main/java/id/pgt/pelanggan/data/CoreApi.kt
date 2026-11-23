package id.pgt.pelanggan.data

import id.pgt.pelanggan.PelangganApp
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import okhttp3.Request

/** Endpoint inti: login, beranda, profil, info publik. Endpoint fitur ada di `<Feature>Api.kt` paket fiturnya. */
object CoreApi {
    private val api get() = PelangganApp.instance.api

    // ── Auth (publik) ───────────────────────────────────────────────────────
    /** Kirim OTP via WhatsApp. Server menerima field `whatsapp` (08xx / 62xx). */
    suspend fun requestOtp(whatsapp: String): OtpRequestResponse =
        api.post("request-otp", buildJsonObject { put("whatsapp", whatsapp) })

    /** [phone] = nomor dari balasan [requestOtp] (sudah 62xxx). OTP 6 digit. */
    suspend fun verifyOtp(phone: String, otp: String): AuthResponse =
        api.post("verify-otp", buildJsonObject { put("phone", phone); put("otp", otp) })

    /** Login langsung nomor HP + password portal. */
    suspend fun login(phone: String, password: String): AuthResponse =
        api.post("login", buildJsonObject { put("phone", phone); put("password", password) })

    suspend fun logout(token: String) {
        val req = Request.Builder().url(api.url("logout")).post(ApiClient.run { ApiClient.EMPTY_JSON.toBody() })
            .header("Authorization", "Bearer $token").build()
        api.execute(req, sendToken = false)
    }

    /**
     * Beralih ke akun lain bernomor WA sama — lintas perusahaan (balasan memuat `company`).
     * [company] (1 = A, 2 = B, dari [LinkedAccount.company]) membedakan id yang sama di dua DB.
     */
    suspend fun switchAccount(customerId: Long, company: Int? = null): AuthResponse =
        api.post("switch-account", buildJsonObject {
            put("customer_id", customerId)
            if (company != null) put("company", company)
        })

    // ── Authed ──────────────────────────────────────────────────────────────
    suspend fun dashboard(): Dashboard = api.get("dashboard")
    suspend fun profile(): Customer = api.get<DataResponse<Customer>>("profile").data
    suspend fun contact(): Contact = api.get<DataResponse<Contact>>("contact").data

    // ── Publik ──────────────────────────────────────────────────────────────
    suspend fun slides(): List<Slide> = api.get<DataResponse<List<Slide>>>("slides").data
    suspend fun announcements(): List<Announcement> = api.get<DataResponse<List<Announcement>>>("announcements").data
    /** `app=pelanggan` → versi aplikasi native ini (bukan APK aplikasi pelanggan lama). */
    suspend fun appVersion(): AppVersionInfo = api.get("app-version", mapOf("app" to "pelanggan"))
}

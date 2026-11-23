# Aplikasi Pelanggan (Android native)

Kotlin + Jetpack Compose (Material 3) + OkHttp + kotlinx.serialization. Toolchain sama dengan
`android-staff` (AGP 8.11.1, Kotlin 2.2.10, Gradle 8.14.3, JDK 17, compileSdk 36, minSdk 26).

## Merek (product flavor)

| Flavor | applicationId | Nama | Server bawaan | APK |
|---|---|---|---|---|
| `skynet` | `id.pgt.pelanggan` | MySkynet Pelanggan | https://demo-skynet.103-250-14-70.sslip.io | MySkynet-Pelanggan.apk |
| `clara` | `id.claranet.pelanggan` | ClaraNET Pelanggan | https://billing.103-67-88-250.sslip.io | ClaraNET-Pelanggan.apk |

Warna merek: `ui/common/Theme.kt` (`Brand`, dipilih dari `BuildConfig.BRAND`) + `res/values/colors.xml`
(clara menimpa di `src/clara/res`). Ikon & logo per flavor di `res/drawable-nodpi` (sementara = ikon aplikasi staf).

## Build

```bash
./gradlew assembleSkynetDebug assembleClaraDebug
./gradlew publishSkynetApk -PreleaseNotes="..." [-PminVersionCode=N]   # → build/brand-out/MySkynet-Pelanggan.apk + .json
./gradlew publishClaraApk  -PreleaseNotes="..."                        # → build/brand-out/ClaraNET-Pelanggan.apk + .json
```

`local.properties` berisi `sdk.dir` (tidak di-commit). Kunci rilis: `keystore.properties` di folder ini, bila tidak ada
dipakai `../android-staff/keystore.properties` (path `storeFile` relatif ke folder file itu). Tanpa keduanya rilis
ditandatangani kunci debug. Task publish TIDAK mengunggah ke mana pun.

## Struktur

```
id.pgt.pelanggan
├── PelangganApp.kt        # Application: session, api, updater, AuthState (Checking/LoggedOut/LoggedIn/Offline)
├── MainActivity.kt        # Splash → Login → (pemilih akun) → AppNav
├── data/                  # INTI — jangan diubah kecuali terpaksa
│   ├── ApiClient.kt       # OkHttp, base URL, Bearer, X-Company, 401 → logout, pesan error Indonesia
│   ├── ApiResult.kt       # ApiResult<T> + safeCall { }
│   ├── SessionStore.kt    # token (AES-GCM Keystore), server, company, customer, linked accounts
│   ├── Serializers.kt     # Money / FlexString / FlexLong (angka-atau-string dari Laravel)
│   ├── Models.kt          # model inti: auth, customer, dashboard, slide, announcement, contact, app-version
│   └── CoreApi.kt         # endpoint inti (OTP, login, dashboard, profile, slides, announcements, contact, app-version)
├── update/                # cek /api/pelanggan/app-version → dialog "Versi baru tersedia" + tautan unduh
└── ui/
    ├── nav/Routes.kt      # semua rute (konstanta + fungsi pembentuk rute ber-argumen)
    ├── nav/AppNav.kt      # NavHost + bottom nav: Beranda, Tagihan, Tiket, Perangkat, Akun
    ├── common/            # Theme, AppScaffold, LoadingBox, ErrorBox, EmptyBox, StatusBadge, RefreshBox,
    │                      # SectionCard, ComingSoon, rememberLoader/ResultView, rupiah(), formatDate(), openUrl()
    ├── auth/              # Splash, Login (OTP/password), AccountPicker
    ├── home/              # Beranda
    └── billing/ tickets/ notif/ info/ device/ boost/ upgrade/ account/   # paket fitur
```

## Auth & perusahaan (A/B)

- Login OTP: `POST request-otp {whatsapp}` → balasan `phone` (62xxx) → `POST verify-otp {phone, otp(6)}`.
- Login password: `POST login {phone, password}`.
- Keduanya membalas `{token, company:"a"|"b", customer, linked_accounts[{id,customer_id,name,company}]}`.
  Token disimpan terenkripsi; dikirim `Authorization: Bearer`. Server (`ApiCompanyContext`) menentukan DB
  perusahaan dari DB tempat token tersimpan; header `X-Company` hanya berlaku untuk request tanpa token
  (aplikasi tetap mengirimnya bila sudah tahu).
- `linked_accounts` > 1 → layar Pilih Akun → `POST switch-account {customer_id}` (token baru).
- 401 dengan token → sesi dihapus → kembali ke login.

## Aturan untuk agen / pengembang fitur

1. **Satu paket per fitur** (`ui/billing`, `ui/tickets`, ...). Model + API fitur ada di paket itu:
   `ui/billing/BillingApi.kt`, `ui/billing/BillingModels.kt`, dst.
2. **Jangan ubah file inti** (`data/*`, `ui/nav/*`, `ui/common/*`, `PelangganApp`, `MainActivity`) kecuali
   benar-benar terpaksa — dan sebutkan alasannya. Layar stub sudah terdaftar di `AppNav`; cukup ganti isi
   file stub-nya. **Nama fungsi & parameter stub harus tetap.**
3. Rute baru yang belum ada → tambahkan di `Routes.kt` + `AppNav.kt` (satu baris `composable`) — ini satu-satunya
   perubahan inti yang wajar.
4. Layar memakai `AppScaffold(title, nav)` (tab utama: `AppScaffold(title)` tanpa tombol kembali). Inset bawah
   & bottom bar diurus `AppNav`.
5. Teks UI bahasa Indonesia; uang pakai `rupiah()`, tanggal `formatDate()` / `formatDateTime()`.
6. Field angka yang bisa datang sebagai string dari Laravel (decimal) → pakai tipe `Money` / `FlexLong` / `FlexString`.

### Contoh menambah panggilan API

```kotlin
// ui/billing/BillingModels.kt
@Serializable
data class Invoice(
    val id: Long,
    @SerialName("invoice_number") val number: String? = null,
    val status: String = "",
    @SerialName("total_amount") val total: Money = 0.0,
)

// ui/billing/BillingApi.kt
object BillingApi {
    private val api get() = PelangganApp.instance.api

    // GET /api/pelanggan/invoices?status=unpaid&page=1 → {success, data:[...], meta:{...}}
    suspend fun invoices(status: String? = null, page: Int = 1): PagedResponse<Invoice> =
        api.get("invoices", mapOf("status" to status, "page" to page))

    // GET /api/pelanggan/invoices/{id} → {success, data:{...}}
    suspend fun invoice(id: Long): Invoice = api.get<DataResponse<Invoice>>("invoices/$id").data

    // POST /api/pelanggan/invoices/{id}/pay {method:...}
    suspend fun pay(id: Long, method: String): JsonObject =
        api.post("invoices/$id/pay", buildJsonObject { put("method", method) })
}

// Di layar:
@Composable
fun InvoicesScreen(nav: NavController) {
    val loader = rememberLoader { BillingApi.invoices().data }
    AppScaffold("Tagihan") { pad ->
        ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.padding(pad).fillMaxSize()) { list ->
            RefreshBox(loader.refreshing, { loader.reload(silent = true) }) {
                if (list.isEmpty()) EmptyBox("Belum ada tagihan.")
                else LazyColumn { items(list) { /* ... */ } }
            }
        }
    }
}

// Aksi satu kali (tombol): pakai safeCall agar error jadi pesan Indonesia
scope.launch {
    when (val r = safeCall { BillingApi.pay(id, "qris") }) {
        is ApiResult.Success -> ...
        is ApiResult.Error -> toast(context, r.message)
    }
}
```

Catatan `ApiClient`: path relatif terhadap `/api/pelanggan/`; awali `/` untuk path lain. Balasan 2xx dengan
`"success": false` otomatis dianggap error (`ApiException` berisi `message` server). `api.http` (OkHttpClient)
tersedia untuk unduhan berkas.

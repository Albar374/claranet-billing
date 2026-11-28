# Aplikasi Pelanggan (Android native)

Kotlin + Jetpack Compose (Material 3) + OkHttp + kotlinx.serialization. Toolchain sama dengan
`android-staff` (AGP 8.11.1, Kotlin 2.2.10, Gradle 8.14.3, JDK 17, compileSdk 36, minSdk 26).

## Merek (product flavor)

| Flavor | applicationId | Nama | Server bawaan | APK |
|---|---|---|---|---|
| `skynet` | `id.pgt.pelanggan` | MySkynet Pelanggan | https://demo-skynet.103-250-14-70.sslip.io | MySkynet-Pelanggan.apk |
| `clara` | `id.claranet.pelanggan` | ClaraNET Pelanggan | https://billing.103-67-88-125.sslip.io | ClaraNET-Pelanggan.apk |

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
├── notify/                # notifikasi HP: NotificationPoller (WorkManager), kanal, izin, navigasi dari notifikasi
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

## Notifikasi HP (sejak 1.1.0)

Tanpa Firebase — polling `GET /api/pelanggan/notifikasi/feed?after_id=N` (konstanta `NOTIF_FEED_PATH` di
`notify/NotificationPoller.kt`) memakai token & header yang sama dengan endpoint lain. Balasan:
`{success, enabled, poll_minutes, latest_id, unread_count, data:[{id,type,title,body,url,created_at,target:{screen,id}}]}`.

- `NotificationPoller` (CoroutineWorker): PeriodicWork unik `notif-poll` (KEEP, butuh jaringan) tiap `poll_minutes`
  (minimum 15; berubah → dijadwalkan ulang dengan UPDATE) + sekali saat aplikasi ke depan / login (`notif-poll-now`,
  jeda minimum 1 menit). `enabled:false` → tidak menampilkan apa pun, cek ulang tiap 6 jam.
- `last_notif_id` disimpan di prefs `notify` untuk SATU akun aktif (`<perusahaan>:<id pelanggan>`). Poll pertama
  (atau setelah ganti akun / login ulang) tanpa `after_id` → hanya simpan `latest_id`, tidak memunculkan notifikasi lama.
- Belum login, 401, 404 (server lama tanpa endpoint), atau gangguan jaringan → diam, coba lagi di jadwal berikutnya.
  401 dari poller TIDAK memaksa logout (token dikirim manual, `sendToken=false`).
- Maks 5 notifikasi per poll (terbaru); sisanya digabung "dan N notifikasi lain" → daftar Notifikasi.
- Kanal: Tagihan & Pembayaran (invoice/wallet/boost), Gangguan Jaringan (outage, prioritas tinggi), Tiket,
  Info & Promo (lainnya). Ikon kecil `res/drawable/ic_stat_notify.xml`.
- Ketuk notifikasi → `MainActivity` (singleTop) dengan extra `notif_screen`/`notif_id`/`notif_account` →
  `PendingNotifNav` → `NavController.openNotifTarget()`: invoice, ticket, wallet, boost, contract, outage, upgrade,
  announcement, chat, notifications (fallback). Notifikasi milik akun lain (sudah ganti akun) hanya membuka aplikasi.
- Izin `POST_NOTIFICATIONS` (Android 13+): dialog penjelasan sekali setelah login ("Nanti saja" tidak ditanya lagi).
- Layar Akun → grup "Notifikasi": sakelar on/off (mati = batalkan work) + status izin (ketuk → pengaturan sistem).
- Logout / 401 di aplikasi → work dibatalkan, state akun dibuang, notifikasi yang tampil dihapus.

## Chat CS (sejak 1.2.0)

Layar `ui/chat/ChatScreen.kt` (rute `Routes.CHAT` = `chat`) — percakapan pelanggan dengan asisten otomatis
MyAssistant, bisa diteruskan ke CS manusia. Endpoint (relatif `/api/pelanggan/`, `ui/chat/ChatApi.kt`):

- `GET chat[?after_id=N]` → `{success, enabled, poll_seconds, conversation:{id,status,mode,assistant_name,agent_name},
  unread, latest_id, messages:[{id,from:me|ai|agent|system,sender_name,text,created_at}]}`. Tanpa `after_id` → 50 pesan
  terakhir. Memanggilnya menandai balasan terbaca (karena itu Beranda TIDAK memanggilnya untuk badge).
- `POST chat {text}` (1..2000) → `{success, message}`; `POST chat/cs` → minta CS manusia → `{success, conversation}`.
- `mode`: `ai` (header "Dijawab MyAssistant — asisten otomatis" + tombol "Bicara dengan CS"), `waiting` ("Menunggu CS…"),
  `agent` ("Terhubung dengan CS <nama>").
- Polling tiap `poll_seconds` (default 4) hanya saat layar STARTED (`repeatOnLifecycle`); berhenti di latar belakang.
  Pesan digabung per id; pesan terkirim ditampilkan optimistis (mengirim / gagal + coba lagi / hapus).
  Indikator "MyAssistant sedang mengetik…" bila pesan terakhir dari pelanggan, mode `ai`, maks 60 detik.
- Fitur mati (`enabled:false`, 403, atau 404 server lama) → pesan di layar + tombol Hubungi Kami. Entri di Beranda
  (kartu "Chat CS") & Hubungi Kami (tombol "Chat dengan CS") hanya tampil bila `app-config.features.chat` = true.
- Notifikasi `chat_reply` (target `screen:"chat"`) → kanal "Chat CS" (prioritas tinggi) → buka layar chat. Selama layar
  chat terbuka (`ChatPresence.visible`) `NotificationPoller` tidak memunculkan notifikasi chat.

## 1.3.0 (versionCode 4) — server billing 1.0.56

Semua fitur baru tersembunyi / menampilkan pesan ramah bila server lama (404/403), saklar mati, atau kunci tidak dikirim.

- **Kualitas Koneksi** — `ui/quality/` (rute `kualitas`): `GET kualitas` → status online/offline + sejak, gauge skor + label,
  putus-sambung & uptime 7 hari, grafik batang pemakaian 7 hari (Canvas, GB), tips, banner gangguan → layar Gangguan.
  Kartu Beranda bila `app-config.features.quality`.
- **Paket Prabayar** — `ui/prepaid/` (rute `prabayar`): `GET prabayar` (masa aktif + hitung mundur, saldo, daftar paket),
  `POST prabayar/beli {product_id}` dengan dialog konfirmasi; 422 → "Saldo kurang Rp X" + tombol Isi Saldo (layar Saldo).
  Kartu Beranda bila `features.prepaid`.
- **Perangkat** — `GET device` opsional `hosts[]` (Perangkat Tersambung: nama/IP/MAC, ikon WiFi/LAN, aktif) dan
  `optical` (Sinyal Fiber: RX dBm + normal/lemah/kritis). Diterima di akar respons atau di dalam `device`.
- **Teknisi di tiket** — `technician` di detail tiket → kartu nama, status (Ditugaskan/Menuju lokasi/Tiba/Dikerjakan/Selesai),
  "±N menit" saat menuju lokasi, tombol Telepon/WhatsApp; auto-refresh tiap menit saat `assigned`/`on_the_way`.
- **Notifikasi** — `quality_alert` → layar kualitas (kanal "Kualitas Koneksi"); `prepaid_*` → layar prabayar (kanal Tagihan);
  `ticket_tech_otw|ticket_tech_arrived` → detail tiket (kanal baru "Kedatangan Teknisi", prioritas tinggi).
  `NotifTarget` mengenal screen `quality` & `prepaid`.

Rincian API: `billing/docs/api-aplikasi-pelanggan.md` §17–§20.

## 1.4.0 (versionCode 5) — server billing 1.0.58

Semua fitur baru tersembunyi bila server lama (404/403), saklar app-config mati, atau kunci tidak dikirim.

- **Kuota (FUP) & Night Boost** — `ui/fup/` (rute `kuota`): `GET fup` → bar pemakaian (kuota + tambahan), status kecepatan
  normal/diturunkan, kartu Night Boost (jam, kecepatan, tidak dihitung kuota, badge Aktif), daftar kuota tambahan;
  `POST fup/topup {topup_id}` dari saldo dengan konfirmasi; 422 → "Saldo kurang Rp X" + Isi Saldo. Kartu Beranda + menu
  Akun › Layanan bila `features.fup`.
- **Poin Loyalitas** — `ui/loyalty/` (rute `poin`): `GET poin` → saldo poin, peringatan kedaluwarsa, hadiah (Tukar nonaktif bila
  poin kurang), cara mendapat poin, riwayat; `POST poin/tukar {reward_id}`. Kartu Beranda + menu Akun bila `features.loyalty`.
- **Transfer bank kode unik** — `ui/billing/BankTransferCard.kt` di detail tagihan belum lunas bila `features.bank_transfer`:
  `GET invoices/{id}/transfer` (cadangan `tagihan/{id}/transfer`), nominal persis (3 digit kode unik disorot), Salin nominal &
  nomor rekening, berlaku sampai, catatan, tombol cek status.
- **Notifikasi** — `fup_*` → layar kuota (kanal Tagihan), `poin_*` → layar poin, `payment_matched` → detail tagihan.
  `NotifTarget` mengenal screen `fup` & `poin`.

Rincian API: `billing/docs/api-aplikasi-pelanggan.md` §21–§23.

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

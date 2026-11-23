# Integrasi MyAsistant (API mesin-ke-mesin)

Gerbang tipis agar **MyAsistant** (bot CS WhatsApp, Go) bisa membaca data billing
**atas nama pelanggan yang sedang bertanya**. Tidak ada endpoint bisnis baru:
endpoint ini membungkus katalog alat AI yang sudah ada
(`App\Services\AiAssistantTools`) dengan daftar izin ketat, ditambah pencarian
dan verifikasi pelanggan berdasarkan nomor WhatsApp.

**Aturan utama: yang bertanya harus pelanggan.** Setiap pemanggilan alat wajib
menyertakan nomor WhatsApp pengirim (`X-Pengirim`), dan alat hanya bisa membaca
data pelanggan milik nomor itu. Nomor dianggap milik pelanggan bila:

1. **terdaftar** di kolom WhatsApp atau No. HP data pelanggan (perusahaan A atau B)
   → **langsung dikenali, tanpa menanyakan ID pelanggan**, atau
2. **tidak terdaftar** tetapi sudah lolos verifikasi dengan **salah satu**: ID
   pelanggan **atau** nomor HP yang terdaftar (default; mode ketat ID + 4 digit
   bisa dipilih di Pengaturan). Berlaku **1 jam** (default; bisa dinaikkan di
   Pengaturan). Pengenalan lewat **nomor terdaftar** (poin 1) tidak pernah
   kedaluwarsa — hanya verifikasi (poin 2) yang punya masa berlaku.

| Komponen | Lokasi |
|---|---|
| Rute | `routes/api.php` → grup `integrasi` (URL `/api/integrasi/*`) |
| Middleware autentikasi + konteks + log | `app/Http/Middleware/EnsureServiceKey.php` (alias `service.key`) |
| Rate limit | `throttle:integrasi` di `AppServiceProvider` |
| Daftar izin alat & pembatasan pengirim | `App\Services\IntegrasiGateway` (`ALLOWED_TOOLS`, `executeFor`) |
| Controller | `app/Http/Controllers/Api/IntegrasiController.php` |
| Kunci | setting terenkripsi `integrasi_service_key` (`Setting::getSecret/setSecret`) |
| Halaman pengaturan | **Pengaturan › Integrasi › MyAsistant** (`integrasi-myasistant.index`, `IntegrasiSettingController`) |
| Konfigurasi | tabel `settings` grup `integrasi` (diubah dari halaman di atas); default awal dari `config/services.php` → `integrasi` (`INTEGRASI_RATE_LIMIT`, `INTEGRASI_VERIFIKASI_JAM`) |
| Tes | `tests/Feature/Integrasi/IntegrasiApiTest.php` |

## Header

| Header | Nilai | Keterangan |
|---|---|---|
| `X-Service-Key` | kunci layanan | Wajib di semua endpoint. Salah/kosong → **401**. |
| `X-Pengirim` | nomor WA pengirim pesan | Wajib untuk `tools/execute`. Format bebas: `08…`, `628…`, `+62 …`, atau JID WhatsApp `628…@s.whatsapp.net` / `628…:12@s.whatsapp.net`. JID `@lid` bukan nomor telepon — kirim nomor aslinya (`senderPn`). |
| `X-Company` | `a` (default) atau `b` | Opsional. Nilai lain → **422**. `tools/execute` **mengabaikannya**: perusahaan selalu diambil dari pelanggan pengirim. |
| `X-Peran` | `supervisor` | Opsional. Memilih **peran supervisor**: alat jaringan baca-saja, bukan alat pelanggan. Tanpa header ini, semua perilaku persis seperti sebelumnya. Lihat **Peran supervisor** di bawah. |
| `X-Peran` | `owner` | Opsional. Memilih **peran owner**: ringkasan bisnis, tunggakan, kondisi jaringan & analitik semua perusahaan, baca-saja. Lihat **Peran owner** di bawah. |
| `X-Peran` | `teknisi`, `helpdesk`, `sales`, `admin` | Opsional. Memilih **peran petugas internal**: alat tentang satu pelanggan yang disebut, plus tiket milik nomor pengirim. Masing-masing punya saklar sendiri dan daftar alat sendiri. Nilai yang tidak dikenal diperlakukan sebagai permintaan pelanggan. |
| `Accept` | `application/json` | |
| `Content-Type` | `application/json` | untuk POST/DELETE |

> **Penting untuk kode bot:** `X-Pengirim` harus diisi oleh **kode** MyAsistant
> dari nomor pengirim pesan WhatsApp yang masuk — **jangan pernah** dari jawaban
> model AI. Begitu juga body `pelanggan/cari` dan `pelanggan/verifikasi`. Model
> hanya mengendalikan `name` dan `arguments` di `tools/execute`, dan argumen itu
> selalu dibatasi ke pelanggan milik `X-Pengirim`.

## Alur yang disarankan di bot

```
pesan masuk dari nomor N
  └─ POST pelanggan/cari {"whatsapp": N}
       ├─ count > 0  → pelanggan terdaftar/terverifikasi: LANGSUNG layani, JANGAN
       │               minta ID. Panggil tools/execute dengan X-Pengirim: N;
       │               get_customer tanpa argumen otomatis memakai data pengirim
       └─ count = 0  → minta SALAH SATU: "ID pelanggan" ATAU "nomor HP yang
                       terdaftar", lalu POST pelanggan/verifikasi
                         ├─ 200 → lanjut seperti di atas
                         ├─ 422 tidak_cocok → minta ulang (lihat sisa_percobaan)
                         └─ 429 terkunci → minta coba lagi nanti / hubungi admin
                       Calon pelanggan (bukan pelanggan, ingin pasang) TIDAK
                       perlu verifikasi: link_pendaftaran / status_pendaftaran
                       langsung jalan dengan X-Pengirim: N (bila fitur
                       Pendaftaran Online terpasang)
```

## Membuat / merotasi kunci

```bash
# Docker (sesuai aturan deploy): jalankan sebagai www-data
docker compose exec -u www-data app php artisan integrasi:service-key           # status; buat bila belum ada
docker compose exec -u www-data app php artisan integrasi:service-key --rotate  # kunci baru, kunci lama langsung mati
```

Atau dari **Pengaturan › Integrasi › MyAsistant → Buat/Rotasi Kunci**
(Developer/Administrator). Kunci baru hanya ditampilkan **sekali**; kunci lama
tidak pernah ditampilkan.

## Halaman Pengaturan › Integrasi › MyAsistant

| Bagian | Isi |
|---|---|
| Kunci Layanan | status, terakhir dirotasi, tombol Buat/Rotasi (Developer/Administrator) |
| Alat yang Diizinkan | daftar `IntegrasiGateway::ALLOWED_TOOLS` apa adanya (hanya tampilan) |
| Konfigurasi | **Integrasi aktif** (mati → semua permintaan 503 tanpa rotasi kunci), batas permintaan bot/menit (default 300), syarat verifikasi nomor tidak terdaftar (*salah satu: ID atau nomor HP* — default, atau *ketat: ID + 4 digit*), lama verifikasi berlaku (jam, default 24), maks. salah per nomor / 30 menit (5) dan per ID / 60 menit (10) |
| Peran | saklar per peran — supervisor, **supervisor boleh membuat tiket gangguan**, teknisi, helpdesk, sales, admin kantor, **owner** — dan saklar pemutusan sesi PPPoE. Semuanya mati secara bawaan; peran yang mati dijawab 403 seolah fiturnya tidak ada |
| Nomor terverifikasi | nomor yang lolos verifikasi (lewat ID atau nomor HP) + tombol **Cabut** |
| Aktivitas terakhir | 25 panggilan/perubahan terakhir dari Log Sistem |

Akses: permission `integrasi-myasistant.index` (Lihat) dan
`integrasi-myasistant.index.edit` (Edit: simpan konfigurasi & cabut verifikasi),
diatur di Manajemen Role. Migration hanya memberikannya ke Developer; Administrator
selalu punya akses penuh. Setiap perubahan konfigurasi tercatat di Log Sistem.

Contoh di bawah memakai:

```bash
BASE=https://billing.contoh.id
KEY=msk_xxxxxxxx...   # dari perintah di atas
```

## Endpoint

### `GET /api/integrasi/ping`

```bash
curl -s "$BASE/api/integrasi/ping" -H "X-Service-Key: $KEY" -H "Accept: application/json"
```
```json
{"ok":true,"app":"MyPandawa","version":"1.0.3.1"}
```

### `POST /api/integrasi/pelanggan/cari`

Body: `{"whatsapp": "<nomor pengirim>"}`. Mengembalikan pelanggan milik nomor itu
dari perusahaan A **dan** B: yang nomor WhatsApp/No. HP-nya terdaftar (`verifikasi:
"nomor_terdaftar"`) dan yang sudah lolos verifikasi lewat ID pelanggan
(`verifikasi: "id_pelanggan"`) atau lewat nomor HP terdaftar (`verifikasi:
"nomor_hp"`). Nomor dinormalkan dengan `Customer::normalizePhoneNumber()` dan
dicocokkan dengan format tersimpan `08…` maupun `628…`.

`berlaku_sampai` / `berlaku_sampai_iso` (dua kolom kembar di tingkat ATAS respons)
= kapan verifikasi pengirim habis, supaya bot bisa mengingatkan pelanggan sebelum
sesi putus:

| Dikenali lewat | `berlaku_sampai` / `berlaku_sampai_iso` |
|---|---|
| `nomor_terdaftar` | `null` — nomor terdaftar **tidak pernah** kedaluwarsa |
| `id_pelanggan` / `nomor_hp` | waktu habis verifikasi yang tersimpan (bukan hitungan baru: sesi yang sudah jalan 40 menit menyisakan 20 menit, bukan 1 jam) |

Punya beberapa verifikasi dengan waktu habis berbeda → yang dilaporkan adalah yang
**paling cepat** habis. `berlaku_sampai` memakai format manusia `Y-m-d H:i:s` (zona
waktu aplikasi, sama dengan `pelanggan/verifikasi`), `berlaku_sampai_iso` memakai
RFC3339 **lengkap dengan offset zona waktu** sehingga klien bahasa lain tidak salah
baca. Entri verifikasi lama yang belum menyimpan waktu habis dilaporkan `null`
(tidak diketahui) dan tetap berfungsi.

```bash
curl -s -X POST "$BASE/api/integrasi/pelanggan/cari" \
  -H "X-Service-Key: $KEY" -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"whatsapp":"081234567890"}'
```
```json
{
  "ok": true,
  "whatsapp": "6281234567890",
  "count": 2,
  "terverifikasi": true,
  "berlaku_sampai": null,
  "berlaku_sampai_iso": null,
  "pelanggan": [
    {"company":"a","id":512,"customer_id":"8655211565","name":"Budi","whatsapp":"081234567890","status":"active","service_status":"active","package":"Home 20 Mbps","address":"Jl. Melati No. 5, ...","verifikasi":"nomor_terdaftar"},
    {"company":"b","id":77,"customer_id":"9912000123","name":"Budi (Kantor)","whatsapp":"6281234567890","status":"active","service_status":"isolir","package":"Bisnis 50 Mbps","address":"Ruko Sentosa Blok A2","verifikasi":"nomor_terdaftar"}
  ],
  "message": null
}
```

Contoh pengirim yang lolos verifikasi (bukan nomor terdaftar):

```json
{"ok":true,"whatsapp":"6281277770000","count":1,"terverifikasi":true,
 "berlaku_sampai":"2026-10-23 16:05:00","berlaku_sampai_iso":"2026-10-23T16:05:00+07:00",
 "pelanggan":[{"company":"a","customer_id":"8655211565","name":"Budi","…":"…","verifikasi":"id_pelanggan"}],
 "message":null}
```

Tidak ada yang cocok → `200`, `count: 0`, `terverifikasi: false`, kedua kolom
`berlaku_sampai*` `null`, dan pesan.
Kolom dipilih eksplisit; **tidak pernah** memuat `portal_password`,
`portal_password_plain`, data KTP, atau foto. `address` dipotong 80 karakter.

### `POST /api/integrasi/pelanggan/verifikasi`

Hanya untuk pengirim yang nomornya **tidak terdaftar** (mis. anggota keluarga,
nomor baru). Nomor yang terdaftar **tidak pernah** perlu verifikasi.

Body: `whatsapp` (nomor pengirim) + **salah satu saja**:

| Kolom | Isi |
|---|---|
| `customer_id` | ID pelanggan |
| `nomor` | nomor HP/WhatsApp yang terdaftar di data pelanggan (format bebas). Bila nomor itu milik beberapa layanan, semuanya diberikan. |

Mode **ketat** (bisa dipilih di Pengaturan): wajib `customer_id` + `kode`
(4 digit terakhir nomor terdaftar); `nomor` tidak dipakai. `kode` dicocokkan ke
kolom **`whatsapp` maupun `phone`** — pencarian lewat nomor menerima keduanya,
jadi verifikasi menerima keduanya juga; kalau tidak, pelanggan yang nomornya
hanya terisi di `phone` tidak akan pernah bisa lolos mode ketat.

Bila keduanya diisi, `customer_id` dicoba lebih dulu; `nomor` hanya dipakai bila
ID tidak cocok. Percobaan salah dibatasi dua lapis: maks. **5 salah per nomor
pengirim / 30 menit** dan **10 salah per ID atau nomor yang dicoba / 60 menit**
(keduanya bisa diubah di Pengaturan). `sisa_percobaan` pada respons 422 adalah
sisa jatah **nomor pengirim**; verifikasi yang berhasil mengosongkan hitungan itu.

```bash
# dengan ID pelanggan
curl -s -X POST "$BASE/api/integrasi/pelanggan/verifikasi" \
  -H "X-Service-Key: $KEY" -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"whatsapp":"081277770000","customer_id":"8655211565"}'

# ATAU dengan nomor HP yang terdaftar
curl -s -X POST "$BASE/api/integrasi/pelanggan/verifikasi" \
  -H "X-Service-Key: $KEY" -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"whatsapp":"081277770000","nomor":"081234567890"}'
```
```json
{"ok":true,"whatsapp":"6281277770000","count":1,"pelanggan":[{"company":"a","customer_id":"8655211565","name":"Budi","…":"…","verifikasi":"id_pelanggan"}],"berlaku_sampai":"2026-10-23 11:15:00","berlaku_sampai_iso":"2026-10-23T11:15:00+07:00","message":"Verifikasi berhasil."}
```

`pelanggan[].verifikasi` = `id_pelanggan` atau `nomor_hp` (lewat verifikasi),
`nomor_terdaftar` (di `pelanggan/cari`, nomor pengirim sendiri terdaftar).

| HTTP | `kode` | Arti |
|---|---|---|
| 200 | — | Berhasil; nomor pengirim boleh mengakses pelanggan itu sampai `berlaku_sampai` (default **1 jam**, bisa diubah di Pengaturan). `berlaku_sampai_iso` = waktu yang sama dalam RFC3339 beserta offset zona waktu. |
| 422 | — | Tidak mengisi ID maupun nomor (mode ketat: ID + kode), atau `customer_id` lebih dari 50 karakter. |
| 422 | `tidak_cocok` | ID/nomor tidak terdaftar (mode ketat: ID atau kode salah). Pesan sengaja sama untuk semua sebab. Ada `sisa_percobaan`. |
| 429 | `terkunci` | 5× salah per nomor pengirim dalam 30 menit, atau 10× salah per ID/nomor yang dicoba dalam 60 menit (angka bisa diubah di Pengaturan). Yang benar pun ditolak sampai kunci lepas. |

### `DELETE /api/integrasi/pelanggan/verifikasi`

Body `{"whatsapp": "<nomor>"}`. Mencabut semua verifikasi untuk nomor itu — lewat
ID pelanggan maupun lewat nomor HP (mis. pelanggan bilang "keluar"/"bukan saya").
Nomor yang memang
terdaftar tidak terpengaruh. Admin juga bisa mencabutnya dari halaman Pengaturan.

### `GET /api/integrasi/areas`

Daftar area untuk fitur **Maintenance Area** di MyAsistant: zona, ODP, dan
OLT yang aktif dari perusahaan A dan B, dengan jumlah pelanggan per area.
Tidak ada data pelanggan di sini. Nama yang dikirim sama persis dengan field
`zone`, `odp`, dan `olt` pada `pelanggan/cari`, sehingga bot bisa mencocokkan
pelanggan yang mengeluh dengan area yang sedang diperbaiki secara persis.

```json
{
  "ok": true,
  "count": 3,
  "areas": [
    {"kind": "zona", "id": 1, "name": "Cibinong",  "company": "a", "zone": null,       "customers": 120},
    {"kind": "odp",  "id": 7, "name": "ODP-CBN-07", "company": "a", "zone": "Cibinong", "customers": 8},
    {"kind": "olt",  "id": 2, "name": "OLT-Cibinong-1", "company": "a", "zone": "Cibinong", "customers": 64}
  ]
}
```

### `GET /api/integrasi/tools`

Definisi alat yang diizinkan, format sama dengan `AiAssistantTools::definitions()`
(OpenAI function calling) — bisa langsung dipakai sebagai `tools` saat memanggil
model. Deskripsi & parameter `get_customer` disesuaikan untuk pelanggan (lihat tabel).

Alat yang diizinkan (hanya ini):

| Alat | Perilaku lewat integrasi |
|---|---|
| `get_customer` | Detail pelanggan + 5 invoice terakhir, **otomatis dari nomor pengirim** — panggil tanpa argumen. Pengirim dengan beberapa layanan → semua dikembalikan (`result.jumlah_layanan`, `result.layanan[]`, maks. 5). `customer_id` opsional untuk memilih satu layanan dan harus milik pengirim. Definisinya di `/tools` sengaja ditulis ulang (tanpa parameter wajib, "JANGAN minta ID pelanggan") agar model tidak menanyakan ID. |
| `list_packages` | Daftar paket (nama, harga, kecepatan). |
| `tagihan_saya` | **Tunggakan**: `total_tunggakan` (+ `_text` "Rp …"), jumlah belum lunas & lewat jatuh tempo, dan daftar invoice `unpaid/overdue/partial` (terlama dulu, maks. 24: nomor, periode, jatuh tempo, total, dibayar, sisa, `link_pembayaran`, `link_invoice`). |
| `tiket_saya` | **Tiket gangguan/keluhan** pelanggan (model `Ticket`), terbaru dulu, maks. 10: `jumlah_terbuka`, `jumlah_selesai`, dan `tiket[]` (`nomor_tiket`, `judul`, `jenis`, `prioritas`, `status` + `status_text`, `dibuat`, `selesai`, `perkembangan_terakhir`). `jenis` = nama kategori keluhan; tiket tanpa kategori (pemasangan, survei) memakai jenis tiketnya — "Gangguan", "Pemasangan baru", "Survei lokasi". |
| `status_koneksi_saya` | **Status koneksi sekarang**: sesi PPPoE di server RADIUS (`radius`) + perangkat ONU di OLT (`onu`), plus `layanan` (status & isolir) dan satu kalimat `ringkasan`. Tiap sisi punya `status` (`online`/`offline`/`tidak_diketahui`), `bisa_dicek` dan `alasan`. Lihat **"Belum bisa dicek" bukan "offline"** di bawah. |
| `riwayat_pembayaran` | Invoice yang **sudah lunas**, terbaru dulu: periode, total, `tanggal_bayar`, `metode_bayar`, `link_invoice` (bisa diunduh sebagai kuitansi). `limit` opsional (default 6, maks 24). |
| `link_pembayaran` | Link bayar online untuk invoice belum lunas **terlama**, atau `invoice_number` tertentu milik pelanggan. Juga `tagihan_lain_belum_lunas`. Invoice lunas / milik orang lain → `ok:false` dengan `result.error`. |
| `putus_sesi_saya` | **Satu-satunya alat tulis.** Putus sesi PPPoE aktif pelanggan lewat API NAS/MikroTik (`RadiusService::disconnectUser`, sama dengan tombol *Reconnect* di detail pelanggan) supaya modem tersambung ulang. Untuk kasus "sistem bilang normal tapi pelanggan tetap tidak bisa". Wajib `konfirmasi: true` (tanpa itu → `perlu_konfirmasi: true`, tidak dijalankan); jeda 10 menit per pelanggan (`SESSION_RESTART_COOLDOWN_MINUTES`); pengirim dengan beberapa layanan wajib menyebut `customer_id`. Hasil: `ok`, `sesi_diputus` (0 = tidak ada sesi aktif/NAS tak terjangkau), `pesan`, `langkah_pelanggan`. Saklar **Izinkan bot memutus sesi PPPoE** di Pengaturan (default nyala); mati → hilang dari `/tools` dan 403. |

`tagihan_saya`, `tiket_saya`, `status_koneksi_saya`, `putus_sesi_saya`, `riwayat_pembayaran`, dan
`link_pembayaran` adalah
alat milik gerbang ini (`IntegrasiGateway`), bukan dari `AiAssistantTools`. Semuanya
otomatis memakai pelanggan pengirim (tanpa ID), menerima `customer_id` opsional untuk
memilih satu layanan (nama pelanggan persis juga diterima), dan bila pengirim punya
beberapa layanan mengembalikan `result.jumlah_layanan` + `result.layanan[]`.

**Link pembayaran** = `/inv/{token}/pay` (`Invoice::payUrl()`), halaman publik yang
sama dengan link di notifikasi WhatsApp tagihan: membuat/memakai ulang checkout
DOKU (QRIS, VA, e-wallet) dan memperbarui link yang kedaluwarsa; invoice otomatis
lunas lewat webhook DOKU. `link_invoice` = `/inv/{token}` (lihat/unduh invoice).
Token publik dibuat saat pertama kali diminta, hanya untuk invoice milik pengirim.

#### Alat fitur opsional: pendaftaran online & kontrak digital

Tiga alat berikut **hanya muncul** di `/tools` (dan hanya bisa dieksekusi)
selama fiturnya terpasang. Tanpa fiturnya, namanya tidak dikenal: tidak ada di
katalog dan eksekusinya 403 seperti alat di luar daftar izin. Daftar yang
sedang berlaku: `IntegrasiGateway::customerToolNames()` (juga yang ditampilkan
halaman Pengaturan).

| Alat | Syarat aktif | Siapa | Perilaku |
|---|---|---|---|
| `link_pendaftaran` | `App\Services\Signup\SignupService` + rute `signup.form` ada | **siapa saja**, termasuk nomor yang belum pelanggan | `link_pendaftaran` (= `route('signup.form')`, `/daftar`), `jumlah_paket`, `paket[]` (`nama`, `kecepatan`, `harga`, `harga_teks`, `siklus`) — paket aktif, tidak tersembunyi, bukan paket mitra, dari perusahaan A (pendaftaran publik dipin ke A). Tanpa argumen. |
| `status_pendaftaran` | sama | **siapa saja**, tapi hanya pendaftaran atas **nomor `X-Pengirim`** | Pendaftaran (`installation_requests`) **terakhir** yang `whatsapp`-nya cocok dengan nomor pengirim (bentuk 08…/62…/+62…, juga yang diketik dengan spasi/tanda hubung). Hasil: `ditemukan`, `nama`, `paket`, `tanggal_daftar`, `tahap` (dari `SignupService::currentStage()`), `timeline[]` (`tahap`, `selesai`, `waktu` dari `SignupService::timeline()`), `link_lacak` (`SignupService::trackUrl()`). **Tidak** mengirim alamat, NIK, email, foto, atau catatan. `arguments` diabaikan seluruhnya — tidak ada cara menyebut nomor lain. Tidak ditemukan → `ditemukan:false` + `link_pendaftaran`. |
| `kontrak_saya` | `App\Support\Features\Contract::enabled()` true | pelanggan terverifikasi (aturan sama dengan alat pelanggan lain; `customer_id` opsional, harus milik pengirim) | `ada_kontrak`, `nomor`, `status` (`draft`/`sent`/`signed`/`void`), `status_label`, `tanggal_tanda_tangan`, dan **salah satu**: `link_tanda_tangan` (status `draft`/`sent` — isi kontrak sudah dibekukan saat dibuat dan draf tetap bisa ditandatangani) atau `link_pdf` (hanya `signed`); `void` tidak diberi link. Belum ada kontrak → `ada_kontrak:false`. |

`link_pendaftaran` dan `status_pendaftaran` adalah **satu-satunya** alat yang
melewati syarat "pengirim harus pelanggan" di jalur tanpa `X-Peran`; jawabannya
`company:null`, `customer_id:null`. Alat pelanggan lain untuk nomor yang sama
tetap 403 `belum_terverifikasi`. Untuk peran petugas/supervisor/owner keduanya
tidak tersedia (403).

Tidak ada alat jangkauan publik terpisah: `cek_coverage` tetap khusus petugas
(datanya memuat ODP dan redaman pelanggan sekitar). Calon pelanggan diarahkan ke
formulir `/daftar`, yang memeriksa jangkauannya sendiri lewat
`SignupService::publicCoverage()`.

Alat yang membaca data **seluruh perusahaan** — `search_customers`,
`search_invoices`, `unpaid_aging`, `outstanding_summary`, `mikrotik_status`,
`stats_tickets` — **tidak diizinkan** karena yang bertanya adalah pelanggan.
`stats_tickets` tetap terlarang meskipun sekarang ada `tiket_saya`: isinya
statistik tiket seluruh perusahaan, bukan tiket milik pengirim.
Begitu juga `run_sql`, `list_tables`, `describe_table`, `read_code_file`,
`list_code_files`, `search_code`, `olt_send_cli`, `olt_register_ont`, dll. Semuanya
ditolak **403**.

### Peran supervisor (`X-Peran: supervisor`)

Supervisor adalah **staf**, bukan pelanggan. MyAsistant mengenali nomor
supervisornya sendiri (dari pengaturannya), lalu memanggil gerbang ini dengan
`X-Peran: supervisor` supaya supervisor bisa menanyakan kondisi jaringan dari
WhatsApp tanpa membuka dashboard.

Tiga pagar, semuanya harus lolos:

1. **Saklar Pengaturan.** Pengaturan › Integrasi › MyAsistant → *Izinkan peran
   supervisor*. Default **mati**; selama mati, peran ini dijawab **403** seolah
   fiturnya tidak ada.
2. **Daftar alat yang sempit** (`IntegrasiGateway::SUPERVISOR_TOOLS`), semuanya
   baca-saja kecuali satu:

   | Alat | Isi |
   |---|---|
   | `mikrotik_status` | perangkat MikroTik: nama, host, aktif, terakhir terhubung |
   | `list_olts` | perangkat OLT: nama, merek, host, status |
   | `stats_tickets` | jumlah tiket per status dan per jenis |
   | `buat_tiket` | **MENULIS**: membuat satu tiket gangguan. Saklar sendiri, mati bawaan — lihat *Membuat tiket* di bawah |

   Yang **sengaja tidak** termasuk, dan jangan ditambahkan tanpa memikirkan
   ulang seluruh peran ini: alat yang mengubah perangkat (`olt_send_cli`,
   `olt_register_ont`) — chat WhatsApp bukan tempat memprovisioning ONU;
   keuangan perusahaan (`outstanding_summary`, `unpaid_aging`) — ponsel
   supervisor bukan tempat piutang perusahaan beredar; dan data pelanggan lain
   (`search_customers`).
3. **`X-Pengirim` tetap wajib.** Bukan untuk otorisasi — kunci layanan yang
   mengotorisasi — tetapi supaya tercatat siapa yang bertanya.

Perbedaan lain dari jalur pelanggan:

- **Tidak ada pencocokan pelanggan.** Pengirim tidak perlu terdaftar, tidak
  perlu verifikasi, dan tidak ada `customer_id` di jawaban.
- **Dijalankan di kedua perusahaan** lalu digabung:
  `result.per_perusahaan.a` dan `.b`. "Kondisi jaringan" bagi supervisor berarti
  seluruh jaringan; satu perusahaan saja adalah jawaban yang terdengar lengkap
  padahal separuh. Kalau satu koneksi gagal, bagian itu berisi `error` dan yang
  lain tetap utuh.
- **Argumen diabaikan pada alat baca.** Ketiga alat baca tidak menerima
  argumen, jadi apa pun yang dikirim model tidak diteruskan. `buat_tiket`
  adalah satu-satunya yang memakai argumen.
- `GET /api/integrasi/tools` dengan header yang sama mengembalikan katalog
  peran ini saja (kosong bila saklarnya mati).

```http
POST /api/integrasi/tools/execute
X-Service-Key: msk_…
X-Pengirim: 628129999xxxx
X-Peran: supervisor

{"name":"mikrotik_status"}
```

```json
{"ok":true,"name":"mikrotik_status","company":null,"customer_id":null,
 "result":{"per_perusahaan":{"a":{"devices":[…]},"b":{"devices":[…]}}}}
```

#### Membuat tiket (`buat_tiket`)

Satu-satunya alat peran ini yang **menulis** ke billing. Ia ada karena arahan
supervisor yang paling sering muncul saat bot menyerah bukan "balas
pelanggannya", tapi "jadwalkan kunjungan" — dan tanpa alat ini itu berarti
membuka dashboard untuk satu tiket.

**Saklarnya terpisah** dari saklar peran supervisor, dan keduanya harus hidup:
Pengaturan › Integrasi › MyAsistant → *Izinkan supervisor MEMBUAT tiket
gangguan lewat chat* (`integrasi_tiket_supervisor`, default **mati**). Selama
mati, alatnya tidak muncul di katalog `GET /api/integrasi/tools` dan
pemanggilannya dijawab 403 seperti alat yang tidak diizinkan. Saklar terpisah
karena yang membedakannya dari alat lain bukan asal datanya tapi akibatnya:
yang lain membaca, yang ini menambah baris.

| Argumen | Wajib | Isi |
|---|---|---|
| `pelanggan` | ya | ID pelanggan atau nomor HP/WA terdaftar |
| `judul` | ya | ringkas, dipotong di 200 karakter |
| `keterangan` | tidak | rincian dan rencana kunjungan |
| `prioritas` | tidak | `low`/`medium`/`high`/`critical`, bawaan `medium` |

Yang dilakukan dan yang sengaja tidak:

- Tiket dibuat `type=gangguan`, `status=open`, **tanpa penugasan teknisi**.
  Menugaskan orang adalah keputusan yang pantas dibuat di dashboard, tempat
  beban kerja setiap teknisi terlihat.
- **Tidak ada kolom jadwal kunjungan** di tabel tiket, jadi rencana kunjungan
  ditulis di `description`, bukan dibuang diam-diam.
- `created_by` diisi dari baris petugas di balik `X-Pengirim` **pada koneksi
  perusahaan pelanggan itu**, dan jejaknya ikut ditulis di deskripsi. Id baris
  tidak dibawa antar perusahaan: id yang sama di database lain bisa milik
  orang yang berbeda.
- Pelanggan dicari dengan pencocokan yang sama dengan alat lain. **Tidak
  ketemu → tidak dibuat.** Cocok ke lebih dari satu pelanggan → jawabannya
  `pilih_salah_satu` dengan daftar kandidat dan tiket **belum** dibuat; bot
  lalu menanyakan yang mana. Tiket yang menempel ke pelanggan salah mengirim
  teknisi ke rumah orang lain.

```http
POST /api/integrasi/tools/execute
X-Service-Key: msk_…
X-Pengirim: 628129999xxxx
X-Peran: supervisor

{"name":"buat_tiket","arguments":{"pelanggan":"PLG-007","judul":"Internet putus sejak pagi",
 "keterangan":"Jadwalkan kunjungan besok pagi."}}
```

```json
{"ok":true,"name":"buat_tiket","company":null,"customer_id":null,
 "result":{"ok":true,"tiket":"TKT-00412","status":"open","prioritas":"medium",
           "pelanggan":{"customer_id":"PLG-007","nama":"Budi Santoso"},
           "catatan":"Tiket dibuat dengan status open dan BELUM ditugaskan ke teknisi. …"}}
```

Tesnya: `tests/Feature/Integrasi/IntegrasiSupervisorTest.php`.

### Peran owner (`X-Peran: owner`)

Owner adalah **pemilik usaha**, bukan pelanggan dan bukan staf lapangan.
MyAsistant mengenali nomor owner-nya sendiri (didaftarkan di dashboard
MyAsistant, sama seperti supervisor), lalu memanggil gerbang ini dengan
`X-Peran: owner` supaya owner bisa menanyakan pendapatan, tunggakan, kondisi
jaringan, dan analitik dari WhatsApp. Ringkasan harian otomatis untuk owner
juga memakai alat yang sama (`ringkasan_bisnis` periode `kemarin` +
`analitik_bisnis`).

Pagarnya sama dengan supervisor:

1. **Saklar Pengaturan.** Pengaturan › Integrasi › MyAsistant → *Izinkan peran
   owner* (`integrasi_owner`, default **mati**). Selama mati, `tools/execute`
   dijawab **403** `Peran owner belum diaktifkan di Pengaturan › Integrasi.`
   dan `GET tools` mengembalikan `[]`.
2. **Daftar alat sempit dan BACA-SAJA** (`IntegrasiGateway::OWNER_TOOLS`) —
   tidak ada satu pun alat tulis (ujinya memeriksa irisan dengan
   `WRITE_TOOLS`). Alat lain, termasuk alat supervisor, dijawab **403**
   `Alat '<nama>' tidak diizinkan untuk peran owner.` Sebaliknya, alat owner
   tidak pernah terbuka untuk pelanggan, supervisor, atau peran petugas.
3. **`X-Pengirim` tetap wajib** untuk jejak siapa yang bertanya.

Semua alat owner membaca **setiap perusahaan** lalu menjumlahkannya:
`result.per_perusahaan.a` / `.b` (masing-masing memuat `perusahaan` = nama
perusahaan dari Pengaturan) dan `result.total` (penjumlahan angka yang bisa
dijumlah; persentase/skor/daftar tidak). Perusahaan yang gagal dibaca berisi
`error` dan tidak ikut total (`total.tidak_terbaca: ["B"]`). Pada mode satu
perusahaan (`APP_SINGLE_COMPANY`) hanya `a` yang dibaca. Semua nominal adalah
angka Rupiah mentah (float); format Rupiah dilakukan bot.

| Alat | Argumen | Isi |
|---|---|---|
| `ringkasan_bisnis` | `periode` opsional: `hari_ini` (default), `kemarin`, `minggu_ini` (mulai Senin), `bulan_ini`, `bulan_lalu`. Nilai lain → `hari_ini` | pembayaran masuk, tagihan terbit, pelanggan baru/berhenti, tiket baru dalam periode; plus posisi saat ini: tunggakan, piutang, pelanggan aktif/isolir, tiket terbuka |
| `tunggakan_teratas` | `limit` opsional 1–20 (default 10; di atas 20 → 20) | pelanggan dengan tunggakan terbesar dari semua perusahaan, urut nominal |
| `kondisi_jaringan` | — | perangkat MikroTik & OLT (aktif/nonaktif, terakhir terhubung) + jumlah tiket per status & jenis |
| `analitik_bisnis` | — | `ChurnService::summary()` + `RevenueForecastService::summary()` per perusahaan; bila modul analitik belum ada → `{"tersedia":false,"catatan":"…"}` |

Definisi:

- **Tunggakan** = tagihan `unpaid`/`overdue`/`partial` dengan sisa > 0 yang
  lewat jatuh tempo. Tenggat sementara (`pending_due_date`, janji bayar)
  menggantikan jatuh tempo asli selama ada. **Piutang** = semua tagihan belum
  lunas, jatuh tempo atau belum.
- **Pembayaran masuk** = baris `payments` dengan `paid_at` di periode
  (termasuk pelanggan mitra). **Tagihan terbit** = `invoices.invoice_date` di
  periode.
- **Pelanggan berhenti** = status `inactive` yang berubah (`updated_at`) di
  periode — definisi yang sama dengan dashboard.

```http
POST /api/integrasi/tools/execute
X-Service-Key: msk_…
X-Pengirim: 628129999xxxx
X-Peran: owner

{"name":"ringkasan_bisnis","arguments":{"periode":"kemarin"}}
```

```json
{"ok":true,"name":"ringkasan_bisnis","company":null,"customer_id":null,
 "result":{"periode":"kemarin","periode_label":"Kemarin","dari":"20/11/2026","sampai":"20/11/2026",
   "per_perusahaan":{
     "a":{"perusahaan":"PT Contoh A",
          "pembayaran_masuk":{"nominal":4250000.0,"jumlah":27},
          "tagihan_terbit":{"nominal":1500000.0,"jumlah":10},
          "tunggakan":{"nominal":12300000.0,"jumlah_tagihan":80,"jumlah_pelanggan":61},
          "piutang":{"nominal":30100000.0,"jumlah_tagihan":190,"jumlah_pelanggan":170},
          "pelanggan":{"aktif":812,"isolir":34,"baru":2,"berhenti":1},
          "tiket":{"terbuka":5,"baru":3}},
     "b":{"perusahaan":"PT Contoh B", "…":"bentuk sama"}},
   "total":{"pembayaran_masuk":{"nominal":5100000.0,"jumlah":33},"…":"bentuk sama tanpa `perusahaan`"},
   "catatan":"Tunggakan = …"}}
```

`tunggakan_teratas`:

```json
{"limit":10,
 "daftar":[{"peringkat":1,"company":"b","perusahaan":"PT Contoh B","customer_id":"PLG-123","nama":"Budi",
            "nominal":450000.0,"nominal_text":"Rp 450.000","jumlah_tagihan":3,"telat_hari":67,
            "jatuh_tempo_tertua":"15/09/2026","status":"active","status_layanan":"isolir"}],
 "per_perusahaan":{"a":{"perusahaan":"…","jumlah_pelanggan":61,"nominal":12300000.0},"b":{"…":"…"}},
 "total":{"jumlah_pelanggan":75,"nominal":15000000.0},
 "catatan":null}
```

`kondisi_jaringan` (per perusahaan; `total` berisi `mikrotik`/`olt` total-aktif-nonaktif dan `tiket` per status):

```json
{"per_perusahaan":{"a":{"perusahaan":"…",
   "mikrotik":{"total":3,"aktif":3,"nonaktif":0,"perangkat":[{"nama":"MT-Pusat","aktif":true,"terakhir_terhubung":"2026-11-21 06:55"}]},
   "olt":{"total":2,"aktif":2,"nonaktif":0,"perangkat":[{"nama":"OLT-1","aktif":true,"terakhir_terhubung":null}]},
   "tiket":{"open":4,"in_progress":1,"terbuka":5,"resolved":120,"closed":300,"per_jenis":{"gangguan":410,"lainnya":15}}}},
 "total":{"mikrotik":{"total":5,"aktif":5,"nonaktif":0},"olt":{"…":"…"},"tiket":{"…":"…"}}}
```

`analitik_bisnis`:

```json
{"per_perusahaan":{"a":{"perusahaan":"…","churn":{"…":"ChurnService::summary()"},"proyeksi":{"…":"RevenueForecastService::summary()"}}},
 "total":{"churn":{"…":"angka yang bisa dijumlah"},"proyeksi":{"…":"…"}},
 "catatan":"Skor churn berbasis aturan (bukan kepastian). …"}
```

Tesnya: `tests/Feature/Integrasi/IntegrasiOwnerTest.php`.

### Peran petugas internal (`X-Peran: teknisi | helpdesk | sales | admin`)

Staf internal yang bertanya lewat WhatsApp dengan nomor yang sudah
didaftarkan di MyAsistant. Setiap peran punya saklarnya sendiri di
Pengaturan, dan semuanya **mati secara bawaan**: dengan saklar mati, peran
itu ditolak 403 dan `GET /tools` mengembalikan daftar kosong.

| Peran | Saklar Pengaturan | Alat |
|---|---|---|
| `teknisi` | Izinkan peran teknisi | seluruh alat lapangan di bawah + `tiket_petugas` |
| `helpdesk` | Izinkan peran helpdesk | sama dengan teknisi, **tanpa** `foto_pelanggan` |
| `sales` | Izinkan peran sales | hanya `cek_coverage`, `list_packages`, `tiket_petugas` |
| `admin` | Izinkan peran admin kantor | seluruh alat teknisi + `mikrotik_status`, `list_olts`, `stats_tickets` |

Selama fitur Kontrak aktif (`Contract::enabled()`), peran `admin` dan
`helpdesk` juga mendapat `kontrak_pelanggan` (lihat tabel di bawah). Dengan
fitur mati, daftar alat keduanya persis seperti di atas.

Nilai `X-Peran` yang tidak dikenal **tidak** jatuh ke peran yang lebih luas:
permintaannya diperlakukan sebagai permintaan pelanggan, jalur paling sempit,
yang mewajibkan pengirimnya pelanggan terverifikasi.

Alat lapangan yang dipakai bersama peran-peran di atas:

| Alat | Parameter | Isi |
|---|---|---|
| `cek_pelanggan` | `pelanggan` (ID atau nomor HP terdaftar) | identitas, status, paket, zona/ODP/OLT, PPPoE username, port/ONT/SN OLT, SN modem, IP |
| `status_koneksi_pelanggan` | `pelanggan` | sama dengan `status_koneksi_saya`, untuk pelanggan yang disebut |
| `lokasi_pelanggan` | `pelanggan` | alamat, koordinat, `maps_url`, ODP (koordinat, kapasitas terpakai), OLT |
| `foto_pelanggan` | `pelanggan` | tautan foto rumah, modem, ODP, redaman, speedtest (tanpa KTP) |
| `cek_coverage` | `lat`+`lng`, atau `pelanggan` | 5 ODP terdekat, 10 pelanggan terdekat dengan redamannya, dan `rekomendasi` siap pakai — lihat di bawah |
| `putus_sesi_pelanggan` | `pelanggan`, `konfirmasi` (true) | **alat tulis satu-satunya**: putus sesi PPPoE pelanggan itu agar modem tersambung ulang; aturan sama dengan `putus_sesi_saya` (konfirmasi, jeda 10 menit, saklar `putus_sesi`) |
| `kontrak_pelanggan` | `pelanggan` | hanya `admin`/`helpdesk`, hanya selama fitur Kontrak aktif: `pelanggan` (identitas) + isi yang sama dengan `kontrak_saya` (nomor, status, label, tanggal tanda tangan, link tanda tangan/PDF) |

Pelanggan dicari di kedua perusahaan. Tidak ditemukan → `result.error`;
nomor yang terdaftar pada beberapa pelanggan → `result.pilih_salah_satu`.
`X-Pengirim` tetap wajib (nomor petugas) untuk audit.

#### `cek_coverage`

Dijawab `CoverageService`, layanan yang sama dengan portal sales, jadi vonis
di WhatsApp dan di portal tidak pernah berbeda. Tiga bagian:

| Kunci | Isi |
|---|---|
| `odps` | **5** ODP terdekat (`CoverageService::ODP_LIMIT`): `nama`, `alamat`, `jarak` meter, `kapasitas`, `terpakai`, `sisa`, `rx_rata`, `rx_level`. Yang port-nya penuh tetap ikut |
| `customers` | **10** pelanggan terdekat (`CUSTOMER_LIMIT`): `nama` **tersensor**, `jarak`, `rx` (redaman dBm), `rx_level`, `odp`, `status` (Aktif/Isolir/Off/Off Sementara) |
| `status` | vonis mentah: `kode`, `label`, `pesan` — dipakai portal sales |
| `rekomendasi` | vonis + bukti + langkah: `kode`, `label`, `ringkas`, `bukti[]`, `tindakan` |

`rekomendasi` ada khusus untuk pemakai bot: ia harus menjawab "tercover atau
tidak" dalam satu kalimat, dan kesimpulan yang disusun model sendiri dari
lima belas baris angka bisa salah tanpa ada yang menandainya — sementara
"tercover" yang salah berarti janji pemasangan yang tidak bisa ditepati.
Ambangnya milik billing: `COVERED_METERS` 250 m (tercover), `NEARBY_METERS`
500 m (perlu survei), di luar itu belum tercover; semua ODP terdekat tanpa
port kosong → penuh.

Dua hal yang berbeda sengaja dalam `bukti`:

- **Pelanggan di sekitar** hanya dihitung dalam 500 m. Pelanggan 3 km jauhnya
  tidak mengatakan apa pun tentang titik ini, dan rata-rata redamannya hanya
  akan mengaburkan gambaran.
- **Sisa port** menghitung semua pelanggan di ODP itu, sejauh apa pun
  rumahnya: port tetap terpakai di mana pun orangnya tinggal.

Nama pelanggan disensor di server (`Budi Santoso` → `Bu** Sa*****`); nama
utuh tidak pernah keluar dari billing, juga untuk peran internal.

```json
{"ok":true,"name":"cek_coverage","result":{
 "titik":{"lat":-6.2,"lng":106.8},
 "status":{"kode":"tercover","label":"Tercover","pesan":"ODP ODP-CV-1 berjarak ±60 m dan masih ada port kosong."},
 "rekomendasi":{"kode":"tercover","label":"Tercover",
   "ringkas":"Tercover. ODP ODP-CV-1 berjarak ±60 m dan masih ada port kosong.",
   "bukti":["ODP terdekat ODP-CV-1 ±60 m, sisa 7 port",
            "10 pelanggan dalam 500 m (semuanya aktif)",
            "Redaman pelanggan sekitar rata-rata -22.55 dBm (baik), terburuk -22.9 dBm, terbaik -22.1 dBm"],
   "tindakan":"Bisa dijadwalkan pemasangan."},
 "odps":[…5 baris…],"customers":[…10 baris…]}}
```

#### `tiket_petugas`

Tiket yang **ditugaskan ke nomor pengirim sendiri**. Parameternya opsional
semua: `status` untuk menyaring status tiket, `limit` untuk jumlah maksimum
(bawaan 10, maksimum 25).

Dua hal yang menentukan benar atau bocornya alat ini, dan keduanya dipaksakan
di sisi billing, bukan dipercayakan ke bot:

1. **Pemiliknya dari `X-Pengirim`, bukan dari argumen.** Identitas petugas
   tidak ada di parameternya sama sekali, jadi model tidak punya cara menyebut
   petugas lain. Argumen seperti `user_id`, `petugas`, atau `nomor` diabaikan.
2. **Identitasnya dicari ulang di setiap perusahaan lewat nomor telepon.**
   Daftarnya memang menggabungkan kedua perusahaan, karena petugas di sini
   melayani dua-duanya, dan setiap tiket diberi label `perusahaan` supaya
   jelas yang mana. Tetapi id baris tidak boleh dibawa antar perusahaan:
   setiap database punya tabel `users` sendiri, dan id yang sama di sana bisa
   milik ORANG YANG BERBEDA. Karena itu `user_id` diambil dari tabel `users`
   di koneksi yang sedang dibaca, dan pivot `ticket_technicians` dibaca
   langsung dengan nama koneksi yang eksplisit, bukan lewat relasi Eloquent
   yang pernah salah koneksi untuk alasan yang sama.

   Perusahaan yang nomornya tidak terdaftar dilewati. Kalau satu perusahaan
   gagal dibaca, daftar dari perusahaan lain tetap dikirim dan `catatan`
   menyebutkan mana yang tidak terbaca, supaya daftar yang belum lengkap tidak
   terlihat seperti daftar yang kosong.

Jawabannya tidak memuat alamat lengkap maupun nomor HP pelanggan: daftar ini
dibacakan sekaligus, jadi ia tidak boleh menjadi jalan membaca data banyak
pelanggan dalam satu panggilan. Untuk lokasi, pakai `lokasi_pelanggan` dengan
ID pelanggan yang ada di daftar tiket.

Nomor yang tidak terdaftar sebagai petugas dijawab **200** dengan
`result.error`, bukan 403: pesannya lebih berguna bagi model daripada
kegagalan transport.

`limit` berlaku untuk daftar GABUNGAN, bukan per perusahaan, dan urutannya
status dulu (open, in_progress, resolved, closed) baru tanggal terbaru.

Ujinya ada di `tests/Feature/Integrasi/IntegrasiPeranPetugasTest.php`, termasuk
dua uji yang berpasangan: satu memastikan petugas dengan akun di kedua
perusahaan melihat tiket dari dua-duanya, dan satu lagi memasang orang lain
dengan `user_id` yang sama di DB B untuk memastikan tiketnya TIDAK ikut
terbaca.

### `POST /api/integrasi/tools/execute`

Body: `{"name": "<alat>", "arguments": {...}}`. `arguments` boleh berupa objek
JSON **atau** string JSON (persis seperti `tool_calls[].function.arguments` dari
model), boleh dikosongkan. Header `X-Pengirim` wajib.

```bash
curl -s -X POST "$BASE/api/integrasi/tools/execute" \
  -H "X-Service-Key: $KEY" -H "X-Pengirim: 081234567890" \
  -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"name":"get_customer","arguments":{}}'
```
```json
{"ok":true,"name":"get_customer","company":"a","customer_id":"8655211565","result":{"customer_id":"8655211565","name":"Budi","status":"active","service_status":"active","package":"...","invoice_stats":{...},"last_invoices":[...]}}
```

Tunggakan & link bayar:

```bash
curl -s -X POST "$BASE/api/integrasi/tools/execute" \
  -H "X-Service-Key: $KEY" -H "X-Pengirim: 081234567890" \
  -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"name":"tagihan_saya","arguments":{}}'
```
```json
{"ok":true,"name":"tagihan_saya","company":"a","customer_id":"8655211565","result":{
  "total_tunggakan":250000,"total_tunggakan_text":"Rp 250.000","jumlah_belum_lunas":2,"jumlah_lewat_jatuh_tempo":1,
  "invoices":[
    {"nomor_invoice":"INV-PDW-2608-0012","periode":"Agustus 2026","jatuh_tempo":"10/08/2026","total":150000,"total_text":"Rp 150.000","dibayar":0,"sisa":150000,"sisa_text":"Rp 150.000","status":"overdue","link_invoice":"https://…/inv/Ab12…","link_pembayaran":"https://…/inv/Ab12…/pay"},
    {"nomor_invoice":"INV-PDW-2609-0040","periode":"September 2026","…":"…","sisa":100000,"status":"partial","link_pembayaran":"https://…/inv/Cd34…/pay"}
  ],"catatan":null}}
```

Tiket gangguan/keluhan:

```bash
curl -s -X POST "$BASE/api/integrasi/tools/execute" \
  -H "X-Service-Key: $KEY" -H "X-Pengirim: 081234567890" \
  -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"name":"tiket_saya","arguments":{}}'
```
```json
{"ok":true,"name":"tiket_saya","company":"a","customer_id":"8655211565","result":{
  "jumlah_terbuka":1,"jumlah_selesai":3,
  "tiket":[
    {"nomor_tiket":"TKT-20261021-0007","judul":"Internet mati total","jenis":"Gangguan Koneksi",
     "prioritas":"high","status":"in_progress","status_text":"Sedang dikerjakan",
     "dibuat":"21/10/2026","selesai":null,
     "perkembangan_terakhir":{"dari":"Teknisi Andi","pesan":"Teknisi dijadwalkan besok","waktu":"22/10/2026 14:10"}}
  ],"catatan":null}}
```

Belum ada tiket → `tiket: []` + `catatan`, HTTP tetap **200** dengan `ok: true`.
Yang dikirim hanya yang memang **sudah dilihat pelanggan di portal**
(`formatTicket()` pada `CustomerPortalApiController`): catatan teknisi
(`technician_notes`), foto, data survei, dan redaman **tidak pernah** keluar
lewat integrasi.

Status koneksi (RADIUS + ONU):

```bash
curl -s -X POST "$BASE/api/integrasi/tools/execute" \
  -H "X-Service-Key: $KEY" -H "X-Pengirim: 081234567890" \
  -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"name":"status_koneksi_saya","arguments":{}}'
```
```json
{"ok":true,"name":"status_koneksi_saya","company":"a","customer_id":"8655211565","result":{
  "ringkasan":"Sambungan sedang aktif sejak 22/10/2026 19:04. Perangkat ONU di lokasi pelanggan terpantau hidup, redaman -21.4 dBm (normal).",
  "radius":{"status":"online","bisa_dicek":true,"sejak":"22/10/2026 19:04","ip":"10.20.30.41",
            "terakhir_terlihat":"23/10/2026 11:02","penyebab_putus":null,"alasan":null},
  "onu":{"status":"online","bisa_dicek":true,"redaman_rx":-21.4,"redaman_text":"-21.4 dBm (normal)",
         "terakhir_sinkron":"23/10/2026 10:58","alasan":null},
  "layanan":{"status":"active","service_status":"active"},
  "catatan":null}}
```

| Kolom | Isi |
|---|---|
| `ringkasan` | Satu kalimat Indonesia biasa untuk diparafrase model; selalu membedakan "belum bisa kami cek dari sistem" dari "sedang tidak tersambung". |
| `radius.status` / `onu.status` | **Hanya** `online`, `offline`, atau `tidak_diketahui`. |
| `radius.sejak` / `ip` / `terakhir_terlihat` | Dari sesi `radacct` yang masih terbuka (`RadiusService::customerSnapshot`). Saat offline: `terakhir_terlihat` = `acctstoptime` sesi terakhir. |
| `radius.penyebab_putus` | `acctterminatecause` sesi terakhir, diterjemahkan ("jalur ke perangkat pelanggan terputus (kabel/sinyal hilang)"); sebab tak dikenal dikirim apa adanya. |
| `onu.redaman_rx` / `redaman_text` | `rx_power` ONU (dBm, negatif) + mutunya: *normal* (≥ −24), *masih wajar* (≥ −26), *lemah* (≥ −28), *sangat lemah*. |
| `onu.sumber` | `olt_langsung` bila redaman baru saja dibaca dari OLT saat pertanyaan ini (ZTE lewat telnet `show pon power attenuation`, HSGQ lewat `show optical-diag`; hasil ditulis balik ke `onu_data` dan dipakai ulang 60 detik), atau `sinkronisasi` bila OLT tidak bisa dihubungi dan yang dipakai adalah hasil sinkronisasi terakhir (alasannya disebut di `alasan`). Ada juga `redaman_tx` saat dibaca langsung. |
| `onu.terakhir_sinkron` | Kapan baris ONU itu terakhir disinkronkan dari OLT (`fetch-onu-data`, default tiap 60 menit). |
| `layanan` | `status` & `service_status` pelanggan — `service_status: "isolir"` hampir selalu penyebab sebenarnya; ada di `catatan` juga. |
| `catatan` | Null, kecuali layanan sedang isolir. |

#### "Belum bisa dicek" bukan "offline"

Dua jawaban ini **berbeda** dan tidak boleh disamakan. Database RADIUS ada di
**server lain** (koneksi `radius`, timeout koneksi 3 detik) dan data ONU berasal
dari sinkronisasi berkala ke OLT — keduanya bisa tidak tersedia tanpa ada
gangguan apa pun di sisi pelanggan. Mengatakan "internet Anda putus" kepada
pelanggan yang membayar padahal yang terjadi hanyalah sebuah database timeout
adalah kesalahan terburuk alat ini.

Karena itu, setiap kali sistem **tidak tahu**, hasilnya `bisa_dicek: false` +
`status: "tidak_diketahui"` + `alasan`, **bukan** `status: "offline"`:

| Sisi | `bisa_dicek: false` bila | `alasan` |
|---|---|---|
| `radius` | integrasi RADIUS dimatikan admin | pemantauan sesi internet (RADIUS) belum diaktifkan di sistem |
| `radius` | pelanggan tidak punya `pppoe_username` | layanan ini tidak memakai login PPPoE, … |
| `radius` | server RADIUS tak terjangkau / error | server RADIUS sedang tidak bisa dihubungi dari sistem billing |
| `radius` | username tidak punya jejak apa pun di RADIUS | username PPPoE pelanggan ini belum terdaftar di server RADIUS |
| `onu` | tidak ada `olt_sn` maupun kombinasi `olt_device_id`+`olt_port`+`olt_ont_id` | perangkat ONU pelanggan ini belum ditautkan di sistem |
| `onu` | penandanya ada tapi tak ada baris ONU yang cocok | perangkat ONU pelanggan ini belum ditemukan di data OLT … |
| `onu` | data ONU terakhir disinkronkan > 6 jam lalu | data perangkat ONU terakhir disinkronkan dari OLT …, belum tentu menggambarkan keadaan sekarang |

`offline` hanya dikirim bila sistem benar-benar **melihat** keadaan itu: tidak ada
sesi `radacct` terbuka untuk username yang memang terdaftar, atau baris ONU yang
segar berstatus `offline`.

Kedua sisi dibungkus sendiri-sendiri: satu server mati **tidak** menghilangkan
jawaban sisi lain, dan tidak pernah menggagalkan panggilan — HTTP tetap **200**.

**Pencarian ONU tahan data kotor** (`OnuData::findForCustomer`): serial number
dulu (persis, lalu dinormalkan — huruf besar/kecil & pemisah `- : . _ spasi`
diabaikan, karena serial ditulis "ZTEG-CB14ABC1" maupun "ztegcb14abc1"), baru
kombinasi `olt_device_id` + `olt_port` + `olt_ont_id` (di-trim & disamakan huruf
besarnya). Relasi lama `OnuData::customer()` mencocokkan ketiga kolom itu
sekaligus dan apa adanya, sehingga satu kolom kosong atau beda penulisan membuat
ONU "tidak terdeteksi" padahal ada.

Ditolak:

```bash
# Pengirim bukan pelanggan → 403
# {"ok":false,"kode":"belum_terverifikasi","message":"Nomor pengirim tidak terdaftar sebagai pelanggan. ..."}

# Model mencoba membaca pelanggan lain → 403
# {"ok":false,"kode":"bukan_milik_pengirim","message":"ID pelanggan '9912000999' bukan milik nomor pengirim. Layanan milik pengirim: 8655211565, 9912000123."}

# Calon pelanggan (nomor belum terdaftar) → tetap 200 untuk alat pendaftaran
# -d '{"name":"status_pendaftaran","arguments":{}}'
# {"ok":true,"name":"status_pendaftaran","company":null,"customer_id":null,"result":{"ditemukan":true,"nama":"Budi","paket":"Home 20","tanggal_daftar":"20/11/2026 10:12","tahap":"Survei lokasi","timeline":[{"tahap":"Diterima","selesai":true,"waktu":"20/11/2026 10:12"},{"tahap":"Survei lokasi","selesai":false,"waktu":null}],"link_lacak":"https://…/daftar/lacak/…"}}

# Alat di luar daftar izin → 403
# {"ok":false,"message":"Alat 'search_customers' tidak diizinkan untuk integrasi."}
```

Teruskan pesan 403 `bukan_milik_pengirim` ke model sebagai hasil alat agar ia
meminta pelanggan memilih layanan yang benar. Bila alat sendiri mengembalikan
error (mis. data tidak ditemukan), HTTP tetap **200** dengan `"ok": false` dan
`result.error` — kecuali bila hasil `get_customer` tidak cocok dengan pelanggan
sasaran: itu **500** dengan `result.error` (`Data pelanggan tidak dapat dipastikan.`).

## Kode status & pesan error

| HTTP | Kapan | `message` |
|---|---|---|
| 401 | `X-Service-Key` salah/kosong | `Kunci layanan tidak valid.` |
| 403 | alat di luar daftar izin | `Alat '<nama>' tidak diizinkan untuk integrasi.` |
| 403 | `X-Peran: owner` saat saklar mati / alat bukan alat owner | `Peran owner belum diaktifkan di Pengaturan › Integrasi.` / `Alat '<nama>' tidak diizinkan untuk peran owner.` |
| 403 | pengirim belum terdaftar/terverifikasi (`kode: belum_terverifikasi`) | `Nomor pengirim tidak terdaftar sebagai pelanggan. ...` |
| 403 | pelanggan bukan milik pengirim (`kode: bukan_milik_pengirim`) | `ID pelanggan '<id>' bukan milik nomor pengirim. ...` |
| 422 | `X-Pengirim` kosong | `Header X-Pengirim (nomor WhatsApp pengirim) wajib diisi.` |
| 422 | `X-Company` bukan a/b | `Header X-Company harus 'a' atau 'b'.` |
| 422 | `name` kosong / `arguments` bukan JSON objek | `Kolom 'name' wajib diisi ...` / `Kolom 'arguments' ...` |
| 422 | nomor WhatsApp tidak valid (<10 atau >15 digit), termasuk `nomor` di verifikasi | `Nomor WhatsApp tidak valid.` |
| 422 | verifikasi tanpa ID maupun nomor | `Isi salah satu: 'customer_id' (ID pelanggan) atau 'nomor' (nomor HP/WhatsApp yang terdaftar).` (mode ketat: `Isi 'customer_id' dan 'kode' (4 digit terakhir nomor WhatsApp yang terdaftar).`) |
| 422 | `customer_id` lebih dari 50 karakter | `Kolom 'customer_id' terlalu panjang.` |
| 422 | verifikasi gagal (`kode: tidak_cocok`) | `ID pelanggan atau nomor tersebut tidak terdaftar.` (mode ketat: `ID pelanggan atau kode verifikasi tidak cocok.`) |
| 429 | verifikasi terkunci (`kode: terkunci`) | `Terlalu banyak percobaan verifikasi. Coba lagi dalam N menit.` |
| 429 | melewati rate limit | `Terlalu banyak permintaan. Coba lagi dalam N detik.` |
| 500 | galat tak terduga (detail tidak dibocorkan) | `Terjadi kesalahan saat ...` |
| 503 | kunci belum pernah dibuat | `Integrasi belum diaktifkan: kunci layanan belum dibuat.` |
| 503 | integrasi dimatikan di Pengaturan | `Integrasi MyAsistant sedang dinonaktifkan oleh admin.` |

Semua respons error berbentuk `{"ok": false, "message": "..."}` (beberapa
menambahkan `kode`).

## Rate limit

- **Dengan kunci valid:** satu kuota untuk seluruh bot, default **300/menit**
  (ubah di Pengaturan), tidak bergantung IP.
- **Tanpa kunci valid:** 20/menit per IP **dan** 60/menit total. Kuota total ini
  yang menahan penyerang yang memalsukan IP lewat `X-Forwarded-For`, dan tidak
  mengganggu kuota bot.
- Disarankan juga mengisi `TRUSTED_PROXIES` di produksi dengan IP proxy yang
  sebenarnya (default `*` memercayai semua).

## Audit log

Setiap pemanggilan dicatat ke `system_logs` **perusahaan A** dengan `type =
integrasi`, `user_name = MyAsistant (integrasi)`, level `info` (berhasil) atau
`warning` (ditolak), dan metadata `status`, `tool`, `company`, `pengirim`
(disamarkan, mis. `6281****7890`), `argument_keys`, `duration_ms`. Kunci yang
dikirim, nilai argumen, ID pelanggan, dan kode verifikasi tidak dicatat.
Penolakan kunci salah dicatat maksimal 10 per menit agar tabel log tidak bisa
dibanjiri. Request yang terkena rate limit (429) tidak dicatat. Lihat di menu
**Log Sistem** (filter tipe `integrasi`).

## Menjalankan tes

Tes memakai database MySQL **terpisah** (`<DB_DATABASE>_test` dan
`<DB_B_DATABASE>_test`, bisa diganti lewat `INTEGRASI_TEST_DB_A` /
`INTEGRASI_TEST_DB_B`). Strukturnya disalin otomatis dari database di `.env`
(tanpa data) bila ada tabel yang belum ada; setiap tes di-rollback. Tes menolak
berjalan bila nama database tes tidak berakhiran `_test` atau sama dengan
sumbernya, dan bila konfigurasi ter-cache (`php artisan config:clear` dulu).
Setelah ada migrasi yang menambah kolom, hapus database `_test` agar disalin ulang.

```bash
docker compose exec -u www-data app php artisan test tests/Feature/Integrasi
```

## Catatan keamanan

- Verifikasi (ID/nomor) bersifat sementara (cache, default 1 jam) dan bisa
  dicabut lewat `DELETE pelanggan/verifikasi`. Membersihkan cache aplikasi juga
  mencabut semuanya; nomor terdaftar tidak terpengaruh.
- Mode default (salah satu): siapa pun yang tahu ID pelanggan **atau** nomor HP
  pelanggan bisa melihat tagihan & riwayat bayarnya dan mendapat link bayar.
  Percobaan salah dibatasi, tetapi ID tercetak di invoice dan nomor HP mudah
  diketahui. Bila perlu lebih aman, pilih mode ketat di Pengaturan. Untuk aksi
  yang mengubah data (mis. ganti paket), gunakan konfirmasi ke nomor terdaftar.
- `CsAiService` (CS AI WhatsApp lama) tidak diubah dan tetap ada.

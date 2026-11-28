# API Aplikasi Android Pelanggan

Semua endpoint berada di bawah `/api/pelanggan`. Balasan selalu JSON dengan kunci `success` (bool).
Sumber: `routes/api.php`, `routes/features/*_api.php`, controller di `app/Http/Controllers/Api/`
(`CustomerPortalApiController`, `PackageChangeApiController`, `CustomerBoostApiController`, `CustomerAppApiController`).

## Aturan umum
- **Header**: `Accept: application/json`. Endpoint terproteksi: `Authorization: Bearer <token>`.
- **Multi-perusahaan**: perusahaan (DB A / B) ditentukan dari DB tempat token tersimpan (middleware `api.company`).
  Tanpa token (login/OTP/info publik) boleh kirim `X-Company: a|b`; dengan token header ini **diabaikan**.
- **401** `{"message":"Unauthenticated."}` bila token tidak ada / tidak valid / dicabut.
- **422** validasi Laravel: `{"message":"...","errors":{"field":["..."]}}`; error bisnis: `{"success":false,"message":"..."}`.
- **429** throttle (aksi tulis dibatasi ±10/menit per pelanggan).
- **Fitur mati**: endpoint baca tetap 200 dengan `enabled:false` (sembunyikan menu); aksi tulis → 404
  `{"success":false,"enabled":false,"message":"..."}`. Pakai `GET /app-config` untuk memutuskan menu mana yang tampil.
- Tanggal: ISO 8601 (`2026-11-23T10:15:00+07:00`) kecuali disebut lain (`Y-m-d`). Nominal: angka rupiah (float).
- Paginasi: `?page=N`; `meta: {current_page, last_page, total, per_page}`.

---

## 1. Publik (tanpa token)

### POST /request-otp
Body `{ "whatsapp": "08123456789" }` → kirim OTP via WA (maks 3 / 10 menit / IP).
```json
{ "success": true, "message": "Kode OTP telah dikirim ke WhatsApp Anda.", "phone": "628123456789" }
```
404 bila nomor tidak terdaftar, 429 bila terlalu sering.

### POST /verify-otp
Body `{ "phone": "628123456789", "otp": "123456" }`.
### POST /login
Body `{ "phone": "08123456789", "password": "rahasia" }` (maks 5 / 10 menit / IP; 401 bila salah).

Balasan keduanya:
```json
{
  "success": true, "message": "Login berhasil.",
  "token": "12|abcdef...", "company": "a",
  "customer": { "id": 15, "customer_id": "PLG0015", "name": "Budi", "email": null, "phone": "0812...", "whatsapp": "62812...",
    "address": "Jl. ...", "status": "active", "join_date": "2025-01-10", "billing_date": 10,
    "zone": { "id": 2, "name": "Zona Utara" },
    "package": { "id": 3, "name": "Home 20M", "price": 200000, "speed": "20 Mbps" },
    "points": 120 },
  "linked_accounts": [ { "id": 15, "customer_id": "PLG0015", "name": "Budi", "company": 1 } ]
}
```
Objek `customer` di bawah selalu berbentuk sama (disebut **Customer**).

### GET /slides
```json
{ "success": true, "data": [ { "id": 1, "title": "Promo", "subtitle": "...", "button_text": "Lihat", "button_url": "https://...", "image_url": "https://.../storage/slides/a.jpg", "bg_color": "#7c3aed" } ] }
```
### GET /announcements
```json
{ "success": true, "data": [ { "id": 4, "title": "Libur", "body": "...", "type": "info", "image_url": null, "published_at": "2026-11-20T08:00:00+07:00" } ] }
```
### GET /app-version
```json
{ "success": true, "latest_version": "1.4.0", "latest_version_code": 14, "min_version_code": 10,
  "apk_url": "https://.../storage/app.apk", "release_notes": "...", "force_update": true }
```
Tanpa parameter = aplikasi pelanggan **lama** (MyPandawa, setting `app_*`). Aplikasi native baru WAJIB memanggil
`GET /app-version?app=pelanggan` → setting `customer_app_version`, `customer_app_version_code`, `customer_app_min_version_code`,
`customer_app_apk_url` (upload di Setting Android → `apk/pelanggan.apk`), `customer_app_notes`. Belum diatur →
`latest_version_code: 0`, `apk_url: ""` (tidak ada pembaruan). `/aplikasi/unduh` mengutamakan APK baru bila ada.

---

## 2. Akun & beranda (token)

| Metode | Path | Keterangan |
|---|---|---|
| POST | `/logout` | Cabut token aktif → `{success, message}` |
| GET | `/dashboard` | `{success, customer: Customer, stats:{unpaid, paid, tickets}, active_tickets:[Ticket ×3], recent_invoices:[Invoice ×10]}` |
| GET | `/profile` | `{success, data: Customer}` |
| POST | `/switch-account` | Body `{customer_id, company?: 1\|2\|a\|b}` (akun lain dengan nomor WA sama, **lintas perusahaan**; `company` membedakan id sama di dua DB) → `{success, message, token, company:"a"\|"b", customer, linked_accounts[{id,customer_id,name,company}]}` — token baru dibuat di DB akun tujuan, token lama dicabut; 403 bila tidak terhubung |
| POST | `/change-password` | Body `{current_password, new_password (min 6)}` → `{success, message}`; 422 bila password lama salah |
| POST | `/fcm-token` | Body `{token, platform?: android\|ios, device_name?, device_brand?, device_model?, android_version?, app_version?, app_build?, latitude?, longitude?, perm_camera?, perm_storage?}` → `{success:true}` |
| GET | `/contact` | `{success, data:{company_name, cs_name, cs_whatsapp, cs_phone, payment_name, payment_whatsapp, payment_phone, email, address, hours}}` |
| GET | `/complaint-types` | `{success, data:[{id, name}]}` |

### GET /usage — pemakaian internet bulan ini
Online:
```json
{ "success": true, "online": true, "source": "radius", "uptime": "3d4h", "bytes_in": 123456789, "bytes_out": 2345678,
  "ip": "10.10.1.5", "caller_id": "AA:BB:...", "recorded_at": "2026-11-23T10:00:00+07:00" }
```
Offline (`reason`: `no_pppoe | no_session | no_device | connect_failed | error`):
```json
{ "success": true, "online": false, "reason": "no_session", "has_saved": true, "bytes_in": 1000, "bytes_out": 200, "uptime": null, "ip": null, "caller_id": null, "recorded_at": "..." }
```

### Notifikasi
- `GET /notifications?page=` → `{success, unread_count, data:[{id, type, title, body, url, read_at, created_at}], meta:{current_page, last_page}}` (20/hal).
  `type` contoh: `wallet`, `survey` (url = link survei), `incident`, `boost`. Daftar lengkap + target layar: §14.
- Notifikasi HP tanpa Firebase: polling `GET /notifikasi/feed` (§14).
- `POST /notifications/{id}/read`, `POST /notifications/read-all` → `{success:true}`.

---

## 3. Tagihan & pembayaran (token)

**Invoice**: `{id, invoice_number, status (unpaid|overdue|partial|paid|cancelled), period_start, period_end, due_date, subtotal, tax_percent, tax_amount, discount_amount, admin_fee, total_amount, paid_amount, paid_at, created_at, payment_method, payment_gateway, gateway_payment_url, gateway_va_number}` (+ `notes` di detail).

| Metode | Path | Keterangan |
|---|---|---|
| GET | `/invoices?status=paid\|unpaid&page=` | `{success, data:[Invoice], meta}` (10/hal) |
| GET | `/invoices/{id}` | `{success, data: Invoice}`; 404 bila bukan milik pelanggan |
| POST | `/invoices/{id}/pay` | Body `{method: checkout\|va\|qris, bank_code? (wajib bila va: BCA,BNI,BRI,MANDIRI,CIMB,PERMATA,BSI)}` |
| GET | `/invoices/{id}/payment-status` | `{success, status, paid}` |
| POST | `/invoices/{id}/doku-sync` | Tanya status ke DOKU → `{success, paid, doku_status?, order_status?}` |
| POST | `/invoices/{id}/qris-status` | Body `{partner_reference_no, reference_no}` → `{success, paid, status_code, paid_time}` |

Balasan `/pay`:
```json
{ "success": true, "method": "checkout", "payment_url": "https://checkout.doku.com/..." }
{ "success": true, "method": "va", "bank_code": "BCA", "payment_url": "https://...", "amount": 200000 }
{ "success": true, "method": "qris_snap", "qr_content": "000201...", "reference_no": "...", "partner_reference_no": "...", "validity_period": "...", "amount": 200000 }
{ "success": true, "method": "qris_checkout", "payment_url": "https://...", "amount": 200000 }
```
422 bila gateway belum dikonfigurasi; 429 bila pembayaran invoice yang sama sedang diproses.

---

## 4. Tiket gangguan (token)

**Ticket**: `{id, ticket_number, title, status, priority, complaint_type, closed_at, created_at}`; detail menambah
`description, technicians:[{id,name}], progresses:[{id, actor_name, actor_type, message, created_at}]`.
Sejak 1.0.56 detail (dan item daftar bila tersedia) menambah `technician` — lihat §20.

| Metode | Path | Keterangan |
|---|---|---|
| GET | `/tickets?status=open\|closed&page=` | `{success, data:[Ticket], meta}` |
| POST | `/tickets` | Body `{title, description?, complaint_type_id?, priority?: low\|medium\|high\|critical}` → 201 `{success, message, data: Ticket}` |
| GET | `/tickets/{id}` | `{success, data: Ticket(detail)}` |
| POST | `/tickets/{id}/progress` | Body `{message}` → `{success, message}` |

---

## 5. Perangkat / modem (token)

Tampilkan menu hanya bila `app-config.features.device_remote = true`.

- `GET /device` → `{success, device: null, reason: no_device|not_found|error}` atau
  `{success, device:{manufacturer, model, serial, firmware, ip_wan, rx_power, ssid, last_inform, temperature, uptime}}`.
- Sejak 1.0.56 respons boleh menambah `hosts` dan `optical` (opsional) — lihat §19.
- `PUT /device/wifi` Body `{ssid? (≤32), password? (8–64)}` → `{success, message}` (diterapkan 1–5 menit).
- `POST /device/reboot` → `{success, message}`.

---

## 6. Ubah paket & cuti berlangganan (token)

### GET /ubah-paket
```json
{ "success": true, "data": {
  "current_package": { "id": 3, "name": "Home 20M", "price": 200000 },
  "enabled": true, "allow_downgrade": true, "hold_enabled": true, "hold_max_months": 3,
  "options": [ { "id": 4, "name": "Home 50M", "price": 300000, "speed": "50 Mbps", "description": null,
                 "direction": "upgrade", "remaining_days": 12, "total_days": 30, "prorata_amount": 40000 } ],
  "requests": [ { "id": 9, "status": "pending", "status_label": "Menunggu", "direction": "upgrade", "from_package": "Home 20M",
                  "to_package": "Home 50M", "old_price": 200000, "new_price": 300000, "prorata_amount": 40000,
                  "invoice_id": null, "admin_note": null, "created_at": "...", "processed_at": null } ],
  "holds": [ { "id": 2, "status": "scheduled", "status_label": "Terjadwal", "months": 1, "start_date": "2026-12-01",
               "end_date": "2026-12-31", "reason": "Mudik", "admin_note": null } ]
} }
```
503 bila tabel fitur belum ada.

| Metode | Path | Body → Balasan |
|---|---|---|
| POST | `/ubah-paket` | `{package_id, note?}` → `{success, message, data: request}`; 404 paket tidak ada; 422 ditolak |
| POST | `/ubah-paket/{id}/batal` | → `{success, message}` |
| POST | `/cuti-berlangganan` | `{months 1–12, start_date (Y-m-d), reason?}` → `{success, message, data: hold}` |
| POST | `/cuti-berlangganan/{id}/batal` | → `{success, message}`; 422 bila cuti sudah berjalan |

---

## 7. Speed Boost (token)

**Product**: `{id, name, description, rate_limit_up, rate_limit_down, speed_label, duration_hours, duration_label, price, price_label, can_buy, reason}`.
**Record**: `{id, speed_boost_id, name, speed_label, rate_limit_up, rate_limit_down, status, status_label, price, price_label, source, starts_at, ends_at, remaining_seconds, remaining_label, created_at}`.

- `GET /boosts` → `{success, enabled, balance, active: Record|null, products:[Product]}` (saklar mati: `enabled:false, products:[]`).
- `POST /boosts/{id}/buy` → `{success, message, boost: Record|null, balance}`; 422 bila gagal (saldo kurang, boost aktif, router gagal → saldo dikembalikan); 404 bila fitur mati / produk tidak ditawarkan.
- `GET /boosts/history?page=` → `{success, enabled, data:[Record], meta}`.

Pembayaran boost memakai **Saldo** (lihat §8).

---

## 8. Saldo / deposit (token) — baru

### GET /saldo?page=
```json
{
  "success": true, "enabled": true, "balance": 15000, "auto_pay": false,
  "transactions": [
    { "id": 31, "type": "payment", "label": "Bayar Tagihan", "amount": 5000, "direction": "out",
      "description": "Bayar tagihan INV-2026-0001", "reference": "INV-2026-0001 / PAY-...", "invoice_id": 88,
      "balance_after": 15000, "created_at": "2026-11-23T10:00:00+07:00" },
    { "id": 30, "type": "topup", "label": "Top Up", "amount": 20000, "direction": "in",
      "description": "Top up via DOKU (QRIS)", "reference": "TOPUP-15-261123...", "invoice_id": null,
      "balance_after": 20000, "created_at": "..." }
  ],
  "meta": { "current_page": 1, "last_page": 1, "total": 2, "per_page": 15 },
  "topup": {
    "online": true, "gateway": "doku", "min": 10000, "max": 5000000,
    "presets": [50000, 100000, 150000, 200000, 300000, 500000],
    "methods": ["QRIS", "Virtual Account", "E-Wallet"],
    "instructions": "Minimal Rp 10.000 · maksimal Rp 5.000.000. Bayar via QRIS / Virtual Account / e-wallet.",
    "pending": [ { "id": 7, "order_id": "TOPUP-15-261123101500ABC", "amount": 50000, "payment_url": "https://...", "expires_at": "...", "created_at": "..." } ]
  }
}
```
- `type`: `topup | payment | refund | adjustment | compensation | credit | withdraw | boost`; `amount` selalu positif, arah di `direction` (`in|out`).
- `topup.online=false` → `methods:["Kasir / Admin"]`, `instructions:"Top up online belum tersedia. Silakan top up melalui kasir / admin kami."` — sembunyikan form top up.
- `pending` = top up yang link pembayarannya masih berlaku (tampilkan "Lanjutkan pembayaran").
- Halaman 1 juga mengecek status top up pending ke gateway (sama dengan portal) — panggil ulang setelah kembali dari browser.
- Fitur mati: `{success:true, enabled:false, balance:0, auto_pay:false, transactions:[], meta:{...}, topup:null}`.

### POST /saldo/topup
Body `{ "amount": 50000 }` (integer, antara `topup.min` dan `topup.max`).
```json
{ "success": true, "message": "Silakan selesaikan pembayaran.", "order_id": "TOPUP-15-...", "amount": 50000,
  "payment_url": "https://checkout.doku.com/...", "expires_at": "..." }
```
Buka `payment_url` di browser/Custom Tab, lalu panggil `GET /saldo` lagi. 422 bila gateway belum tersedia / gagal.

### POST /saldo/bayar/{invoiceId}
Bayar **sisa** tagihan dari saldo (saldo harus cukup).
```json
{ "success": true, "message": "Tagihan INV-2026-0001 berhasil dibayar dari saldo.", "paid": true, "balance": 0 }
```
`paid:false` bila tagihan sudah lunas. 404 tagihan bukan milik pelanggan; 422 `{success:false, message:"Saldo tidak cukup ...", balance}`.

---

## 9. Kontrak digital (token) — baru

### GET /kontrak
```json
{ "success": true, "enabled": true, "contract": {
  "number": "KTR/2026/11/000123", "status": "sent", "status_label": "Menunggu Tanda Tangan", "signed": false,
  "signer_name": null, "signed_at": null, "sent_at": "...", "created_at": "...",
  "sign_url": "https://billing.example/kontrak/AbC...40char", "pdf_url": null } }
```
Sudah ditandatangani: `status:"signed"`, `status_label:"Sudah Ditandatangani"`, `signer_name`, `signed_at`, `sign_url:null`,
`pdf_url:"https://billing.example/kontrak/<token>/pdf"` (URL publik bertoken, bisa dibuka/diunduh tanpa login).
- `status`: `draft | sent | signed` (kontrak `void` tidak pernah dikirim). `contract:null` bila belum ada.
- `sign_url` hanya ada bila masih bisa ditandatangani → buka di WebView/browser (halaman tanda tangan web).
- Seperti di Profil portal, kontrak yang sudah ada tetap dikirim walau `enabled:false` (saklar `contract_enabled` mati).
  Tabel belum ada → `{success:true, enabled:false, contract:null}`.

---

## 10. Info gangguan / pemeliharaan (token) — baru

### GET /gangguan
```json
{ "success": true, "enabled": true,
  "items": [
    { "id": 12, "code": "INC-2611-01", "title": "Gangguan FO Zona Utara", "status": "identified", "status_label": "Penyebab Ditemukan",
      "severity": "major", "severity_label": "Mayor", "is_maintenance": false, "is_global": false,
      "started_at": "2026-11-23T08:10:00+07:00", "estimated_end": "2026-11-23T12:00:00+07:00",
      "message": "Tim sedang menyambung kabel.", "updated_at": "...", "affects_me": true },
    { "id": 13, "title": "Pemeliharaan server", "severity": "maintenance", "is_maintenance": true, "is_global": true, "affects_me": true, "...": "..." }
  ],
  "status_page_url": "https://billing.example/status" }
```
- Hanya insiden **aktif** (status ≠ `resolved`), maks 50, yang mengenai pelanggan didahulukan.
- Isi: insiden yang mengenai pelanggan (daftar pelanggan terdampak, atau area Zona/ODP/OLT pelanggan), insiden global, dan
  insiden publik lain (yang memang tampil di halaman `/status`) dengan `affects_me:false`. Insiden non-publik area lain tidak pernah dikirim.
- `severity`: `minor | major | critical | maintenance`; `status`: `investigating | identified | monitoring`.
- `message` = update terakhir, atau deskripsi insiden. `estimated_end` bisa null.
- Tabel belum ada → `{success:true, enabled:false, items:[]}`.

---

## 11. Ajak teman / referal (token) — baru

### GET /promo
```json
{ "success": true, "enabled": true,
  "code": "BUDIX7K2", "share_url": "https://billing.example/?ref=BUDIX7K2#paket",
  "share_text": "Yuk pasang internet Skynet! Daftar pakai kode referal saya *BUDIX7K2* dan dapatkan potongan Rp 25.000.\nDaftar di sini: https://...",
  "reward": { "type": "points", "label": "100 poin", "points": 100, "amount": null },
  "referee_benefit": "potongan Rp 25.000",
  "pending_credit": 0,
  "summary": { "total": 2, "rewarded": 1, "pending": 1 },
  "referrals": [ { "name": "And*", "status": "rewarded", "status_label": "Berhasil", "reward_label": "+100 poin", "created_at": "..." },
                 { "name": "Sit*", "status": "pending", "status_label": "Menunggu", "reward_label": null, "created_at": "..." } ] }
```
- `reward.type`: `points | discount | wallet` (`amount` diisi untuk discount/wallet). `referee_benefit` bisa null.
- `pending_credit` = kredit potongan tagihan yang belum terpakai. Nama teman disamarkan.
- Program referal mati → `{success:true, enabled:false}`. Kode dibuat otomatis saat pertama kali dibuka.
- Bagikan dengan intent share Android memakai `share_text`.

---

## 12. Survei kepuasan (token) — baru

### GET /csat/pending
```json
{ "success": true, "enabled": true, "items": [
  { "id": 41, "kind": "csat", "ticket_id": 501, "ticket_number": "TKT-2611-0042", "ticket_type": "gangguan", "ticket_type_label": "Gangguan",
    "title": "Bagaimana layanan kami?", "question": "Beri penilaian 1-5 bintang untuk penanganan tiket TKT-2611-0042.",
    "scale": { "min": 1, "max": 5 },
    "aspects": [ { "key": "aspect_speed", "label": "Kecepatan penanganan" },
                 { "key": "aspect_friendliness", "label": "Keramahan teknisi" },
                 { "key": "aspect_quality", "label": "Kualitas hasil / layanan" } ],
    "expires_at": "...", "created_at": "..." },
  { "id": 42, "kind": "nps", "ticket_id": null, "title": "Survei Kepuasan Layanan",
    "question": "Seberapa besar kemungkinan Anda merekomendasikan layanan kami kepada teman atau keluarga?",
    "scale": { "min": 0, "max": 10 }, "aspects": [], "...": "..." } ] }
```
Hanya survei milik pelanggan yang belum dijawab dan belum kedaluwarsa (maks 20). Fitur mati → `{enabled:false, items:[]}`.

### POST /csat/{id}
- CSAT: `{ "rating": 1-5 (wajib), "aspect_speed": 1-5?, "aspect_friendliness": 1-5?, "aspect_quality": 1-5?, "comment": "≤1000"? }`
- NPS: `{ "nps_score": 0-10 (wajib), "comment": "..."? }`
```json
{ "success": true, "message": "Terima kasih atas penilaian Anda." }
```
404 survei bukan milik pelanggan / fitur mati; 422 sudah dijawab (`"Survei ini sudah dijawab."`) atau kedaluwarsa, atau validasi.
Notifikasi `type:"survey"` berisi `url` survei web — aplikasi boleh membuka layar survei native sebagai gantinya.

---

## 13. App config (token) — baru

### GET /app-config
Panggil setelah login / saat aplikasi dibuka untuk menampilkan atau menyembunyikan menu.
```json
{ "success": true,
  "features": {
    "boost": true, "upgrade": true, "downgrade": true, "cuti": true,
    "wallet": true, "wallet_topup": true, "contract": false, "promo": true, "csat": true,
    "incidents": true, "device_remote": true, "online_payment": true },
  "payment_gateways": [ { "code": "doku", "name": "DOKU", "methods": ["checkout", "va", "qris"],
                          "banks": ["BCA", "BNI", "BRI", "MANDIRI", "CIMB", "PERMATA", "BSI"] } ],
  "signup_url": "https://billing.example/daftar",
  "status_page_url": "https://billing.example/status",
  "company": { "code": "a", "name": "Skynet", "logo_url": "https://billing.example/storage/logo.png",
               "cs_whatsapp": "62812...", "cs_phone": "0812..." } }
```
| Fitur | Menu | Syarat |
|---|---|---|
| `boost` | Speed Boost (§7) | saklar `boost_enabled` + tabel |
| `upgrade` / `downgrade` | Ubah paket (§6) | `upgrade_portal_enabled` (+ `upgrade_allow_downgrade`) |
| `cuti` | Cuti berlangganan (§6) | `upgrade_hold_enabled` + tabel |
| `wallet` / `wallet_topup` | Saldo (§8) / form top up | `wallet_enabled` + tabel / + gateway DOKU aktif |
| `contract` | Kontrak (§9) | `contract_enabled`, atau pelanggan sudah punya kontrak |
| `promo` | Ajak teman (§11) | `promo_referral_enabled` + tabel |
| `csat` | Survei (§12) | `csat_enabled` atau `nps_enabled` + tabel |
| `incidents` | Info gangguan (§10) | tabel insiden ada |
| `device_remote` | Perangkat (§5) | pelanggan punya `genieacs_device_id` |
| `online_payment` | Tombol bayar online (§3) | DOKU aktif & terkonfigurasi |
| `notifications` | Notifikasi HP via polling feed (§14) | `customer_notif_enabled` (default 1) |
| `chat` | Chat CS di aplikasi (§15) | `cs_app_chat_enabled` (default 1) — baru 1.0.54 |
| `autopay` | Kartu Bayar Otomatis di Saldo (§16) | `wallet_enabled` + tabel saldo — baru 1.0.54 |
| `quality` | Kartu & layar Kualitas Koneksi (§17) | fitur kualitas koneksi aktif — baru 1.0.56 |
| `prepaid` | Kartu & layar Paket Prabayar (§18) | fitur prabayar aktif **dan** pelanggan prabayar — baru 1.0.56 |
| `fup` | Kartu & layar Kuota (FUP) & Night Boost (§21) | fitur FUP aktif **dan** paket pelanggan punya aturan kuota / malam — baru 1.0.58 |
| `loyalty` | Kartu & layar Poin Loyalitas (§22) | fitur poin loyalitas aktif — baru 1.0.58 |
| `bank_transfer` | Kartu Transfer Bank di detail tagihan (§23) | fitur mutasi bank aktif + minimal satu rekening — baru 1.0.58 |

Kunci tambahan: `notif_poll_minutes` (int, ≥ 15) — interval polling feed notifikasi (§14).

`signup_url` null bila pendaftaran online ditutup. `company.code` = perusahaan token (`a`/`b`).

---

## 14. Notifikasi HP — feed polling (token) — baru 1.0.53

Aplikasi pelanggan tidak memakai Firebase. Notifikasi sistem Android dibuat sendiri oleh aplikasi dari feed ini:
WorkManager berkala (tiap `poll_minutes`, minimal 15 menit) + saat aplikasi dibuka.
Push FCM tetap dikirim server bila `fcm_service_account_json` diisi (aplikasi lama), feed tidak bergantung padanya.

### GET /notifikasi/feed?after_id=N
Throttle: limiter `pelanggan-app-read` (30/menit per pelanggan).
```json
{ "success": true, "enabled": true, "poll_minutes": 15, "latest_id": 123, "unread_count": 2, "has_more": false,
  "data": [
    { "id": 120, "type": "invoice_created", "title": "Tagihan Baru", "body": "Tagihan INV-2611-0001 telah diterbitkan.",
      "url": "https://billing.example/pelanggan/tagihan", "read": false, "created_at": "2026-11-24T08:00:00+07:00",
      "target": { "screen": "invoice", "id": 4512 } } ] }
```
- `data` = notifikasi milik pemilik token dengan `id > after_id`, **maks 20, urut id naik**. `has_more:true` → ada
  lebih banyak; panggil lagi dengan `after_id` = id terakhir yang diterima.
- **Tanpa `after_id`** (instal pertama / login ulang) → `data: []`, hanya `latest_id` (supaya HP tidak dibanjiri notifikasi lama).
  Simpan `latest_id` (boleh 0) dan kirim sebagai `after_id` pada polling berikutnya; setelah menampilkan data,
  simpan id terbesar yang diterima. `after_id` bukan angka dianggap tidak dikirim.
- `latest_id` / `unread_count` dihitung dari seluruh notifikasi pelanggan (tidak terpengaruh `after_id`).
- `enabled:false` (saklar `customer_notif_enabled` = 0, atau tabel belum ada) → `data` selalu kosong; jangan tampilkan notifikasi.
- `poll_minutes` dari setting `customer_notif_poll_minutes` (default 15, minimal 15).
- `target.screen` menentukan layar yang dibuka saat notifikasi diketuk; `target.id` boleh `null` (buka daftar/beranda layar itu).
  Nilai tak dikenal aplikasi → buka daftar notifikasi.

| `target.screen` | Layar | `target.id` |
|---|---|---|
| `invoice` | Detail tagihan (§3) | id invoice (`GET /invoices/{id}`) / null |
| `ticket` | Tiket (§4) | id tiket / null (notifikasi tiket saat ini null → buka daftar tiket) |
| `wallet` | Saldo (§8) | id top up (info) / null |
| `boost` | Speed Boost (§7) | id customer boost (info) |
| `contract` | Kontrak (§9) | id kontrak (info) — `url` = link tanda tangan |
| `outage` | Info gangguan (§10) | id insiden |
| `upgrade` | Ubah paket & cuti (§6) | id pengajuan ubah paket / cuti (info) |
| `announcement` | Pengumuman / promo | null |
| `notifications` | Daftar notifikasi (§2) | null |
| `chat` | Chat CS (§15) | null — baru 1.0.54 |
| `quality` | Kualitas Koneksi (§17) | null — baru 1.0.56 |
| `prepaid` | Paket Prabayar (§18) | null — baru 1.0.56 |

| `type` | Kapan | `target.screen` |
|---|---|---|
| `invoice_created` | Tagihan baru terbit | `invoice` |
| `invoice_paid` | Tagihan lunas | `invoice` |
| `progress_added`, `ticket_updated` | Update / status tiket | `ticket` |
| `outage_started` | Insiden gangguan baru (atau dibuka lagi) yang mengenai pelanggan | `outage` |
| `incident` | Update lanjutan insiden (tanpa push FCM) | `outage` |
| `outage_resolved` | Insiden selesai | `outage` |
| `boost_started` / `boost_ended` | Speed Boost aktif / berakhir atau dihentikan | `boost` |
| `package_change_approved` / `package_change_rejected` | Ubah paket disetujui / ditolak | `upgrade` |
| `hold_approved` / `hold_rejected` / `hold_ended` | Cuti disetujui / ditolak / selesai (layanan aktif lagi) | `upgrade` |
| `wallet_topup` | Top up saldo (gateway) berhasil | `wallet` |
| `wallet_payment` | Tagihan dibayar dari saldo | `invoice` |
| `wallet` | Mutasi saldo oleh admin (mis. top up kasir) | `wallet` |
| `contract_sent` | Kontrak dikirim / dikirim ulang untuk ditandatangani | `contract` |
| `chat_reply` | Balasan asisten/CS di Chat CS (§15) — baru 1.0.54 | `chat` |
| `autopay_low_balance` | Pengingat: bayar otomatis aktif tetapi saldo kurang untuk tagihan berikut (§16) — baru 1.0.54 | `wallet` |
| `quality_alert` | Koneksi sering putus / kualitas turun (§17) — baru 1.0.56 | `quality` |
| `prepaid_activated` / `prepaid_expiring` / `prepaid_expired` | Paket prabayar aktif / berakhir besok (H-1) / berakhir (§18) — baru 1.0.56 | `prepaid` |
| `ticket_tech_otw` / `ticket_tech_arrived` | Teknisi berangkat (dengan ETA) / tiba di lokasi (§20) — baru 1.0.56 | `ticket` (id tiket) |
| tipe lain (mis. `survey`) | — | diturunkan dari tipe, default `notifications` |

Notifikasi lama (sebelum 1.0.53) tidak punya kolom target → diturunkan dari `type`/`url`.

**Saklar server** (tabel `settings`, default `1`): `customer_notif_enabled` (master) dan
`customer_notif_<type>_enabled` per tipe (mis. `customer_notif_outage_started_enabled=0`).
**Anti-duplikat**: tipe + target sama untuk pelanggan yang sama dalam 10 menit tidak dibuat lagi
(target tanpa id: hanya bila isi pesannya juga sama). Implementasi: `App\Support\Features\CustomerNotifier`.

Pemetaan insiden → pelanggan memakai snapshot `incident_customers` (dihitung dari area zona/POP/OLT/ODC/ODP
atau seluruh jaringan saat insiden dibuat/diubah/dibuka lagi). Pelanggan yang ditambahkan ke area setelah snapshot
tidak mendapat notifikasi sampai snapshot dihitung ulang (insiden diedit / dibuka lagi), tetapi tetap melihat insiden di `GET /gangguan`.

---

## 15. Chat CS (token) — baru 1.0.54

Chat pelanggan ↔ CS langsung dari aplikasi. Pesan disimpan di CS Online billing (tabel `whatsapp_conversations`
dengan `channel = 'app'`, `whatsapp_messages`), jadi CS membalas dari menu **CS Online** yang sama dengan WhatsApp.
Jawaban otomatis dibuat oleh **MyAssistant** (relay, lihat `docs/chat-aplikasi-myassistant.md`) atau AI billing,
sesuai setting `cs_app_ai_engine`. Tampilkan menu hanya bila `GET /app-config` → `features.chat = true`.

### GET /chat?after_id=N
```json
{ "success": true, "enabled": true, "poll_seconds": 4,
  "conversation": { "id": 12, "status": "open", "mode": "ai", "assistant_name": "MyAssistant", "agent_name": null },
  "unread": 0, "latest_id": 120,
  "messages": [
    { "id": 118, "from": "me", "sender_name": "Ahmad", "text": "Internet saya lambat", "created_at": "2026-11-24T09:00:00+07:00" },
    { "id": 119, "from": "ai", "sender_name": "MyAssistant", "text": "Baik, saya cek dulu ya...", "created_at": "..." } ] }
```
- **Tanpa `after_id`** → 50 pesan terakhir (urut id naik). Dengan `after_id` → hanya pesan `id > after_id`.
  Polling tiap `poll_seconds` selama layar chat terbuka; simpan `latest_id` sebagai `after_id` berikutnya.
- Memanggil endpoint ini **menandai balasan sebagai terbaca** (`unread` = balasan yang belum dibaca sebelum panggilan).
- `conversation` `null`/`id:null` bila pelanggan belum pernah chat — tampilkan sapaan (`cs_app_greeting`) dan kolom ketik.
- `from`: `me` (pelanggan) · `ai` (asisten) · `agent` (CS manusia, nama di `sender_name`) · `system` (info, mis. "Permintaan diteruskan ke CS…").
- `mode`: `ai` = dijawab asisten · `waiting` = sudah minta CS, menunggu balasan · `agent` = CS manusia sudah membalas
  (`agent_name` terisi). `status`: `open | closed` — pesan baru pada percakapan `closed` membukanya lagi.
- Fitur mati (`cs_app_chat_enabled = 0`) → `{ "success": true, "enabled": false }` (sembunyikan menu).

### POST /chat
Body `{ "text": "..." }` (1–2000 karakter). Limiter bernama `pelanggan-chat` (20/menit per pelanggan).
```json
{ "success": true, "message": { "id": 121, "from": "me", "sender_name": "Ahmad", "text": "...", "created_at": "..." } }
```
Balasan asisten/CS **tidak** ada di respons ini — datang lewat polling `GET /chat`. 403 bila fitur mati, 422 teks kosong/terlalu panjang, 429 terlalu cepat.

### POST /chat/cs
Minta bicara dengan CS manusia. AI dimatikan untuk percakapan itu, server menambah pesan `system`
"Permintaan diteruskan ke CS…" dan memberi notifikasi ke CS. Respons `{ "success": true, "conversation": { ...seperti di atas, "mode": "waiting" } }`.
CS juga bisa mengambil alih tanpa diminta; asisten sendiri dapat meneruskan ke CS (handoff) bila tidak bisa menjawab.

### Notifikasi
Balasan asisten/CS saat aplikasi tidak sedang di layar chat dikirim ke feed (§14) dengan `type: "chat_reply"`,
`target: { "screen": "chat", "id": null }` → ketuk membuka layar Chat CS.

---

## 16. Bayar Otomatis (token) — baru 1.0.54

Bayar otomatis = **potong saldo** (§8) untuk tagihan baru. Tidak ada auto-debit kartu/e-wallet (gateway tidak
mendukung tokenisasi); kartu, e-wallet, QRIS dan VA dipakai untuk **isi saldo** lewat `POST /saldo/topup` (DOKU Checkout).
Saldo dipotong saat tagihan terbit (bila `wallet_autopay_on_issue` aktif) dan oleh job harian `wallet:autopay` pukul 07.00.
Tampilkan kartu bila `features.autopay = true` dan endpoint di bawah tidak 404 (server lama).

### GET /saldo/auto-bayar
```json
{ "success": true, "enabled": true, "auto_pay": true, "balance": 50000,
  "next_invoice": { "id": 4512, "number": "INV-2612-0001", "amount": 166500, "due_date": "2026-12-10" },
  "shortfall": 116500,
  "pay_day_info": "Saldo dipotong otomatis saat tagihan terbit dan setiap pagi pukul 07.00",
  "history": [ { "invoice_number": "INV-2611-0001", "amount": 166500, "paid_at": "2026-11-01T07:00:12+07:00" } ] }
```
- `enabled` = fitur saldo aktif di server (`false` → sembunyikan kartu); `auto_pay` = pilihan pelanggan (kolom `customer_wallets.auto_pay`).
- `next_invoice` = tagihan belum lunas tertua, atau **estimasi** tagihan periode berikut (`id`/`number` boleh `null`); `null` bila tidak ada.
- `shortfall` = kekurangan saldo untuk `next_invoice` (0 = cukup). Aplikasi menawarkan "Isi Saldo" dengan nominal ini (dibulatkan & dibatasi `topup.min`–`max`).
- `history` = 5 pembayaran tagihan terakhir dari saldo.

### POST /saldo/auto-bayar
Body `{ "enabled": true|false }` → `{ "success": true, "auto_pay": true, "summary": { ...bentuk sama dengan GET } }`.
Limiter `pelanggan-app-write`. Fitur mati → 404 `{success:false, enabled:false}`. Setelah berhasil, aplikasi memuat ulang
`GET /saldo` dan `GET /saldo/auto-bayar` (saldo/tagihan bisa berubah bila server langsung memproses tagihan menunggak).

### Notifikasi
- `autopay_low_balance` — pengingat saldo kurang untuk tagihan berikut saat bayar otomatis aktif; `target: { "screen": "wallet", "id": null }`.
- Pembayaran otomatis yang berhasil tetap `wallet_payment` (target `invoice`).

---

## 17. Kualitas Koneksi (token) — baru 1.0.56

Ringkasan kualitas internet pelanggan dari akuntansi RADIUS (sesi, putus-sambung, pemakaian). Tampilkan kartu
Beranda & layar hanya bila `app-config.features.quality = true`. Limiter `pelanggan-app-read`.

### GET /kualitas
```json
{ "success": true, "enabled": true,
  "status": "online", "online_since": "2026-11-28T06:12:00+07:00",
  "score": 86, "label": "Sangat baik",
  "disconnects_7d": 2, "uptime_pct_7d": 99.4,
  "usage_7d": [ { "date": "2026-11-28", "download_bytes": 5368709120, "upload_bytes": 536870912 } ],
  "tips": [ "Letakkan modem di tempat terbuka, jauh dari dinding tebal." ],
  "open_incident": { "id": 31, "title": "Gangguan kabel FO area Sukamaju" } }
```
- `status`: `online | offline | unknown`; `online_since` hanya berarti saat `online` (boleh `null`).
- `score` 0–100 atau `null` (belum ada data); `label`: `Sangat baik | Baik | Cukup | Buruk | Belum ada data`.
- `uptime_pct_7d` float atau `null`. `usage_7d` = per hari (7 entri, urut tanggal naik; boleh kosong).
- `open_incident` = insiden gangguan aktif yang mengenai pelanggan (`null` bila tidak ada) → aplikasi menampilkan banner
  ke layar Info gangguan (§10).
- Fitur mati → `{ "success": true, "enabled": false }` (aplikasi menyembunyikan kartu & menampilkan pesan di layar).

### Notifikasi
`quality_alert` — koneksi sering putus / kualitas turun; `target: { "screen": "quality", "id": null }`.

---

## 18. Paket Prabayar (token) — baru 1.0.56

Pelanggan prabayar membeli masa aktif internet dari **saldo** (§8). Tampilkan kartu Beranda & layar hanya bila
`app-config.features.prepaid = true` (fitur aktif **dan** pelanggan berjenis prabayar).

### GET /prabayar
```json
{ "success": true, "enabled": true, "is_prepaid": true,
  "active": { "product_name": "Harian 20 Mbps", "speed": "20 Mbps",
              "started_at": "2026-11-27T10:00:00+07:00", "expires_at": "2026-11-30T10:00:00+07:00", "days_left": 2 },
  "balance": 75000,
  "products": [ { "id": 3, "name": "Mingguan 20 Mbps", "speed": "20 Mbps", "days": 7, "price": 35000 } ] }
```
- `active` `null` = tidak ada masa aktif (internet tidak aktif). `days_left` = sisa hari (int); aplikasi menampilkan
  hitung mundur dari `expires_at`.
- `enabled:false` → sembunyikan menu; `is_prepaid:false` → pelanggan pascabayar (tidak bisa membeli).

### POST /prabayar/beli
Body `{ "product_id": 3 }` → potong saldo, aktifkan/perpanjang masa aktif. Limiter `pelanggan-app-write`.
```json
{ "success": true, "message": "Paket Mingguan 20 Mbps aktif sampai 6 Des 2026 10.00", "active": { "...": "seperti di atas" } }
```
Saldo kurang → **422** `{ "success": false, "message": "Saldo kurang Rp 10.000", "shortfall": 10000 }` → aplikasi
menampilkan pesan + tombol **Isi Saldo** (layar Saldo §8). Setelah berhasil aplikasi memuat ulang `GET /prabayar`.

### Notifikasi
`prepaid_activated` (paket aktif), `prepaid_expiring` (H-1 sebelum berakhir), `prepaid_expired` (berakhir) —
`target: { "screen": "prepaid", "id": null }`.

---

## 19. Perangkat: perangkat tersambung & sinyal fiber (token) — baru 1.0.56

Perluasan `GET /device` (§5). Kunci **opsional** (tidak ada kunci yang dihapus); aplikasi lama mengabaikannya.
```json
{ "success": true, "device": { "...": "seperti §5" },
  "hosts": [ { "name": "Redmi-Note-12", "mac": "aa:bb:cc:dd:ee:ff", "ip": "192.168.1.5", "interface": "wifi", "active": true } ],
  "optical": { "rx_power_dbm": -19.5, "tx_power_dbm": 2.1, "status": "normal" } }
```
- `hosts` boleh `[]` (tidak ada perangkat) — `interface`: `wifi | lan`; `name` kosong → aplikasi menulis "Perangkat tanpa nama".
- `optical` `null` bila data tidak tersedia; `status`: `normal | lemah | kritis | unknown`.
- Aplikasi 1.3.0 menerima kedua kunci di akar respons maupun di dalam objek `device`; tidak ada / `null` → bagian disembunyikan.

---

## 20. Tiket: info teknisi & kedatangan (token) — baru 1.0.56

Perluasan `GET /tickets/{id}` (§4) — dan item `GET /tickets` bila tersedia:
```json
"technician": { "name": "Budi", "phone": "62812...", "status": "on_the_way",
                "eta_minutes": 25, "on_the_way_at": "2026-11-28T09:40:00+07:00" }
```
- `null` bila belum ada teknisi. `status`: `assigned` (Ditugaskan) · `on_the_way` (Menuju lokasi) · `arrived` (Tiba) ·
  `working` (Dikerjakan) · `done` (Selesai). `eta_minutes` hanya berarti saat `on_the_way` (boleh `null`).
- Aplikasi menampilkan kartu teknisi (nama, status, "Perkiraan tiba ±N menit", tombol Telepon `tel:` & WhatsApp
  `https://wa.me/<phone>`); selama `assigned`/`on_the_way` detail tiket dimuat ulang tiap menit.

### Notifikasi
`ticket_tech_otw` (teknisi berangkat, isi pesan memuat ETA) dan `ticket_tech_arrived` (teknisi tiba) —
`target: { "screen": "ticket", "id": <id tiket> }`. Aplikasi memakai kanal notifikasi "Kedatangan Teknisi" (prioritas tinggi).

---

## 21. Kuota (FUP) & Night Boost (token) — baru 1.0.58

Batas pemakaian bulanan per paket (lewat kuota → kecepatan diturunkan) dan jam malam dengan kecepatan lebih tinggi
(opsional tidak dihitung kuota). Tampilkan kartu Beranda & layar **Kuota & Night Boost** hanya bila
`app-config.features.fup = true` (fitur aktif **dan** paket pelanggan punya aturan FUP atau malam). Aplikasi 1.4.0.

### GET /fup
Limiter `pelanggan-app-read`.
```json
{ "success": true, "enabled": true, "has_fup": true,
  "period": { "start": "2026-11-01T00:00:00+07:00", "end": "2026-11-30T23:59:59+07:00" },
  "quota_gb": 300, "used_gb": 245.6, "extra_gb": 50,
  "throttled": false, "normal_speed": "20 Mbps", "throttle_speed": "5 Mbps",
  "night": { "start": "23:00", "end": "06:00", "speed": "40 Mbps", "uncounted": true, "active_now": false },
  "topups": [ { "id": 2, "name": "Kuota +50 GB", "gb": 50, "price": 25000, "days": 30 } ] }
```
- `quota_gb` `null` = tanpa batas kuota (paket hanya punya aturan malam); kuota total = `quota_gb + extra_gb`
  (`extra_gb` = kuota tambahan hasil top up periode ini). Aplikasi menampilkan bar `used_gb / (quota_gb + extra_gb)`
  (kuning ≥ 80 %, merah saat `throttled`).
- `throttled: true` → aplikasi menampilkan "Kecepatan diturunkan" dengan `throttle_speed`.
- `night` `null` bila paket tanpa Night Boost. `active_now` = jam malam sedang berlaku (badge "Aktif").
- `has_fup:false` dan `night:null` → layar menampilkan "Paket Anda tidak memakai batas kuota".
- Fitur mati → `{ "success": true, "enabled": false }`; 404/403 (server lama) diperlakukan sama.

### POST /fup/topup
Body `{ "topup_id": 2 }` → potong saldo (§8), tambah kuota, kembalikan kecepatan normal bila sedang diturunkan.
Limiter `pelanggan-app-write`.
```json
{ "success": true, "message": "Kuota +50 GB aktif", "fup": { "...": "sama dengan GET /fup" } }
```
Saldo kurang → **422** `{ "success": false, "message": "Saldo kurang Rp 10.000", "shortfall": 10000 }` → aplikasi
menampilkan pesan + tombol **Isi Saldo**. Setelah berhasil aplikasi memuat ulang `GET /fup`.

### Notifikasi
`fup_warning` (pemakaian 80 %), `fup_throttled` (kuota habis, kecepatan diturunkan), `fup_topup` (kuota tambahan aktif) —
`target: { "screen": "fup", "id": null }`. Kanal notifikasi aplikasi: Tagihan & Pembayaran.

---

## 22. Poin Loyalitas (token) — baru 1.0.58

Poin dari bayar tepat waktu, bayar otomatis, referal berhasil, dan lama berlangganan; ditukar dengan saldo,
voucher Speed Boost, atau potongan tagihan. Tampilkan kartu Beranda & menu Akun **Poin Loyalitas** hanya bila
`app-config.features.loyalty = true`. Aplikasi 1.4.0.

### GET /poin
Limiter `pelanggan-app-read`.
```json
{ "success": true, "enabled": true, "balance": 1250,
  "expiring": { "points": 200, "at": "2026-12-31T23:59:59+07:00" },
  "history": [ { "date": "2026-11-05T10:12:00+07:00", "points": 10, "description": "Bayar tepat waktu (INV-2026-11-0012)" },
               { "date": "2026-10-20T09:00:00+07:00", "points": -500, "description": "Tukar: Saldo Rp 25.000" } ],
  "rewards": [ { "id": 1, "name": "Saldo Rp 25.000", "points": 500, "type": "saldo", "value": 25000,
                 "description": "Saldo langsung masuk ke akun" } ],
  "rules": [ "Bayar tepat waktu +10 poin", "Bayar otomatis +5 poin" ] }
```
- `expiring` `null` bila tidak ada poin yang akan kedaluwarsa; selain itu aplikasi menampilkan peringatan.
- `history[].points` positif = masuk, negatif = ditukar / kedaluwarsa (urut terbaru dulu).
- `rewards[].type`: `saldo` (nilai Rupiah ke saldo §8) · `boost` (voucher Speed Boost §7) · `invoice_discount`
  (potongan tagihan berikutnya, nilai Rupiah). Tombol **Tukar** nonaktif bila `balance < points`.
- Fitur mati → `{ "success": true, "enabled": false }`; 404/403 diperlakukan sama.

### POST /poin/tukar
Body `{ "reward_id": 1 }`. Limiter `pelanggan-app-write`.
```json
{ "success": true, "message": "Saldo Rp 25.000 masuk ke akun Anda", "balance": 750 }
```
Poin kurang → **422** `{ "success": false, "message": "Poin kurang 250" }` (aplikasi menampilkan pesan lalu memuat ulang).

### Notifikasi
`poin_earned` (poin bertambah) — `target: { "screen": "poin", "id": null }`. Kanal: Info & Promo.

---

## 23. Transfer bank dengan kode unik (token) — baru 1.0.58

Pembayaran transfer manual ke rekening perusahaan dengan **nominal unik** (sisa tagihan + kode 1..999) yang
dicocokkan otomatis dari mutasi bank. Aplikasi 1.4.0 menampilkan kartu **Transfer Bank** di detail tagihan
(di bawah pilihan bayar, hanya untuk tagihan yang belum lunas) bila `app-config.features.bank_transfer = true`.

### GET /invoices/{id}/transfer
Jalur mengikuti endpoint tagihan aplikasi (`/invoices/{id}`, `/invoices/{id}/pay`, …). Aplikasi 1.4.0 juga menerima
`GET /tagihan/{id}/transfer` bila jalur pertama 404. Limiter `pelanggan-app-read`; tagihan milik pelanggan lain → 404.
```json
{ "success": true, "enabled": true, "invoice_id": 812,
  "amount": 150123, "unique_code": 123,
  "accounts": [ { "bank": "BCA", "number": "1234567890", "name": "PT Contoh Net" } ],
  "expires_at": "2026-12-05T23:59:59+07:00",
  "note": "Pembayaran terverifikasi otomatis maks. 15 menit setelah transfer." }
```
- `amount` = nominal transfer **persis** (sudah termasuk `unique_code`). Aplikasi menyorot 3 digit terakhir, tombol
  **Salin** nominal (angka saja, mis. `150123`) dan **Salin** nomor rekening (tanpa spasi/strip).
- `expires_at` boleh `null` (kode unik tidak kedaluwarsa). `note` opsional, ditampilkan apa adanya.
- `accounts` kosong / fitur mati → `{ "success": true, "enabled": false }` → kartu tidak tampil; 404/403 sama.
- Tombol "Saya sudah transfer — cek status" memakai `GET /invoices/{id}/payment-status` (§3).

### Notifikasi
`payment_matched` — transfer dicocokkan otomatis dan tagihan lunas; `target: { "screen": "invoice", "id": <id tagihan> }`
(layar detail tagihan, kanal Tagihan & Pembayaran).

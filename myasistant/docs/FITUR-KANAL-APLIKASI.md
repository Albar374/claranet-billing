# Kanal "Aplikasi Pelanggan"

Chat yang diketik pelanggan di aplikasi Android dijawab oleh mesin bot yang
**sama** dengan WhatsApp: aturan kata kunci, agen/persona, alat billing,
ingatan percakapan, ambil-alih manual, dan eskalasi supervisor. Bedanya hanya
jalur masuk dan keluar: pesan datang dari billing, balasan dikirim balik ke
billing (bukan ke WhatsApp).

```
Aplikasi ──► Billing ──POST /api/v1/inbound──► MyAssistant (bot)
Aplikasi ◄── Billing ◄──POST /api/integrasi/chat/balas── MyAssistant
```

## Cara kerja

- Semua chat aplikasi berada di bawah **perangkat virtual** `app`
  ("Aplikasi Pelanggan", status `app`). Perangkat ini dibuat otomatis saat pesan
  aplikasi pertama masuk, tidak pernah tersambung ke WhatsApp, dan tidak dipakai
  oleh pemilih "perangkat terhubung" mana pun.
- Satu chat per pelanggan, JID sintetis stabil `app-<company>-<customer_id>@app`
  (mis. `app-a-95@app`). Identitas billing (company, customer_id, customer_code,
  conversation_id, phone, nama, id pesan terakhir) disimpan di tabel
  `app_chats` (migrasi baru, hanya tabel tambahan).
- Pelanggan sudah login di aplikasi, jadi **tidak ada verifikasi** OTP/ID:
  bot langsung menganggapnya pelanggan terverifikasi (`nomor_terdaftar`) untuk
  layanan yang dipakai login. Bila billing bisa dihubungi, data lengkapnya diambil
  lewat pencarian nomor (`phone`), tetapi hanya layanan dengan id/kode yang sama
  yang dipakai. Alat billing tetap di-scope lewat `X-Pengirim` = `phone`.
- Chat aplikasi selalu memakai jalur **pelanggan** (tidak pernah mode owner,
  supervisor, atau petugas, walau nomornya kebetulan terdaftar sebagai staf).
- Pesan masuk disimpan seperti pesan WA (source `incoming`), tampil di Kotak
  Masuk dengan label **Aplikasi**, lalu diserahkan ke `Engine.HandleIncoming`.

## Endpoint (auth API key gateway: `X-API-Key` / Bearer)

`POST /api/v1/inbound`

```json
{"channel":"app","company":"a","conversation_id":12,"customer_id":95,
 "customer_code":"PGT-095","phone":"62812…","name":"Ahmad","text":"…","message_id":118}
```

- `202 {"accepted":true,"chat_id":34}` — diproses di latar belakang.
- Pesan yang sama dikirim ulang (company + message_id sama):
  `202 {"accepted":true,"chat_id":34,"duplicate":true}`, tidak dijawab dua kali.
- `422` validasi (channel bukan `app`, company kosong, customer_id ≤ 0, text
  kosong / > 4096 karakter), `400` JSON rusak, `401` API key salah,
  `503` kanal dimatikan (`appchat.enabled=false`) → billing memakai fallback.
- Angka boleh dikirim sebagai string (`"95"`) dan field tambahan diabaikan.

`POST /api/v1/inbound/mode`

```json
{"channel":"app","company":"a","conversation_id":12,"customer_id":95,"mode":"manual"}
```

- `manual` (juga `agent`/`takeover`/`waiting`): chat diambil alih CS billing,
  bot berhenti menjawab tanpa batas waktu (`takeover_by = cs-aplikasi`).
- `auto` (juga `ai`): dikembalikan ke bot.
- Selalu `200 {"ok":true,"mode":"…","chat_id":34|null,"applied":true|false}`;
  chat yang belum pernah ada → `applied:false` (best-effort, bukan error).

## Balasan ke billing

`POST {billing.base_url}/api/integrasi/chat/balas`, header `X-Service-Key`
(`billing.service_key`) dan `X-Company: a|b`:

```json
{"conversation_id":12,"customer_id":95,"text":"…","source":"ai|rule|manual",
 "sender_name":"MyAssistant","handoff":false,"reply_to":118,"external_id":"ma-<id pesan MA>"}
```

- Dikirim oleh sender multipleks (`internal/appchat`): device `app` → billing;
  device lain → WhatsApp seperti biasa (perilaku WA tidak berubah).
- Retry singkat: 3 percobaan untuk gangguan jaringan / 5xx (4xx tidak diulang).
  Pesan keluar disimpan dulu (status `pending` → `sent` / `failed`), jadi
  kegagalan terlihat di Kotak Masuk. `external_id` membuat pengulangan aman.
- `source`: `ai` / `rule` apa adanya; balasan admin di dashboard MA → `manual`
  dengan `sender_name` = nama tampilan admin; pesan sistem bot (pengumuman
  maintenance, balasan supervisor yang diteruskan bot) → `ai`.
- Indikator mengetik = no-op. Kirim lokasi / media / sunting pesan ke chat
  aplikasi ditolak dengan `409` dan pesan jelas.
- **Handoff**: bila pipeline memutuskan eskalasi (pelanggan minta manusia,
  jawaban dibuang, batas alat, pertanyaan berulang, AI meminta), bot
  mengirim callback `handoff:true` dengan `text` kosong dan menghentikan AI
  chat itu (takeover dengan batas minimal supervisor). Supervisor WA tetap
  diberi tahu seperti biasa bila eskalasi supervisor aktif — pesannya dikirim
  lewat perangkat WhatsApp yang terhubung.

## Pengaturan (tabel settings MA, semua opsional)

| Kunci | Bawaan | Arti |
|---|---|---|
| `appchat.enabled` | `true` | `false` → `/api/v1/inbound` menjawab 503 |
| `appchat.debounce_ms` | `1500` | jeda gabung gelembung untuk chat aplikasi (WA tetap `bot.debounce_ms`) |
| `appchat.assistant_name` | `MyAssistant` | `sender_name` untuk balasan bot |
| `appchat.wa_device_id` | kosong | perangkat WA pembawa pesan ke nomor HP (eskalasi supervisor) dari chat aplikasi; kosong = perangkat WA terhubung pertama |

Yang perlu disiapkan: `billing.base_url` + `billing.service_key` (sudah ada untuk
integrasi billing) dan satu API key gateway (menu Pengaturan → API key) yang
diisikan ke billing sebagai `myassistant_api_key`.

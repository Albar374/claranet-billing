# Chat Aplikasi ⇄ MyAssistant (relay) — 1.0.54

Pelanggan bisa chat CS langsung dari aplikasi Android (menu **Chat CS**). Percakapan disimpan di
**CS Online billing** (sama dengan WhatsApp, ditandai `whatsapp_conversations.channel = 'app'`), sedangkan
jawaban otomatis dibuat oleh **MyAssistant** — bot yang sama dengan CS WhatsApp — sehingga pengetahuan,
aturan, dan alat billing (`/api/integrasi/*`) yang dipakai bot WA juga berlaku untuk chat aplikasi.
Billing hanya **meneruskan** pesan (relay); MyAssistant tidak perlu WhatsApp untuk kanal ini.

API aplikasi: `docs/api-aplikasi-pelanggan.md` §15. API alat billing untuk bot: `docs/integrasi-myasistant.md`.

## Arsitektur

```
 Aplikasi pelanggan                 BILLING (Laravel)                          MyAssistant (Go)
 ──────────────────                 ─────────────────                          ────────────────
 POST /api/pelanggan/chat ───────▶  simpan pesan "in" (channel app)
                                    │
                                    ├─ engine = myassistant ──(async job)──▶  POST {myassistant_base_url}/api/v1/inbound
                                    │                                          X-API-Key: {myassistant_api_key}
                                    │                                          {"channel":"app","company":"a",
                                    │                                           "conversation_id":12,"customer_id":95,
                                    │                                           "phone":"62812..","text":"..",
                                    │                                           "message_id":118}
                                    │                                          ◀── 202 {"accepted":true,"chat_id":34}
                                    │
                                    │                                          pipeline AI pelanggan (sama dgn WA):
                                    │                                          alat billing via /api/integrasi/* ◀──┐
                                    │                                                                                │
                                    │  POST {billing.base_url}/api/integrasi/chat/balas  ◀──────────────────────────┘
                                    │  X-Service-Key, X-Company: a
                                    │  {"conversation_id":12,"text":"..","source":"ai",
                                    │   "handoff":false,"reply_to":118,"external_id":"ma-.."}
                                    ▼
                                    simpan pesan "out" (idempoten per external_id)
                                    + notifikasi feed type chat_reply
 GET /api/pelanggan/chat ◀────────  (polling tiap poll_seconds)
   ?after_id=N

 CS Online (web admin) ───────────▶ CS membalas / ambil alih → AI dimatikan untuk percakapan itu
                                    └─(best-effort)──────────────────────▶  POST {base}/api/v1/inbound/mode
                                                                             {"mode":"manual"|"auto", ...}
```

- **Billing → MyAssistant** dijalankan asinkron (job / setelah respons) dengan timeout 10 detik, jadi
  `POST /chat` pelanggan tidak menunggu bot.
- **MyAssistant → Billing**: balasan dikirim ke `/api/integrasi/chat/balas` dengan kunci layanan yang sama
  dengan integrasi alat (`X-Service-Key` = setting MA `billing.service_key` = setting billing
  `integrasi_service_key`). Balasan ganda dengan `external_id` yang sama diabaikan.
- **Status mode** (`/api/v1/inbound/mode`) memberi tahu MyAssistant bahwa CS manusia mengambil alih
  (`manual`) atau mengembalikan ke asisten (`auto`), supaya bot tidak ikut menjawab.

## Setup

1. **MyAssistant terhubung ke billing** (sekali, mungkin sudah dilakukan untuk bot WA):
   di billing buka **Pengaturan › Integrasi › MyAsistant**, buat **Kunci Layanan**; di dashboard MyAssistant
   isi URL billing dan **Kunci Integrasi** dengan kunci tersebut. Tanpa ini MyAssistant tidak bisa mengirim
   balasan ke billing maupun memakai alat billing.
2. **Buat API key di dashboard MyAssistant** (menu API / Kunci API gateway `/api/v1/*`). Salin kuncinya —
   biasanya hanya ditampilkan sekali.
3. Di billing buka **CS Online → Chat Aplikasi & MyAssistant**:
   - aktifkan **Chat di aplikasi** (`cs_app_chat_enabled`),
   - isi **URL MyAssistant** (`myassistant_base_url`, mis. `https://ma.contoh.id`, tanpa `/api/v1`) dan
     **API key** dari langkah 2 (`myassistant_api_key`, disimpan terenkripsi),
   - pilih **Mesin jawaban** (`cs_app_ai_engine`): `myassistant` (disarankan), `billing` (AI bawaan billing)
     atau `off` (hanya CS manusia),
   - opsional: **Sapaan awal** (`cs_app_greeting`) yang tampil saat pelanggan membuka chat pertama kali,
   - tekan **Tes koneksi** → billing memanggil `GET {base}/api/v1/status` dengan `X-API-Key`; harus berhasil.
4. Coba dari aplikasi: kirim pesan → balasan asisten muncul dalam beberapa detik; di CS Online percakapan
   tampil dengan penanda kanal aplikasi.

Bila `myassistant_base_url` + API key belum diisi, mesin default otomatis `billing`.

## Handoff ke CS manusia

Percakapan punya `mode`: `ai` (dijawab asisten) → `waiting` (menunggu CS) → `agent` (CS sudah membalas).

| Pemicu | Yang terjadi |
|---|---|
| Pelanggan menekan **Bicara dengan CS** (`POST /chat/cs`) | AI dimatikan untuk percakapan itu, pesan `system` "Permintaan diteruskan ke CS…", CS diberi notifikasi, mode `waiting` |
| MyAssistant tidak bisa menjawab / pelanggan minta manusia → balasan dengan `handoff: true` | sama seperti di atas (balasan bot tetap disimpan bila ada teks) |
| CS membalas dari CS Online | pesan `agent` (nama CS di `sender_name`), mode `agent`, MyAssistant diberi tahu `mode: manual` |
| CS mengembalikan ke asisten (saklar AI di CS Online) | AI aktif lagi, mode `ai`, MyAssistant diberi tahu `mode: auto` |

Selama AI mati, pesan pelanggan **tidak** diteruskan ke MyAssistant; hanya CS yang membalas.

## Fallback

- **MyAssistant tidak terjangkau / error / timeout** saat meneruskan pesan → billing tidak menghilangkan pesan:
  pesan tetap tersimpan di CS Online, lalu billing beralih ke AI billing (`CsAiService`) bila tersedia, atau
  menandai percakapan menunggu CS (mode `waiting`) dan memberi notifikasi CS. Pelanggan tetap bisa melihat
  pesannya terkirim.
- **Mesin `billing`** → jawaban dibuat AI bawaan billing (job `ProcessCsAiReply`), tanpa MyAssistant.
- **Mesin `off`** → tidak ada jawaban otomatis; semua pesan menunggu CS.
- **Fitur dimatikan** (`cs_app_chat_enabled = 0`) → `app-config` `features.chat = false`, menu Chat CS hilang
  di aplikasi, `GET /chat` → `enabled:false`, `POST` → 403. Alur CS WhatsApp dan bot WA MyAssistant tidak terpengaruh.
- **Server billing lama** (endpoint 404) → aplikasi menyembunyikan menu Chat CS dan tetap menampilkan kontak WhatsApp.

## Keamanan

- API key MyAssistant hanya disimpan di billing (terenkripsi) dan dikirim di header `X-API-Key`; tidak pernah
  dikirim ke aplikasi.
- Balasan dari MyAssistant hanya diterima lewat `/api/integrasi/*` dengan `X-Service-Key` yang valid, dan hanya
  untuk `conversation_id` ber-kanal `app` milik `customer_id` yang dikirim.
- Data pelanggan yang dikirim ke MyAssistant minimal: id percakapan, id/kode pelanggan, nomor HP, nama, teks pesan.

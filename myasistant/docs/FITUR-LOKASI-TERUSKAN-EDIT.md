# Fitur: berbagi lokasi, teruskan pesan, edit pesan (KONTRAK MENGIKAT)

Modul `github.com/ragil/myasistant`. Semua tanda tangan di bawah sudah final.
Jangan ganti nama, jangan menambah paket baru, jangan menyentuh berkas di luar
lingkup Anda.

Fakta whatsmeow yang sudah diverifikasi pada versi terpasang
`go.mau.fi/whatsmeow v0.0.0-20261017175727-b2b1e71d45e2`:

    (*Client).BuildEdit(chat types.JID, id types.MessageID, newContent *waE2E.Message) *waE2E.Message
    waE2E.LocationMessage{DegreesLatitude, DegreesLongitude *float64, Name, Address, URL *string,
                          IsLive *bool, AccuracyInMeters *uint32, Comment *string, ContextInfo *ContextInfo}
    waE2E.LiveLocationMessage ada juga (punya SequenceNumber, Caption)
    waE2E.ContextInfo{IsForwarded *bool, ForwardingScore *uint32, ...}
    Pesan edit yang masuk: evt.Info.Edit == types.EditAttributeMessageEdit.
      Id pesan asli diambil dari evt.RawMessage:
      RawMessage.GetEditedMessage().GetMessage().GetProtocolMessage().GetKey().GetID()
      dan isi barunya dari ...GetProtocolMessage().GetEditedMessage().
      Baca sendiri `UnwrapRaw` di types/events sebelum mengandalkan ini.
    Saat KITA mengirim edit, SendResponse.ID adalah id BARU, bukan id target.
      Jadi baris di database tetap memakai wa_message_id aslinya.

Keputusan desain yang mengikat:

* **Teruskan pesan tidak menyalin protobuf asli.** Isi pesan disusun ulang dari
  baris database: teks jadi teks, lokasi jadi lokasi. Media belum bisa
  diteruskan karena aplikasi ini memang belum mengunduh media, dan endpoint
  harus menolaknya dengan pesan yang jelas. Jangan menambah kolom blob.
* **Edit hanya untuk pesan sendiri dan hanya teks**, maksimal 15 menit setelah
  terkirim, sesuai batas WhatsApp.
* Metadata pesan disimpan sebagai satu kolom JSON `meta`, bukan kolom per
  atribut, supaya fitur berikutnya tidak perlu migrasi lagi.

---

## 1. internal/store (agen: backend)

Migrasi baru, ditambahkan sebagai elemen terakhir pada slice `migrations`:

    ALTER TABLE messages ADD COLUMN meta TEXT NOT NULL DEFAULT '';
    ALTER TABLE messages ADD COLUMN edited_at TEXT;

Tambahan pada `Message` di models.go:

    Meta     json.RawMessage `json:"meta,omitempty"`      // objek JSON, nil kalau kosong
    EditedAt *time.Time      `json:"edited_at,omitempty"`

Kunci yang dipakai di dalam `meta`, semuanya opsional:

    lat, lon        float64   koordinat
    name, address   string    label lokasi
    map_url         string    tautan peta dari pengirim, kalau ada
    live            bool      lokasi langsung
    accuracy        int       meter
    forwarded       bool      pesan hasil teruskan
    forward_score   int       berapa kali sudah diteruskan
    forward_from    string    nama chat asal, untuk ditampilkan di dashboard
    edited          bool      pernah disunting

Fungsi baru, semuanya dengan komentar dokumentasi:

    (*DB).MessageByID(ctx, id int64) (*Message, error)
    (*DB).MessageByWAID(ctx, deviceID, waID string) (*Message, error)
    (*DB).UpdateMessageBody(ctx, id int64, body string, editedAt time.Time) error
    (*DB).UpdateMessageBodyByWAID(ctx, deviceID, waID, body string, editedAt time.Time) error

`SaveMessage`, `scanMessage`, `msgCols` wajib ikut menulis dan membaca dua kolom
baru. `UpdateMessageBody` juga menyegarkan `chats.last_preview` kalau pesan itu
memang pesan terakhir di chat tersebut. Semua penulisan waktu lewat
`formatTime`, jangan `time.RFC3339Nano`.

## 2. internal/wa (agen: backend)

    // Location adalah titik yang dikirim atau diterima lewat WhatsApp.
    type Location struct {
        Latitude  float64 `json:"lat"`
        Longitude float64 `json:"lon"`
        Name      string  `json:"name"`
        Address   string  `json:"address"`
        URL       string  `json:"map_url"`
        Live      bool    `json:"live"`
        Accuracy  int     `json:"accuracy"`
    }

    func (m *Manager) SendLocation(ctx context.Context, deviceID, toJID string, loc Location, source string) (*store.Message, error)
    func (m *Manager) ForwardMessage(ctx context.Context, deviceID string, src *store.Message, toJID, source string) (*store.Message, error)
    func (m *Manager) EditMessage(ctx context.Context, deviceID, chatJID, waMessageID, newText string) error

Perilaku:

* `SendLocation` memvalidasi lintang pada rentang -90..90 dan bujur -180..180,
  menolak di luar itu dengan pesan Indonesia, menyimpan baris pesan dengan
  `media_type` `"location"`, `body` berisi label yang enak dibaca manusia, dan
  `meta` berisi koordinatnya. Broadcast sama seperti `SendText`.
* `ForwardMessage` menyusun ulang isi dari `src`: kalau `src.MediaType` adalah
  `"location"` kirim `LocationMessage` dari `src.Meta`, selain itu kirim teks
  `src.Body`. Tolak dengan error jelas kalau `src.Body` kosong dan bukan lokasi.
  Setiap pesan hasil teruskan memakai
  `ContextInfo{IsForwarded: true, ForwardingScore: skor lama + 1}` dan menyimpan
  `meta.forwarded = true`, `meta.forward_score`, `meta.forward_from` berisi nama
  chat asal.
* `EditMessage` memanggil `BuildEdit` dengan isi teks baru, lalu memanggil
  `db.UpdateMessageBodyByWAID`, lalu broadcast `realtime.EventMessage` dengan
  baris yang sudah diperbarui supaya dashboard langsung berubah.
* Jalur pesan masuk: `extractText` untuk `LocationMessage` dan
  `LiveLocationMessage` tetap mengembalikan teks yang ramah dibaca, tapi sekarang
  juga harus mengisi `meta`. Tambahkan fungsi
  `extractMeta(*waE2E.Message) map[string]any` yang mengembalikan koordinat
  lokasi dan status forwarded dari `ContextInfo`. Simpan hasilnya di
  `store.Message.Meta`.
* Pesan edit yang masuk, yaitu `evt.Info.Edit == types.EditAttributeMessageEdit`,
  tidak boleh disimpan sebagai pesan baru. Ambil id target dan isi barunya dari
  `evt.RawMessage` seperti dijelaskan di atas, panggil
  `db.UpdateMessageBodyByWAID`, broadcast pesan yang sudah diperbarui, lalu
  kembali tanpa memanggil `OnMessage`.

## 3. internal/httpapi (agen: api)

Rute baru, semuanya di dalam grup sesi yang sudah ada, dengan validasi dan pesan
error berbahasa Indonesia:

| Metode | Rute | Body | Balasan |
|---|---|---|---|
| POST | `/api/chats/{id}/location` | `{"lat":-6.2,"lon":106.8,"name":"Kantor","address":"Jl. Sudirman"}` | pesan yang tersimpan |
| POST | `/api/chats/{id}/forward` | `{"message_id":12,"targets":[3,7]}` | `{"sent":2,"failed":[{"chat_id":7,"error":"..."}],"messages":[...]}` |
| PATCH | `/api/messages/{id}` | `{"text":"isi baru"}` | pesan yang sudah diperbarui |

Aturan:

* `location`: tolak koordinat di luar rentang, tolak kalau perangkat belum
  terhubung lewat `wa.ErrNotConnected` yang sudah ditangani `fail`. Sama seperti
  kirim manual, panggil `bot.Takeover` kecuali body memuat `"keep_ai":true`.
* `forward`: `targets` adalah daftar id chat tujuan, maksimal 20, dan boleh
  memuat chat di perangkat lain. Satu tujuan gagal tidak membatalkan sisanya.
* `PATCH /api/messages/{id}`: tolak kalau pesan bukan `from_me`, kalau
  `media_type` tidak kosong, kalau teks kosong, atau kalau umur pesan lebih dari
  15 menit. Pesan errornya harus menyebut alasannya.
* Gateway luar dapat satu rute tambahan:
  `POST /api/v1/send-location` dengan body `{"device_id":"","to":"628...","lat":..,"lon":..,"name":"","address":""}`.

Perbarui `docs/API.md` untuk keempat rute itu.

## 4. web (agen: web)

* **Gelembung lokasi.** Kalau `meta.lat` dan `meta.lon` ada, gambar kartu lokasi
  di dalam gelembung: ikon peta, nama dan alamat kalau ada, koordinat dengan
  format enam desimal, dan tautan "Buka di peta" ke
  `https://www.google.com/maps?q=<lat>,<lon>` yang dibuka di tab baru dengan
  `rel="noopener"`. Lokasi langsung diberi label "Lokasi langsung".
* **Penanda teruskan.** Kalau `meta.forwarded` benar, tampilkan baris kecil
  "Diteruskan" di atas isi gelembung, dengan nama chat asal kalau ada.
* **Penanda sunting.** Kalau `edited_at` ada, tambahkan "disunting" di baris meta
  gelembung.
* **Kirim lokasi.** Tombol baru di composer di samping tombol Saran AI, ikon peta,
  membuka dialog dengan tiga cara isi: tempel tautan Google Maps lalu koordinat
  diurai otomatis, isi lintang dan bujur manual, atau tombol "Pakai lokasi saya"
  yang memakai `navigator.geolocation` dan menangani penolakan izin dengan toast
  yang sopan. Ada pratinjau koordinat sebelum kirim.
* **Menu aksi pesan.** Setiap gelembung punya tombol titik tiga yang muncul saat
  disorot atau difokuskan, berisi Salin teks, Teruskan, dan Edit. Edit hanya
  tampil untuk pesan sendiri yang berupa teks dan berumur di bawah 15 menit.
* **Dialog teruskan.** Daftar chat dengan kotak pencarian dan kotak centang,
  maksimal dua puluh tujuan, tombol kirim menampilkan jumlah tujuan terpilih.
* **Dialog edit.** Textarea berisi teks lama, hitung karakter, simpan lewat
  `PATCH /api/messages/{id}`, dan perbarui gelembung di tempat.
* Semua teks antarmuka berbahasa Indonesia. Jangan memakai `innerHTML` untuk data
  dari server. Harus tetap rapi pada lebar 390, 768, dan 1440 piksel, pada tema
  terang dan gelap. Menu aksi wajib bisa dipakai lewat papan ketik dan ditutup
  dengan Escape.

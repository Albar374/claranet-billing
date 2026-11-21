# MyAsistant — WhatsApp Gateway + Auto-Reply AI

Satu binary Go yang menggabungkan gateway WhatsApp (multi-device, tanpa browser),
mesin balasan otomatis berbasis AI 9Router, inbox operator realtime, penjadwal
pesan, dan laporan percakapan grup otomatis.

## Fitur

**Gateway WhatsApp**
- Multi perangkat: satu instance bisa memegang beberapa nomor sekaligus.
- Pairing lewat QR di dashboard atau lewat kode 8 digit dengan nomor telepon.
- Membaca pesan pribadi dan grup, menyimpan transkripnya, dan melacak status
  terkirim / sampai / dibaca.
- REST API `/api/v1` dengan API key untuk integrasi luar (n8n, Laravel, cron, dll).

**Balasan otomatis**
- Integrasi AI 9Router (kompatibel OpenAI) dengan persona/agen yang bisa diatur:
  model, system prompt, temperature, panjang riwayat, jeda balasan.
- Aturan kata kunci (contains / exact / prefix / regex) dengan prioritas, cakupan
  pribadi atau grup, dan opsi menghentikan AI.
- Pemicu grup opsional: bot hanya menjawab kalau pesan menyebut kata kunci tertentu.
- Variabel template `{{name}}`, `{{chat}}`, `{{time}}`, `{{date}}`.

**Inbox operator**
- Room chat realtime lewat WebSocket, balas manual atau minta draf ke AI.
- Judul chat: nama di billing kalau nomornya terdaftar, **nomor teleponnya**
  kalau belum terdaftar — dengan nama WhatsApp-nya tampil kecil di sebelahnya.
  Nama WhatsApp adalah apa pun yang diisi pemiliknya sendiri ("ayah", "~Budi"),
  jadi tidak bisa dicari di billing maupun ditelepon; nomornya bisa.
- Ambil alih percakapan dari AI dengan satu klik; otomatis kembali ke AI setelah
  jendela waktu yang diatur.
- Membalas langsung dari aplikasi WhatsApp di HP juga menghitung sebagai ambil
  alih: begitu ada manusia menjawab, bot berhenti menimpa percakapan itu.
- Ingatan percakapan: ringkasan singkat dan beberapa catatan per chat pribadi
  yang dibaca bot pada percakapan berikutnya, bisa dilihat, dikoreksi, dan
  dihapus dari panel Detail chat (`docs/FITUR-INGATAN-PERCAKAPAN.md`).
- Filter pribadi/grup/belum dibaca/AI/manual, pin, arsip, pencarian.
- Saringan perangkat diingat per peramban: Kotak Masuk dibuka kembali pada
  perangkat yang terakhir dipilih, dan permintaan pertamanya sudah tersaring.
  Perangkat yang sudah dihapus dilupakan sendiri, dan tautan `?chat=` — misalnya
  dari pesan eskalasi — selalu menang: saringannya mengikuti chat yang dibuka.
- Berbagi lokasi: pesan lokasi yang masuk tampil sebagai kartu peta, dan operator
  bisa mengirim titik lokasi dari tautan Google Maps, koordinat manual, atau
  lokasi perangkat sendiri.
- Teruskan pesan teks dan lokasi ke banyak chat sekaligus, termasuk ke chat di
  perangkat lain.
- Edit pesan sendiri dalam 15 menit pertama, mengikuti batas WhatsApp.

**Membaca gambar dan video**
- Foto yang dikirim pelanggan dikecilkan lalu ikut dikirim ke model (`ai.vision`),
  dengan aturan prompt agar model tidak mengarang tulisan yang tidak terbaca.
- Video tidak bisa dibaca model mana pun lewat API chat, jadi yang dipakai adalah
  satu frame diam yang sudah ikut di dalam pesan WhatsApp-nya. Frame itu disimpan
  sebelum videonya diunduh, sehingga klip yang ditolak karena terlalu besar pun
  masih bisa dijawab. Model diberi tahu bahwa itu satu frame, bukan videonya.

**Knowledge**
- Bot merangkum seluruh percakapan yang pernah masuk — pribadi dan grup —
  menjadi pengetahuan: pertanyaan berulang, kesalahan yang pernah dibuat,
  istilah lokal, pola layanan. Belajar otomatis sehari sekali.
- Belajar dari kesalahan lewat sinyal yang sudah ada: balasan AI yang
  dikoreksi operator, dan percakapan yang diteruskan ke supervisor.
- Semuanya jadi draf dulu; yang disetujui operator ikut dipakai menjawab,
  maksimal tiga entri per balasan, dan selalu di bawah batas tugas yang
  diatur pemilik (`docs/FITUR-KNOWLEDGE.md`).

**Supervisor**
- Bot meneruskan percakapan yang tidak bisa ditanganinya ke nomor supervisor,
  satu kali, lalu berhenti membalas chat itu.
- Supervisor bisa membalas bot lewat WhatsApp: menanyakan daftar masalah yang
  masih terbuka, meminta isi laporan grup, memberi arahan yang diteruskan bot ke
  pelanggan, dan menutup masalah yang sudah selesai (`docs/FITUR-SUPERVISOR.md`).
- Laporan berkala ke nomor supervisor pada jam yang ditentukan: rekap semua
  pelanggan yang dijawab AI dalam rentang tertentu, jumlah pesan, pertanyaan
  awal tiap pelanggan, eskalasi, dan sorotan singkat dari model.
- Nomor supervisor bisa diatur **per perangkat** di halaman Perangkat: nomor CS
  punya supervisornya sendiri, nomor teknisi punya yang lain. Perangkat yang
  dibiarkan kosong memakai daftar umum di Pengaturan. Eskalasi, mode supervisor,
  dan laporan berkala semuanya mengikuti daftar perangkat.

**Maintenance Area**
- Menu Maintenance → Area: umumkan perbaikan massal per area (kata kunci yang
  dicocokkan ke alamat/area/ODP/POP pelanggan di billing), dengan rentang waktu
  atau "waktu belum dapat disampaikan". Pelanggan di area itu yang mengeluh
  diberi tahu bot dan dicatat; saat maintenance ditutup, hanya mereka yang
  dikirimi pesan "silakan coba kembali" (`docs/FITUR-MAINTENANCE-AREA.md`).

**Bot modem**
- Menu Maintenance → Bot: agen yang masuk ke antarmuka web modem pelanggan
  lewat Chrome headless memakai username/password dari profil modem yang Anda
  simpan (per merek/model), membaca halaman status, meringkasnya dengan AI
  (WAN, IP, PON, redaman, uptime), menyimpan tangkapan layar dan riwayat.
  Tanpa Chrome, jatuh ke mode HTTP untuk form login biasa. Juga mengubah
  nama/password WiFi dari dashboard atau, bila diizinkan, oleh pelanggan
  terverifikasi lewat chat dengan konfirmasi dan jeda per pelanggan
  (`docs/FITUR-BOT-MODEM.md`).

**Petugas internal**
- Menu Maintenance → Petugas: nomor WhatsApp staf internal, masing-masing
  dengan perannya: teknisi, helpdesk, sales, atau admin. Pesan dari nomor itu
  dijawab bot sebagai rekan kerja, dan perannya yang menentukan alat mana yang
  boleh dipanggil. Teknisi dan admin mendapat cek pelanggan, status koneksi dan
  redaman, lokasi dan ODP, foto lapangan (dikirim sebagai gambar), dan cek
  coverage; helpdesk sama tanpa foto; sales hanya cek coverage dan katalog
  paket. Admin juga melihat rekap tiket dan kondisi perangkat jaringan.
  Pelanggan yang ditanyakan selalu harus disebut lewat ID pelanggan atau nomor
  terdaftar, dan nomor petugas tidak melewati aturan kata kunci yang sudah
  dibuat (`docs/FITUR-PETUGAS.md`, `docs/FITUR-TEKNISI.md`).

**Ruang kantor agen**
- Kartu di halaman Pengetahuan: kantor tiga dimensi tanpa tembok, berisi meja
  kerja, sofa dan meja tamu, televisi, pantry dengan kulkas dan galon, toilet,
  papan tulis, rak buku, dan tanaman. Setiap agen AI adalah karyawan berkaki
  yang berjalan, duduk, dan bekerja: ia ke mejanya saat menangani pesan, ke
  meja rekan saat bertanya, ke papan tulis saat proses belajar berjalan, dan
  sesekali ke pantry atau sofa saat tidak ada pekerjaan. Bisa diputar, diperbesar, dan dibuka layar
  penuh. Layar monitornya berkedip saat bot benar-benar membalas lewat
  agen itu dalam 15 menit terakhir, dihitung dari pesan ber-sumber AI, bukan
  dari saklar agennya. Satu agen bisa diklik untuk diajak mengobrol memakai
  personanya sendiri; percakapan itu hanya di dashboard dan tidak pernah
  terkirim ke WhatsApp siapa pun. Tiga dimensinya dari transform CSS, tanpa
  pustaka 3D. Di bawah nama tiap karyawan ada baris yang menyebut langkah yang
  sedang ia kerjakan: membaca pesan, memeriksa data, bertanya ke rekan,
  menyusun jawaban. Agen juga bisa bertanya kepada agen lain saat pertanyaan
  di luar bidangnya, tanpa membawa serta data pelanggan
  (`docs/FITUR-RUANG-KANTOR-AGEN.md`).

**Laporan Chat**
- Menu Laporan → Laporan Chat: per periode, chat masuk yang tertangani dan
  tidak, kendala tercatat dengan jenis, penyebab, hasil pengecekan, dan
  perbaikannya, rata-rata waktu penyelesaian, serta persentase jenis gangguan,
  kategori, hasil pengecekan koneksi dan redaman (`docs/FITUR-LAPORAN-CHAT.md`).

**Prospek pelanggan**
- Menu Prospek Pelanggan: rekap orang yang chat ingin pasang internet
  baru, dideteksi bot dari percakapan (nama, alamat, area, paket diminati,
  kebutuhan), dengan tahapan baru → dihubungi → survey → terpasang/batal
  (`docs/FITUR-SALES.md`).

**Tindak Lanjut**
- Menu daftar kendala pelanggan yang masih perlu ditangani manusia. Diisi
  otomatis oleh bot setelah percakapan bermasalah (keluhan, pengecekan koneksi,
  eskalasi): ID pelanggan, nama, nomor WA, alamat, area, status online/offline,
  IP, koneksi terakhir, redaman, rekap kendala, hasil pengecekan sistem, dan
  saran perbaikan. Tabel bisa dicari, diubah, dicek ulang ke billing, dan
  ditandai selesai (`docs/FITUR-TINDAK-LANJUT.md`).

**Perangkat dan cadangan**
- "Set ulang" perangkat hanya melepas pairing WhatsApp. "Hapus" perangkat
  memindahkan pesan terjadwal dan laporan grupnya ke perangkat lain yang
  dipilih (atau menyimpannya tanpa perangkat), dan riwayat chat tetap ada
  kecuali diminta dihapus. Jadwal dan laporan tidak pernah ikut terhapus.
- Database disalin otomatis setiap hari pukul 03:00 ke `data/backup/`
  (`myasistant-YYYYMMDD.db`, disimpan 7 hari). Memulihkan baris satu perangkat
  dari cadangan: `cmd/dbrestore`.

**Penjadwalan dan laporan**
- Pesan terjadwal sekali jalan atau berulang dengan ekspresi cron: teks,
  grafik Cacti, atau laporan chat sebagai berkas PDF ke grup
  (`docs/FITUR-LAPORAN-CHAT.md`).
- Laporan grup otomatis: ambil percakapan dalam rentang jam tertentu, rangkum
  dengan AI (topik, keputusan, action item, sentimen), simpan ke dashboard dan/atau
  kirim balik ke WhatsApp.

**Dashboard**
- Login dengan peran admin / operator / viewer, sesi cookie, rate limit login.
- Statistik, grafik pesan masuk-keluar, aktivitas terbaru.
- Tema terang dan gelap, responsif sampai layar ponsel.

## Arsitektur

```
cmd/myasistant            entry point, seeding, graceful shutdown
internal/config       konfigurasi dari environment
internal/store        SQLite (modernc, tanpa cgo) + migrasi + repository
internal/wa           whatsmeow: koneksi, QR, event, kirim pesan
internal/ai           klien 9Router (OpenAI-compatible)
internal/bot          pipeline balasan: aturan kata kunci lalu AI
internal/scheduler    ticker 15 detik: pesan terjadwal + laporan grup
internal/httpapi      router chi, halaman, JSON API, gateway API
internal/realtime     hub WebSocket
web/                  template HTML + CSS + JS (di-embed ke binary)
```

Database memakai satu berkas SQLite yang juga dipakai whatsmeow untuk menyimpan
sesi perangkat, jadi backup cukup satu berkas.

## Menjalankan

```bash
cp .env.example .env     # isi AI_API_KEY dan ADMIN_PASSWORD
make run                 # atau: go run ./cmd/myasistant
```

Buka `http://localhost:8080`, login dengan kredensial admin dari `.env`, lalu
tambahkan perangkat di menu Perangkat dan pindai QR-nya dari WhatsApp
(Perangkat Tertaut → Tautkan perangkat).

Build produksi:

```bash
make build        # bin/myasistant untuk OS saat ini
make linux        # bin/myasistant-linux-amd64
docker build -t myasistant .
```

Contoh unit systemd dan konfigurasi nginx ada di `deploy/`.

## Konfigurasi

Semua lewat environment, lihat `.env.example`. Yang penting:

| Variabel | Arti |
|---|---|
| `LISTEN_ADDR` | alamat bind, default `:8080` |
| `DATA_DIR` | lokasi database dan media |
| `ADMIN_USERNAME` / `ADMIN_PASSWORD` | akun pertama, hanya dipakai saat database kosong |
| `AI_BASE_URL` | endpoint 9Router, default `https://api.9router.com/v1` |
| `AI_API_KEY` | kunci 9Router, bisa juga diisi dari halaman Pengaturan |
| `AI_MODEL` | model default, misalnya `openai/gpt-4o-mini` |
| `TZ_NAME` | zona waktu penjadwalan, default `Asia/Jakarta` |
| `API_KEY` | kunci gateway awal, opsional |

Pengaturan yang disimpan di database (halaman Pengaturan) menimpa nilai
environment setelah pertama kali dijalankan.

## Gateway API

Autentikasi dengan header `X-API-Key: <kunci>`.

```bash
curl -X POST https://wa.example.com/api/v1/send \
  -H "X-API-Key: $KEY" -H "Content-Type: application/json" \
  -d '{"to":"6281234567890","message":"Halo dari MyAsistant"}'
```

Endpoint lain: `GET /api/v1/status`, `POST /api/v1/send-bulk`,
`POST /api/v1/send-location`, `POST /api/v1/schedule`, `GET /api/v1/chats`,
`GET /api/v1/messages`.
Rinciannya ada di `docs/API.md`.

## Catatan penting

- WhatsApp tidak menyediakan API resmi untuk akun pribadi. Library whatsmeow
  memakai protokol WhatsApp Web multi-device. Nomor yang dipakai untuk broadcast
  masif atau pesan tidak diminta berisiko diblokir. Pakai jeda antar pesan, dan
  jangan mengirim ke kontak yang tidak pernah berinteraksi.
- Simpan `data/` dengan aman: berkas itu berisi kunci sesi WhatsApp.
- Ganti kata sandi admin bawaan sebelum dipublikasikan, dan taruh aplikasi di
  belakang HTTPS.

## Pengembangan

```bash
make test   # go test ./...
make vet
make fmt
```

Kontrak antar paket ada di `docs/CONTRACTS.md`, kontrak HTTP di `docs/API.md`,
dan rancangan fitur lokasi, teruskan serta edit di
`docs/FITUR-LOKASI-TERUSKAN-EDIT.md`. Ingatan percakapan — apa yang dibawa bot
dari chat sebelumnya, dan apa yang sengaja tidak pernah disimpan — ada di
`docs/FITUR-INGATAN-PERCAKAPAN.md`.

Catatan batasan yang disengaja: meneruskan pesan menyusun ulang isinya dari
database, jadi untuk saat ini hanya teks dan lokasi yang bisa diteruskan. Media
ditolak dengan pesan yang jelas karena lampiran memang belum diunduh ke server.

# Bot Modem

Menu **Maintenance → Bot** menjalankan agen yang masuk ke antarmuka web modem
pelanggan dan membaca kondisinya. Agen ini tidak membalas pesan dan tidak
mengubah apa pun di modem: ia hanya login, membuka halaman status, membaca
teksnya, dan mengambil tangkapan layar.

## Profil modem

Operator menyimpan contoh modem per merek/model: nama, merek, username dan
password bawaan, skema dan port, path login, dan (opsional) selector CSS
untuk kolom username, password, dan tombol login bila deteksi otomatis tidak
cukup, daftar halaman status yang dibuka setelah login, **path menu Network**,
path halaman WiFi, serta petunjuk untuk AI membaca halamannya.

**Path menu Network** (`network_path`) dibuka paling awal saat membaca
konfigurasi, sebelum apa pun yang ditemukan sendiri oleh penelusuran. Isinya
halaman WAN/LAN/routing modem itu, mis. `/net_wan.html`. Perlu diisi ketika
menu Network modem dibuka lewat JavaScript — penelusur mengikuti tautan, frame,
dan alamat halaman yang terselip di dalam HTML, tapi menu yang dibangun murni
oleh skrip tetap bisa terlewat. Kalau menu Network-nya memang bisa ditemukan
sendiri, kolom ini boleh dikosongkan. Satu profil bisa dijadikan default. Password tidak
pernah dikirim balik ke halaman (hanya admin yang melihat tanda bahwa sandi
tersimpan).

## Cara masuk

| Mode | Kapan | Cara kerja |
|---|---|---|
| **Browser** | Google Chrome terpasang di server | chromedp menjalankan Chrome headless: buka path login, isi form lewat skrip di dalam halaman (selector profil, lalu id umum ONT seperti `Frm_Username`/`txt_Username`, lalu input teks pertama yang terlihat, termasuk di dalam frame), klik tombol login atau submit form, tunggu kotak password hilang, baca `innerText` semua frame, buka halaman status, ambil tangkapan layar |
| **HTTP** | Chrome tidak ada, atau dipilih manual | ambil halaman login, kirim form pertama yang punya kolom password dengan username/password, ikuti redirect, baca halaman tanpa tag. Juga mengirim basic-auth. Hanya untuk modem berform biasa |

Mode otomatis memilih browser bila ada. Halaman menandai mode yang tersedia
dan memberi peringatan bila Chrome belum terpasang.

## Profil dicoba otomatis

Merek modem yang terpasang di rumah pelanggan sering tidak diketahui sampai
seseorang membukanya. Jadi kalau profil tidak dipilih, bot **mencoba sendiri**
profil yang sudah ditambahkan, berurutan, dan berhenti di yang berhasil login:

1. merek yang ditunjuk 4 huruf pertama nomor seri ONT (ZTEG → ZTE, HWTC →
   Huawei, FHTT → Fiberhome, ALCL → Nokia, dst.),
2. profil yang **pernah berhasil di alamat itu** — merek kotak di balik satu IP
   tidak berubah antar kunjungan, dan bukti lebih kuat daripada aturan awalan,
3. profil default,
4. sisanya, sampai maksimal 4 percobaan.

Urutannya penting karena **setiap percobaan adalah login sungguhan ke modem
orang**. Probe-nya sengaja yang termurah: login lalu baca satu halaman, tanpa
menelusuri menu — jadi deteksi berbiaya satu halaman per kandidat, bukan satu
penelusuran penuh. Setelah ketemu, penelusuran lengkap dijalankan sekali dengan
profil itu.

Hasilnya mencantumkan profil apa saja yang dicoba, alasan tiap profil dicoba di
urutan itu, dan kenapa yang gagal gagal. Kalau tidak ada yang bisa login,
itulah daftar yang memberi tahu operator merek apa yang perlu ditambahkan
profilnya — tanpa daftar itu, yang terbaca cuma "login gagal".

Di dashboard: pilihan **Deteksi otomatis** pada "Profil modem" di kartu Cek
modem. Aksi **Ubah WiFi** sengaja tidak punya pilihan itu: itu menulis ke
modem, dan mencoba beberapa login untuk menebak mereknya sebelum menulis bukan
sesuatu yang boleh terjadi tanpa sengaja.

## Teknisi remote lewat WhatsApp

Teknisi terdaftar (Pengaturan › Teknisi) bisa menyuruh bot masuk ke modem
pelanggan langsung dari chat: *"remote modem PLG-007"*. Bot akan:

1. membaca **IP sesi PPPoE pelanggan dari RADIUS** lewat billing,
2. mencoba profil seperti di atas (nomor seri ONT pelanggan jadi petunjuk
   pertama),
3. menelusuri menu modem — termasuk **menu Network** (WAN, LAN, routing, DHCP),
   yang dibuka lebih dulu bila profilnya mengisi path-nya,
4. **mengirim laporan lengkap sebagai satu pesan teks ke WA teknisi**, lalu
5. menyimpan hasilnya di riwayat Maintenance › Bot lengkap dengan tangkapan
   layar.

### Laporan teks

Laporan dikirim sebagai **pesan terpisah sesudah jawaban bot**, apa adanya,
dengan urutan tetap:

```
LAPORAN REMOTE MODEM
Pelanggan: Budi Santoso (PLG-007)
Alamat modem: 10.2.3.4
Sumber IP: sesi PPPoE di RADIUS
Profil cocok: ZTE F609
Waktu: 26 Okt 2026 13:05
Durasi: 48 detik, 7 halaman dibaca

PERANGKAT
Model: ZXHN F609
Firmware: V6.0.10P2N12
...

JARINGAN
Mode WAN: PPPoE
Status WAN: Connected
IP WAN: 100.64.12.34
Akun PPPoE: budi@pandawa / rahasiappp
Status PON: Online (O5)
Redaman: RX -21.43 dBm, TX 2.15 dBm

WIFI
2.4 GHz: PandawaNet-Budi / budi123456 (WPA2-PSK, ch 6)

PERANGKAT TERHUBUNG
3 perangkat
- iPhone Budi, 192.168.1.33, a4:5e:..., WiFi 2.4G
```

Kenapa tidak dibiarkan model yang menuliskannya: model yang disuruh meneruskan
tiga puluh kolom akan membuang sebagian, membulatkan sebagian, dan menyusunnya
berbeda tiap kali — sementara teknisi yang membandingkan redaman hari ini
dengan kemarin butuh angkanya, bukan parafrasenya. Jadi nilainya dikirim
verbatim, dan **jawaban bot sendiri dibatasi 2-3 kalimat** berisi temuan
pentingnya saja.

Kolom yang tidak terbaca **tidak dicetak** (bukan dicetak sebagai "-"):
laporan berisi tiga puluh tanda hubung lebih sulit dibaca daripada laporan
pendek. Daftar perangkat terhubung dibatasi 8 baris dengan sisanya diringkas,
dan seluruh laporan dipotong pada 3500 karakter dengan tautan ke dashboard —
WhatsApp menolak pesan yang lebih panjang dari batasnya.

Laporan hanya dikirim bila konfigurasinya benar-benar terbaca. Kalau login
gagal, jawaban bot sendiri yang menjelaskannya (beserta profil apa saja yang
dicoba) — formulir dengan semua kolom kosong tidak memberi tahu apa pun.

**Alamatnya hanya dari RADIUS.** Teknisi tidak bisa menyuruh bot masuk ke
alamat sembarangan: alamat harus berasal dari sesi hidup pelanggan yang
disebut. Kalau sesi PPPoE sedang offline, bot menolak dan menyebutkan penyebab
putus terakhir dari billing — tanpa IP tidak ada yang bisa diremote, dan
menebak IP lama berarti login ke perangkat siapa pun yang sekarang memakainya.
Kalau RADIUS sendiri tidak bisa dicek, IP statis di data pelanggan dipakai
sebagai cadangan **dan jawabannya menyebutkan itu**, karena nilai itu bisa
sudah usang.

Alat ini hanya ditawarkan bila Chrome ada di server dan ada minimal satu profil
modem, dan hanya dijalankan pada percakapan yang sudah terbukti milik teknisi
terdaftar — bukan berdasarkan nama alat yang diminta model. Password WiFi boleh
disebutkan di chat teknisi; di chat pelanggan alat ini tidak pernah bisa
dijangkau.

## Hasil

Setiap pengecekan disimpan: target, profil, mode, berhasil login atau tidak,
judul, teks halaman, tangkapan layar (`media/modem/`), lama proses, dan
ringkasan AI dalam JSON (`status_wan`, `wan_ip`, `pon_status`, `rx_power`,
`tx_power`, `uptime`, `jumlah_perangkat`, `ssid`, `ringkasan`, `saran`). AI
hanya membaca teks yang ada; tanpa AI, teks mentah tetap tersimpan.

## Ubah nama dan password WiFi

Satu-satunya aksi tulis. Dua pintu:

- **Dashboard** (kartu "Ubah WiFi" di Maintenance → Bot): IP modem, profil,
  nama dan/atau password baru, konfirmasi, lalu bot login, membuka
  `wifi_path` profil, mengisi kolom SSID/password (selector profil atau
  heuristik: nama kolom mengandung ssid / psk / key), menekan Apply/Save,
  menunggu, memuat ulang halaman dan membaca SSID kembali untuk memastikan.
- **WhatsApp** (alat `ubah_wifi`, saklar `modem.wifi_self_service` di
  Pengaturan › Bot modem): hanya untuk pelanggan terverifikasi. Alamat modem
  diambil dari IP sesi PPPoE pelanggan di billing (`status_koneksi_saya`);
  profil dipilih dari awalan nomor seri ONT bila peran teknisi billing aktif
  (ZTEG → ZTE, HWTC → Huawei, FHTT → Fiberhome, ALCL → Nokia), kalau tidak
  profil default. Model wajib mengulang nilai baru dan mendapat jawaban
  "ya" sebelum memanggil alat dengan `konfirmasi=true`; password 8–63
  karakter; satu perubahan per `modem.wifi_cooldown_minutes` (default 60).

Profil harus punya **Path halaman WiFi**; tanpa itu aksi ditolak sebelum
menyentuh modem. Bila kolom SSID/password atau tombol simpan tidak ketemu,
aksi juga dibatalkan agar tidak setengah jadi. Semua percobaan tercatat di
riwayat dengan jenis "Ubah WiFi", permintaan (nama baru, apakah password
diganti), hasil pembacaan ulang, dan tangkapan layar. Setiap sesi browser
memakai profil Chrome sementara yang dihapus setelahnya, jadi cookie login
modem sebelumnya tidak pernah terbawa.

## Prasyarat server

Google Chrome di VPS (Ubuntu 24.04):

```bash
curl -fsSL -o /tmp/chrome.deb https://dl.google.com/linux/direct/google-chrome-stable_current_amd64.deb
sudo apt-get install -y /tmp/chrome.deb
sudo systemctl restart myasistant
```

Unit systemd sudah memberi `HOME=/opt/myasistant/data`; profil Chrome
ditulis ke `data/chrome`. Chrome dijalankan dengan `--no-sandbox` dan
`--disable-dev-shm-usage` karena berjalan sebagai user layanan tanpa hak
istimewa. Modem pelanggan harus bisa dijangkau dari jaringan VPS.

## API

| Metode | Jalur | Arti |
|---|---|---|
| GET | `/api/modem/status` | `{browser, browser_path, ai}` |
| GET/POST | `/api/modem/profiles` | daftar / buat (admin) |
| PATCH/DELETE | `/api/modem/profiles/{id}` | ubah / hapus (admin) |
| POST | `/api/modem/check` | `{target, profile_id, customer_ref, mode}` → `{check, note, pages}` |
| POST | `/api/modem/inspect` | `{target, profile_id, serial, customer_ref}` → `{check, config, pages, attempts, note}`; `profile_id: 0` berarti deteksi otomatis, `serial` (nomor seri ONT) menentukan profil mana yang dicoba lebih dulu |
| GET/POST | `/api/modem/profiles` | kolom `network_path` menamai halaman menu Network profil itu |
| POST | `/api/modem/wifi` | `{target, profile_id, customer_ref, ssid, password}` → `{check, note, error}` |
| GET | `/api/modem/checks?q=` | riwayat tanpa teks halaman |
| GET | `/api/modem/checks/{id}` | satu pengecekan dengan teks |
| GET | `/api/modem/checks/{id}/screenshot` | PNG |

## Berkas

| Berkas | Isi |
|---|---|
| `internal/modem/modem.go` | Mode browser dan HTTP, heuristik form login |
| `internal/modemsvc/modemsvc.go` | Urutan kandidat profil, deteksi, penelusuran + penyimpanan hasil (dipakai dashboard dan bot) |
| `internal/bot/modem_remote.go` | Alat `remote_modem` untuk teknisi: IP dari RADIUS, lalu baca konfigurasi |
| `internal/bot/modem_report.go` | Laporan teks yang dikirim ke WA teknisi |
| `internal/store/modem.go` | Tabel `modem_profiles` dan `modem_checks` |
| `internal/httpapi/modem.go` | Halaman, API, ringkasan AI, tangkapan layar |
| `web/static/js/modem_bot.js` | Form cek, hasil, riwayat, profil |

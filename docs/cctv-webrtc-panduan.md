# Panduan Live View WebRTC (go2rtc) untuk Admin

Panduan ini untuk admin/teknisi yang mengelola fitur CCTV di billing. Bahasanya sengaja dibuat
sederhana. Detail teknis untuk developer ada di `docs/cctv-webrtc-contract.md`.

---

## 1. Apa itu mode WebRTC?

Live view CCTV sekarang punya mode baru bernama **WebRTC**. Mode ini dijalankan oleh layanan
tambahan bernama **go2rtc**, yang ikut berjalan di server bersama mesin CCTV.

Perbedaannya dengan mode lama:

| | WebRTC (baru) | HLS / MSE / MJPEG (lama) |
|---|---|---|
| Jeda gambar | hampir langsung, biasanya kurang dari 1 detik | sekitar 2 sampai 10 detik |
| Beban CPU server | ringan, karena video kamera diteruskan apa adanya | lebih berat, karena FFmpeg memotong video menjadi segmen |
| Butuh port tambahan | ya, **8555** (TCP dan UDP) | tidak, cukup lewat web biasa (443/80) |

Yang tidak berubah: rekaman, playback, snapshot, deteksi AI, dan transcode tetap dikerjakan
mesin CCTV (FFmpeg) seperti biasa. WebRTC hanya dipakai untuk **menonton live**.

## 2. Kapan otomatis pindah ke mode lama (fallback)?

Admin tidak perlu memilih mode secara manual. Pada mode **Otomatis**, pemutar selalu mencoba
WebRTC lebih dulu. Bila gagal, pemutar pindah sendiri ke mode lama (HLS, MSE, MJPEG, atau
snapshot) tanpa pesan error. Pemutar pindah bila:

- gambar belum muncul dalam sekitar **6 detik**;
- koneksi WebRTC dinyatakan gagal, misalnya port 8555 diblok atau jaringan memblok UDP dan TCP;
- browser tidak bisa memutar codec kamera, misalnya kamera H.265 dibuka di Firefox;
- layanan go2rtc mati atau sedang restart (server membalas "WebRTC tidak tersedia");
- WebRTC dimatikan di pengaturan (`CCTV_RTC_ENABLED=false`), atau kamera belum terdaftar di go2rtc.

Bila WebRTC sudah gagal untuk satu kamera, pemutar **mengingatnya selama halaman itu terbuka**
dan langsung memakai mode lama untuk kamera tersebut. Supaya WebRTC dicoba lagi setelah masalah
diperbaiki, **muat ulang halaman** (tekan F5).

Di aplikasi MySkynet (Android), layar live juga mencoba WebRTC lebih dulu. Bila gagal, aplikasi
kembali ke pemutar HLS lama.

## 3. Browser dan HP mana yang bisa?

Kamera CCTV umumnya mengirim video dengan codec **H.264** atau **H.265 (HEVC)**. Cara melihat
codec kamera: buka menu Kamera & Grup, lalu lihat kolom codec.

| Browser / perangkat | H.264 lewat WebRTC | H.265 lewat WebRTC |
|---|---|---|
| Chrome desktop (Windows/Mac/Linux) versi 136 ke atas | Bisa | Bisa, **hanya bila** perangkat punya dekoder H.265 di hardware (GPU/chipset). Chrome tidak menyediakan dekoder software, jadi di PC/laptop lama bisa gagal. |
| Chrome Android versi 136 ke atas | Bisa | Bisa bila chipset HP mendukung H.265. HP kelas bawah atau HP lama sering tidak mendukung. |
| Android WebView, dipakai aplikasi MySkynet | Bisa | Mengikuti versi WebView (perbarui "Android System WebView" atau Chrome di Play Store ke versi 136 ke atas). Tetap butuh dekoder hardware. |
| Microsoft Edge | Bisa | **Jangan diandalkan.** Per 2026 ada laporan bahwa Edge belum mengaktifkan H.265 untuk WebRTC, walau Chrome sudah. |
| Safari Mac / iPad versi 14 ke atas, iPhone | Bisa | Bisa di Safari 18 ke atas (iOS/macOS terbaru). |
| Firefox | Bisa | **Tidak bisa** |

Ringkasnya:
- Kamera **H.264** bisa memakai WebRTC di hampir semua browser modern.
- Kamera **H.265** hanya bisa memakai WebRTC di Chrome/Safari baru dengan hardware yang mendukung.
  Di perangkat lain, pemutar otomatis memakai mode lama, atau pilih opsi transcode (lihat bagian 6).

## 4. Syarat jaringan: port 8555 (TCP dan UDP)

Video WebRTC **tidak lewat** port web 443. Video dikirim langsung dari server ke penonton melalui
port **8555**. Isinya tetap terenkripsi (DTLS/SRTP).

Yang perlu dibuka:

1. **Firewall server (VPS)**: buka masuk `8555/udp` **dan** `8555/tcp`. Contoh dengan ufw:
   ```
   ufw allow 8555/udp
   ufw allow 8555/tcp
   ```
   Firewall di panel penyedia VPS (security group) juga harus dibuka dengan aturan yang sama.
2. **Server di belakang router/NAT** (misalnya server di kantor, bukan VPS): buat port forwarding
   8555 TCP dan UDP ke IP server.
3. **IP publik**: isi `GO2RTC_WEBRTC_CANDIDATE` di file `.env` dengan IP publik dan port server,
   misalnya `GO2RTC_WEBRTC_CANDIDATE=103.250.14.70:8555`. Tanpa isian ini go2rtc menebak IP
   publik lewat STUN. Tebakan itu biasanya benar, tetapi bisa salah di server yang punya beberapa
   IP atau berada di belakang NAT.
4. Bila port diganti lewat `GO2RTC_WEBRTC_PORT`, port di firewall dan port di kandidat juga harus ikut diganti.

Catatan:
- **UDP lebih disarankan**, karena lebih lancar dan jedanya paling kecil. Bila UDP diblok, misalnya
  oleh sebagian operator seluler, Wi-Fi kantor, atau hotel, WebRTC mencoba **TCP 8555**.
  Lewat TCP gambar tetap tampil, tetapi bisa sedikit tersendat saat sinyal jelek.
- Bila UDP dan TCP 8555 sama-sama diblok di jaringan penonton, pemutar pindah ke HLS. Gambar
  tetap tampil, hanya jedanya lebih lama.
- Port API go2rtc (1984) dan RTSP (8554) **tidak boleh** dibuka ke internet. Keduanya hanya untuk
  jaringan internal server.

## 5. Cara cek status

Buka **CCTV > Dashboard CCTV** atau **Pengaturan CCTV**, lalu lihat kartu **"WebRTC (go2rtc)"**:

| Tampilan kartu | Artinya | Tindakan |
|---|---|---|
| Aktif / Online, ada versi dan jumlah stream | go2rtc berjalan dan kamera sudah terdaftar | Tidak perlu tindakan |
| Aktif tapi **Offline** | Fitur menyala, tetapi go2rtc tidak menjawab | Cek container: `docker compose ps go2rtc`, lalu `docker compose logs --tail=100 go2rtc`. Jalankan ulang dengan `docker compose up -d go2rtc`. |
| **Nonaktif** | WebRTC dimatikan (`CCTV_RTC_ENABLED=false` atau `GO2RTC_URL` kosong) | Nyalakan bila memang ingin dipakai |
| Jumlah stream 0 padahal ada kamera aktif | Kamera belum tersinkron ke go2rtc | Tunggu sekitar 1 menit (sinkron otomatis tiap 60 detik), atau restart stream kamera dari menu Kamera |

Cara mengetahui mode yang sedang dipakai: arahkan mouse ke kotak kamera di Live View. Label mode
akan muncul (**WebRTC**, HLS, MSE, dan lain-lain).

## 6. Mengatasi masalah

| Gejala | Kemungkinan penyebab | Solusi |
|---|---|---|
| Layar **hitam** di mode WebRTC, lalu pindah ke HLS | Kamera H.265, sedangkan browser/HP tidak punya dekoder H.265 | Pakai Chrome/Safari terbaru, atau aktifkan **transcode** pada kamera (Kamera & Grup > edit kamera > mode HLS "transcode" / tombol perbaiki gambar). Server lalu menyediakan versi H.264. Transcode menambah beban CPU server, jadi aktifkan hanya untuk kamera yang perlu. |
| Layar hitam di semua kamera, semua browser | go2rtc mati, atau kamera tidak bisa dihubungi dari server | Cek kartu status (bagian 5). Cek juga apakah mode HLS untuk kamera itu tampil. Bila HLS juga mati, masalahnya ada di kamera atau jaringan kamera, bukan di WebRTC. |
| **Selalu jatuh ke HLS** di semua jaringan | Port 8555 belum dibuka di firewall/security group, atau IP kandidat salah | Buka 8555 TCP+UDP (bagian 4) dan isi `GO2RTC_WEBRTC_CANDIDATE` dengan IP publik yang benar, lalu `docker compose up -d go2rtc`. Muat ulang halaman. |
| **Lancar di Wi-Fi, gagal atau pindah ke HLS di data seluler** | Operator seluler memblok UDP, atau koneksi TCP 8555 juga terhalang | Pastikan **8555/tcp** juga terbuka di server supaya WebRTC bisa memakai TCP. Bila tetap gagal, operator memblok port tidak umum. Pemutar akan tetap memakai HLS, dan ini wajar. |
| Gambar tampil tetapi patah-patah | Sinyal penonton lemah, atau WebRTC berjalan lewat TCP | Pilih kualitas **Sub** (resolusi kecil). Bila sering terjadi di jaringan yang sama, pakai mode HLS. |
| Sudah diperbaiki tetapi tetap tampil HLS | Pemutar mengingat kegagalan selama halaman terbuka | Muat ulang halaman (F5), atau tutup lalu buka lagi layar live di aplikasi |
| Tidak ada suara | Codec audio kamera (misalnya AAC) tidak didukung WebRTC. WebRTC hanya menerima Opus/PCMU/PCMA. | Ubah audio kamera ke G.711 (PCMU/PCMA) di pengaturan kamera, atau terima live tanpa suara |
| Aplikasi MySkynet tidak pernah memakai WebRTC | Android System WebView di HP masih versi lama | Perbarui "Android System WebView" dan Chrome di Play Store |
| Kamera lain tidak muncul atau ditolak (403) | User tidak punya akses ke grup kamera itu | Atur di **CCTV > Akses Kamera**. Ini disengaja, bukan error. |

## 7. Catatan keamanan untuk admin

- Password kamera **tidak pernah** dikirim ke browser atau HP. Hanya server yang tahu.
- Setiap permintaan WebRTC dicek dulu: user harus login dan punya akses ke kamera tersebut.
- Jangan membuka port 1984 (API go2rtc) di firewall. Port ini bisa membuka daftar kamera beserta password-nya.

---

## Sumber

- go2rtc README (tabel codec per browser, port 8555 TCP/UDP, catatan H.265 Chrome 136+ / Safari 18+, pengaturan API): https://github.com/AlexxIT/go2rtc
- Chrome 136 Beta: HEVC masuk codec WebRTC: https://developer.chrome.com/blog/chrome-136-beta
- Catatan rilis Chrome 136 (stabil 29 April 2025): https://developer.chrome.com/release-notes/136
- Blink "Intent to Ship: H265 (HEVC) codec support in WebRTC" (desktop, Android, WebView; hanya bila hardware mendukung, tanpa dekoder software): https://groups.google.com/a/chromium.org/g/blink-dev/c/3h8lL8a377c
- Microsoft Q&A, laporan Edge belum mengaktifkan H.265 WebRTC (laporan pengguna, 2026): https://learn.microsoft.com/en-ca/answers/questions/5880331/h-265-(hevc)-not-published-sent-via-webrtc-chrome
- Catatan rilis Safari 18 (WebRTC: packetization HEVC RFC 7798): https://developer.apple.com/documentation/safari-release-notes/safari-18-release-notes

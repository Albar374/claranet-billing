# Kontrak: Live view WebRTC (go2rtc) — tambahan untuk fitur CCTV

Tujuan: live view hampir tanpa jeda (<1 detik) dan hemat CPU lewat **go2rtc**.
FFmpeg di mesin CCTV TETAP dipakai untuk rekaman, playback, snapshot, AI, transcode.
WebRTC = mode tambahan paling depan; bila gagal (UDP/port diblok, codec tak didukung,
go2rtc mati) pemutar jatuh ke mode lama (MSE/HLS/MJPEG/snapshot) tanpa perubahan perilaku.

Kontrak dasar CCTV tetap berlaku: `docs/cctv-contract.md`, `docs/cctv-engine.md`.

## 1. Service go2rtc (compose, profile `cctv`)

- Image: `alexxit/go2rtc:<versi stabil terbaru yang dipin, mis. 1.9.x>` (pin exact tag).
- Config: `cctv/go2rtc/go2rtc.yaml` (di-mount read-only). Isi minimal:
  - `api: { listen: ":1984" }` — HANYA jaringan internal docker, TIDAK di-publish.
  - `rtsp: { listen: "" }` (matikan server RTSP publik) atau tidak di-publish.
  - `webrtc: { listen: ":8555", candidates: [ "stun:8555" ] }` + kandidat tambahan dari
    env `GO2RTC_WEBRTC_CANDIDATE` (mis. `103.250.14.70:8555`) bila di-set.
  - `streams: {}` — kosong; stream didaftarkan dinamis oleh mesin CCTV (§2).
  - log level info.
- Port publik: `${GO2RTC_WEBRTC_PORT:-8555}:8555/tcp` dan `/udp` (media WebRTC saja).
- `TZ: Asia/Jakarta`, restart unless-stopped, log json-file 10m×3.
- .env.example: `GO2RTC_WEBRTC_PORT=8555`, `GO2RTC_WEBRTC_CANDIDATE=` (opsional IP publik:port).
- **Implementasi (R1):** image `alexxit/go2rtc:1.9.15`, config read-only `/config/go2rtc.yaml`, network hanya
  `cctv_net` (web+cctv+go2rtc). go2rtc `PUT/DELETE /api/streams` mengubah stream di memori lalu gagal menulis config
  RO → 400 "read-only file system"; mesin menganggapnya sukses. `api.allow_paths`, `exec.allow_paths:[ffmpeg]`,
  `echo.allow_paths:[]`; RTSP hanya `127.0.0.1:8554` (wajib untuk sumber `ffmpeg:` transcode). Port dalam = port
  luar (`${GO2RTC_WEBRTC_PORT}` tcp+udp) agar kandidat `stun:<port>` benar. Kandidat env kosong diabaikan go2rtc.

## 2. Mesin CCTV ↔ go2rtc (cctv/backend)

- Env mesin: `GO2RTC_URL=http://go2rtc:1984` (kosong = fitur WebRTC mati).
- Modul baru `src/stream/go2rtcSync.js`:
  - Nama stream: `rtcName(cameraId, profile)` = `"cam_" + id.replace(/[^A-Za-z0-9_-]/g, "_")`
    untuk main, tambah `"_sub"` untuk sub. Ekspor fungsi ini (dipakai route & /cameras).
  - Daftarkan/perbarui tiap kamera aktif ke go2rtc lewat API go2rtc
    (`PUT /api/streams?name=..&src=..`, hapus dengan `DELETE /api/streams?src=..`),
    sumber = URL RTSP kamera (pakai helper yang sudah ada, mis. `buildSourceUrl`, lengkap kredensial).
    Kamera H.265/codec non-browser: tambahkan sumber kedua `ffmpeg:<nama>#video=h264` HANYA
    bila kamera disetel transcode; selain itu biarkan (Safari/Chrome baru bisa H.265).
  - Sinkron saat start, saat kamera dibuat/diubah/dihapus/di-restart, dan berkala tiap 60 detik
    (go2rtc kehilangan stream dinamis saat restart). Gagal = log peringatan, tidak pernah crash.
- Endpoint baru (router di bawah `/api`, auth seperti endpoint lain — Bearer ATAU `?token=`):
  - `GET /api/rtc/authorize?src=<nama stream>` → 204 bila user boleh melihat kamera itu
    (pakai pemeriksaan akses grup yang sudah ada, mis. `aksesKamera.js`), 401 token tidak sah,
    403 tidak boleh/kamera tidak ada/nama tidak dikenal. Dipakai nginx `auth_request` (§3).
    Harus cepat (tanpa memanggil go2rtc).
  - `GET /api/rtc/status` → `{ enabled, online, version, streams }` (online = go2rtc menjawab).
- `GET /api/cameras` dan payload kamera lain: tambah field `rtc: { main: "cam_x", sub: "cam_x_sub" }`
  bila WebRTC aktif, `rtc: null` bila tidak.
- Kredensial kamera TIDAK PERNAH dikirim ke browser; hanya mesin yang memanggil API go2rtc.
- **Implementasi (R1):** `rtc` hanya untuk kamera `enabled` ber-IP dengan sourceType `RTSP`/`RTSP+ONVIF`
  (MJPEG/HLS/SNAPSHOT → `rtc:null`). Bila kamera tak punya sub-stream berbeda, `rtc.sub === rtc.main`.
  `/api/rtc/status` (admin/teknisi saja) juga memuat `registered, lastSyncAt, lastError`. URL sumber dengan
  `#`/spasi/kutip → `rtc:null`; tabrakan nama → kamera kedua `rtc:null`. authorize: `src` harus string `^cam_[A-Za-z0-9_-]+$`.

## 3. nginx (docker/nginx.conf)

- `location ^~ /cctv-rtc/` → go2rtc `http://go2rtc:1984/` (upstream variabel + resolver seperti
  `/cctv-engine/`, prefix dibuang, WebSocket Upgrade, buffering off, timeout 3600s).
- HANYA izinkan path `/cctv-rtc/api/webrtc` dan `/cctv-rtc/api/ws` (selain itu 404).
  Endpoint go2rtc lain (`/api/streams`, `/api/config`, `/api/exit`, UI) TIDAK boleh terbuka
  karena memuat kredensial dan bisa dipakai menambah sumber arbitrer (SSRF).
- Setiap request ke sana wajib lolos `auth_request /_cctv_rtc_auth`:
  internal location → `http://cctv:4200/api/rtc/authorize?src=$arg_src&token=$arg_token`
  (header Authorization ikut diteruskan; body tidak diteruskan). 401/403 diteruskan apa adanya.
- go2rtc mati → 502 JSON `{"error":"WebRTC tidak tersedia"}` (klien lalu fallback).
- **Implementasi (R1):** `src` wajib `^cam_[A-Za-z0-9_-]+$` (403); ke go2rtc hanya `?src=` (name/dst/token dibuang);
  method GET/POST saja; `limit_req` 20 r/s burst 40 (429). Preflight `OPTIONS` dijawab nginx 204 + CORS tanpa auth;
  respons lain diberi `Access-Control-Allow-Origin: *`. 401/403 dijawab JSON. Header Authorization diteruskan ke
  authorize, TIDAK ke go2rtc. Access log menyamarkan `token=`.

## 4. Billing (Laravel)

- `config/cctv.php`: `rtc_path` (env `CCTV_RTC_PATH`, default `/cctv-rtc`), `rtc_enabled`
  (env `CCTV_RTC_ENABLED`, default true).
- `window.CCTV.rtc` = rtc_path (string) atau `null` bila dimatikan.
- `GET /api/staff/cctv/session` tambah `rtc_url` = scheme+host + rtc_path, atau null.
- Dashboard/pengaturan CCTV: kartu status "WebRTC (go2rtc)" dari `GET /api/rtc/status` mesin.

## 5. Klien WebRTC (browser & aplikasi)

Sinyal sederhana (HTTP, tanpa WebSocket) — **TERVERIFIKASI** terhadap sumber go2rtc **v1.9.15**
(image `alexxit/go2rtc:1.9.15`; `internal/webrtc/server.go` fungsi `syncHandler`/`outputWebRTC`,
`internal/webrtc/webrtc.go` fungsi `ExchangeSDP`):
```
POST {rtc}/api/webrtc?src=<rtc.main|rtc.sub>&token=<token>
Content-Type: application/sdp          body = SDP offer mentah (recvonly video + audio)
→ 201 Created, Content-Type: application/sdp, body = SDP answer mentah (string, BUKAN JSON)
```
Fakta persis (v1.9.15):
- Hanya method POST; `src` wajib (kosong & tanpa `dst` → 400). OPTIONS → 204.
- Status sukses tergantung Content-Type request:
  - `application/sdp` → **201**, `Content-Type: application/sdp`, body SDP answer mentah. (PAKAI INI.)
  - `application/json` (body `{"type":"offer","sdp":"..."}`) → 200, body JSON `{"type":"answer","sdp":"..."}`.
  - lainnya (mis. `text/plain`) → 200, body SDP mentah, Content-Type = sama dgn request.
  - Klien sebaiknya menerima **200 ATAU 201** (`res.ok`) agar aman.
- Answer **lengkap (non-trickle)**: go2rtc menunggu ICE gathering selesai dan menyisipkan kandidat
  (termasuk kandidat manual `candidates` dari config) di dalam SDP answer. Klien cukup
  `setRemoteDescription({type:"answer", sdp: body})`; TIDAK ada trickle ICE lewat HTTP, tidak ada header
  `Location`, tidak ada endpoint PATCH (→ 405). Klien sebaiknya juga menunggu ICE gathering offer selesai
  (atau minimal kirim offer setelah `iceGatheringState === "complete"` / batas ~1-2 detik) agar kandidat
  klien ikut di offer.
- Error: stream tidak ada → **404** `stream not found` (text/plain); offer rusak / kamera tak bisa dibuka /
  codec tak cocok → **400/500** text/plain. Di depan go2rtc, nginx menambah: **401/403** dari `auth_request`
  (token tidak sah / tidak berhak), **502** JSON `{"error":"WebRTC tidak tersedia"}` bila go2rtc mati.
  Semua status non-2xx = gagal → fallback ke mode lama.
- go2rtc membuka koneksi RTSP ke kamera saat request ini (bila belum ada penonton lain), jadi respons bisa
  makan 1–4 detik; pakai batas waktu total ~6 detik (lihat di bawah).
- Codec yang dikirim mengikuti offer klien: H.264 aman di semua browser; H.265 hanya bila klien
  menawarkannya (Safari/Chrome baru). Bila tidak ada codec cocok → 500/track tidak datang → fallback.

- Browser (`billing/public/js/cctv/player.js`): mode baru `"webrtc"` (label "WebRTC"), urutan
  auto: webrtc → mode lama. Pakai `camera.rtc` (tanpa `rtc` = lewati). Quality sub → `rtc.sub`.
  Gagal tersambung dalam ~6 detik / `iceConnectionState` failed / track tidak datang →
  tutup PC, fallback ke mode berikutnya, ingat gagal per kamera selama sesi halaman.
  Latensi ditampilkan seperti mode lain bila memungkinkan.
- Aplikasi (MySkynet): layar live memakai WebView (asset HTML lokal) yang menjalankan klien
  WebRTC yang sama; bila gagal kirim sinyal ke Kotlin → fallback ExoPlayer HLS lama.

## 6. Versi

- Billing `version.txt` 1.0.33; APK 1.6.5 / versionCode 13.

## 7. Kepemilikan file

| Agent | File |
|---|---|
| R1 infra+mesin | `docker-compose.yml`, `docker/nginx.conf`, `cctv/go2rtc/**`, `cctv/backend/**`, `.env.example`, `install.sh`/`update.sh` (bila perlu), `docs/cctv-engine.md` |
| R2 web billing | `billing/public/js/cctv/**`, `billing/resources/views/cctv/**`, `billing/config/cctv.php`, `billing/app/Http/Controllers/CctvController.php`, `billing/app/Services/Cctv/**`, `billing/app/Http/Controllers/Api/StaffCctvApiController.php` |
| R3 aplikasi | `android-staff/**` |

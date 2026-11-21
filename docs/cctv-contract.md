# Kontrak Fitur CCTV di Billing (C1–C6)

KONTRAK BERSAMA 6 agent. Fitur CCTV = duplikasi sistem **cctv.pgt.net.id** (CCTV Monitoring Lite:
Node/Express + FFmpeg + ONVIF + AI ONNX) ke dalam billing:
- **Mesin** (streaming HLS/MSE/MJPEG, rekaman, playback, deteksi AI/event, PTZ, self-healing) = kode Node
  asli disalin ke folder `cctv/` di repo dan dijalankan sebagai service Docker `cctv` di stack billing.
- **Tampilan** = dibuat ulang dengan komponen billing (Blade + Tailwind + Alpine, layout `layouts.app`, menu
  WebMenu, role/permission Spatie billing, dark mode billing) — alur & fitur mengikuti UI React asli.
- **Login** = SSO: billing mencetak token mesin untuk user yang login; user tidak login ulang ke CCTV.

Sumber referensi (READ-ONLY, jangan diubah): `C:/Users/RGL/AppData/Local/Temp/claude/C--PROJECT-ALBAR-Billing-PGT/e684da9c-79c8-4752-a919-d4e0db711d81/scratchpad/ref/cctv/`
- `backend/` mesin (routes/, services/, stream/, core/, modules/, models/), `src/` UI React (pages/, components/, features/, lib/api.ts, lib/realtimePlayer.ts, lib/cctv.ts, types/index.ts), `design-system/`, `Dockerfile`, `docker-compose.yml`, `README.md`.
- Data kamera asli TIDAK disalin (berisi password). Jangan pernah menulis kredensial kamera ke log/kode.

Repo kerja (worktree bersama): `C:/Users/RGL/AppData/Local/Temp/claude/C--PROJECT-ALBAR-Billing-PGT/e684da9c-79c8-4752-a919-d4e0db711d81/scratchpad/native`
(Laravel di `billing/`, Docker di root: `docker-compose.yml`, `Dockerfile`, `docker/nginx.conf`, `install.sh`, `update.sh`;
contoh sidecar: `myasistant/`, `billing/wa-gateway/`; APK di `android-staff/`).

## Aturan kerja bersama
- Semua agent di worktree SAMA. JANGAN git commit/stash/checkout/reset. File bersama → Edit kecil tepat sasaran;
  bila gagal karena berubah, Read ulang lalu Edit. File bersama: `billing/routes/web.php`, `billing/routes/api.php`,
  `billing/app/Support/WebMenu.php`, `billing/app/Http/Controllers/RoleController.php`, `billing/resources/views/layouts/app.blade.php`,
  `billing/app/Http/Controllers/Api/StaffApiController.php` (mePayload), `docker-compose.yml`, `docker/nginx.conf`, `install.sh`.
- Tidak ada PHP/Node lokal yang boleh dipakai untuk menjalankan app (Node lokal boleh untuk `node --check` sintaks JS bila tersedia).
- Bahasa UI & komentar: Indonesia. Ikuti desain halaman billing yang ada (lihat `resources/views/finance/*`, `absensi/*`):
  kartu `bg-white rounded-xl border border-gray-100 shadow-sm`, tombol biru `#1d4ed8`, ikon Font Awesome 6, dark mode via kelas billing.
- Gotcha Blade: jangan `kata@if(...)` menempel. Kontrol form di grid wajib `w-full min-w-0`.
- Route berakhiran create/store/edit/update/destroy → CheckMenuAccess minta `<menu>.edit`.

## 1. SSO token (C1 sisi mesin, C2 sisi billing)
Format token mesin asli: `base64url(JSON payload) + "." + base64url(HMAC_SHA256(bodyString, AUTH_SECRET))` (lihat `backend/src/core/auth.js`).
- Rahasia bersama: env billing `CCTV_SSO_SECRET` = env mesin `AUTH_SECRET` (install.sh membuat acak 64 hex bila kosong, menulis ke `.env` root; compose meneruskan ke service cctv sebagai AUTH_SECRET).
- Payload SSO dari billing: `{"jti","sub":"billing-<userId>","username":"<username billing>","name","role":"admin|teknisi|guest","allowedGroups":[...],"iat","exp","sso":"billing"}`.
- C1 mengubah mesin: token dengan `sso==="billing"` WAJIB punya `exp` dan ditolak bila kedaluwarsa; TIDAK dicari di users.json
  (akun virtual dari payload: id=sub, role, allowedGroups, aktif). Token lokal lama tetap jalan (login lokal mesin tetap ada untuk darurat).
- Pemetaan role (C2 `App\Services\Cctv\CctvSso`): super/developer atau punya `cctv.settings.index.edit` → `admin`;
  punya `cctv.cameras.index.edit` → `teknisi`; lainnya → `guest`. `allowedGroups` dari tabel `cctv_user_groups`
  (kosong = semua grup — C1 pastikan semantik ini benar di `core/aksesKamera.js`, sesuaikan bila perlu untuk token SSO).
- `CctvSso::token(User $u, ?int $ttl = null): string` (default 12 jam), `CctvSso::role(User $u): string`, `CctvSso::systemToken(): string` (admin, 5 menit, untuk panggilan server-side).

## 2. Jalur jaringan (C1)
- Service compose `cctv` (build `./cctv`, image `skynet-cctv:latest`, profile `cctv`, restart unless-stopped), env: PORT 4200, HOST 0.0.0.0,
  AUTH_SECRET=${CCTV_SSO_SECRET}, REQUIRE_AUTH=true, CORS_ORIGIN=*, FRONTEND_DIST kosong (mesin TIDAK menyajikan UI React),
  default ringan: AI_ENGINE onnx, AI_ONNX_WORKERS 2, PREWARM_ALL_CAMERAS 0; volume `cctv_data:/app/backend/data`, `cctv_storage:/app/backend/storage`,
  `cctv_logs:/app/backend/logs`; tmpfs `/tmp/cctv_hls` size 2G. Tidak expose port publik.
- nginx billing (`docker/nginx.conf`): `location /cctv-engine/` → proxy ke `http://cctv:4200/` dengan `resolver 127.0.0.11 valid=30s` +
  `set $cctv_upstream ...` (agar nginx TETAP start walau service cctv tidak jalan → balas 502 JSON), websocket upgrade, `proxy_buffering off`,
  `proxy_read_timeout 3600s`, `client_max_body_size 50m`. Jadi browser memanggil mesin same-origin: `/cctv-engine/api/...`.
- install.sh/update.sh: aktifkan profile `cctv` (ikuti cara profile wa/radius/myasistant diaktifkan), buat CCTV_SSO_SECRET bila belum ada.
- Billing server-side memanggil mesin di `config('cctv.internal_url')` (default `http://cctv:4200`).
- Dokumentasi `docs/cctv-engine.md` (C1): daftar endpoint REST mesin + body/response ringkas + matriks permission role (admin/teknisi/guest),
  cara mulai stream (HLS/MSE/MJPEG/snapshot) & URL segmen (token via `?token=`), playback & download, event/analitik, PTZ, SSE/websocket.
  Agent C3–C6 boleh membaca langsung source mesin bila doc belum ada.

## 3. Billing inti (C2)
- `billing/config/cctv.php`: `enabled` (env CCTV_ENABLED default true), `internal_url` (env CCTV_INTERNAL_URL default http://cctv:4200),
  `public_path` (env CCTV_PUBLIC_PATH default `/cctv-engine`), `sso_secret` (env CCTV_SSO_SECRET), `token_ttl` 43200.
- `App\Services\Cctv\CctvSso` (§1), `App\Services\Cctv\CctvClient` (HTTP ke mesin dengan systemToken: `get/post/put/delete($path, $data)`, `health(): array`, timeout pendek, error → exception ramah).
- Migration `2026_11_18_400001_create_cctv_tables.php`: `cctv_user_groups` (id, user_id → users cascade, group_id string(64), timestamps, unique(user_id, group_id)).
  Migration `2026_11_18_400002_add_cctv_permissions.php` (pola `2026_11_18_100002_add_payroll_permissions.php`): read `cctv.dashboard`,
  `cctv.live.index`, `cctv.playback.index`, `cctv.events.index`; read+edit `cctv.cameras.index`, `cctv.access.index`, `cctv.settings.index`.
- Menu WebMenu grup baru **"CCTV"** (ikon `fa-video`) — Dashboard CCTV, Live View, Kamera & Grup, Playback, Event & Analitik, Akses Kamera, Pengaturan CCTV;
  RoleController ikut; layouts active state `cctv.*`.
- Partial `resources/views/cctv/_bootstrap.blade.php`: menyuntik
  `window.CCTV = {base: "/cctv-engine", api: "/cctv-engine/api", token, role, user:{id,name,username}, can:{edit_cameras, settings, access}, enabled, online}`
  + memuat `/js/cctv/client.js`. Partial `resources/views/cctv/_nav.blade.php` (tab antar halaman CCTV, hanya yg boleh).
  Halaman bila mesin mati/nonaktif: banner "Server CCTV tidak terhubung" + petunjuk (bukan error 500).
- `public/js/cctv/client.js` (C2): `CctvApi.get(path, params)`, `.post`, `.put`, `.patch`, `.del` (Bearer token, JSON, error → toast billing bila ada / alert),
  `CctvApi.url(path, params)` (menambah `?token=`), `CctvApi.refreshToken()` (fetch `GET /cctv/token` → {token, exp}; auto saat 401), event bus kecil `CctvApi.on/emit`.
- Route web (prefix `cctv`, nama `cctv.`, middleware auth + CheckMenuAccess seperti menu lain):
  `cctv.dashboard` GET `cctv` (C2: ringkasan kamera online/offline per site, bandwidth, storage, event terbaru, status mesin);
  `cctv.token` GET `cctv/token` (C2, JSON token baru, butuh salah satu permission cctv);
  `cctv.settings.index` GET `cctv/pengaturan` + `cctv.settings.update` PUT (C2: pengaturan mesin (system/settings), storage/retensi, kesehatan & self-heal,
  audit log mesin, info koneksi; simpan via API mesin dari JS atau server).
  `cctv.live.index` GET `cctv/live` (C3); `cctv.cameras.index` GET `cctv/kamera` (C4); `cctv.access.index` GET `cctv/akses` +
  `cctv.access.update` PUT `cctv/akses/{user}` (C4, body groups[]); `cctv.playback.index` GET `cctv/playback` (C5); `cctv.events.index` GET `cctv/event` (C5).

## 4. Live View & video wall (C3)
`resources/views/cctv/live.blade.php` + `public/js/cctv/player.js` (port `src/lib/realtimePlayer.ts`, `CameraLiveView.tsx`, `VideoWall.tsx`, `pages/LiveView.tsx`, `NotificationBell.tsx`, `AiDetectionOverlay.tsx`):
grid 1/4/9/16 (+ layout per site/grup), pilih site/grup, overlay kontrol saat hover, fullscreen (dbl-click + ESC), pilih kualitas (main/sub) & mode (HLS stabil/LL/MSE/MJPEG/snapshot sesuai mesin),
status online/offline + alasan error, auto-reconnect, PTZ (ONVIF) bila kamera enablePTZ & role boleh, overlay deteksi AI bila tersedia, bel notifikasi kamera offline.
hls.js dari `https://cdn.jsdelivr.net/npm/hls.js@1.5.18/dist/hls.min.js`. `player.js` mengekspor `window.CctvPlayer.mount(el, camera, opts) → {destroy, setQuality, snapshot}` — dipakai C4 (pratinjau) & C5.

## 5. Kamera, grup & akses (C4)
`resources/views/cctv/cameras.blade.php`: tabel/kartu kamera (status, site, recorder, codec, bandwidth), tambah/edit kamera (semua field `CameraFormDialog.tsx`:
sumber RTSP/snapshot, brand, kredensial, path main/sub, transport, HLS mode, audio, rekaman, smart detection & mode, sensitivitas, area, counting line, PTZ/ONVIF),
probe/tes koneksi, wizard NVR/DVR (`RecorderWizardDialog.tsx`: deteksi channel), aktif/nonaktif, restart stream, hapus (konfirmasi), editor area deteksi (`SmartDetectionEditor.tsx`),
Grup (`GroupManagerDialog.tsx`). Hanya role admin/teknisi yang melihat tombol ubah (cek `window.CCTV.can.edit_cameras`).
`resources/views/cctv/access.blade.php` + `App\Http\Controllers\CctvAccessController` (index, update): daftar user billing yg punya permission cctv →
pilih grup kamera yang boleh dilihat (data grup dari mesin via CctvClient), simpan ke cctv_user_groups, tampilkan role CCTV hasil pemetaan.

## 6. Playback, event & analitik (C5)
`resources/views/cctv/playback.blade.php` (port `pages/Playback.tsx`): pilih kamera & tanggal, timeline rekaman (segmen + penanda motion/event), putar, lompat waktu,
kecepatan, unduh potongan (sesuai endpoint mesin), info storage.
`resources/views/cctv/events.blade.php` (port `pages/Events.tsx` + analytics/faces): daftar event AI (orang/kendaraan/gerak/suara, snapshot, kamera, waktu, filter),
detail event + putar klip, analitik garis hitung (grafik pakai Chart.js bila sudah dipakai billing, jika tidak pakai CDN chart.js@4.4.1), wajah (daftar/registrasi wajah bila mesin mendukung).

## 7. API aplikasi & APK (C6)
- `App\Http\Controllers\Api\StaffCctvApiController` (prefix /api/staff, auth:sanctum, staff.user): `GET /api/staff/cctv/session` →
  `{"enabled":true,"online":true,"base_url":"https://<host>/cctv-engine","token":"...","exp":1790000000,"role":"guest","can":{"edit_cameras":false,"ptz":true}}`
  (403 bila user tak punya permission cctv). mePayload `features.cctv` (punya salah satu permission cctv & config enabled).
- APK MySkynet **1.6.4 (versionCode 12)**: layar **CCTV** (dari tab Menu/Akun sesuai pola fitur): daftar kamera dikelompokkan per site/grup dengan thumbnail snapshot
  & status, pencarian, layar **Live** (player HLS memakai Media3/ExoPlayer — tambahkan dependensi bila belum ada; fallback MJPEG/snapshot bila perlu), grid 2×2,
  fullscreen landscape, PTZ sederhana bila boleh, **Playback** sederhana (pilih tanggal → daftar segmen → putar). Token dari /session, panggil API mesin langsung ke base_url.
  Verifikasi compile maksimal 1× `./gradlew :app:compileSkynetReleaseKotlin --no-daemon -q -Dorg.gradle.jvmargs="-Xmx2g -Dfile.encoding=UTF-8" -Pkotlin.compiler.execution.strategy=in-process` (jangan publishApk).

## Kepemilikan
| Agent | File |
|---|---|
| C1 Mesin & infra | `cctv/**` (salinan mesin + Dockerfile + .dockerignore + README singkat), `docker-compose.yml`, `docker/nginx.conf`, `install.sh`/`update.sh` (bagian cctv), `.env.example` root bila ada, `docs/cctv-engine.md` |
| C2 Billing inti | `config/cctv.php`, `app/Services/Cctv/*`, migrations 400001/400002, `CctvController` (dashboard, token, settings), views `cctv/{_bootstrap,_nav,dashboard,settings}.blade.php`, `public/js/cctv/client.js`, routes cctv, WebMenu, RoleController, layout |
| C3 Live | `cctv/live.blade.php`, `public/js/cctv/player.js`, `public/js/cctv/live.js` (opsional), method `live()` di CctvController (Edit kecil) |
| C4 Kamera & akses | `cctv/cameras.blade.php`, `cctv/access.blade.php`, `public/js/cctv/cameras.js`, `CctvAccessController`, method `cameras()` |
| C5 Playback & event | `cctv/playback.blade.php`, `cctv/events.blade.php`, `public/js/cctv/{playback,events}.js`, method `playback()`/`events()` |
| C6 API & APK | `Api/StaffCctvApiController`, route api, mePayload, `android-staff/**` (CCTV) |
Agar tidak bentrok: C2 membuat `App\Http\Controllers\CctvController` lebih dulu dengan method stub `live()`, `cameras()`, `playback()`, `events()` yang
mengembalikan view masing-masing (`view('cctv.live')` dst.) + semua route; C3–C5 cukup membuat view & JS-nya (boleh Edit kecil method miliknya bila perlu data tambahan).
Setiap view halaman: `@extends('layouts.app')`, `@section('title', ...)`, `@include('cctv._bootstrap')`, `@include('cctv._nav')`.

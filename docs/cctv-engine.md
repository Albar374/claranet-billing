# Mesin CCTV (`cctv/backend`) — Referensi API

Mesin = salinan backend **CCTV Monitoring Lite** (Node 22 + Express + FFmpeg + ONVIF + ONNX) yang
berjalan sebagai service Docker `cctv` (profile `cctv`). Mesin **tidak** menyajikan UI; tampilan dibuat
di billing (Blade). Sumber kebenaran tetap kode di `cctv/backend/src/routes/*.js` — dokumen ini ringkasan.

## 0. Alamat & konvensi

| Pemanggil | Base URL | Contoh |
|---|---|---|
| Browser / APK | `https://<host>/cctv-engine` (nginx billing, same-origin) | `GET /cctv-engine/api/cameras` |
| Server billing (PHP) | `config('cctv.internal_url')` = `http://cctv:4200` | `GET http://cctv:4200/api/health` |

- nginx membuang prefix `/cctv-engine` → mesin selalu melihat path `/api/...`.
- **Semua path di bawah ditulis tanpa prefix** (`/api/...`). Browser WAJIB menambahkan `/cctv-engine`.
- PENTING: URL yang DIKEMBALIKAN mesin (`streamUrl` dari `/start`, `snapshotPath` event) berbentuk
  `/api/...` (absolut tanpa prefix) → klien harus menambah prefix `/cctv-engine` sendiri.
  URL segmen di dalam playlist `.m3u8` relatif (nama file) sehingga otomatis benar.
- Body & respons JSON (`Content-Type: application/json`, batas body 10 MB). Error: `{"error":"pesan"}`
  dengan status 400/401/403/404/409/500/503/504.
- Bila mesin mati, nginx membalas **502** `{"error":"Server CCTV tidak terhubung"}`.
- Waktu: `ts` ISO-8601; parameter playback/download memakai **Unix detik**; `date` = `YYYY-MM-DD`
  ditafsirkan pada zona waktu container (`TZ=Asia/Jakarta` di compose).

## 1. Autentikasi

### 1.1 Token
`Authorization: Bearer <token>` **atau** query `?token=<token>` (wajib untuk `<video>`, `<img>`, hls.js
tanpa header, WebSocket, SSE `EventSource`, unduhan).

Format: `base64url(JSON payload) + "." + base64url(HMAC_SHA256(bagianPertama, AUTH_SECRET))`.
`AUTH_SECRET` mesin = `CCTV_SSO_SECRET` billing.

### 1.2 Token SSO billing (dipakai UI billing & APK)
Payload dicetak `App\Services\Cctv\CctvSso`:
```json
{"jti":"uuid","sub":"billing-12","username":"budi","name":"Budi","role":"admin|teknisi|guest",
 "allowedGroups":["Gedung A"],"iat":1790000000,"exp":1790043200,"sso":"billing"}
```
Aturan mesin untuk `sso === "billing"` (`core/ssoAuth.js`):
- `exp` WAJIB (detik Unix) dan harus > sekarang; tanpa `exp`/kedaluwarsa → **401**.
- `role` harus `admin`, `teknisi`, atau `guest`; `sub` & `username` wajib.
- **Tidak** dicari di `users.json` — akun virtual dibentuk dari payload (selalu aktif).
- Logout (`POST /api/auth/logout`) memasukkan `jti` ke blacklist → token itu mati.
- Akses kamera: `allowedGroups` kosong/tidak ada → **semua grup** (`cameraAccess:"all"`);
  berisi → hanya kamera yang `site`-nya ada di daftar (`cameraAccess:"selected"`).
  Opsional: `canControlPTZ:true|false` (menimpa izin PTZ role), `cameraAccess` eksplisit (`"all"|"selected"`) dan `allowedCameras` (id kamera satuan).
  Admin selalu semua kamera.
- **ID grup = nama grup** (= field `site` pada kamera, mis. `"Gedung A"`). Simpan nama itu di
  `cctv_user_groups.group_id`.
- Permission diturunkan dari role (matriks §1.4). Opsional payload `permissions` (objek boolean)
  menimpa per kunci.

### 1.3 Akun lokal mesin (darurat)
- `POST /api/auth/login` body `{username,password}` → `{user, token}` (token lokal tanpa exp, berlaku
  sampai logout; dicek ke `users.json` tiap request).
- `GET /api/setup/status` → `{required:boolean, ssoOnly:boolean}`. `required` true bila belum ada akun lokal.
  Ini **tidak** memblokir API: token SSO langsung bisa dipakai walau setup belum dilakukan.
- `POST /api/setup/admin` body `{username,password}` → 201 `{user, token}` (hanya bila belum ada akun lokal;
  409 bila sudah). Dengan `SETUP_REQUIRES_SSO=true` (default di compose billing) endpoint ini WAJIB
  disertai token SSO **admin**; tanpa itu 403 — mencegah orang luar merebut mesin lewat setup wizard.

### 1.4 Matriks permission per role

Kunci izin mesin: `canAddCamera, canEditCamera, canDeleteCamera, canRestartStream, canViewManagement,
canPlayAudio, canViewStats, canControlPTZ, canViewPlayback, canViewEvents, canManageSettings`.
`admin` melewati SEMUA pemeriksaan izin (`requirePermission`) dan `requireRole("admin")`.

| Izin | admin | teknisi | guest |
|---|:-:|:-:|:-:|
| Lihat kamera/live/stats/grup (cukup token sah + akses grup) | ya | ya | ya |
| canViewStats, canPlayAudio | ya | ya | ya |
| canControlPTZ (PTZ + uji PTZ) | ya | ya | – (ya bila payload `canControlPTZ:true`) |
| canViewPlayback (playback, snapshot-at, unduh, segmen rekaman) | ya | ya | ya |
| canViewEvents (daftar event, snapshot/video event, storage-status) | ya | ya | ya |
| canAddCamera (tambah, import, scan channel NVR) | ya | ya | – |
| canEditCamera (ubah kamera, probe, detect-stream, fix-encoding, grup, wajah, reset analitik, trigger event) | ya | ya | – |
| canRestartStream | ya | ya | – |
| canViewManagement | ya | ya | – |
| canDeleteCamera | ya | – | – |
| canManageSettings (pengaturan rekaman/storage, hapus rekaman/event, cleanup) | ya | – | – |
| Role `admin` saja: `/api/users/*`, `/api/audit/*`, `/api/system/disks`, `/api/system/folders`, `/api/system/self-heal` | ya | – | – |

Tambahan: admin & teknisi menerima kamera **dengan password** (`revealSecret`) di `GET /api/cameras`
dan `GET /api/stats`; guest menerima kamera tanpa `password` (ada `hasPassword`, `rtspUrl` dimasking).

Kolom "Role" di tabel endpoint di bawah: **semua** = token sah (role apa pun);
nama izin = butuh izin itu (admin selalu lolos); **admin** = role admin saja.
Semua aksi per kamera juga dicek akses grup → 403 bila kamera di luar `allowedGroups`.

## 2. Endpoint publik

| Method | Path | Keterangan |
|---|---|---|
| GET | `/api/health` | `{ok:true,name,port,auth,time}` — tanpa token. Dipakai healthcheck & `CctvClient::health()`. |
| GET | `/api/setup/status` | lihat §1.3 |
| POST | `/api/setup/admin` | lihat §1.3 |
| POST | `/api/auth/login` | lihat §1.3 |

## 3. Auth (`/api/auth`) — token sah

| Method | Path | Body | Respons |
|---|---|---|---|
| GET | `/api/auth/me` | – | `{user}`; untuk SSO: `{id,username,name,role,active:true,permissions,allowedGroups,cameraAccess,allowedCameras,preferences:{pinnedCameraIds},sso:"billing",exp}` |
| PATCH | `/api/auth/preferences` | `{pinnedCameraIds:[id...]}` (maks 500) | `{user}` (SSO: disimpan di `data/sso-preferences.json` per `sub`) |
| POST | `/api/auth/password` | `{currentPassword,newPassword}` | `{user}`; akun SSO → 400 (password dikelola billing) |
| POST | `/api/auth/logout` | – | 204; `jti` di-blacklist |

## 4. Kamera (`/api/cameras`)

Objek kamera (field utama, dari `core/cctv.js normalizeCamera`):
```
id, name, site (=grup), ip, brand ("Universal"|"Hikvision"|"Dahua"|...), enabled, status ("online"|"offline"|"starting"),
sourceType ("RTSP"|"RTSP+ONVIF"|"MJPEG"|"HLS"|"SNAPSHOT"), streamType ("HLS Stable"|"HLS Low Latency"|"MJPEG"),
streamQuality, rtspTransport ("tcp"|"udp"|"auto"), hlsMode ("copy"|"transcode"), rtspPort, onvifPort, httpPort,
sourcePath, subPath, displayAspect ("auto"|"16:9"|"4:3"), cropEdges{top,right,bottom,left %}, videoCodec, subVideoCodec,
deviceType ("IP"|"DVR"|"XVR"|"NVR"), recorderId, recorderName, channel, snapshotFps (1-10), snapshotResolution ("auto"|"device"|"LxT"),
username, password (hanya admin/teknisi; tulis "" + clearPassword:true untuk mengosongkan; kosong = tidak diubah),
hasPassword, rtspUrl (dimasking untuk guest), audioMode ("Auto"|"Enable"|"Disable"), enableAudio, hasAudioPackets,
enablePTZ, enableRecording, enableNotifications, enableSoundDetection, enableSmartDetection,
motionSensitivity (0-100), aiSensitivity (0-100), detectResolution ("Auto"|"1080p"|"720p"|"480p"|"360p"|"144p"), detectFps,
recordingMode ("continuous"|"event"), recordMode (""|"copy"|"transcode"), recordResolution, preMotionSeconds, postMotionSeconds,
segmentDuration, enableAudioRecording, motionArea {x,y,w,h}|null (0..1),
excludeAreas [{type:"rect",x,y,w,h,enabled,name} | {type:"polygon",points:[{x,y}],enabled,name}] (0..1),
countingLine {enabled,x1,y1,x2,y2,inDirection:"positive"|"negative"} (0..1), detectionModes ["pixel","human","pet","vehicle","face","faceRecognition"],
gridProfile/singleProfile ("main"|"sub", dari setelan grup), lastSeen, errorHistory[],
rtc {main, sub}|null (nama stream go2rtc untuk live WebRTC; null bila WebRTC mati atau sumber bukan RTSP/ONVIF — lihat §14)
```

| Method | Path | Role | Body / query | Respons |
|---|---|---|---|---|
| GET | `/api/cameras` | semua | – | `Camera[]` (tersaring akses grup) |
| POST | `/api/cameras` | canAddCamera | objek kamera (`ip` wajib; `site` harus grup yg dimiliki bila akses terbatas) | 201 `Camera` |
| PUT | `/api/cameras/:id` | canEditCamera | sebagian field | `Camera`; stream otomatis di-stop bila field stream berubah |
| DELETE | `/api/cameras/:id` | canDeleteCamera | – | 204 |
| POST | `/api/cameras/:id/restart` | canRestartStream | – | `{ok:true}` (stop semua sesi; penonton berikut memulai ulang) |
| POST | `/api/cameras/:id/ptz` | canControlPTZ | `{action, speed?, duration?}` action: `up,down,left,right,upLeft,upRight,downLeft,downRight,home,zoomIn,zoomOut,stop` | `{ok,mode,duration,warning?}` |
| POST | `/api/cameras/:id/ptz/test` | canControlPTZ | – | hasil uji koneksi ONVIF |
| POST | `/api/cameras/:id/probe?deep=1` | canEditCamera | – | `{camera, probe}` |
| POST | `/api/cameras/probe-all?deep=1` | canEditCamera | – | `[{camera, probe}]` |
| POST | `/api/cameras/probe-test` | canEditCamera | objek kamera belum disimpan | `{camera, probe:{ok,info?:{streams[]},error?}}` |
| POST | `/api/cameras/detect-stream` | canEditCamera | `{ip, rtspPort?, httpPort?, username?, password?, sourceType?, brand?}` | `{ok, method, candidates[], tried, durationMs}` |
| POST | `/api/cameras/detect-channels` | canAddCamera | `{ip, rtspPort?, onvifPort?, httpPort?, sdkPort?, username, password, brand?, deviceType?:"DVR"|"XVR"|"NVR", rtspTransport?, channelCount? (1-64)}` (wizard NVR/DVR) | `{ok, deviceType, method, template, channels:[{channel,ok,path,subPath?,codec?,...}], tried, durationMs}` |
| POST | `/api/cameras/:id/fix-encoding` | canEditCamera | – (Hikvision ISAPI: ubah kanal H.265→H.264) | `{changed,from,to,channel,camera}` |
| GET | `/api/cameras/:id/device-encoding` | canEditCamera | – | `{channel,codec,rawCodec,width,height}` |
| GET | `/api/cameras/bulk/export` | canEditCamera | – | `{exportedAt, cameras}` (DENGAN password — jangan dicatat) |
| POST | `/api/cameras/bulk/import` | canAddCamera | `{cameras:[...], mode:"replace"|"append"}` | `Camera[]` |

Detail body `detect-channels`/`detect-stream`: lihat `services/streamDiscovery.js` dan UI
`ref/cctv/src/components/RecorderWizardDialog.tsx`, `CameraFormDialog.tsx`.

## 5. Grup (`/api/groups`)
Grup = nilai `site` kamera + setelan tampilan. Membuat grup = PUT nama baru; memindah kamera = PUT kamera `site`.

| Method | Path | Role | Body | Respons |
|---|---|---|---|---|
| GET | `/api/groups` | semua | – | `[{name, gridProfile:"sub"|"main", singleProfile, gridSize: null|2|23|3|4|6, updatedAt, cameraCount}]` (akun terbatas: hanya grup berisi kamera miliknya) |
| GET | `/api/groups/:name` | semua | – | setelan grup |
| PUT | `/api/groups/:name` | canEditCamera | `{gridProfile?, singleProfile?, gridSize?}` | grup |
| DELETE | `/api/groups/:name` | canEditCamera | – | `{deleted}`; 409 bila masih dipakai kamera |

## 6. Live stream (`/api/streams`)

Gunakan `?vid=<viewerId acak per browser>` agar penonton terhitung benar (opsional).
Query `profile=sub|main` (grid → `sub`, satu kamera besar → `main`; lihat `camera.gridProfile/singleProfile`).

### 6.1 HLS (paling kompatibel; hls.js / Safari / ExoPlayer)
1. (opsional) `POST /api/streams/:id/start?vid=...` → `{ok, ready, streamUrl:"/api/streams/:id/index.m3u8?output=...&token=...&vid=...", pid}`.
   Untuk kamera `streamType:"MJPEG"` → `streamUrl` `.../video.mjpg?...`; 504 `{error}` bila kamera tak mengirim frame.
2. Putar `GET /cctv-engine/api/streams/:id/index.m3u8?token=...&vid=...&profile=sub` langsung (playlist ini juga
   memulai ffmpeg sendiri; menunggu s.d. `HLS_START_TIMEOUT_MS`). Bila belum siap → playlist kosong (200) → hls.js retry.
   504 `{error}` bila ffmpeg mati (pesan alasan ramah dari `streamError.js`).
   Baris segmen di playlist sudah diberi `?output=..&token=..&vid=..` → `GET /api/streams/:id/<segmen>.ts|.m4s`.
3. Heartbeat: `POST /api/streams/:id/ping?vid=...` tiap ±10 dtk selama ditonton (sesi berhenti sendiri setelah idle `STREAM_IDLE_MS`).
   Saat menutup: `POST /api/streams/:id/leave?vid=...`.
- `POST /api/streams/:id/stop` → `{stopped:[...]}` (paksa hentikan).
- `POST /api/streams/:id/fallback` → `{ok, fallback:"transcode"}` (set `hlsMode` transcode & restart; untuk kamera H.265/gambar rusak).

### 6.2 MSE realtime (latensi rendah, fMP4)
- WebSocket (disarankan, tidak makan kuota 6 koneksi): `wss://<host>/cctv-engine/api/streams/:id/live.ws?token=...&profile=sub&vid=...`
  → pesan biner fMP4 (`binaryType="arraybuffer"`); kotak init `ftyp+moov` dulu. Codec dibaca dari `avcC` moov
  (fallback `video/mp4; codecs="avc1.42E01E"`). Ditolak sebelum handshake: 401/403/404/409 (409 = kamera nonaktif /
  tidak mendukung realtime → pakai HLS). Port dari `ref/cctv/src/lib/realtimePlayer.ts`.
- HTTP chunked: `GET /api/streams/:id/live.mp4?token=...&profile=sub` (respons tak berujung); 409 `{error, fallback:"hls"}`.
- `GET /api/streams/realtime/status` → status sesi realtime.

### 6.3 MJPEG
`GET /api/streams/:id/video.mjpg?token=...` → `multipart/x-mixed-replace` (pakai `<img src>`). Untuk kamera bertipe MJPEG
panggil `/start` dulu.

### 6.4 Snapshot live (thumbnail)
`GET /api/streams/:id/snapshot.jpg?token=...&profile=sub` → `image/jpeg` satu frame terbaru (cache 10 dtk per kamera,
maks 3 ambil bersamaan; ditambahkan untuk billing/APK). 409 kamera nonaktif, 504 gagal ambil frame.

### 6.5 Info & status
| Method | Path | Respons |
|---|---|---|
| GET | `/api/streams/status` | daftar sesi HLS/MJPEG: `[{key,id,output,state,diagnostics,hlsMode,pid,status,startedAt,lastRequestAt,idleSeconds,error,...}]` |
| GET | `/api/streams/:id/info` | `{camera, streams:[...]}` |

## 7. Playback, rekaman & unduh (`/api/streams/:id/...`) — canViewPlayback

Rekaman = segmen `storage/record_hls/<id>/seg_<unix>.ts` (bila `enableRecording`).

| Method | Path | Query | Respons |
|---|---|---|---|
| GET | `/api/streams/:id/playback-info` | `date=YYYY-MM-DD` (wajib), `start?`,`end?` (unix) | `{hasRecording, firstSegmentUnixTime, lastSegmentUnixTime, segmentMappings:[{ts, offset, duration}], diskUsageBytes}` — `segmentMappings` = blok rekaman kontinu; `offset` = detik dalam playlist VOD. Timeline: posisi player `t` ↔ waktu nyata `ts + (t - offset)`. |
| GET | `/api/streams/:id/playback.m3u8` | `date` (wajib), `start?`,`end?`, `token` | playlist VOD (`#EXT-X-DISCONTINUITY` di celah); segmen diberi token otomatis |
| GET | `/api/streams/:id/snapshot-at` | `time=<unix>`, `token` | `image/jpeg` dari rekaman (thumbnail timeline) |
| GET | `/api/streams/:id/download` | `start`,`end` (unix, wajib), `token` | file MP4 (`Content-Disposition: attachment; cctv_<id>_<start>_<end>.mp4`); 404 bila tak ada segmen |
| DELETE | `/api/streams/:id/recordings/today?date=YYYY-MM-DD` | canManageSettings | `{ok, deletedCount}` |
| DELETE | `/api/streams/:id/recordings/all` | canManageSettings | `{ok}` |

Event (motion/AI) sebagai penanda timeline: ambil `GET /api/events` lalu saring `cameraId` & rentang waktu.

## 8. Event & pengaturan rekaman (`/api/events`)

Objek event: `{id, cameraId, cameraName, site, ts, endTime|null, type, score, snapshotPath:"/api/events/snapshot/<id>", videoPath:null, isOngoing}`.
`type`: `motion`, `sound`, `person`, kelas hewan (`cat`,`dog`,`bird`,...) atau kendaraan (`car`,`motorcycle`,`bus`,`truck`,`bicycle`) — lihat `core/eventReason.js`, `core/detectionTaxonomy.js`. Maks 1000 event tersimpan.

| Method | Path | Role | Body / query | Respons |
|---|---|---|---|---|
| GET | `/api/events` | canViewEvents | – | `Event[]` terbaru dulu (tersaring akses grup) |
| GET | `/api/events/snapshot/:id` | canViewEvents | `token` | `image/jpeg` (kotak deteksi tergambar) |
| GET | `/api/events/video/:id` | canViewEvents | `token` | `video/mp4` bila ada (saat ini klip = putar playback di sekitar `ts`) |
| POST | `/api/events/trigger` | canEditCamera | `{cameraId, type:"motion"|"sound"}` | 201 event (uji notifikasi) |
| DELETE | `/api/events/:id` | canManageSettings | – | `{ok}` |
| DELETE | `/api/events/:id/snapshot` | canManageSettings | – | `{ok}` |
| POST | `/api/events/clear` | canManageSettings | – | `{ok}` |
| GET | `/api/events/settings` | semua | – | `{retentionDays, maxStorageGb, telegramBotToken (dimasking "••••••" bila bukan canManageSettings), telegramChatId, recordingMode, preMotionSeconds, postMotionSeconds, segmentDuration, enableAudioRecording, customStorageDir}` |
| POST | `/api/events/settings` | canManageSettings | sebagian field di atas | settings baru (ganti `customStorageDir` → semua stream di-restart) |
| GET | `/api/events/storage-status` | canViewEvents | – | `{usedBytes, maxBytes, recordingMode, maxStorageGb, retentionDays, diskTotal, diskAvailable, cpuUsage, ramUsage, ramTotal, ramFree, ramUsed, diskReadMb, diskWriteMb}` |
| POST | `/api/events/cleanup` | canManageSettings | – | `{ok}` (jalankan pembersihan retensi sekarang; otomatis tiap 30 menit) |

## 9. Analitik garis hitung (`/api/analytics`)

| Method | Path | Role | Respons |
|---|---|---|---|
| GET | `/api/analytics` | semua | `[{cameraId, day, live:{human,vehicle,pet,other,vehicleByType}, counters:{human:{in,out}, vehicle:{in,out}, vehicleByType:{car:{in,out}...}}, lastUpdate}]` (hanya kamera yang sudah punya data sejak mesin start) |
| GET | `/api/analytics/:id` | semua | satu objek seperti di atas |
| GET | `/api/analytics/:id/history` | semua | `{"YYYY-MM-DD": counters, ...}` (31 hari) |
| POST | `/api/analytics/:id/reset` | canEditCamera | objek analitik hari ini (dinolkan) |

`live` = objek terlihat di frame sekarang; `counters` = lintasan garis hari ini. Garis diatur lewat `countingLine` kamera.

## 10. Wajah (`/api/faces`)

| Method | Path | Role | Body | Respons |
|---|---|---|---|---|
| GET | `/api/faces/status` | semua | – | `{available, reason|null, matchThreshold}` |
| GET | `/api/faces` | semua | – | `[{id,name,note,sampleCount,createdAt,updatedAt}]` |
| POST | `/api/faces/analyze` | canEditCamera | `{image:"data:image/jpeg;base64,..."}` | `{faces:[{box,score,descriptor:number[128]}]}`; 503 bila model tak tersedia/sibuk |
| POST | `/api/faces` | canEditCamera | `{name, note?, descriptors:[[128 angka]...]}` | 201 orang |
| PUT | `/api/faces/:id` | canEditCamera | `{name, note?, descriptors?}` | orang |
| POST | `/api/faces/:id/samples` | canEditCamera | `{descriptor:[128]}` | orang |
| DELETE | `/api/faces/:id` | canEditCamera | – | `{deleted:true}` |

Alur registrasi: foto → `analyze` → pilih 1 wajah → `POST /api/faces` dengan `descriptors:[descriptor]`.
Pengenalan aktif pada kamera dengan `detectionModes` berisi `face` + `faceRecognition`.

## 11. Statistik, sistem, audit, user

| Method | Path | Role | Respons |
|---|---|---|---|
| GET | `/api/stats` | semua | `{cameras:[Camera + status runtime, viewerCount, bandwidthKbps, pullBandwidthKbps, outBytesPerSec, pullBytesPerSec, latencyMs, activeViewers[]], traffic, totals:{total,enabled,disabled,online,starting,offline,streaming,viewers,bandwidthKbps,pullBandwidthKbps}}` — sumber utama dashboard (online/offline per site) |
| GET | `/api/stats/traffic` | semua | laju trafik terbaru |
| GET | `/api/stats/traffic/history?range=1h|24h|...` | semua | riwayat trafik (`modules/stats/trafficHistoryStore.js`) |
| GET | `/api/system/status` | semua | `{ok, app, env, auth, streamProfile, hlsStartTimeoutMs, streamIdleMs, activeStreams, dataDir, storageDir, ffmpeg:{ok,version}, ffprobe, time}` |
| GET | `/api/system/self-heal` | admin | status worker self-healing (storage, sesi, lag thread utama) |
| GET | `/api/system/disks` | admin | `[{filesystem,size,used,avail,usePercentage,mountPoint,formatType,isReadOnly}]` (disk container) |
| GET | `/api/system/folders?path=/` | admin | `[{name,path}]` (pemilih `customStorageDir`) |
| GET | `/api/audit?limit=&cursor=&actor=&action=&outcome=` | admin | halaman audit `{items:[{id,ts,action,outcome,actor:{id,username,role},target,details,ip,userAgent}], nextCursor}` (terbaru dulu, limit maks 200; `cursor` = `id` terakhir) |
| GET | `/api/audit/export` | admin | unduhan JSON seluruh audit (`?token=`) |
| POST | `/api/audit/clear` | admin | `{ok}` |
| GET/POST/PUT/DELETE | `/api/users[/:id]` | admin | akun LOKAL mesin (darurat). Body `{username,password,role,active,permissions,allowedGroups,cameraAccess,allowedCameras}` |

Catatan: UI asli memanggil `POST /api/system/folders` dan `POST /api/system/disks/format`, tetapi backend
TIDAK punya rute itu (404) — jangan dipakai.

## 12. Notifikasi realtime (SSE)

- Gabungan (disarankan, 1 koneksi): `GET /api/streams/events?ids=cam1,cam2,...&token=...` (maks 200 id, yang tak boleh
  diakses dibuang). Pesan pertama `{"connected":true,"cameraIds":[...]}`; heartbeat komentar `: heartbeat` tiap 15 dtk.
- Per kamera: `GET /api/streams/:id/events?token=...` (pesan sama tanpa `cameraId`).

Jenis pesan (`data:` JSON, gabungan selalu membawa `cameraId`):
| Bentuk | Arti |
|---|---|
| `{ts, motion:boolean, boxes:[{x,y,w,h}], activity, frame:{width,height}}` (tanpa `type`) | gerak piksel |
| `{type:"ai-motion", ts, frameAt, predictions:[{class, score, bbox:[x,y,w,h]}]}` | deteksi AI (overlay; koordinat piksel frame deteksi) |
| `{type:"face", ts, faces:[{box,score,frameWidth,frameHeight,match:{name,personId,confidence}|null}]}` | wajah |
| `{type:"count", ts, crossings:[...], counters}` | lintasan garis hitung |

Kamera offline: tidak ada pesan SSE khusus — poll `GET /api/stats` (mis. tiap 10–15 dtk) dan bandingkan `status`
(lihat `ref/cctv/src/components/NotificationBell.tsx`). Event baru: poll `GET /api/events`.

## 13. Lingkungan service `cctv` (compose)

`PORT=4200`, `HOST=0.0.0.0`, `AUTH_SECRET=${CCTV_SSO_SECRET}`, `REQUIRE_AUTH=true`, `CORS_ORIGIN=*`, `FRONTEND_DIST=` (kosong
= tidak menyajikan UI), `SETUP_REQUIRES_SSO=true`, `AI_ENGINE=onnx`, `AI_ONNX_WORKERS=2`, `PREWARM_ALL_CAMERAS=0`,
`TZ=Asia/Jakarta`. Volume: `cctv_data` (`data/`: cameras.json, users.json, events.json, settings.json, audit.ndjson, blacklist.json,
faces, sso-preferences.json), `cctv_storage` (rekaman, snapshot event), `cctv_logs`. tmpfs `/tmp/cctv_hls` 2 GB (segmen live).
Variabel tuning lain: `cctv/backend/.env.example`.

## 14. Live view WebRTC (go2rtc)

Kontrak lengkap: `docs/cctv-webrtc-contract.md`. Ringkas:

**Service `go2rtc`** (compose, profile `cctv`, image `alexxit/go2rtc:1.9.15`).
- Config = `cctv/go2rtc/go2rtc.yaml` di-mount **read-only** ke `/config/go2rtc.yaml` (`${VAR:default}` disubstitusi
  go2rtc dari env container). Stream dinamis hanya di memori go2rtc; kredensial kamera tidak pernah ke disk.
- Network: go2rtc HANYA di `cctv_net` (bersama `web` dan `cctv`; keduanya tetap juga di `default`).
- API `:1984` tidak di-publish dan dibatasi `api.allow_paths: [/api, /api/streams, /api/webrtc, /api/ws]`.
  `exec.allow_paths: [ffmpeg]`, `echo.allow_paths: []`. RTSP server hanya `127.0.0.1:8554` (loopback; dibutuhkan
  sumber `ffmpeg:` untuk transcode). RTMP/SRTP mati. Logger go2rtc menyamarkan `://user:pass@` → `://***@`.
- Port publik hanya media WebRTC: `${GO2RTC_WEBRTC_PORT:-8555}` **TCP + UDP** (port dalam = port luar).
  Kandidat ICE: `stun:<port>` (IP publik via STUN) + `GO2RTC_WEBRTC_CANDIDATE` (opsional `IP:port`; kosong diabaikan).
- Env `.env`: `GO2RTC_WEBRTC_PORT=8555`, `GO2RTC_WEBRTC_CANDIDATE=`, opsional `GO2RTC_URL=` (kosong = WebRTC mati).

**Mesin** (`src/stream/go2rtcSync.js`, env `GO2RTC_URL=http://go2rtc:1984`).
- Nama stream: `rtcName(id, "main")` = `"cam_" + id.replace(/[^A-Za-z0-9_-]/g,"_")`, sub = `+ "_sub"`.
  Bila kamera tidak punya sub-stream berbeda (path sub = path main), `rtc.sub` = nama main.
- Hanya kamera `enabled` ber-IP dengan `sourceType` `RTSP`/`RTSP+ONVIF`. Sumber = `buildSourceUrl` (lengkap kredensial);
  `hlsMode:"transcode"` menambah sumber kedua `ffmpeg:<url rtsp>#video=h264` (dipakai go2rtc hanya bila browser tak
  menerima codec asli, mis. H.265).
- Sinkron: saat start, setelah create/update/delete/bulk import (debounce 500 ms), restart kamera (PUT paksa), dan
  tiap 60 detik (go2rtc restart = stream hilang). Diff: `GET /api/streams`; `PUT /api/streams?name=&src=[&src=]` untuk
  yang hilang/berubah; `DELETE /api/streams?src=<nama>` untuk `cam_*` yang tak diinginkan lagi. Gagal → `console.warn`
  (dijarangkan 5 menit, kredensial di-redact), tidak pernah crash.
- go2rtc 1.9.15 mengubah stream di memori lalu mencoba menulis config; karena config read-only ia menjawab
  **400 "...read-only file system"** — mesin menganggap itu sukses (400 dengan pesan lain = gagal).
- Kamera dengan `#`, spasi, kutip, atau backslash di URL sumber (ip/path) → tidak didaftarkan, `rtc:null`
  (mencegah injeksi parameter go2rtc / argumen ffmpeg). Tabrakan nama (mis. id `a.b` & `a/b`): kamera pertama
  menang, berikutnya `rtc:null` + peringatan log.

| Method | Path | Role | Respons |
|---|---|---|---|
| GET | `/api/rtc/authorize?src=<nama>` | semua (token Bearer / `?token=`) | 204 boleh; 401 token tidak sah (middleware); 403 nama tak dikenal / kamera bukan RTSP / tidak berhak (aturan `aksesKamera.js`). Tanpa memanggil go2rtc. Dipakai nginx `auth_request`. |
| GET | `/api/rtc/status` | admin, teknisi | `{enabled, online, version, streams, registered, lastSyncAt, lastError}` (`streams` = jumlah `cam_*` di go2rtc) |

**nginx** `location ^~ /cctv-rtc/` → `http://go2rtc:1984` (prefix dibuang). Hanya `/cctv-rtc/api/webrtc` dan
`/cctv-rtc/api/ws`; path lain 404 JSON. `src` wajib `^cam_[A-Za-z0-9_-]+$` (selain itu 403); ke go2rtc HANYA
`?src=<src>` (name=/dst=/token dibuang). Method hanya GET/POST (+ preflight `OPTIONS` → 204 CORS tanpa auth);
`limit_req` 20 r/s burst 40 per IP (429). Setiap request lewat `auth_request /_cctv_rtc_auth` →
`http://cctv:4200/api/rtc/authorize?src=$arg_src&token=$arg_token` (header Authorization ikut, body tidak).
401/403 → JSON; mesin/go2rtc mati → 502 `{"error":"WebRTC tidak tersedia"}`. Header `Authorization` tidak diteruskan
ke go2rtc. CORS `Access-Control-Allow-Origin: *` (token di query/Authorization, tanpa cookie).
Access log nginx memakai format `skynet_redacted` (`token=` disamarkan; berlaku juga untuk `/cctv-engine/`).

**Sinyal klien** (terverifikasi go2rtc v1.9.15): `POST /cctv-rtc/api/webrtc?src=<rtc.main|rtc.sub>&token=<token>`,
`Content-Type: application/sdp`, body SDP offer → **201** `application/sdp` body SDP answer lengkap (non-trickle).
Detail & kode error: kontrak §5.

**Uji di server**
```
docker compose ps go2rtc                                   # Up
docker compose exec cctv node -e "fetch(process.env.GO2RTC_URL+'/api/streams').then(r=>r.json()).then(j=>console.log(Object.keys(j)))"
curl -s -H "Authorization: Bearer $ADMIN_TOKEN" http://localhost:8090/cctv-engine/api/rtc/status
curl -si "http://localhost:8090/cctv-rtc/api/streams"      # 404 (tidak terbuka)
curl -si -X POST "http://localhost:8090/cctv-rtc/api/webrtc?src=cam_x"   # 401 tanpa token
```

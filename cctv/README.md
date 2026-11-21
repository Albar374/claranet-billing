# Mesin CCTV (service `cctv`)

Salinan backend **CCTV Monitoring Lite** (Node 22 + Express + FFmpeg + ONVIF + AI ONNX) untuk stack
billing. Mesin hanya menyediakan API & stream; tampilan ada di menu **CCTV** billing.

- Referensi API: [`docs/cctv-engine.md`](../docs/cctv-engine.md).
- Login: SSO token dari billing (`AUTH_SECRET` mesin = `CCTV_SSO_SECRET` di `.env` root). Akun lokal
  mesin hanya untuk darurat dan setup-nya butuh token SSO admin (`SETUP_REQUIRES_SSO=true`).
- Jaringan: tidak ada port publik. Browser → nginx billing `/cctv-engine/` → `http://cctv:4200/`.

## Menjalankan
```bash
# install.sh / update.sh otomatis: isi CCTV_SSO_SECRET & tambah "cctv" ke COMPOSE_PROFILES
docker compose --profile cctv up -d --build cctv
docker compose logs -f cctv
curl -s http://localhost:<APP_PORT>/cctv-engine/api/health
```
Matikan: set `CCTV_ENABLED=false` dan hapus `cctv` dari `COMPOSE_PROFILES` di `.env`, lalu `docker compose stop cctv`.

## Data
Volume `cctv_data` (kamera, event, setelan, audit, wajah), `cctv_storage` (rekaman & snapshot event),
`cctv_logs`; segmen live di tmpfs `/tmp/cctv_hls` (2 GB). Data kamera berisi password perangkat —
jangan dibagikan/dicatat.

## Perubahan dari mesin asli
- `core/ssoAuth.js` + `core/auth.js` + `middleware/authMiddleware.js`: token `sso:"billing"` (wajib `exp`,
  akun virtual, `allowedGroups` kosong = semua grup, izin per role admin/teknisi/guest).
- `routes/authRoutes.js`: `/me`, `/preferences` untuk akun SSO (`data/sso-preferences.json`); ganti password ditolak.
- `routes/setupRoutes.js`: setup akun lokal dikunci ke admin SSO bila `SETUP_REQUIRES_SSO=true`.
- `FRONTEND_DIST` kosong = tidak menyajikan UI.
- Tambahan: `GET /api/streams/:id/snapshot.jpg` (thumbnail live), `GET /api/system/self-heal`.
- Image tanpa `dist` frontend; `tzdata` + `TZ=Asia/Jakarta`.

Tes: `cd cctv/backend && npm ci && node --test` (butuh dependensi native tfjs/onnx).

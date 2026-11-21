# Troubleshooting

Masalah umum saat menjalankan Skynet Billing dengan Docker, beserta solusinya.

## Docker

**Daemon tidak jalan**
```
Cannot connect to the Docker daemon...
```
→ Jalankan Docker Desktop: `open -a Docker` (macOS), tunggu sampai siap.

**`docker-compose` tidak dikenal**
→ Pakai `docker compose` (v2, dua kata), bukan `docker-compose`.

## Web / nginx

**502 Bad Gateway setelah container `app` dibuat ulang**
nginx sempat men-cache IP container `app` saat config dimuat. Fork ini sudah menambal `nginx.conf`
dengan Docker resolver + upstream variabel:
```nginx
resolver 127.0.0.11 valid=10s ipv6=off;
set $upstream_app app:9000;
fastcgi_pass $upstream_app;
```
Bila masih 502: `docker compose restart web`.

**Halaman login tak bisa ditembus via curl**
Form login memakai **captcha** (fitur asli, perlu manusia). Uji otentikasi di level aplikasi:
```bash
make artisan c="tinker --execute=\"echo \\Auth::validate(['username'=>'admin','password'=>'admin123']) ? 'OK':'GAGAL';\""
```

## Database

**`migrate` crash: `Table 'skynet_billing.settings' doesn't exist`**
Terjadi di DB kosong karena `routes/console.php` membaca `settings` saat registrasi jadwal. Sudah
di-patch (guard `Schema::hasTable('settings')`). Bila muncul lagi, pastikan patch guard masih ada.

**User/setting tidak ada setelah up**
Seeder tidak jalan otomatis di sebagian kondisi. Jalankan manual (idempoten):
```bash
make seed
```

**Client `mysql` tidak ditemukan di container db**
Image `mariadb:11` memakai perintah `mariadb` / `mariadb-dump`, bukan `mysql` / `mysqldump`.

**Reset data**
```bash
make fresh                 # migrate:fresh --seed (data hilang)
# atau buang volume:
docker compose down -v && docker compose up -d --build && make seed
```

## Tinker

**`Writing to directory .config/psysh is not allowed`**
```bash
docker compose exec -e HOME=/tmp -u www-data app php artisan tinker
```

## RADIUS

Lihat [RADIUS.md › Troubleshooting](RADIUS.md#troubleshooting). Ringkas:
- Container exit → `RADIUS_DB_PASSWORD` kosong.
- DB `radius` belum ada → `make radius-init`.
- Semua login Reject mendadak → cek **disk penuh** akibat log accounting membengkak.

## WhatsApp

Lihat [WHATSAPP.md › Troubleshooting](WHATSAPP.md#troubleshooting). Ringkas:
- Container exit → `WA_GATEWAY_KEY` kosong/placeholder.
- `401` → kunci env ≠ kunci Setting.
- Perlu scan QR via menu WhatsApp (bukan port host).

## Jaringan ke perangkat (MikroTik/OLT)

Container harus bisa menjangkau host perangkat. Di Linux, bila ada kendala routing/UDP,
pertimbangkan `network_mode: host` untuk service terkait. Konfig perangkat ada di menu
**Pengaturan** (DB), bukan `.env`.

## Produksi

- Setelah ubah config/permission: `make artisan c="config:clear"`.
- Ganti **semua** kredensial contoh di `.env` sebelum deploy.
- `.env` tidak boleh ikut ter-commit (sudah di-`.gitignore`).

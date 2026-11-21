# Instalasi & Menjalankan

Panduan setup lengkap Skynet Billing dengan Docker.

## 1. Kebutuhan

- Docker + Docker Compose v2 (`docker compose version` ≥ 2.x).
- Port host `8090` bebas (web). Opsional `1812-1813/udp` untuk RADIUS.

## 2. Siapkan `.env`

```bash
cp .env.example .env
```

Nilai **wajib** diisi:

| Variabel             | Keterangan                                                        |
|----------------------|-------------------------------------------------------------------|
| `APP_KEY`            | Kunci enkripsi Laravel. Lihat langkah di bawah.                   |
| `DB_PASSWORD`        | Password user DB aplikasi (ganti dari contoh).                    |
| `DB_ROOT_PASSWORD`   | Password root MariaDB (ganti dari contoh).                        |
| `WA_GATEWAY_KEY`     | String acak — dipakai **kedua sisi** (gateway & billing). Wajib bila `COMPOSE_PROFILES` memuat `wa`. |
| `RADIUS_DB_PASSWORD` | String acak. Wajib **non-kosong** bila profile `radius` aktif (kalau kosong, container radius exit). |

> **Catatan dual-DB.** Blok `DB_B_*` sengaja diarahkan ke database yang **sama** (`skynet_billing`).
> Jangan diarahkan ke DB berbeda — lihat [ARSITEKTUR.md](ARSITEKTUR.md).

### Membuat APP_KEY

```bash
make key
# salin output (base64:...) ke APP_KEY di .env
```

Atau setelah container jalan: `make artisan c="key:generate"`.

### Membuat kunci acak (WA / RADIUS)

```bash
openssl rand -hex 24
```

## 3. Build & jalankan

```bash
docker compose up -d --build
```

Perintah ini membangun image lalu menjalankan service. Profile `wa` & `radius` ikut jalan bila
`COMPOSE_PROFILES=radius,wa` ada di `.env`.

## 4. Seed database (sekali)

Migrasi berjalan otomatis saat boot (via entrypoint). Namun data awal (user & setting) perlu
di-seed manual sekali — bersifat **idempoten** (aman diulang):

```bash
make seed
```

Hasil: user `admin/teknisi/sales/gudang` (password `admin123`) + setting default. `admin` = role
Developer.

## 5. Verifikasi

```bash
# Web hidup?
curl -I http://localhost:8090           # harapkan HTTP 200

# Status semua service
make ps

# Uji login di level aplikasi (captcha hanya di form web)
make artisan c="tinker --execute=\"echo \\Auth::validate(['username'=>'admin','password'=>'admin123']) ? 'OK' : 'GAGAL';\""
```

Buka **http://localhost:8090**, login `admin` / `admin123`, isi captcha.

## 6. Operasi harian

| Perintah        | Fungsi                                        |
|-----------------|-----------------------------------------------|
| `make up`       | jalankan                                       |
| `make down`     | hentikan (volume data **tetap**)               |
| `make logs`     | ikuti log app                                  |
| `make sh`       | shell ke container app                         |
| `make artisan c="..."` | jalankan artisan apa saja                |

## 7. Update kode

```bash
git pull
docker compose up -d --build      # rebuild image
make migrate                       # migrasi baru (kalau ada)
make artisan c="config:clear"
```

## 8. Reset total (hapus semua data)

> ⚠️ **Menghapus seluruh data** di database.

```bash
make fresh          # migrate:fresh --seed, data hilang
# atau hapus volume sekalian:
docker compose down -v && docker compose up -d --build && make seed
```

## 9. Backup database

```bash
docker compose exec db sh -lc 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" skynet_billing' > backup.sql
```

Restore:

```bash
docker compose exec -T db sh -lc 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" skynet_billing' < backup.sql
```

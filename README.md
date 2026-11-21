# SkyNET Billing

**SkyNET Billing** adalah aplikasi manajemen ISP (penyedia layanan internet) yang mengurus
seluruh operasional dalam satu tempat: dari pelanggan mendaftar, pemasangan, tagihan bulanan,
pembayaran online, gangguan jaringan, stok perangkat, keuangan perusahaan, sampai absensi staf.

Satu paket terdiri dari tiga bagian:

| Bagian | Untuk siapa | Isinya |
|---|---|---|
| **Billing Web** (`:8090`) | Admin, finance, CS, NOC | Pelanggan, tagihan, jaringan, tiket, gudang, keuangan, HRIS, laporan |
| **MySkynet** (APK Android) | Teknisi & staf | Absensi wajah + GPS, izin, tiket lapangan, menu billing native |
| **MyAsistant** (`:8091`) | Pelanggan via WhatsApp | Bot CS AI: cek tagihan, lapor gangguan, info paket — terhubung ke data billing |

Dibangun dengan Laravel 12 / PHP 8.2, Kotlin + Jetpack Compose (aplikasi Android) dan Go
(MyAsistant), dikemas dengan **Docker** sehingga bisa dipasang dengan satu perintah dan
diperbarui langsung dari menu **Update** di aplikasi.

> **Instance lokal.** Siap jalan di `http://localhost:8090` dengan satu perintah. Kredensial pada
> `.env.example` adalah contoh dev — **wajib diganti** sebelum dipakai di server sungguhan.

---

## Daftar Isi

- [Fitur](#fitur)
- [Tampilan Aplikasi](#tampilan-aplikasi)
- [Kebutuhan](#kebutuhan)
- [Quick Start](#quick-start)
- [Login default](#login-default)
- [Arsitektur singkat](#arsitektur-singkat)
- [Service Docker](#service-docker)
- [Perintah (Makefile)](#perintah-makefile)
- [Dokumentasi lengkap](#dokumentasi-lengkap)
- [Keamanan](#keamanan)

---

## Fitur

- **Billing** — pelanggan, paket, tagihan (invoice) otomatis, pembayaran online (QRIS/DOKU),
  invoice manual, titip bayar, isolir pelanggan menunggak.
- **Keuangan** — kas & bank, transaksi pemasukan/pengeluaran, hutang vendor, anggaran vs
  realisasi, biaya rutin otomatis, piutang & umur piutang, laba rugi, arus kas, posisi keuangan.
- **Ticketing** — tiket gangguan, pemasangan, relokasi, dismantle, project, survei.
- **Inventory/Gudang** — stok, permintaan barang, tracking serial number, laporan barang.
- **Jaringan & Monitoring** — MikroTik, OLT/ONU, GenieACS (TR-069), ODC/ODP/POP, IP Pool, VLAN,
  RADIUS (FreeRADIUS untuk auth PPPoE).
- **HRIS** — karyawan, absensi wajah + GPS, shift, izin/cuti, koreksi absensi, reimbursement.
- **Reseller / Kemitraan** — komisi, saldo, pencairan, portal reseller, bagi hasil.
- **Portal** — Teknisi, Gudang, Sales, Reseller, Pelanggan (web + aplikasi Android).
- **Aplikasi staf MySkynet** — Android native, update otomatis dari server.
- **WhatsApp & AI** — notifikasi tagihan via WA gateway, bot CS MyAsistant, FCM push.

## Tampilan Aplikasi

> Screenshot diambil langsung dari aplikasi yang berjalan, dengan **data contoh**
> (`billing/database/seeders/DemoSeeder.php`). Reproduksi: jalankan stack lalu
> `docker compose exec -u www-data app php artisan db:seed --class='Database\Seeders\DemoSeeder' --force`.

### Billing (`:8090`)

![Dashboard Billing](docs/screenshots/billing-dashboard.png)

<table>
<tr>
<td width="50%"><img src="docs/screenshots/billing-customers.png" alt="Data Pelanggan"><br><sub><b>Data Pelanggan</b></sub></td>
<td width="50%"><img src="docs/screenshots/billing-invoices.png" alt="Invoice / Tagihan"><br><sub><b>Invoice / Tagihan</b></sub></td>
</tr>
<tr>
<td width="50%"><img src="docs/screenshots/billing-packages.png" alt="Paket Internet"><br><sub><b>Paket Internet</b></sub></td>
<td width="50%"><img src="docs/screenshots/billing-payments.png" alt="Pembayaran"><br><sub><b>Pembayaran</b></sub></td>
</tr>
</table>

### MyAsistant (`:8091`)

![Dashboard MyAsistant](docs/screenshots/myasistant-dashboard.png)

<table>
<tr>
<td width="50%"><img src="docs/screenshots/myasistant-knowledge.png" alt="Knowledge Base"><br><sub><b>Knowledge Base</b></sub></td>
<td width="50%"><img src="docs/screenshots/myasistant-login.png" alt="Login MyAsistant"><br><sub><b>Halaman Login</b></sub></td>
</tr>
</table>

## Kebutuhan

- **Docker** + **Docker Compose v2** (`docker compose`, bukan `docker-compose`).
- Port host bebas: `8090` (web), `1812-1813/udp` (RADIUS, opsional).
- RAM ±2 GB untuk seluruh service.

## Quick Start

### Install satu perintah (direkomendasikan)

Di server kosong (hanya butuh **Docker** + **Docker Compose v2**), jalankan:

```bash
curl -fsSL https://raw.githubusercontent.com/rglprnm/skynet-billing/main/install.sh | bash
```

Script `install.sh` otomatis: clone repo → buat `.env` → **generate semua secret acak**
(APP_KEY, password DB, kunci WA, password admin MyAsistant) → build & jalankan **semua**
service (billing + MyAsistant dalam satu VPS). Idempoten — aman dijalankan ulang.

Setelah selesai:

- **Billing** → `http://<IP-SERVER>:8090`
- **MyAsistant** → `http://<IP-SERVER>:8091` (login `admin` / password dicetak di akhir install)

> Secret tersimpan di `.env` (tidak di-commit). Untuk fitur AI MyAsistant, isi
> `MYASISTANT_AI_API_KEY` di `.env` lalu `docker compose up -d myasistant`.

### Manual (langkah demi langkah)

```bash
git clone https://github.com/rglprnm/skynet-billing.git
cd skynet-billing

# 1. Siapkan .env dari contoh
cp .env.example .env

# 2. Isi nilai wajib di .env:
#    - APP_KEY            → `make key` lalu salin, atau jalankan key:generate
#    - WA_GATEWAY_KEY     → string acak (bila pakai WhatsApp)
#    - RADIUS_DB_PASSWORD → string acak (bila pakai RADIUS)
#    - MYASISTANT_*       → password admin & kunci AI MyAsistant

# 3. Build + jalankan (billing + myasistant)
docker compose up -d --build

# 4. Seed database billing sekali (idempoten) — buat user & setting awal
make seed

# 5. (opsional) Isi data CONTOH untuk demo/screenshot (pelanggan, invoice, dll.)
docker compose exec -u www-data app php artisan db:seed --class='Database\Seeders\DemoSeeder' --force
```

Buka: Billing **http://localhost:8090** · MyAsistant **http://localhost:8091**

Detail langkah ada di **[docs/INSTALASI.md](docs/INSTALASI.md)**.

## Update dari GitHub (billing + myasistant)

Update menarik versi terbaru dari repo lalu **membangun ulang kedua aplikasi**
(`git pull` + `docker compose up -d --build`). Karena kode di-bake ke dalam image
dan container tidak bisa membangun dirinya sendiri, eksekusi dijalankan **di host**
oleh `update.sh`; tombol di aplikasi hanya menitipkan permintaan.

**Lewat tombol (Info Aplikasi → Update):**
1. Buka **Info Aplikasi** di billing → **Cek Pembaruan**. Bila ada commit baru di
   GitHub, versinya muncul beserta changelog.
2. Klik **Update dari GitHub** → permintaan dititipkan ke updater host; progres
   tampil langsung (billing & myasistant dibangun ulang), halaman reload otomatis.

   Agar tombol benar-benar berjalan, aktifkan watcher host **sekali** di server:
   ```bash
   ./update.sh --enable-button     # atau: make update-button
   ```
   Watcher ini hanya mengantar klik tombol ke host (cek permintaan tiap menit).
   **Tidak ada update terjadwal/otomatis** — update hanya berjalan saat tombol diklik.

**Lewat terminal (manual, kapan saja):**
```bash
make update          # update sekarang (git pull + rebuild semua)
```

**Data aman saat update + kolom DB otomatis disesuaikan.** Urutan `update.sh`:
`git pull` → **backup seluruh DB** (`docker/backups/db-<waktu>.sql.gz`, 10 terakhir
disimpan) → rebuild image → **`migrate --force`** (menyesuaikan/menambah kolom DB
sesuai kode baru) → selesai. Rinciannya:

- **Backup dulu, baru migrate.** Bila backup gagal (padahal DB jalan), update
  **dibatalkan** — tidak ada migrate tanpa cadangan.
- **Migrasi additif.** Memakai `migrate` (bukan `migrate:fresh`): kolom/tabel baru
  ditambahkan, data & kolom lama tidak dihapus. MyAsistant (SQLite) juga migrasi
  skemanya sendiri saat start. Bila migrate error, update.log memberi tahu dan
  backup siap untuk restore.
- **Data di named volume, tak tersentuh rebuild:** `db` (seluruh database),
  `storage` + `storage_private` (semua upload/foto), `myasistant_data`
  (SQLite + media), `wa_sessions` (sesi WhatsApp).
- `update.sh` tidak pernah menjalankan `down`, `-v`, `volume rm`, `migrate:fresh`,
  `git reset/clean`. `.env` tidak ikut ter-update (gitignore). `git pull --ff-only`
  otomatis **membatalkan** update bila ada perubahan lokal — tak ada yang ditimpa paksa.

Restore DB dari backup (bila perlu):
```bash
gunzip -c docker/backups/db-YYYYMMDD-HHMMSS.sql.gz | \
  docker compose exec -T db sh -c 'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD"'
```

> Repo **private**? Isi `UPDATE_GITHUB_TOKEN` di `.env` (atau dari UI) dengan
> Personal Access Token berizin baca repo — dipakai untuk cek versi via GitHub
> API. `git pull` di host memakai kredensial git server (token di remote URL atau
> deploy key). Repo sumber default: `UPDATE_GITHUB_REPO` (bisa diubah di UI).

## Login default

Dibuat oleh seeder (`make seed`). **Ganti password setelah login pertama.**

| user    | password  | role       |
|---------|-----------|------------|
| admin   | admin123  | Developer  |
| teknisi | admin123  | teknisi    |
| sales   | admin123  | sales      |
| gudang  | admin123  | GUDANG     |

> Halaman login memakai **captcha** (fitur asli) — perlu diisi manusia.

## Arsitektur singkat

Mode satu-perusahaan diaktifkan lewat satu flag, bukan menghapus kode:

- `APP_SINGLE_COMPANY=true` → `config('app.single_company')`.
- `CompanyContext::allConnections()` hanya mengembalikan `['mysql']`, jadi semua logika merge /
  migrasi / mirror lintas-DB mengkolaps ke **satu DB**.
- Observer **mirror A→B** (Inventory/ODP/SharedConfig/User-sync) **tidak didaftarkan** saat single —
  mencegah tulis-balik yang merusak baris sumber.
- Koneksi `mysql_b` diarahkan ke **database yang sama** (`skynet_billing`) agar sisa referensi
  literal `'mysql_b'` di kode tetap valid namun menunjuk ke satu DB.

Penjelasan lengkap: **[docs/ARSITEKTUR.md](docs/ARSITEKTUR.md)**.

## Service Docker

| Service      | Image                      | Peran                               | Profile   |
|--------------|----------------------------|-------------------------------------|-----------|
| `app`        | `skynet-billing`           | PHP-FPM (Laravel)                   | inti      |
| `web`        | `skynet-billing-web`       | nginx — port host **8090**          | inti      |
| `db`         | `mariadb:11`               | database `skynet_billing`           | inti      |
| `scheduler`  | `skynet-billing`           | cron Laravel (`schedule:run` /60s)  | inti      |
| `myasistant` | `skynet-myasistant`        | AI assistant + WA bot (Go) — port host **8091** | inti |
| `wa-gateway` | `skynet-wa-gateway`        | WhatsApp Baileys (port internal 3001)| `wa`     |
| `radius`     | `skynet-freeradius`        | FreeRADIUS 3.2 (1812-1813/udp)      | `radius`  |
| `queue`      | `skynet-billing`           | worker queue                        | `queue`   |
| `redis`      | `redis:7-alpine`           | cache/queue redis                   | `redis`   |

Profile `wa` & `radius` aktif default via `COMPOSE_PROFILES=radius,wa` di `.env`. Nonaktifkan dengan
mengosongkan baris tersebut.

## Perintah (Makefile)

```bash
make up          # jalankan service
make down        # hentikan (volume data tetap)
make logs        # ikuti log app
make migrate     # migrasi manual
make seed        # seed database (user & setting awal)
make fresh       # HATI-HATI: reset DB + seed ulang
make artisan c="route:list"
make sh          # shell ke container app
make key         # cetak APP_KEY baru
make radius-init # buat DB+skema RADIUS pada volume yang sudah ada
make radius-logs # ikuti log FreeRADIUS
```

## Dokumentasi lengkap

| Dokumen | Isi |
|---------|-----|
| [docs/INSTALASI.md](docs/INSTALASI.md)         | Setup detail, isi `.env`, verifikasi, update |
| [docs/ARSITEKTUR.md](docs/ARSITEKTUR.md)       | Cara kerja mode satu-perusahaan & titik kolaps A/B |
| [docs/RADIUS.md](docs/RADIUS.md)               | FreeRADIUS: skema, NAS, arahkan MikroTik, uji `radtest` |
| [docs/WHATSAPP.md](docs/WHATSAPP.md)           | WhatsApp gateway Baileys, scan QR, webhook inbound |
| [docs/TROUBLESHOOTING.md](docs/TROUBLESHOOTING.md) | Masalah umum & solusinya |

## Keamanan

- **`.env` tidak di-commit** (di-`.gitignore`). Jangan pernah mendorong kredensial nyata ke repo publik.
- Ganti **semua** nilai contoh (`skynetsecret`, `radiussecret`, `rootsecret`, dll.) di `.env.example`
  sebelum deploy ke server.
- Setelah ubah config/permission di produksi: `make artisan c="config:clear"`.
- Konfig perangkat (MikroTik/OLT/RADIUS/payment) disimpan di menu **Pengaturan** (DB), bukan `.env`.

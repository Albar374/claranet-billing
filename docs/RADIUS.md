# FreeRADIUS (Docker)

Server **FreeRADIUS 3.2** untuk autentikasi PPPoE pelanggan, terintegrasi dengan billing.

## Aktivasi

Aktif default via `COMPOSE_PROFILES=radius,wa` di `.env`. Pastikan:

```
RADIUS_DB_PASSWORD=<string-acak>     # WAJIB non-kosong, kalau kosong container exit
```

Lalu:

```bash
docker compose up -d --build
make radius-logs      # tunggu "Ready to process requests"
```

## Cara kerja

- Image `skynet-freeradius` dibangun dari `docker/freeradius/` (modul SQL `mysql`, `read_clients=yes`,
  TLS off).
- Database `radius` berada di **MariaDB yang sama** (service `db`), terpisah dari `skynet_billing`.
- NAS (router/MikroTik) dibaca dari tabel **`nas`** — dikelola lewat menu aplikasi **RADIUS → NAS**.
- `run.sh` menunggu DB siap, lalu restart otomatis bila tabel `nas` berubah (≤ 60 detik).
- Port host: `1812/udp` (auth), `1813/udp` (accounting).

## Skema

Skema standar FreeRADIUS + `userinfo` ada di `docker/initdb/radius-schema/*.sql`:

```
radcheck  radreply  radusergroup  radgroupcheck  radgroupreply
radacct   radpostauth  radippool  nas  nasreload  userinfo
```

Cocok dengan yang dibaca/ditulis `RadiusService` di aplikasi.

### Gotcha: DB radius tidak terbuat

Script `docker/initdb/02-create-radius.sh` **hanya** jalan saat volume DB **pertama** kali
diinisialisasi. Bila volume sudah ada (mis. RADIUS baru diaktifkan belakangan), buat manual:

```bash
make radius-init     # idempoten; baca schema dari mount /docker-entrypoint-initdb.d
```

## Konfigurasi di aplikasi

Billing membaca konfigurasi RADIUS dengan prioritas:

1. **Setting grup "radius"** (menu Pengaturan › RADIUS) — paling diutamakan.
2. Fallback ke env `config/database.php` koneksi `radius`.

Env di `.env` (fallback):

```
RADIUS_DB_HOST=db
RADIUS_DB_PORT=3306
RADIUS_DB_DATABASE=radius
RADIUS_DB_USERNAME=radius
RADIUS_DB_PASSWORD=<sama dengan yang dipakai container>
```

> Perhatikan dua set nama env: `RADIUS_DB_NAME`/`RADIUS_DB_USER` dipakai **compose + container
> freeradius + initdb**, sedangkan `RADIUS_DB_DATABASE`/`RADIUS_DB_USERNAME` dipakai **config
> billing**. Set **keduanya** agar konsisten.

## Mengarahkan MikroTik / NAS

1. Di aplikasi: menu **RADIUS → NAS**, tambah NAS dengan IP router dan shared secret.
2. Di MikroTik: arahkan RADIUS client ke **IP host server ini** port `1812` (auth) & `1813`
   (accounting), dengan secret yang sama.

> Catatan Docker di Linux: container harus bisa dijangkau router. Pertimbangkan `network_mode: host`
> untuk service `radius` bila ada kendala NAT UDP.

## Uji cepat

```bash
# Tambahkan user uji ke radcheck, lalu:
docker compose exec radius radtest <user> <pass> 127.0.0.1 0 testing123
# Harapkan: Access-Accept
```

Verifikasi dari sisi aplikasi:

```bash
make artisan c="tinker --execute=\"echo \\DB::connection('radius')->getPdo() ? 'DB OK' : 'GAGAL';\""
```

## Troubleshooting

| Gejala | Penyebab / solusi |
|--------|-------------------|
| Container radius exit cepat | `RADIUS_DB_PASSWORD` kosong → isi string acak |
| `Access-Reject` padahal user ada | cek tabel `radcheck`; cek NAS terdaftar di `nas` + secret cocok |
| Semua login Reject mendadak | **disk penuh** karena log accounting membengkak → bersihkan tabel `radacct`/detail (lihat insiden PGT) |
| Perubahan NAS tak terbaca | tunggu ≤60s (auto-restart) atau `docker compose restart radius` |

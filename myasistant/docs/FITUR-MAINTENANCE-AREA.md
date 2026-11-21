# Maintenance Area

Menu **Maintenance → Area** mengumumkan perbaikan massal atau gangguan di satu
atau beberapa area, supaya bot tidak menangani puluhan keluhan yang sama
seolah-olah masalah masing-masing, dan supaya pelanggan yang menunggu dikabari
lagi begitu selesai.

## Alur

1. Operator membuat maintenance: judul, daftar area (kata kunci dipisah koma),
   keterangan, jadwal mulai dan perkiraan selesai, atau mematikan saklar
   "waktu dapat disampaikan" bila jadwal belum pasti, plus catatan tambahan.
2. Selama aktif, setiap pesan masuk di chat pribadi diperiksa: bila pesannya
   bernada kendala (mati, lemot, putus, gangguan, LOS, redaman, offline, dan
   sebagainya) dan salah satu kata kunci area muncul di data tempat pelanggan,
   prompt model mendapat blok "INFORMASI GANGGUAN/PERBAIKAN MASSAL (WAJIB
   DISAMPAIKAN)". Bot menyampaikan bahwa kendala kemungkinan karena perbaikan
   itu, jadwal persis seperti yang diisi (atau "perkiraan waktu selesai belum
   dapat kami sampaikan"), minta menunggu, dan janji akan mengabari lagi lewat
   chat yang sama. Bot dilarang membuka tiket atau menyuruh restart berulang
   untuk kendala yang sesuai perbaikan ini.
3. Chat itu dicatat sebagai **terdampak** (`maintenance_hits`): satu baris per
   chat, dengan hitungan berapa kali menulis. Pelanggan terdampak yang menulis
   lagi, apa pun isinya, tetap diberi konteks maintenance.
4. Pertanyaan lain dari area yang sama (tagihan, paket) dijawab seperti biasa
   dan tidak dicatat.
5. Operator menutup maintenance dengan pesan penutup (placeholder `{{nama}}`,
   `{{area}}`, `{{judul}}`). Pesan dikirim di latar belakang **hanya** ke chat
   yang tercatat terdampak dan belum dikabari, berjeda 2 detik, lewat perangkat
   tempat chat itu masuk. Hasil per pelanggan (terkirim/gagal) tampil di daftar
   terdampak; penutupan kedua ditolak agar tidak ada yang dikabari dua kali.
6. Maintenance yang ternyata belum selesai bisa dibuka kembali; yang sudah
   dikabari tidak dikabari ulang kecuali mengeluh lagi.

## Dari mana area pelanggan diketahui

Area diambil dari **billing**. Billing mengirim, pada setiap baris pelanggan
`pelanggan/cari`, nama `zone`, `odp`, dan `olt` tempat pelanggan itu dilayani
(tabel `zones`, `odps`, `olt_devices` di billing), dan menyediakan daftar
lengkapnya lewat `GET /api/integrasi/areas`. Form maintenance menampilkan
daftar itu sebagai pilihan yang bisa dicari, dikelompokkan Zona / ODP / OLT,
dengan jumlah pelanggan per area.

Entri area disimpan sebagai referensi `zona:Cibinong`, `odp:ODP-CBN-07`,
`olt:OLT-1`: dicocokkan **persis** (tanpa membedakan huruf besar) dengan
zona/ODP/OLT pelanggan, bukan dengan alamat. Selain itu operator boleh
menambah kata kunci alamat biasa (tanpa awalan), yang dicocokkan sebagai
potongan teks pada alamat dan nama tempat pelanggan, minimal 3 huruf.

Bila billing belum diperbarui dan belum punya endpoint area, pemilih memakai
nama yang pernah terlihat pada pelanggan terverifikasi dan baris Tindak
Lanjut, dan form menandainya. Pelanggan yang belum terverifikasi di billing
tidak punya data tempat, jadi tidak bisa dicocokkan.

Perubahan di sisi billing (repo `~/Documents/RGL/billing`):
`IntegrasiGateway::toRow` menambah `zone`, `zone_id`, `odp`, `odp_id`, `olt`,
`olt_id`; `IntegrasiGateway::areas()` dan `GET /api/integrasi/areas` baru;
dokumentasi di `docs/integrasi-myasistant.md`; test
`tests/Feature/Integrasi/IntegrasiAreasTest.php`.

## API

| Metode | Jalur | Arti |
|---|---|---|
| GET | `/api/maintenances/areas` | Daftar zona/ODP/OLT dari billing (`source: billing`) atau nama yang pernah terlihat (`source: local`) |
| GET | `/api/maintenances?status=active\|closed\|all` | Daftar dengan jumlah terdampak |
| POST | `/api/maintenances` | Buat (`title`, `areas` berisi referensi `zona:…`/`odp:…`/`olt:…` atau kata kunci, `description`, `time_known`, `starts_at`, `ends_at`, `notice`) |
| PATCH | `/api/maintenances/{id}` | Ubah |
| GET | `/api/maintenances/{id}/hits` | Pelanggan terdampak dan status pemberitahuan |
| POST | `/api/maintenances/{id}/close` | `{message}`; mengembalikan `queued` |
| POST | `/api/maintenances/{id}/reopen` | Buka kembali |
| DELETE | `/api/maintenances/{id}` | Hapus (admin) |

Waktu diterima dalam bentuk `YYYY-MM-DDTHH:MM` (zona waktu aplikasi) atau
RFC3339.

## Berkas

| Berkas | Isi |
|---|---|
| `internal/store/maintenance.go` | Tabel `maintenances` dan `maintenance_hits` |
| `internal/bot/maintenance.go` | Pencocokan area, blok prompt, pencatatan terdampak, pengiriman saat ditutup |
| `internal/httpapi/maintenance.go` | Halaman dan API |
| `web/static/js/maintenance.js` | Daftar, formulir, daftar terdampak, dialog tutup |

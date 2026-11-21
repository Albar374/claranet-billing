# Tindak Lanjut

Menu **Tindak Lanjut** adalah daftar kerja untuk teknisi dan CS: satu baris per
masalah pelanggan yang masih perlu ditangani manusia. Bot yang menulisnya,
operator yang menutupnya.

## Kapan baris dibuat

Setelah bot membalas sebuah chat pribadi, di latar belakang (pelanggan tidak
menunggu), analisis berjalan bila salah satu terpenuhi:

- percakapan itu dieskalasi ke supervisor;
- model memanggil alat pengecekan (`status_koneksi_saya`, `tiket_saya`);
- pesan pelanggan berbunyi seperti keluhan (mati, lemot, putus, gangguan,
  redaman, offline, dan sebagainya).

Model lalu membaca percakapan terakhir dan hasil mentah alat billing pada
giliran itu, dan memutuskan `perlu_tindak_lanjut`. Bila ya, baris ditulis.
Satu chat hanya punya satu baris yang belum selesai: keluhan berikutnya
memperbarui baris itu, bukan membuat baris baru. Eskalasi selalu menghasilkan
baris.

Operator juga bisa membuat baris secara manual dari halaman, atau meminta
analisis satu chat lewat `POST /api/chats/{id}/followup`.

## Penutupan otomatis

Bila chat punya baris yang belum selesai dan pelanggan membalas dengan nada
konfirmasi (sudah normal, sudah bisa, sudah nyala, terima kasih, dan
sebagainya), analisis dijalankan dan model menilai `sudah_normal`. Bila ya,
baris ditutup: status selesai, `resolved_by` = `pelanggan`, catatan
"Pelanggan mengonfirmasi layanan sudah normal kembali (ditutup otomatis)"
ditambah hasil pengecekan sistem pada giliran itu bila ada. Ucapan terima
kasih pada chat tanpa kendala terbuka tidak memicu apa pun. Keluhan baru
setelah penutupan membuka baris baru.

## Isi baris

| Kolom | Sumber |
|---|---|
| ID pelanggan, nama, nomor WA, alamat | Tautan billing nomor tersebut (`customer_links`), lalu hasil `get_customer`, lalu nama chat |
| Area | Zona yang tertaut pada akun pelanggan di billing (field `zone` dari `pelanggan/cari`; bila kosong `odp`, lalu `olt`). Hasil alat atau bacaan model hanya dipakai bila billing tidak mengirim apa pun |
| Status koneksi, IP, koneksi terakhir, redaman | Hasil `status_koneksi_saya`: model mengisinya, dan pembaca kunci JSON (`framed_ip`, `rx_power`, `last_seen`, `online`, ...) mengisi yang kosong |
| Kendala | Rekap keluhan oleh model, 1-2 kalimat |
| Hasil pengecekan | Apa kata sistem, hanya dari data alat; "Belum ada pengecekan sistem" bila tidak ada |
| Saran | Langkah perbaikan konkret dari model |
| Kategori, prioritas | gangguan/tagihan/permintaan/lainnya; tinggi/sedang/rendah |
| Status | open → progress → done, dengan siapa dan kapan menutupnya |

Nama kunci JSON dari billing tidak dibakukan, karena itu pembaca kunci
mencocokkan keluarga nama. Nilai yang tidak ada di data dibiarkan kosong,
bukan dikarang.

## Halaman

Bilah filter di atas tabel: kata kunci (ID pelanggan, nama, nomor WA, alamat,
area, IP, kendala, hasil, saran, catatan), status (terbuka & diproses sebagai
default, terbuka, diproses, selesai, semua), kategori, prioritas, koneksi
(offline, online, belum dicek), dan rentang tanggal pembaruan. Semua filter
diproses server, jadi hasilnya sama di tabel, di jumlah, dan di ekspor.
Halaman bernomor (pertama, sebelumnya, lima nomor di sekitar halaman aktif,
berikutnya, terakhir) dengan 10/25/50/100 baris per halaman.

Tombol **Ekspor PDF** membuka `GET /api/followups/export.pdf` dengan filter
yang sedang aktif: A4 mendatar, judul dengan nama brand, baris filter, lalu
tabel yang membungkus teks panjang dan mengulang kepala tabel di tiap halaman.
Maksimal 2000 baris per berkas. Klik baris membuka rincian lengkap. Aksi per baris: buka chat, **cek ulang
sistem** (memanggil billing lagi dan menulis ulang kolom koneksi dan saran),
ubah, tandai selesai / buka kembali, hapus (admin). Jumlah baris yang belum
selesai tampil sebagai badge di menu.

## Pengaturan

`followup.enabled` = `false` mematikan penulisan otomatis tanpa deploy. Tidak
ada antarmukanya; ubah lewat `PUT /api/settings` bila perlu.

## API

| Metode | Jalur | Arti |
|---|---|---|
| GET | `/api/followups?status=&category=&priority=&conn=&from=&to=&q=&limit=&offset=` | Satu halaman: `{items, total, limit, offset}` |
| GET | `/api/followups/export.pdf?...` | PDF dengan filter yang sama (tanpa `limit`/`offset`) |
| POST | `/api/followups` | Buat manual (`issue` wajib, plus nama/ID/nomor) |
| PATCH | `/api/followups/{id}` | Ubah kolom apa pun |
| POST | `/api/followups/{id}/status` | `{status, note}` |
| POST | `/api/followups/{id}/recheck` | Cek ulang ke billing dan analisis ulang |
| DELETE | `/api/followups/{id}` | Hapus (admin) |
| POST | `/api/chats/{id}/followup` | Analisis satu chat sekarang |

## Berkas

| Berkas | Isi |
|---|---|
| `internal/store/followups.go` | Tabel `followups`, kueri daftar dan pencarian |
| `internal/bot/followup.go` | Pemicu, prompt analisis, pembaca kunci JSON, pengecekan ulang |
| `internal/httpapi/followups.go` | Halaman, API, filter bersama |
| `internal/httpapi/followups_pdf.go` | Penyusun PDF (go-pdf/fpdf) |
| `web/static/js/followups.js` | Tabel, rincian, formulir |

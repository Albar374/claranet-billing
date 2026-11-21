# Prospek Pelanggan

Menu **Prospek Pelanggan** (grup Utama di sidebar) merekap orang yang chat
ingin memasang internet baru. Dulu menu ini berada di grup "Sales" dengan nama
"Pelanggan Baru"; grup itu sudah dihapus karena hanya berisi satu menu, dan
alamat halamannya tetap `/sales/prospects` supaya tautan lama tidak mati.

## Deteksi otomatis

Analisis latar belakang yang sama dengan Tindak Lanjut (berjalan setelah bot
membalas, bila pesan memuat kata-kata pemasangan: pasang baru, pemasangan,
berlangganan, harga paket, promo, jangkauan, survey, biaya pasang, …) meminta
model menilai `prospek_pemasangan`. Bila ya, model mengisi nama, alamat, area,
paket diminati, dan ringkasan kebutuhan dari percakapan, dan baris
`prospects` dibuat untuk chat itu. Pesan berikutnya dari orang yang sama
memperbarui baris yang sama (`hits` bertambah), bukan menambah baris baru.
Pelanggan lama yang mengeluh tidak masuk sini.

## Tahapan

`baru` → `dihubungi` → `survey` → `terpasang` atau `batal`. Default halaman
menampilkan yang belum selesai; status, catatan sales, dan data lain bisa
diubah dari menu titik tiga atau dialog ubah. Baris manual bisa ditambahkan.
Jumlah prospek berstatus baru tampil sebagai badge di menu.

## API

| Metode | Jalur | Arti |
|---|---|---|
| GET | `/api/prospects?status=active\|baru\|dihubungi\|survey\|terpasang\|batal\|all&q=&from=&to=&limit=&offset=` | `{items, total, limit, offset}` |
| POST | `/api/prospects` | Buat manual (`name` atau `phone` wajib) |
| PATCH | `/api/prospects/{id}` | Ubah kolom |
| POST | `/api/prospects/{id}/status` | `{status, note}` |
| DELETE | `/api/prospects/{id}` | Hapus (admin) |

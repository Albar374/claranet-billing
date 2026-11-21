# Grafik Cacti terjadwal

Kirim satu grafik Cacti ke grup atau nomor WhatsApp secara otomatis, pada jadwal
yang Anda tentukan.

## Cara kerjanya

MyAsistant **menarik** gambarnya dari Cacti — bukan Cacti yang mendorong. Tidak
ada skrip yang perlu dirawat di server monitoring; semuanya diatur dari
dashboard. Penjadwal yang sudah ada dipakai ulang, jadi ekspresi cron, sekali
jalan, jeda, dan catatan kesalahan terakhir berlaku sama seperti pesan teks.

Pada jadwal berjenis grafik, kolom pesan berubah fungsi menjadi **keterangan
gambar** dan boleh dikosongkan. Penanda `{{date}}`, `{{time}}`, dan `{{name}}`
tetap diganti otomatis.

## Jebakan yang ditangani: halaman login dengan HTTP 200

Kalau sesi Cacti habis atau belum login, `graph_image.php` **tidak** menjawab
401 — ia menjawab **200 dengan halaman login HTML**. Pengambil yang naif akan
menyimpan HTML itu seolah-olah gambar, dan grup menerima kiriman rusak setiap
hari sampai ada yang menyadarinya.

Karena itu MyAsistant memeriksa **isi bytes**-nya, bukan kode status dan bukan
header `Content-Type` (Cacti kadang mengirimkan tipe yang salah untuk gambar
yang benar). Kalau yang kembali HTML, itu dilaporkan sebagai kegagalan
autentikasi dengan pesan yang menyuruh memeriksa kredensial, bukan URL.

Pada mode sesi, MyAsistant login ulang **sekali** lalu menyerah — bukan
mengulang tanpa henti.

## Tiga mode autentikasi

| Mode | Dipakai bila |
|---|---|
| `none` | Akun tamu Cacti diberi izin melihat grafik, atau Anda memakai fitur **Graph Export** bawaan Cacti yang menulis PNG statis ke direktori web. Paling kokoh. |
| `basic` | Cacti dilindungi HTTP Basic di lapisan web server. |
| `session` | MyAsistant login ke formulir Cacti dan menyimpan cookie-nya. Paling fleksibel, paling rapuh terhadap perubahan versi Cacti. |

Kredensialnya disimpan di **Pengaturan › Cacti**, bukan di baris jadwal — baris
jadwal terbaca lewat API, dan ada satu server Cacti, bukan satu per jadwal. Kata
sandinya diperlakukan seperti kunci AI dan kunci billing: tidak pernah
dikembalikan API, hanya status "sudah diisi", dan mengosongkannya saat menyimpan
berarti "jangan diubah".

## Mengisi jadwal: cukup ID grafik dan rentang waktu

Alamat server diisi **sekali** di **Pengaturan › Cacti**, misalnya
`https://mrtg.pgt.net.id/cacti`. Alamat yang Anda salin dari browser juga
diterima — bagian halaman dan query-nya dibuang otomatis.

Setelah itu tiap jadwal hanya butuh dua isian:

| Isian | Dari mana |
|---|---|
| **ID grafik** | Buka grafiknya di Cacti, lihat angka `id=` (atau `local_graph_id=`) di alamatnya. Angkanya sama. |
| **Rentang waktu** | Pilih 1 jam, 6 jam, 24 jam, 7 hari, atau 30 hari. Bawaan 24 jam. |

Alamat lengkapnya dirakit sendiri oleh aplikasi dan ditampilkan di bawah kedua
isian itu, jadi tidak ada yang tersembunyi — dan alamat server yang keliru
terlihat sebelum jadwal pertama berjalan.

```
<alamat server>/graph_image.php?local_graph_id=<id>&rra_id=0&graph_start=-<rentang>&graph_end=-300
```

`rra_id=0` membuat Cacti memilih sendiri arsip yang paling pas dengan rentang
itu. `graph_end=-300` mengakhiri jendela satu interval poller ke belakang,
karena titik data paling akhir sering belum lengkap dan membuat ujung kanan
grafik tampak anjlok padahal jaringannya normal — ini juga yang Cacti lakukan
sendiri ketika `graph_end` dikosongkan.

Ingat bahwa rentang waktu bukan sekadar tampilan: angka rata-rata dan maksimum
di legenda dihitung atas jendela itu, dan rentang panjang memakai arsip yang
sudah diringkas sehingga lonjakan pendek ikut terhalus.

## Jadwal lama tetap jalan

Jadwal yang dibuat sebelum ini menyimpan URL penuh dan tetap dipakai apa
adanya — tidak ada baris yang ditulis ulang. Saat dibuka, URL-nya ditampilkan
sebagai kolom baca-saja, dengan tombol **Ubah ke ID grafik** yang membaca id
dan rentangnya dari URL lama. Rentang berupa timestamp absolut sengaja tidak
ikut dipindahkan — itu justru masalah yang ingin dihilangkan fitur ini.

## Tombol Tes ambil grafik

Tempel URL-nya dan tekan tombolnya. Kalau yang kembali memang gambar, hasilnya
menyebutkan format dan ukurannya. Kalau yang kembali halaman login, pesannya
mengatakan demikian.

Tes ini memakai jalur yang **persis sama** dengan yang dipakai jadwal: klien
yang sama, cookie yang sama, pemeriksaan gambar yang sama. Jadi lulus tes berarti
jadwalnya akan jalan.

## Kalau pengambilan gagal

Tidak ada yang dikirim — bukan gambar rusak, bukan pesan maaf ke grup berisi
pelanggan. Kesalahannya tercatat di jadwal, disiarkan ke dashboard yang sedang
terbuka, dan masuk log aktivitas. Jadwal cron tetap aktif supaya mencoba lagi;
jadwal sekali-jalan ditandai gagal.

## Batas

| | |
|---|---|
| Ukuran gambar | 4 MiB (PNG Cacti biasanya puluhan KB) |
| Waktu operasi | 20 detik termasuk login dan satu percobaan ulang |
| Format | JPEG, PNG, dan WebP dikirim sebagai gambar; format lain tetap dikirim sebagai berkas agar grafiknya tidak hilang |

## Berkas

| Berkas | Isi |
|---|---|
| `internal/cacti/client.go` | Pengambil: mode autentikasi, verifikasi isi gambar |
| `internal/cacti/graph.go` | Perakit URL dari alamat server + ID + rentang |
| `internal/scheduler/scheduler.go` | Cabang jadwal grafik dan `FetchGraph` |
| `internal/store/schedules.go` | Kolom `kind`, `graph_id`, `graph_range`, `source_url` |
| `internal/httpapi/settings.go` | Setelan Cacti dan tombol tes |

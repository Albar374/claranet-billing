# Laporan Chat

Menu **Laporan → Laporan Chat** merangkum satu periode (default 30 hari,
preset 7/30/90 hari, bulan ini, atau rentang kustom) dari data yang sudah
disimpan bot: pesan, Tindak Lanjut, eskalasi, dan calon pelanggan. Tidak ada
tabel log tersendiri, jadi laporan juga benar untuk masa lalu.

## Angka

- **Chat masuk**: chat pribadi yang menerima pesan masuk pada periode itu,
  dengan jumlah pesan masuk dan balasan AI/operator.
- **Tertangani**: dibalas (AI atau operator) dan tidak menyisakan kendala
  atau eskalasi yang masih terbuka.
- **Tidak tertangani**: tidak dibalas sama sekali, atau punya kendala
  (Tindak Lanjut belum selesai) / eskalasi yang masih terbuka.
- **Kendala tercatat**: baris Tindak Lanjut yang dibuat pada periode itu,
  dengan jumlah selesai/terbuka dan rata-rata jam penyelesaian.

## Persentase

Masing-masing dihitung dari kendala tercatat:

| Bagian | Sumber |
|---|---|
| Rekap per area | kolom `area` Tindak Lanjut, yang diisi dari **zona yang tertaut pada akun pelanggan di billing** (bila kosong: ODP, lalu OLT), bukan dari tebakan model. Kendala lama tanpa area diisi dari data pelanggan saat laporan dibuat dan ditulis balik. "Tidak diketahui" selalu paling bawah; area terbanyak juga tampil sebagai kartu ringkasan |
| Jenis gangguan | kolom `kind` (diisi analisis AI); baris lama diklasifikasi dari teks (`store.ClassifyKind`): putus total/LOS, redaman, PPPoE, lambat, perangkat, kabel, listrik, isolir, lainnya |
| Kategori | gangguan / tagihan / permintaan / lainnya |
| Hasil pengecekan koneksi | `conn_status` online / offline / belum dicek |
| Hasil pengecekan redaman | nilai `signal`: baik (≥ -24 dBm), waspada (-24 s.d. -26), buruk (< -26), tidak terbaca |
| Penyebab terbanyak | kolom `cause` (akar masalah dari analisis), dikelompokkan teks yang sama |
| Perbaikan yang dilakukan | catatan penutup (atau saran) pada kendala yang selesai |

## Rincian

Tabel setiap kendala: waktu, pelanggan, jenis, kendala, penyebab, pengecekan,
perbaikan, status dan lama penyelesaian. Klik baris membuka rincian lengkap
dengan tautan ke chat dan ke Tindak Lanjut.

## Rentang waktu

Pilihan cepat: **1 jam terakhir**, **12 jam terakhir**, **Hari ini**, 7 / 30 / 90
hari, bulan ini, atau rentang tanggal kustom.

Tiga yang pertama tidak bisa dinyatakan sebagai sepasang tanggal — sebuah
tanggal tidak punya jam — jadi ketiganya dihitung di server (`?range=1h|12h|today`)
memakai zona waktu dashboard, bukan jam laptop yang bertanya. Kotak tanggal
dikosongkan dan dinonaktifkan selama salah satunya aktif, karena kotak itu akan
berbohong tentang periode satu jam.

"Hari ini" berarti **tengah malam sampai sekarang**, bukan 24 jam terakhir:
laporan yang diam-diam memuat tadi malam bukan yang dimaksud siapa pun dengan
"hari ini".

Periode yang lebih pendek dari sehari ditulis dengan jamnya — "26 Oct 2026
12:00 - 13:00" — baik di halaman maupun di PDF, dari satu fungsi yang sama;
"26 Okt - 26 Okt" tidak memberi tahu jam yang mana. Nama berkas PDF-nya juga
memuat jam (`laporan-chat-20261026-1200-1300.pdf`), supaya dua ekspor di hari
yang sama bisa dibedakan.

## Filter status dan ekspor PDF

Pilihan status kendala (semua, terbuka & diproses, terbuka, diproses,
selesai) menyaring bagian kendala: jumlah, persentase, penyebab, perbaikan,
dan rincian. Angka percakapan (tertangani/tidak) tidak ikut disaring, karena
status chat tidak bergantung pada filter. Tombol **Ekspor PDF** membuat PDF
A4 mendatar dengan periode dan status yang sama: ringkasan, enam rincian
persentase, dan tabel kendala.

## Kirim otomatis ke grup WhatsApp

Laporan yang harus dibuka seseorang adalah laporan yang lupa dibuka. Di
halaman **Penjadwalan › Pesan terjadwal**, jenis kiriman **Laporan chat (PDF)**
mengirim PDF yang sama ke grup mana pun, sekali jalan atau dengan cron —
misalnya `0 7 * * *` untuk laporan hari sebelumnya setiap pagi.

Dua isian yang khusus untuk jenis ini:

| Isian | Arti |
|---|---|
| Rentang laporan | Hari ini (sampai jam kirim), kemarin, 3/7/14/30 hari. Dihitung penuh per hari sampai tengah malam terakhir. |
| Status kendala | Saringan yang sama dengan halaman ini. |

Rentangnya dihitung mundur dari tengah malam terakhir, bukan dari jam
jadwalnya berjalan: laporan harian yang jalan 07:00 harus memuat **hari
sebelumnya secara utuh**, sementara menghitung 24 jam ke belakang dari 07:00
akan memotong dua hari dan angkanya tidak akan pernah cocok dengan halaman ini
untuk tanggal yang sama.

PDF-nya disusun **sekali per pengiriman** lalu dikirim ke semua tujuan, supaya
dua grup yang membandingkan "laporan 07:00" melihat angka yang sama. Nama
berkasnya memuat periodenya (`laporan-chat-20261024.pdf`), karena grup yang
penuh berkas bernama `laporan.pdf` tidak bisa dicari. Caption boleh
dikosongkan — berkasnya sudah berisi.

Periode yang kosong tetap dikirim: hari tanpa chat adalah fakta tentang hari
itu, dan grup yang tidak menerima apa pun tidak bisa membedakannya dari jadwal
yang rusak.

Pembuat PDF-nya ada di `internal/reportpdf` — terpisah dari lapisan HTTP
karena dua pemanggil yang tidak boleh saling impor memerlukannya: tombol unduh
di dashboard, dan penjadwal.

## API

`GET /api/reports/chat?from=YYYY-MM-DD&to=YYYY-MM-DD&status=all|active|open|progress|done`
→ `{from, to, from_at, to_at, label, range, status, report}` dengan isi
`store.ChatReport`. Rentang maksimal satu tahun.

`?range=1h|12h|today` menggantikan `from`/`to` dan dihitung sampai detik ini;
kata lain dijawab **400** daripada ditebak. `from_at`/`to_at` adalah waktu
lengkap (RFC3339) dan `label` adalah teks periode yang dipakai halaman maupun
PDF. `GET /api/reports/chat/export.pdf` menerima parameter yang sama persis.

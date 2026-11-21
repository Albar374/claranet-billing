# Petugas internal per peran

Menu **Petugas** (dulu "Teknisi") berisi nomor WhatsApp staf internal. Pesan
dari nomor ini dijawab bot sebagai rekan kerja, bukan sebagai pelanggan: tidak
ada pencarian akun pelanggan atas nomornya, tidak ada persona layanan
pelanggan, dan tidak ada eskalasi ke supervisor.

Yang menentukan apa yang boleh dibaca adalah **peran** nomor itu.

## Dari mana peran diambil

Sumber utamanya **billing**, bukan menu lokal. Setiap pesan pribadi masuk, bot
menanyakan ke billing lewat nomor pengirim: *"nomor ini petugas bukan, perannya
apa?"* (`POST /api/integrasi/petugas/cari`, lihat
`PROMPT-UNTUK-BILLING-PETUGAS-CARI.md`). Kalau billing mengenalinya, perannya
dipakai langsung tanpa ada yang perlu diketik ke MyAsistant. Jawaban di-cache
per nomor selama 5 menit, jadi satu petugas yang mengirim beruntun hanya
menimbulkan satu panggilan, dan perubahan peran di billing berlaku sendiri
dalam beberapa menit.

Menu **Petugas** lokal tetap ada sebagai **cadangan**, dipakai saat:

- billing mati atau nonaktif,
- endpoint `petugas/cari` belum dipasang di billing (jawaban 404 diperlakukan
  sebagai "bukan petugas", jadi tidak ada yang rusak sebelum billing siap), atau
- nomor itu tidak dikenal billing — misalnya kontraktor luar yang sengaja
  didaftarkan manual.

Urutannya di `technicianFor` (`internal/bot/technician.go`): billing dulu, lalu
tabel lokal. Nomor yang tidak dikenal keduanya dilayani sebagai pelanggan biasa.

## Empat peran

| Peran | Alat yang diizinkan | Masuk modem pelanggan |
| --- | --- | --- |
| Teknisi | cek_pelanggan, status_koneksi_pelanggan, lokasi_pelanggan, foto_pelanggan, cek_coverage, putus_sesi_pelanggan, tiket_petugas | boleh |
| Helpdesk | cek_pelanggan, status_koneksi_pelanggan, lokasi_pelanggan, cek_coverage, putus_sesi_pelanggan, tiket_petugas | tidak |
| Sales | cek_coverage, list_packages, tiket_petugas | tidak |
| Admin | semua alat teknisi, ditambah stats_tickets, mikrotik_status, list_olts | boleh |

Daftar itu tidak ditulis ulang di halaman Petugas: halaman membacanya dari
daftar yang sama yang dipaksakan bot, jadi ia tidak bisa menua diam-diam.

Alasan setiap pembatasan:

- **Sales tidak membuka data pelanggan yang sudah berlangganan.** Pekerjaan
  sales adalah calon pelanggan. Jangkauan ODP di satu titik dan katalog paket
  menjawab hampir seluruh pertanyaannya, dan setiap alat tambahan adalah satu
  jalan kebocoran baru tanpa pertanyaan yang membutuhkannya.
- **Helpdesk tidak membuka foto lapangan.** Helpdesk tidak berdiri di lokasi,
  jadi foto rumah dan foto pemasangan tidak punya kegunaan di percakapannya,
  sementara itu justru data yang paling tidak enak kalau bocor.
- **Tidak ada peran yang membuka keuangan perusahaan**, mencari pelanggan
  bebas, atau menulis ke perangkat. Semua itu tetap di dashboard, tempat ada
  orang yang bisa dimintai pertanggungjawaban dan ada jejak auditnya.
- **Masuk ke modem pelanggan hanya untuk peran lapangan**, yaitu teknisi dan
  admin. Membaca konfigurasi modem orang bukan bagian pekerjaan sales atau
  helpdesk.

## Yang tidak dilewati

Nomor petugas **tidak melewati aturan dan kata kunci yang sudah dibuat**.
Urutannya sama seperti untuk siapa pun: pemicu grup, lalu aturan, baru AI.
Kalau sebuah aturan cocok dan disetel menghentikan AI, balasan aturan itulah
yang dikirim dan AI tidak ikut menjawab. Ada ujinya di
`internal/bot/staff_roles_test.go`.

Aturan verifikasi pelanggan juga berlaku penuh untuk setiap peran yang
menyentuh data pelanggan: pertanyaan harus menyebut ID pelanggan atau nomor
HP yang terdaftar, bot tidak menebak pelanggan dari nama, dan nama serta ID
yang kembali dari billing disebutkan di jawaban supaya bisa dipastikan.

## Dua lapis izin, bukan satu

1. **Katalog.** MyAsistant mengambil daftar alat dari billing dengan header
   `X-Peran`, lalu menyaringnya dengan daftar izin peran itu di sisi ini.
   Definisi yang tidak pernah dilihat model adalah panggilan yang tidak pernah
   bisa ia lakukan.
2. **Eksekusi.** Nama alat yang datang dari model diperiksa ulang terhadap
   daftar izin peran yang sedang bicara, sebelum ada panggilan jaringan. Ini
   perlu terpisah karena model di percakapan mana pun bisa menuliskan nama alat
   apa saja, ditawarkan atau tidak.

Peran yang tidak dikenal, misalnya nilai rusak di database, jatuh ke **teknisi**
— peran lapangan yang paling sempit — bukan ke admin. Salah ketik tidak boleh
berubah menjadi kenaikan hak akses. Ada ujinya di dua lapis sekaligus.

## Tiket per petugas

`tiket_petugas` mengembalikan tiket yang ditugaskan ke **nomor pengirim
sendiri**. Pemilik tiket ditentukan billing dari `X-Pengirim`, bukan dari
argumen model, jadi satu petugas tidak bisa membaca tiket petugas lain dengan
menyebut nama orang itu.

Daftarnya **menggabungkan kedua perusahaan**, karena petugas di sini melayani
dua-duanya, dan setiap tiket menyebut perusahaannya. Identitas petugas dicari
ulang di tiap perusahaan lewat nomor teleponnya, bukan dibawa sebagai id
baris: tiap database punya tabel pengguna sendiri, dan id yang sama di sana
bisa milik orang yang berbeda.

Alat ini sudah terpasang di sisi billing pada 2026-10-31, di
`app/Services/IntegrasiGateway.php`. Rinciannya di dokumen billing
`docs/integrasi-myasistant.md`, bagian peran petugas internal. Catatan
permintaan aslinya ada di
[PROMPT-UNTUK-BILLING-TIKET-PETUGAS.md](PROMPT-UNTUK-BILLING-TIKET-PETUGAS.md),
yang sekarang hanya riwayat.

## Pertanyaan ODP

Dua alat menjawabnya, keduanya sudah ada:

- `cek_coverage`: jangkauan satu titik, dari koordinat atau dari lokasi
  pelanggan yang disebut. Jawabannya tiga bagian, dan persona setiap peran
  menyuruh bot menyampaikan ketiganya:
  1. **5 ODP terdekat** — nama, jarak meter, kapasitas, port terpakai dan
     sisa, rata-rata redaman pelanggan di ODP itu. Yang penuh tetap disebut.
  2. **10 pelanggan terdekat** — jarak dan **redaman masing-masing** (dBm +
     level baik/cukup/lemah/buruk), ODP-nya, dan status (Aktif/Isolir/Off).
     Namanya sudah tersensor di billing (`Bu** Sa*****`) dan dikirim apa
     adanya; nama utuh tidak pernah meninggalkan server billing.
  3. **Kesimpulan** — diambil dari `rekomendasi` milik billing, bukan disusun
     model: `tercover`, `survei`, `penuh`, atau `tidak`, dengan bukti dan
     langkah berikutnya. Ambangnya ada di billing (`COVERED_METERS` 250 m,
     `NEARBY_METERS` 500 m), jadi vonisnya sama di WhatsApp dan di portal
     sales. Model yang menyimpulkan sendiri dari lima belas baris angka bisa
     salah tanpa ada yang menandainya, dan "tercover" yang salah berarti
     janji pemasangan yang tidak bisa ditepati.

  Bukti pada `rekomendasi` hanya menghitung pelanggan dalam 500 m: pelanggan
  3 km jauhnya tidak mengatakan apa pun tentang titik ini. Sisa port sebaliknya
  menghitung semua pelanggan di ODP itu, sejauh apa pun rumahnya — port tetap
  terpakai di mana pun orangnya tinggal.

  Seluruh jawaban ±2.600 karakter, jauh di bawah batas potong 8.000 (`billing.MaxResultChars`); ada ujinya supaya tetap begitu.
- `lokasi_pelanggan`: ODP dan OLT yang melayani satu pelanggan yang disebut.

## Kalender dan buku catatan tim

Di luar alat billing, setiap peran internal juga bisa membaca dan menambah
jadwal kunjungan di Google Calendar serta mencatat baris di satu Google
Spreadsheet — keduanya opsional dan mati secara bawaan. Billing tidak terlibat.
Lihat `FITUR-GOOGLE.md`.

## Migrasi

Kolom `role` ditambahkan ke tabel `technicians` dengan bawaan `teknisi`, jadi
setiap nomor yang sudah terdaftar sebelum fitur ini tetap berperilaku persis
seperti sebelumnya. Nama tabel dibiarkan apa adanya supaya tidak ada migrasi
penyalinan data yang bisa gagal separuh jalan di server.

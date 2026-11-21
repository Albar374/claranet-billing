# Perintah untuk aplikasi billing MyPandawa

Gerbang `/api/integrasi/*` sudah ada dan sudah dipakai MyAsistant. Yang kurang
hanya satu: **tiket pelanggan**. Jalankan teks di bawah pada sesi Claude Code di
folder `~/Documents/RGL/billing`.

---

Tambahkan satu alat baru ke gerbang integrasi MyAsistant: `tiket_saya`.

Konteks: bot WhatsApp MyAsistant sudah memakai `/api/integrasi/*` dan sudah bisa
menjawab tagihan, status layanan, link pembayaran, dan riwayat pembayaran.
Pelanggan juga sering bertanya soal tiket gangguan yang sudah mereka laporkan,
dan sekarang belum ada alat untuk itu — `stats_tickets` sengaja tidak diizinkan
karena isinya statistik seluruh perusahaan.

Yang saya minta:

1. Tambahkan `tiket_saya` ke `App\Services\IntegrasiGateway` — alat milik
   gerbang, bukan dari `AiAssistantTools`, persis seperti `tagihan_saya` dan
   `link_pembayaran` sudah dibuat. Ikuti pola yang sudah ada di kelas itu:
   otomatis memakai pelanggan pengirim, menerima `customer_id` opsional untuk
   memilih satu layanan, dan mengembalikan `jumlah_layanan` + `layanan[]` bila
   pengirim punya beberapa layanan.

2. Isi hasilnya: daftar tiket milik pelanggan itu, terbaru dulu, maksimal 10.
   Per tiket: nomor/kode tiket, tipe atau judul keluhan, status, tanggal dibuat,
   tanggal selesai bila ada, dan catatan/perkembangan terakhir yang **boleh
   dibaca pelanggan**. Tambahkan juga ringkasan: `jumlah_terbuka` dan
   `jumlah_selesai`.

3. Jangan membocorkan isi internal: catatan teknisi yang bersifat internal, data
   pelanggan lain, nama/nomor teknisi pribadi, dan biaya yang belum disetujui
   tidak boleh ikut. Kalau ragu, ikuti kolom yang sudah ditampilkan di portal
   pelanggan.

4. Daftarkan di `ALLOWED_TOOLS` dan di definisi `GET /api/integrasi/tools`
   dengan deskripsi berbahasa Indonesia yang jelas untuk model, misalnya:
   "Status tiket/laporan gangguan milik pelanggan pengirim. Panggil tanpa
   argumen." Parameternya cukup `customer_id` opsional, dan tulis di
   deskripsinya bahwa model tidak boleh menanyakan ID pelanggan.

5. Pakai aturan penolakan yang sama seperti alat lain: pengirim bukan pelanggan
   → 403 `belum_terverifikasi`; `customer_id` bukan milik pengirim → 403
   `bukan_milik_pengirim` dengan daftar layanan milik pengirim; alat sendiri
   gagal → HTTP 200 dengan `ok:false` dan `result.error`.

6. Tambahkan tes di `tests/Feature/Integrasi/IntegrasiApiTest.php`: pelanggan
   terdaftar mendapat tiketnya sendiri; pelanggan lain tidak bisa dibaca;
   pengirim tak terdaftar ditolak 403; pelanggan tanpa tiket mendapat daftar
   kosong, bukan error.

7. Perbarui `docs/integrasi-myasistant.md`: tambahkan `tiket_saya` ke tabel alat
   yang diizinkan beserta contoh jawaban JSON-nya.

Jangan mengubah endpoint lain, daftar izin yang sudah ada, atau alur verifikasi.

---

## Tambahan kecil: dokumentasinya tertinggal

`docs/integrasi-myasistant.md` di repo billing masih menjelaskan verifikasi
versi lama. Kodenya sudah benar (satu penanda: `customer_id` **atau** `nomor`,
dengan mode ketat sebagai pilihan), tetapi dokumennya masih menulis bahwa ID +
4 digit adalah satu-satunya cara, dan masih menampilkan `"pelanggan"` sebagai
objek tunggal padahal `verifikasi` sekarang mengembalikan **array**. Minta
sekalian diperbarui agar siapa pun yang membacanya nanti tidak salah membangun
klien — perbedaan bentuk seperti ini tidak menimbulkan error, hanya hasil yang
salah diam-diam.

## Setelah selesai

1. Di MyAsistant: **Pengaturan › Billing › Tes koneksi**. `tiket_saya` akan
   berubah dari "belum ada di billing" menjadi "tersedia".
2. Tidak ada perubahan kode di MyAsistant — nama alat itu sudah ada di daftar
   izin, tinggal menunggu billing menawarkannya.

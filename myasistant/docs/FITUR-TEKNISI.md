# Teknisi

> Sejak peran petugas diperkenalkan, halaman ini bernama **Petugas** dan satu
> nomor bisa berperan teknisi, helpdesk, sales, atau admin. Dokumen di bawah
> menjelaskan peran teknisi secara rinci; untuk daftar izin tiap peran dan
> batasnya, lihat [FITUR-PETUGAS.md](FITUR-PETUGAS.md).


Nomor WhatsApp tim lapangan yang didaftarkan di **Maintenance → Teknisi**
dijawab bot dalam mode teknisi: persona pendamping lapangan, alat khusus
teknisi dari billing, dan tanpa alur pelanggan (tidak dicari di billing, tidak
diminta verifikasi diri, tidak dieskalasi).

## Yang bisa ditanyakan teknisi

| Alat billing | Isi |
|---|---|
| `cek_pelanggan` | identitas, status layanan, paket, zona/ODP/OLT, PPPoE username, port/ONT/SN OLT, SN modem, IP |
| `status_koneksi_pelanggan` | sesi PPPoE (online/offline, IP, sejak, terakhir terlihat, penyebab putus) dan ONU (status, redaman RX) |
| `lokasi_pelanggan` | alamat pemasangan, koordinat, tautan Google Maps, ODP (koordinat, kapasitas terpakai), OLT |
| `foto_pelanggan` | foto rumah, modem, ODP, hasil ukur redaman, speedtest; dikirim sebagai gambar setelah jawaban (maksimal 4) |
| `cek_coverage` | Jangkauan satu titik: **5 ODP terdekat** (jarak, sisa port, rata-rata redaman), **10 pelanggan terdekat beserta redamannya**, dan kesimpulan tercover/perlu survei/penuh/belum tercover dari billing. Lihat `FITUR-PETUGAS.md` |

Semua baca-saja. Tidak ada data keuangan, daftar pelanggan, atau foto KTP.

## Verifikasi tetap wajib

Setiap alat pelanggan memakai parameter `pelanggan` berisi **ID pelanggan atau
nomor HP terdaftar**. Prompt teknisi mewajibkan bot menanyakan itu bila
teknisi hanya menyebut nama atau alamat, memanggil alat dengan nilai persis,
dan menyebut nama + ID yang kembali dari billing agar teknisi bisa memastikan.
Pelanggan tidak ditemukan atau nomor yang terdaftar pada beberapa pelanggan
dijawab apa adanya, bukan ditebak.

## Prasyarat di billing

Repo `~/Documents/RGL/billing`: peran `teknisi` di `IntegrasiGateway`
(`TECHNICIAN_TOOLS`, `technicianDefinitions`, `executeForTechnician`), header
`X-Peran: teknisi`, dan saklar **Izinkan peran teknisi** di Pengaturan ›
Integrasi › MyAsistant. Tanpa saklar itu `GET /tools` kosong dan bot memberi
tahu teknisi bahwa alatnya belum tersedia.

## Berkas

| Berkas | Isi |
|---|---|
| `internal/store/technicians.go` | Tabel `technicians` |
| `internal/bot/technician.go` | Deteksi nomor, persona, pengiriman foto |
| `internal/billing/client.go` | `TechnicianTools`, `ExecuteTechnician`, daftar izin |
| `internal/httpapi/technicians.go` | Halaman dan API |
| `web/static/js/technicians.js` | Daftar dan formulir |

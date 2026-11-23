# Integrasi Billing MyPandawa

Bot menjawab pertanyaan pelanggan dengan data asli dari billing MyPandawa.
Sisi billing sudah ada: gerbang `/api/integrasi/*` di repo billing, lihat
`docs/integrasi-myasistant.md` di sana. Dokumen ini menjelaskan sisi MyAsistant.

## Aturan pokok: nomor terdaftar tidak diverifikasi lagi

Setiap pesan pribadi masuk, MyAsistant menanyakan satu hal ke billing: **nomor
ini milik siapa?** (`POST /api/integrasi/pelanggan/cari`).

- **Terdaftar** → identitas pelanggan ditempelkan ke prompt, dan model diberi
  perintah tegas untuk **tidak** meminta ID pelanggan, nomor pelanggan, nama,
  atau alamat. Semua alat otomatis berjalan atas nama nomor itu, jadi model
  tidak punya alasan untuk bertanya.
- **Tidak terdaftar** → tidak ada data pelanggan yang dibuka. Model hanya boleh
  menawarkan verifikasi, dan cukup meminta **salah satu**: ID pelanggan atau
  nomor HP yang terdaftar (lihat alur di bawah).

Jawaban billing disimpan di tabel `customer_links` (kunci: nomor yang sudah
dinormalkan) dan ditahan 2 menit di memori. Akibatnya:

| Kejadian | Yang terjadi |
|---|---|
| Pesan kedua, ketiga, … | Dijawab dari cache, billing tidak ditanya lagi |
| Aplikasi di-restart | Tetap dikenali, dibaca dari database |
| Billing mati | Tetap dikenali dari tautan tersimpan — pelanggan **tidak** disuruh menyebut ID (kecuali masa berlakunya memang sudah habis) |
| Billing menjawab "tidak terdaftar" | Tautan dihapus; ini satu-satunya hal yang bisa mencabut status **nomor terdaftar** |

## Masa berlaku verifikasi: 1 jam

Hanya berlaku untuk nomor yang **tidak** terdaftar dan membuktikan dirinya
sekali (`id_pelanggan` atau `nomor_hp`). Nomor terdaftar (`nomor_terdaftar`)
tidak pernah kedaluwarsa dan tidak pernah ditanyai apa pun.

Billing yang memegang jamnya. Setiap jawaban `pelanggan/cari` dan
`pelanggan/verifikasi` membawa dua kunci baru:

```json
{"berlaku_sampai":"2026-10-23 16:05:00",
 "berlaku_sampai_iso":"2026-10-23T16:05:00+07:00"}
```

Keduanya `null` untuk nomor terdaftar, dan berisi **sisa** masa berlaku yang
sebenarnya (bukan satu jam baru) untuk dua cara lainnya. MyAsistant membaca
`berlaku_sampai_iso` (RFC3339, lengkap dengan zona waktunya); nilai yang hilang
atau tidak terbaca dianggap "tidak punya batas waktu".

| Saat | Yang dilakukan bot |
|---|---|
| Sisa ≤ 10 menit | Satu kalimat di balasan biasa: verifikasi segera berakhir, nanti mungkin diminta ID lagi. Kalimatnya disusun model, bukan template |
| Masa berlaku habis | Scheduler mengirim **satu** pesan penutup, lalu barisnya dihapus — jadi tidak pernah terkirim dua kali |
| Pesan berikutnya | Billing menjawab `count: 0`, prompt kembali ke "belum dikenali", alat `verifikasi_pelanggan` ditawarkan lagi |
| Billing mati setelah habis | Tautan tersimpan **tidak** dipakai: sesi yang sudah ditutup tidak boleh hidup lagi diam-diam |

Baris `customer_links` menyimpan cara pengenalan, batas waktunya, dan perangkat
+ JID chat tempat pesan penutup harus dikirim. Kalau perangkatnya sudah hilang
atau sedang tidak terhubung, barisnya dibersihkan tanpa mengirim apa pun.

## Yang bisa ditanyakan pelanggan

Kemampuan yang disebutkan ke model dibangun dari alat yang **benar-benar**
ditawarkan billing, jadi bot tidak pernah menjanjikan yang tidak bisa diambil.

| Pertanyaan | Alat | Isi jawaban |
|---|---|---|
| "Tagihan saya berapa?" | `tagihan_saya` | Total tunggakan, jumlah invoice belum lunas, jatuh tempo |
| "Internet saya mati" | `status_koneksi_saya` | Sesi PPPoE di RADIUS dan kondisi ONU — termasuk membedakan "sedang tidak tersambung" dari "belum bisa dicek" |
| "Status akun saya?" | `get_customer` | Status akun, isolir, paket |
| "Minta link pembayaran" | `link_pembayaran` | Link bayar online invoice sendiri |
| "Sudah saya bayar bulan lalu" | `riwayat_pembayaran` | Invoice lunas + tanggal bayar |
| "Tiket saya bagaimana?" | `tiket_saya` | Status tiket gangguan (menunggu sisi billing) |
| "Paketnya apa saja?" | `list_packages` | Katalog paket + harga |
| "Kontrak saya mana? / mau tanda tangan" | `kontrak_saya` | Status kontrak, nomor, tanggal tanda tangan, link tanda tangan (belum) atau PDF (sudah) — hanya bila fitur Kontrak billing aktif |
| "Mau pasang baru, daftarnya gimana?" | `link_pendaftaran` | Link formulir `/daftar` + paket aktif. **Boleh untuk nomor yang belum pelanggan** |
| "Pendaftaran saya sudah sampai mana?" | `status_pendaftaran` | Tahap terakhir + timeline + link lacak, hanya pendaftaran atas nomor pengirim. **Boleh untuk nomor yang belum pelanggan** |

Nomor yang belum terverifikasi hanya ditawari `list_packages`,
`link_pendaftaran`, `status_pendaftaran`, dan alat verifikasi (`publicTools` di
`internal/bot/tools.go`). Staf `admin`/`helpdesk` mendapat `kontrak_pelanggan`
(kontrak pelanggan yang disebut) selama fitur Kontrak aktif.

## Batas yang dijaga MyAsistant sendiri

Daftar izin ditanam di `internal/billing/client.go`, tidak sekadar mempercayai
billing:

- Laporan sekantor (`search_customers`, `search_invoices`, `unpaid_aging`,
  `outstanding_summary`, `mikrotik_status`, `stats_tickets`) **ditolak**. Yang
  bertanya adalah pelanggan, bukan admin.
- Alat berbahaya (`run_sql`, `read_code_file`, `olt_send_cli`, …) ditolak tanpa
  menyentuh jaringan.
- Header `X-Pengirim` selalu diisi dari nomor pengirim pesan WhatsApp, **tidak
  pernah** dari jawaban model.
- **Grup tidak pernah mendapat alat billing.** Balasan di grup dibaca semua
  anggota, jadi tidak ada data pelanggan yang boleh ditarik ke sana.
- Nomor belum terverifikasi hanya ditawari `list_packages` dan
  `verifikasi_pelanggan`.
- Putaran alat dibatasi 4, lalu model dipaksa menjawab tanpa alat.
- `cleanReply` membuang JSON, blok kode, dan nama alat sebelum pesan dikirim.

## Alur verifikasi (nomor tidak terdaftar)

Pelanggan hanya perlu menyebut **satu** penanda — mana pun yang dia ingat:

- **ID pelanggan**, atau
- **nomor HP/WhatsApp yang terdaftar** di akunnya.

Bot tidak boleh meminta keduanya, dan tidak menunggu yang kedua.

**Nomor yang sudah terdaftar pun tetap bisa memakai jalur ini.** Satu orang
sering punya beberapa langganan atas nomor yang berbeda — rumah dan toko, atau
langganan atas nama keluarga. Kalau pelanggan menyebut ID langganan lain, bot
tidak menolak dan tidak menuduh: ia memverifikasi ID itu, lalu kedua langganan
bisa dilayani di percakapan yang sama. Tanpa ini, pelanggan yang dikenal justru
lebih terbatas daripada orang asing, yang memang boleh verifikasi lewat ID.

Billing menolak alat untuk akun yang belum dibuktikan dengan kode
`bukan_milik_pengirim`. Penolakan itu diteruskan ke model bersama petunjuk untuk
menawarkan verifikasi, bukan sebagai jalan buntu.

```
pelanggan: "tagihan saya berapa?"
bot      : "Nomor ini belum dikenali. Boleh sebutkan ID pelanggan, atau nomor HP
            yang terdaftar di akunnya? Salah satu saja."
pelanggan: "085554 44333"
bot      → verifikasi_pelanggan{nomor:"085554 44333"}
            (nomor pengirim diisi kode, bukan model)
billing  → ok  → tautan disimpan, cache dibuang
pesan berikutnya → sudah dianggap pelanggan, alat akun terbuka
```

Yang memutuskan cukup-tidaknya adalah billing, bukan bot. Di **Pengaturan ›
Integrasi › MyAsistant** sisi billing ada pilihan syarat verifikasi:

| Mode billing | Yang diminta bot |
|---|---|
| Satu penanda (bawaan) | ID pelanggan **atau** nomor terdaftar |
| Ketat | ID pelanggan **dan** 4 digit terakhir nomor terdaftar |

Kalau mode ketat yang aktif, billing menolak percobaan satu penanda, dan bot
otomatis berbalik meminta ID + 4 digit — tanpa perubahan kode. Pesan penolakan
teknis dari billing (yang menyebut nama kolom seperti `customer_id`) tidak
pernah diteruskan apa adanya; bot menggantinya dengan kalimat biasa.

Penanda salah dijawab billing dengan `tidak_cocok` + `sisa_percobaan`; terlalu
sering salah → `terkunci`. Billing membatasi percobaan per nomor pengirim dan
per akun, jadi penanda tidak bisa ditebak-tebak.

> **Catatan keamanan.** Dengan satu penanda, siapa pun yang tahu ID pelanggan
> atau nomor HP seseorang bisa melihat tagihan, alamat, dan link pembayaran akun
> itu. Keduanya tercetak di invoice dan mudah diketahui orang serumah atau
> tetangga. Kalau ini terasa terlalu longgar, nyalakan mode ketat di billing —
> bot langsung mengikuti.

## Pengaturan

**Pengaturan › Billing**: URL, kunci layanan (tidak pernah ditampilkan kembali),
saklar aktif, batas waktu, tombol **Tes koneksi**. Setelah tes, daftar alat
menandai mana yang sudah tersedia di billing dan mana yang belum.

Kunci environment: `BILLING_BASE_URL`, `BILLING_SERVICE_KEY` (hanya nilai awal;
pengaturan di dashboard menang).

## Berkas

| Berkas | Isi |
|---|---|
| `internal/billing/client.go` | Klien gerbang: daftar izin, `Lookup`, `Execute`, `Verify` |
| `internal/bot/tools.go` | Pengenalan pelanggan, cache, prompt, loop alat, binder |
| `internal/store/customers.go` | Tabel `customer_links` (cara verifikasi, batas waktu, perangkat) |
| `internal/bot/expiry.go` | Pesan penutup saat masa verifikasi habis |
| `internal/httpapi/settings.go` | API pengaturan + tes koneksi |
| `web/static/js/settings.js` | Tab Billing |

## Lokasi pelanggan dan daftar area

Sejak fitur Maintenance Area, `pelanggan/cari` juga membawa `zone`, `odp`, dan
`olt` (nama, plus `zone_id`/`odp_id`/`olt_id`) per pelanggan, dan ada
`GET /api/integrasi/areas` yang mendaftar zona, ODP, dan OLT aktif beserta
jumlah pelanggannya. Keduanya baca-saja. Billing yang belum punya endpoint itu
dijawab 404 dan MyAsistant memakai nama yang pernah terlihat
(`billing.ErrAreasUnsupported`).

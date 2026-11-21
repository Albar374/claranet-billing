# Google Calendar & Sheets

Dua hal yang tidak dipunyai sistem yang sudah ada, dan keduanya sudah terasa
sebelum fitur ini ditulis:

- **Jadwal kunjungan.** Waktu `buat_tiket` dibuat, rencana kunjungan terpaksa
  dituliskan ke dalam *deskripsi* tiket, karena billing tidak punya kolom
  jadwal kunjungan. Kalender mengisi lubang itu.
- **Buku catatan.** Apa pun yang ingin dicatat di luar skema billing — rekap
  keluhan harian, catatan survei, daftar pekerjaan — selama ini tidak punya
  tempat.

Billing tidak terlibat sama sekali. Fitur ini tetap berguna di instalasi yang
billing-nya mati, karena jadwal tim dan catatan tim bukan data billing.

## Siapa yang bisa memakainya

Semua peran internal: **teknisi, helpdesk, sales, admin, dan supervisor**.
Pelanggan tidak pernah — jadwal kerja tim dan buku catatan internal bukan
sesuatu yang boleh dibaca dari luar, apa pun yang diminta model. Ada ujinya
untuk keempat alat sekaligus.

## Empat alat

| Alat | Arah | Isi |
|---|---|---|
| `jadwal_kunjungan` | baca | Jadwal pada satu rentang tanggal, bisa disaring kata kunci (mis. ID pelanggan). Maksimal 20 acara, rentang maksimal 31 hari |
| `buat_jadwal` | **tulis** | Satu acara baru: judul, mulai, selesai, lokasi, keterangan |
| `baca_sheet` | baca | Sampai 30 baris **terakhir** dari tab yang dikonfigurasi |
| `catat_sheet` | **tulis** | Satu baris baru di bawah data yang sudah ada |

Contoh yang dilayani:

> jadwal hari ini apa?
> besok ada kunjungan ke mana saja?
> jadwalkan visit PLG-007 besok jam 9, internet putus sejak pagi
> catat: PLG-007 redaman -27, perlu ganti patchcord
> catatan terakhir apa saja?

## Hanya membaca dan menambah

**Tidak ada mengubah dan tidak ada menghapus, di kedua layanan.** Itu bukan
karena belum sempat:

- Satu kalimat yang salah paham tidak boleh bisa menghapus jadwal kunjungan
  yang sudah disepakati dengan pelanggan, atau menimpa sel yang sudah diisi
  orang.
- Sebaliknya, acara atau baris yang terlanjur **ditambahkan** cukup dihapus
  sekali di Google, oleh orang yang melihat apa yang dihapusnya.

Membatalkan dan menggeser jadwal dikerjakan di Google Calendar; mengubah dan
menghapus baris di Google Sheets. Persona menyuruh bot mengatakan itu kalau
diminta, bukan diam-diam gagal.

Penulisan ke Sheets memakai `valueInputOption=RAW`, bukan `USER_ENTERED`:
dengan USER_ENTERED, teks yang diawali `=` akan ditafsirkan Google sebagai
rumus. Isi yang datang dari percakapan tidak boleh bisa menanam rumus di
spreadsheet orang. Ada ujinya, dengan `=IMPORTXML(...)` sebagai isi sel.

## Pagar lain

- **Maksimal 3 penulisan per giliran** (jadwal maupun catatan). Satu kalimat
  yang salah paham tidak boleh berubah menjadi dua puluh acara kalender.
  Jatahnya dipasang per giliran percakapan dan berdiri sendiri — jatah yang
  menumpang state jalur lain adalah jatah yang tidak pernah membatasi apa pun.
- **Saklar DAN id harus ada.** Saklar hidup dengan id kosong tidak menawarkan
  alat apa pun: alat yang pasti gagal pada panggilan pertama memindahkan
  kegagalan ke depan petugas, bukan ke depan pemilik yang bisa memperbaikinya.
  Kalender dan Sheets dipasang satu per satu; yang satu tetap jalan kalau yang
  lain belum diisi.
- **Satu baris dibatasi 20 kolom dan 500 karakter per sel.**
- **Tercatat.** Setiap penulisan masuk Log Sistem (`google` /
  `calendar.create` atau `sheets.append`) dengan nama peminta. Untuk kalender,
  jejak peminta juga ditulis ke dalam keterangan acaranya — yang membuka
  kalender bulan depan harus bisa tahu dari mana jadwal itu datang tanpa
  membuka aplikasi ini.

## Waktu

Semua waktu yang diucapkan orang berarti **waktu setempat** (zona aplikasi,
Pengaturan › Tampilan), dan acara dari Google ditampilkan dikonversi ke zona
itu, bukan apa adanya.

Bentuk yang diterima: `2026-11-06 09:00`, `2026-11-06T09:00`, RFC3339, dan
tanggal saja. **Tanggal tanpa jam tidak ditolak** — "jadwalkan besok" adalah
kalimat yang normal, dan menolaknya memaksa orang mengulang. Jamnya dianggap
**09:00**, dan hasilnya mengatakan itu terus terang supaya bisa dikoreksi
kalau salah tangkap. Jam selesai yang kosong ditutup sendiri satu jam setelah
mulai.

## Pemasangan

Autentikasinya **service account**, bukan OAuth pengguna. OAuth butuh browser,
layar persetujuan, dan refresh token yang bisa dicabut tanpa ada yang tahu
sampai bot diam-diam berhenti bekerja; service account hanya butuh satu berkas
JSON.

1. Google Cloud Console → buat *service account* → **Keys** → *Add key* →
   JSON. Aktifkan **Google Calendar API** dan **Google Sheets API** di proyek
   yang sama.
2. Pengaturan › **Google** → tempel isi berkas JSON-nya.
3. Isi **ID kalender** (Google Calendar → Setelan kalender → *Integrasikan
   kalender* → ID kalender) dan **ID spreadsheet** (bagian tengah tautan
   `docs.google.com/spreadsheets/d/`**ID**`/edit`), lalu nama tab.
4. **Bagikan** kalender dan spreadsheet itu ke alamat email service account —
   kalender dengan izin *Membuat perubahan pada acara*, spreadsheet sebagai
   *Editor*. Ini satu-satunya langkah yang tidak bisa dikerjakan dari dalam
   aplikasi ini.
5. Nyalakan saklarnya, lalu tekan **Tes sambungan**. Tombol itu membaca
   keduanya terpisah dan menyebutkan nama kalender serta judul spreadsheet
   yang terbaca, jadi salah tempel id akan kelihatan. Kalau belum dibagikan,
   pesannya menyebut alamat email yang harus diberi akses.

Kredensialnya rahasia: tidak pernah dikirim balik ke browser, hanya penanda
`google.credentials_set`. Kotak yang dikosongkan berarti "pertahankan yang
tersimpan", sama dengan kunci layanan billing. Bentuknya diperiksa saat
disimpan, bukan nanti saat alat dipanggil — berkas yang salah tempel (mis.
kredensial OAuth client) ditolak di layar orang yang menempelkan.

## Pengaturan

| Kunci | Isi |
|---|---|
| `google.credentials` | Isi berkas JSON service account. Rahasia |
| `google.calendar_id` | ID kalender |
| `google.calendar_enabled` | Saklar alat kalender |
| `google.sheet_id` | ID spreadsheet |
| `google.sheet_tab` | Nama tab, bawaan `Log` |
| `google.sheets_enabled` | Saklar alat spreadsheet |

## Berkas

| Berkas | Isi |
|---|---|
| `internal/google/client.go` | Kredensial, JWT RS256, penukaran token, pembaca galat |
| `internal/google/calendar.go` | Baca dan buat acara, periksa kalender |
| `internal/google/sheets.go` | Tambah dan baca baris, periksa spreadsheet |
| `internal/bot/google_tools.go` | Keempat alat, saklar, jatah tulis, arahan persona |
| `internal/httpapi/settings.go` | Kunci setelan, validasi kredensial, `POST /api/settings/google-test` |
| `web/templates/pages/settings.html` | Tab **Google** |

Ditulis dengan pustaka standar saja, tanpa `google.golang.org/api`: yang
dibutuhkan hanya empat panggilan REST dan satu cara menandatangani JWT,
sementara pustaka resminya membawa puluhan paket turunan ke dalam biner yang
dideploy ke VPS kecil.

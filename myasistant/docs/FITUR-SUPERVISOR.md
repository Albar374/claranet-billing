# Supervisor (eskalasi ke manusia)

Kalau bot benar-benar mentok, bot mengirim **satu pesan WhatsApp** ke nomor
supervisor, lalu berhenti membalas chat itu supaya manusia bisa masuk.

## Kapan eskalasi dikirim

Lima sinyal, tidak lebih. Masing-masing punya kode yang tercatat di riwayat,
supaya nanti bisa dilihat mana yang paling sering memicu.

| Kode | Pemicu |
|---|---|
| `minta_manusia` | Pesan **pelanggan** meminta bicara dengan petugas |
| `jawaban_dibuang` | Jawaban model dibuang penyaring karena bocor JSON/nama alat, pelanggan hanya menerima permintaan maaf |
| `batas_alat` | Loop alat billing habis jatahnya (model berputar-putar) |
| `pertanyaan_berulang` | Pelanggan mengirim pertanyaan sama untuk ketiga kalinya (minimal 15 huruf) |
| `diminta_ai` | Model sendiri memanggil alat `eskalasi_ke_supervisor` |

Kalau beberapa menyala sekaligus, urutan prioritasnya: minta manusia → diminta
AI → jawaban dibuang → batas alat → pertanyaan berulang.

### Yang sengaja TIDAK memicu eskalasi

**Model menjawab "akan saya teruskan ke tim kami".** Prompt bot sendiri yang
memerintahkan kalimat itu, di lima tempat berbeda. Mencocokkannya berarti
mengeskalasi hampir setiap balasan yang justru menuruti instruksinya dengan
benar. Ada tes yang mengunci ini supaya tidak pernah masuk kembali.

**Billing mati dan AI error.** Keduanya kondisi seluruh armada, bukan satu
percakapan: empat puluh pelanggan menghasilkan empat puluh pesan identik yang
tidak bisa diperbaiki supervisor lewat WhatsApp. Keduanya sudah muncul sebagai
notifikasi merah di dashboard.

**Pelanggan marah** tidak dideteksi lewat daftar kata kasar. HURUF BESAR dan
tanda seru adalah gaya WhatsApp biasa di Indonesia, bukan kemarahan. Kemarahan
yang sungguhan hampir selalu datang bersama sinyal `minta_manusia` atau
`pertanyaan_berulang`.

### Alat untuk model

Model boleh meminta bantuan sendiri lewat `eskalasi_ke_supervisor`, tapi
memanggilnya **tidak membebaskannya dari menjawab** — hasil alatnya menyuruh ia
tetap melayani pelanggan saat itu juga. Tanpa itu, alat ini jadi tombol
menyerah. Alatnya hanya ditawarkan di chat pribadi saat billing aktif, dan bisa
dimatikan lewat saklar tersendiri.

## Isi pesannya

```
Bot butuh bantuan Anda.
Masalah no. 42

Pelanggan: Budi Santoso
ID pelanggan: PLG-007
Nomor: 628111222
Chat: Budi
Perangkat: CS
Alasan: pelanggan minta bicara dengan orang
Waktu: 23 Okt 2026 10:28

Ringkasan: Pelanggan menanyakan status layanan. Asisten sudah mengecek data,
tetapi pelanggan tetap minta dihubungkan ke petugas.

Pesan terakhir: "tolong sambungkan saya ke cs manusia"

Bot berhenti membalas chat ini sampai 10:58, atau sampai Anda melepasnya dari dashboard.
Balas pesan ini untuk memberi arahan — mis. "sudah bisa dicoba lagi" — dan saya teruskan ke pelanggan, atau tulis "sudah selesai" untuk menutup masalah ini.
Bisa juga minta tiket gangguan langsung dibuat di billing, mis. "buatkan tiket, jadwalkan kunjungan besok pagi".
Buka chat: https://wa.pandawa.net.id/inbox?chat=42
```

Baris terakhir tentang tiket **hanya muncul kalau pembuatan tiket lewat chat
memang aktif** (lihat *Membuat tiket gangguan* di bawah). Menawarkannya lalu
menolaknya saat supervisor memintanya lebih buruk daripada tidak menawarkan
apa pun: supervisor berhenti membuka dashboard karena percaya kalimat itu.

Teks biasa tanpa markdown, dan dibersihkan lagi sebelum dikirim. Blok identitas
dan blok keterangan dipisah baris kosong supaya terbaca sekilas di layar ponsel.

**Nama dan ID pelanggan diambil dari billing**, dengan aturan yang sama persis
dengan daftar Tindak Lanjut: begitu billing mengenali nomornya, nama akun dan
ID-nya menang atas nama WhatsApp. Tautan yang masa verifikasinya sudah lewat
tidak lagi menjamin namanya dan diperlakukan seperti tidak ada, jadi pesannya
kembali memakai nama WhatsApp. Kalau kedua tempat memakai aturan berbeda, satu
pelanggan bisa muncul dengan dua nama di dua halaman dan tidak ada yang tahu
mana yang benar.

Baris **Chat** hanya muncul kalau nama chat WhatsApp memang berbeda dari nama
pelanggannya; mengulang nama yang sama dua kali hanya memanjangkan pesan.

**Yang sengaja tidak dimuat:** alamat, paket, nominal tagihan, link pembayaran,
kode verifikasi, JSON, dan nama alat. Supervisor sudah bisa melihat semuanya
lewat tautan dashboard; pesan WhatsApp bisa diteruskan ke mana saja dan hidup
jauh lebih lama daripada sesi login.

ID pelanggan dulu termasuk yang tidak dimuat. Itu diubah pada 2026-11-01:
supervisor memerlukannya untuk mencari akun itu di billing, dan ID sekadar
penunjuk, bukan isi akunnya.

**Yang dimuat dengan sengaja:** nomor telepon lengkap dan kutipan pesan
terakhir. Supervisor yang sedang di jalan harus bisa langsung menelepon balik;
tanpa itu, peringatannya tidak bisa ditindaklanjuti.

Tautan "Buka chat" hilang sepenuhnya kalau **Base URL** di Pengaturan › Tampilan
belum diisi — lebih baik tidak ada tautan daripada mengirim `localhost` ke ponsel orang.

## Rem supaya tidak jadi gangguan

| Rem | Bawaan |
|---|---|
| Satu chat dilaporkan maksimal sekali per | 60 menit |
| Seluruh gateway maksimal | 10 laporan per jam |
| Grup | tidak pernah dieskalasi |
| Supervisor yang ternyata pelanggannya sendiri | dibuang dari daftar penerima; kalau daftarnya jadi kosong, eskalasi dibatalkan seluruhnya |

Supervisor yang menerima dua puluh alarm palsu sehari akan membisukan botnya,
dan fiturnya mati percuma. Itu sebabnya rem ini ada sejak awal, bukan nanti.

## Setelah eskalasi

Bot berhenti membalas chat itu memakai mekanisme **ambil alih** yang sudah ada,
jadi lencana, tombol Lepas, dan pelepasan otomatis semuanya berlaku. Minimal 30
menit, lalu AI aktif lagi sendiri kalau tidak ada yang menangani — pelanggan yang
bicara dengan ketiadaan lebih buruk daripada pelanggan yang dilayani bot seadanya.

> **Catatan:** kalau `bot.takeover_minutes` disetel `0`, ambil-alih oleh operator
> memang berlaku tanpa batas waktu (penyapu otomatis melewatinya). Jalur
> supervisor tidak ikut aturan itu — ia selalu punya batas waktu sendiri,
> minimal 30 menit, supaya chat tidak pernah dibisukan selamanya tanpa ada yang
> menunggu.

Pelanggan juga diberi tahu: untuk sinyal yang terdeteksi dari pesan masuk, model
diminta menyelipkan satu kalimat dengan bahasanya sendiri bahwa rekan akan
menghubunginya. Untuk sinyal yang terdeteksi setelah balasan, pelanggan sudah
menerima permintaan maaf yang menyebut tim kami — tidak ada pesan tambahan.

## Pengaturan

**Pengaturan › Bot › Supervisor**: saklar, daftar nomor (dipisah koma, boleh
lebih dari satu untuk shift), jendela per chat, plafon per jam, saklar izin
model meminta sendiri, dan tombol **Tes kirim**.

Daftar di halaman Pengaturan adalah **daftar umum**: dipakai oleh setiap
perangkat yang tidak punya daftarnya sendiri. Satu perangkat bisa diberi nomor
supervisornya sendiri — lihat *Supervisor per perangkat* di bawah.

Nomor divalidasi dan dinormalkan saat disimpan: `08123456789` tersimpan sebagai
`628123456789`, duplikat dibuang, dan nomor keliru ditolak dengan menyebut entri
yang salah. Mengaktifkan saklar tanpa satu pun nomor juga ditolak.

**Eskalasi terakhir** di tab yang sama menampilkan sepuluh kejadian terakhir
beserta alasannya. Ini satu-satunya cara mengukur apakah ambangnya terlalu
longgar — tanpa itu, tingkat alarm palsu hanya jadi kesan, bukan angka.

## Supervisor per perangkat

Satu gerbang sering memegang beberapa nomor dengan pemilik berbeda: nomor CS
dipegang supervisor CS, nomor teknisi dipegang koordinator teknisi. Mengirim
semua eskalasi ke satu daftar berarti dua orang dikabari untuk setiap chat, dan
yang satu membisukan botnya dalam seminggu.

Karena itu setiap perangkat punya kolom **Nomor supervisor perangkat ini** di
halaman **Perangkat**, di bawah pilihan Agen AI.

| Isi kolom | Yang terjadi |
|---|---|
| Kosong (bawaan) | Perangkat memakai daftar umum di Pengaturan |
| Ada isinya | Daftar itu **menggantikan** daftar umum untuk perangkat ini |

**Menggantikan, bukan menambah.** Alasan mengisinya sama sekali adalah karena
eskalasi perangkat ini milik orang lain; kalau digabung, dua-duanya tetap
dikabari dan tidak ada yang terpecah. Ini keputusan sadar, dan ada tesnya.

Yang ikut per perangkat, dan yang tidak:

| Setelan | Lingkup | Kenapa |
|---|---|---|
| Daftar nomor | **Per perangkat** | Ini satu-satunya yang berbeda antar pemilik nomor |
| Saklar `supervisor.enabled` | Umum | Satu saklar fitur, bukan satu per perangkat |
| Jendela per chat, plafon per jam | Umum | Keduanya rem agar manusia tidak diganggu berlebihan. Dibuat per perangkat, plafon armada akan terkali jumlah perangkat — justru hal yang direm |
| Izin model meminta sendiri, alat jaringan, laporan berkala | Umum | Setelan perilaku, bukan perutean |

Nomor divalidasi dan dinormalkan persis seperti daftar umum: `08123456789`
tersimpan sebagai `628123456789`, duplikat dibuang, dan satu entri keliru
menolak seluruh nilai dengan menyebut entri yang salah. Mengosongkan kolomnya
mengembalikan perangkat ke daftar umum.

Kalau **semua** perangkat punya daftarnya sendiri, daftar umum boleh dibiarkan
kosong dan saklar eskalasi tetap bisa diaktifkan. Yang ditolak hanyalah
mengaktifkan saklar ketika tidak ada seorang pun disebut, baik di Pengaturan
maupun di perangkat mana pun — fitur yang menyala tanpa penerima tidak
mengabari siapa-siapa.

### Yang mengikuti daftar perangkat

- **Eskalasi.** Dikirim ke daftar perangkat tempat chat itu masuk.
- **Mode supervisor.** Nomor dikenali sebagai supervisor hanya di perangkat
  yang menyebutnya. Supervisor CS yang menulis ke nomor teknisi dilayani
  sebagai pelanggan biasa, bukan diberi alat operasional — perangkat itu milik
  orang lain. Ada tesnya.
- **Tes kirim per perangkat.** Tombol **Tes kirim** ada di kartu perangkat
  (admin saja) dan membuktikan daftar perangkat itu, bukan daftar umum. Isi
  pesannya menyebut daftar mana yang dipakai, supaya tidak ada keraguan.
- **Laporan berkala.** Lihat di bawah.

### Laporan berkala ikut terpecah

Laporan berkala dikirim **satu per daftar penerima yang berbeda**, dan masing
masing hanya menghitung perangkat yang diawasi daftar itu. Supervisor yang
hanya memegang nomor teknisi tidak boleh menerima daftar pelanggan nomor CS —
bagi dia itu data orang lain.

- Perangkat yang berbagi daftar yang sama berbagi satu laporan, jadi dua
  perangkat yang diawasi orang yang sama menghasilkan satu pesan, bukan dua.
- Semua perangkat tanpa daftar sendiri masuk ke satu kelompok umum. Kalau tidak
  ada satu pun perangkat yang punya daftar sendiri, hanya ada satu kelompok —
  seluruh armada — yaitu laporan tunggal seperti sebelumnya.
- Tiap laporan dikirim lewat perangkat terhubung dari kelompoknya sendiri, agar
  datang dari nomor yang memang diawasi supervisor itu. Kalau tidak ada yang
  terhubung di kelompok itu, perangkat terhubung lain dipakai: laporan dari
  nomor yang keliru masih lebih baik daripada laporan yang tidak terkirim.
- Perangkat yang tidak diawasi siapa pun dilewati, bukan diselipkan ke laporan
  orang lain.

## Supervisor balas ke bot

Eskalasi dulunya satu arah: bot menyerah, memberi tahu supervisor, lalu diam.
Supervisor memperbaiki jaringannya, dan harus membuka dashboard — atau
mengirim WhatsApp ke pelanggan dari nomor pribadinya — untuk mengabarkannya.

Sekarang pesan dari nomor supervisor dijawab dalam **mode berbeda**: persona
internal, alat operasional, dan batas tugasnya sendiri. Pesan eskalasi juga
mencantumkan nomor masalahnya dan satu baris yang memberi tahu supervisor bahwa
balasan mereka akan dibaca bot — tanpa itu fiturnya tidak akan pernah dipakai.

### Yang bisa ditanyakan dan diperintahkan

| Alat | Untuk |
|---|---|
| `daftar_eskalasi` | Daftar masalah yang diteruskan: id, pelanggan, alasan, waktu, status. Default hanya yang **terbuka** — itu satu-satunya yang bisa ditindaklanjuti. |
| `balas_pelanggan` | Meneruskan arahan supervisor ke pelanggan, lalu menutup masalahnya dan mengembalikan chat ke bot. Dengan `sertakan_gambar=true` gambar yang dilampirkan supervisor ikut terkirim — lihat *Meneruskan gambar dari supervisor*. |
| `tandai_selesai` | Menutup masalah tanpa mengirim apa pun ke pelanggan. |
| `laporan_terbaru` | Daftar laporan grup terakhir beserta cuplikan ringkasannya. |
| `isi_laporan` | Isi lengkap satu laporan. |
| `status_sistem` | Perangkat WhatsApp, lalu lintas pesan hari ini, jumlah masalah terbuka, chat yang sedang diambil alih. |
| `buat_tiket` | Membuat tiket gangguan baru di billing untuk satu pelanggan. Mati secara default di kedua sisi — lihat *Membuat tiket gangguan*. |
| `daftar_tujuan` | Siapa yang bisa dihubungi: petugas terdaftar, grup yang bot ikut, pelanggan yang pernah berkirim pesan. |
| `kirim_pesan` | Mengirim pesan ke satu tujuan dari `daftar_tujuan`. Mati secara default — lihat *Menyuruh bot menghubungi orang lain*. |
| `jadwal_kunjungan` / `buat_jadwal` | Jadwal kunjungan di Google Calendar. Mati secara default — lihat `FITUR-GOOGLE.md`. |
| `baca_sheet` / `catat_sheet` | Buku catatan tim di Google Sheets. Mati secara default — lihat `FITUR-GOOGLE.md`. |

Contoh yang jadi alasan fitur ini ada: bot meneruskan "internet mati total" →
supervisor memperbaiki ODP → supervisor menulis ke bot *"sudah saya perbaiki,
bilang sudah bisa dicoba"* → bot menyusun kalimat sopan untuk pelanggan,
mengirimkannya dari nomor yang sama yang pelanggan hubungi, menutup masalahnya,
lalu **melepas chat kembali ke AI** — kalau tidak, "makasih, sudah normal" dari
pelanggan tidak dijawab siapa pun.

### Pagar yang menahannya

**Mode supervisor adalah jalur terpisah, bukan saklar di jalur pelanggan.**
Hampir semua yang dikerjakan jalur pelanggan — mencari pelanggan di billing,
prompt verifikasi, peringatan masa berlaku, pemeriksaan eskalasi, ingatan
percakapan — salah untuk supervisor, dan salahnya tidak berbunyi: supervisor
yang diminta menyebutkan ID pelanggan adalah bug yang baru kelihatan di
produksi.

**Alat operasional dikirim berdasarkan penanda, bukan nama alat.** Model di
percakapan pelanggan bisa memanggil nama apa pun — termasuk `balas_pelanggan` —
ditawarkan atau tidak. Jadi yang diperiksa adalah penanda yang dipasang satu
pemanggil yang sudah membuktikan nomor pengirimnya ada di daftar supervisor;
selain itu jawabannya "alat ini hanya untuk supervisor". Ada tesnya.

**`balas_pelanggan` hanya bisa menulis ke chat yang punya baris eskalasi.**
Tidak ada parameter nomor telepon: model yang bisa dibujuk mengirim pesan ke
nomor sembarang adalah model yang bisa dibujuk mengirim pesan ke siapa pun.

Sejak `kirim_pesan` ada, itu bukan lagi satu-satunya jalan keluar — tapi
aturannya tidak dilonggarkan, hanya dipindahkan: `kirim_pesan` pun tidak punya
parameter nomor telepon, dan tujuannya harus berasal dari catatan aplikasi ini
sendiri. Lihat *Menyuruh bot menghubungi orang lain*.

**Dua masalah terbuka, tanpa id → ditolak.** Supervisor yang menulis "sudah
beres" sementara tiga pelanggan menunggu berarti satu dari tiga, dan menebak
yang terbaru berarti memberi tahu orang yang salah bahwa masalahnya sudah
selesai. Bot menanyakan dulu yang mana.

**Chat supervisor tidak pernah dieskalasi** — tidak ada siapa pun di atas
mereka, dan eskalasi akan mengabari supervisor tentang supervisor.

## Daftar masalah dan statusnya

Tabel `escalations` menyimpan `resolved_at`, `resolved_by`, dan `resolution`.
Baris yang `resolved_at`-nya NULL berarti masih terbuka; itulah daftar yang
ditanyakan supervisor dan yang muncul di dashboard.

Di **Pengaturan › Bot › Supervisor › Masalah yang diteruskan** ada saringan
Terbuka / Selesai / Semua dan tombol **Tandai selesai** per baris. Menutupnya
dari dashboard melakukan hal yang sama dengan menutupnya dari WhatsApp,
termasuk melepas chat pelanggan kembali ke bot.

Baris yang ada sebelum migrasi ini punya `resolved_at` NULL — bukan "terbuka"
dalam arti ada yang menunggu, tapi "waktu itu belum ada yang mencatat". Tidak
ada cara jujur mengisinya belakangan.

## Kondisi jaringan menyeluruh (opsional, mati secara default)

Supervisor juga bisa menanyakan kondisi jaringan — tapi datanya tidak ada di
MyAsistant. `status_sistem` menjawab bagian yang memang milik aplikasi ini
(gerbang WhatsApp dan penanganan chat) dan mengatakan terus terang bahwa status
jaringan pelanggan ada di billing.

Untuk yang satunya, gerbang billing MyPandawa punya **peran supervisor**:
`X-Peran: supervisor` membuka tiga alat baca-saja — `mikrotik_status`,
`list_olts`, `stats_tickets` — dijalankan di kedua perusahaan lalu digabung,
ditambah `cek_coverage` yang sudah membaca kedua perusahaan di dalam dirinya
sendiri (5 ODP terdekat, 10 pelanggan terdekat beserta redamannya, dan
kesimpulan tercover atau tidak).

`cek_coverage` ditambahkan pada 2026-11-04. Sebelumnya supervisor tidak
memilikinya padahal teknisi, helpdesk, sales, dan admin punya — dan karena
nomor yang terdaftar sebagai supervisor **dan** pelanggan selalu dilayani
sebagai supervisor, orang itu kehilangan jawaban jangkauan sama sekali.

Dua hal yang harus dijaga saat menambah alat supervisor berikutnya, keduanya
ketahuan saat menambahkan yang satu ini:

- **Alat berargumen ditulis definisinya sendiri.** Katalog alat jaringan
  dibuat dengan parameter kosong karena ketiga alat lama memang tanpa
  argumen. Ikut gelung itu berarti ditawarkan tanpa `lat`/`lng`, model
  memanggilnya tanpa koordinat, dan gagal setiap kali dengan galat yang
  terdengar seperti alatnya rusak.
- **`SUPERVISOR_TOOLS` bukan `NETWORK_TOOLS`.** Di billing, dua daftar itu
  pernah satu karena kebetulan isinya sama. Menambahkan `cek_coverage` ke
  daftar supervisor langsung mengubah cara `executeForRole` menjalankannya:
  ia ikut tersapu per perusahaan, dan **semua peran lapangan** seketika
  mendapat "Tool tidak dikenal: cek_coverage". Yang satu menjawab "siapa
  boleh memanggil", yang satu "bagaimana menjalankannya"; sekarang terpisah,
  dan ada ujinya.

Dua saklar, keduanya mati secara default dan keduanya harus nyala:

| Sisi | Tempat |
|---|---|
| MyAsistant | Pengaturan › Bot › Supervisor › *Supervisor boleh menanyakan kondisi jaringan* (`supervisor.fleet_tools`) |
| Billing | Pengaturan › Integrasi › MyAsistant › *Izinkan peran supervisor* |

Yang sengaja **tidak** dibuka, di kedua sisi: alat yang mengubah perangkat
(`olt_send_cli`, `olt_register_ont`) — chat WhatsApp bukan tempat
memprovisioning ONU dan tidak ada konfirmasi dua langkah di sana; keuangan
perusahaan (`outstanding_summary`, `unpaid_aging`) — ponsel supervisor bukan
tempat piutang perusahaan beredar; dan data pelanggan lain
(`search_customers`). Kontraknya ada di `docs/integrasi-myasistant.md` pada repo
billing.

## Membuat tiket gangguan (opsional, mati secara default)

Arahan supervisor yang paling sering muncul saat bot menyerah bukan "balas
pelanggannya", tapi "jadwalkan kunjungan". Sebelumnya itu berarti membuka
dashboard untuk satu tiket, dan tiketnya sering tidak pernah dibuat. Supervisor
sekarang bisa memintanya langsung di chat:

> gangguan PLG-007 jadwalkan visit besok dan buatkan tiket

Bot memanggil `buat_tiket` di gerbang billing, lalu menjawab dengan nomor
tiketnya. Tiket dibuat berstatus `open`, **tanpa penugasan teknisi**:
menugaskan orang adalah keputusan yang pantas dibuat di dashboard, tempat beban
kerja setiap teknisi terlihat. Rencana kunjungan ikut di keterangan tiket,
karena billing tidak punya kolom jadwal kunjungan sendiri.

Ini satu-satunya hal yang boleh ditulis percakapan supervisor ke billing.
Alat supervisor yang lain semuanya bacaan.

Dua saklar, keduanya mati secara default dan keduanya harus nyala:

| Sisi | Tempat |
|---|---|
| MyAsistant | Pengaturan › Bot › Supervisor › *Supervisor boleh minta dibuatkan tiket gangguan* (`supervisor.buat_tiket`) |
| Billing | Pengaturan › Integrasi › MyAsistant › *Izinkan supervisor membuat tiket gangguan lewat chat* (`tiket_supervisor`) |

Saklarnya dipisah dari *kondisi jaringan* dengan sengaja. Yang membedakan
keduanya bukan asal datanya tapi akibatnya: yang satu membaca, yang ini
menulis satu baris baru ke billing. Pemilik yang hanya ingin supervisor bisa
melihat status OLT tidak dengan sendirinya memberi izin membuat tiket.

### Pagar yang menahannya

- **Pelanggan wajib disebut** lewat ID pelanggan atau nomor terdaftar. Billing
  menolak membuat tiket untuk pelanggan yang tidak ditemukan, dan kalau satu
  nomor cocok ke beberapa pelanggan ia mengembalikan daftar pilihan dengan
  tiket **belum** dibuat — bot lalu menanyakan yang mana. Tiket yang menempel
  ke pelanggan salah mengirim teknisi ke rumah orang lain.
- **Dua lapis izin di sisi ini**: katalog tidak menawarkan alatnya saat
  saklarnya mati, dan jalur eksekusinya memeriksa saklarnya lagi. Lapis kedua
  bukan hiasan — nama alat bisa datang dari riwayat percakapan giliran
  sebelumnya, saat saklarnya masih hidup.
- **Hanya percakapan supervisor.** Nomor pelanggan dan nomor petugas internal
  (teknisi, helpdesk, sales, admin) tidak pernah bisa memanggilnya; peran
  admin staf pun tidak, karena gerbang billing hanya mengenali alat ini untuk
  peran supervisor.
- **Tercatat sebagai siapa.** Billing mengisi `created_by` dari baris petugas
  di balik nomor WhatsApp yang meminta, dan menulis jejaknya di keterangan
  tiket. "Supervisor mana yang meminta" harus bisa ditelusuri setelahnya.

## Meneruskan gambar dari supervisor

Supervisor bisa menyuruh bot meneruskan gambar yang dia lampirkan ke pelanggan:

> *(foto)* kirimkan gambar ini bahwa passwordnya sudah diganti

Gambarnya terkirim ke pelanggan dengan kalimat supervisor sebagai keterangan
foto, lalu masalahnya ditutup seperti balasan teks biasa. Pola sebaliknya juga
jalan — foto dulu, perintahnya di pesan berikutnya — karena bot ikut melihat
gambar terakhir yang supervisor kirim dalam **sepuluh menit** terakhir. Di
WhatsApp orang memang mengirim fotonya lebih dulu; kalau hanya pesan giliran
ini yang dilihat, pola itu selalu gagal, dan gagalnya sunyi.

Yang menahannya:

- **Lampirannya tidak pernah dipilih model.** Berkasnya diambil dari pesan yang
  sedang diproses, dititipkan lewat context, dan model hanya diberi tahu bahwa
  *ada* satu gambar — nama berkasnya tidak pernah masuk prompt. Model yang bisa
  menyebut nama berkas adalah model yang bisa dibujuk mengirim berkas lain.
- **Hanya gambar, hanya dari supervisor sendiri.** Dokumen tidak ikut, dan
  gambar yang justru dikirim bot tidak pernah diteruskan kembali.
- **Jalurnya tetap jalur eskalasi.** Gambar hanya bisa pergi ke chat yang punya
  baris eskalasi; tidak ada parameter nomor telepon di alat ini.
- **Gagal kirim tidak berubah menjadi pesan teks saja.** Supervisor diberi tahu
  gambarnya gagal, bukan dibiarkan mengira fotonya sampai.

## Menyuruh bot menghubungi orang lain (opsional, mati secara default)

Supervisor bisa menyuruh bot menghubungi orang yang tidak sedang bicara
dengannya:

> hubungi teknisi Andi, suruh ke lokasi PLG-007 hari ini
> kabari pelanggan PLG-007 bahwa perbaikan sudah selesai
> buatkan notifikasi ke grup Teknisi soal perbaikan malam ini

Bot mencari tujuannya lebih dulu (`daftar_tujuan`), lalu mengirim
(`kirim_pesan`), lalu melapor balik siapa yang dihubungi dan apa persis yang
dikirim. Pesannya ditulis utuh untuk penerima — penerima tidak melihat
percakapan supervisor dan tidak tahu ada yang menyuruh.

Saklarnya: Pengaturan › Bot › Supervisor › *Supervisor boleh menyuruh bot
menghubungi orang lain* (`supervisor.kirim_pesan`), mati secara bawaan.
Tidak ada saklar di sisi billing untuk ini: yang dipakai WhatsApp milik
aplikasi ini, billing tidak terlibat sama sekali.

### Aturan lama yang digantikan

Sampai fitur ini ada, percakapan supervisor hanya bisa menulis satu hal ke
luar: pesan ke pelanggan yang masalahnya sedang dieskalasi. Alasannya masih
berlaku apa adanya — model yang bisa dibujuk mengirim pesan ke nomor sembarang
adalah model yang bisa dibujuk mengirim pesan ke siapa pun. Yang berubah bukan
alasannya, tapi cara menahannya:

- **Tidak ada parameter nomor telepon, di alat mana pun.** Tujuan disebut
  dengan id buram (`petugas:7`, `chat:42`) yang hanya bisa didapat dari
  `daftar_tujuan`. Nomor yang diketik model sendiri tidak akan pernah cocok
  dengan apa pun, dan `petugas:Andi` juga tidak — idnya angka.
- **Daftar tujuan hanya berisi orang yang sudah ada di catatan aplikasi ini**:
  petugas terdaftar yang **aktif**, grup yang botnya memang ikut, dan
  pelanggan yang sudah pernah berkirim pesan. Menonaktifkan nomor di halaman
  Petugas benar-benar berarti nomor itu tidak dihubungi lagi — dan kalau idnya
  ditebak, pengirimannya tetap ditolak dengan menyebut alasannya.
- **Maksimal 3 pesan per giliran.** "Kabari semua teknisi" yang salah paham
  menjadi 40 pesan tidak bisa ditarik kembali, dan supervisor baru tahu setelah
  ponselnya berdering 40 kali. Jatahnya dipasang per giliran percakapan, bukan
  menumpang state giliran pelanggan — jatah yang menumpang sesuatu yang tidak
  ada di jalur ini adalah jatah yang tidak pernah membatasi apa pun.
- **Dua lapis saklar.** Katalognya kosong saat saklarnya mati, dan jalur
  eksekusinya memeriksa lagi: nama alat bisa datang dari riwayat percakapan
  giliran sebelumnya, saat saklarnya masih hidup.
- **Tercatat.** Setiap pengiriman masuk Log Sistem (`supervisor` / `outreach`)
  dengan nama supervisor yang menyuruh dan siapa yang dihubungi, dan muncul
  sebagai notifikasi di dashboard. Pesannya sendiri tersimpan di chat tujuan
  seperti pesan keluar lainnya.
- **Pesan ke pelanggan dicatat sebagai jawaban manusia**, sama dengan arahan
  lewat `balas_pelanggan`: kalau tidak, tindak lanjut yang sedang terbuka untuk
  pelanggan itu tetap terlihat belum disentuh.

### Yang TIDAK bisa, dan bukan karena terlupa

Mengirim ke nomor yang belum pernah berhubungan dengan bot. Itu bukan
keterbatasan teknis — nomor baru harus dimasukkan dulu sebagai petugas, atau
orangnya menghubungi lebih dulu. Satu-satunya cara menahan "kirim pesan ke
08xxx" yang datang dari kalimat yang salah paham adalah dengan tidak pernah
menerima nomor sebagai parameter sama sekali.

## Audit kebocoran ke pelanggan

Setiap fitur internal — alat billing per peran, alat supervisor, pembuat
tiket, penghubung, dan alat Google — dijaga oleh empat uji di
`internal/bot/kebocoran_test.go` yang menyusun daftar alatnya **dari sumber
yang sesungguhnya dipakai kode**, bukan dari daftar yang diketik ulang. Alat
internal yang ditambahkan nanti ikut terlindungi tanpa ada yang harus ingat
memperbarui daftarnya; daftar yang diketik tangan adalah daftar yang akan
tertinggal.

Yang dijaga, untuk ke-24 alat internal sekaligus:

1. **Tidak ditawarkan** di katalog percakapan pelanggan, bahkan saat semua
   saklar dinyalakan. Ditawarkan saja sudah masalah: model yang melihat
   "buat_tiket" akan menjanjikannya ke pelanggan sebelum ditolak.
2. **Ditolak saat dipanggil**, kalau namanya tetap disebut model — dan
   penolakannya diperiksa sampai ke akibatnya: nol panggilan ke billing, nol
   panggilan ke Google, dan tidak ada pesan yang pergi ke nomor lain.
3. **Namanya tidak muncul di teks balasan** yang dibaca pelanggan.
4. **Pesan supervisor tidak ikut ke pelanggan**: nomor masalah, ID pelanggan,
   nama perangkat, alasan internal, dan tautan dashboard semuanya diperiksa.

Ditambah: grup tidak pernah mendapat perlakuan internal, walaupun JID-nya
kebetulan sama dengan nomor petugas atau supervisor.

### Dua lubang yang ditemukan audit ini (2026-11-04)

Keduanya sudah ditutup, dan keduanya muncul dari sebab yang sama — daftar
yang diketik tangan dan tidak ikut tumbuh:

**`leakyToolNames` tertinggal.** Penyaring yang menahan nama alat agar tidak
muncul di balasan pelanggan dulu daftar tangan. Saat alat supervisor, pembuat
tiket, penghubung, dan alat Google ditambahkan, namanya tidak pernah masuk ke
sana: **15 dari 24 nama alat internal bisa ikut terkirim** ke pelanggan di
dalam teks jawaban. Sekarang daftarnya disusun dari sumber alatnya sendiri.

**Pesan keluar tidak disaring.** `balas_pelanggan` dan `kirim_pesan` adalah
satu-satunya jalan data dari percakapan supervisor sampai ke orang lain —
dan percakapan itu baru saja membaca daftar eskalasi, data pelanggan lain,
dan hasil pengecekan mentah. Teksnya dikirim apa adanya, jadi JSON mentah
berisi `customer_id` pelanggan LAIN bisa sampai ke pelanggan. Sekarang
keduanya lewat `bersihkanKeluar`:

- JSON mentah dan blok kode dibuang diam-diam.
- Nama alat internal **membatalkan** pengiriman, tidak dibersihkan diam-diam:
  kalimat yang menyebut nama alat adalah kalimat yang isinya datang dari
  hasil alat, bukan dari supervisor. Alasannya dikembalikan ke model supaya
  ia menuliskan ulang.

Penyaring ini sengaja berbeda dari `cleanReply`. `cleanReply` menjaga jawaban
yang sedang ditunggu lawan bicara, jadi ia mengganti teks mencurigakan dengan
kalimat cadangan — lebih baik jawaban seadanya daripada diam. Untuk pesan ke
orang ketiga pertukarannya terbalik: tidak ada yang sedang menunggu, dan
kalimat cadangan yang tiba-tiba datang dari perusahaan lebih buruk daripada
tidak ada pesan sama sekali.

## Laporan berkala pesan masuk

Selain eskalasi per percakapan, supervisor bisa menerima rekap terjadwal:
semua chat pribadi yang dijawab AI dalam rentang tertentu, dikirim ke semua
nomor supervisor lewat perangkat yang sedang terhubung.

Isinya: jumlah pelanggan yang dilayani AI, pesan masuk, balasan AI dan
operator, eskalasi pada rentang itu (dan berapa yang masih terbuka), sorotan
singkat dari model bila AI aktif (maksimal 5 butir, dari daftar percakapan
saja, bukan isi penuh), lalu daftar pelanggan dengan jumlah pesan, waktu
terakhir, dan kutipan pertanyaan awal. Daftar dipotong setelah 30 pelanggan dan
sisanya disebut sebagai angka. Rentang yang sepi tetap dikirim, supaya laporan
yang tidak datang selalu berarti ada yang rusak.

Pengaturan di kartu Supervisor:

| Setelan | Arti |
|---|---|
| `supervisor.digest_enabled` | Saklar laporan berkala, mati secara default |
| `supervisor.digest_times` | Jam kirim `JJ:MM`, boleh beberapa dipisah koma (maksimal 6), zona waktu dari `app.timezone` |
| `supervisor.digest_window_hours` | Rentang ke belakang yang dirangkum, 1–168 jam, default 24 |
| `supervisor.digest_last_run` | Ditulis penjadwal: waktu kirim terakhir, dipakai agar satu jam tidak dikirim dua kali |

Penjadwal memeriksa setiap menit. Jam yang terlewat karena gateway mati masih
dikirim bila belum lewat 3 jam; lebih dari itu dianggap basi. Tombol **Kirim
laporan sekarang** (`POST /api/settings/supervisor-digest`) mengirim rekap
rentang yang tersimpan saat itu juga tanpa menyentuh jadwal.

## Berkas

| Berkas | Isi |
|---|---|
| `internal/bot/supervisor.go` | Sinyal, penyusun pesan, pembatas, alat model |
| `internal/bot/supervisor_chat.go` | Mode supervisor: persona, alat operasional, penerusan balik, alat jaringan, pembuat tiket, penerusan gambar |
| `internal/billing/client.go` | Daftar izin per peran, termasuk satu-satunya alat tulis supervisor (`supervisorWriteTools`) |
| `internal/bot/supervisor_outreach.go` | Alat `daftar_tujuan` dan `kirim_pesan`, pemecah id tujuan, jatah kiriman per giliran |
| `internal/bot/digest.go` | Penyusun dan pengirim laporan berkala pesan masuk |
| `internal/scheduler/digest.go` | Pemicu laporan berkala pada jam yang ditentukan |
| `internal/store/digest.go` | Kueri pelanggan yang dijawab AI dalam satu rentang |
| `internal/store/escalations.go` | Tabel `escalations`, kueri jendela, status selesai |
| `internal/store/devices.go` | Kolom `supervisor_numbers` per perangkat |
| `internal/httpapi/devices.go` | Validasi dan penyimpanan nomor supervisor perangkat |
| `web/static/js/devices.js` | Kolom nomor supervisor dan tombol tes di kartu perangkat |
| `internal/httpapi/settings.go` | Setelan, validasi nomor, tes kirim, daftar & penutupan eskalasi |
| `web/static/js/settings.js` | Kartu Supervisor dan daftar masalah |

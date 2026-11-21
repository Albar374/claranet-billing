# Ruang kantor agen

Kartu **Ruang kantor agen** di halaman Pengetahuan menampilkan setiap agen AI
sebagai seorang karyawan yang berjalan, duduk, dan bekerja di sebuah kantor
tiga dimensi. Satu karyawan bisa diklik untuk diajak mengobrol memakai
personanya sendiri.

## Isi ruangan

Ruangan dibuat **tanpa tembok** dengan sengaja: ruangan tertutup berarti kamera
selalu menatap dinding dari sisi mana pun ia diputar, sementara yang hendak
dilihat justru isinya. Batasnya ditandai lantai berubin dan karpet.

Isinya, semuanya tersusun dari kotak enam sisi yang sama: deretan meja kerja
lengkap dengan monitor, papan ketik, cangkir, dan kursi; area tamu berisi sofa
tiga dudukan, meja tamu, dan televisi; pantry dengan meja, lemari, mesin kopi,
kulkas, dan galon air; bilik toilet; papan tulis; serta rak buku, mesin cetak,
dan beberapa tanaman.

## Karyawan yang berjalan

Setiap agen punya badan, dua lengan, dan **dua kaki yang benar-benar berengsel
di pinggul**. Itu syaratnya supaya ia bisa berjalan: animasi memutar pangkal
paha sementara posisinya di lantai diatur JavaScript. Lengan berayun
berlawanan dengan kaki, dan badannya naik-turun sedikit tiap langkah.

Duduk bukan gambar terpisah: pahanya berputar mendatar ke depan dan lengannya
turun. Tingginya nyaris tidak berubah karena dudukan kursi memang setinggi
pinggul.

## Ke mana mereka berjalan, dan kenapa

Gerakannya mengikuti pekerjaannya, bukan sebaliknya. Inilah satu-satunya
tempat keadaan nyata diterjemahkan menjadi tempat:

| Yang sedang dikerjakan | Ke mana ia pergi |
| --- | --- |
| membaca, memeriksa data, menyusun, mengirim | duduk di kursinya sendiri |
| bertanya ke rekan | berjalan ke meja rekan itu dan berdiri di sampingnya |
| mempelajari percakapan | berdiri di depan papan tulis |
| tidak ada pekerjaan | duduk diam di kursinya |

**Tidak ada gerak acak.** Agen berjalan hanya kalau ada keperluan. Versi
sebelumnya membuat agen menganggur berkeliling ke sofa dan pantry, dan itu
keliru: mata operator tertarik ke gerakan, dan gerakan yang tidak berarti
apa-apa melatihnya untuk mengabaikan gerakan yang berarti.

Karyawan duduk di sisi meja yang **dekat penonton**, menghadap layarnya, jadi
yang terlihat dari kamera adalah punggungnya. Itu disengaja: layar monitor
menghadap penonton karena kedipannya penanda status, dan kursi di seberang meja
berarti karyawannya duduk menatap punggung layarnya sendiri.

## Gelembung di atas kepala

Apa pun yang sedang dikerjakan agen muncul sebagai gelembung di atas kepalanya,
dan gelembung itu ikut berjalan bersama orangnya. Kalimatnya menyebut lawan
bicaranya, bukan sekadar jenis langkahnya:

| Keadaan | Bunyi gelembung |
| --- | --- |
| membaca pesan masuk | membaca pesan Budi |
| memanggil alat | memeriksa status koneksi |
| bertanya ke rekan | bertanya ke Teknis |
| menyusun balasan | menyusun jawaban untuk Budi |
| mengirim balasan | membalas Budi |
| dijadikan lawan bicara operator di dashboard | mengobrol dengan operator |
| proses belajar berjalan | mempelajari percakapan |
| hasil satu pemeriksaan | koneksi pelanggan normal, sesi pelanggan direset, selesai cek modem |

Gelembung juga memuat **kutipan pesannya**, bukan hanya labelnya: pesan masuk
yang sedang dibaca dan balasan yang sedang dikirim, dipotong 120 karakter.
"membalas Budi" tidak memberi tahu apa yang dibalas.

Baris **hasil** dibaca dari jawaban alatnya, bukan dari namanya: "sedang
memeriksa status koneksi" dan "koneksi pelanggan normal" dua hal berbeda, dan
yang kedua itulah yang ingin dibaca operator. Hanya alat yang hasilnya bisa
disimpulkan dalam satu kalimat yang dipetakan; sisanya tidak melaporkan apa-apa,
karena menebak isi jawaban lebih buruk daripada diam.

Tanpa nama lawan bicara, "menyusun jawaban" tidak memberi tahu operator jawaban
untuk siapa, dan di kantor dengan beberapa agen itu justru yang ingin diketahui.

Gelembungnya memuat dua baris, bukan satu baris yang dipotong di ujung: kalimat
seperti "menyusun jawaban untuk Budi Santoso" kehilangan justru bagian yang
paling berguna kalau dipotong. Saat bertanya ke rekan, warnanya berganti.

Percakapan dari panel obrolan di dashboard juga terlihat. Itu jalur yang tidak
lewat mesin bot, jadi lapisan HTTP melaporkannya sendiri, dan sengaja diberi
kalimat yang berbeda: agen yang sedang menjawab operator memang tidak sedang
melayani siapa pun di WhatsApp. Percakapan petugas internal ikut terlihat
dengan kalimat yang sama seperti percakapan pelanggan.

## Apa yang ditampilkan, dan dari mana angkanya

| Yang terlihat | Asalnya |
| --- | --- |
| Nama dan model | tabel `agents` |
| Jumlah perangkat tersambung | tabel `devices`, kolom `status` |
| Balasan 24 jam | tabel `messages` dengan `source = 'ai'` pada perangkat agen itu |
| Layar monitor berkedip (sedang bekerja) | ada balasan bot dalam **15 menit** terakhir |
| Karyawan berdiri di papan tulis | proses belajar basis pengetahuan sedang berjalan |

Perangkat yang tidak punya agen sendiri ikut **agen bawaan**, persis seperti
yang dilakukan bot saat memilih persona. Kalau tidak ada agen bawaan,
perangkat itu tidak digantungkan ke siapa pun: menggantungkannya ke agen
pertama yang kebetulan ada akan menampilkan beban kerja yang bukan miliknya.

Yang **tidak** dihitung sebagai pekerjaan agen: pesan masuk, pesan manual
operator, balasan aturan kata kunci, pesan terjadwal, dan pesan lewat API.
Hanya `source = 'ai'`. Pesan dari perangkat yang sudah dihapus juga tidak
dihitung ke agen mana pun.

Jadi agen yang saklarnya nyala tapi tidak punya perangkat memang tidak
mengerjakan apa pun, dan layarnya tetap diam, bukan berkedip hanya karena
agennya aktif.

## Tiga dimensinya tanpa pustaka 3D

Dibangun dari transform CSS, bukan WebGL dan bukan three.js. Alasannya bukan
selera: seluruh frontend aplikasi ini ditulis tanpa satu pun dependensi,
asetnya ditanam ke dalam biner, dan menambah pustaka 3D berarti menambah
ratusan kilobita ke setiap deploy demi satu kartu.

Seluruh perabot disusun dari satu bentuk saja: kotak enam sisi yang ukurannya
datang dari tiga variabel CSS. Meja, kursi, monitor, dan badan orang memakai
aturan yang sama, jadi tidak ada ukuran yang ditulis dua kali. Tiap sisi
diberi lapisan terang atau gelap yang berbeda supaya bentuknya terbaca tanpa
cahaya sungguhan; tanpa itu kotak terlihat seperti tempelan datar.

Perspektif, kedalaman, dan urutan tumpuk diurus browser lewat
`transform-style: preserve-3d`, jadi tidak ada penyortiran kedalaman manual
yang bisa salah. Yang dibalik menghadap kamera hanya papan nama, karena ia
tulisan. Perabotnya tidak: itu memang geometri, dan membaliknya akan membuat
meja ikut berputar mengikuti kamera seperti stiker.

Meja berbaris dua kolom dan mundur ke belakang ruangan seiring jumlah agen.
Jarak antar baris dibuat lebar dengan sengaja: baris yang rapat membuat meja
belakang tertutup meja depan dan papan namanya saling tindih, dan itu justru
menghilangkan satu-satunya hal yang membuat ruangan terasa ruangan.

Tiga angka di bawah ini ditemukan dengan melihat hasilnya, bukan dihitung:
monitor sengaja dibuat pendek supaya kepala karyawan muncul di atasnya,
papan nama digantung dari sisi bawahnya supaya tumbuh ke atas dan tidak
menimpa kepala, dan seluruh adegan digeser turun karena isi ruangan berdiri
di atas lantai sehingga tanpa geseran itu separuh bawah kartu kosong.

## Cara memakainya

- **Seret** untuk memutar ruangan. Kemiringannya dibatasi antara 2 dan 48
  derajat supaya kamera tetap di dalam ruangan: terlalu rendah menembus
  lantai, terlalu tinggi menatap dari atas tembok.
- **Gulir** untuk memperbesar, antara 0,45 dan 1,6 kali.
- **Panah papan tuts** juga memutar, jadi panggungnya bisa dipakai tanpa
  tetikus. Tahan Shift untuk langkah lebih besar.
- **Putar ruangan** menyalakan dan mematikan rotasi otomatis. Yang menyetel sistemnya
  mengurangi gerakan mendapat panggung yang tidak berputar sejak awal.
- **Layar penuh** memakai CSS, bukan Fullscreen API, supaya elemennya tetap di
  dalam dokumen dan panel obrolan, fokus papan tuts, serta modal aplikasi
  tetap bekerja seperti biasa. Escape keluar darinya.

Ruangannya `aria-hidden`. Yang dibaca pembaca layar adalah **daftar teks di
bawahnya**, yang memuat angka yang sama dan tombol Obrol untuk tiap agen. Jadi
visualisasi ini tambahan, bukan satu-satunya jalan ke informasinya, dan
halaman tetap berguna kalau transform 3D tidak didukung.

## Apa yang sedang dikerjakan tiap agen

Di bawah nama tiap karyawan ada satu baris yang menyebut langkah yang sedang
ia kerjakan: membaca pesan, memeriksa status koneksi, bertanya ke rekan,
menyusun jawaban, mengirim balasan. Saat diam, barisnya kosong — baris yang
selalu terisi membuat meja yang benar-benar sibuk tidak menonjol, padahal itu
yang dicari mata.

Langkah bertanya ke rekan diberi warna berbeda dan layar monitornya berubah
warna, karena itu satu-satunya langkah yang melibatkan meja lain.

Belajar juga terlihat: saat proses pembelajaran basis pengetahuan berjalan, ia
ditandai pada **agen bawaan** dan karyawannya berjalan ke papan tulis. Prosesnya
memang bukan milik satu agen tertentu, ia berjalan untuk seluruh basis, jadi
yang ditandai adalah persona yang paling mungkin memakai hasilnya.

Keadaan ini **tidak disimpan ke database**. Ia keadaan sesaat yang hanya
berguna selama ia terjadi, dan menuliskannya ke tabel berarti menumbuhkan
baris yang tidak dibaca siapa pun satu jam kemudian. Jadi: satu peta kecil di
memori mesin bot, ditambah siaran langsung lewat WebSocket. Hilang saat
layanan dimulai ulang, dan itu benar, karena tidak ada agen yang sedang
mengerjakan apa pun tepat setelah proses dimulai ulang.

Halaman yang baru dibuka mendapat keadaan terakhir sekaligus lewat
`GET /api/agents/stage`, jadi ruangan tidak kosong sampai siaran berikutnya
datang.

Nama alat tidak ditampilkan apa adanya. `status_koneksi_pelanggan` tidak
berarti apa-apa bagi orang yang hanya ingin tahu agennya sedang apa, jadi ia
diterjemahkan menjadi "memeriksa status koneksi". Alat yang belum dipetakan
tetap terbaca, garis bawahnya diganti spasi.

## Agen bertanya kepada agen lain

Agen yang menghadapi pertanyaan di luar bidangnya bisa bertanya kepada rekan
sesama agen lewat alat `tanya_rekan`, lalu menyampaikan jawabannya dengan
bahasanya sendiri. Alasannya sama dengan alasan orang bertanya ke rekan
sebelah: menebak di wilayah orang lain adalah cara paling cepat memberi
jawaban salah dengan percaya diri.

Empat pagar, dan tidak satu pun boleh dilepas tanpa memikirkan ulang
seluruhnya:

1. **Rekan tidak menerima riwayat percakapan pelanggan.** Ia hanya menerima
   kalimat pertanyaan yang ditulis agen penanya. Tanpa ini, konsultasi menjadi
   jalan memindahkan data pelanggan ke persona yang tidak berhak membacanya.
   Promptnya juga melarang menyertakan nama, nomor, atau alamat pelanggan.
2. **Rekan tidak diberi alat apa pun.** Ia menjawab dari pengetahuan
   personanya saja.
3. **Tidak ada rekursi.** Karena tidak ada alat di langkah dua, rekan yang
   ditanya tidak bisa bertanya lagi.
4. **Dua konsultasi per giliran.** Dua agen yang saling bertanya akan
   menghabiskan kuota AI tanpa seorang pun menyadarinya.

Nama rekan yang tidak cocok dijawab dengan daftar yang benar, bukan ditebak ke
rekan terdekat: menebak berarti pertanyaan bidang teknis bisa mendarat di
persona penagihan tanpa ada yang tahu. Agen yang tidak punya rekan aktif tidak
diberi alat ini sama sekali.

## Bertanya saat tidak paham

Promptnya memberi dua jalan yang berbeda, karena keduanya sering tertukar:

- Pertanyaan pelanggan yang **kurang jelas** dijawab dengan satu pertanyaan
  balik yang pendek, bukan dengan dua kemungkinan jawaban sekaligus.
- Pertanyaan yang **jelas tapi di luar bidangnya** dibawa ke rekan lewat
  `tanya_rekan`.

Kalau setelah bertanya pun belum pasti, agen diminta mengatakan terus terang
bagian mana yang belum pasti dan menawarkan pemeriksaan oleh orang. Jawaban
jujur yang belum lengkap lebih baik daripada jawaban lengkap yang salah.
Eskalasi ke supervisor manusia tetap ada seperti sebelumnya.

## Mengobrol dengan satu agen

Klik satu karyawan, atau tombol Obrol di daftar. Panel obrolan muncul di
dalam ruangan, jadi ia ikut terlihat saat ruangannya dibuka layar penuh.

Dua batas yang dijaga di sisi server, bukan dipercayakan ke halaman:

1. **Persona SELALU dari database.** Klien mengirim riwayat percakapan, bukan
   instruksi sistem. Giliran ber-peran `system` yang dikirim klien diturunkan
   menjadi `user`, tidak dipakai sebagai persona dan tidak dibuang diam-diam.
   Kalau instruksi sistem boleh datang dari klien, persona yang sudah disetel
   jadi hiasan dan siapa pun yang bisa membuka dashboard bisa membuat agen
   mengatakan apa saja.
2. **Tidak ada pesan WhatsApp yang terkirim.** Ini ruang coba untuk operator:
   tidak ada perangkat yang disentuh, dan tidak ada pesan yang tersimpan ke
   tabel `messages`. Panel obrolannya mengatakan itu di bawah kolom tulis.

Model, temperature, dan max_tokens juga diambil dari agen itu, bukan dari
setelan AI umum. Riwayat dipotong ke `history_limit` milik agen, dihitung dari
giliran terbaru, dengan batas keras 40 giliran di atasnya supaya satu
permintaan tidak bisa dibuat sebesar apa pun oleh klien.

Agen nonaktif ditolak dengan alasannya. Tanpa API key terisi, tombol tulisnya
tidak muncul dan panel mengatakan AI belum dikonfigurasi, bukan menampilkan
tombol yang pasti gagal.

Percakapannya bertahan selama halaman terbuka, per agen, dan hilang saat
halaman dimuat ulang. Tidak ada yang tersimpan ke database.

## Endpoint

| Endpoint | Isi |
| --- | --- |
| `GET /api/agents/stage` | setiap agen, perangkatnya, dan bebannya, plus `ai_ready` |
| `POST /api/agents/{id}/chat` | satu giliran percakapan dengan agen itu |

Ujinya ada di `internal/store/agent_stage_test.go` untuk angkanya,
`internal/httpapi/agent_stage_test.go` untuk batas endpoint obrolan, dan
`internal/bot/agent_consult_test.go` untuk pagar konsultasi antar agen serta
pencatatan langkah kerja.

## Tugas berkala per agen

Agen bisa diberi tugas berkala lewat **Agen AI › tambah atau ubah agen**.
Kunci tugasnya ditentukan kode, bukan diketik operator: tugas di sini adalah
pekerjaan yang benar-benar dijalankan terhadap data nyata, dan teks bebas
hanya akan menjadi hiasan di prompt yang tidak mengerjakan apa pun. Kunci yang
tidak dikenal ditolak dengan pesan, bukan disimpan diam-diam.

### Cek status isolir

Memastikan pelanggan yang statusnya isolir memang sudah terputus. Untuk tiap
pelanggan yang dikenal, tugas ini menanyakan status layanan dan keadaan sesi
ke billing, lalu melaporkan yang berstatus isolir tetapi sesinya **masih
online**. Hasilnya muncul di gelembung agen pemegang tugas dan di log.

Jalannya tiap 30 menit, maksimal 40 pelanggan per putaran, dan hanya kalau ada
agen aktif yang memegangnya. Tanpa pemegang, tidak ada putaran sama sekali.
Pelanggan yang tidak bisa dibaca billing tidak pernah dihitung sebagai temuan.

**Batas yang perlu diketahui:** yang bisa didaftar aplikasi ini hanyalah
pelanggan yang pernah dikenali lewat percakapan, karena gerbang billing tidak
punya alat yang mengembalikan daftar pelanggan berstatus isolir. Jadi ini
pemeriksaan atas pelanggan yang kita kenal, bukan sapuan menyeluruh. Sapuan
menyeluruh butuh satu alat baru di sisi billing, mengikuti pola yang sama
dengan `tiket_petugas`.

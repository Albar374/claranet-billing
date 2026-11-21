# Ingatan percakapan

Tanpa fitur ini bot hanya melihat 12 pesan terakhir. Pelanggan yang chat
kemarin mulai dari nol dan harus menjelaskan masalahnya lagi dari awal.

Dengan fitur ini bot membawa dua hal ke percakapan berikutnya: **ringkasan
berjalan** dan **beberapa catatan bernama**. Keduanya per chat, hanya chat
pribadi, dan bisa dibaca, dikoreksi, serta dihapus operator dari halaman Inbox.

## Dua bentuk, dengan alasan yang berbeda

| | Ringkasan | Catatan (fakta) |
|---|---|---|
| Isi | Prosa, maksimal 6 kalimat | `kunci: nilai`, satu baris |
| Penulis | Model | Model, atau operator |
| Bisa salah? | Ya — ini tulisan model | Ya, tapi kelihatan dan bisa dikoreksi satu-satu |
| Batas | 1500 karakter | 12 catatan per chat, 160 karakter per catatan |

Ringkasan **dilipat, bukan ditumpuk**. Setiap kali dijalankan, model membaca
ringkasan lama ditambah pesan-pesan baru, lalu **menggantikan** ringkasan itu.
Jadi biaya prompt tetap sama entah chat itu berumur sehari atau setahun;
transkrip lengkapnya tetap utuh di database.

Catatan yang ditulis operator **tidak bisa ditimpa model**. Tanpa aturan itu,
koreksi manusia bertahan sampai lipatan berikutnya lalu berubah sendiri kembali
ke versi model — cara tercepat membuat seluruh panel tidak bisa dipercaya.
Operator bisa menyerahkan kunci itu kembali ke bot dengan menghapus catatannya.
Menghapus tetap boleh dilakukan model, supaya catatan operator yang sudah
kedaluwarsa masih bisa pensiun.

Kunci catatan adalah daftar tertutup: `nama_panggilan`, `paket`, `lokasi`,
`perangkat`, `keluhan`, `tiket`, `preferensi`, `janji`. Model tidak boleh
mengarang kunci baru — kalau boleh, daftar catatan akan penuh dengan sinonim
dari satu ide yang sama. Formulir di dashboard memakai daftar yang sama persis,
diambil dari server, supaya tidak ada dua kosakata yang berjalan sendiri.

## Kapan ditulis

Otomatis, **setelah** balasan terkirim, di goroutine terpisah: pelanggan tidak
pernah menunggu pekerjaan ini, dan kunci per-chat tidak ditahan selamanya.
Pemicunya adalah jumlah pesan baru sejak lipatan terakhir — default 20, diatur
di `ai.memory_every`. Satu lipatan = satu panggilan AI tambahan, jadi angka itu
adalah tombol biayanya.

Chat yang dijawab manual oleh operator tidak pernah memicu lipatan otomatis,
karena yang memicu adalah balasan bot. Untuk itu ada tombol **Perbarui
sekarang** di panel Ingatan.

## Yang sengaja TIDAK pernah diingat

- **Nominal tagihan, ID pelanggan, nomor rekening/kartu, NIK, nomor telepon.**
  Dilarang di prompt peringkas, **dan** dibersihkan di kode (`scrubMemory`)
  sebelum disimpan: angka panjang jadi `[nomor]`, nominal rupiah jadi
  `[nominal]`. Prompt itu permintaan, bukan jaminan — dan kegagalan di sini
  bukan kalimat yang janggal, melainkan nominal tagihan yang dibacakan kepada
  siapa pun yang memegang HP itu setelah jendela verifikasi tutup.
- **Hal di luar batas tugas bot** (`bot.scope`). Peringkas diberi batas yang
  sama dengan penjaga ruang lingkup, jadi ingatan tidak bisa mulai
  mengumpulkan catatan tentang hal yang bahkan tidak boleh dibahas bot.
- **Isi chat grup.** Grup dibaca semua anggotanya; tidak ada ingatan untuk
  grup, dan panel Ingatan disembunyikan di sana.

## Ingatan bukan pengganti verifikasi

Ikatan nomor WhatsApp ke ID pelanggan tetap berlaku 1 jam. Setelah lewat, bot
boleh mengingat bahwa pernah ada keluhan koneksi, tapi **wajib meminta ID
pelanggan lagi** sebelum menyebut data akun. Aturan itu ada di blok ingatan
yang dikirim ke model pada setiap balasan, bersama dua aturan lain yang lahir
dari cara ingatan biasanya rusak: catatan dibacakan seolah ucapan pelanggan,
dan catatan lama dipakai sebagai kondisi sekarang.

## Alat `cari_riwayat`

Ringkasan membawa garis besarnya; alat ini untuk detail yang dibuang ringkasan
("nama WiFi yang saya sebut dulu"). Ia mencari di **satu chat saja** — chat id
diisi mesin, tidak pernah oleh model atau pelanggan, dan tidak ada versi yang
mencari lintas chat. Hasilnya maksimal 6 kutipan, masing-masing dipendekkan dan
dibersihkan dengan `scrubMemory` yang sama, karena angka di pesan lama adalah
satu-satunya hal di sana yang bisa dijawab seolah masih berlaku.

Alat ini hanya ditawarkan kalau jalur alat memang sudah aktif (billing
tersambung). Menawarkannya sendirian akan mengubah permintaan biasa menjadi
permintaan dengan tool-calling, dan jalur biasa harus tetap jalan di model atau
gateway yang tidak mendukung tool-calling sama sekali.

## Pengaturan

| Kunci | Default | Arti |
|---|---|---|
| `ai.memory` | `true` | Matikan untuk berhenti menulis ingatan baru. Catatan lama tetap bisa dibaca, dikoreksi, dan dihapus. |
| `ai.memory_every` | `20` | Jumlah pesan baru sebelum ringkasan dilipat ulang. Dibatasi 4–200. |

## Panel operator

Di halaman Inbox, buka panel **Detail chat** → bagian **Ingatan AI**:

- ringkasan beserta kapan terakhir diperbarui dan dari berapa pesan,
- catatan sebagai chip; tanda × menghapus satu catatan,
- formulir tambah/ubah catatan dengan daftar kunci dari server,
- **Perbarui sekarang** dan **Lupakan**.

**Lupakan** menghapus ringkasan dan semua catatan, **tidak** menghapus
pesannya. Transkrip adalah catatan tentang apa yang benar-benar dikatakan;
menghapusnya adalah tindakan lain dengan tombol lain.

## Penyimpanan

Dua tabel, bukan dua kolom di `chats`: daftar inbox memilih semua kolom chat
pada setiap pemuatan halaman dan mengirimnya ke browser, dan ringkasan itu
prosa — menaruhnya di sana berarti satu paragraf per chat masuk ke payload JSON
yang tidak menampilkannya.

```
chat_memory(chat_id PK, summary, upto_id, turns, updated_at)
chat_facts(chat_id, key, value, source, updated_at, PRIMARY KEY(chat_id,key))
```

`upto_id` adalah id pesan tertinggi yang sudah masuk ringkasan. Pesan yang
lebih baru tetap ikut apa adanya di prompt, jadi tidak ada yang hilang di
antara dua lipatan. Keduanya dikunci ke chat id dan tidak ke nomor telepon
maupun ID pelanggan: satu nomor bisa ada di grup dan di chat pribadi, dan
catatan dari grup akan terbaca saat menjawab yang pribadi. Menghapus perangkat
juga menghapus ingatan percakapan-percakapannya.

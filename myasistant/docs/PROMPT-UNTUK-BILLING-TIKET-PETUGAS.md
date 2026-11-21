# Permintaan ke sisi billing: alat `tiket_petugas`

> **SUDAH DIKERJAKAN pada 2026-10-31.** Alat ini terpasang di
> `app/Services/IntegrasiGateway.php` pada repo billing, bersama tiga peran
> baru (helpdesk, sales, admin). Dokumen ini disimpan sebagai riwayat
> permintaannya. Satu hal BERBEDA dari yang diminta di bawah: daftar tiket
> menggabungkan kedua perusahaan, bukan satu, karena petugas memang melayani
> dua-duanya. Rinciannya yang berlaku ada di `docs/integrasi-myasistant.md`
> pada repo billing.

Satu alat baru di gerbang integrasi MyAsistant. Ini satu-satunya bagian dari
fitur "petugas internal per peran" yang tidak bisa dikerjakan dari sisi
MyAsistant, karena data tiket ada di billing.

## Yang sudah siap di sisi MyAsistant

Nomor WhatsApp staf internal sekarang punya peran: `teknisi`, `helpdesk`,
`sales`, `admin`. Nama `tiket_petugas` sudah masuk daftar izin keempat peran
itu. Selama billing belum mengiklankannya, alat itu tidak muncul di katalog,
model tidak pernah melihatnya, dan tidak ada yang rusak. Begitu billing
mengiklankannya, ia langsung bisa dipakai tanpa perubahan di sisi ini.

Header yang dikirim MyAsistant pada setiap panggilan:

| Header | Isi |
| --- | --- |
| `X-Peran` | `teknisi`, `helpdesk`, `sales`, atau `admin` |
| `X-Pengirim` | nomor WhatsApp petugas, format `62xxxxxxxxxx` |
| `X-Service-Key` | kunci layanan seperti alat lain |

## Yang diminta

Tambahkan `tiket_petugas` ke `App\Services\IntegrasiGateway`.

**Aturan paling penting, dan alasan alat ini ada:** siapa pemilik tiketnya
ditentukan dari `X-Pengirim`, **bukan** dari argumen. Model yang sedang bicara
dengan satu petugas bisa menuliskan nama atau nomor petugas lain di argumen,
dan kalau billing menuruti argumen itu, satu petugas bisa membaca beban kerja
seluruh tim hanya dengan menyebut nama orang. Jadi parameter alat ini tidak
boleh memuat identitas petugas sama sekali.

Parameter yang boleh ada, semuanya opsional dan hanya menyaring milik sendiri:

```json
{
  "type": "object",
  "properties": {
    "status": {"type": "string", "description": "Opsional: saring status, mis. terbuka, proses, selesai"},
    "limit":  {"type": "integer", "description": "Opsional: jumlah maksimum tiket, bawaan 10"}
  }
}
```

Jawaban yang diharapkan, ringkas dan siap dibacakan:

```json
{
  "petugas": {"nama": "Andi Lapangan", "nomor": "628xxxxxxxxx"},
  "jumlah": 3,
  "tiket": [
    {
      "id": "TKT-1041",
      "status": "proses",
      "jenis": "gangguan",
      "pelanggan": {"customer_id": "PLG-007", "nama": "Budi"},
      "alamat_singkat": "Cibinong, Blok C",
      "dibuat": "2026-10-31 08:12",
      "janji": "2026-10-31 13:00",
      "catatan_terakhir": "Redaman jelek, perlu ganti patchcord"
    }
  ]
}
```

Catatan isi:

- Kalau nomor pengirim tidak terdaftar sebagai petugas di billing, jawab dengan
  `{"error":"Nomor ini tidak terdaftar sebagai petugas."}` dan status 200, bukan
  403: MyAsistant menyampaikan isinya ke model apa adanya, dan pesan itu lebih
  berguna daripada kegagalan transport.
- Jangan sertakan nomor HP pelanggan, data keuangan, atau koordinat di sini.
  Teknisi yang butuh lokasi memanggil `lokasi_pelanggan` dengan ID yang ada di
  daftar tiket ini, dan itu sudah lewat aturan verifikasinya sendiri.
- `alamat_singkat` cukup kelurahan atau blok, bukan alamat lengkap. Daftar tiket
  dibacakan sekaligus, jadi ia tidak boleh menjadi jalan membaca alamat banyak
  pelanggan dalam satu panggilan.

## Peran yang boleh memanggilnya

Keempat peran petugas. Isinya tetap sama: tiket milik pengirim sendiri. Untuk
`sales` daftarnya biasanya kosong, dan itu tidak masalah.

Jangan izinkan peran pelanggan memanggil alat ini. Pelanggan sudah punya
`tiket_saya`, yang terikat ke akun pelanggannya, bukan ke penugasan.

## Cara menguji sesudah terpasang

1. Di MyAsistant: **Pengaturan › Billing › Tes koneksi**. `tiket_petugas` akan
   muncul di daftar alat yang terbaca untuk peran petugas.
2. Dari nomor yang terdaftar di **Petugas**, kirim "tiket saya apa aja hari
   ini". Jawabannya harus memuat nomor tiket dan ID pelanggan.
3. Dari nomor petugas lain, tanyakan "tiket si Andi apa aja". Jawabannya harus
   tetap tiket milik penanya, bukan milik Andi. Kalau yang keluar tiket Andi,
   pemilik tiket masih diambil dari argumen dan itu harus diperbaiki.

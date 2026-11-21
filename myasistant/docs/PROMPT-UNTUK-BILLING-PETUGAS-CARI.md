# Permintaan ke sisi billing: endpoint `petugas/cari`

> **SUDAH DIKERJAKAN.** Endpoint `POST /api/integrasi/petugas/cari` terpasang di
> repo billing (`RGL/billing`): route di `routes/api.php`, `cariPetugas()` di
> `app/Http/Controllers/Api/IntegrasiController.php`, dan `petugasByPhone()` +
> `mapStaffRole()` di `app/Services/IntegrasiGateway.php`. Peran dipetakan dari
> role RBAC Spatie user (bukan dari X-Peran). Tes: `tests/Unit/MapStaffRoleTest.php`
> (lolos) dan empat tes di `tests/Feature/Integrasi/IntegrasiPeranPetugasTest.php`
> (butuh MySQL test DB). Dokumen ini disimpan sebagai riwayat permintaannya.
> Tinggal deploy repo billing ke servernya (mypandawa).

Satu endpoint baru di gerbang integrasi MyAsistant. Tujuannya: **MyAsistant
tidak perlu lagi mengetik ulang nomor WhatsApp petugas** ke tabel Petugas-nya
sendiri. Billing sudah tahu siapa petugas dari nomor teleponnya (dipakai alat
`tiket_petugas`), jadi cukup billing menjawab satu pertanyaan: *"nomor ini
petugas bukan, dan kalau iya perannya apa?"*

## Yang sudah siap di sisi MyAsistant

Sudah terpasang dan menunggu endpoint ini. Setiap pesan pribadi masuk,
MyAsistant memanggil `POST /api/integrasi/petugas/cari` lebih dulu untuk
menentukan apakah pengirim adalah petugas internal dan perannya. Selama billing
belum menyediakannya:

- Panggilan akan menerima **HTTP 404**, dan MyAsistant memperlakukannya sebagai
  "bukan petugas" — **tidak ada yang rusak**. Ia jatuh ke tabel Petugas lokal
  seperti sebelumnya.
- Begitu endpoint ini hidup, nomor petugas langsung dikenali tanpa input manual
  di MyAsistant, dan tabel lokal tinggal jadi cadangan (untuk kontraktor luar
  yang tidak ada di billing, atau saat billing mati).

Jawaban di-cache per nomor selama 5 menit, jadi satu petugas yang mengirim
beruntun hanya menimbulkan satu panggilan — perubahan peran di billing berlaku
sendiri dalam beberapa menit tanpa perlu restart.

## Yang diminta

Tambahkan `POST /api/integrasi/petugas/cari` ke `App\Services\IntegrasiGateway`
(atau controller integrasi yang sepadan).

**Header yang dikirim MyAsistant:**

| Header | Isi |
| --- | --- |
| `X-Service-Key` | kunci layanan seperti endpoint lain |
| `Content-Type` | `application/json` |

**Body permintaan:**

```json
{ "whatsapp": "628111222333" }
```

Nomor sudah dinormalkan ke format `62xxxxxxxxxx` oleh MyAsistant. Cari petugas
berdasarkan nomor ini, dengan cara yang **sama** dengan yang sudah dipakai
`tiket_petugas` untuk mencocokkan pengirim.

**Jawaban kalau nomor adalah petugas (HTTP 200):**

```json
{
  "ditemukan": true,
  "peran": "teknisi",
  "nama": "Andi Lapangan",
  "area": "Cibinong"
}
```

- `peran` wajib, salah satu dari: `teknisi`, `helpdesk`, `sales`, `admin`.
  Nilai lain/kosong akan dianggap `teknisi` oleh MyAsistant (peran paling
  sempit — salah ketik tidak boleh menaikkan hak akses).
- `nama` dipakai untuk baris konteks di prompt ("Teknisi: Andi Lapangan").
  Boleh dikosongkan.
- `area` opsional, ikut ditampilkan sebagai "(area Cibinong)".

**Jawaban kalau nomor BUKAN petugas (HTTP 200):**

```json
{ "ditemukan": false }
```

atau, kalau lebih mudah dari sisi billing, boleh juga:

```json
{ "error": "Nomor ini tidak terdaftar sebagai petugas." }
```

Keduanya diterima MyAsistant sebagai "bukan petugas". Jangan balas 403/404
untuk kasus ini — cukup `ditemukan: false` dengan status 200.

### Bentuk jawaban yang juga diterima

Supaya tidak memaksa satu bentuk, MyAsistant juga menerima pembungkus
`petugas` dan nama field Inggris:

```json
{ "petugas": { "role": "helpdesk", "name": "Rina", "area": "Pusat" } }
```

Prioritasnya: `ditemukan`/`found` (kalau ada) menentukan status; isi diambil
dari field datar atau dari objek `petugas`, mana saja yang terisi.

## Keamanan

- Nomor petugas diputuskan **dari body `whatsapp`**, yang berasal dari nomor
  pengirim WhatsApp sebenarnya — bukan dari argumen yang bisa dikarang model.
  Endpoint ini dipanggil oleh MyAsistant sendiri, bukan oleh model, jadi tidak
  ada risiko model menyebut nomor orang lain untuk menyamar.
- Jangan sertakan data sensitif apa pun di jawaban: cukup peran, nama, area.
  Tidak ada nomor pelanggan, keuangan, atau koordinat.

## Cara menguji sesudah terpasang

1. Dari nomor yang **terdaftar sebagai petugas** di billing (belum tentu ada di
   menu Petugas MyAsistant), kirim pesan ke bot. Bot harus menjawab dengan
   persona sesuai perannya (teknisi/helpdesk/sales/admin), bukan persona
   pelanggan — tanpa nomor itu pernah dimasukkan ke MyAsistant.
2. Ubah peran nomor itu di billing, tunggu maksimal 5 menit, kirim lagi:
   personanya ikut berubah.
3. Dari nomor pelanggan biasa, bot tetap melayani sebagai pelanggan
   (`ditemukan: false`).

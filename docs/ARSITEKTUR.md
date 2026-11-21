# Arsitektur: Mode Satu Perusahaan

Dokumen ini menjelaskan bagaimana fork ini mematikan arsitektur **dual-DB** aplikasi asli tanpa
membongkar ratusan file.

## Latar belakang

Aplikasi RGL Billing asli memakai pola multi-company "Opsi 2": **satu aplikasi, dua database**.

- `mysql` → Perusahaan A (default).
- `mysql_b` → Perusahaan B.
- `users.company_id`: `null` = staf bersama (teknisi/gudang/sales), `1` = admin A, `2` = admin B.
- Middleware `SetCompanyContext` menukar koneksi default berdasarkan user / query `?c=b`.
- Observer **mirror** menyalin data A→B (inventory, ODP, config bersama, user).
- Generator nomor (invoice/customer/ticket) menjamin unik **lintas kedua DB**.

Untuk Skynet, kita hanya butuh **satu perusahaan**. Daripada menghapus 96+ file yang saling terkait
(berisiko merusak fitur), kita **mengkolaps B→A** di beberapa titik fondasi lewat sebuah flag.

## Flag `APP_SINGLE_COMPANY`

```
.env                → APP_SINGLE_COMPANY=true
config/app.php      → 'single_company' => env('APP_SINGLE_COMPANY', false)
CompanyContext.php  → singleCompany() membaca config di atas
```

Saat `true`, perilaku berikut berubah:

### 1. Hanya satu koneksi aktif

```php
// app/Services/CompanyContext.php
public function allConnections(): array
{
    return self::singleCompany()
        ? [self::CONNECTION_A]              // ['mysql'] saja
        : [self::CONNECTION_A, self::CONNECTION_B];
}
```

Semua helper `CompanyMerge::collect/first/sum()` otomatis hanya mengiterasi satu koneksi →
**tidak ada penggandaan data** dari DB kedua.

### 2. Observer mirror A→B dilewati

Di `app/Providers/AppServiceProvider::boot()`, blok registrasi observer mirror dibungkus:

```php
if (!\App\Services\CompanyContext::singleCompany()) {
    User::observe(UserObserver::class);           // sync user ke B
    // InventoryMirrorObserver (×14 model)
    // OdpMirrorObserver
    // SharedConfigMirrorObserver (loop model config bersama)
}
```

**Kenapa wajib dilewati?** Bila B == A (database sama), observer mirror akan menulis balik ke baris
yang sama:

- `OdpMirrorObserver` meng-**NULL**-kan kolom FK saat menyalin → merusak baris sumber.
- `SharedConfigMirrorObserver` me-**re-id** baris → tabrakan / korupsi relasi.

> `IpPoolRadiusObserver` **tetap didaftarkan** (di luar guard) — itu sinkronisasi ke RADIUS,
> bukan mirror antar-perusahaan.

### 3. Koneksi `mysql_b` → database yang sama

```
DB_B_DATABASE=skynet_billing   # sama dengan DB_DATABASE
```

Sisa ±32 referensi literal `'mysql_b'` di kode (mis. `->on('mysql_b')`, aturan `exists:mysql_b.`)
tetap valid secara runtime karena menunjuk ke satu DB yang sama. Jadi tak perlu disentuh.

### 4. Nomor invoice tanpa kode perusahaan

```php
// app/Models/Invoice.php — companyPrefix()
if (\App\Services\CompanyContext::singleCompany()) {
    return $base . ($reseller ? '-RES' : '');   // INV-... / INV-RES-...
}
// mode dual: INV-PDW (A) / INV-PGT (B)
```

### 5. Tanpa badge perusahaan di UI

```php
// app/Services/CompanyMerge.php — companyBadge()
if (CompanyContext::singleCompany()) {
    return '';     // tidak ada badge "A"/"B" di portal bersama
}
```

### 6. Tombol switch perusahaan tersembunyi

Semua user seed dibuat dengan `can_switch_company = false`, sehingga tombol ganti perusahaan di
navbar otomatis tak muncul.

## Gotcha fresh-install

Dua hal yang khusus muncul di DB kosong (sudah di-patch di fork ini):

1. **`routes/console.php`** membaca tabel `settings` saat **registrasi jadwal** setiap boot artisan.
   Di DB kosong ini membuat `migrate` crash. Fix: guard di atas — `return` lebih awal bila
   `!Schema::hasTable('settings')`.
2. **Auto-seed** di `AppServiceProvider` hanya jalan bila `settings == 0`, padahal migrasi data
   mengisi sebagian `settings` lebih dulu → seed ter-skip. Karena itu jalankan `make seed` manual
   sekali (idempoten, `insertOrIgnore`).

## Titik perubahan (ringkas)

| File | Perubahan |
|------|-----------|
| `config/app.php` | tambah key `single_company` |
| `app/Services/CompanyContext.php` | `singleCompany()` + `allConnections()` conditional |
| `app/Providers/AppServiceProvider.php` | bungkus observer mirror dengan guard |
| `app/Models/Invoice.php` | `companyPrefix()` tanpa kode PDW/PGT |
| `app/Services/CompanyMerge.php` | `companyBadge()` kosong |
| `routes/console.php` | guard `Schema::hasTable('settings')` |

Enam titik ini adalah **satu-satunya** sentuhan kode. Semua modul lain berjalan apa adanya.

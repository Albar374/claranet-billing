---
name: rgl-billing
description: Konteks & konvensi aplikasi RGL Billing (billing ISP, Laravel 12, dual-DB multi-company). Gunakan setiap kali bekerja di repo ini — untuk memahami domain, arsitektur, gaya kerja user (perintah ringkas Bahasa Indonesia), dan langkah aman saat menambah/mengubah fitur.
---

# RGL Billing — Skill Konteks Proyek

Aplikasi billing untuk ISP (internet provider): tagihan, paket, tiket gangguan, inventory,
monitoring jaringan, portal staff & pelanggan, reseller, WhatsApp gateway.
Stack: **Laravel 12.54 / PHP 8.2 · MySQL (MAMP, port 8889) · Blade + Tailwind + Alpine + FontAwesome ·
Spatie Permission · Sanctum · DOKU payment**. Tidak ada CLAUDE.md — konteks ada di sini + memori.

## 0. Cara membaca perintah user (PENTING)
User menulis **ringkas, Bahasa Indonesia, sering tanpa detail teknis**. Tugas Anda menerjemahkannya
ke aksi konkret memakai konteks proyek ini. Pedoman:
- **Balas dalam Bahasa Indonesia.** Komentar kode juga Bahasa Indonesia (ikuti gaya file sekitar).
- Perintah seperti "tambah X", "perbaiki Y", "buat halaman Z" → langsung kerjakan dengan konvensi
  yang sudah ada; jangan banyak bertanya kalau ada default yang jelas. Tanya hanya bila keputusan
  benar-benar milik user (mis. logika bisnis tarif, hak akses role).
- Kata yang sering muncul: *pelanggan*=customer, *tagihan*=invoice, *paket*=package, *tiket*=ticket,
  *gangguan*=complaint, *gudang*=warehouse/inventory, *teknisi*=technician, *isolir/isolasi*=suspend,
  *kemitraan/reseller*=partner, *perusahaan A/B*=dua DB (lihat §2).
- Bila user menyebut "perusahaan B", "DB B", "company B" → ini fitur dual-DB; baca §2 sebelum koding.
- Setelah perubahan signifikan, **perbarui memori proyek** (lihat §6) agar sesi berikutnya paham.

## 1. Peta modul (di mana mencari sesuatu)
- **Billing**: `Customer`, `Invoice`/`InvoiceItem`, `Payment`, `Package`, `ManualInvoice*`.
  Nomor invoice/customer/ticket di-generate unik **lintas kedua DB**.
- **Ticketing**: `Ticket`, `TicketProgress`, `RelocationTicket`, `DismantleTicket`, `ComplaintType`, `RepairType`.
- **Inventory/Gudang**: `Inventory*`, `ItemRequest*`, `UserItemHolding`, `Warehouse`, `GudangPortalController`.
- **Network/Monitoring**: `MikrotikController`, `MonitoringController`, `OnuMonitorController`,
  `GenieacsController`, `Olt/Odc/Odp/Pop/IpPool/Vlan/PppoeProfile`.
- **Reseller/Kemitraan**: `Reseller*`, `Kemitraan*`, `ResellerWithdrawal`, komisi.
- **Portal** (controller `*PortalController`): Teknisi, Gudang, Sales, Reseller, Pelanggan (web + API Android).
- **Notifikasi**: `Whatsapp*`, `Qiscus*`, `Waba*`, `StaffNotification`, FCM.
- **Service** di `app/Services/`, **Observer** di `app/Observers/` (side-effect: sync DB B, audit, mirror).
- Route admin/web di `routes/web.php`; API mobile di `routes/api.php`; cron/console di `routes/console.php`.

## 2. Arsitektur dual-DB (multi-company "Opsi 2") — WAJIB DIINGAT
Satu aplikasi, dua database: `mysql` (Perusahaan A, default) & `mysql_b` (Perusahaan B).
- `users.company_id`: `null`=shared staff (teknisi/gudang/sales), `1`=admin A, `2`=admin B.
- `User`, `Setting`, model WhatsApp/notifikasi, inventory, Spatie `Role`/`Permission` **di-pin ke `mysql`**.
- `SetCompanyContext` middleware switch koneksi default by `user.company_id` (+ `?c=b` untuk shared staff).
- Helper `CompanyMerge` untuk gabung data dua DB di portal shared. `CompanyContext` singleton.
- Aturan validasi `exists:` untuk tabel inventory **wajib prefix `mysql.`**.
- Saat menulis fitur yang menyentuh DB: tanyakan pada diri sendiri "data ini di DB mana, perlu mirror/pin?".
- Detail lengkap & daftar gotcha ada di memori `project-multi-company`. **Baca itu sebelum kerja dual-DB.**

## 3. Audit log (system_logs) — fitur aktif
- Catat aktivitas via `App\Services\ActivityLogger` (static, silent-fail):
  `log()`, `logModelChange()`, `logLogin()`, `logLogout()`, `logError()`, `logWarning()`.
- Auto-audit CRUD: daftarkan model ke array `$auditable` di `AppServiceProvider::boot()` →
  pakai `AuditableObserver` (update hanya catat field dirty; field sensitif disensor).
- Halaman "Log Sistem" (`logs.index/show/purge`) Developer-only. Detail di memori `project-audit-log`.

## 4. Konvensi koding
- Ikuti pola file sekitar: controller bisa gemuk, logic berat → `app/Services/`, side-effect → Observer.
- RBAC Spatie; route sensitif dijaga middleware role (Developer/admin) di `routes/web.php`.
- View Blade + Tailwind + Alpine; ikon FontAwesome (`fa-*`). Menu sidebar di `resources/views/layouts/app.blade.php`.
- Jangan buat file/abstraksi baru bila ada yang bisa dipakai ulang. Pertahankan gaya & Bahasa Indonesia.

## 5. Perintah/operasi umum
- `php artisan migrate` — `AppServiceProvider::autoMigrate()` otomatis migrasi ke **kedua DB**.
- Setelah ubah config/permission di produksi: **`php artisan config:clear`** (wajib).
- Custom artisan: `app:setup-company-b`, `app:sync-shared-staff`, `app:mirror-inventory-to-b`.
- Commit/push **hanya bila user minta**. Branch utama `main`. Co-author footer Claude di commit.

## 6. Workflow tiap perubahan (yang diminta user)
1. Pahami perintah ringkas → petakan ke modul (§1) & cek apakah kena dual-DB (§2) / audit (§3).
2. Kerjakan dengan konvensi (§4); jalankan/verifikasi bila relevan.
3. **Perbarui memori** di `…/memory/`: edit memori proyek terkait atau buat baru + daftarkan di `MEMORY.md`.
   Simpan hanya yang non-obvious (keputusan desain, gotcha lintas-DB), bukan yang sudah jelas dari kode.
4. Laporkan hasil singkat dalam Bahasa Indonesia.

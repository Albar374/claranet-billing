# Halaman Isolir Static

Halaman isolir berdiri sendiri (HTML + CSS murni) — tanpa PHP, tanpa Laravel,
tanpa database. Bisa di-host di **shared hosting** biasa, **Cloudflare Pages**,
**Netlify**, **Vercel**, **GitHub Pages**, atau server statis manapun.

## Isi Folder

```
isolir/
├── index.html      Halaman utama (struktur)
├── style.css       Styling
├── logo.png        (opsional) Logo perusahaan — ganti dengan logo Anda
└── favicon.ico     (opsional) Icon tab browser
```

## Customize

Edit `index.html` untuk mengganti:

| Yang diganti | Lokasi |
|---|---|
| **Logo** | Taruh file `logo.png` di folder ini |
| **Judul / subjudul header** | `<h1>` dan `<p>` di blok `.header-inner` |
| **Tombol "Login Portal Pelanggan"** | URL `https://mybilling.pgt.net.id/pelanggan-login` |
| **Nomor WhatsApp CS** | `https://wa.me/6281234567890` (ganti angka) |
| **Telepon, Email, Jam Operasional** | Blok `.contact-info` |
| **Nama perusahaan di footer** | Teks di dalam `<footer>` |
| **Warna tema merah** | Cari `#dc2626` & `#991b1b` di `style.css` |

Tidak perlu rebuild — refresh browser saja.

## Deploy ke Subdomain `isolir.pgt.net.id`

### Pilihan 1: aaPanel (server sendiri)

1. Buka aaPanel → **Website** → **Add Site**
2. Isi:
   - Domain: `isolir.pgt.net.id`
   - Document Root: `/www/wwwroot/isolir/` (buat folder baru, jangan campur sama Laravel)
   - PHP Version: pilih **Static** (tidak butuh PHP)
3. Submit. Lalu upload semua file folder `isolir/` ke `/www/wwwroot/isolir/`
4. Tab **SSL** → Let's Encrypt → Apply

### Pilihan 2: Cloudflare Pages (gratis, paling cepat)

1. Push folder `isolir/` ke repo GitHub (publik atau privat)
2. Buka [pages.cloudflare.com](https://pages.cloudflare.com) → **Create Project**
3. Pilih repo → Build settings: kosongkan semua (no build)
4. Publish folder: `/`
5. Custom domain → `isolir.pgt.net.id`
6. Selesai. HTTPS otomatis.

### Pilihan 3: Netlify (gratis, drag-drop)

1. Buka [app.netlify.com](https://app.netlify.com)
2. Drag folder `isolir/` ke area "drop your site folder"
3. Domain Settings → Add custom domain → `isolir.pgt.net.id`
4. Selesai.

### Pilihan 4: Subdirektori di Server Lain

Cukup salin folder `isolir/` ke server web manapun, taruh di document root atau
subfolder, akses lewat URL biasa. Tidak ada syarat khusus.

## DNS

Buat A record di registrar domain:

```
isolir.pgt.net.id  →  A  →  <IP server>
```

Untuk Cloudflare Pages, pakai CNAME ke domain `*.pages.dev` yang diberikan.

## Update Mikrotik

Di portal admin → **Mikrotik → Konfigurasi Mikrotik**, URL isolir sudah otomatis
mengarah ke `https://isolir.pgt.net.id`. Salin command ke setiap router yang
sudah terkonfigurasi.

## Cara Kerja

1. Pelanggan yang menunggak → MikroTik ubah profile PPPoE-nya ke `ISOLIR`
2. Profile `ISOLIR` punya redirect rule: semua HTTP request diarahkan ke `isolir.pgt.net.id`
3. Pelanggan buka browser → otomatis muncul halaman ini
4. Klik **Login Portal Pelanggan** → masuk ke `mybilling.pgt.net.id/pelanggan-login`
5. Login → lihat tagihan → bayar → MikroTik otomatis aktifkan layanan kembali

Halaman ini hanya berperan sebagai **notifikasi visual**. Logika billing tetap di
Laravel app. Data pelanggan tidak ditampilkan di halaman ini (alasan privasi:
URL bisa di-share, jadi tidak boleh menampilkan info pribadi).

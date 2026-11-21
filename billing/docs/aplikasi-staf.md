# API Aplikasi Android Staf (MySkynet)

Aplikasi native `android-staff/` (root repo) untuk semua akun billing: **Portal Teknisi**, **Absensi Saya**, **HR Management**,
serta **Menu billing web** lengkap sesuai role (tab Menu).
Aplikasi pelanggan tetap terpisah (`/api/pelanggan`).

## Autentikasi
- `POST /api/staff/login` — `{login, password, device?}`; `login` = username atau email akun billing.
  Batas 5 percobaan / 2 menit per IP+login (sama dengan login web). Login baru mencabut token aplikasi lama (satu perangkat per akun).
  Balasan: `{token, user, features:{teknisi, absensi, hr, approval, menu}, hr:{leaves, leaves_edit, employees, records}}`.
  Akun tanpa satu pun fitur → 403 tanpa token (akun billing yang punya menu web — termasuk reseller — selalu boleh masuk).
- Semua endpoint lain memakai header `Authorization: Bearer <token>` dan middleware `staff.user`
  (token wajib milik `App\Models\User` aktif — token pelanggan ditolak; user dinonaktifkan → 401 & token dihapus).
- `GET /api/staff/me`, `POST /api/staff/logout`.
- `POST /api/staff/password` — `{current_password, password, password_confirmation}` (min 8, harus beda dari password lama;
  batas 10/menit + 5 salah / 5 menit). Berhasil → token lain & semua sesi web user dikeluarkan, token yang dipakai tetap aktif.
  Ganti password dari Profil web juga mencabut semua token aplikasi (aplikasi kembali ke layar login).
- `GET /api/staff/app-version` (publik) — versi APK terbaru dari `public/downloads/myskynet.json`:
  `{version_code, version_name, min_version_code, notes, sha256, size, download_path}`; 404 bila APK belum ada. Dipakai auto-update aplikasi.

## Fitur & hak akses
| Fitur | Syarat |
|---|---|
| `teknisi` | role teknisi / portal teknisi / developer → memakai endpoint `/api/teknisi/*` yang sudah ada |
| `absensi` | `AbsensiService::isEligible` (role wajib absen) dan profil karyawan tidak dibebaskan |
| `hr` | permission menu `absensi.index` atau `absensi.leaves.index` (aturan sama dengan `CheckMenuAccess`) |
| `menu` | punya ≥1 item menu billing web (`WebMenu::forApp`) |
| `approval` | koordinator (KETUA/WAKIL), HR (`absensi.leaves.index.edit`), Finance (`absensi.reimbursements.index.edit`) atau developer/Administrator |
| `payslip` | punya profil karyawan (`HrAccess::employeeOf`) dan tabel `hr_payslips` ada — hanya di `mePayload`, tidak membuka akses login |

Persetujuan izin butuh `absensi.leaves.index.edit` (akses Edit menu Izin & Cuti).

## Menu billing web di aplikasi
Mulai MySkynet 1.3.0 hampir semua menu dibuka **native** lewat mesin modul (`/api/staff/m`, lihat
`docs/app-native-engine.md`): item menu ber-`native` → layar daftar/detail/form native; tulis data tetap lewat route web
asli (validasi, layanan, log, notifikasi identik). Mulai 1.4.0 menu non-daftar (dashboard, grafik,
peta pelanggan/jaringan/lokasi absensi, monitor PPPoE/IP static/GenieACS/RADIUS, template, profil) juga native sebagai
**halaman native** (`native_page`, blok statistik/grafik/tabel/peta/konsol — lihat `docs/app-native-engine.md`), dan ekspor/
backup diunduh langsung ke HP. WebView hanya cadangan untuk menu baru yang belum punya modul/halaman.

Mulai 1.5.0 tampilan aplikasi memakai **design system bergaya Tamagui** (Compose native, bukan dependency): token warna/
spasi/radius/tipografi dari Tamagui v5 (terang & gelap, kontras ≥4.5:1) dan komponen `Tg*` di
`android-staff/app/src/main/java/id/pgt/staff/ui/ds/` (lihat `README.md` di sana). Fitur, API dan alur tidak berubah.
Mulai 1.6.0 tampilan **premium**: font Plus Jakarta Sans (judul) + Inter (isi) berlisensi OFL, bayangan berlapis, kartu
kaca, bottom nav melayang, dan animasi/3D native di `ui/ds/motion/` (tilt, flip, parallax, angka bergulir, grafik
beranimasi, latar aurora). Semua efek otomatis mati bila "Hapus animasi" aktif di setelan Android.

Isi sidebar web didefinisikan **satu kali** di `app/Support/WebMenu.php` (`admin()`, `staffPortal()`, `reseller()`); layout
`layouts.app`, `layouts.staff-portal`, `layouts.reseller-portal` dan aplikasi membaca sumber yang sama — tambah/ubah menu di sana saja.
- `GET /api/staff/menu` → `{layout, home, sections:[{key, label, icon, items:[{key, route, label, icon, path} | {key, label, icon, children:[…]}]}]}`.
  Layout dipilih seperti login web (reseller / portal teknisi·gudang·sales / admin) dan item admin disaring dengan aturan sidebar
  (developer bypass / Administrator / permission menu / `always_visible`). Ubah permission role → menu web & aplikasi ikut berubah.
- `POST /api/staff/web-session {path?}` → `{url, path:"/app/sso/<token>", expires_in:120}` — tiket sekali-pakai (cache 2 menit).
  Aplikasi membuka `<server>/app/sso/<token>` di WebView → login sesi web tanpa halaman `/login` (tanpa captcha/Turnstile) →
  redirect ke `path` (hanya path relatif; URL luar / `//` / `\` diabaikan → beranda role). Throttle 60/menit (`staff-web`).
- Sesi dari SSO ditandai `session('in_app')` → `partials/in-app` menyembunyikan sidebar, header & bottom-nav web (navigasi milik
  aplikasi). Hak akses halaman tetap `CheckMenuAccess`/portal seperti web; lock screen PIN & gerbang lokasi tetap berlaku.
  Bila WebView kembali ke `/login` (sesi habis / lock screen salah 3×) aplikasi meminta tiket baru otomatis.

## Absensi saya — `/api/staff/absen`
| Metode | Path | Keterangan |
|---|---|---|
| GET | `/` | ringkasan: karyawan, shift, kantor, status hari ini (`next_type`), statistik bulan, konfigurasi, `schedule` (jadwal 7 hari, `day_off`) |
| POST | `/scan` | sama dengan web `absen.scan.store` (descriptor 128, liveness, GPS, `location_captured_at` ms) |
| POST | `/rekam-wajah` | rekam wajah pertama (jika `absensi_self_enroll`=1); rekam ulang lewat admin |
| GET | `/riwayat?month=YYYY-MM` | per hari: check-in & check-out |
| GET | `/izin/jenis`, `/izin?status=` | jenis & daftar pengajuan |
| POST | `/izin` | multipart; `attachment` opsional (jpg/png/webp/pdf ≤ 5 MB) |
| GET | `/izin/{id}/lampiran` | unduh lampiran milik sendiri |
| DELETE | `/izin/{id}` | batalkan pengajuan PENDING |

Wajah dihitung di aplikasi dengan **face-api.js yang sama dengan web** (disalin dari `public/vendor/face-api` saat build),
descriptor model `face-api-js-v1` — wajah yang direkam di web berlaku di aplikasi dan sebaliknya.
Liveness di aplikasi: ML Kit (wajah di bingkai → kedip → toleh kepala), satu wajah yang sama sepanjang proses.

## HR — `/api/staff/hr`
`GET /` ringkasan hari ini + live feed + belum absen · `GET /absensi?date=` · `GET /karyawan?q=` ·
`GET /izin?status=` · `POST /izin/{id}/review` `{action: APPROVE|REJECT, notes?, rejection_reason?}` · `GET /izin/{id}/lampiran`.

Review memakai `AbsensiService::reviewLeave` (update bersyarat `status=PENDING`), jadi review ganda web + aplikasi tidak terproses dua kali.

## Jadwal shift
Admin: menu **Absensi → Jadwal Shift** (`/absensi/jadwal`, permission `absensi.schedules.index` + `.edit`).
Urutan sumber jadwal per tanggal (`HrScheduleService::forDate`): pengecualian tanggal (`hr_shift_schedules`) →
pola mingguan permanen (`hr_shift_patterns`, berlaku terus sampai diubah) → shift default karyawan → bebas pilih.
Libur dari pengecualian/pola memblokir scan ("Hari ini jadwal Anda LIBUR"); libur karena hari kerja shift default tidak.
Check-out memakai shift check-in hari itu. Reminder & koreksi absensi ikut jadwal tanggalnya.

## HRIS — `/api/staff/*`
| Metode | Path | Keterangan |
|---|---|---|
| GET/POST | `/koreksi` | koreksi absensi milik sendiri (`date`, `check_in_time`/`check_out_time` HH:MM, `reason`, `attachment?`) → HR |
| GET | `/koreksi/{id}/lampiran` | pemilik atau HR |
| GET/POST | `/reimburse` | daftar + `categories`, `last_bank`, `skips_coordinator`; ajukan (multipart, `attachment` nota wajib) |
| GET | `/reimburse/{id}/bukti`, `/reimburse/{id}/bukti-transfer` | sesuai visibilitas (`HrAccess::visibleEmployeeIds`) |
| GET | `/persetujuan` | koreksi PENDING (HR) + reimbursement yang bisa diputuskan user (`can.approve/reject`) |
| POST | `/persetujuan/koreksi/{id}`, `/persetujuan/reimburse/{id}` | `{action: APPROVE\|REJECT, note?}` (alasan wajib saat REJECT reimbursement) |
| GET/POST | `/notifikasi`, `/notifikasi/{id}/baca`, `/notifikasi/baca-semua` | notifikasi in-app (`staff_notifications`) |
| GET | `/gaji` | slip gaji milik sendiri, hanya status APPROVED/PAID (DRAFT tidak tampil), terbaru dulu |
| GET | `/gaji/{id}`, `/gaji/{id}/pdf` | detail slip (penyesuaian digabung ke pendapatan/potongan) & PDF — 404 bila bukan milik sendiri. Kontrak: `docs/payroll-contract.md` |

Alur reimbursement: `PENDING_COORDINATOR` (koordinator sekelompok; WAKIL → KETUA; GUDANG → HR) → `PENDING_FINANCE` →
`APPROVED_FINANCE` → `TRANSFERRED` (Finance di web: akun kas + bukti, otomatis tercatat pengeluaran kategori
"Reimbursement Karyawan" di Keuangan). Pengajuan koordinator/Finance langsung `PENDING_FINANCE`.

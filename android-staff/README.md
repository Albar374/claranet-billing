# MySkynet — aplikasi Android native staf

Kotlin + Jetpack Compose (Material 3) untuk staf billing: **Portal Teknisi**, **Absensi** (wajah + GPS), **HR Management**.
Tab yang muncul mengikuti role akun (lihat `billing/docs/aplikasi-staf.md`). Aplikasi pelanggan terpisah.

## Build tanpa Android Studio
Butuh JDK 17 dan Android SDK (platform 36, build-tools 35+). Buat `local.properties`:
```
sdk.dir=C:/Users/<user>/AppData/Local/Android/Sdk
```
Lalu:
```
./gradlew assembleSkynetRelease   # app/build/outputs/apk/skynet/release/app-skynet-release.apk
./gradlew assembleClaraRelease    # app/build/outputs/apk/clara/release/app-clara-release.apk
./gradlew assembleSkynetDebug     # varian debug (id.pgt.staff.debug), bisa dipasang berdampingan
```
Dua merek dari satu kode (flavor `brand` di `app/build.gradle.kts`): **skynet** = MySkynet (`id.pgt.staff`,
server default demo-skynet) dan **clara** = ClaraNET (`id.claranet.staff`, server default ClaraNet).
Nama, server default & nama file APK ada di `BuildConfig` (`APP_NAME`, `BRAND`, `DEFAULT_SERVER`, `APK_FILE`);
logo/ikon ClaraNET menimpa resource bernama sama di `app/src/clara/res/`.
`face-api.min.js` + model wajah otomatis disalin dari `../billing/public/vendor/face-api` saat build.
Build rilis hanya memuat library ARM (arm64-v8a, armeabi-v7a); pakai build debug untuk emulator x86.

## Rilis ke pengguna
Naikkan `versionCode`/`versionName` di `app/build.gradle.kts`, lalu:
```
./gradlew publishApk -PreleaseNotes="Isi catatan rilis"      # tambah -PminVersionCode=N untuk update wajib
```
Task ini membangun APK rilis, menyalinnya ke `billing/public/downloads/myskynet.apk` dan menulis
`myskynet.json` (versi + sha256). Commit keduanya lalu deploy billing.

ClaraNET: `./gradlew publishClaraApk -PreleaseNotes="..."` menulis `build/brand-out/claranet.apk` + `claranet.json`
(format sama, **tidak** di-commit). Unggah keduanya ke server ClaraNet di `storage/app/private/staff-app/`.

- Tombol **Download Aplikasi MySkynet** di `/login` dan landing page (`/aplikasi-staf/download`) tampil bila APK ada.
- **Auto-update**: aplikasi memeriksa `GET /api/staff/app-version` saat dibuka (maks. tiap 30 menit) dan dari
  menu Akun, Cek pembaruan. APK diunduh di dalam aplikasi, dicek sha256, lalu dipasang lewat PackageInstaller.
  Pemasangan pertama dari aplikasi meminta izin "Izinkan dari sumber ini" dan konfirmasi Android; di Android 12+
  pembaruan berikutnya bisa terpasang tanpa konfirmasi. Versi < `min_version_code` wajib update (dialog tidak bisa ditutup).

## Tanda tangan rilis
`keystore.properties` (tidak di-commit) menunjuk ke keystore rilis:
```
storeFile=C:/PROJECT ALBAR/Billing-PGT/android-signing/pgt-staff.jks
storePassword=...
keyAlias=pgt-staff
keyPassword=...
```
**Simpan keystore & password itu baik-baik** — update APK berikutnya wajib ditandatangani kunci yang sama,
kalau hilang pengguna harus uninstall dulu. Tanpa `keystore.properties`, build rilis memakai kunci debug.

## Server
Default `https://demo-skynet.103-250-14-70.sslip.io` (ubah `DEFAULT_SERVER` di `app/build.gradle.kts`).
Pengguna bisa mengganti server di layar login (mis. `http://10.1.200.18:8090` untuk jaringan kantor).
Kamera & GPS native tidak butuh HTTPS, tetapi server HTTP sebaiknya hanya dipakai di LAN/VPN.

## Struktur
- `data/` — `Api` (OkHttp + kotlinx.serialization), `SessionStore` (token terenkripsi Android Keystore), model JSON
- `face/` — `FaceEngine` (face-api.js di WebView lokal), `LivenessAnalyzer` (CameraX + ML Kit)
- `location/` — lokasi akurasi tinggi + deteksi mock location
- `ui/theme` — token warna Tailwind web billing (blue-600, gray-50/100/800, badge 100/700)
- `ui/screens` — `HomeTab`, `absen/`, `teknisi/`, `hr/`, `AccountTab`

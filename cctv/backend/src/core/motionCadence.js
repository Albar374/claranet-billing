/*
  SEBERAPA SERING MESIN GERAK PIKSEL BERJALAN.

  Mesin ini membandingkan frame di UTAS UTAMA, dan intervalnya dulu dipaku
  250 ms per kamera — empat kali per detik, apa pun setelan kameranya.

  Itu jauh lebih sering daripada yang dibutuhkan, dan biayanya terukur: dengan
  4 kamera pada deteksi 1 fps, proses backend memakai 175% CPU sementara
  inferensi AI-nya sendiri hanya 0,44 inti. Sisanya utas utama, didominasi
  pembandingan piksel 854x480 sebanyak 16 kali per detik. Per kamera itu
  sekitar 44% satu inti, sehingga 38 kamera akan meminta belasan inti pada
  mesin 8 inti — dan karena pekerjaannya di utas utama, kelebihan beban itu
  juga menunda penyajian HLS dan balasan API, bukan cuma deteksinya.

  Yang benar adalah mengikuti laju deteksi kamera itu sendiri: tidak ada
  gunanya mencari gerakan sepuluh kali lebih sering daripada frekuensi
  pengambilan keputusan atas gerakan tersebut.
*/

/** Paling cepat yang diizinkan, menjaga agar nilai aneh tidak membanjiri utas utama. */
export const INTERVAL_MIN_MS = 250;

/** Paling lambat yang masih berguna; di atas ini gerakan singkat mulai terlewat. */
export const INTERVAL_MAKS_MS = 1000;

/**
 * Interval mesin gerak untuk sebuah kamera.
 *
 * Diikat pada `detectFps` karena hasil mesin gerak dipakai untuk memicu dan
 * membingkai deteksi AI; berjalan lebih rapat daripada AI hanya menambah
 * beban utas utama tanpa menambah satu keputusan pun.
 *
 * Dibatasi dua arah: tidak lebih cepat dari 250 ms (batas lama, supaya kamera
 * ber-fps tinggi tidak membanjiri utas utama) dan tidak lebih lambat dari
 * 1 detik (di atas itu orang yang lewat cepat bisa terlewat seluruhnya).
 *
 * @param {number} detectFps
 */
export function intervalGerakMs(detectFps) {
  const fps = Number(detectFps);
  if (!Number.isFinite(fps) || fps <= 0) return INTERVAL_MAKS_MS;
  const ideal = Math.round(1000 / fps);
  return Math.min(INTERVAL_MAKS_MS, Math.max(INTERVAL_MIN_MS, ideal));
}

/*
  KENAPA SETIAP KAMERA DULU MENDETEKSI DI SEPARUH LAJU YANG DISETEL.

  Pemeriksaannya dulu `sekarang - terakhir > jeda`. ffmpeg mengirim frame
  deteksi TEPAT setiap 1/fps detik, jadi frame berikutnya tiba "pas" pada
  jedanya — dan dengan sedikit jitter, kira-kira separuhnya jatuh sedikit di
  bawah jeda lalu dilewati. Untuk AI lebih parah: waktu terakhirnya dicatat
  saat inferensi SELESAI, sehingga frame berikutnya selalu tampak terlalu dini.

  Terukur di VPS: 8 kamera pada 1 fps menghasilkan 3,65 inferensi per detik,
  bukan 8. Orang yang melintas dalam 2 detik bisa terlewat seluruhnya.

  Frame sendiri sudah dibatasi lajunya oleh ffmpeg, jadi kelonggaran di sini
  tidak bisa membuat deteksi berjalan lebih rapat daripada yang disetel —
  hanya mencegah frame yang sah ikut terbuang.
*/
export const TOLERANSI_JEDA = 0.8;

/**
 * Sudahkah waktunya memproses frame lagi?
 *
 * @param {number|null|undefined} terakhir waktu proses sebelumnya (ms)
 * @param {number} sekarang
 * @param {number} jedaMs
 */
export function sudahWaktunya(terakhir, sekarang, jedaMs) {
  if (!terakhir) return true;
  return sekarang - terakhir >= jedaMs * TOLERANSI_JEDA;
}

/*
  AI DIPICU GERAKAN, BUKAN BERJALAN TERUS.

  Inferensi berjalan di setiap kamera pada laju penuh, apa pun yang terjadi di
  gambarnya. Pada lorong kosong pukul tiga pagi itu berarti 86.400 inferensi
  sehari yang semuanya menjawab "tidak ada apa-apa". Terukur ~194 ms CPU per
  inferensi; 38 kamera pada 1 fps meminta ~7,4 inti, mustahil pada mesin 8 inti
  yang juga menjalankan ffmpeg dan 16 aplikasi lain.

  Mesin gerak piksel sudah memeriksa setiap frame dengan biaya ~5 ms. Ia yang
  menjadi penjaga pintu: AI berjalan penuh selama ada gerakan dan beberapa
  detik sesudahnya, sehingga biayanya mengikuti AKTIVITAS, bukan jumlah kamera.

  Dua pengecualian, keduanya disengaja:
  - Ada yang sedang menonton kotak deteksi di layar: laju penuh, karena kotak
    yang membeku saat orangnya diam terlihat seperti sistem yang mati.
  - Detak berkala: orang yang berdiri diam tidak membuat selisih piksel, tetapi
    tetap orang. Satu pemeriksaan tiap beberapa detik menjaga agar ia tidak
    hilang dari hitungan.
*/

/** Berapa lama AI tetap berjalan sesudah gerakan terakhir. */
export const JENDELA_GERAK_MS = 5000;

/** Pemeriksaan AI paling jarang saat tidak ada gerakan sama sekali. */
export const DETAK_AI_MS = 10000;

/**
 * Perlukah frame ini diperiksa AI?
 *
 * @param {object} p
 * @param {number} p.sekarang
 * @param {number|null} [p.aiTerakhir] kapan inferensi terakhir DIMULAI
 * @param {number|null} [p.gerakTerakhir] kapan mesin piksel terakhir melihat aktivitas
 * @param {number} p.jedaAiMs jeda dari laju deteksi kamera
 * @param {boolean} [p.adaPenonton] ada yang menonton kotak deteksinya
 */
export function perluInferensi({ sekarang, aiTerakhir, gerakTerakhir, jedaAiMs, adaPenonton = false }) {
  if (!sudahWaktunya(aiTerakhir, sekarang, jedaAiMs)) return false;
  if (adaPenonton) return true;
  if (gerakTerakhir && sekarang - gerakTerakhir <= JENDELA_GERAK_MS) return true;
  return !aiTerakhir || sekarang - aiTerakhir >= DETAK_AI_MS;
}

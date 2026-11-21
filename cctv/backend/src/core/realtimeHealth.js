import { FRAGMENT_STALE_MS } from "./runtimeStatus.js";

/*
  KESEHATAN SESI REALTIME (fragmented MP4 / MediaSource).

  Kenapa berkas ini ada, dengan angka dari produksi:

  Pada 17 Okt 2026 ditemukan dua sesi realtime yang dimulai 14 Okt — tiga hari
  sebelumnya — masih terdaftar, masih memegang `viewers: 1`, dengan
  `lastFragmentAgeMs` 263.441.730 (73 jam) dan ffmpeg yang MASIH berjalan serta
  sudah menelan ~3 GB per sesi.

  Dua kegagalan terpisah bertemu di situ:

  1. Tidak ada yang memanen sesi basi. `scheduleIdleStop` hanya bekerja ketika
     jumlah penonton mencapai nol, dan penonton hantu — soket yang mati tanpa
     memancarkan "close" — membuat hitungannya tidak pernah turun. Jadi sesi
     yang alirannya sudah berhenti tetap hidup selamanya, membakar CPU untuk
     gambar yang tidak sampai ke siapa pun.

  2. Sesi basi itu lalu DISERAHKAN ke penonton baru. `attachRealtimeViewer`
     melihat `session.init` masih terisi dari tiga hari lalu, mengirimkannya,
     dan mengembalikan sesi itu sebagai berhasil. Peramban menerima segmen
     inisialisasi lalu tidak pernah menerima satu fragmen media pun: video
     abu-abu selamanya, tanpa galat apa pun yang bisa dilihat pengguna.

  Keduanya diputuskan di sini supaya aturannya bisa diuji tanpa menyalakan
  ffmpeg.
*/

/**
 * Berapa lama tanpa fragmen baru sebelum sesi dianggap mati.
 *
 * Memakai ambang yang SAMA dengan penilaian status HLS
 * (`FRAGMENT_STALE_MS`), supaya satu aliran tidak bisa dinilai hidup oleh satu
 * bagian sistem dan mati oleh bagian lain. Fragmen mengalir ~5 kali per detik
 * pada `frag_duration` 200 ms, jadi jeda belasan detik sudah jauh di luar
 * variasi normal.
 */
export const REALTIME_STALE_MS = FRAGMENT_STALE_MS;

/**
 * Tenggang bagi sesi yang BELUM pernah menghasilkan fragmen.
 *
 * Harus lebih longgar daripada batas tunggu penonton (45 detik di
 * `attachRealtimeViewer`), kalau tidak pemanen akan membunuh sesi yang masih
 * sah sedang dinantikan penontonnya. Perangkat yang lambat menegosiasikan RTSP
 * masih tertampung di sini.
 */
export const REALTIME_STARTUP_GRACE_MS = 60000;

/**
 * Apakah sesi ini sudah mati dan layak dibereskan.
 *
 * Sengaja TIDAK melihat jumlah penonton. Penonton hantu justru penyebab
 * masalah yang membuat berkas ini ada; memakainya sebagai syarat berarti
 * mengulangi kesalahan yang sama.
 *
 * @param {{ lastFragmentAt?: number, startedAt?: string|number }} sesi
 * @param {number} now
 */
export function isRealtimeSessionStale(sesi, now = Date.now()) {
  if (!sesi) return false;

  const terakhir = Number(sesi.lastFragmentAt) || 0;
  if (terakhir > 0) return now - terakhir > REALTIME_STALE_MS;

  /*
    Belum pernah ada fragmen. Yang dipakai adalah usia sejak dimulai, dan
    hanya setelah tenggang terlampaui — sesi yang baru lahir beberapa ratus
    milidetik lalu memang belum punya apa pun untuk ditunjukkan.
  */
  const mulai = typeof sesi.startedAt === "number"
    ? sesi.startedAt
    : Date.parse(sesi.startedAt || "");
  if (!Number.isFinite(mulai) || mulai <= 0) return false;
  return now - mulai > REALTIME_STARTUP_GRACE_MS;
}

/**
 * Apakah sesi yang sudah ada boleh dipakai untuk penonton baru.
 *
 * Inilah penjaga yang dulu tidak ada: sesi basi tidak boleh dipakai ulang,
 * walaupun `init`-nya masih tersimpan dan kelihatan siap pakai.
 */
export function canServeRealtimeSession(sesi, now = Date.now()) {
  if (!sesi) return false;
  return !isRealtimeSessionStale(sesi, now);
}

/*
  KAPAN SEBUAH ALIRAN BOLEH DIHENTIKAN KARENA MENGANGGUR.

  Aturan lamanya hanya melihat `session.lastRequestAt`:

      if (session.lastRequestAt && now - session.lastRequestAt > streamIdleMs)

  dan itu mengabaikan penonton sepenuhnya. Pemutar di peramban memanggil
  `/start` SEKALI lalu menjaga sesinya hidup dengan `/ping` setiap 5 detik —
  dan `/ping` hanya mencatat penonton, tidak pernah menyentuh `lastRequestAt`.
  Nilai itu karena itu membeku pada saat `/start`, dan dengan
  `STREAM_IDLE_MS=15000` setiap aliran dibunuh 15 detik setelah dibuka, TEPAT
  SAAT ada orang menontonnya.

  Terukur di produksi 17 Okt 2026 pada kanal yang sehat: spawn 15:01:53, sudah
  LIVE dengan 15 segmen dan 88 frame terdekode, lalu
  "idle timeout 15000ms, stopping ffmpeg" pada 15:02:09 — padahal ping masuk
  setiap 8 detik sepanjang waktu itu. Dari sisi pengguna ini terlihat sebagai
  gambar yang muncul lalu hilang dan menyambung ulang terus-menerus; itulah
  keluhan "lemot" yang sebenarnya.

  Penonton sudah dilacak dengan masa berlaku sendiri (`VIEWER_TTL_MS`, 18
  detik, sengaja lebih panjang dari jeda ping 5 detik supaya satu ping yang
  hilang tidak langsung menjatuhkan aliran). Yang perlu diperbaiki hanyalah
  membuat keputusan menganggur IKUT membaca jumlah itu.
*/

/**
 * @param {{
 *   lastRequestAt?: number,
 *   activeViewers?: number,
 *   keepAlive?: boolean,
 *   now?: number,
 *   idleMs: number,
 * }} keadaan
 * @returns {boolean} true bila aliran memang tidak dipakai siapa pun
 */
export function shouldStopForIdle({
  lastRequestAt,
  activeViewers = 0,
  keepAlive = false,
  now = Date.now(),
  idleMs,
} = {}) {
  /* Deteksi latar memegang penanda ini; ia bukan penonton tetapi tetap butuh
     alirannya hidup. */
  if (keepAlive) return false;

  /*
    SATU penonton aktif sudah cukup untuk mempertahankan aliran.

    Inilah inti perbaikannya. "Menganggur" harus berarti tidak ada yang
    melihat, bukan sekadar tidak ada yang memanggil `/start` belakangan ini.
  */
  if (Number(activeViewers) > 0) return false;

  /* Sesi yang belum pernah dicatat permintaannya tidak dihentikan di sini;
     penjaga lain (stall awal, watchdog beku) yang menanganinya. */
  if (!lastRequestAt) return false;

  return now - lastRequestAt > idleMs;
}

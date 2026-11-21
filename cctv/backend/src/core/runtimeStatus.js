/**
 * Status kamera diturunkan dari BUKTI ALIRAN DATA, bukan dari keberadaan proses.
 *
 * APA YANG DULU SALAH
 * `streamRuntimeStatusFor` hanya mengenal sesi HLS dan MJPEG, dan menyatakan
 * "online" ketika berkas playlist HLS sudah ada. Padahal jalur utama dashboard
 * sekarang adalah fMP4/MSE (`live.mp4`), yang punya sesinya sendiri dan tidak
 * pernah menulis playlist. Akibatnya kamera yang gambarnya jelas-jelas tampil
 * di layar tetap dilaporkan "starting" selamanya — status jatuh kembali ke
 * nilai tersimpan yang tidak pernah diperbarui.
 *
 * Aturan di sini memakai bukti yang sama untuk semua jalur: ada data yang
 * benar-benar mengalir baru-baru ini. Sesi yang hidup tapi belum mengirim
 * apa pun tetap "starting" — itu memang keadaannya.
 */

/**
 * Berapa lama tanpa fragmen baru sebelum aliran dianggap belum/tidak hidup.
 *
 * Fragmen fMP4 datang beberapa kali per detik pada aliran yang sehat. Lima
 * belas detik memberi kelonggaran untuk tersendat sesaat tanpa membuat status
 * berkedip bolak-balik, tapi tetap cukup cepat untuk jujur saat aliran mati.
 */
export const FRAGMENT_STALE_MS = 15000;

/**
 * @param {object} bukti
 * @param {{ fragments?: number, lastFragmentAgeMs?: number|null }|null} bukti.realtime
 *        Sesi fMP4/MSE untuk kamera ini, bila ada.
 * @param {{ alive?: boolean, status?: string, playlistReady?: boolean }|null} bukti.hls
 * @param {{ alive?: boolean, status?: string }|null} bukti.mjpeg
 * @returns {"online"|"starting"|null} null bila tidak ada sesi apa pun.
 */
export function deriveRuntimeStatus({ realtime = null, hls = null, mjpeg = null } = {}) {
  /*
    Jalur realtime didahulukan karena itulah yang dipakai dashboard untuk
    kamera RTSP. Kalau fragmennya mengalir, gambarnya ada di layar — tidak ada
    bukti yang lebih langsung daripada itu.
  */
  if (realtime) {
    const segar = typeof realtime.lastFragmentAgeMs === "number"
      && realtime.lastFragmentAgeMs <= FRAGMENT_STALE_MS;
    if ((realtime.fragments || 0) > 0 && segar) return "online";
    return "starting";
  }

  if (hls?.alive) {
    // Playlist yang sudah tertulis berarti ffmpeg menghasilkan segmen.
    if (hls.status === "running" || hls.playlistReady) return "online";
    return "starting";
  }

  if (mjpeg?.alive) {
    return mjpeg.status === "running" ? "online" : "starting";
  }

  return null;
}

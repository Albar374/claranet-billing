/**
 * Potong tepi gambar per kamera, dalam persen tiap sisi.
 *
 * KENAPA ADA
 * Kamera analog yang sinyalnya tidak pas dengan DVR muncul bergeser: DVR ikut
 * merekam tepi kosong sinyal sebagai pita gelap bergaris. Terukur 6 Nov pada
 * DVR GRAND CH01: pita 39 dari 426 kolom (9,2%) di sisi kiri, sama persis di
 * setiap frame, dengan OSD tanggal DVR tergambar DI ATAS pita itu — jadi
 * pitanya sudah ada di gambar yang dikirim DVR, bukan buatan pipeline ini.
 * Memperbaikinya di sumber berarti menyetel kamera di lokasi; sampai itu
 * terjadi, pita dipotong di sini.
 *
 * Modul murni tanpa impor, dipakai bersama oleh normalisasi kamera
 * (core/cctv.js) dan penyusun argumen ffmpeg (stream/ffmpegArgs.js).
 */

const SISI = ["left", "right", "top", "bottom"];

/** Batas per sisi: lebih dari ini hampir pasti salah ketik, bukan pita. */
export const MAKS_POTONG_PERSEN = 25;

export function normalizeCropEdges(value) {
  const hasil = {};
  for (const sisi of SISI) {
    const n = Number(value?.[sisi]);
    hasil[sisi] = Number.isFinite(n)
      ? Math.min(MAKS_POTONG_PERSEN, Math.max(0, Math.round(n * 10) / 10))
      : 0;
  }
  return hasil;
}

export function adaPotongan(camera) {
  const e = normalizeCropEdges(camera?.cropEdges);
  return e.left + e.right + e.top + e.bottom > 0;
}

/**
 * Filter crop ffmpeg, atau "" bila tidak ada yang dipotong.
 *
 * Lebar, tinggi, dan titik awal dibulatkan ke bilangan genap: yuv420p dan
 * libx264 menolak dimensi ganjil, dan tidak semua cabang sesudahnya menskala
 * ulang (rekaman "Auto" memakai ukuran sumber apa adanya).
 */
export function cropFilter(camera) {
  if (!adaPotongan(camera)) return "";
  const e = normalizeCropEdges(camera.cropEdges);
  const lebar = (100 - e.left - e.right) / 100;
  const tinggi = (100 - e.top - e.bottom) / 100;
  return `crop=trunc(iw*${lebar}/2)*2:trunc(ih*${tinggi}/2)*2`
    + `:trunc(iw*${e.left / 100}/2)*2:trunc(ih*${e.top / 100}/2)*2`;
}

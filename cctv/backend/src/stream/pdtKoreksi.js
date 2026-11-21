/*
  Meluruskan #EXT-X-PROGRAM-DATE-TIME di playlist live.

  ffmpeg menulis PDT sebagai "waktu mulai muxer + jumlah durasi segmen".
  Saat aliran baru mulai, linimasa medianya berlari lebih cepat dari jam
  (diukur: 278 segmen 1 detik ditulis dalam 252 detik nyata), lalu selisihnya
  menetap. Hasilnya PDT mendahului waktu nyata — 20-26 detik di kamera
  snapshot, 2-5 detik di RTSP — padahal pemutar memakainya sebagai waktu
  gambar yang sedang tampil, termasuk untuk menyelaraskan kotak deteksi AI.

  Yang pasti benar adalah kapan berkas segmen terakhir selesai ditulis: itu
  akhir rekamannya. Selisih antara waktu itu dan akhir segmen menurut PDT
  dipakai untuk menggeser semua baris PDT. Isi playlist lainnya tidak disentuh.
*/

const PDT = "#EXT-X-PROGRAM-DATE-TIME:";

/** Akhir segmen terakhir menurut PDT, dan nama berkasnya. */
export function segmenTerakhir(raw) {
  let pdt = null;
  let durasi = null;
  let hasil = null;
  for (const line of raw.split("\n")) {
    const t = line.trim();
    if (t.startsWith(PDT)) pdt = Date.parse(t.slice(PDT.length));
    else if (t.startsWith("#EXTINF:")) durasi = parseFloat(t.slice(8));
    else if (t && !t.startsWith("#")) {
      hasil = Number.isFinite(pdt) && Number.isFinite(durasi)
        ? { nama: t, akhirMs: pdt + durasi * 1000 }
        : null;
      pdt = null;
      durasi = null;
    }
  }
  return hasil;
}

/**
 * Geser semua baris PDT sejauh `geserMs`. Zona waktu ditulis ulang sebagai
 * UTC; hls.js dan Safari membaca keduanya.
 */
export function geserPdt(raw, geserMs) {
  if (!Number.isFinite(geserMs) || geserMs === 0) return raw;
  return raw.split("\n").map((line) => {
    const t = line.trim();
    if (!t.startsWith(PDT)) return line;
    const ms = Date.parse(t.slice(PDT.length));
    if (!Number.isFinite(ms)) return line;
    return PDT + new Date(ms + geserMs).toISOString();
  }).join("\n");
}

/**
 * Playlist dengan PDT yang diluruskan ke waktu selesainya segmen terakhir.
 * `selesaiMs(nama)` mengembalikan mtime berkas segmen itu, atau null.
 * Tanpa bukti (tidak ada PDT, berkas hilang) playlist dikembalikan apa adanya.
 */
export async function luruskanPdt(raw, selesaiMs) {
  const akhir = segmenTerakhir(raw);
  if (!akhir) return raw;
  const nyata = await selesaiMs(akhir.nama);
  if (!Number.isFinite(nyata)) return raw;
  return geserPdt(raw, nyata - akhir.akhirMs);
}

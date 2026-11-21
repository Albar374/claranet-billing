/*
  POTONGAN DI SEKITAR GERAKAN.

  COCO-SSD memperkecil SELURUH frame ke 300 piksel. Pada frame deteksi
  854x480 itu penyusutan 2,85 kali: orang selebar 25 piksel tinggal 9, dan
  model tidak lagi mengenalinya. Diukur pada 1800 frame nyata dari 10 kamera
  (3 menit, 1 fps), dua operator yang duduk di NOC hampir tidak pernah
  terdeteksi dari frame utuh (16 frame, skor median 0,34), padahal jelas
  terlihat di gambar.

  Wilayah yang sedang bergerak sudah diketahui mesin gerak piksel. Wilayah
  itu dipotong persegi dan dideteksi ulang, sehingga orangnya mengisi
  sebagian besar masukan model. Pada data yang sama:
    - frame NOC berorang 16 -> 73, skor median 0,34 -> 0,74;
    - deteksi orang yang benar di 10 kamera 60 -> 171.

  Potongan juga membuat model "melihat keras" pada apa pun yang bergerak,
  termasuk daun yang tertiup angin: di PATUHA CH06 seluruh 25 temuan baru
  adalah daun kering, dengan skor 0,31-0,54. Orang sungguhan di potongan
  sebagian besar di atas 0,55. Karena itu temuan dari potongan memakai
  ambang sendiri yang lebih tinggi.
*/

/** Ambang minimum untuk temuan dari potongan. */
export const AMBANG_POTONGAN = 0.55;
/*
  Potongan paling banyak per frame; biayanya satu inferensi per potongan.
  Dengan 2, di VPS terukur 334 ms per tugas (155 tanpa potongan), beban
  10-11 dan 17% frame terbuang karena kolam penuh. Wilayah gerak terbesar
  hampir selalu yang berisi orang, dan frame bergerak rata-rata hanya punya
  1,3 wilayah, jadi satu potongan menyimpan sebagian besar manfaatnya.
*/
export const MAKS_POTONGAN = 1;
/** Sisi terkecil potongan. 200 -> paling banyak 1,5 kali diperbesar ke 300. */
export const SISI_MIN_POTONGAN = 200;
/** Wilayah gerak seluas ini sudah cukup besar di frame utuh; tidak dipotong. */
const LUAS_MAKS_RELATIF = 0.6;

/**
 * Wilayah persegi di sekitar kotak gerak, digabung bila bertumpuk.
 *
 * @param {Array<{x:number,y:number,w:number,h:number}>} boxes kotak mesin gerak
 * @param {number} W lebar frame
 * @param {number} H tinggi frame
 * @returns {Array<{x:number,y:number,s:number}>}
 */
export function wilayahPotongan(boxes, W, H) {
  if (!Array.isArray(boxes) || !boxes.length || !(W > 0) || !(H > 0)) return [];
  const rs = boxes.map((b) => {
    const m = Math.max(24, 0.5 * Math.max(b.w, b.h));
    return [b.x - m, b.y - m, b.x + b.w + m, b.y + b.h + m];
  });
  for (let gabung = true; gabung;) {
    gabung = false;
    for (let i = 0; i < rs.length && !gabung; i++) {
      for (let j = i + 1; j < rs.length; j++) {
        const a = rs[i], b = rs[j];
        if (a[0] < b[2] && b[0] < a[2] && a[1] < b[3] && b[1] < a[3]) {
          rs[i] = [Math.min(a[0], b[0]), Math.min(a[1], b[1]), Math.max(a[2], b[2]), Math.max(a[3], b[3])];
          rs.splice(j, 1);
          gabung = true;
          break;
        }
      }
    }
  }
  return rs
    .map(([x1, y1, x2, y2]) => {
      const s = Math.min(Math.max(SISI_MIN_POTONGAN, x2 - x1, y2 - y1), W, H);
      const cx = (x1 + x2) / 2, cy = (y1 + y2) / 2;
      return {
        x: Math.round(Math.min(Math.max(0, cx - s / 2), W - s)),
        y: Math.round(Math.min(Math.max(0, cy - s / 2), H - s)),
        s: Math.floor(s),
        luas: ((x2 - x1) * (y2 - y1)) / (W * H),
      };
    })
    .filter((r) => r.luas < LUAS_MAKS_RELATIF && r.s > 0)
    .sort((a, b) => b.luas - a.luas)
    .slice(0, MAKS_POTONGAN)
    .map(({ x, y, s }) => ({ x, y, s }));
}

export function iou(a, b) {
  const x1 = Math.max(a[0], b[0]), y1 = Math.max(a[1], b[1]);
  const x2 = Math.min(a[0] + a[2], b[0] + b[2]), y2 = Math.min(a[1] + a[3], b[1] + b[3]);
  const irisan = Math.max(0, x2 - x1) * Math.max(0, y2 - y1);
  const gabungan = a[2] * a[3] + b[2] * b[3] - irisan;
  return gabungan > 0 ? irisan / gabungan : 0;
}

/** Satu objek yang terlihat di frame utuh DAN di potongan dihitung sekali (skor tertinggi). */
export function gabungDeteksi(predictions) {
  const urut = [...predictions].sort((a, b) => b.score - a.score);
  const hasil = [];
  for (const p of urut) {
    if (!hasil.some((q) => q.class === p.class && iou(q.bbox, p.bbox) > 0.45)) hasil.push(p);
  }
  return hasil;
}

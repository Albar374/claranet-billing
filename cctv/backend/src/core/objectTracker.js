/**
 * Pelacak objek antar-frame.
 *
 * KENAPA PERLU
 * Model deteksi bekerja per frame dan tidak tahu bahwa "person" di frame ini
 * adalah orang yang sama dengan "person" di frame sebelumnya. Tanpa identitas
 * yang bertahan, menghitung orang berarti menghitung ulang orang yang sama
 * puluhan kali per detik.
 *
 * Pendekatannya sengaja sederhana: mencocokkan kotak antar-frame berdasarkan
 * seberapa besar keduanya bertindih (IoU). Untuk kamera pengawas yang diam dan
 * objek yang bergerak jauh lebih lambat daripada laju frame, ini memadai, dan
 * yang terpenting: bisa dipahami serta diuji seluruhnya tanpa model apa pun.
 *
 * Kotak memakai format keluaran model: [x, y, lebar, tinggi] dalam piksel.
 */

/** Ambang pertindihan agar dua kotak dianggap objek yang sama. */
const DEFAULT_IOU_THRESHOLD = 0.3;
/**
 * Seberapa jauh titik tengah boleh berpindah dan masih dianggap objek yang
 * sama, sebagai kelipatan ukuran objek itu sendiri.
 *
 * KENAPA PERLU, DI SAMPING IoU
 * Pertindihan saja gagal untuk objek yang bergerak cepat. Deteksi berjalan
 * beberapa kali per detik, bukan puluhan; sebuah mobil bisa berpindah lebih
 * jauh daripada panjangnya sendiri di antara dua deteksi, sehingga kedua
 * kotaknya tidak bertindih sama sekali dan IoU-nya nol. Tanpa cadangan ini,
 * kendaraan akan dianggap objek baru pada setiap frame dan penghitungannya
 * kacau.
 *
 * Diukur relatif terhadap ukuran objek, bukan piksel tetap, supaya benda yang
 * jauh (tampak kecil) tidak sembarangan disambungkan ke benda lain di
 * dekatnya.
 */
const DEFAULT_MAX_TRAVEL = 1.5;
/**
 * Berapa kali pembaruan sebuah jejak boleh tidak terlihat sebelum dilupakan.
 *
 * Deteksi kerap berkedip — satu frame meleset lalu muncul lagi. Melupakan
 * jejak terlalu cepat membuat objek yang sama dihitung dua kali.
 */
const DEFAULT_MAX_AGE = 8;
/**
 * Berapa kali harus terlihat sebelum jejak dianggap sungguhan.
 *
 * Deteksi yang muncul sekali lalu hilang biasanya salah kenal; menunggu
 * konfirmasi mencegahnya ikut terhitung.
 */
const DEFAULT_MIN_HITS = 2;

/** Titik tengah sebuah kotak. */
export function centroidOf(bbox) {
  const [x, y, w, h] = bbox;
  return { x: x + w / 2, y: y + h / 2 };
}

/** Intersection over Union dua kotak. 0 = tidak bertindih, 1 = identik. */
export function iou(a, b) {
  const [ax, ay, aw, ah] = a;
  const [bx, by, bw, bh] = b;
  const left = Math.max(ax, bx);
  const top = Math.max(ay, by);
  const right = Math.min(ax + aw, bx + bw);
  const bottom = Math.min(ay + ah, by + bh);
  if (right <= left || bottom <= top) return 0;
  const overlap = (right - left) * (bottom - top);
  const union = aw * ah + bw * bh - overlap;
  return union > 0 ? overlap / union : 0;
}

/** Jarak antar titik tengah, dinormalkan terhadap ukuran objek. */
export function travelRatio(a, b) {
  const ca = centroidOf(a);
  const cb = centroidOf(b);
  const distance = Math.hypot(ca.x - cb.x, ca.y - cb.y);
  // Ukuran acuan: rata-rata diagonal kedua kotak.
  const diagA = Math.hypot(a[2], a[3]);
  const diagB = Math.hypot(b[2], b[3]);
  const size = (diagA + diagB) / 2;
  return size > 0 ? distance / size : Infinity;
}

export function createTracker({
  iouThreshold = DEFAULT_IOU_THRESHOLD,
  maxAge = DEFAULT_MAX_AGE,
  minHits = DEFAULT_MIN_HITS,
  maxTravel = DEFAULT_MAX_TRAVEL,
} = {}) {
  /** @type {Map<number, object>} */
  const tracks = new Map();
  let nextId = 1;

  /**
   * Cocokkan deteksi baru dengan jejak yang ada.
   *
   * Pencocokan dilakukan serakah dari pertindihan terbesar: pasangan paling
   * meyakinkan diambil lebih dulu, sehingga satu jejak tidak "dicuri" oleh
   * deteksi lain yang kebetulan diperiksa duluan.
   */
  function match(detections) {
    const pairs = [];
    for (const [id, track] of tracks) {
      for (let d = 0; d < detections.length; d += 1) {
        // Objek tidak berubah jenis; mencocokkan orang dengan mobil itu salah.
        if (detections[d].category !== track.category) continue;
        const overlap = iou(track.bbox, detections[d].bbox);
        if (overlap >= iouThreshold) {
          pairs.push({ id, d, score: overlap });
          continue;
        }
        /*
          Cadangan untuk objek cepat: kotaknya tidak bertindih, tetapi titik
          tengahnya berpindah sewajarnya untuk ukuran objek itu. Skornya
          ditaruh di bawah semua pasangan ber-IoU supaya pencocokan berbasis
          pertindihan selalu didahulukan.
        */
        const travel = travelRatio(track.bbox, detections[d].bbox);
        if (travel <= maxTravel) pairs.push({ id, d, score: -travel });
      }
    }
    pairs.sort((a, b) => b.score - a.score);

    const usedTracks = new Set();
    const usedDetections = new Set();
    const matched = [];
    for (const pair of pairs) {
      if (usedTracks.has(pair.id) || usedDetections.has(pair.d)) continue;
      usedTracks.add(pair.id);
      usedDetections.add(pair.d);
      matched.push(pair);
    }
    return { matched, usedTracks, usedDetections };
  }

  return {
    /**
     * Masukkan deteksi satu frame; kembalikan jejak yang sedang aktif.
     *
     * Setiap deteksi berupa `{ bbox, category, subtype, score }`.
     */
    update(detections = []) {
      const { matched, usedTracks, usedDetections } = match(detections);

      for (const { id, d } of matched) {
        const track = tracks.get(id);
        const det = detections[d];
        track.previousCentroid = track.centroid;
        track.bbox = det.bbox;
        track.centroid = centroidOf(det.bbox);
        track.score = det.score;
        track.subtype = det.subtype ?? track.subtype;
        track.hits += 1;
        track.age = 0;
      }

      // Jejak yang tidak tercocokkan menua; yang terlalu lama hilang dilupakan.
      for (const [id, track] of [...tracks]) {
        if (usedTracks.has(id)) continue;
        track.previousCentroid = track.centroid;
        track.age += 1;
        if (track.age > maxAge) tracks.delete(id);
      }

      for (let d = 0; d < detections.length; d += 1) {
        if (usedDetections.has(d)) continue;
        const det = detections[d];
        const centroid = centroidOf(det.bbox);
        tracks.set(nextId, {
          id: nextId,
          bbox: det.bbox,
          centroid,
          // Jejak baru belum punya riwayat; dipakai penghitung lintasan.
          previousCentroid: null,
          category: det.category,
          subtype: det.subtype ?? null,
          score: det.score,
          hits: 1,
          age: 0,
        });
        nextId += 1;
      }

      return this.activeTracks();
    },

    /** Jejak yang sudah cukup sering terlihat untuk dipercaya. */
    activeTracks() {
      return [...tracks.values()].filter((t) => t.hits >= minHits && t.age === 0);
    },

    /** Semua jejak, termasuk yang sedang tidak terlihat. Untuk diagnosis. */
    allTracks() {
      return [...tracks.values()];
    },

    reset() {
      tracks.clear();
      nextId = 1;
    },
  };
}

export const __testing = {
  DEFAULT_IOU_THRESHOLD, DEFAULT_MAX_AGE, DEFAULT_MIN_HITS, DEFAULT_MAX_TRAVEL,
};

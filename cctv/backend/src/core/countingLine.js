/**
 * Penghitungan masuk/keluar lewat garis lintasan.
 *
 * CARA KERJA
 * Pengguna menarik satu garis di atas gambar kamera. Sebuah objek terhitung
 * ketika titik tengahnya BERPINDAH SISI dari garis itu — bukan ketika ia
 * sekadar berada di salah satu sisi. Perbedaan ini yang membuat orang yang
 * berdiri diam di dekat garis tidak terhitung berulang kali.
 *
 * Sisi ditentukan lewat tanda hasil kali silang antara vektor garis dan vektor
 * menuju titik. Tandanya positif di satu sisi dan negatif di sisi lain, jadi
 * perpindahan sisi = pergantian tanda.
 *
 * Koordinat garis dinormalkan 0..1 terhadap lebar dan tinggi frame, supaya
 * setelan yang sama tetap benar meski resolusi stream berubah — dan resolusi
 * memang berubah: grid memakai sub-stream, tampilan tunggal memakai
 * main-stream.
 */

/** Arah yang dianggap "masuk" saat objek melintas. */
export const CROSS_DIRECTIONS = Object.freeze(["positive", "negative"]);

export function normalizeCountingLine(input, existing = {}) {
  const src = input ?? existing ?? {};
  const clamp01 = (v, fallback) => {
    const n = Number(v);
    return Number.isFinite(n) ? Math.min(1, Math.max(0, n)) : fallback;
  };
  return {
    enabled: Boolean(src.enabled ?? false),
    // Garis mendatar di tengah frame: pilihan paling lazim untuk pintu/koridor.
    x1: clamp01(src.x1, 0.1),
    y1: clamp01(src.y1, 0.5),
    x2: clamp01(src.x2, 0.9),
    y2: clamp01(src.y2, 0.5),
    /*
      Sisi mana yang dianggap "masuk". Dibuat bisa dibalik karena arah yang
      benar bergantung pada pemasangan kamera, dan pengguna tidak seharusnya
      perlu menggambar ulang garisnya hanya untuk menukar arah.
    */
    inDirection: CROSS_DIRECTIONS.includes(src.inDirection) ? src.inDirection : "positive",
  };
}

/**
 * Di sisi mana sebuah titik berada.
 * Mengembalikan 1, -1, atau 0 bila tepat di garis.
 */
export function sideOf(line, point, frameWidth, frameHeight) {
  const ax = line.x1 * frameWidth;
  const ay = line.y1 * frameHeight;
  const bx = line.x2 * frameWidth;
  const by = line.y2 * frameHeight;
  const cross = (bx - ax) * (point.y - ay) - (by - ay) * (point.x - ax);
  if (cross > 0) return 1;
  if (cross < 0) return -1;
  return 0;
}

/**
 * Pembuat penghitung untuk satu kamera.
 *
 * Menyimpan sisi terakhir tiap jejak, sehingga perpindahan bisa dikenali.
 */
export function createLineCounter(line) {
  let config = normalizeCountingLine(line);
  /** @type {Map<number, number>} id jejak -> sisi terakhir */
  const lastSide = new Map();

  return {
    get config() { return config; },

    setLine(next) {
      config = normalizeCountingLine(next, config);
      /* Garis berubah berarti "sisi" lama tidak lagi bermakna; memulai bersih
         lebih jujur daripada menghitung lintasan palsu akibat garis bergeser. */
      lastSide.clear();
    },

    /**
     * Proses jejak satu frame.
     *
     * Mengembalikan daftar lintasan yang terjadi pada frame ini:
     * `[{ trackId, category, subtype, direction }]` dengan direction
     * "in" atau "out".
     */
    process(tracks, frameWidth, frameHeight) {
      if (!config.enabled || !frameWidth || !frameHeight) return [];

      const crossings = [];
      const seen = new Set();

      for (const track of tracks) {
        seen.add(track.id);
        const side = sideOf(config, track.centroid, frameWidth, frameHeight);
        const previous = lastSide.get(track.id);

        /*
          Titik yang tepat berada di garis diabaikan: tandanya nol, dan
          memperlakukannya sebagai sisi tersendiri akan menghasilkan dua
          lintasan untuk satu kali lewat.
        */
        if (side !== 0) {
          if (previous !== undefined && previous !== 0 && previous !== side) {
            const towardsPositive = side > 0;
            const isIn = config.inDirection === "positive" ? towardsPositive : !towardsPositive;
            crossings.push({
              trackId: track.id,
              category: track.category,
              subtype: track.subtype ?? null,
              direction: isIn ? "in" : "out",
            });
          }
          lastSide.set(track.id, side);
        }
      }

      // Jejak yang sudah hilang tidak perlu diingat sisinya.
      for (const id of [...lastSide.keys()]) {
        if (!seen.has(id)) lastSide.delete(id);
      }

      return crossings;
    },

    reset() { lastSide.clear(); },
  };
}

/** Wadah cacah kumulatif, dipisah per kategori dan arah. */
export function createCounters() {
  return {
    human: { in: 0, out: 0 },
    vehicle: { in: 0, out: 0 },
    vehicleByType: {},
  };
}

/** Terapkan satu lintasan ke wadah cacah. */
export function applyCrossing(counters, crossing) {
  const bucket = counters[crossing.category];
  if (!bucket) return counters;
  bucket[crossing.direction] += 1;
  if (crossing.category === "vehicle" && crossing.subtype) {
    const byType = counters.vehicleByType[crossing.subtype]
      || (counters.vehicleByType[crossing.subtype] = { in: 0, out: 0 });
    byType[crossing.direction] += 1;
  }
  return counters;
}

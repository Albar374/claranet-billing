/*
  PENGENDARA BUKAN PEJALAN KAKI.

  Keluhan "motor malah dikira human" sebenarnya bukan kesalahan klasifikasi
  model. Ketika sebuah motor lewat, COCO-SSD mengeluarkan DUA kotak yang
  keduanya benar: "motorcycle" untuk motornya dan "person" untuk orang yang
  mengendarainya. Pengendara itu memang manusia.

  Yang salah adalah apa yang dilakukan sistem dengan kotak kedua: penghitung
  orang ikut bertambah setiap kali ada motor melintas, sehingga angka "orang"
  di sebuah jalan menjadi kurang lebih sama dengan angka "motor". Dari sudut
  pandang pengguna itu terlihat persis seperti motor yang dikira manusia.

  Berkas ini memisahkan pengendara dari pejalan kaki lewat geometri kotaknya,
  bukan lewat kelas — satu-satunya informasi yang tersedia, karena model tidak
  mengeluarkan konsep "pengendara".
*/

/** Kelas kendaraan yang penumpangnya tergambar menyatu dengan kendaraannya. */
const KENDARAAN_TERBUKA = new Set(["motorcycle", "bicycle"]);

/**
 * Berapa bagian kotak orang yang harus berada di dalam kotak kendaraan.
 *
 * Disetel untuk bentuk orang yang sedang duduk di atas kendaraan roda dua:
 * tubuh atasnya menonjol di atas kendaraan sementara kaki dan pinggulnya
 * berada di dalam kotak kendaraan, sehingga tumpang tindihnya khas berkisar
 * setengah. Ambang 0,35 menangkap itu tanpa ikut menelan pejalan kaki yang
 * kebetulan berdiri di depan motor terparkir, yang tumpang tindihnya jauh
 * lebih kecil.
 *
 * IoU biasa TIDAK dipakai di sini. Kotak orang dan kotak motor berukuran
 * sangat berbeda, dan IoU menghukum selisih ukuran itu — pengendara sungguhan
 * sering hanya mencapai IoU 0,2 sehingga lolos. Yang relevan adalah seberapa
 * banyak ORANG-nya berada di dalam kendaraan, jadi pembaginya luas kotak
 * orang, bukan gabungan keduanya.
 */
export const AMBANG_PENGENDARA = 0.35;

/** Luas perpotongan dua kotak [x, y, lebar, tinggi]. */
function luasPerpotongan(a, b) {
  const x1 = Math.max(a[0], b[0]);
  const y1 = Math.max(a[1], b[1]);
  const x2 = Math.min(a[0] + a[2], b[0] + b[2]);
  const y2 = Math.min(a[1] + a[3], b[1] + b[3]);
  if (x2 <= x1 || y2 <= y1) return 0;
  return (x2 - x1) * (y2 - y1);
}

/**
 * Seberapa besar bagian `orang` yang berada di dalam `kendaraan`, 0..1.
 */
export function bagianDiDalam(orang, kendaraan) {
  const luasOrang = orang[2] * orang[3];
  if (!(luasOrang > 0)) return 0;
  return luasPerpotongan(orang, kendaraan) / luasOrang;
}

/**
 * Tandai kotak "person" yang sebenarnya pengendara.
 *
 * Kotaknya TIDAK dibuang. Menghapusnya berarti menyembunyikan orang yang
 * benar-benar ada di gambar, dan operator yang melihat seorang pengendara
 * tanpa kotak akan menyimpulkan deteksinya gagal. Yang ditambahkan hanya
 * penanda `rider`, dan penghitung orang yang memakainya untuk tidak ikut
 * menghitung mereka.
 *
 * @param {Array<{class: string, bbox: number[], score: number}>} predictions
 * @returns {Array} salinan dengan `rider: true` pada yang terdeteksi mengendarai
 */
export function tandaiPengendara(predictions) {
  if (!Array.isArray(predictions) || predictions.length === 0) return [];

  const kendaraan = predictions.filter(
    (p) => p && KENDARAAN_TERBUKA.has(String(p.class)) && Array.isArray(p.bbox),
  );
  if (kendaraan.length === 0) {
    return predictions.map((p) => ({ ...p, rider: false }));
  }

  return predictions.map((p) => {
    if (!p || String(p.class) !== "person" || !Array.isArray(p.bbox)) {
      return { ...p, rider: false };
    }
    const mengendarai = kendaraan.some(
      (v) => bagianDiDalam(p.bbox, v.bbox) >= AMBANG_PENGENDARA,
    );
    return { ...p, rider: mengendarai };
  });
}

/**
 * Kotak yang layak dihitung sebagai orang (pejalan kaki).
 *
 * Dipakai penghitung; tampilan tetap memakai daftar lengkap.
 */
export function orangYangDihitung(predictions) {
  return tandaiPengendara(predictions).filter(
    (p) => String(p.class) === "person" && !p.rider,
  );
}

/*
  DIBUANG DI SUMBER, BUKAN HANYA DI PENGHITUNG.

  Penandaan di atas dulu hanya dipakai `summarizeDetections` — angka
  "terlihat" di layar. Tiga pemakai lain tidak pernah melihatnya:
  - event/notifikasi/rekaman: motor yang lewat tercatat sebagai event
    "person", tempat keluhan "motor dikira human" paling sering terlihat;
  - penghitung lintasan: setiap motor yang melewati garis terhitung DUA kali,
    sekali kendaraan, sekali orang;
  - kamera tanpa mode "vehicle": kotak motornya sudah tersaring oleh mode
    sebelum pengendaranya bisa dikenali, sehingga pengendara lolos sebagai
    orang.

  Karena itu ini harus berjalan pada keluaran model APA ADANYA, sebelum
  penyaringan mode — satu-satunya titik di mana kotak motor pasti masih ada.
*/

/**
 * Hasil deteksi tanpa kotak "person" milik pengendara.
 * Kotak lain, termasuk motornya, tidak disentuh.
 */
export function buangPengendara(predictions) {
  return tandaiPengendara(predictions)
    .filter((p) => !p.rider)
    .map(({ rider, ...p }) => p);
}

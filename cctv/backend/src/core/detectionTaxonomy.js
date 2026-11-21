import { tandaiPengendara } from "./riderSuppression.js";

/**
 * Penggolongan hasil deteksi objek menjadi kategori yang berarti bagi CCTV.
 *
 * Model COCO-SSD mengeluarkan 80 kelas benda sehari-hari — dari "person" dan
 * "car" sampai "toothbrush". Yang relevan untuk pengawasan hanya sebagian
 * kecil, dan beberapa kelas perlu digabung: "car", "truck", "bus", dan
 * "motorcycle" semuanya kendaraan, tetapi jenisnya tetap perlu dibedakan untuk
 * laporan.
 *
 * Modul ini murni pemetaan, tanpa efek samping, supaya aturannya bisa diuji
 * langsung dan tidak tersebar di dalam pipeline video.
 */

/** Kelas COCO yang dianggap manusia. */
const HUMAN_CLASSES = new Set(["person"]);

/**
 * Kelas kendaraan beserta jenisnya.
 *
 * Sepeda dimasukkan sebagai kendaraan karena ikut terhitung di jalur masuk
 * dan keluar, tetapi jenisnya dibedakan agar laporan tidak mencampurnya
 * dengan kendaraan bermotor.
 */
const VEHICLE_CLASSES = new Map([
  ["car", "car"],
  ["motorcycle", "motorcycle"],
  ["bus", "bus"],
  ["truck", "truck"],
  ["bicycle", "bicycle"],
]);

/** Hewan peliharaan dan ternak — dipertahankan dari perilaku sebelumnya. */
const PET_CLASSES = new Set(["cat", "dog", "bird", "horse", "sheep", "cow"]);

export const DETECTION_CATEGORIES = Object.freeze(["human", "vehicle", "pet", "face", "other"]);

/** Jenis kendaraan yang dikenali, untuk keperluan tampilan dan laporan. */
export const VEHICLE_TYPES = Object.freeze([...new Set(VEHICLE_CLASSES.values())]);

/**
 * Mode deteksi yang bisa dinyalakan per kamera.
 *
 * "pixel" adalah mesin selisih piksel yang sudah ada (tanpa AI); sisanya
 * memerlukan model. "faceRecognition" menyiratkan "face": mengenali seseorang
 * mustahil tanpa lebih dulu menemukan wajahnya.
 */
export const DETECTION_MODES = Object.freeze([
  "pixel",
  "human",
  "vehicle",
  "pet",
  "object",
  "face",
  "faceRecognition",
]);

export function normalizeDetectionModes(modes) {
  const list = Array.isArray(modes) ? modes.map(String) : [];
  const valid = list.filter((m) => DETECTION_MODES.includes(m));
  // Mengenali wajah tanpa mendeteksinya lebih dulu tidak mungkin.
  if (valid.includes("faceRecognition") && !valid.includes("face")) valid.push("face");
  return [...new Set(valid)];
}

/**
 * Golongkan satu hasil deteksi.
 * Mengembalikan `{ category, subtype }`; subtype hanya terisi untuk kendaraan.
 */
export function classifyDetection(prediction) {
  const cls = String(prediction?.class || "").toLowerCase();
  if (HUMAN_CLASSES.has(cls)) return { category: "human", subtype: null };
  if (VEHICLE_CLASSES.has(cls)) return { category: "vehicle", subtype: VEHICLE_CLASSES.get(cls) };
  if (PET_CLASSES.has(cls)) return { category: "pet", subtype: null };
  return { category: "other", subtype: null };
}

/**
 * Apakah hasil deteksi ini diminta oleh setelan kamera?
 *
 * "object" berarti benda apa pun DI LUAR manusia dan hewan — dipertahankan
 * dari perilaku sebelumnya agar kamera yang sudah memakainya tidak berubah
 * arti setelah penambahan kategori baru.
 */
export function isWantedByModes(prediction, modes) {
  const wanted = normalizeDetectionModes(modes);
  const { category } = classifyDetection(prediction);
  if (category === "human") return wanted.includes("human");
  if (category === "vehicle") return wanted.includes("vehicle") || wanted.includes("object");
  if (category === "pet") return wanted.includes("pet");
  return wanted.includes("object");
}

/**
 * Ringkas sekumpulan deteksi menjadi cacah per kategori.
 *
 * Ini cacah SESAAT — berapa objek yang terlihat pada satu frame. Berbeda dari
 * penghitungan lintasan (lihat countingLine), yang menghitung berapa objek
 * MELEWATI sebuah garis sepanjang waktu.
 */
export function summarizeDetections(predictions) {
  const summary = {
    human: 0,
    vehicle: 0,
    pet: 0,
    other: 0,
    vehicleByType: {},
  };
  /*
    Pengendara tidak ikut dihitung sebagai manusia.

    Satu motor yang lewat menghasilkan dua kotak yang keduanya benar —
    "motorcycle" dan "person" untuk yang mengendarainya — sehingga angka orang
    di sebuah jalan menjadi kurang lebih sama dengan angka motor. Bagi
    pengguna itu terbaca sebagai motor yang dikira manusia. Motornya tetap
    dihitung sebagai kendaraan; yang dihentikan hanya penghitungan gandanya.
  */
  for (const p of tandaiPengendara(predictions || [])) {
    const { category, subtype } = classifyDetection(p);
    if (category === "human" && p.rider) continue;
    summary[category] = (summary[category] || 0) + 1;
    if (category === "vehicle" && subtype) {
      summary.vehicleByType[subtype] = (summary.vehicleByType[subtype] || 0) + 1;
    }
  }
  return summary;
}

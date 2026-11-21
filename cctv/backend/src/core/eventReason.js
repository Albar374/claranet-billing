/*
  ALASAN SEBUAH EVENT, DAN KAPAN EVENT YANG SEDANG BERJALAN DINAIKKAN.

  Setiap kamera hanya punya satu event aktif. Gerakan piksel selalu tiba
  lebih dulu — mesin gerak sinkron, AI baru menjawab ratusan milidetik
  kemudian — sehingga orang yang masuk membuka event "motion", lalu deteksi
  "person" sesudahnya hanya MEMPERPANJANG event itu. Tipenya tidak pernah
  berubah.

  Akibatnya terukur pada 24 Okt: event "person" hampir hanya lahir dari
  benda yang TIDAK PERNAH bergerak (kursi, tas, meja — tidak ada gerak
  piksel yang mendahului), sementara orang sungguhan tercatat sebagai
  "motion". Event yang sedang berjalan karena itu dinaikkan ketika AI
  memastikan kelas yang lebih penting.
*/

const HEWAN = ["cat", "dog", "bird", "horse", "sheep", "cow"];
const KENDARAAN = ["car", "motorcycle", "bus", "truck", "bicycle"];

/** Makin tinggi makin penting. Tipe tak dikenal dianggap setara gerak. */
export function peringkatAlasan(reason) {
  if (reason === "person") return 2;
  if (HEWAN.includes(reason) || KENDARAAN.includes(reason)) return 1;
  return 0;
}

/**
 * Alasan event untuk satu hasil deteksi, menurut mode kamera.
 * Sama dengan aturan lama, kecuali bila beberapa kelas cocok: dulu yang
 * PERTAMA di daftar menang ("motorcycle" mengalahkan "person" yang ada di
 * belakangnya), sekarang yang paling penting.
 *
 * @returns {{ shouldTrigger: boolean, reason: string }}
 */
export function pilihAlasan(predictions, modes) {
  const pixel = modes.includes("pixel");
  if (!predictions || predictions.length === 0) return { shouldTrigger: pixel, reason: "motion" };
  let reason = null;
  for (const p of predictions) {
    let calon = null;
    if (modes.includes("human") && p.class === "person") calon = "person";
    else if (modes.includes("pet") && HEWAN.includes(p.class)) calon = p.class;
    else if (modes.includes("vehicle") && KENDARAAN.includes(p.class)) calon = p.class;
    if (calon && (reason === null || peringkatAlasan(calon) > peringkatAlasan(reason))) reason = calon;
  }
  if (reason) return { shouldTrigger: true, reason };
  return { shouldTrigger: pixel, reason: "motion" };
}

/** Apakah event aktif beralasan `lama` perlu dinaikkan ke `baru`. */
export function perluDinaikkan(lama, baru) {
  return peringkatAlasan(baru) > peringkatAlasan(lama);
}

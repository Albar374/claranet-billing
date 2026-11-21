/**
 * Pencocokan wajah terhadap daftar orang terdaftar.
 *
 * Model wajah mengubah setiap wajah menjadi deretan 128 angka (descriptor).
 * Dua foto orang yang sama menghasilkan deretan yang berdekatan; orang berbeda
 * menghasilkan yang berjauhan. "Mengenali" berarti mencari orang terdaftar
 * dengan jarak terdekat, lalu memutuskan apakah jaraknya cukup dekat untuk
 * diyakini.
 *
 * Logika ini sengaja dipisah dari modelnya supaya bisa diuji sepenuhnya tanpa
 * memuat bobot apa pun — bagian yang paling mudah salah (ambang, orang dengan
 * beberapa foto, penanganan "tidak dikenal") justru ada di sini.
 */

/**
 * Batas jarak agar sebuah wajah dianggap cocok.
 *
 * 0,6 adalah nilai yang lazim dipakai untuk descriptor 128 dimensi: cukup
 * longgar untuk menerima perbedaan pencahayaan dan sudut, cukup ketat untuk
 * menolak orang lain. Dibuat bisa diatur karena keseimbangan yang tepat
 * bergantung pada kualitas kamera dan foto pendaftaran.
 */
export const DEFAULT_MATCH_THRESHOLD = 0.6;

/** Jarak Euclidean dua descriptor. */
export function descriptorDistance(a, b) {
  if (!a || !b || a.length !== b.length) return Infinity;
  let sum = 0;
  for (let i = 0; i < a.length; i += 1) {
    const d = a[i] - b[i];
    sum += d * d;
  }
  return Math.sqrt(sum);
}

/**
 * Jarak seseorang terhadap sebuah wajah.
 *
 * Satu orang boleh punya beberapa foto pendaftaran (wajah lurus, menyamping,
 * berkacamata). Yang dipakai adalah jarak TERDEKAT di antara semuanya — satu
 * foto yang cocok sudah cukup untuk mengenali, dan memakai rata-rata justru
 * membuat foto yang kurang mirip menghukum yang sudah cocok.
 */
export function distanceToPerson(descriptor, person) {
  let best = Infinity;
  for (const known of person?.descriptors || []) {
    const d = descriptorDistance(descriptor, known);
    if (d < best) best = d;
  }
  return best;
}

/**
 * Cari orang terdaftar yang paling cocok dengan sebuah wajah.
 *
 * Mengembalikan `{ personId, name, distance, confidence }`, atau `null` bila
 * tidak ada yang cukup dekat. Sengaja mengembalikan null alih-alih tebakan
 * terbaik: menampilkan nama yang salah pada rekaman pengawasan lebih berbahaya
 * daripada menampilkan "tidak dikenal".
 */
export function matchFace(descriptor, people, threshold = DEFAULT_MATCH_THRESHOLD) {
  let best = null;
  for (const person of people || []) {
    const distance = distanceToPerson(descriptor, person);
    if (distance < (best?.distance ?? Infinity)) {
      best = { personId: person.id, name: person.name, distance };
    }
  }
  if (!best || best.distance > threshold) return null;
  return {
    ...best,
    /* Keyakinan sebagai angka 0..1 yang bisa ditampilkan. Jarak nol berarti
       identik; tepat di ambang berarti nyaris tidak diyakini. */
    confidence: Math.max(0, Math.min(1, 1 - best.distance / threshold)),
  };
}

/**
 * Pasangkan wajah-wajah pada satu frame dengan orang terdaftar.
 *
 * Satu orang tidak boleh muncul dua kali dalam satu frame: bila dua wajah
 * sama-sama paling mirip ke orang yang sama, hanya yang paling dekat yang
 * diberi nama, sisanya "tidak dikenal". Tanpa aturan ini, dua orang bersaudara
 * bisa dilaporkan sebagai orang yang sama, dua kali.
 */
export function matchFaces(faces, people, threshold = DEFAULT_MATCH_THRESHOLD) {
  const candidates = [];
  for (let i = 0; i < (faces || []).length; i += 1) {
    const match = matchFace(faces[i].descriptor, people, threshold);
    if (match) candidates.push({ faceIndex: i, ...match });
  }
  candidates.sort((a, b) => a.distance - b.distance);

  const usedPeople = new Set();
  const usedFaces = new Set();
  const assigned = new Map();
  for (const c of candidates) {
    if (usedPeople.has(c.personId) || usedFaces.has(c.faceIndex)) continue;
    usedPeople.add(c.personId);
    usedFaces.add(c.faceIndex);
    assigned.set(c.faceIndex, c);
  }

  return (faces || []).map((face, i) => ({
    ...face,
    match: assigned.get(i) || null,
  }));
}

/** Rapikan satu descriptor dari model menjadi array angka biasa. */
export function normalizeDescriptor(value) {
  if (!value) return null;
  const arr = Array.from(value, Number);
  if (!arr.length || arr.some((n) => !Number.isFinite(n))) return null;
  return arr;
}

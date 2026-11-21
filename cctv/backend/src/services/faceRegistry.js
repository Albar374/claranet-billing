import path from "node:path";
import { JsonStore } from "../core/jsonStore.js";
import { config } from "../core/config.js";
import { DEFAULT_MATCH_THRESHOLD, normalizeDescriptor } from "../core/faceMatching.js";

/**
 * Daftar orang yang dikenali sistem.
 *
 * Yang disimpan hanya descriptor — deretan 128 angka hasil model — bukan foto.
 * Descriptor tidak bisa dikembalikan menjadi wajah, jadi menyimpannya jauh
 * lebih tidak berisiko daripada menyimpan kumpulan foto wajah orang, dan
 * ukurannya pun kecil.
 */

const store = new JsonStore(path.join(config.dataDir, "faces.json"), []);

export function normalizePerson(input, existing = {}) {
  const descriptors = (Array.isArray(input.descriptors) ? input.descriptors : existing.descriptors || [])
    .map(normalizeDescriptor)
    .filter(Boolean);

  return {
    id: existing.id || input.id || `face_${Date.now().toString(36)}_${Math.random().toString(36).slice(2, 8)}`,
    name: String(input.name ?? existing.name ?? "").trim(),
    note: String(input.note ?? existing.note ?? "").trim(),
    descriptors,
    createdAt: existing.createdAt || new Date().toISOString(),
    updatedAt: new Date().toISOString(),
  };
}

/**
 * Daftar orang. `withDescriptors` sengaja harus diminta eksplisit: deretan
 * angka itu besar dan tidak ada gunanya di layar.
 */
/**
 * Bentuk orang yang aman dikirim ke peramban.
 *
 * SATU tempat, dipakai SEMUA jalur yang mengembalikan orang.
 *
 * Sebelumnya hanya `listPeople` yang membuang descriptor, sementara jalur
 * tulis (`upsertPerson`, `addSample`) mengembalikan objek mentah — sehingga
 * 128 angka ciri wajah ikut terkirim ke peramban tepat setelah didaftarkan,
 * padahal daftar yang dibaca sesudahnya bersih. Membersihkan di satu jalur
 * saja tidak cukup: yang menentukan adalah jalur yang TIDAK diingat.
 */
export function publicPerson(person) {
  return {
    id: person.id,
    name: person.name,
    note: person.note,
    sampleCount: Array.isArray(person.descriptors) ? person.descriptors.length : 0,
    createdAt: person.createdAt,
    updatedAt: person.updatedAt,
  };
}

export async function listPeople({ withDescriptors = false } = {}) {
  const people = await store.read();
  return withDescriptors ? people : people.map(publicPerson);
}

export async function getPerson(id) {
  return (await store.read()).find((p) => p.id === id) || null;
}

export async function upsertPerson(payload, id = null) {
  if (!String(payload?.name || "").trim()) {
    throw Object.assign(new Error("Nama orang wajib diisi"), { status: 400 });
  }
  let saved = null;
  await store.update((people) => {
    const existing = id ? people.find((p) => p.id === id) : null;
    saved = normalizePerson(payload, existing || {});
    if (!saved.descriptors.length) {
      throw Object.assign(
        new Error("Minimal satu contoh wajah diperlukan untuk mendaftarkan orang"),
        { status: 400 },
      );
    }
    return existing
      ? people.map((p) => (p.id === saved.id ? saved : p))
      : [...people, saved];
  });
  return publicPerson(saved);
}

/**
 * Tambahkan contoh wajah baru pada orang yang sudah terdaftar.
 *
 * Beberapa contoh membuat pengenalan jauh lebih tahan terhadap perbedaan sudut
 * dan pencahayaan — lihat distanceToPerson, yang memakai jarak terdekat di
 * antara semua contoh.
 */
export async function addSample(id, descriptor) {
  const clean = normalizeDescriptor(descriptor);
  if (!clean) throw Object.assign(new Error("Contoh wajah tidak sah"), { status: 400 });

  let saved = null;
  await store.update((people) => people.map((p) => {
    if (p.id !== id) return p;
    saved = { ...p, descriptors: [...p.descriptors, clean], updatedAt: new Date().toISOString() };
    return saved;
  }));
  if (!saved) throw Object.assign(new Error("Orang tidak ditemukan"), { status: 404 });
  return publicPerson(saved);
}

export async function deletePerson(id) {
  let deleted = false;
  await store.update((people) => {
    deleted = people.some((p) => p.id === id);
    return people.filter((p) => p.id !== id);
  });
  return deleted;
}

/** Ambang kecocokan yang berlaku; bisa disetel lewat konfigurasi. */
export function matchThreshold() {
  const n = Number(config.faceMatchThreshold);
  return Number.isFinite(n) && n > 0 && n < 2 ? n : DEFAULT_MATCH_THRESHOLD;
}

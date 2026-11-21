import { listCameras } from "./cameraService.js";
import { defaultGroupSettings, groupStore, mergeGroups, normalizeGroup } from "../core/groupStore.js";

export { defaultGroupSettings, normalizeGroup };

/**
 * Setelan tampilan per grup kamera.
 *
 * Grup di sini adalah `site` pada kamera — konsep yang sudah dipakai untuk
 * hak akses (allowedGroups), jadi tidak ada pengelompokan tandingan yang harus
 * dijaga selaras.
 *
 * Yang diatur: profil stream mana yang dipakai untuk tampilan grid dan untuk
 * tampilan satu kamera. Pemisahan ini yang menentukan lancar-tidaknya
 * dashboard. Menarik main-stream untuk setiap kotak di grid membuat PC
 * penonton harus mendekode semuanya sekaligus; diukur di lapangan, delapan
 * kanal 2304x1296 @25fps berarti ~597 megapiksel per detik, sedangkan
 * sub-stream 640x352 hanya ~22 — sekitar 27 kali lebih ringan. Saat satu
 * kamera dibuka besar, main-stream dipakai lagi karena hanya satu yang
 * didekode.
 */


/**
 * Semua grup yang benar-benar dipakai kamera, digabung dengan setelan
 * tersimpan. Grup diturunkan dari kamera supaya daftarnya tidak pernah
 * berisi grup hantu yang kameranya sudah dihapus.
 */
export async function listGroups() {
  const [cameras, saved] = await Promise.all([listCameras(), groupStore.read()]);
  return mergeGroups(cameras, saved);
}

/**
 * Hapus setelan sebuah grup.
 *
 * Hanya boleh untuk grup yang TIDAK lagi dipakai kamera mana pun. Menghapus
 * setelan grup yang masih berisi kamera akan mengembalikan kamera-kamera itu
 * ke profil bawaan tanpa ada yang memintanya — perubahan senyap pada kualitas
 * aliran yang sedang ditonton orang.
 */
export async function deleteGroup(name) {
  const key = String(name || "").trim();
  if (!key) throw Object.assign(new Error("Nama grup wajib diisi"), { status: 400 });

  const cameras = await listCameras();
  const dipakai = cameras.filter((c) => String(c.site || "Default").trim() === key).length;
  if (dipakai > 0) {
    throw Object.assign(
      new Error(`Grup "${key}" masih dipakai ${dipakai} kamera. Pindahkan kameranya lebih dulu.`),
      { status: 409 },
    );
  }

  let terhapus = false;
  await groupStore.update((groups) => {
    terhapus = groups.some((g) => g.name === key);
    return groups.filter((g) => g.name !== key);
  });
  return { deleted: terhapus };
}

/** Setelan satu grup; selalu mengembalikan nilai, memakai bawaan bila belum diatur. */
export async function getGroup(name) {
  const key = String(name || "").trim();
  const saved = (await groupStore.read()).find((g) => g.name === key);
  return { ...defaultGroupSettings(key), ...(saved || {}) };
}

export async function updateGroup(name, payload) {
  const key = String(name || "").trim();
  if (!key) throw Object.assign(new Error("Nama grup wajib diisi"), { status: 400 });

  let updated = null;
  await groupStore.update((groups) => {
    const existing = groups.find((g) => g.name === key);
    updated = normalizeGroup({ ...payload, name: key }, existing || defaultGroupSettings(key));
    return existing
      ? groups.map((g) => (g.name === key ? updated : g))
      : [...groups, updated];
  });
  return updated;
}

/**
 * Profil yang berlaku untuk sebuah kamera pada suatu jenis tampilan.
 * `view` adalah "grid" atau "single".
 */
export async function profileFor(camera, view) {
  const group = await getGroup(camera?.site || "Default");
  return view === "single" ? group.singleProfile : group.gridProfile;
}

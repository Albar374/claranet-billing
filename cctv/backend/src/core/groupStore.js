import path from "node:path";
import { JsonStore } from "./jsonStore.js";
import { config } from "./config.js";
import { normalizeStreamProfile } from "./cctv.js";

/**
 * Penyimpanan setelan grup, terpisah dari layanannya.
 *
 * Dipisah supaya layanan kamera bisa membaca setelan grup TANPA bergantung
 * pada layanan grup — yang justru membaca daftar kamera untuk menurunkan grup
 * mana saja yang ada. Kalau keduanya saling impor, urutan pemuatan modul jadi
 * rapuh dan gagalnya baru terlihat saat dijalankan.
 */

export const groupStore = new JsonStore(path.join(config.dataDir, "groups.json"), []);

/**
 * Ukuran grid yang boleh dipilih: NxN.
 *
 * Disalin dari daftar yang sama di frontend (`dashboardView.ts`) dan sengaja
 * divalidasi ulang di sini: nilai yang datang lewat API tidak boleh dipercaya
 * hanya karena UI-nya membatasi pilihan.
 */
export const GROUP_GRID_SIZES = Object.freeze([2, 23, 3, 4, 6]);

/** Ukuran grid yang sah, atau null bila grup memakai bawaan pengguna. */
export function normalizeGridSize(value) {
  if (value === null || value === undefined || value === "") return null;
  const n = Number(value);
  return GROUP_GRID_SIZES.includes(n) ? n : null;
}

/** Bawaan untuk grup yang belum pernah diatur. */
export function defaultGroupSettings(name) {
  return {
    name: String(name || "").trim(),
    /* Grid menampilkan banyak kamera sekaligus, jadi aliran ringan. */
    gridProfile: "sub",
    /* Satu kamera dibuka besar: hanya satu yang didekode, jadi kualitas penuh. */
    singleProfile: "main",
    /*
      null = ikuti pilihan pengguna, bukan "belum diatur lalu dipaksa 3".
      Tiap lokasi punya jumlah kamera yang berbeda; memaksa satu angka untuk
      semua grup membuat grup berisi 4 kamera tampil di petak 6x6 yang kosong
      melompong, atau grup berisi 16 kamera terpotong di petak 2x2.
    */
    gridSize: null,
    updatedAt: null,
  };
}

export function normalizeGroup(input, existing = {}) {
  const name = String(input.name ?? existing.name ?? "").trim();
  return {
    name,
    gridProfile: normalizeStreamProfile(input.gridProfile ?? existing.gridProfile ?? "sub"),
    singleProfile: normalizeStreamProfile(input.singleProfile ?? existing.singleProfile ?? "main"),
    gridSize: normalizeGridSize(input.gridSize ?? existing.gridSize ?? null),
    updatedAt: new Date().toISOString(),
  };
}

/** Peta nama grup -> setelannya. */
export async function readGroupMap() {
  const saved = await groupStore.read();
  return new Map(saved.map((g) => [g.name, g]));
}

/**
 * Lekatkan profil aliran yang berlaku pada sebuah kamera.
 *
 * Dikirim bersama data kamera supaya sisi peramban tidak perlu menarik
 * setelan grup sebagai permintaan terpisah — satu permintaan lebih sedikit di
 * setiap pemuatan halaman, dan komponen yang menampilkan kamera tidak jadi
 * bergantung pada lapisan query.
 */
export function withGroupProfiles(camera, groupMap) {
  const site = String(camera?.site || "Default").trim() || "Default";
  const group = groupMap.get(site) || defaultGroupSettings(site);
  return {
    ...camera,
    gridProfile: normalizeStreamProfile(group.gridProfile),
    singleProfile: normalizeStreamProfile(group.singleProfile),
  };
}

/**
 * Gabungkan grup yang DIPAKAI kamera dengan grup yang TERSIMPAN setelannya.
 *
 * KENAPA KEDUANYA, BUKAN HANYA YANG DIPAKAI
 * Semula daftar grup diturunkan murni dari `site` pada kamera, dengan alasan
 * agar tidak ada "grup hantu" yang kameranya sudah dihapus. Alasan itu masuk
 * akal, tetapi punya akibat yang tidak diinginkan: grup yang baru dibuat —
 * dan memang belum berisi kamera — langsung lenyap dari daftar, sehingga tidak
 * mungkin membuat grup lalu memindahkan kamera ke dalamnya.
 *
 * Grup kosong kini tetap ditampilkan dengan `cameraCount: 0`. Yang membedakan
 * grup baru dari grup terbengkalai adalah penggunanya, bukan tebakan kita —
 * jadi grup kosong bisa dihapus secara tegas, bukan hilang diam-diam.
 *
 * Murni, supaya penggabungannya bisa diuji tanpa menyentuh berkas atau kamera.
 */
export function mergeGroups(cameras, saved) {
  const jumlahPerSite = new Map();
  for (const camera of Array.isArray(cameras) ? cameras : []) {
    const site = String(camera?.site || "Default").trim() || "Default";
    jumlahPerSite.set(site, (jumlahPerSite.get(site) || 0) + 1);
  }

  const tersimpan = new Map(
    (Array.isArray(saved) ? saved : [])
      .filter((g) => String(g?.name || "").trim())
      .map((g) => [String(g.name).trim(), g]),
  );

  const semuaNama = new Set([...jumlahPerSite.keys(), ...tersimpan.keys()]);

  return [...semuaNama]
    .map((name) => ({
      ...defaultGroupSettings(name),
      ...(tersimpan.get(name) || {}),
      name,
      cameraCount: jumlahPerSite.get(name) || 0,
    }))
    .sort((a, b) => a.name.localeCompare(b.name));
}

import path from "node:path";
import { config } from "./config.js";
import { JsonStore } from "./jsonStore.js";

const blacklistStore = new JsonStore(path.join(config.dataDir, "blacklist.json"), []);
let cleanupInterval = null;

// Menginisialisasi blacklist dan memulai auto-cleanup
export async function initializeBlacklist() {
  await blacklistStore.read();
  if (cleanupInterval) clearInterval(cleanupInterval);
  cleanupInterval = setInterval(() => void runBlacklistCleanup(), 60 * 60 * 1000); // 1 jam sekali
}

export async function stopBlacklist() {
  if (cleanupInterval) clearInterval(cleanupInterval);
}

// Menambahkan token ke blacklist
export async function revokeToken(jti, exp) {
  if (!jti) return;
  await blacklistStore.update((list) => {
    // Hindari duplikasi
    if (list.some((item) => item.jti === jti)) return list;
    return [...list, { jti, exp: exp ?? null }];
  });
}

// Memeriksa apakah token ada di blacklist
export async function isTokenRevoked(jti) {
  if (!jti) return false;
  const list = await blacklistStore.read();
  return list.some((item) => item.jti === jti);
}

/*
  Dulu entri dibuang begitu exp lewat, karena tokennya sudah mati sendiri.
  Kini token tidak kedaluwarsa (lihat core/auth.js), jadi entri harus
  disimpan selamanya: membuangnya menghidupkan lagi token yang sudah logout.
  Satu entri per logout, ukurannya kecil. Yang dibuang hanya duplikat.
*/
export async function runBlacklistCleanup() {
  await blacklistStore.update((list) => {
    const seen = new Set();
    return list.filter((item) => item?.jti && !seen.has(item.jti) && seen.add(item.jti));
  });
}

/**
 * Siapa boleh melihat kamera mana — SATU aturan untuk semua route.
 *
 * KENAPA DIPUSATKAN
 * Sebelumnya tiap route menulis pemeriksaannya sendiri dan hasilnya saling
 * bertentangan: akun non-admin tanpa grup mendapat daftar kamera KOSONG
 * (cameraRoutes, statRoutes), tetapi tetap boleh membuka stream dan event
 * SEMUA kamera (streamRoutes, eventRoutes) — dan analitik serta aksi per
 * kamera (restart, PTZ, hapus) tidak memeriksa sama sekali.
 *
 * ATURANNYA
 * - admin, atau server tanpa autentikasi: semua kamera.
 * - cameraAccess "all": semua kamera.
 * - cameraAccess "selected": kamera yang grupnya ada di `allowedGroups`
 *   (kamera baru di grup itu otomatis ikut) ATAU id-nya ada di
 *   `allowedCameras` (kamera satuan, dari DVR mana pun).
 *
 * Akun lama yang belum punya `cameraAccess` dianggap "selected": yang tidak
 * dipilih tertutup. Lebih aman salah menutup daripada salah membuka.
 */

export const MODE_AKSES = ["all", "selected"];

export function normalizeCameraAccess(value) {
  return MODE_AKSES.includes(value) ? value : "selected";
}

/** Daftar teks unik tanpa isian kosong. */
export function normalizeIdList(value) {
  if (!Array.isArray(value)) return [];
  return [...new Set(value.map((v) => String(v ?? "").trim()).filter(Boolean))];
}

function bebas(auth, requireAuth) {
  return !requireAuth || auth?.role === "admin" || normalizeCameraAccess(auth?.cameraAccess) === "all";
}

export function bolehAksesKamera(auth, camera, { requireAuth = true } = {}) {
  if (!camera || bebas(auth, requireAuth)) return true;
  const grup = Array.isArray(auth?.allowedGroups) ? auth.allowedGroups : [];
  const kamera = Array.isArray(auth?.allowedCameras) ? auth.allowedCameras : [];
  return grup.includes(camera.site) || kamera.includes(camera.id);
}

export function saringKamera(auth, cameras, opsi) {
  return cameras.filter((camera) => bolehAksesKamera(auth, camera, opsi));
}

/**
 * Event menyimpan cameraId dan site saat terjadi. Kamera yang sudah dihapus
 * tetap dinilai dari site event-nya, supaya riwayat lama tidak bocor ke akun
 * yang tidak berhak atas grup itu.
 */
export function bolehAksesEvent(auth, event, opsi) {
  return bolehAksesKamera(auth, { id: event?.cameraId, site: event?.site }, opsi);
}

/** Akun terbatas hanya boleh menaruh kamera di grup yang ia pegang. */
export function bolehPakaiGrup(auth, site, { requireAuth = true } = {}) {
  if (bebas(auth, requireAuth)) return true;
  return Array.isArray(auth?.allowedGroups) && auth.allowedGroups.includes(site);
}

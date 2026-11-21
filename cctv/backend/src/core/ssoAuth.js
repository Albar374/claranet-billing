/**
 * SSO dari aplikasi billing.
 *
 * Billing mencetak token dengan format yang sama seperti token lokal mesin
 * (lihat core/auth.js) dan rahasia yang sama (AUTH_SECRET = CCTV_SSO_SECRET),
 * ditandai `sso: "billing"`. Bedanya:
 * - WAJIB punya `exp` dan ditolak bila sudah lewat (token lokal tanpa exp).
 * - TIDAK dicari di users.json: akun virtual dibentuk dari payload, karena
 *   pengguna & hak aksesnya dikelola di billing.
 * - allowedGroups kosong = SEMUA grup (semantik billing), berbeda dari akun
 *   lokal "selected" yang kosong = tidak ada kamera.
 */
import { MODE_AKSES, normalizeIdList } from "./aksesKamera.js";
import { config } from "./config.js";

const RAHASIA_BAWAAN = new Set(["", "change-this-secret-in-production", "ganti-dengan-secret-panjang-random"]);

/**
 * Token SSO hanya diterima bila AUTH_SECRET benar-benar diisi. Dengan rahasia
 * bawaan, siapa pun bisa mencetak token admin sendiri.
 */
export function rahasiaSsoSah(secret = config.authSecret) {
  const s = String(secret || "");
  return s.length >= 16 && !RAHASIA_BAWAAN.has(s);
}

export const SSO_ISSUER = "billing";
export const PERAN_SSO = Object.freeze(["admin", "teknisi", "guest"]);

const KUNCI_IZIN = [
  "canAddCamera", "canEditCamera", "canDeleteCamera", "canRestartStream",
  "canViewManagement", "canPlayAudio", "canViewStats", "canControlPTZ",
  "canViewPlayback", "canViewEvents", "canManageSettings",
];

const semua = (nilai) => Object.fromEntries(KUNCI_IZIN.map((k) => [k, nilai]));

/*
  Matriks izin per peran, sama dengan titik awal peran di UI asli
  (src/pages/Users.tsx izinBawaanPeran): teknisi = semua kecuali hapus kamera
  & pengaturan; guest billing = penonton (statistik, playback, event, audio;
  PTZ hanya bila payload `canControlPTZ: true`). Admin melewati semua pemeriksaan.
*/
export const IZIN_PERAN_SSO = Object.freeze({
  admin: Object.freeze(semua(true)),
  teknisi: Object.freeze({ ...semua(true), canDeleteCamera: false, canManageSettings: false }),
  guest: Object.freeze({
    ...semua(false),
    canViewStats: true, canViewPlayback: true, canViewEvents: true, canPlayAudio: true, canControlPTZ: false,
  }),
});

export function isSsoPayload(payload) {
  return payload?.sso === SSO_ISSUER;
}

/** Validasi tambahan untuk token SSO yang tanda tangannya sudah sah. */
export function ssoPayloadValid(payload, nowSec = Math.floor(Date.now() / 1000)) {
  if (!isSsoPayload(payload)) return false;
  if (!rahasiaSsoSah()) return false;
  const exp = Number(payload.exp);
  if (!Number.isFinite(exp) || exp <= nowSec) return false;
  if (!PERAN_SSO.includes(payload.role)) return false;
  if (!String(payload.sub || "").trim() || !String(payload.username || "").trim()) return false;
  return true;
}

/** Akun virtual dari payload SSO — bentuknya mengikuti publicUser akun lokal. */
export function akunSso(payload) {
  const role = PERAN_SSO.includes(payload.role) ? payload.role : "guest";
  const allowedGroups = normalizeIdList(payload.allowedGroups);
  const allowedCameras = normalizeIdList(payload.allowedCameras);
  const cameraAccess = role === "admin"
    ? "all"
    : MODE_AKSES.includes(payload.cameraAccess)
      ? payload.cameraAccess
      : (allowedGroups.length || allowedCameras.length ? "selected" : "all");

  const permissions = { ...IZIN_PERAN_SSO[role] };
  // Billing boleh mengirim izin PTZ langsung di payload (top-level).
  if (typeof payload.canControlPTZ === "boolean") permissions.canControlPTZ = payload.canControlPTZ;
  if (payload.permissions && typeof payload.permissions === "object") {
    for (const k of KUNCI_IZIN) {
      if (typeof payload.permissions[k] === "boolean") permissions[k] = payload.permissions[k];
    }
  }

  return {
    id: String(payload.sub),
    username: String(payload.username),
    name: String(payload.name || payload.username),
    role,
    active: true,
    permissions,
    allowedGroups,
    cameraAccess,
    allowedCameras,
    sso: SSO_ISSUER,
    exp: Number(payload.exp),
  };
}

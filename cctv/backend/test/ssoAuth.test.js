import assert from "node:assert/strict";
import crypto from "node:crypto";
import { mkdtemp } from "node:fs/promises";
import os from "node:os";
import path from "node:path";
import test from "node:test";

// config dibaca saat modul diimpor, jadi folder data diarahkan dulu.
process.env.DATA_DIR = await mkdtemp(path.join(os.tmpdir(), "cctv-sso-"));
process.env.AUTH_SECRET = "rahasia-uji-sso-0123456789abcdef";
const { verifyToken } = await import("../src/core/auth.js");
const { config } = await import("../src/core/config.js");
const { bacaAuth, requirePermission } = await import("../src/middleware/authMiddleware.js");
const { bolehAksesKamera, bolehPakaiGrup } = await import("../src/core/aksesKamera.js");
const { revokeToken } = await import("../src/core/tokenBlacklist.js");
const { rahasiaSsoSah } = await import("../src/core/ssoAuth.js");

const now = () => Math.floor(Date.now() / 1000);

/** Cetak token persis seperti App\Services\Cctv\CctvSso di billing. */
function tokenSso(extra = {}) {
  const payload = {
    jti: crypto.randomUUID(), sub: "billing-7", username: "budi", name: "Budi",
    role: "guest", allowedGroups: [], iat: now(), exp: now() + 3600, sso: "billing", ...extra,
  };
  for (const [k, v] of Object.entries(payload)) if (v === undefined) delete payload[k];
  const body = Buffer.from(JSON.stringify(payload)).toString("base64url");
  const sig = crypto.createHmac("sha256", config.authSecret).update(body).digest("base64url");
  return `${body}.${sig}`;
}

const reqDengan = (token) => ({ headers: { authorization: `Bearer ${token}` }, query: {} });

test("token SSO sah diterima tanpa akun di users.json", async () => {
  const hasil = await bacaAuth(reqDengan(tokenSso()));
  assert.equal(hasil.error, undefined);
  assert.equal(hasil.auth.sub, "billing-7");
  assert.equal(hasil.auth.role, "guest");
  assert.equal(hasil.auth.active, true);
  assert.equal(hasil.auth.permissions.canViewPlayback, true);
  assert.equal(hasil.auth.permissions.canEditCamera, false);
});

test("token SSO tanpa exp atau kedaluwarsa ditolak", () => {
  assert.equal(verifyToken(tokenSso({ exp: undefined })), null);
  assert.equal(verifyToken(tokenSso({ exp: now() - 5 })), null);
  assert.equal(verifyToken(tokenSso({ exp: "besok" })), null);
});

test("token SSO dengan role tak dikenal atau tanda tangan salah ditolak", () => {
  assert.equal(verifyToken(tokenSso({ role: "superuser" })), null);
  const t = tokenSso();
  assert.equal(verifyToken(`${t.split(".")[0]}.x${t.split(".")[1].slice(1)}`), null);
});

test("allowedGroups kosong = semua grup; berisi = hanya grup itu", async () => {
  const semua = (await bacaAuth(reqDengan(tokenSso()))).auth;
  assert.equal(semua.cameraAccess, "all");
  assert.equal(bolehAksesKamera(semua, { id: "c1", site: "Gudang" }), true);

  const terbatas = (await bacaAuth(reqDengan(tokenSso({ allowedGroups: ["Kantor"] })))).auth;
  assert.equal(terbatas.cameraAccess, "selected");
  assert.equal(bolehAksesKamera(terbatas, { id: "c1", site: "Gudang" }), false);
  assert.equal(bolehAksesKamera(terbatas, { id: "c2", site: "Kantor" }), true);
  assert.equal(bolehPakaiGrup(terbatas, "Gudang"), false);
});

test("matriks izin teknisi & admin", async () => {
  const teknisi = (await bacaAuth(reqDengan(tokenSso({ role: "teknisi" })))).auth;
  assert.equal(teknisi.permissions.canEditCamera, true);
  assert.equal(teknisi.permissions.canDeleteCamera, false);
  assert.equal(teknisi.permissions.canManageSettings, false);

  let status = 200;
  const res = { status(s) { status = s; return { json() {} }; } };
  requirePermission("canManageSettings")({ auth: teknisi }, res, () => {});
  assert.equal(status, 403);

  const admin = (await bacaAuth(reqDengan(tokenSso({ role: "admin", allowedGroups: ["X"] })))).auth;
  assert.equal(admin.cameraAccess, "all");
  let lolos = false;
  requirePermission("canManageSettings")({ auth: admin }, res, () => { lolos = true; });
  assert.equal(lolos, true);
});

test("token SSO yang sudah logout ditolak", async () => {
  const t = tokenSso();
  const payload = verifyToken(t);
  await revokeToken(payload.jti, payload.exp);
  const hasil = await bacaAuth(reqDengan(t));
  assert.ok(hasil.error);
});

test("SSO ditolak bila AUTH_SECRET kosong/bawaan", () => {
  assert.equal(rahasiaSsoSah(""), false);
  assert.equal(rahasiaSsoSah("change-this-secret-in-production"), false);
  assert.equal(rahasiaSsoSah("pendek"), false);
  assert.equal(rahasiaSsoSah("a".repeat(64)), true);
});

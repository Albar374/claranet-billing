import assert from "node:assert/strict";
import crypto from "node:crypto";
import { mkdtemp } from "node:fs/promises";
import os from "node:os";
import path from "node:path";
import test from "node:test";

// config dibaca saat modul diimpor, jadi folder data diarahkan dulu.
process.env.DATA_DIR = await mkdtemp(path.join(os.tmpdir(), "cctv-sesi-"));
const { createToken, verifyToken } = await import("../src/core/auth.js");
const { config } = await import("../src/core/config.js");
const { isTokenRevoked, revokeToken, runBlacklistCleanup } = await import("../src/core/tokenBlacklist.js");

const user = { id: "u1", username: "operator", role: "guest" };

test("token baru tidak membawa batas waktu", () => {
  const payload = verifyToken(createToken(user));
  assert.equal(payload.sub, "u1");
  assert.equal("exp" in payload, false);
});

test("token lama yang exp-nya sudah lewat tetap diterima, tanda tangan tetap diperiksa", () => {
  // Bentuk token sebelum perubahan: membawa exp, di sini sudah lewat setahun.
  const body = Buffer.from(JSON.stringify({
    jti: "lama", sub: "u1", username: "operator", role: "guest",
    iat: 1, exp: Math.floor(Date.now() / 1000) - 365 * 86400,
  })).toString("base64url");
  const sig = crypto.createHmac("sha256", config.authSecret).update(body).digest("base64url");
  assert.equal(verifyToken(`${body}.${sig}`)?.sub, "u1");
  assert.equal(verifyToken(`${body}.${sig.slice(1)}x`), null);
});

test("token yang sudah logout tetap ditolak, juga setelah pembersihan", async () => {
  const { jti } = verifyToken(createToken(user));
  await revokeToken(jti);           // token baru: tanpa exp
  await revokeToken("jti-lama", 1); // token lama: exp sudah lewat
  await runBlacklistCleanup();
  assert.equal(await isTokenRevoked(jti), true);
  assert.equal(await isTokenRevoked("jti-lama"), true);
});

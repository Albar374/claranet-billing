import crypto from "node:crypto";
import { config } from "./config.js";
import { isSsoPayload, ssoPayloadValid } from "./ssoAuth.js";

function base64url(input) {
  return Buffer.from(input).toString("base64url");
}

function fromBase64url(input) {
  return Buffer.from(input, "base64url").toString("utf8");
}

function sign(value) {
  return crypto.createHmac("sha256", config.authSecret).update(value).digest("base64url");
}

export function createToken(user) {
  const now = Math.floor(Date.now() / 1000);
  const payload = {
    jti: crypto.randomUUID(),
    sub: user.id,
    username: user.username,
    role: user.role,
    allowedGroups: user.allowedGroups || [],
    iat: now,
    /*
      Tanpa exp: sekali login berlaku sampai logout (permintaan pengguna).
      Sesi tetap bisa diputus: logout memasukkan jti ke blacklist, dan akun
      yang dinonaktifkan atau dihapus ditolak bacaAuth pada permintaan
      berikutnya karena ia membaca akun dari basis data.
    */
  };
  const body = base64url(JSON.stringify(payload));
  return `${body}.${sign(body)}`;
}

export function verifyToken(token) {
  if (!token || typeof token !== "string" || !token.includes(".")) return null;
  const [body, sig] = token.split(".");
  const expected = sign(body);
  try {
    const sigBuf = Buffer.from(sig);
    const expBuf = Buffer.from(expected);
    if (sigBuf.length !== expBuf.length || !crypto.timingSafeEqual(sigBuf, expBuf)) return null;
    const payload = JSON.parse(fromBase64url(body));
    if (!payload?.username || !payload?.role) return null;
    // Token SSO billing: exp wajib & tidak boleh lewat (lihat core/ssoAuth.js).
    if (isSsoPayload(payload)) return ssoPayloadValid(payload) ? payload : null;
    // exp sengaja tidak diperiksa lagi: token lama (yang masih membawa exp
    // 7 hari) ikut berlaku seumur hidup sampai logout. Lihat createToken.
    return payload;
  } catch {
    return null;
  }
}

export function getBearerToken(req) {
  const auth = req.headers.authorization || "";
  if (auth.toLowerCase().startsWith("bearer ")) return auth.slice(7).trim();
  if (req.query?.token) return String(req.query.token);
  return "";
}

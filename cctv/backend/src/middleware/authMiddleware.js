import { getBearerToken, verifyToken } from "../core/auth.js";
import { config } from "../core/config.js";
import { getUserById } from "../services/userService.js";
import { isTokenRevoked } from "../core/tokenBlacklist.js";
import { akunSso, isSsoPayload } from "../core/ssoAuth.js";

/**
 * Periksa token permintaan. Mengembalikan { auth, token } bila sah, atau
 * { error } bila ditolak. Dipakai middleware di bawah dan jalur WebSocket
 * (yang tidak melewati Express), supaya aturannya hanya ada di satu tempat.
 */
export async function bacaAuth(req) {
  const token = getBearerToken(req);
  const user = verifyToken(token);
  if (!user) return { error: "Unauthorized. Login ulang atau sertakan token stream." };
  if (await isTokenRevoked(user.jti)) return { error: "Sesi telah berakhir (Logout)" };
  /* SSO billing: akun virtual dari payload, tidak ada di users.json. */
  if (isSsoPayload(user)) {
    const akun = akunSso(user);
    return { token, auth: { ...user, ...akun, sub: akun.id } };
  }
  const dbUser = await getUserById(user.sub);
  if (!dbUser || !dbUser.active) return { error: "Sesi tidak valid" };
  return {
    token,
    auth: {
      ...user,
      allowedGroups: dbUser.allowedGroups || [],
      // Dibaca dari basis data, bukan dari token: perubahan akses berlaku
      // pada permintaan berikutnya tanpa menunggu login ulang.
      cameraAccess: dbUser.cameraAccess,
      allowedCameras: dbUser.allowedCameras || [],
      role: dbUser.role,
      permissions: dbUser.permissions || {},
    },
  };
}

export async function requireAuth(req, res, next) {
  try {
    if (!config.requireAuth) return next();
    const hasil = await bacaAuth(req);
    if (hasil.error) return res.status(401).json({ error: hasil.error });
    req.auth = hasil.auth;
    req.authToken = hasil.token;
    return next();
  } catch (err) {
    next(err);
  }
}

export function requireRole(...roles) {
  return (req, res, next) => {
    if (!config.requireAuth) return next();
    if (!req.auth) return res.status(401).json({ error: "Unauthorized" });
    if (!roles.includes(req.auth.role)) return res.status(403).json({ error: "Role tidak diizinkan" });
    return next();
  };
}

export function requirePermission(permissionKey) {
  return (req, res, next) => {
    if (!config.requireAuth) return next();
    if (!req.auth) return res.status(401).json({ error: "Unauthorized" });
    if (req.auth.role === "admin") return next();
    if (req.auth.permissions?.[permissionKey]) return next();
    return res.status(403).json({ error: "Aksi tidak diizinkan untuk akun Anda" });
  };
}

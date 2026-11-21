import { randomBytes } from "node:crypto";
import { normalizeCameraAccess, normalizeIdList } from "../../core/aksesKamera.js";
import { createToken } from "../../core/auth.js";
import { hashPassword, verifyPassword, needsRehash } from "../../core/passwordHash.js";

/*
  Hash pemanis untuk username yang tidak terdaftar.

  Tanpa ini, permintaan login untuk username yang tidak ada kembali seketika,
  sedangkan yang terdaftar butuh ~100 ms menjalankan scrypt. Selisih sebesar
  itu cukup untuk mengumpulkan daftar username yang sah hanya dengan mengukur
  waktu balasan. Jadi sandi tetap diverifikasi melawan hash yang sah tetapi
  tidak mungkin cocok.

  Dihitung sekali saat pertama dibutuhkan lalu dipakai ulang; menghitungnya
  setiap permintaan hanya menggandakan kerja tanpa menambah apa pun.
*/
let hashPemanisPromise = null;
function hashPemanis() {
  if (!hashPemanisPromise) hashPemanisPromise = hashPassword(randomBytes(32).toString("hex"));
  return hashPemanisPromise;
}

function httpError(message, status) {
  const error = new Error(message);
  error.status = status;
  return error;
}

function normalizeUsername(value) {
  return String(value || "").trim();
}

function normalizePreferences(value) {
  const pinnedCameraIds = Array.isArray(value?.pinnedCameraIds)
    ? [...new Set(value.pinnedCameraIds
      .filter((item) => typeof item === "string")
      .map((item) => item.trim())
      .filter(Boolean))]
      .slice(0, 500)
    : [];
  return { pinnedCameraIds };
}

export function publicUser(user) {
  if (!user) return null;
  const { password: _password, ...safe } = user;
  return {
    ...safe,
    permissions: user.permissions || {},
    allowedGroups: user.allowedGroups || [],
    cameraAccess: normalizeCameraAccess(user.cameraAccess),
    allowedCameras: normalizeIdList(user.allowedCameras),
    preferences: normalizePreferences(user.preferences),
    lastLoginAt: user.lastLoginAt,
  };
}

export function createUserService({ store }) {
  async function listUsers() {
    return (await store.read()).map(publicUser);
  }

  async function getUserById(id) {
    return publicUser((await store.read()).find((user) => user.id === id));
  }

  async function setupStatus() {
    return { required: (await store.read()).length === 0 };
  }

  /*
    MELEMPAR 401/403, tidak mengembalikan { ok: false }. Rute mengandalkan
    `error.status` untuk memetakan balasan HTTP-nya.
  */
  async function login(username, password) {
    /*
      Verifikasi dikerjakan DI LUAR store.update.

      scrypt asinkron sedangkan callback store.update sinkron, jadi sandi tidak
      mungkin lagi dibandingkan di dalamnya. Yang tersisa di dalam hanya
      penulisan, dan penggunanya dicari ulang di sana berdasarkan id supaya
      perubahan yang terjadi antara pembacaan dan penulisan tidak tertimpa.
    */
    const users = await store.read();
    const kandidat = users.find((item) => item.username === username);
    const cocok = await verifyPassword(
      password,
      kandidat ? kandidat.password : await hashPemanis(),
    );
    if (!kandidat || !cocok) throw httpError("Username atau password salah", 401);
    if (!kandidat.active) throw httpError("Akun nonaktif", 403);

    /*
      PERPINDAHAN TANPA HENTI LAYANAN.

      Sandi polos warisan ditulis ulang menjadi hash pada login yang berhasil,
      karena di sinilah satu-satunya tempat sandi aslinya diketahui. Tidak ada
      yang perlu menyetel ulang sandi dan tidak ada yang terkunci di luar:
      `users.json` membersihkan dirinya sendiri begitu setiap orang login satu
      kali.
    */
    const hashBaru = needsRehash(kandidat.password) ? await hashPassword(password) : null;

    /*
      Pengguna yang sama dikenali lewat id BILA ada, kalau tidak lewat username.

      Cabang username itu bukan kerapian belaka. `users.json` di server ditulis
      oleh versi-versi lama, dan baris yang tidak punya `id` bukan hal mustahil
      di sana. Dengan pencocokan id saja, `undefined === undefined` cocok untuk
      SETIAP baris, sehingga satu login berhasil akan menimpa sandi semua
      pengguna sekaligus dengan hash milik satu orang.
    */
    const samaOrang = (item) => (kandidat.id
      ? item.id === kandidat.id
      : item.username === kandidat.username);

    let safeUser, tokenStr;
    await store.update((daftar) => daftar.map((item) => {
      if (!samaOrang(item)) return item;
      const diperbarui = {
        ...item,
        password: hashBaru ?? item.password,
        lastLoginAt: new Date().toISOString(),
      };
      safeUser = publicUser(diperbarui);
      tokenStr = createToken(diperbarui);
      return diperbarui;
    }));
    return { ok: true, user: safeUser, token: tokenStr };
  }

  async function createInitialAdmin(payload) {
    const username = normalizeUsername(payload?.username);
    const password = String(payload?.password || "");
    if (!username) throw httpError("Username wajib diisi", 400);
    if (!password) throw httpError("Password wajib diisi", 400);
    const passwordHash = await hashPassword(password);

    let created;
    await store.update((users) => {
      if (users.length > 0) throw httpError("Setup awal sudah selesai", 409);
      created = {
        id: `u_${Date.now().toString(36)}_${Math.random().toString(36).slice(2, 7)}`,
        username,
        password: passwordHash,
        role: "admin",
        active: true,
        permissions: {},
        allowedGroups: [],
        preferences: normalizePreferences(),
      };
      return [created];
    });

    const user = publicUser(created);
    return { user, token: createToken(created) };
  }

  async function createUser(payload) {
    const username = normalizeUsername(payload?.username);
    if (!username) throw httpError("Username wajib diisi", 400);
    if (!payload?.password) throw httpError("Password wajib diisi", 400);
    const passwordHash = await hashPassword(String(payload.password));
    const user = {
      id: `u_${Date.now().toString(36)}_${Math.random().toString(36).slice(2, 7)}`,
      username,
      password: passwordHash,
      role: payload.role || "guest",
      active: payload.active !== false,
      permissions: payload.permissions || {},
      allowedGroups: normalizeIdList(payload.allowedGroups),
      cameraAccess: normalizeCameraAccess(payload.cameraAccess),
      allowedCameras: normalizeIdList(payload.allowedCameras),
      preferences: normalizePreferences(payload.preferences),
    };
    await store.update((users) => {
      if (users.some((item) => item.username === user.username)) {
        throw httpError("Username sudah dipakai", 409);
      }
      return [...users, user].sort((a, b) => a.username.localeCompare(b.username));
    });
    return publicUser(user);
  }

  async function updateUser(id, payload) {
    /*
      Sandi baru di-hash sebelum store.update, karena callback-nya sinkron.
      Dihitung hanya bila memang ada sandi baru: admin yang sekadar mengubah
      peran atau status tidak perlu membayar biaya scrypt.
    */
    const gantiSandi = typeof payload.password === "string" && payload.password.length > 0;
    const passwordHash = gantiSandi ? await hashPassword(payload.password) : null;

    let updated = null;
    await store.update((users) => users.map((user) => {
      if (user.id !== id) return user;
      const password = passwordHash ?? user.password;
      updated = {
        ...user,
        username: payload.username ?? user.username,
        password,
        role: payload.role ?? user.role,
        active: payload.active ?? user.active,
        permissions: payload.permissions ?? user.permissions ?? {},
        allowedGroups: normalizeIdList(payload.allowedGroups ?? user.allowedGroups),
        cameraAccess: normalizeCameraAccess(payload.cameraAccess ?? user.cameraAccess),
        allowedCameras: normalizeIdList(payload.allowedCameras ?? user.allowedCameras),
        preferences: normalizePreferences(payload.preferences ?? user.preferences),
      };
      return updated;
    }).sort((a, b) => a.username.localeCompare(b.username)));
    return publicUser(updated);
  }

  async function updatePreferences(id, preferences) {
    let updated = null;
    await store.update((users) => users.map((user) => {
      if (user.id !== id) return user;
      updated = {
        ...user,
        preferences: normalizePreferences(preferences),
      };
      return updated;
    }));
    return publicUser(updated);
  }

  async function changePassword(id, currentPassword, newPassword) {
    if (!String(currentPassword || "")) throw httpError("Password saat ini wajib diisi", 400);
    if (!String(newPassword || "")) throw httpError("Password baru wajib diisi", 400);

    /*
      Sandi lama diperiksa sebelum store.update, sekali lagi karena scrypt
      asinkron. Pemeriksaannya tetap mendahului penulisan, jadi sandi yang
      salah tidak pernah sampai mengubah apa pun.
    */
    const sebelum = (await store.read()).find((user) => user.id === id);
    if (!sebelum) throw httpError("User not found", 404);
    if (!(await verifyPassword(currentPassword, sebelum.password))) {
      throw httpError("Password saat ini salah", 400);
    }
    const passwordHash = await hashPassword(String(newPassword));

    let updated = null;
    await store.update((users) => users.map((user) => {
      if (user.id !== id) return user;
      updated = { ...user, password: passwordHash };
      return updated;
    }));
    if (!updated) throw httpError("User not found", 404);
    return publicUser(updated);
  }

  async function deleteUser(id) {
    let deleted = false;
    await store.update((users) => {
      deleted = users.some((user) => user.id === id);
      return users.filter((user) => user.id !== id);
    });
    return deleted;
  }

  return {
    listUsers,
    getUserById,
    setupStatus,
    login,
    createInitialAdmin,
    createUser,
    updateUser,
    updatePreferences,
    changePassword,
    deleteUser,
  };
}

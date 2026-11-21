import { Router } from "express";
import { deleteGroup, getGroup, listGroups, updateGroup } from "../services/groupService.js";
import { requirePermission } from "../middleware/authMiddleware.js";
import { config } from "../core/config.js";
import { saringKamera } from "../core/aksesKamera.js";
import { listCameras } from "../services/cameraService.js";

export const groupRoutes = Router();

/**
 * Daftar grup kamera beserta setelan tampilannya.
 *
 * Grup tetap berpasangan dengan field `site` pada kamera — konsep yang sama
 * dipakai untuk hak akses (`allowedGroups`), jadi tidak ada pengelompokan
 * tandingan yang harus dijaga selaras.
 *
 * Yang berubah: grup kini juga bisa ADA tanpa kamera. Sebelumnya daftar
 * diturunkan murni dari kamera, sehingga grup yang baru dibuat langsung lenyap
 * dan alur "buat grup lalu pindahkan kamera ke sana" mustahil dilakukan.
 * Membuat grup = PUT dengan namanya; memindahkan kamera = mengubah `site`
 * kamera lewat endpoint kamera yang sudah ada.
 */
groupRoutes.get("/", async (req, res, next) => {
  try {
    const grup = await listGroups();
    if (!config.requireAuth || req.auth?.role === "admin" || req.auth?.cameraAccess === "all") {
      return res.json(grup);
    }
    /* Akun terbatas: hanya grup yang memuat kamera miliknya, dengan hitungan
       kamera yang memang boleh ia lihat, bukan jumlah sebenarnya di grup. */
    const kamera = saringKamera(req.auth, await listCameras());
    const hitung = new Map();
    for (const c of kamera) hitung.set(c.site, (hitung.get(c.site) || 0) + 1);
    res.json(grup.filter((g) => hitung.has(g.name)).map((g) => ({ ...g, cameraCount: hitung.get(g.name) })));
  } catch (err) { next(err); }
});

groupRoutes.get("/:name", async (req, res, next) => {
  try {
    res.json(await getGroup(req.params.name));
  } catch (err) { next(err); }
});

/** Membuat grup baru dan mengubah setelannya memakai jalur yang sama. */
groupRoutes.put("/:name", requirePermission("canEditCamera"), async (req, res, next) => {
  try {
    res.json(await updateGroup(req.params.name, req.body || {}));
  } catch (err) { next(err); }
});

/**
 * Hapus grup yang sudah tidak dipakai kamera mana pun.
 *
 * Grup yang masih berisi kamera DITOLAK (409), bukan dihapus diam-diam:
 * menghapus setelannya akan mengembalikan kamera-kamera itu ke profil bawaan
 * tanpa ada yang memintanya — perubahan senyap pada kualitas aliran yang
 * sedang ditonton orang.
 */
groupRoutes.delete("/:name", requirePermission("canEditCamera"), async (req, res, next) => {
  try {
    res.json(await deleteGroup(req.params.name));
  } catch (err) { next(err); }
});

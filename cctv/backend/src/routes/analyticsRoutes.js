import { Router } from "express";
import { allAnalytics, analyticsFor, historyFor, resetCounts } from "../services/analyticsService.js";
import { getCamera } from "../services/cameraService.js";
import { requirePermission } from "../middleware/authMiddleware.js";
import { config } from "../core/config.js";
import { bolehAksesKamera } from "../core/aksesKamera.js";
import { listCameras } from "../services/cameraService.js";

export const analyticsRoutes = Router();
const opsiAkses = { requireAuth: config.requireAuth };

analyticsRoutes.param("id", async (req, res, next, id) => {
  try {
    const camera = await getCamera(id);
    if (camera && !bolehAksesKamera(req.auth, camera, opsiAkses)) {
      return res.status(403).json({ error: "Aksi tidak diizinkan untuk akun Anda" });
    }
    return next();
  } catch (err) { next(err); }
});

/**
 * Cacah orang dan kendaraan per kamera.
 *
 * Dua angka berbeda dikembalikan dan tidak boleh dicampur:
 * - `live`   : berapa objek TERLIHAT saat ini pada satu frame.
 * - `counters`: berapa objek MELINTASI garis hitung sepanjang hari ini.
 */
analyticsRoutes.get("/", async (req, res, next) => {
  try {
    const boleh = new Set((await listCameras())
      .filter((c) => bolehAksesKamera(req.auth, c, opsiAkses))
      .map((c) => c.id));
    res.json(allAnalytics().filter((a) => boleh.has(a.cameraId)));
  } catch (err) { next(err); }
});

analyticsRoutes.get("/:id", async (req, res, next) => {
  try {
    const camera = await getCamera(req.params.id);
    if (!camera) return res.status(404).json({ error: "Camera not found" });
    res.json(analyticsFor(req.params.id));
  } catch (err) { next(err); }
});

/** Riwayat cacah harian (31 hari terakhir). */
analyticsRoutes.get("/:id/history", async (req, res, next) => {
  try {
    res.json(await historyFor(req.params.id));
  } catch (err) { next(err); }
});

analyticsRoutes.post("/:id/reset", requirePermission("canEditCamera"), async (req, res, next) => {
  try {
    res.json(await resetCounts(req.params.id));
  } catch (err) { next(err); }
});

import { Router } from "express";
import { config } from "../core/config.js";
import { requireRole } from "../middleware/authMiddleware.js";
import { listCameras } from "../services/cameraService.js";
import { go2rtcStatus, rtcAuthorizeStatus } from "../stream/go2rtcSync.js";

/**
 * Live view WebRTC (go2rtc). Dipasang di bawah /api (requireAuth sudah jalan:
 * token Bearer ATAU ?token=; tidak sah → 401 dari middleware).
 * Lihat docs/cctv-webrtc-contract.md §2–§3.
 */
export const rtcRoutes = Router();
const opsiAkses = { requireAuth: config.requireAuth };

/*
  Dipanggil nginx `auth_request` untuk SETIAP sinyal /cctv-rtc/api/webrtc|ws.
  Harus cepat: hanya baca cameras.json + aturan akses, tanpa memanggil go2rtc.
  204 = boleh, 403 = kamera tidak ada / nama tak dikenal / tidak berhak.
*/
rtcRoutes.get("/authorize", async (req, res, next) => {
  try {
    res.setHeader("Cache-Control", "no-store");
    const cameras = await listCameras();
    const status = rtcAuthorizeStatus(req.auth, cameras, req.query.src, opsiAkses);
    res.status(status).end();
  } catch (err) { next(err); }
});

/* Status go2rtc: hanya admin/teknisi (kartu status di pengaturan CCTV billing). */
rtcRoutes.get("/status", requireRole("admin", "teknisi"), async (_req, res, next) => {
  try {
    res.setHeader("Cache-Control", "no-store");
    res.json(await go2rtcStatus());
  } catch (err) { next(err); }
});

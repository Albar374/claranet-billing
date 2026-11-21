import { Router } from "express";
import { createCamera, deleteCamera, getCamera, listCameras, probeAll, probeCamera, probeTransientCamera, replaceCameras, updateCamera } from "../services/cameraService.js";
import { detectRecorderChannels, detectStreamPath } from "../services/streamDiscovery.js";
import { readChannelEncoding, setChannelCodecH264 } from "../modules/devices/hikvisionIsapi.js";
import { stopCameraStreams } from "../stream/streamManager.js";
import { requestGo2rtcSync } from "../stream/go2rtcSync.js";
import { clearPtzCache, sendPtzCommand, testPtzConnection } from "../services/ptzService.js";
import { requireRole, requirePermission } from "../middleware/authMiddleware.js";
import { auditRequest, changedFields } from "../modules/audit/auditService.js";
import { config } from "../core/config.js";
import { bolehAksesKamera, bolehPakaiGrup, saringKamera } from "../core/aksesKamera.js";

export const cameraRoutes = Router();
const opsiAkses = { requireAuth: config.requireAuth };

/* Setiap aksi per kamera (ubah, hapus, restart, PTZ, probe, ...) hanya untuk
   kamera yang boleh dilihat akun itu; lihat core/aksesKamera.js. */
cameraRoutes.param("id", async (req, res, next, id) => {
  try {
    const camera = await getCamera(id);
    if (camera && !bolehAksesKamera(req.auth, camera, opsiAkses)) {
      return res.status(403).json({ error: "Aksi tidak diizinkan untuk akun Anda" });
    }
    return next();
  } catch (err) { next(err); }
});

cameraRoutes.get("/", async (req, res, next) => {
  try {
    const revealSecret = req.auth?.role === "admin" || req.auth?.role === "teknisi";
    const cameras = saringKamera(req.auth, await listCameras({ revealSecret }), opsiAkses);
    res.json(cameras);
  } catch (err) { next(err); }
});

cameraRoutes.get("/bulk/export", requirePermission("canEditCamera"), async (req, res, next) => {
  try {
    const cameras = saringKamera(req.auth, await listCameras({ revealSecret: true }), opsiAkses);
    res.setHeader("Content-Disposition", `attachment; filename=cameras-${Date.now()}.json`);
    res.json({ exportedAt: new Date().toISOString(), cameras });
  } catch (err) { next(err); }
});

cameraRoutes.post("/bulk/import", requirePermission("canAddCamera"), async (req, res, next) => {
  try {
    const payload = Array.isArray(req.body) ? req.body : req.body?.cameras;
    const mode = req.body?.mode === "append" ? "append" : "replace";
    res.json(await replaceCameras(payload, { mode }));
  } catch (err) { next(err); }
});

cameraRoutes.post("/", requirePermission("canAddCamera"), async (req, res, next) => {
  try {
    if (!bolehPakaiGrup(req.auth, req.body?.site, opsiAkses)) {
      return res.status(403).json({ error: "Anda tidak memiliki izin untuk menambah kamera di group ini" });
    }
    const camera = await createCamera(req.body, { revealSecret: true });
    await auditRequest(req, {
      action: "camera.create",
      outcome: "success",
      target: { type: "camera", id: camera.id, label: camera.name },
      details: { site: camera.site, sourceType: camera.sourceType },
    });
    res.status(201).json(camera);
  } catch (err) {
    await auditRequest(req, {
      action: "camera.create",
      outcome: "failure",
      target: { type: "camera", label: String(req.body?.name || "") },
      details: { error: err?.message || "Gagal membuat kamera" },
    });
    next(err);
  }
});

cameraRoutes.put("/:id", requirePermission("canEditCamera"), async (req, res, next) => {
  try {
    // Akses ke kamera ini sudah diperiksa di cameraRoutes.param("id").
    const sebelum = await getCamera(req.params.id);
    if (req.body?.site && req.body.site !== sebelum?.site && !bolehPakaiGrup(req.auth, req.body.site, opsiAkses)) {
      return res.status(403).json({ error: "Anda tidak memiliki izin untuk memindahkan kamera ke group ini" });
    }
    const oldCamera = await getCamera(req.params.id, { revealSecret: true });
    const camera = await updateCamera(req.params.id, req.body, { revealSecret: true });
    if (!camera) return res.status(404).json({ error: "Camera not found" });
    clearPtzCache(req.params.id);

    // Determine if stream needs restart based on changed fields
    const streamFields = [
      "streamType", "hlsMode", "streamQuality", "audioMode", "sourcePath",
      "ip", "rtspPort", "rtspTransport", "sourceType", "username", "password",
      "excludeAreas", "motionSensitivity", "aiSensitivity", "motionArea", "detectionModes",
      "enableNotifications", "enableRecording", "detectResolution", "enableSmartDetection",
      /* Ikut tertanam di argumen ffmpeg (fps=… pada cabang deteksi); tanpa ini
         mengubah laju deteksi di formulir tidak berpengaruh sampai aliran
         kebetulan dimulai ulang karena hal lain. */
      "detectFps",
      // Sama: setdar dan crop ditanam di filter ffmpeg saat sesi dimulai.
      "displayAspect", "cropEdges",
    ];
    const needsRestart = camera.enabled && oldCamera && streamFields.some(
      (f) => JSON.stringify(oldCamera[f]) !== JSON.stringify(camera[f])
    );

    if (camera.enabled === false) {
      await stopCameraStreams(req.params.id);
    } else if (needsRestart) {
      // Stop and let the next viewer request auto-start with new settings
      await stopCameraStreams(req.params.id);
    }

    await auditRequest(req, {
      action: "camera.update",
      outcome: "success",
      target: { type: "camera", id: camera.id, label: camera.name },
      details: {
        changedFields: changedFields(req.body, [
          "name", "site", "ip", "brand", "enabled", "sourceType", "streamType",
          "rtspTransport", "hlsMode", "rtspPort", "onvifPort", "httpPort",
          "sourcePath", "username", "password", "clearPassword", "enableAudio", "enablePTZ",
        ]),
        streamRestarted: needsRestart || false,
      },
    });
    res.json(camera);
  } catch (err) {
    await auditRequest(req, {
      action: "camera.update",
      outcome: "failure",
      target: { type: "camera", id: req.params.id },
      details: { error: err?.message || "Gagal memperbarui kamera" },
    });
    next(err);
  }
});

cameraRoutes.delete("/:id", requirePermission("canDeleteCamera"), async (req, res, next) => {
  try {
    const camera = await getCamera(req.params.id);
    await stopCameraStreams(req.params.id);
    clearPtzCache(req.params.id);
    const ok = await deleteCamera(req.params.id);
    if (!ok) return res.status(404).json({ error: "Camera not found" });
    await auditRequest(req, {
      action: "camera.delete",
      outcome: "success",
      target: { type: "camera", id: req.params.id, label: camera?.name || null },
    });
    res.status(204).end();
  } catch (err) {
    await auditRequest(req, {
      action: "camera.delete",
      outcome: "failure",
      target: { type: "camera", id: req.params.id },
      details: { error: err?.message || "Gagal menghapus kamera" },
    });
    next(err);
  }
});

cameraRoutes.post("/:id/restart", requirePermission("canRestartStream"), async (req, res, next) => {
  try {
    await stopCameraStreams(req.params.id);
    // Daftarkan ulang stream go2rtc kamera ini (PUT paksa, tidak menunggu).
    requestGo2rtcSync(req.params.id);
    res.json({ ok: true });
  } catch (err) { next(err); }
});


cameraRoutes.post("/:id/ptz", requirePermission("canControlPTZ"), async (req, res, next) => {
  let camera = null;
  const action = req.body?.action;
  try {
    camera = await getCamera(req.params.id, { revealSecret: true });
    if (!camera) {
      await auditRequest(req, {
        action: "ptz.command",
        outcome: "failure",
        target: { type: "camera", id: req.params.id },
        details: { command: action || null, error: "Camera not found" },
      });
      return res.status(404).json({ error: "Camera not found" });
    }
    const allowed = ["up", "down", "left", "right", "upLeft", "upRight", "downLeft", "downRight", "home", "zoomIn", "zoomOut", "stop"];
    if (!allowed.includes(action)) {
      await auditRequest(req, {
        action: "ptz.command",
        outcome: "failure",
        target: { type: "camera", id: camera.id, label: camera.name },
        details: { command: action || null, error: "PTZ action tidak valid" },
      });
      return res.status(400).json({ error: "PTZ action tidak valid" });
    }
    const result = await sendPtzCommand(camera, action, { speed: req.body?.speed, duration: req.body?.duration });
    await auditRequest(req, {
      action: "ptz.command",
      outcome: result.warning ? "warning" : "success",
      target: { type: "camera", id: camera.id, label: camera.name },
      details: {
        command: action,
        speed: Number(req.body?.speed || camera.ptzSpeed || process.env.PTZ_SPEED || 0.35),
        duration: result.duration || Number(req.body?.duration || 0) || null,
        mode: result.mode || null,
        warningCode: result.warning?.code || null,
      },
    });
    res.json(result);
  } catch (err) {
    await auditRequest(req, {
      action: "ptz.command",
      outcome: "failure",
      target: { type: "camera", id: req.params.id, label: camera?.name || null },
      details: {
        command: action || null,
        error: err?.message || "PTZ gagal",
      },
    });
    next(err);
  }
});



cameraRoutes.post("/:id/ptz/test", requirePermission("canControlPTZ"), async (req, res, next) => {
  try {
    const camera = await getCamera(req.params.id, { revealSecret: true });
    if (!camera) return res.status(404).json({ error: "Camera not found" });
    res.json(await testPtzConnection(camera));
  } catch (err) { next(err); }
});

cameraRoutes.post("/:id/probe", requirePermission("canEditCamera"), async (req, res, next) => {
  try {
    const result = await probeCamera(req.params.id, { deep: req.query.deep === "1" });
    if (!result) return res.status(404).json({ error: "Camera not found" });
    res.json(result);
  } catch (err) { next(err); }
});

cameraRoutes.post("/probe-all", requirePermission("canEditCamera"), async (req, res, next) => {
  try {
    res.json(await probeAll({
      deep: req.query.deep === "1",
      boleh: (camera) => bolehAksesKamera(req.auth, camera, opsiAkses),
    }));
  } catch (err) { next(err); }
});

cameraRoutes.post("/probe-test", requirePermission("canEditCamera"), async (req, res, next) => {
  try {
    const result = await probeTransientCamera(req.body);
    res.json(result);
  } catch (err) { next(err); }
});

/**
 * Deteksi otomatis stream path dari IP + port.
 * Dibatasi permission canEditCamera seperti probe-test, sebab endpoint ini
 * membuat server menghubungi host pilihan pengguna.
 */
/**
 * Pindai kanal perekam (DVR / XVR / NVR).
 * Kamera analog tidak punya IP sendiri — ia diekspos sebagai kanal RTSP oleh
 * perekamnya, jadi satu pemindaian di satu IP bisa menghasilkan banyak kamera.
 */
/**
 * Ubah encoding kanal perangkat dari H.265 ke H.264 lewat ISAPI.
 *
 * Mengubah setelan PERANGKAT, bukan hanya data dashboard, jadi dibatasi
 * permission canEditCamera dan dicatat di audit log. Dipakai saat live H.265
 * dari DVR tidak bisa didekode — gejalanya gambar tidak muncul atau tampil
 * hijau/abu-abu karena frame didekode tanpa keyframe.
 */
cameraRoutes.post("/:id/fix-encoding", requirePermission("canEditCamera"), async (req, res, next) => {
  let camera = null;
  try {
    camera = await getCamera(req.params.id, { revealSecret: true });
    if (!camera) return res.status(404).json({ error: "Camera not found" });

    const channel = Number(camera.channel) || 1;
    const result = await setChannelCodecH264(camera, channel);

    // Metadata dashboard disamakan dengan kondisi perangkat yang baru, supaya
    // pipeline berhenti memaksa transcode dan kembali memakai mode copy.
    const updated = await updateCamera(req.params.id, { videoCodec: "h264" }, { revealSecret: false });
    await stopCameraStreams(req.params.id);

    await auditRequest(req, {
      action: "camera.fixEncoding",
      outcome: "success",
      target: { type: "camera", id: camera.id, label: camera.name },
      details: { channel, from: result.from, to: result.to, changed: result.changed },
    });

    res.json({ ...result, channel, camera: updated });
  } catch (err) {
    await auditRequest(req, {
      action: "camera.fixEncoding",
      outcome: "failure",
      target: { type: "camera", id: req.params.id, label: camera?.name || null },
      details: { error: err?.message || "Gagal mengubah encoding" },
    });
    next(err);
  }
});

/** Baca setelan encoding kanal langsung dari perangkat. */
cameraRoutes.get("/:id/device-encoding", requirePermission("canEditCamera"), async (req, res, next) => {
  try {
    const camera = await getCamera(req.params.id, { revealSecret: true });
    if (!camera) return res.status(404).json({ error: "Camera not found" });
    const info = await readChannelEncoding(camera, Number(camera.channel) || 1);
    res.json({ channel: Number(camera.channel) || 1, codec: info.codec, rawCodec: info.rawCodec, width: info.width, height: info.height });
  } catch (err) { next(err); }
});

cameraRoutes.post("/detect-channels", requirePermission("canAddCamera"), async (req, res, next) => {
  try {
    const result = await detectRecorderChannels(req.body);
    await auditRequest(req, {
      action: "camera.detectChannels",
      outcome: result.ok ? "success" : "failure",
      target: { type: "recorder", label: String(req.body?.ip || "") },
      details: {
        ip: String(req.body?.ip || ""),
        deviceType: result.deviceType,
        method: result.method,
        template: result.template?.id || null,
        channelsFound: result.channels.filter((c) => c.ok).length,
        channelsScanned: result.channels.length,
        tried: result.tried,
        durationMs: result.durationMs,
      },
    });
    res.json(result);
  } catch (err) {
    await auditRequest(req, {
      action: "camera.detectChannels",
      outcome: "failure",
      target: { type: "recorder", label: String(req.body?.ip || "") },
      details: { error: err?.message || "Pemindaian kanal gagal" },
    });
    next(err);
  }
});

cameraRoutes.post("/detect-stream", requirePermission("canEditCamera"), async (req, res, next) => {
  try {
    const result = await detectStreamPath(req.body);
    await auditRequest(req, {
      action: "camera.detectStream",
      outcome: result.ok ? "success" : "failure",
      target: { type: "camera", label: String(req.body?.ip || "") },
      details: {
        ip: String(req.body?.ip || ""),
        sourceType: String(req.body?.sourceType || ""),
        method: result.method,
        found: result.candidates.length,
        tried: result.tried,
        durationMs: result.durationMs,
      },
    });
    res.json(result);
  } catch (err) {
    await auditRequest(req, {
      action: "camera.detectStream",
      outcome: "failure",
      target: { type: "camera", label: String(req.body?.ip || "") },
      details: { error: err?.message || "Deteksi gagal" },
    });
    next(err);
  }
});

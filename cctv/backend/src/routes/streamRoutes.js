import fs from "node:fs";
import path from "node:path";
import { spawn } from "node:child_process";
import os from "node:os";
import { Router } from "express";
import { config } from "../core/config.js";
import { getCamera, markCameraStatus, tandaiOnline } from "../services/cameraService.js";
import { getHlsFilePath, serveMjpeg, startHls, startMjpeg, stopCameraStreams, streamStatus, waitForPlaylist, waitForMjpegFrame, recordViewer, recordCameraTraffic, isChildAlive, motionEmitter } from "../stream/streamManager.js";
import { classifyStreamError } from "../stream/streamError.js";
import { luruskanPdt } from "../stream/pdtKoreksi.js";
import { attachRealtimeViewer, realtimeError, realtimeStatus, supportsRealtime } from "../stream/mseStream.js";
import { requirePermission, bacaAuth } from "../middleware/authMiddleware.js";
import { bolehAksesKamera as aturanAkses } from "../core/aksesKamera.js";
import { WebSocketServer } from "ws";
import { responsDariSoket } from "../stream/soketRealtime.js";
import { liveSnapshot } from "../stream/liveSnapshot.js";

export const streamRoutes = Router();
const diskUsageCache = new Map(); // cameraId -> { size, ts }

function bolehPlayback(auth) {
  return !config.requireAuth || auth?.role === "admin" || !!auth?.permissions?.canViewPlayback;
}

/** Aturan akses kamera ada di core/aksesKamera.js; di sini hanya diberi setelan server. */
export function bolehAksesKamera(auth, camera) {
  return aturanAkses(auth, camera, { requireAuth: config.requireAuth });
}

// Validate camera access (grup + kamera satuan)
streamRoutes.param("id", async (req, res, next, id) => {
  try {
    const camera = await getCamera(id);
    if (!bolehAksesKamera(req.auth, camera)) {
      return res.status(403).json({ error: "Aksi tidak diizinkan untuk akun Anda" });
    }
    return next();
  } catch (err) {
    next(err);
  }
});

/** Pasang pendengar peristiwa satu kamera; `kirim(data)` menerima JSON yang sudah bertipe. Mengembalikan pelepas. */
function dengarPeristiwaKamera(id, kirim) {
  /* Wajah dan hitungan lintasan dialirkan lewat SSE yang sama supaya tidak
     menambah koneksi baru per kamera — batas koneksi peramban sudah ketat. */
  const pasangan = [
    [`motion-${id}`, (data) => kirim(data)],
    [`ai-motion-${id}`, (data) => kirim({ type: "ai-motion", ...data })],
    [`face-${id}`, (data) => kirim({ type: "face", ...data })],
    [`count-${id}`, (data) => kirim({ type: "count", ...data })],
  ];
  for (const [nama, fn] of pasangan) motionEmitter.on(nama, fn);
  return () => { for (const [nama, fn] of pasangan) motionEmitter.off(nama, fn); };
}

function bukaSse(res) {
  res.writeHead(200, {
    "Content-Type": "text/event-stream",
    "Cache-Control": "no-cache, no-store, must-revalidate",
    "Connection": "keep-alive",
    "X-Accel-Buffering": "no",
  });
  // Heartbeat to keep connection alive
  return setInterval(() => {
    if (!res.writableEnded) res.write(": heartbeat\n\n");
  }, 15000);
}

/*
  ──────────────────── SSE gabungan: banyak kamera, SATU koneksi ────────────────────

  Tanpa proxy HTTP/2, peramban hanya membuka 6 koneksi per host. Satu SSE per
  kamera menghabiskan kuota itu: terukur 6 Nov di http://10.1.200.18:4200,
  grid 9 kamera -> 3 SSE + 3 live.mp4 memenuhi 6 slot, lalu hls.js, ping,
  /api/cameras dan sisa video mengantre SELAMANYA (3 dari 6 video bergambar).

  Rute ini melayani semua kamera di satu koneksi. Setiap pesan membawa
  `cameraId` supaya klien bisa membaginya kembali.
*/
streamRoutes.get("/events", async (req, res) => {
  const diminta = String(req.query.ids || "").split(",").map((s) => s.trim()).filter(Boolean).slice(0, 200);
  const ids = [];
  for (const id of new Set(diminta)) {
    const camera = await getCamera(id);
    if (camera && bolehAksesKamera(req.auth, camera)) ids.push(id);
  }
  const heartbeat = bukaSse(res);
  res.write(`data: ${JSON.stringify({ connected: true, cameraIds: ids })}\n\n`);
  const lepas = ids.map((id) => dengarPeristiwaKamera(id, (data) => {
    if (!res.writableEnded) res.write(`data: ${JSON.stringify({ ...data, cameraId: id })}\n\n`);
  }));
  req.on("close", () => {
    for (const fn of lepas) fn();
    clearInterval(heartbeat);
  });
});

// ──────────────────── SSE: Real-time Motion Events ────────────────────
streamRoutes.get("/:id/events", async (req, res) => {
  const { id } = req.params;
  const camera = await getCamera(id);
  if (!camera) return res.status(404).json({ error: "Camera not found" });

  const heartbeat = bukaSse(res);
  res.write("data: {\"connected\":true}\n\n");
  const lepas = dengarPeristiwaKamera(id, (data) => {
    if (!res.writableEnded) res.write(`data: ${JSON.stringify(data)}\n\n`);
  });
  req.on("close", () => {
    lepas();
    clearInterval(heartbeat);
  });
});

async function getCameraOutput(id) {
  const camera = await getCamera(id);
  if (!camera) return "HLS Stable";
  const q = camera.streamType;
  if (q === "MJPEG" || q === "mjpeg") return "MJPEG";
  return q === "HLS Low Latency" || q === "ll" ? "HLS Low Latency" : "HLS Stable";
}

function viewerId(req) {
  return String(req.query.vid || req.headers["x-cctv-viewer-id"] || `${req.ip}:${req.get("user-agent") || "ua"}`);
}

function getClientIp(req) {
  const cfIp = req.headers["cf-connecting-ip"];
  if (cfIp) return cfIp;
  const xForwardedFor = req.headers["x-forwarded-for"];
  if (xForwardedFor) {
    const parts = xForwardedFor.split(",");
    return parts[0].trim();
  }
  const xRealIp = req.headers["x-real-ip"];
  if (xRealIp) return xRealIp;
  return req.ip || req.socket.remoteAddress || "";
}

function viewerDetails(req) {
  return {
    username: req.auth?.username || "anonymous",
    ip: getClientIp(req),
    userAgent: req.get("user-agent") || ""
  };
}

function segmentQuery(req, output) {
  const params = new URLSearchParams({ output });
  if (req.authToken) params.set("token", req.authToken);
  params.set("vid", viewerId(req));
  return params.toString();
}

function appendQuery(line, query) {
  const sep = line.includes("?") ? "&" : "?";
  return `${line}${sep}${query}`;
}

streamRoutes.get("/status", (_req, res) => res.json(streamStatus()));

streamRoutes.post("/:id/start", async (req, res, next) => {
  try {
    const output = await getCameraOutput(req.params.id);
    if (output === "MJPEG") {
      const session = await startMjpeg(req.params.id);
      if (!session) return res.status(404).json({ error: "Camera not found" });
      const ready = await waitForMjpegFrame(session);
      if (!ready) {
        const msg = classifyStreamError(session.rawError)?.message
          || "Kamera tidak mengirim frame sebelum batas waktu. Periksa IP, port, path, dan jaringan kamera.";
        await markCameraStatus(req.params.id, { status: "offline" });
        await stopCameraStreams(req.params.id);
        return res.status(504).json({ error: msg });
      }
      return res.json({ ok: true, ready: true, streamUrl: `/api/streams/${req.params.id}/video.mjpg?${segmentQuery(req, output)}`, pid: session.pid });
    }
    recordViewer(req.params.id, viewerId(req), output, viewerDetails(req));
    const session = await startHls(req.params.id, output);
    if (!session) return res.status(404).json({ error: "Camera not found" });
    const q = segmentQuery(req, output);
    const isReady = fs.existsSync(session.playlist) && session.status !== "starting";
    res.json({ ok: true, ready: isReady, streamUrl: `/api/streams/${req.params.id}/index.m3u8?${q}`, pid: session.pid });
  } catch (err) { next(err); }
});

streamRoutes.post("/:id/stop", async (req, res, next) => {
  try { res.json({ stopped: await stopCameraStreams(req.params.id) }); } catch (err) { next(err); }
});

streamRoutes.post("/:id/ping", async (req, res) => {
  try {
    const output = await getCameraOutput(req.params.id);
    recordViewer(req.params.id, viewerId(req), output, viewerDetails(req));
    res.json({ ok: true });
  } catch (err) { res.status(500).json({ error: err.message }); }
});

streamRoutes.post("/:id/leave", async (req, res) => {
  try {
    const { removeViewer } = await import("../stream/streamManager.js");
    removeViewer(req.params.id, viewerId(req));
    res.json({ ok: true });
  } catch (err) { res.status(500).json({ error: err.message }); }
});

streamRoutes.post("/:id/fallback", async (req, res, next) => {
  try {
    const { updateCamera } = await import("../services/cameraService.js");
    await updateCamera(req.params.id, { hlsMode: "transcode" });
    await stopCameraStreams(req.params.id);
    res.json({ ok: true, fallback: "transcode" });
  } catch (err) { next(err); }
});

/**
 * Live view realtime: fragmented MP4 dialirkan terus-menerus lewat HTTP
 * chunked, diputar peramban dengan MediaSource.
 *
 * Respons ini sengaja tidak pernah ditutup dari sisi kita — ia terus diisi
 * sampai penonton memutus sambungan. Karena itu tidak ada res.end() di jalur
 * sukses, dan tidak boleh ada middleware yang menyangka ini permintaan biasa.
 */
streamRoutes.get("/:id/live.mp4", async (req, res, next) => {
  try {
    const camera = await getCamera(req.params.id);
    if (!camera) return res.status(404).json({ error: "Camera not found" });
    if (!supportsRealtime(camera)) {
      return res.status(409).json({
        error: "Kamera ini tidak mendukung mode realtime",
        fallback: "hls",
      });
    }
    /*
      `enabled` diperiksa DI SINI, sebelum header 200 ditulis.

      `createSession` juga menolak kamera nonaktif, tetapi saat itu header
      sukses sudah terkirim, sehingga satu-satunya yang bisa dilakukan adalah
      menutup respons — klien menerima "200 OK" dengan nol byte dan tidak
      punya cara membedakannya dari aliran yang sebentar lagi mengalir.
      Terukur pada kamera nonaktif: 200, 0 byte, selesai dalam 6 ms, dan
      pemutar menunggu gambar yang tidak akan pernah datang. Sebagai 409
      dengan `fallback: "hls"`, klien langsung tahu harus beralih.
    */
    if (!camera.enabled) {
      return res.status(409).json({
        error: "Kamera dinonaktifkan",
        fallback: "hls",
      });
    }

    /*
      Grid memakai profil "sub" — aliran ringan dari perangkat yang sama.
      Menarik main-stream untuk setiap kotak membuat PC penonton harus
      mendekode semuanya sekaligus; diukur di lapangan, delapan kanal
      2304x1296 @25fps berarti ~597 megapiksel per detik, sedangkan
      sub-stream 640x352 hanya ~22. Tampilan satu kamera tetap "main".
    */
    const profile = String(req.query.profile || "main").toLowerCase() === "sub" ? "sub" : "main";
    recordViewer(req.params.id, viewerId(req), `Realtime:${profile}`, viewerDetails(req));

    res.writeHead(200, {
      "Content-Type": "video/mp4",
      "Cache-Control": "no-cache, no-store, must-revalidate",
      Pragma: "no-cache",
      Connection: "close",
      // Aliran tak berujung; proxy tidak boleh menyangganya.
      "X-Accel-Buffering": "no",
    });
    res.flushHeaders?.();

    const session = await attachRealtimeViewer(req.params.id, res, { profile });
    if (!session) {
      const err = realtimeError(req.params.id, profile);
      // Header sudah terkirim, jadi status tidak bisa diubah lagi; satu-satunya
      // yang bisa dilakukan adalah menutup supaya klien beralih ke HLS.
      if (!res.writableEnded) res.end();
      if (err) await markCameraStatus(req.params.id, { status: "offline" }).catch(() => {});
    }
  } catch (err) {
    if (res.headersSent) { if (!res.writableEnded) res.end(); return; }
    if (err.status) return res.status(err.status).json({ error: err.message, fallback: "hls" });
    return next(err);
  }
});

/*
  ──────────────────── Realtime lewat WebSocket ────────────────────

  Isi yang sama persis dengan live.mp4 (fMP4 dari sesi ffmpeg yang sama), tetapi
  lewat WebSocket. Alasannya batas peramban: tanpa proxy HTTP/2 hanya ada 6
  koneksi HTTP per host, dan setiap kotak live.mp4 memegang satu koneksi
  selamanya — grid 9 kamera tidak mungkin muat. WebSocket tidak dihitung dalam
  kuota 6 itu (Chrome mengizinkan ratusan per host), jadi setiap kotak dapat
  alirannya sendiri tanpa saling mengantre.
*/
const wssRealtime = new WebSocketServer({ noServer: true, perMessageDeflate: false });
const POLA_SOKET_REALTIME = /^\/api\/streams\/([^/]+)\/live\.ws$/;
const DETAK_SOKET_MS = 30000;

/**
 * Tangani permintaan upgrade. Mengembalikan false bila path-nya bukan milik
 * rute ini (pemanggil yang menutup soketnya).
 */
export async function tanganiUpgradeRealtime(req, socket, head) {
  const url = new URL(req.url || "/", "http://lokal");
  const cocok = POLA_SOKET_REALTIME.exec(url.pathname);
  if (!cocok) return false;
  const tolak = (kode, teks) => {
    if (socket.destroyed) return;
    socket.write(`HTTP/1.1 ${kode} ${teks}\r\nConnection: close\r\nContent-Length: 0\r\n\r\n`);
    socket.destroy();
  };
  try {
    /* Bentuk minimal permintaan Express yang dibaca fungsi bantu di atas. */
    req.query = Object.fromEntries(url.searchParams);
    req.get = (nama) => req.headers[String(nama).toLowerCase()];
    req.ip = req.socket.remoteAddress;
    if (config.requireAuth) {
      const hasil = await bacaAuth(req);
      if (hasil.error) { tolak(401, "Unauthorized"); return true; }
      req.auth = hasil.auth;
    }
    const id = decodeURIComponent(cocok[1]);
    const camera = await getCamera(id);
    if (!camera) { tolak(404, "Not Found"); return true; }
    if (!bolehAksesKamera(req.auth, camera)) { tolak(403, "Forbidden"); return true; }
    // Ditolak sebelum handshake: klien langsung tahu harus beralih ke HLS.
    if (!camera.enabled || !supportsRealtime(camera)) { tolak(409, "Conflict"); return true; }
    const profile = String(req.query.profile || "main").toLowerCase() === "sub" ? "sub" : "main";

    wssRealtime.handleUpgrade(req, socket, head, (ws) => {
      recordViewer(id, viewerId(req), `Realtime:${profile}`, viewerDetails(req));
      /* Soket yang mati tanpa FIN (laptop tidur, Wi-Fi putus) tidak pernah
         memancarkan "close"; detak ping/pong memutusnya agar ffmpeg tidak
         terus hidup untuk penonton hantu. */
      let hidup = true;
      ws.on("pong", () => { hidup = true; });
      const detak = setInterval(() => {
        if (!hidup) { ws.terminate(); return; }
        hidup = false;
        try { ws.ping(); } catch { /* sudah tertutup */ }
      }, DETAK_SOKET_MS);
      ws.on("close", () => clearInterval(detak));
      ws.on("error", () => { /* "close" menyusul */ });

      const res = responsDariSoket(ws);
      void attachRealtimeViewer(id, res, { profile })
        .then(async (session) => {
          if (session) return;
          const err = realtimeError(id, profile);
          res.end();
          if (err) await markCameraStatus(id, { status: "offline" }).catch(() => {});
        })
        .catch(() => res.end());
    });
  } catch {
    tolak(500, "Internal Server Error");
  }
  return true;
}

streamRoutes.get("/realtime/status", (_req, res) => res.json(realtimeStatus()));

streamRoutes.get("/:id/video.mjpg", async (req, res, next) => {
  try { await serveMjpeg(req.params.id, res); } catch (err) { next(err); }
});

streamRoutes.get("/:id/index.m3u8", async (req, res, next) => {
  try {
    const output = await getCameraOutput(req.params.id);
    recordViewer(req.params.id, viewerId(req), output, viewerDetails(req));
    // Profil dari pemutar: petak grid/wall meminta "sub" agar sesi tidak
    // naik ke aliran utama (di NVR campuran H.265, sesi utama berarti
    // transcode libx264 per petak dan server jebol saat wall dibuka).
    // Tampilan penuh meminta "main". Kenaikan sub->main tetap dijaga
    // needsProfileRestart di streamManager, jadi tidak ada osilasi.
    const reqProfile = String(req.query.profile || "").toLowerCase() === "sub" ? "sub" : undefined;
    const session = await startHls(req.params.id, output, reqProfile ? { preferProfile: reqProfile } : {});
    if (!session) return res.status(404).send("Camera not found");
    const ready = await waitForPlaylist(session);
    if (!ready) {
      if (!isChildAlive(session.child)) {
        const msg = classifyStreamError(session.rawError)?.message
          || "Gagal memulai stream kamera. Periksa koneksi dan konfigurasi.";
        res.setHeader("Cache-Control", "no-cache, no-store, must-revalidate");
        return res.status(504).json({ error: msg });
      }
      res.setHeader("Cache-Control", "no-cache, no-store, must-revalidate");
      return res.type("application/vnd.apple.mpegurl").send("#EXTM3U\n#EXT-X-VERSION:3\n#EXT-X-TARGETDURATION:2\n#EXT-X-MEDIA-SEQUENCE:0\n");
    }
    await tandaiOnline(req.params.id);
    if (session.status !== "running") session.status = "running";
    res.setHeader("Cache-Control", "no-cache, no-store, must-revalidate");
    res.type("application/vnd.apple.mpegurl");
    /* PDT diluruskan ke waktu nyata: kotak AI di layar diselaraskan dengan
       waktu gambar yang sedang diputar — lihat stream/pdtKoreksi.js. */
    const raw = await luruskanPdt(
      await fs.promises.readFile(session.playlist, "utf8"),
      (nama) => fs.promises.stat(path.join(path.dirname(session.playlist), nama))
        .then((s) => s.mtimeMs, () => null),
    );
    const q = segmentQuery(req, output);
    const rewritten = raw.split("\n").map((line) => {
      const trimmed = line.trim();
      if (!trimmed || trimmed.startsWith("#")) return line;
      return appendQuery(trimmed, q);
    }).join("\n");
    res.send(rewritten);
  } catch (err) { next(err); }
});

streamRoutes.get("/:id/info", async (req, res, next) => {
  try {
    const camera = await getCamera(req.params.id);
    if (!camera) return res.status(404).json({ error: "Camera not found" });
    res.json({ camera, streams: streamStatus().filter((s) => s.id === req.params.id) });
  } catch (err) { next(err); }
});

streamRoutes.get("/:id/playback-info", requirePermission("canViewPlayback"), async (req, res, next) => {
  try {
    const { id } = req.params;
    const { date } = req.query;
    if (!date) return res.status(400).send("Date is required");

    let diskUsageBytes = 0;
    const hlsBaseDir = path.join(config.storageDir, "record_hls", id);
    try {
      if (fs.existsSync(hlsBaseDir)) {
        const cached = diskUsageCache.get(id);
        const now = Date.now();
        if (cached && now - cached.ts < 30000) { // Cache for 30s
          diskUsageBytes = cached.size;
        } else {
          const calculateDirSize = async (dirPath) => {
            let total = 0;
            const list = await fs.promises.readdir(dirPath, { withFileTypes: true });
            for (const item of list) {
              const fullPath = path.join(dirPath, item.name);
              if (item.isDirectory()) {
                total += await calculateDirSize(fullPath);
              } else if (item.isFile()) {
                const stats = await fs.promises.stat(fullPath);
                total += stats.size;
              }
            }
            return total;
          };
          diskUsageBytes = await calculateDirSize(hlsBaseDir);
          diskUsageCache.set(id, { size: diskUsageBytes, ts: now });
        }
      }
    } catch (err) {
      console.error("Error calculating HLS dir size:", err);
    }

    const camera = await getCamera(id);
    const hlsMode = camera?.hlsMode || "copy";
    const streamType = camera?.streamType || "HLS Stable";
    const targetDuration = (hlsMode === "copy" || streamType === "HLS Low Latency") ? 1 : 2;

    const output = await getCameraOutput(id);
    
    // Determine the correct recording directory (unified under record_hls/<id>/)
    const dir = path.join(config.storageDir, "record_hls", id);
    
    if (!dir || !fs.existsSync(dir)) {
      return res.json({ hasRecording: false, diskUsageBytes });
    }

    const startOfDay = new Date(`${date}T00:00:00`);
    const endOfDay = new Date(`${date}T23:59:59.999`);
    const startUnix = req.query.start ? parseInt(req.query.start, 10) : Math.floor(startOfDay.getTime() / 1000);
    const endUnix = req.query.end ? parseInt(req.query.end, 10) : Math.floor(endOfDay.getTime() / 1000);

    const files = await fs.promises.readdir(dir);
    const segments = [];
    for (const file of files) {
      if (!file.endsWith(".ts")) continue;
      const match = file.match(/seg_(\d+)\.ts/);
      if (!match) continue;
      const ts = parseInt(match[1], 10);
      if (ts >= startUnix && ts <= endUnix) {
        segments.push({ ts });
      }
    }

    if (segments.length === 0) {
      return res.json({ hasRecording: false, diskUsageBytes });
    }

    segments.sort((a, b) => a.ts - b.ts);

    const segmentMappings = [];
    let currentOffset = 0;
    if (segments.length > 0) {
      let activeBlock = null;
      for (let i = 0; i < segments.length; i++) {
        const seg = segments[i];
        let duration = targetDuration;
        let isContiguous = false;
        if (i < segments.length - 1) {
          const diff = segments[i + 1].ts - seg.ts;
          if (diff > 0 && diff <= 5) {
            duration = diff;
            isContiguous = true;
          }
        }
        if (!activeBlock) {
          activeBlock = {
            ts: seg.ts,
            offset: currentOffset,
            duration: duration
          };
        } else {
          activeBlock.duration += duration;
        }
        if (!isContiguous) {
          segmentMappings.push(activeBlock);
          currentOffset += activeBlock.duration;
          activeBlock = null;
        }
      }
    }

    res.json({
      hasRecording: true,
      firstSegmentUnixTime: segments[0].ts,
      lastSegmentUnixTime: segments[segments.length - 1].ts,
      segmentMappings,
      diskUsageBytes,
    });
  } catch (err) { next(err); }
});

streamRoutes.get("/:id/playback.m3u8", requirePermission("canViewPlayback"), async (req, res, next) => {
  try {
    const { id } = req.params;
    const { date } = req.query; // format YYYY-MM-DD
    if (!date) return res.status(400).send("Date query parameter is required");

    const { getSettings } = await import("../services/recordingService.js");
    const settings = await getSettings();
    const segDur = settings.segmentDuration || 5;
    const targetDuration = Math.max(segDur, 6);

    const output = await getCameraOutput(id);
    
    // Determine the correct recording directory (now always in record_hls without output subfolder)
    const dir = path.join(config.storageDir, "record_hls", id);
    
    if (!dir || !fs.existsSync(dir)) {
      return res.status(404).send("Playback stream directory not found");
    }

    const startOfDay = new Date(`${date}T00:00:00`);
    const endOfDay = new Date(`${date}T23:59:59.999`);
    const startUnix = req.query.start ? parseInt(req.query.start, 10) : Math.floor(startOfDay.getTime() / 1000);
    const endUnix = req.query.end ? parseInt(req.query.end, 10) : Math.floor(endOfDay.getTime() / 1000);

    const files = await fs.promises.readdir(dir);
    const segments = [];

    for (const file of files) {
      if (!file.endsWith(".ts")) continue;
      const match = file.match(/seg_(\d+)\.ts/);
      if (!match) continue;
      const ts = parseInt(match[1], 10);
      if (ts >= startUnix && ts <= endUnix) {
        segments.push({ file, ts });
      }
    }

    if (segments.length === 0) {
      res.setHeader("Cache-Control", "no-cache, no-store, must-revalidate");
      res.type("application/vnd.apple.mpegurl");
      return res.send("#EXTM3U\n#EXT-X-VERSION:3\n#EXT-X-TARGETDURATION:2\n#EXT-X-MEDIA-SEQUENCE:0\n#EXT-X-ENDLIST\n");
    }

    segments.sort((a, b) => a.ts - b.ts);

    const lines = [
      "#EXTM3U",
      "#EXT-X-VERSION:3",
      "#EXT-X-PLAYLIST-TYPE:VOD",
      `#EXT-X-TARGETDURATION:${targetDuration}`,
      "#EXT-X-MEDIA-SEQUENCE:0",
    ];

    const q = segmentQuery(req, output);
    for (let i = 0; i < segments.length; i++) {
      const current = segments[i];
      let duration = segDur;
      if (i < segments.length - 1) {
        const diff = segments[i + 1].ts - current.ts;
        if (diff > 0 && diff <= segDur + 1) {
          duration = diff;
        }
      }
      
      if (i > 0 && current.ts - segments[i - 1].ts > segDur + 1) {
        lines.push("#EXT-X-DISCONTINUITY");
      }
      
      lines.push(`#EXTINF:${duration.toFixed(6)},`);
      lines.push(appendQuery(current.file, q));
    }
    lines.push("#EXT-X-ENDLIST");

    res.setHeader("Cache-Control", "no-cache, no-store, must-revalidate");
    res.type("application/vnd.apple.mpegurl");
    res.send(lines.join("\n"));
  } catch (err) {
    next(err);
  }
});

// Gambar diambil dari REKAMAN, jadi izinnya sama dengan playback.
streamRoutes.get("/:id/snapshot-at", requirePermission("canViewPlayback"), async (req, res, next) => {
  try {
    const { id } = req.params;
    const timeUnix = parseInt(req.query.time, 10);
    if (isNaN(timeUnix)) return res.status(400).send("Time unix timestamp is required");

    const camera = await getCamera(id);
    if (!camera) return res.status(404).send("Camera not found");

    const output = await getCameraOutput(id);
    const dir = path.join(config.storageDir, "record_hls", id);
    if (!dir || !fs.existsSync(dir)) {
      return res.status(404).send("No HLS recording found");
    }

    const files = await fs.promises.readdir(dir);
    const segments = [];
    for (const file of files) {
      if (!file.endsWith(".ts")) continue;
      const match = file.match(/seg_(\d+)\.ts/);
      if (!match) continue;
      const ts = parseInt(match[1], 10);
      segments.push({ file, path: path.join(dir, file), ts });
    }

    if (segments.length === 0) return res.status(404).send("No recording segments found");
    segments.sort((a, b) => a.ts - b.ts);

    let targetSegment = null;
    for (let i = segments.length - 1; i >= 0; i--) {
      if (segments[i].ts <= timeUnix) {
        targetSegment = segments[i];
        break;
      }
    }

    if (!targetSegment) {
      targetSegment = segments[0];
    }

    const offset = Math.max(0, timeUnix - targetSegment.ts);

    res.setHeader("Content-Type", "image/jpeg");
    res.setHeader("Cache-Control", "public, max-age=60");

    const args = [
      "-y",
      "-ss", String(offset),
      "-i", targetSegment.path,
      "-vframes", "1",
      "-f", "image2",
      "-q:v", "5",
      "pipe:1"
    ];

    const proc = spawn(config.ffmpegBin, args);
    proc.stdout.pipe(res);
    proc.on("error", (err) => {
      if (!res.headersSent) res.status(500).send("Extraction error");
    });
  } catch (err) { next(err); }
});

/* Menghapus rekaman adalah pengaturan data proyek, bukan sekadar menonton
   playback: dulu cukup canViewPlayback. */
streamRoutes.delete("/:id/recordings/today", requirePermission("canManageSettings"), async (req, res, next) => {
  try {
    const { id } = req.params;
    const { date } = req.query;
    if (!date) return res.status(400).send("Date parameter is required");
    const { deleteRecordingsForDate } = await import("../services/recordingService.js");
    const count = await deleteRecordingsForDate(id, date);
    res.json({ ok: true, deletedCount: count });
  } catch (err) { next(err); }
});

streamRoutes.delete("/:id/recordings/all", requirePermission("canManageSettings"), async (req, res, next) => {
  try {
    const { id } = req.params;
    const { deleteAllRecordings } = await import("../services/recordingService.js");
    await deleteAllRecordings(id);
    res.json({ ok: true });
  } catch (err) { next(err); }
});

streamRoutes.get("/:id/download", requirePermission("canViewPlayback"), async (req, res, next) => {
  try {
    const { id } = req.params;
    const startUnix = parseInt(req.query.start, 10);
    const endUnix = parseInt(req.query.end, 10);

    if (isNaN(startUnix) || isNaN(endUnix)) {
      return res.status(400).send("Valid start and end Unix timestamps are required");
    }

    const output = await getCameraOutput(id);
    const dir = path.join(config.storageDir, "record_hls", id);
    if (!dir || !fs.existsSync(dir)) {
      return res.status(404).send("Stream directory not found");
    }

    const files = await fs.promises.readdir(dir);
    const segments = [];
    for (const file of files) {
      if (!file.endsWith(".ts")) continue;
      const match = file.match(/seg_(\d+)\.ts/);
      if (!match) continue;
      const ts = parseInt(match[1], 10);
      if (ts >= startUnix && ts <= endUnix) {
        segments.push({
          file,
          path: path.join(dir, file),
          ts,
        });
      }
    }

    if (segments.length === 0) {
      return res.status(404).send("No recorded video segments found in this time range");
    }

    segments.sort((a, b) => a.ts - b.ts);

    // Create temp concat file and output MP4 file
    const tempDir = path.join(config.storageDir, "temp_downloads");
    await fs.promises.mkdir(tempDir, { recursive: true });
    
    const randomSuffix = Math.random().toString(36).slice(2, 6);
    const concatTxtPath = path.join(tempDir, `concat_${id}_${randomSuffix}.txt`);
    const tempMp4Path = path.join(tempDir, `clip_${id}_${randomSuffix}.mp4`);

    const concatContent = segments.map((s) => `file '${s.path}'`).join("\n");
    await fs.promises.writeFile(concatTxtPath, concatContent);

    // Run FFmpeg to merge segments into standard MP4
    const concatArgs = [
      "-y",
      "-f", "concat",
      "-safe", "0",
      "-i", concatTxtPath,
      "-c", "copy",
      "-movflags", "+faststart",
      tempMp4Path,
    ];

    await new Promise((resolve, reject) => {
      const proc = spawn(config.ffmpegBin, concatArgs, { stdio: "ignore" });
      proc.on("close", (code) => {
        if (code === 0) resolve();
        else reject(new Error(`FFmpeg exited with code ${code}`));
      });
      proc.on("error", reject);
    });

    // Send the compiled MP4 file to user
    res.download(tempMp4Path, `cctv_${id}_${startUnix}_${endUnix}.mp4`, async (err) => {
      // Clean up temp files after transfer completed/aborted
      await fs.promises.unlink(concatTxtPath).catch(() => {});
      await fs.promises.unlink(tempMp4Path).catch(() => {});
    });
  } catch (err) {
    next(err);
  }
});

/* Snapshot live satu frame (thumbnail) — tambahan untuk billing/APK; lihat stream/liveSnapshot.js. */
streamRoutes.get("/:id/snapshot.jpg", async (req, res, next) => {
  try {
    const camera = await getCamera(req.params.id, { revealSecret: true });
    if (!camera) return res.status(404).json({ error: "Camera not found" });
    const profile = String(req.query.profile || "sub").toLowerCase() === "main" ? "main" : "sub";
    const buf = await liveSnapshot(camera, { profile });
    recordCameraTraffic(req.params.id, "out", buf.length);
    res.setHeader("Content-Type", "image/jpeg");
    res.setHeader("Cache-Control", "private, max-age=10");
    res.end(buf);
  } catch (err) {
    if (err.status) return res.status(err.status).json({ error: err.message });
    next(err);
  }
});

streamRoutes.get("/:id/:file", async (req, res, next) => {
  try {
    const output = await getCameraOutput(req.params.id);
    recordViewer(req.params.id, viewerId(req), output, viewerDetails(req));
    let filePath = getHlsFilePath(req.params.id, output, req.params.file);
    if (!filePath || !fs.existsSync(filePath)) {
      // Fallback to record_hls directory for playback segments
      const recordFilePath = path.join(config.storageDir, "record_hls", req.params.id, req.params.file);
      if (fs.existsSync(recordFilePath) && !req.params.file.includes("..")) {
        /* Segmen REKAMAN: dulu terbuka bagi akun tanpa izin playback lewat
           jalur ini, sementara playlist-nya (playback.m3u8) sudah dijaga. */
        if (!bolehPlayback(req.auth)) {
          return res.status(403).json({ error: "Akun Anda tidak diizinkan membuka rekaman" });
        }
        filePath = recordFilePath;
      } else {
        return res.status(404).send("Segment not found");
      }
    }
    try {
      const st = fs.statSync(filePath);
      if (st.isFile()) {
        recordCameraTraffic(req.params.id, "out", st.size);
      }
    } catch { /* counted by response middleware if stat unavailable */ }
    res.setHeader("Cache-Control", "no-cache");
    res.sendFile(filePath);
  } catch (err) { next(err); }
});

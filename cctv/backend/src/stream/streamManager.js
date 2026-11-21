import fs from "node:fs/promises";
import { deriveRuntimeStatus } from "../core/runtimeStatus.js";
import { realtimeStatus, stopAllRealtime } from "./mseStream.js";
import fsSync from "node:fs";
import path from "node:path";
import http from "node:http";
import https from "node:https";
import { spawn } from "node:child_process";
import { URL } from "node:url";
import { config } from "../core/config.js";
import { buildSourceUrl, isSnapshotSource } from "../core/cctv.js";
import { startSnapshotFeeder, normalizeSnapshotFps, resolveSnapshotChannel } from "./snapshotFeeder.js";
import { lajuSnapshot } from "../core/snapshotRate.js";
import { buatStatusMasukan } from "../core/videoInputStatus.js";
import { readVideoInputs } from "../modules/devices/hikvisionIsapi.js";
import { penjagaAutentikasi, kunciPerangkat, galatAutentikasi } from "../core/authBackoff.js";
import { describeStream } from "./streamState.js";
import { isWantedByModes } from "../core/detectionTaxonomy.js";
import { profileForStart, needsProfileRestart } from "../core/hlsProfile.js";
import { shouldStopForIdle } from "../core/idleStop.js";
import { intervalGerakMs, sudahWaktunya, perluInferensi } from "../core/motionCadence.js";
import { buangPengendara } from "../core/riderSuppression.js";
import { wilayahPotongan } from "../core/cropDetection.js";
import { saringBendaDiam, JENDELA_BUKTI_MS } from "../core/staticObjectGate.js";
import { audioTidakAdaDiSumber } from "../core/audioEvidence.js";
import { ingestDetections } from "../services/analyticsService.js";
import { detectFaces } from "../core/faceDetector.js";
import { matchFaces } from "../core/faceMatching.js";
import { listPeople, matchThreshold } from "../services/faceRegistry.js";
import { getCamera, markCameraStatus, logCameraError, tandaiOnline } from "../services/cameraService.js";
import { recordTraffic } from "../core/traffic.js";
import {
  buildHlsArgs,
  buildRtspInputArgs,
  normalizeHlsMode,
  normalizeRtspTimeoutOption,
  normalizeRtspTransport,
  requiresTranscode,
} from "./ffmpegArgs.js";
import { classifyStreamError, publicStreamError } from "./streamError.js";
import { triggerEvent, updateLastMotionAt, extendEventDuration, naikkanEvent } from "../services/recordingService.js";
import { pilihAlasan, perluDinaikkan } from "../core/eventReason.js";
import { CameraMotionEngine, motionEmitter } from "../core/motionEngine.js";

const motionEngines = new Map(); // cameraId -> CameraMotionEngine

const activeMotionEvents = new Map(); // cameraId -> { eventId, lastMotionAt }

export function getOngoingEventIds() {
  const ids = [];
  for (const active of activeMotionEvents.values()) {
    if (active.eventId && active.eventId !== "pending") {
      ids.push(active.eventId);
    }
  }
  return ids;
}

async function handleMotionDetected(camera, predictions = null, pixelBoxes = null, snapshotBuffer = null) {
  const now = Date.now();
  if (camera.name === "LivingRoom") {
    console.log(`[Motion Debug] handleMotionDetected for LivingRoom called! predictions=${predictions ? predictions.length : "null"}, pixelBoxes=${pixelBoxes ? pixelBoxes.length : "null"}`);
  }

  const modes = camera.detectionModes || ["pixel", "human", "pet"];
  const { shouldTrigger, reason } = pilihAlasan(predictions, modes);

  if (!shouldTrigger) {
    if (camera.name === "LivingRoom") {
      console.log(`[Motion Debug] LivingRoom motion ignored. modes: ${JSON.stringify(modes)}, predictions: ${predictions ? predictions.length : "null"}`);
    }
    return;
  }

  /*
    Waktu gerak terakhir (dasar kapan rekaman pintar berhenti) disegarkan
    HANYA untuk gerakan yang memang diminta mode kamera. Dulu baris ini ada di
    puncak fungsi, sebelum pemeriksaan mode: pada kamera "manusia saja",
    gerakan piksel — jam OSD, layar TV, daun — memang tidak menjadi event,
    tetapi tetap membuat rekamannya berjalan terus. Event dan rekaman harus
    memakai aturan yang sama.
  */
  updateLastMotionAt(camera.id, now);

  const active = activeMotionEvents.get(camera.id);
  if (active) {
    // If the event has been ongoing for more than 15 minutes (900000 ms), force close it
    // to prevent excessively long events. A new event will be created.
    if (now - active.startedAt > 900000) {
      console.log(`[Motion Detection] ⏱️ Event ${active.eventId} reached max duration (15m). Closing and starting a new one.`);
      activeMotionEvents.delete(camera.id);
    } else {
      // Extend the existing event
      active.lastMotionAt = now;
      /*
        Gerak piksel selalu membuka event lebih dulu; orang yang dipastikan
        AI sesudahnya MENAIKKAN event itu, bukan sekadar memperpanjangnya.
        Lihat core/eventReason.js.
      */
      if (perluDinaikkan(active.reason, reason)) {
        active.reason = reason;
        const naik = { reason, predictions, snapshotBuffer };
        if (active.eventId === "pending") active.naikTertunda = naik;
        else void naikkanEvent(active.eventId, reason, naik).catch((err) => {
          console.error(`[Motion Detection] Failed to upgrade event ${active.eventId}:`, err);
        });
      }
      return;
    }
  }

  // Trigger a NEW event
  console.log(`[Motion Detection] ⚠️ ${reason} detected on camera: ${camera.name} (${camera.id})!`);
  // Prevent async race condition
  activeMotionEvents.set(camera.id, { eventId: "pending", lastMotionAt: now, startedAt: now, reason });
  try {
    const newEvent = await triggerEvent(camera.id, reason, { predictions, pixelBoxes, snapshotBuffer });
    const active = activeMotionEvents.get(camera.id);
    if (active && newEvent) {
      active.eventId = newEvent.id;
      /* Orang yang dipastikan selagi event ini masih ditulis. */
      if (active.naikTertunda) {
        const { reason: r, ...naik } = active.naikTertunda;
        delete active.naikTertunda;
        await naikkanEvent(newEvent.id, r, naik);
      }
    }
  } catch (err) {
    console.error(`[Motion Detection] Failed to trigger event for camera ${camera.id}:`, err);
  }
}

// Background watchdog to update endTimes and cleanup
setInterval(async () => {
  const now = Date.now();
  for (const [cameraId, active] of activeMotionEvents.entries()) {
    try {
      if (active.eventId === "pending") continue;
      // Update the event's end time in the database continuously
      const eventExists = await extendEventDuration(active.eventId, active.lastMotionAt);

      if (!eventExists) {
        console.log(`[Motion Detection] ⚠️ Event ${active.eventId} not found in DB. Resetting state for ${cameraId}`);
        activeMotionEvents.delete(cameraId);
        continue;
      }

      // If no motion for 60 seconds, mark as ended locally
      if (now - active.lastMotionAt > 60000) {
        console.log(`[Motion Detection] 🛑 Motion ended for camera ${cameraId} (Event: ${active.eventId})`);
        activeMotionEvents.delete(cameraId);
      }
    } catch (e) {
      console.error(`[Motion Detection Watchdog] Error extending event ${active.eventId}: `, e);
    }
  }
}, 5000);

function getMotionEngine(cameraId) {
  let engine = motionEngines.get(cameraId);
  if (!engine) {
    engine = new CameraMotionEngine(cameraId);
    motionEngines.set(cameraId, engine);
  }
  return engine;
}

const hlsSessions = new Map();      // cameraId -> session, termasuk stopped/error beberapa menit untuk debug
const hlsStartLocks = new Map();    // cameraId -> Promise<session|null>
const mjpegSessions = new Map();    // cameraId -> shared MJPEG session
const mjpegStartLocks = new Map();  // cameraId -> Promise<session|null>
const streamViewers = new Map();       // cameraId -> Map(viewerId -> { lastSeen, output })
const cameraTrafficTotals = new Map(); // cameraId -> { pullBytes, outBytes }
const cameraTrafficLast = new Map();   // cameraId -> { at, pullBytes, outBytes }
const audioFailures = new Set();       // cameraId
/* Kamera yang sumbernya TERBUKTI tanpa trek audio, apa pun mode audionya. */
const audioAbsent = new Set();         // cameraId
/*
  Kamera yang substream-nya terbukti tidak menghasilkan frame.

  Sejajar dengan `audioFailures`: sebagian perangkat mengumumkan kanal sub
  yang sebenarnya tidak ada, dan tanpa catatan ini deteksi latar akan
  mencobanya ulang terus-menerus sambil tidak pernah mendapat satu frame pun.
*/
const subProfileFailures = new Map();  // cameraId -> waktu larangan (ms)
/* Larangan sub TIDAK permanen: gangguan sesaat (NVR/network/CPU tersendat)
   tidak boleh mengunci kamera ke main selamanya. Setelah TTL, sub dicoba lagi. */
const SUB_BAN_TTL_MS = 10 * 60 * 1000;
function subBanned(id) {
  const t = subProfileFailures.get(id);
  if (!t) return false;
  if (Date.now() - t > SUB_BAN_TTL_MS) { subProfileFailures.delete(id); return false; }
  return true;
}
const VIEWER_TTL_MS = 18_000;

export { motionEmitter, mjpegSessions };

function cameraTraffic(id) {
  const key = String(id || "unknown");
  let t = cameraTrafficTotals.get(key);
  if (!t) {
    t = { pullBytes: 0, outBytes: 0 };
    cameraTrafficTotals.set(key, t);
  }
  return t;
}

export function recordCameraTraffic(id, kind, bytes) {
  const n = Number(bytes || 0);
  if (!id || !Number.isFinite(n) || n <= 0) return;
  const t = cameraTraffic(id);
  if (kind === "pull") t.pullBytes += n;
  else if (kind === "out") t.outBytes += n;
}

function nowIso() {
  return new Date().toISOString();
}

function safeViewerId(value) {
  return String(value || "")
    .replace(/[^a-zA-Z0-9_.:-]/g, "")
    .slice(0, 120) || "anonymous";
}

export function removeViewer(id, viewerId) { const k = safeViewerId(viewerId); const v = streamViewers.get(id); if (v) { v.delete(k); if (v.size === 0) streamViewers.delete(id); } }

export function recordViewer(id, viewerId, output = "HLS Stable", details = {}) {
  if (!id) return;
  const key = safeViewerId(viewerId);
  const now = Date.now();
  let viewers = streamViewers.get(id);
  if (!viewers) {
    viewers = new Map();
    streamViewers.set(id, viewers);
  }
  viewers.set(key, {
    lastSeen: now,
    output: normalizeOutput(output),
    username: details.username || "anonymous",
    ip: details.ip || "",
    userAgent: details.userAgent || "",
  });
  for (const [k, v] of viewers.entries()) {
    if (now - v.lastSeen > VIEWER_TTL_MS) viewers.delete(k);
  }
  if (viewers.size === 0) streamViewers.delete(id);
  /* Penonton datang: kanal snapshot langsung kembali ke laju penuh. */
  selaraskanLajuSnapshot(id, hlsSessions.get(id));
}

export function getActiveViewerList(id) {
  const viewers = streamViewers.get(id);
  if (!viewers) return [];
  const now = Date.now();
  const list = [];
  for (const [k, v] of viewers.entries()) {
    if (now - v.lastSeen <= VIEWER_TTL_MS) {
      list.push({
        id: k,
        username: v.username || "anonymous",
        ip: v.ip || "",
        userAgent: v.userAgent || "",
        output: v.output,
        lastSeenAgoSeconds: Math.round((now - v.lastSeen) / 1000)
      });
    } else {
      viewers.delete(k);
    }
  }
  return list;
}

function activeViewerCount(id) {
  const viewers = streamViewers.get(id);
  if (!viewers) return 0;
  const now = Date.now();
  let count = 0;
  for (const [k, v] of viewers.entries()) {
    if (now - v.lastSeen <= VIEWER_TTL_MS) count += 1;
    else viewers.delete(k);
  }
  if (viewers.size === 0) streamViewers.delete(id);
  return count;
}

function redact(value = "") {
  return String(value)
    .replace(/(rtsp|http|https):\/\/([^:\s/@]+):([^@\s/]+)@/gi, "$1://$2:****@")
    .replace(/password=([^&\s]+)/gi, "password=****");
}

function writeDiagnosticLog(session, chunkOrText, { captureError = false } = {}) {
  const raw = Buffer.isBuffer(chunkOrText) ? chunkOrText.toString() : String(chunkOrText || "");
  const text = redact(raw).trimEnd();
  if (!text) return;
  const lines = text.split(/\r?\n/).filter(Boolean);
  if (!lines.length) return;
  if (captureError) {
    session.rawError = `${session.rawError || ""}${lines.join("\n")}\n`.slice(-config.streamErrorBytes);
  }
  if (!config.ffmpegLogToConsole && !config.ffmpegLogToFile) return;
  if (config.ffmpegLogToFile) {
    try { fsSync.mkdirSync(config.logDir, { recursive: true }); } catch { /* ignore */ }
  }
  for (const line of lines) {
    const out = `[${nowIso()}][ffmpeg][${session.id}][pid=${session.pid || "-"}][${session.output}] ${line}`;
    if (config.ffmpegLogToConsole) console.error(out);
    if (config.ffmpegLogToFile) {
      try { fsSync.appendFileSync(path.join(config.logDir, "ffmpeg-stream.log"), `${out}\n`); } catch { /* ignore */ }
    }
  }
}

function writeFfmpegLog(session, chunkOrText) {
  writeDiagnosticLog(session, chunkOrText, { captureError: true });
}

function logLifecycle(session, message) {
  writeDiagnosticLog(session, message);
}

export function isChildAlive(child) {
  return child && child.exitCode === null && child.signalCode === null;
}

/* Di atas "-analyzeduration 20M" (20 detik) pada input RTSP, dengan kelonggaran
   untuk koneksi awal. Lihat pemakaiannya di watchdog. */
const STARTUP_STALL_MS = 26000;

/**
 * Laju tarik snapshot mengikuti ada-tidaknya penonton; lihat core/snapshotRate.js.
 * Dipanggil saat penonton tercatat (naik SEGERA) dan di putaran pembersih
 * (turun lagi begitu penontonnya pergi).
 */
const statusMasukan = buatStatusMasukan({
  /* Hasilnya dilaporkan ke penjaga: bacaan ini bisa jadi percobaan uji perangkat. */
  baca: async (device) => {
    const kunci = kunciPerangkat(device);
    try {
      const kanal = await readVideoInputs(device);
      penjagaAutentikasi.berhasil(kunci);
      return kanal;
    } catch (err) {
      if (galatAutentikasi(err) && !penjagaAutentikasi.dalamJeda(kunci)) {
        penjagaAutentikasi.ditolak(kunci, { kunciDetik: err.kunciDetik ?? null });
      }
      throw err;
    }
  },
  bolehCoba: (kunci) => penjagaAutentikasi.bolehCoba(kunci),
});

function selaraskanLajuSnapshot(id, session) {
  if (!session?.snapshotFeeder?.aturLaju) return;
  const p = session.perangkatSnapshot;
  session.snapshotFeeder.aturLaju(lajuSnapshot({
    penuh: session.lajuSnapshotPenuh,
    detectFps: session.detectFps,
    adaPenonton: activeViewerCount(id) > 0,
    tanpaVideo: p ? statusMasukan.tanpaVideo(kunciPerangkat(p.device), p.device, p.kanal) === true : false,
  }));
}

function scheduleHlsIdleCleanup() {
  const interval = Math.max(5000, Math.floor(config.streamIdleMs / 2));
  const timer = setInterval(() => {
    const now = Date.now();
    for (const [id, session] of hlsSessions.entries()) {
      const alive = isChildAlive(session.child);
      if (alive) selaraskanLajuSnapshot(id, session);
      if (!alive) {
        const closedAt = session.closedAt ? new Date(session.closedAt).getTime() : 0;
        if (closedAt && now - closedAt > config.streamErrorRetentionMs) hlsSessions.delete(id);
        continue;
      }
      
      /*
        Stream yang BELUM PERNAH menghasilkan satu frame pun sejak dimulai
        ditangani terpisah dari stream yang membeku di tengah jalan, karena
        penyebab tersering keduanya berbeda.

        Penyebab paling umum di sini: kamera mengumumkan trek audio di SDP
        tetapi tidak pernah mengirim satu paket audio pun — mis. NVR dengan
        kanal yang mikrofonnya tidak terpasang. Muxer HLS menunggu trek itu
        untuk bisa menyisipkan (interleave), dan selama menunggu ia menahan
        SELURUH keluaran, video sekalipun. Hasilnya layar kosong padahal
        videonya sendiri terdekode normal.

        Mekanisme fallback audio sudah ada, tetapi sebelumnya hanya terpicu
        saat ffmpeg keluar dengan kode bukan nol. Pada kasus ini ffmpeg tidak
        pernah keluar — ia menggantung — jadi fallback-nya tidak pernah jalan
        dan stream terjebak mengulang kegagalan yang sama.

        Ambangnya harus di atas "-analyzeduration 20M" (20 detik) yang dipakai
        di input RTSP, kalau tidak stream yang memang lambat menganalisis akan
        ikut tervonis macet.
      */
      const startedMs = session.startedAt ? new Date(session.startedAt).getTime() : 0;
      if (!session.decodedFrames && startedMs && now - startedMs > STARTUP_STALL_MS) {
        /*
          Kembali ke main dicoba LEBIH DULU, sebelum fallback audio.

          Kedua kegagalan ini tampak persis sama dari luar — nol frame — jadi
          urutannya harus dipilih sadar. Yang dipilih di sini adalah yang
          memulihkan konfigurasi yang SUDAH terbukti jalan: sebelum profil
          substream ada, kamera ini berjalan di main. Mencoba main lagi karena
          itu tidak mungkin membuat keadaan lebih buruk daripada sebelumnya,
          sementara mematikan audio pada sesi sub hanya menambah satu variabel
          baru di atas variabel yang baru saja diubah.

          Fallback audio tidak hilang: ia tetap berlaku pada percobaan main
          berikutnya, persis seperti dulu.
        */
        const bisaKembaliKeMain = session.profile === "sub" && !subBanned(id);
        const canDropAudio = session.cameraInfo?.audioMode === "Auto" && !audioFailures.has(id);
        if (bisaKembaliKeMain) {
          subProfileFailures.set(id, Date.now());
          session.rawError += "\n[Profil] Substream tidak menghasilkan frame. Kamera ini dikembalikan ke stream utama.";
          logLifecycle(session, `substream tidak menghasilkan frame dalam ${STARTUP_STALL_MS}ms; kembali ke main`);
        } else if (canDropAudio) {
          audioFailures.add(id);
          session.rawError += "\n[Audio Fallback] Tidak ada frame sejak stream dimulai. Trek audio dimatikan untuk percobaan berikutnya.";
          logLifecycle(session, `tidak ada frame dalam ${STARTUP_STALL_MS}ms; mengulang tanpa audio`);
        } else {
          session.status = "error";
          session.rawError = session.rawError || "Stream tidak menghasilkan frame sejak dimulai";
          logLifecycle(session, `tidak ada frame dalam ${STARTUP_STALL_MS}ms; menghentikan`);
        }
        session.child.kill("SIGKILL");
        continue;
      }

      // Watchdog: Detect frozen stream (no frames for 45s)
      if (session.lastFrameAt && now - session.lastFrameAt > 45000) {
        logLifecycle(session, `watchdog timeout: no frames received for 45s, stream appears stuck. Killing ffmpeg.`);
        session.status = "error";
        session.rawError = "Stream frozen (Watchdog timeout: no frames received)";
        session.child.kill("SIGKILL");
        continue;
      }

      if (session.keepAlive) {
        session.lastRequestAt = now;
        continue;
      }
      /*
        Penonton aktif IKUT menentukan, bukan hanya `lastRequestAt`.

        Pemutar memanggil `/start` sekali lalu menjaga sesinya lewat `/ping`
        tiap 5 detik, dan `/ping` hanya mencatat penonton. `lastRequestAt`
        karena itu membeku pada saat `/start`, sehingga aturan lama membunuh
        setiap aliran 15 detik setelah dibuka — tepat saat ada yang
        menontonnya. Lihat `core/idleStop.js` untuk angka terukurnya.
      */
      const penonton = activeViewerCount(id);
      if (shouldStopForIdle({
        lastRequestAt: session.lastRequestAt,
        activeViewers: penonton,
        keepAlive: session.keepAlive,
        now,
        idleMs: config.streamIdleMs,
      })) {
        session.status = "idle-timeout";
        logLifecycle(session, `idle timeout ${config.streamIdleMs}ms tanpa penonton, stopping ffmpeg`);
        session.child.kill("SIGTERM");
      }
    }
  }, interval);
  timer.unref?.();
}

scheduleHlsIdleCleanup();

function normalizeOutput(output = "HLS Stable") {
  return output === "HLS Low Latency" || output === "ll" ? "HLS Low Latency" : "HLS Stable";
}

function streamDir(id, output = "HLS Stable") {
  return path.join("/tmp", "cctv_hls", id, output.replace(/\W+/g, "_").toLowerCase());
}

async function exists(filePath) {
  try { await fs.access(filePath); return true; }
  catch { return false; }
}

async function playlistReady(filePath) {
  try {
    const raw = await fs.readFile(filePath, "utf8");
    return raw.includes("#EXTINF") && raw.includes(".ts");
  } catch {
    return false;
  }
}

function maskArgs(args) {
  return args.map((arg) => redact(arg));
}

async function cleanDir(dir) {
  await fs.rm(dir, { recursive: true, force: true });
  await fs.mkdir(dir, { recursive: true });
}

/**
 * @param {string} id
 * @param {string} requestedOutput
 * @param {{ preferProfile?: "main"|"sub" }} opsi
 *   `preferProfile: "sub"` dipakai deteksi latar: substream jauh lebih murah
 *   didekode dan sesinya hidup sepanjang hari. Ini preferensi, bukan perintah —
 *   lihat `profileForStart`. Penonton tidak mengisinya, jadi selalu dapat main.
 */
export async function startHls(id, requestedOutput = "HLS Stable", opsi = {}) {
  const output = normalizeOutput(requestedOutput);
  let preferProfile = opsi.preferProfile;
  if (!preferProfile) {
    // Penonton lama tidak mengirim profil apa pun. Untuk kamera yang
    // aliran utamanya WAJIB ditranscode (mis. H.265) dan punya substream,
    // mulai dari sub: satu wall berisi belasan petak aliran utama berarti
    // belasan transcode libx264 serentak dan server lumpuh total.
    // Permintaan eksplisit "main" (tampilan penuh) tetap menaikkan sesi
    // lewat needsProfileRestart, jadi kualitas penuh tidak hilang.
    try {
      const cam = await getCamera(id);
      if (cam && cam.subPath && requiresTranscode(cam)) preferProfile = "sub";
    } catch { /* abaikan: profil bawaan berlaku */ }
  }
  const profile = profileForStart({
    preferProfile,
    subFailed: subBanned(id),
  });

  const locked = hlsStartLocks.get(id);
  if (locked) {
    /*
      Sesi yang SEDANG dimulai dipakai apa adanya, termasuk profilnya.
      Penonton yang kebetulan tiba tepat saat deteksi latar menyalakan
      substream akan mendapat sub untuk sesaat; permintaan berikutnya dari
      pemutar menaikkannya. Memaksa naik di sini berarti membongkar sesi yang
      belum selesai dibangun, dan itu jauh lebih merusak.
    */
    const session = await locked;
    if (session) session.lastRequestAt = Date.now();
    return session;
  }

  const startPromise = (async () => {
    const existing = hlsSessions.get(id);
    if (existing) {
      if (isChildAlive(existing.child)) {
        const perluNaik = needsProfileRestart(existing.profile, profile);
        if (existing.output === output && !perluNaik) {
          existing.lastRequestAt = Date.now();
          return existing;
        }
        await stopHls(id);
      } else {
        const closedAtMs = existing.closedAt ? new Date(existing.closedAt).getTime() : 0;
        if (existing.status === "error" && Date.now() - closedAtMs < 10000) {
          return existing;
        }
      }
    }

    const camera = await getCamera(id, { revealSecret: true });
    if (!camera) return null;
    if (!camera.enabled) {
      const err = new Error("Camera disabled");
      err.status = 409;
      throw err;
    }

    const dir = streamDir(id, output);
    let recordDir = null;

    if (camera.enableRecording) {
      // Always separate live stream (goes to /tmp) from recording (goes to HDD)
      const needsSeparateRecordOutput = true;

      if (needsSeparateRecordOutput) {
        recordDir = path.join(config.storageDir, "record_hls", id);
        await fs.mkdir(recordDir, { recursive: true });
        await fs.unlink(path.join(recordDir, "index.m3u8")).catch(() => {});
      } else {
        const oldRecordDir = path.join(config.storageDir, "record_hls", id);
        await fs.rm(oldRecordDir, { recursive: true, force: true }).catch(() => {});
      }

      await fs.mkdir(dir, { recursive: true });
      await fs.unlink(path.join(dir, "index.m3u8")).catch(() => {});
    } else {
      await cleanDir(dir);
    }
    
    const audioFallback = audioFailures.has(id);
    const args = buildHlsArgs({ camera, output, dir, recordDir, options: config, audioFallback, audioAbsent: audioAbsent.has(id), profile });

    const hasSmartFeatures = Boolean(camera.enableSmartDetection ?? (camera.enableRecording || camera.enableNotifications));

    /*
      stdin dibuka HANYA untuk sumber snapshot, karena di situ stdin adalah
      saluran videonya: snapshotFeeder memompa JPEG ke sana. Untuk sumber lain
      stdin tetap "ignore" agar ffmpeg tidak pernah menyentuh stdin backend.
    */
    const snapshotSource = isSnapshotSource(camera);
    const child = spawn(config.ffmpegBin, args, {
      stdio: [snapshotSource ? "pipe" : "ignore", "pipe", "pipe"],
    });
    const session = {
      id,
      key: id,
      output,
      profile,
      hlsMode: normalizeHlsMode(camera.hlsMode, config),
      rtspTransport: normalizeRtspTransport(camera.rtspTransport, config),
      rtspTimeoutOption: normalizeRtspTimeoutOption(camera.rtspTimeoutOption, config),
      dir,
      playlist: path.join(dir, "index.m3u8"),
      child,
      pid: child.pid,
      startedAt: nowIso(),
      status: "starting",
      rawError: "",
      lastRequestAt: Date.now(),
      keepAlive: Boolean(camera.enableRecording || camera.enableNotifications),
      lastFrame: null,
      lastFrameAt: Date.now(),
      snapshotFeeder: null,
      /*
        Bukti dekode. Frame pada pipa MJPEG deteksi gerak hanya muncul setelah
        ffmpeg berhasil MENDEKODE video sumber, jadi pencacah ini adalah bukti
        gambar benar-benar terbentuk — berbeda dari sekadar byte yang mengalir.
        Status LIVE bersandar pada angka ini, bukan pada bitrate.
      */
      decodedFrames: 0,
      firstFrameAt: null,
      sourceOpen: false,
      // streamStatus() sinkron, sedangkan getCamera() tidak. Yang dibutuhkan
      // untuk diagnosis disalin sekali di sini saat sesi dibuat.
      cameraInfo: {
        sourceType: camera.sourceType || null,
        videoCodec: camera.videoCodec || null,
        resolution: camera.resolution || null,
        audioMode: camera.audioMode || "Auto",
      },
    };
    hlsSessions.set(id, session);
    await markCameraStatus(id, { status: "starting" });

    logLifecycle(session, `spawn: ${config.ffmpegBin} ${maskArgs(args).join(" ")}`);

    if (snapshotSource && child.stdin) {
      session.snapshotFeeder = startSnapshotFeeder({
        camera,
        writable: child.stdin,
        log: (message) => logLifecycle(session, `snapshot: ${message}`),
        onFirstFrame: () => { session.sourceOpen = true; },
        onError: (err) => {
          // Dicatat sebagai error kamera, bukan disembunyikan: kalau snapshot
          // ikut gagal, tidak ada sumber gambar yang tersisa.
          session.rawError += `
[Snapshot] ${err.message}`;
          void logCameraError(id, `Snapshot source error: ${err.message}`);
        },
      });
      session.lajuSnapshotPenuh = normalizeSnapshotFps(camera.snapshotFps);
      session.detectFps = camera.detectFps;
      session.perangkatSnapshot = {
        device: { ip: camera.ip, httpPort: camera.httpPort || 80, username: camera.username, password: camera.password },
        kanal: resolveSnapshotChannel(camera),
      };
      /* Sesi latar dimulai tanpa penonton: langsung pada laju deteksi. */
      selaraskanLajuSnapshot(id, session);
    }

    const parse = extractJpegs();
    child.stdout.on("data", (chunk) => {
      recordCameraTraffic(id, "pull", chunk.length);
      parse(chunk, (frame) => {
        session.lastFrame = frame;
        session.lastFrameAt = Date.now();
        session.decodedFrames += 1;
        if (!session.firstFrameAt) session.firstFrameAt = session.lastFrameAt;
        
        // Feed frame to pixel-diff motion engine (non-blocking)
        const hasSmart = Boolean(camera.enableSmartDetection ?? (camera.enableRecording || camera.enableNotifications));
        const hasListeners = motionEmitter.listenerCount(`motion-${id}`) > 0;
        const hasAiListeners = motionEmitter.listenerCount(`ai-motion-${id}`) > 0;
        
        if (hasSmart || hasListeners || hasAiListeners) {
          try {
            const nowMs = Date.now();
            let pixelMotionDetected = false;

            // 1. Basic Motion Engine (runs every 250ms for smooth UI tracking)
            /*
              Interval mengikuti laju deteksi kamera, bukan 250 ms tetap.

              Pembandingan piksel berjalan di UTAS UTAMA, dan pada 250 ms
              tetap ia dikerjakan empat kali per detik per kamera apa pun
              setelannya — terukur ~44% satu inti per kamera, didominasi
              pekerjaan ini, bukan inferensi AI. Karena di utas utama,
              kelebihannya juga menunda penyajian HLS dan balasan API.
              Lihat `core/motionCadence.js`.
            */
            const jedaGerak = intervalGerakMs(camera.detectFps);
            if (sudahWaktunya(session.lastMotionProcess, nowMs, jedaGerak)) {
              session.lastMotionProcess = nowMs;
              const engine = getMotionEngine(id);
              const result = engine.processFrame(frame, {
                sensitivity: camera.motionSensitivity ?? 50,
                excludeAreas: camera.excludeAreas || [],
              });
              pixelMotionDetected = Boolean(result && result.motion);
              /*
                Gerbang AI dibuka oleh KOTAK gerak, bukan oleh aktivitas blok
                mentah. Versi pertama memakai `activity > 0` dan terukur
                membuka gerbang di SEMUA kamera hampir setiap detik: satu blok
                derau kompresi sudah cukup, sehingga AI tetap berjalan penuh di
                gambar yang kosong. Ukuran kotak minimum mesin gerak (~18 px)
                setara dengan kotak terkecil yang masih diterima penyaring
                kualitas deteksi (0,08% bidang), jadi objek yang terlalu kecil
                untuk membentuk kotak gerak juga terlalu kecil untuk dikenali AI.
              */
              if (pixelMotionDetected) session.lastMotionActivity = nowMs;
              /* Wilayah gerak FRAME INI, untuk potongan deteksi AI di bawah. */
              session.potonganGerak = pixelMotionDetected
                ? { pada: nowMs, wilayah: wilayahPotongan(result.boxes, result.width, result.height) }
                : null;
              
              // If basic motion detected something, trigger fallback (especially for 'pixel' mode)
              if (pixelMotionDetected && hasSmart) {
                const pixelBoxes = result.boxes.map(b => ({
                  ...b,
                  frameWidth: result.width,
                  frameHeight: result.height
                }));
                void handleMotionDetected(camera, null, pixelBoxes, frame); // Pass null so it relies purely on pixel mode
              }
            }

            // 2. Continuous AI Engine (runs independently)
            // session.aiBusy lock prevents worker queue buildup
            const modes = camera.detectionModes || ["pixel", "human", "pet"];
            const hasAiModes = modes.some(m => ["human", "pet", "object", "vehicle"].includes(m));
            const needsAi = (hasSmart && hasAiModes) || hasAiListeners;

            const aiIntervalMs = Math.max(200, 1000 / (camera.detectFps || 1));
            /*
              AI dipicu gerakan (lihat perluInferensi): laju penuh selama ada
              aktivitas atau ada yang menonton kotaknya, detak berkala saat
              gambar diam. Waktu dicatat saat inferensi DIMULAI; mencatatnya
              saat selesai membuat frame berikutnya selalu tampak terlalu dini
              dan laju efektifnya jatuh ke separuh.
            */
            if (needsAi && !session.aiBusy && perluInferensi({
              sekarang: nowMs,
              aiTerakhir: session.lastAiProcess,
              gerakTerakhir: session.lastMotionActivity,
              jedaAiMs: aiIntervalMs,
              adaPenonton: hasAiListeners,
            })) {
              session.aiBusy = true;
              session.lastAiProcess = nowMs;
              session.aiRuns = (session.aiRuns || 0) + 1;
              
              
              import("../core/aiDetector.js").then(ai => {
                const threshold = (camera.aiSensitivity ?? 50) / 100;
                /*
                  Potongan hanya dari gerakan frame yang sama: kotak gerak
                  dari frame sebelumnya bisa sudah tidak berisi apa-apa.
                */
                const potongan = session.potonganGerak?.pada === nowMs ? session.potonganGerak.wilayah : [];
                ai.detectObjects(frame, threshold, { potongan }).then(predictions => {
                  session.aiBusy = false;
                  
                  if (predictions === null) {
                    /*
                      Kolam penuh, frame dibuang. Waktu dikembalikan supaya
                      frame berikutnya langsung mencoba lagi, bukan menunggu
                      satu jeda penuh untuk inferensi yang tidak pernah terjadi.
                    */
                    session.lastAiProcess = null;
                    session.aiDropped = (session.aiDropped || 0) + 1;
                    return; // do not wipe previous UI boxes
                  }
                  
                  /* Penyaringan memakai taksonomi bersama (detectionTaxonomy)
                     supaya aturan kelas hanya hidup di satu tempat dan bisa
                     diuji tanpa menjalankan video. */
                  const modes = camera.detectionModes || ["pixel", "human", "pet"];
                  /*
                    Pengendara dibuang SEBELUM penyaringan mode: hanya di sini
                    kotak motornya pasti masih ada. Sesudahnya semua pemakai —
                    kotak di layar, penghitung lintasan, event, notifikasi —
                    melihat hasil yang sama. Lihat core/riderSuppression.js.
                  */
                  /*
                    Lalu benda diam yang dikira orang (kursi, tas, meja) —
                    lihat core/staticObjectGate.js. Bukti geraknya dari mesin
                    gerak kamera ini, yang memproses frame yang sama.
                  */
                  const engine = getMotionEngine(id);
                  const tanpaBendaDiam = saringBendaDiam(
                    buangPengendara(predictions || []),
                    (bbox, fw, fh) => engine.buktiGerak(bbox, fw, fh, { jendelaMs: JENDELA_BUKTI_MS }),
                  );
                  const filtered = tanpaBendaDiam.filter((p) => isWantedByModes(p, modes));
                  
                  let finalPredictions = filtered;
                  const now = Date.now();
                  
                  if (filtered.length > 0) {
                    session.lastAiPredictions = filtered;
                    session.lastAiPredictionTime = now;
                  } else if (session.lastAiPredictions && now - session.lastAiPredictionTime < 2000) {
                    // Temporal smoothing: Keep the box for 2 seconds if the AI momentarily drops it
                    finalPredictions = session.lastAiPredictions;
                  } else {
                    session.lastAiPredictions = null;
                  }
                  
                  /*
                    Analitik jalan dari hasil yang SUDAH tersaring: melacak
                    objek antar frame lalu menghitung yang melintasi garis.
                    Dipanggil walau tidak ada objek, karena jejak yang hilang
                    pun perlu ikut menua agar tidak dihitung ulang saat muncul
                    kembali.
                  */
                  void ingestDetections(camera, finalPredictions).then((analytics) => {
                    if (!analytics.crossings.length) return;
                    motionEmitter.emit(`count-${id}`, {
                      ts: new Date().toISOString(),
                      crossings: analytics.crossings,
                      counters: analytics.counters,
                    });
                  }).catch(() => {});

                  /*
                    Deteksi wajah dijalankan HANYA pada area orang yang sudah
                    ditemukan, bukan seluruh frame.

                    Model memperkecil masukan ke 320 piksel; pada frame selebar
                    2304 piksel, wajah setinggi 25 piksel menyusut jadi 3 dan
                    mustahil ditemukan. Memotong area orang lalu memperbesarnya
                    mengembalikan ukuran wajah ke rentang yang bisa dikenali —
                    dan diukur 3,7x lebih cepat (219ms vs 809ms) karena hanya
                    bagian yang mungkin berisi wajah yang diproses.
                  */
                  const faceModes = camera.detectionModes || [];
                  const wantFaces = faceModes.includes("face");
                  const wantRecognition = faceModes.includes("faceRecognition");
                  const personBoxes = finalPredictions
                    .filter((p) => p.class === "person")
                    .map((p) => p.bbox);

                  if (wantFaces && personBoxes.length && !session.faceBusy) {
                    session.faceBusy = true;
                    void detectFaces(frame, {
                      withDescriptors: wantRecognition,
                      minScore: 0.4,
                      regions: personBoxes,
                    }).then(async (faces) => {
                      session.faceBusy = false;
                      if (!faces || !faces.length) return;

                      let annotated = faces.map((fc) => ({ ...fc, match: null }));
                      if (wantRecognition) {
                        const people = await listPeople({ withDescriptors: true });
                        annotated = matchFaces(faces, people, matchThreshold());
                      }

                      motionEmitter.emit(`face-${id}`, {
                        ts: new Date().toISOString(),
                        faces: annotated.map((fc) => ({
                          box: fc.box,
                          score: fc.score,
                          frameWidth: fc.frameWidth,
                          frameHeight: fc.frameHeight,
                          // Descriptor tidak pernah dikirim ke peramban: besar,
                          // tidak berguna di layar, dan lebih baik tidak beredar.
                          match: fc.match
                            ? { name: fc.match.name, personId: fc.match.personId, confidence: fc.match.confidence }
                            : null,
                        })),
                      });
                    }).catch(() => { session.faceBusy = false; });
                  }

                  // Emit filtered AI results (>= 10%) to frontend via SSE so they appear in live view
                  motionEmitter.emit(`ai-motion-${id}`, {
                    ts: new Date().toISOString(),
                    /* Kapan frame ini tiba — bukan kapan AI selesai. Pemutar HLS
                       menahan kotaknya sampai video mencapai waktu ini. */
                    frameAt: nowMs,
                    predictions: finalPredictions
                  });

                  // Filter again strictly for events (must meet camera's AI Sensitivity setting)
                  const eventFiltered = finalPredictions.filter(p => p.score >= threshold);

                  // If AI found matching objects that meet the sensitivity threshold, trigger recording/notification
                  if (eventFiltered.length > 0 && hasSmart) {
                    void handleMotionDetected(camera, eventFiltered, null, frame);
                  }
                }).catch(err => {
                  session.aiBusy = false;
                  console.error("[AI Engine Error]", err);
                });
              }).catch(err => {
                session.aiBusy = false;
                console.error("[AI Load Error]", err);
              });
            }
          } catch (e) { /* ignore */ }
        }

        // Feed frame to any registered MJPEG clients
        const mjpeg = mjpegSessions.get(id);
        if (mjpeg) {
          mjpeg.status = "running";
          mjpeg.lastFrame = frame;
          for (const waiter of [...mjpeg.frameWaiters || []]) waiter(true);
          mjpeg.frameWaiters?.clear?.();
          for (const client of [...mjpeg.clients]) {
            writeMjpegFrame(id, client, frame);
          }
        }
      });
    });

    child.stderr.on("data", (chunk) => {
      writeFfmpegLog(session, chunk);
    });
    child.on("spawn", () => {
      session.status = "starting";
      session.pid = child.pid;
    });
    child.on("close", async (code, signal) => {
      session.snapshotFeeder?.stop();
      const wasRequestedStop = session.status === "stopped" || session.status === "idle-timeout";
      if (!wasRequestedStop) {
        session.status = signal === "SIGTERM" ? "stopped" : code === 0 ? "ended" : "error";
      } else if (session.status === "idle-timeout" && signal === "SIGTERM") {
        session.status = "stopped";
      }
      session.exitCode = code;
      session.signalCode = signal;
      session.closedAt = nowIso();
      logLifecycle(session, `closed: code=${code} signal=${signal || "-"}`);
      if (!wasRequestedStop && code !== 0 && signal !== "SIGTERM") {
        if (!audioAbsent.has(id) && audioTidakAdaDiSumber(session.rawError)) {
          audioAbsent.add(id);
          session.rawError += "\n[Audio] Sumber tidak mengirim trek audio; percobaan berikutnya berjalan tanpa audio agar video tetap tampil.";
        }
        if (camera.audioMode === "Auto" && !audioFailures.has(id)) {
          audioFailures.add(id);
          session.rawError += "\n[Audio Fallback] FFmpeg crashed. Mematikan audio untuk percobaan berikutnya.";
        }
        await markCameraStatus(id, { status: "offline" });
        await logCameraError(id, `Stream stopped unexpectedly (Code: ${code}, Signal: ${signal})`);
      }
    });
    child.on("error", async (err) => {
      session.snapshotFeeder?.stop();
      session.status = "error";
      session.rawError = err.message;
      session.closedAt = nowIso();
      logLifecycle(session, `spawn error: ${err.message}`);
      await markCameraStatus(id, { status: "offline" });
      await logCameraError(id, `Spawn error: ${err.message}`);
    });
    return session;
  })().finally(() => hlsStartLocks.delete(id));

  hlsStartLocks.set(id, startPromise);
  return startPromise;
}

export async function stopHls(id, _output) {
  const stopped = [];
  const stopOne = async (cameraId, session) => {
    if (!session) return;
    // Hentikan polling lebih dulu: kalau ffmpeg sudah mati sebelum ini,
    // handler "close" tidak akan pernah jalan dan polling akan menggantung.
    session.snapshotFeeder?.stop();
    if (isChildAlive(session.child)) {
      await new Promise((resolve) => {
        let exited = false;
        session.child.once("close", () => {
          exited = true;
          resolve();
        });
        session.child.kill("SIGTERM");
        setTimeout(() => {
          if (!exited && isChildAlive(session.child)) {
            console.log(`[StreamManager] Process ${session.pid} (Camera: ${cameraId}) did not exit on SIGTERM. Sending SIGKILL...`);
            session.child.kill("SIGKILL");
          }
          resolve();
        }, 2000);
      });
    }
    session.status = "stopped";
    session.closedAt = nowIso();
    stopped.push(cameraId);
  };

  if (id) {
    await stopOne(id, hlsSessions.get(id));
    hlsSessions.delete(id);
  } else {
    for (const [cameraId, session] of hlsSessions.entries()) {
      await stopOne(cameraId, session);
    }
    hlsSessions.clear();
  }
  return stopped;
}

export async function waitForPlaylist(session) {
  const started = Date.now();
  while (Date.now() - started < config.hlsStartTimeoutMs) {
    // eslint-disable-next-line no-await-in-loop
    if (await playlistReady(session.playlist)) {
      session.status = "running";
      await tandaiOnline(session.id);
      return true;
    }
    if (!isChildAlive(session.child) && session.status !== "starting") return false;
    // eslint-disable-next-line no-await-in-loop
    await new Promise((resolve) => setTimeout(resolve, 250));
  }
  const ok = await exists(session.playlist);
  if (ok) {
    session.status = "running";
    await tandaiOnline(session.id);
  }
  return ok;
}

export function getHlsFilePath(id, output, filename) {
  const safeName = filename || "index.m3u8";
  if (safeName.includes("..") || safeName.includes("/") || safeName.includes("\\")) return null;
  return path.join(streamDir(id, normalizeOutput(output)), safeName);
}

function proxyHttpMjpeg(id, camera, res) {
  const source = buildSourceUrl(camera);
  const url = new URL(source);
  const client = url.protocol === "https:" ? https : http;
  let firstByte = false;
  const req = client.get(url, async (upstream) => {
    if ((upstream.statusCode || 200) < 400) await tandaiOnline(id);
    res.writeHead(upstream.statusCode || 200, {
      "Content-Type": upstream.headers["content-type"] || "multipart/x-mixed-replace; boundary=frame",
      "Cache-Control": "no-cache, no-store, must-revalidate",
      "Pragma": "no-cache",
      "Connection": "close",
    });
    upstream.on("data", (chunk) => {
      firstByte = true;
      recordCameraTraffic(id, "pull", chunk.length);
      recordCameraTraffic(id, "out", chunk.length);
    });
    upstream.pipe(res);
  });
  req.setTimeout(config.mjpegStartTimeoutMs, () => {
    if (!firstByte) req.destroy(new Error(`MJPEG timeout ${config.mjpegStartTimeoutMs}ms: tidak ada frame dari source`));
  });
  req.on("error", async (err) => {
    await markCameraStatus(id, { status: "offline" });
    if (!res.headersSent) res.status(504).json({ error: err.message });
    else res.end();
  });
  res.on("close", () => req.destroy());
}

function extractJpegs() {
  let buffer = Buffer.alloc(0);
  let frameCount = 0;
  return (chunk, onFrame) => {
    buffer = Buffer.concat([buffer, chunk]);
    while (true) {
      const start = buffer.indexOf(Buffer.from([0xff, 0xd8]));
      const end = start >= 0 ? buffer.indexOf(Buffer.from([0xff, 0xd9]), start + 2) : -1;
      if (start < 0 || end < 0) {
        if (buffer.length > 4_000_000) buffer = buffer.slice(-256_000);
        break;
      }
      const frame = buffer.slice(start, end + 2);
      buffer = buffer.slice(end + 2);
      frameCount++;
      if (frameCount % 10 === 0) console.log(`[extractJpegs] parsed ${frameCount} frames, buffer size ${buffer.length}`);
      onFrame(frame);
    }
  };
}

function writeMjpegFrame(id, res, frame) {
  if (res.writableEnded || res.destroyed) return;
  const header = `--frame\r\nContent-Type: image/jpeg\r\nContent-Length: ${frame.length}\r\n\r\n`;
  res.write(header);
  res.write(frame);
  res.write("\r\n");
  recordCameraTraffic(id, "out", Buffer.byteLength(header) + frame.length + 2);
}

async function startSharedMjpeg(id) {
  const existing = mjpegSessions.get(id);
  if (existing) return existing;

  const hlsSession = await startHls(id);
  if (!hlsSession) return null;

  const session = {
    id,
    output: "MJPEG",
    clients: new Set(),
    startedAt: nowIso(),
    status: hlsSession.status === "running" ? "running" : "starting",
    rawError: "",
    lastFrame: hlsSession.lastFrame || null,
    frameWaiters: new Set(),
    stopTimer: null,
  };
  mjpegSessions.set(id, session);
  return session;
}

function scheduleMjpegStop(id, session) {
  if (session.stopTimer) clearTimeout(session.stopTimer);
  session.stopTimer = setTimeout(() => {
    if (session.clients.size > 0) return;
    mjpegSessions.delete(id);
  }, config.streamIdleMs);
}

export async function waitForMjpegFrame(session, timeoutMs = config.mjpegStartTimeoutMs) {
  if (!session) return false;
  if (session.lastFrame) return true;
  
  const hlsSession = hlsSessions.get(session.id);
  if (!hlsSession || !isChildAlive(hlsSession.child)) return false;

  return new Promise((resolve) => {
    let done = false;
    const finish = (ok) => {
      if (done) return;
      done = true;
      clearTimeout(timer);
      session.frameWaiters?.delete?.(finish);
      resolve(Boolean(ok));
    };
    const timer = setTimeout(() => finish(false), Math.max(1000, timeoutMs));
    session.frameWaiters?.add?.(finish);
  });
}

export async function startMjpeg(id) {
  return startSharedMjpeg(id);
}

export async function serveMjpeg(id, res) {
  const camera = await getCamera(id, { revealSecret: true });
  if (!camera) {
    res.status(404).json({ error: "Camera not found" });
    return;
  }
  if (!camera.enabled) {
    res.status(409).json({ error: "Camera disabled" });
    return;
  }

  if (camera.sourceType === "MJPEG") {
    proxyHttpMjpeg(id, camera, res);
    return;
  }

  const session = await startSharedMjpeg(id);
  if (!session) {
    res.status(404).json({ error: "Camera not found" });
    return;
  }
  if (session.stopTimer) {
    clearTimeout(session.stopTimer);
    session.stopTimer = null;
  }

  const ready = await waitForMjpegFrame(session);
  if (!ready) {
    session.status = "error";
    const msg = classifyStreamError(session.rawError)?.message
      || "Kamera tidak mengirim frame sebelum batas waktu. Periksa IP, port, path, dan jaringan kamera.";
    await markCameraStatus(id, { status: "offline" });
    if (isChildAlive(session.child) && session.clients.size === 0) session.child.kill("SIGTERM");
    res.status(504).json({ error: msg });
    return;
  }

  res.writeHead(200, {
    "Content-Type": "multipart/x-mixed-replace; boundary=frame",
    "Cache-Control": "no-cache, no-store, must-revalidate",
    "Pragma": "no-cache",
    "Connection": "close",
  });

  session.clients.add(res);
  if (session.lastFrame) writeMjpegFrame(id, res, session.lastFrame);
  res.on("close", () => {
    session.clients.delete(res);
    if (session.clients.size === 0) scheduleMjpegStop(id, session);
  });
}

export function streamStatus() {
  const now = Date.now();
  const items = [];
  for (const [id, session] of hlsSessions.entries()) {
    if (session.status === "starting" && fsSync.existsSync(session.playlist)) {
      session.status = "running";
    }
    const alive = isChildAlive(session.child);
    const described = describeStream(session, { camera: session.cameraInfo, childAlive: alive });
    items.push({
      key: id,
      id: session.id,
      output: session.output,
      // Status eksplisit berbasis bukti dekode; lihat streamState.js.
      state: described.state,
      diagnostics: described.diagnostics,
      hlsMode: session.hlsMode,
      rtspTransport: session.rtspTransport,
      rtspTimeoutOption: session.rtspTimeoutOption || "none",
      pid: session.pid,
      status: isChildAlive(session.child) ? session.status : session.status || "stopped",
      startedAt: session.startedAt,
      closedAt: session.closedAt || null,
      exitCode: session.exitCode ?? null,
      signalCode: session.signalCode ?? null,
      lastRequestAt: session.lastRequestAt ? new Date(session.lastRequestAt).toISOString() : null,
      idleSeconds: session.lastRequestAt ? Math.round((now - session.lastRequestAt) / 1000) : null,
      viewers: activeViewerCount(id),
      /*
        Galat dilaporkan dengan melihat keadaan sesi, bukan hanya stderr-nya.
        Aliran yang sedang menghasilkan frame tidak sedang gagal — lihat
        publicStreamError di streamError.js.
      */
      error: publicStreamError(session.rawError, {
        state: described.state,
        lastDecodedFrameAgeMs: described.diagnostics?.lastDecodedFrameAgeMs ?? null,
      }),
      playlistReady: fsSync.existsSync(session.playlist),
      /*
        Bukti bahwa sensor benar-benar bekerja di kamera ini, bukan hanya
        tersetel: berapa frame sudah diperiksa AI, berapa yang terbuang karena
        kolam worker penuh, dan kapan terakhir ada gerakan. Tanpa ini kamera
        yang deteksinya diam-diam tidak pernah berjalan terlihat sama persis
        dengan kamera yang sedang sepi.
      */
      deteksi: {
        inferensi: session.aiRuns || 0,
        dibuangKolamPenuh: session.aiDropped || 0,
        gerakTerakhirDetik: session.lastMotionActivity ? Math.round((now - session.lastMotionActivity) / 1000) : null,
        aiTerakhirDetik: session.lastAiProcess ? Math.round((now - session.lastAiProcess) / 1000) : null,
      },
    });
  }
  for (const [id, session] of mjpegSessions.entries()) {
    items.push({
      key: `${id}:mjpeg`,
      id,
      output: "MJPEG",
      rtspTransport: session.rtspTransport,
      rtspTimeoutOption: session.rtspTimeoutOption || "none",
      pid: session.pid,
      status: isChildAlive(session.child) ? session.status : session.status || "stopped",
      clients: activeViewerCount(id),
      startedAt: session.startedAt,
      closedAt: session.closedAt || null,
      exitCode: session.exitCode ?? null,
      signalCode: session.signalCode ?? null,
      error: classifyStreamError(session.rawError),
    });
  }
  return items;
}

function estimatedKbpsFor(streamType) {
  return streamType === "MJPEG"
    ? config.mjpegBandwidthKbps
    : streamType === "HLS Low Latency"
      ? config.hlsLowLatencyBandwidthKbps
      : config.hlsStableBandwidthKbps;
}

/**
 * Status kamera saat ini, diturunkan dari bukti aliran data.
 *
 * Aturannya ada di core/runtimeStatus.js; di sini hanya dikumpulkan buktinya
 * dari ketiga jalur aliran. Sebelumnya jalur fMP4/MSE sama sekali tidak
 * diperiksa, sehingga kamera yang gambarnya tampil di layar lewat jalur itu
 * selamanya dilaporkan "starting".
 */
/**
 * Pasang atau lepas penanda "jaga tetap hidup" pada sesi yang SUDAH ada.
 *
 * Tidak pernah menyalakan aliran baru — melepas penanda pada kamera yang
 * alirannya sudah mati tidak boleh malah menyalakannya kembali.
 *
 * Penanda ini membuat peredam idle terus menyegarkan waktu permintaan sesi.
 * Tanpa cara melepasnya, kamera yang deteksinya dimatikan tetap menjalankan
 * ffmpeg selamanya — terukur: enam kamera, sepuluh menit tanpa penonton,
 * masing-masing ~100% satu inti.
 */
export function setBackgroundKeepAlive(id, keep) {
  const session = hlsSessions.get(id);
  if (!session) return false;
  if (session.keepAlive === keep) return false;
  session.keepAlive = keep;
  if (!keep) {
    // Mulai menghitung diam dari sekarang, bukan dari permintaan terakhir yang
    // sudah lama lewat; sesi berhenti setelah tenggang idle yang normal.
    session.lastRequestAt = Date.now();
  }
  return true;
}

export function streamRuntimeStatusFor(id) {
  const hls = hlsSessions.get(id);
  if (hls && isChildAlive(hls.child) && hls.status === "starting" && fsSync.existsSync(hls.playlist)) {
    hls.status = "running";
  }
  const mjpeg = mjpegSessions.get(id);

  // Sesi realtime dikunci per profil, jadi diambil yang paling baru berfragmen.
  let realtime = null;
  for (const sesi of realtimeStatus()) {
    if (sesi.id !== id) continue;
    if (!realtime || (sesi.fragments || 0) > (realtime.fragments || 0)) realtime = sesi;
  }

  return deriveRuntimeStatus({
    realtime: realtime && { fragments: realtime.fragments, lastFragmentAgeMs: realtime.lastFragmentAgeMs },
    hls: hls && { alive: isChildAlive(hls.child), status: hls.status, playlistReady: fsSync.existsSync(hls.playlist) },
    mjpeg: mjpeg && { alive: isChildAlive(mjpeg.child), status: mjpeg.status },
  });
}

function cameraTrafficRatesFor(id, fallbackPullKbps = 0, fallbackOutKbps = 0) {
  const now = Date.now();
  const totals = cameraTraffic(id);
  const prev = cameraTrafficLast.get(id) || { at: now, pullBytes: totals.pullBytes, outBytes: totals.outBytes };
  const elapsed = Math.max(0.25, (now - prev.at) / 1000);
  const measuredPull = (totals.pullBytes - prev.pullBytes) / elapsed;
  const measuredOut = (totals.outBytes - prev.outBytes) / elapsed;
  cameraTrafficLast.set(id, { at: now, pullBytes: totals.pullBytes, outBytes: totals.outBytes });
  return {
    pullBytesPerSec: Math.max(0, measuredPull, (Number(fallbackPullKbps || 0) * 1000) / 8),
    outBytesPerSec: Math.max(0, measuredOut, (Number(fallbackOutKbps || 0) * 1000) / 8),
  };
}

export function streamMetricsFor(id, streamType) {
  let viewers = 0;
  let running = false;
  let starting = false;
  const hls = hlsSessions.get(id);
  if (hls && isChildAlive(hls.child)) {
    running = hls.status === "running";
    starting = hls.status !== "running";
  }
  const mjpeg = mjpegSessions.get(id);
  if (mjpeg && isChildAlive(mjpeg.child)) {
    running = running || mjpeg.status === "running";
    starting = starting || mjpeg.status !== "running";
  }
  if (running || starting) {
    viewers = activeViewerCount(id);
  }
  const perViewerKbps = estimatedKbpsFor(streamType);
  const fallbackOutKbps = viewers === 0 ? 0 : perViewerKbps * viewers;
  const fallbackPullKbps = (running || starting) ? perViewerKbps : 0;
  const rates = cameraTrafficRatesFor(id, fallbackPullKbps, fallbackOutKbps);
  const bandwidthKbps = (rates.outBytesPerSec * 8) / 1000;
  const cctvPullKbps = (rates.pullBytesPerSec * 8) / 1000;
  const latencyMs = viewers === 0 ? 0 : streamType === "MJPEG" ? 700 : streamType === "HLS Low Latency" ? 650 : 1800;
  return {
    viewers, running, starting,
    bandwidthKbps, cctvPullKbps, latencyMs,
    outBytesPerSec: rates.outBytesPerSec,
    pullBytesPerSec: rates.pullBytesPerSec,
    activeViewers: getActiveViewerList(id),
  };
}

export function streamSystemMetrics() {
  let cctvPullKbps = 0;
  let cctvOutKbps = 0;
  let viewers = 0;
  let activeProcesses = 0;
  const seen = new Set();
  for (const [id, session] of hlsSessions.entries()) {
    if (!isChildAlive(session.child)) continue;
    activeProcesses += 1;
    const type = session.output || "HLS Stable";
    const per = estimatedKbpsFor(type);
    cctvPullKbps += per;
    const v = activeViewerCount(id);
    viewers += v;
    cctvOutKbps += per * v;
    seen.add(id);
  }
  for (const [id, session] of mjpegSessions.entries()) {
    if (!isChildAlive(session.child)) continue;
    activeProcesses += 1;
    const per = estimatedKbpsFor("MJPEG");
    cctvPullKbps += per;
    const v = activeViewerCount(id);
    viewers += v;
    cctvOutKbps += per * v;
    seen.add(id);
  }
  return { cctvPullKbps, cctvOutKbps, viewers, activeProcesses, activeCameras: seen.size };
}

export async function stopMjpeg(id) {
  const mjpeg = mjpegSessions.get(id);
  if (mjpeg) {
    mjpegSessions.delete(id);
    return true;
  }
  return false;
}

export async function stopCameraStreams(id) {
  const stopped = await stopHls(id);
  if (await stopMjpeg(id)) {
    stopped.push(`${id}:mjpeg`);
  }
  return stopped;
}

export async function stopAllStreams() {
  await stopHls();
  /*
    Sesi realtime WAJIB ikut dihentikan di sini.

    Sebelumnya tidak, dan akibatnya setiap kali backend dimatikan atau
    di-restart, setiap proses ffmpeg realtime yang sedang aktif kehilangan
    induknya dan terus berjalan tanpa batas. Jumlahnya menumpuk setiap restart.
    Angka dari produksi ada di catatan `stopAllRealtime`.
  */
  stopAllRealtime();
  mjpegSessions.clear();
}

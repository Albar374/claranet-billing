/**
 * Sinkron kamera → go2rtc (live view WebRTC). Lihat docs/cctv-webrtc-contract.md §2.
 *
 * go2rtc tidak punya stream statis: mesin ini mendaftarkan setiap kamera RTSP
 * aktif lewat API go2rtc (internal docker, http://go2rtc:1984):
 *   PUT    /api/streams?name=<nama>&src=<url>[&src=<url2>]   (200, tanpa body)
 *   DELETE /api/streams?src=<nama>                           (200)
 *   GET    /api/streams  → { "<nama>": {...}, ... }
 *   GET    /api          → { version, ... }
 * (diverifikasi terhadap internal/streams/api.go & internal/api/api.go go2rtc v1.9.15).
 *
 * go2rtc kehilangan stream dinamis saat restart (config tulisnya di tmpfs),
 * jadi selain saat kamera berubah, sinkron juga berjalan berkala tiap 60 detik.
 * Gagal = log peringatan, TIDAK PERNAH melempar ke pemanggil.
 *
 * Kredensial kamera hanya dikirim ke go2rtc (di dalam URL sumber); tidak pernah
 * ke log (redactError) maupun ke browser (payload kamera hanya membawa NAMA stream).
 *
 * Modul ini sengaja tidak mengimpor config.js / cameraService.js: pemuat daftar
 * kamera disuntikkan lewat startGo2rtcSync(), supaya logikanya bisa diuji tanpa
 * dependensi native.
 */
import { buildSourceUrl, pathForProfile, defaultPath, normalizePath } from "../core/cctv.js";
import { bolehAksesKamera } from "../core/aksesKamera.js";
import { redactError } from "../core/redact.js";

export const SYNC_INTERVAL_MS = 60_000;
const TIMEOUT_MS = 4000;
const PREFIX = "cam_";
/** Bentuk nama stream yang sah (sama dengan filter nginx /cctv-rtc/). */
export const RTC_NAME_RE = /^cam_[A-Za-z0-9_-]+$/;
/*
  Karakter yang tidak boleh ada di URL sumber go2rtc: `#` memulai parameter
  go2rtc (mis. #video=, #backchannel=), dan spasi/kutip/backslash bisa
  menyisipkan argumen ke perintah ffmpeg yang dirakit go2rtc dari URL itu.
*/
const UNSAFE_SOURCE_RE = /[\s#"'`\\]/;

/** URL API go2rtc dari env; kosong = fitur WebRTC mati. */
export function go2rtcUrl(env = process.env) {
  return String(env.GO2RTC_URL || "").trim().replace(/\/+$/, "");
}

export function rtcEnabled(env = process.env) {
  return go2rtcUrl(env) !== "";
}

/** Nama stream go2rtc untuk kamera + profil ("main" | "sub"). */
export function rtcName(cameraId, profile = "main") {
  const base = PREFIX + String(cameraId ?? "").replace(/[^A-Za-z0-9_-]/g, "_");
  return String(profile).toLowerCase() === "sub" ? `${base}_sub` : base;
}

/** Hanya kamera RTSP/ONVIF aktif ber-IP yang dilayani go2rtc. */
export function rtcEligible(camera) {
  if (!camera || camera.enabled === false) return false;
  const type = camera.sourceType || "RTSP";
  if (type !== "RTSP" && type !== "RTSP+ONVIF") return false;
  if (String(camera.ip || "").trim() === "") return false;
  // Kredensial di-encodeURIComponent oleh buildSourceUrl; ip & path tidak.
  try {
    return !UNSAFE_SOURCE_RE.test(buildSourceUrl(camera))
      && !UNSAFE_SOURCE_RE.test(buildSourceUrl(camera, { profile: "sub" }));
  } catch {
    return false;
  }
}

function mainPath(camera) {
  return normalizePath(camera.sourcePath || defaultPath(camera.sourceType || "RTSP"));
}

/** Apakah kamera punya sub-stream yang BEDA dari main (path eksplisit/turunan). */
export function hasDistinctSub(camera) {
  const main = mainPath(camera);
  const sub = normalizePath(pathForProfile({ ...camera, sourcePath: main }, "sub") || main);
  return sub !== main;
}

/**
 * Nama stream untuk klien: { main, sub } atau null.
 * Tanpa sub-stream yang berbeda, `sub` = nama main (tidak membuka koneksi kedua).
 */
export function rtcNamesFor(camera, env = process.env) {
  if (!rtcEnabled(env) || !rtcEligible(camera)) return null;
  const main = rtcName(camera.id, "main");
  return { main, sub: hasDistinctSub(camera) ? rtcName(camera.id, "sub") : main };
}

/** Salinan kamera dengan field `rtc` (dipakai payload ke klien). */
export function withRtc(camera, env = process.env) {
  if (!camera || typeof camera !== "object") return camera;
  const rtc = collidedIds.has(camera.id) ? null : rtcNamesFor(camera, env);
  return { ...camera, rtc };
}

/* Kamera yang namanya bertabrakan pada sinkron terakhir (diisi syncGo2rtc). */
const collidedIds = new Set();

/**
 * Daftar sumber go2rtc untuk satu profil. Kamera yang disetel transcode
 * (hlsMode "transcode", biasanya H.265) mendapat sumber kedua ffmpeg → H.264;
 * go2rtc memilih sumber yang codec-nya cocok dengan offer browser, jadi
 * browser yang sanggup H.265 tetap memakai sumber langsung (tanpa CPU).
 * Server RTSP go2rtc dimatikan, karena itu ffmpeg membaca URL kamera langsung
 * (bukan `ffmpeg:<nama stream>` yang butuh RTSP lokal go2rtc).
 */
export function rtcSources(camera, profile = "main") {
  const url = buildSourceUrl(camera, profile === "sub" ? { profile: "sub" } : {});
  const sources = [url];
  if (camera.hlsMode === "transcode") sources.push(`ffmpeg:${url}#video=h264`);
  return sources;
}

/**
 * Rencana pendaftaran: { streams: nama → sumber[], owners: nama → kamera,
 * collided: Set id kamera yang namanya bertabrakan dengan kamera sebelumnya }.
 * Urutan = urutan daftar kamera; kamera PERTAMA yang memakai nama menang,
 * kamera berikutnya tidak didaftarkan dan mendapat rtc:null.
 */
export function planStreams(cameras, env = process.env) {
  const streams = new Map();
  const owners = new Map();
  const collided = new Set();
  if (!rtcEnabled(env)) return { streams, owners, collided };
  for (const camera of cameras || []) {
    const names = rtcNamesFor(camera, env);
    if (!names) continue;
    const wanted = names.sub === names.main ? [names.main] : [names.main, names.sub];
    if (wanted.some((n) => owners.has(n))) { collided.add(camera.id); continue; }
    streams.set(names.main, rtcSources(camera, "main"));
    owners.set(names.main, camera);
    if (names.sub !== names.main) {
      streams.set(names.sub, rtcSources(camera, "sub"));
      owners.set(names.sub, camera);
    }
  }
  return { streams, owners, collided };
}

/** Peta nama → sumber[] yang SEHARUSNYA terdaftar di go2rtc. */
export function desiredStreams(cameras, env = process.env) {
  return planStreams(cameras, env).streams;
}

/** Kamera pemilik nama stream (main ATAU sub), atau null. */
export function findCameraByRtcName(cameras, name, env = process.env) {
  if (typeof name !== "string" || !RTC_NAME_RE.test(name)) return null;
  return planStreams(cameras, env).owners.get(name) || null;
}

/**
 * Keputusan /api/rtc/authorize (status HTTP). Token sudah diperiksa
 * middleware requireAuth (401 di sana); di sini hanya 204 / 403.
 */
export function rtcAuthorizeStatus(auth, cameras, src, { requireAuth = true, env = process.env } = {}) {
  if (!rtcEnabled(env)) return 403;
  if (typeof src !== "string" || !RTC_NAME_RE.test(src)) return 403;
  const camera = findCameraByRtcName(cameras, src, env);
  if (!camera) return 403;
  return bolehAksesKamera(auth, camera, { requireAuth }) ? 204 : 403;
}

/* ---------------------------------------------------------------- klien API */

async function call(method, pathAndQuery, { env = process.env, fetchImpl = globalThis.fetch } = {}) {
  const base = go2rtcUrl(env);
  if (!base) throw new Error("go2rtc nonaktif");
  const ctrl = new AbortController();
  const timer = setTimeout(() => ctrl.abort(), TIMEOUT_MS);
  try {
    const res = await fetchImpl(`${base}${pathAndQuery}`, { method, signal: ctrl.signal });
    const text = await res.text().catch(() => "");
    /*
      go2rtc v1.9.15 PUT/DELETE /api/streams mengubah stream di memori DULU,
      lalu menyimpan ke berkas config; berkas kita read-only, jadi langkah
      kedua gagal → HTTP 400 "...read-only file system". Stream-nya tetap
      sudah terdaftar/terhapus — itu sukses bagi kita.
    */
    if (res.status === 400 && (method === "PUT" || method === "DELETE")
      && /read-only file system|config file disabled|^yaml: /i.test(text)) return "";
    if (!res.ok) throw new Error(`go2rtc ${method} ${pathAndQuery.split("?")[0]} → HTTP ${res.status} ${text.slice(0, 200)}`);
    return text;
  } finally {
    clearTimeout(timer);
  }
}

async function getJson(path, opts) {
  const text = await call("GET", path, opts);
  try { return JSON.parse(text || "null"); } catch { return null; }
}

function streamsQuery(name, sources) {
  const q = new URLSearchParams();
  q.set("name", name);
  for (const s of sources) q.append("src", s);
  return `/api/streams?${q.toString()}`;
}

/* ------------------------------------------------------------ status sinkron */

const state = {
  loader: null,
  timer: null,
  running: null,
  pending: false,
  debounce: null,
  /** nama → kunci sumber terakhir yang berhasil di-PUT (bukan URL mentah). */
  registered: new Map(),
  lastSyncAt: null,
  lastError: null,
  lastWarnAt: 0,
};

function warn(message, err) {
  // Peringatan dijarangkan (go2rtc mati = gagal tiap 60 detik).
  const now = Date.now();
  state.lastError = redactError(err?.message || err || message);
  if (now - state.lastWarnAt < 5 * 60_000) return;
  state.lastWarnAt = now;
  console.warn(`[go2rtc] ${message}: ${state.lastError}`);
}

function sourceKey(sources) {
  return sources.join("\n");
}

/** Untuk uji: kosongkan memori pendaftaran. */
export function resetGo2rtcState() {
  state.registered.clear();
  collidedIds.clear();
  state.lastSyncAt = null;
  state.lastError = null;
  state.lastWarnAt = 0;
}

/**
 * Satu putaran sinkron penuh: daftarkan yang hilang/berubah, hapus stream
 * `cam_*` yang tidak lagi diinginkan. Mengembalikan ringkasan; tidak melempar.
 */
export async function syncGo2rtc(cameras, opts = {}) {
  const env = opts.env || process.env;
  const summary = { ok: false, put: 0, deleted: 0, failed: 0, total: 0 };
  if (!rtcEnabled(env)) return { ...summary, ok: true, disabled: true };
  try {
    const plan = planStreams(cameras, env);
    const want = plan.streams;
    summary.total = want.size;
    summary.collided = plan.collided.size;
    const baru = [...plan.collided].filter((id) => !collidedIds.has(id));
    collidedIds.clear();
    for (const id of plan.collided) collidedIds.add(id);
    if (baru.length) {
      console.warn(`[go2rtc] nama stream bertabrakan, kamera berikut tanpa WebRTC (rtc:null): ${baru.join(", ")}`);
    }
    const current = await getJson("/api/streams", opts);
    const present = new Set(current && typeof current === "object" ? Object.keys(current) : []);
    for (const name of [...state.registered.keys()]) {
      if (!present.has(name)) state.registered.delete(name); // go2rtc restart
    }
    for (const [name, sources] of want) {
      const key = sourceKey(sources);
      if (present.has(name) && state.registered.get(name) === key) continue;
      try {
        // eslint-disable-next-line no-await-in-loop
        await call("PUT", streamsQuery(name, sources), opts);
        state.registered.set(name, key);
        summary.put += 1;
      } catch (err) {
        summary.failed += 1;
        warn(`gagal mendaftarkan ${name}`, err);
      }
    }
    for (const name of present) {
      if (!name.startsWith(PREFIX) || want.has(name)) continue;
      try {
        // eslint-disable-next-line no-await-in-loop
        await call("DELETE", `/api/streams?${new URLSearchParams({ src: name })}`, opts);
        state.registered.delete(name);
        summary.deleted += 1;
      } catch (err) {
        summary.failed += 1;
        warn(`gagal menghapus ${name}`, err);
      }
    }
    summary.ok = summary.failed === 0;
    state.lastSyncAt = new Date().toISOString();
    if (summary.ok) state.lastError = null;
  } catch (err) {
    warn("sinkron gagal (go2rtc tidak terjangkau?)", err);
  }
  return summary;
}

async function runOnce() {
  if (!state.loader) return null;
  try {
    const cameras = await state.loader();
    return await syncGo2rtc(cameras);
  } catch (err) {
    warn("gagal membaca daftar kamera", err);
    return null;
  }
}

/**
 * Minta sinkron (debounce 500 ms, satu putaran sekaligus). `cameraId` opsional:
 * paksa PUT ulang stream kamera itu (mis. tombol restart) walau tampak sama.
 */
export function requestGo2rtcSync(cameraId) {
  if (!rtcEnabled() || !state.loader) return;
  if (cameraId) {
    state.registered.delete(rtcName(cameraId, "main"));
    state.registered.delete(rtcName(cameraId, "sub"));
  }
  clearTimeout(state.debounce);
  state.debounce = setTimeout(() => {
    if (state.running) { state.pending = true; return; }
    state.running = runOnce().finally(() => {
      state.running = null;
      if (state.pending) { state.pending = false; requestGo2rtcSync(); }
    });
  }, 500);
  state.debounce.unref?.();
}

/** Mulai sinkron (saat start + berkala). `loader` = async () => kamera lengkap kredensial. */
export function startGo2rtcSync(loader) {
  state.loader = loader;
  if (!rtcEnabled()) {
    console.log("[go2rtc] GO2RTC_URL kosong — live view WebRTC nonaktif.");
    return;
  }
  console.log(`[go2rtc] sinkron stream ke ${go2rtcUrl()} tiap ${SYNC_INTERVAL_MS / 1000} detik.`);
  requestGo2rtcSync();
  clearInterval(state.timer);
  state.timer = setInterval(() => requestGo2rtcSync(), SYNC_INTERVAL_MS);
  state.timer.unref?.();
}

export function stopGo2rtcSync() {
  clearInterval(state.timer);
  clearTimeout(state.debounce);
  state.timer = null;
}

/** GET /api/rtc/status → { enabled, online, version, streams, ... } (tanpa kredensial). */
export async function go2rtcStatus(opts = {}) {
  const env = opts.env || process.env;
  if (!rtcEnabled(env)) return { enabled: false, online: false, version: null, streams: 0 };
  let online = false;
  let version = null;
  let streams = 0;
  try {
    const info = await getJson("/api", opts);
    online = true;
    version = info?.version ? String(info.version) : null;
    const list = await getJson("/api/streams", opts);
    if (list && typeof list === "object") streams = Object.keys(list).filter((n) => n.startsWith(PREFIX)).length;
  } catch (err) {
    state.lastError = redactError(err?.message || err);
  }
  return {
    enabled: true,
    online,
    version,
    streams,
    registered: state.registered.size,
    lastSyncAt: state.lastSyncAt,
    lastError: online ? state.lastError : (state.lastError || "go2rtc tidak terjangkau"),
  };
}

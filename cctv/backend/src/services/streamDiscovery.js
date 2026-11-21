import net from "node:net";
import http from "node:http";
import https from "node:https";
import { spawn } from "node:child_process";
import { URL } from "node:url";
import { createRequire } from "node:module";
import { config } from "../core/config.js";
import { createOnvifConnector } from "../modules/ptz/onvifConnection.js";
import { redactError } from "../core/redact.js";
import { fetchSnapshot, getDeviceInfo, listInputProxyChannels, listStreamingChannels } from "../modules/devices/hikvisionIsapi.js";
import { isJpeg, markLikelyEmpty, shouldTrySnapshot } from "../core/snapshotFallback.js";
import { ujiSnapshot } from "../stream/snapshotProbe.js";
import { resolveSnapshotChannel } from "../stream/snapshotFeeder.js";
import { galatAutentikasi } from "../core/authBackoff.js";
import { decodeProbe } from "../core/decodeProbe.js";
import {
  CHANNEL_TEMPLATES,
  DEVICE_TYPES,
  DEFAULT_CHANNEL_COUNT,
  renderChannelPath,
  templatesForBrand,
} from "../core/recorders.js";

/**
 * Deteksi otomatis stream path kamera dari IP + port.
 *
 * Dua strategi, dijalankan berurutan:
 *
 *   1. ONVIF GetStreamUri — jawaban OTORITATIF. Kamera menyebutkan sendiri
 *      URI stream-nya untuk tiap profile (main/sub), lengkap dengan resolusi
 *      dan codec. Ini yang dicoba lebih dulu karena akurat dan cepat: satu
 *      koneksi, bukan tebak-tebakan.
 *
 *   2. Kamus path + ffprobe — dipakai kalau ONVIF mati/ditolak. Mencoba
 *      daftar path yang lazim dipakai tiap merek, dibatasi konkurensi dan
 *      tenggat waktu supaya tidak membanjiri kamera.
 *
 * Catatan keamanan: endpoint ini membuat server menghubungi host yang
 * ditentukan pengguna, jadi aksesnya dibatasi permission canAddCamera/
 * canEditCamera — setara dengan endpoint probe-test yang sudah ada.
 */

const require = createRequire(import.meta.url);
let OnvifCam = null;
try {
  ({ Cam: OnvifCam } = require("onvif"));
} catch {
  OnvifCam = null;
}

const connector = createOnvifConnector({ Cam: OnvifCam });

/** Path RTSP yang lazim, diurutkan: spesifik-merek dulu, baru umum. */
const RTSP_PATHS_BY_BRAND = {
  Hikvision: [
    // Catatan: /Streaming/tracks/ sengaja TIDAK didaftarkan — itu endpoint
    // playback, bukan live (lihat penjelasan di core/recorders.js).
    "/Streaming/Channels/101",
    "/Streaming/Channels/102",
    "/Streaming/Channels/1",
    "/h264/ch1/main/av_stream",
    "/h264/ch1/sub/av_stream",
    "/ISAPI/Streaming/Channels/101",
  ],
  EZVIZ: [
    "/h264/ch1/main/av_stream",
    "/h264/ch1/sub/av_stream",
    "/Streaming/Channels/101",
    "/Streaming/Channels/102",
    "/h264_stream",
  ],
  // Imou adalah merek konsumer milik Dahua, jadi path-nya identik dengan Dahua.
  // Catatan lapangan: RTSP di Imou harus diaktifkan dulu lewat aplikasi Imou Life
  // (Pengaturan > Setelan Lanjutan > RTSP/ONVIF), kalau tidak port 554 tertutup.
  Imou: [
    "/cam/realmonitor?channel=1&subtype=0",
    "/cam/realmonitor?channel=1&subtype=1",
    "/cam/realmonitor?channel=1&subtype=2",
  ],
  Dahua: [
    "/cam/realmonitor?channel=1&subtype=0",
    "/cam/realmonitor?channel=1&subtype=1",
    "/cam/realmonitor?channel=1&subtype=2",
  ],
  // Bardi memakai modul Tuya/generic-Cina: path onvif1/onvif2 paling umum.
  Bardi: [
    "/onvif1",
    "/onvif2",
    "/live/ch0",
    "/live/ch1",
    "/11",
    "/12",
    "/stream1",
    "/stream2",
  ],
};

/** Dipakai untuk merek Universal / kalau path spesifik merek gagal semua. */
const RTSP_PATHS_GENERIC = [
  // ONVIF-style & merek besar
  "/Streaming/Channels/101",
  "/cam/realmonitor?channel=1&subtype=0",
  "/cam/realmonitor?channel=1&subtype=1",
  "/onvif1",
  "/onvif2",
  "/h264/ch1/main/av_stream",
  "/live/ch0",
  "/live/ch00_0",
  "/live/main",
  "/live/sub",
  "/live.sdp",
  "/live",
  // Reolink
  "/h264Preview_01_main",
  "/h264Preview_01_sub",
  // TP-Link / Tapo
  "/stream1",
  "/stream2",
  // Uniview
  "/media/video1",
  "/media/video2",
  "/unicast/c1/s0/live",
  // Axis
  "/axis-media/media.amp",
  // Foscam
  "/videoMain",
  "/videoSub",
  // Generic murah
  "/video1",
  "/video",
  "/ch01/0",
  "/av0_0",
  "/profile1",
  "/1",
  "/0",
  "/",
];

/** Path MJPEG yang lazim (dipakai saat sourceType = MJPEG). */
const MJPEG_PATHS = [
  "/mjpg/video.mjpg",
  "/video.mjpg",
  "/videostream.cgi",
  "/cgi-bin/mjpg/video.cgi",
  "/cgi-bin/mjpeg",
  "/axis-cgi/mjpg/video.cgi",
  "/snapshot.cgi",
  "/video.cgi",
  "/mjpeg",
  "/video",
];

function candidatePathsFor(brand) {
  const branded = RTSP_PATHS_BY_BRAND[brand] || [];
  // Set menjaga urutan penyisipan sekaligus membuang duplikat.
  return Array.from(new Set([...branded, ...RTSP_PATHS_GENERIC]));
}

function tcpProbe(host, port, timeoutMs = 2500) {
  return new Promise((resolve) => {
    const socket = new net.Socket();
    let done = false;
    const finish = (ok, error) => {
      if (done) return;
      done = true;
      socket.destroy();
      resolve({ ok, error });
    };
    socket.setTimeout(timeoutMs);
    socket.once("connect", () => finish(true));
    socket.once("timeout", () => finish(false, "timeout"));
    socket.once("error", (err) => finish(false, err.message));
    socket.connect(Number(port), host);
  });
}

function buildRtspUrl({ ip, rtspPort, username, password, path }) {
  const auth = username
    ? `${encodeURIComponent(username)}:${encodeURIComponent(password || "")}@`
    : "";
  return `rtsp://${auth}${ip}:${rtspPort}${path}`;
}

/** Buang userinfo dari URL supaya kredensial tidak ikut terkirim balik ke UI. */
function stripCredentials(urlString) {
  try {
    const url = new URL(urlString);
    url.username = "";
    url.password = "";
    return url.toString();
  } catch {
    return urlString;
  }
}

function summarizeStreams(info) {
  const streams = Array.isArray(info?.streams) ? info.streams : [];
  const video = streams.find((s) => s.codec_type === "video");
  const audio = streams.find((s) => s.codec_type === "audio");
  let fps = null;
  if (video?.r_frame_rate && typeof video.r_frame_rate === "string") {
    const [num, den] = video.r_frame_rate.split("/").map(Number);
    if (num > 0 && den > 0) fps = Math.round((num / den) * 10) / 10;
  }
  return {
    videoCodec: video?.codec_name || null,
    audioCodec: audio?.codec_name || null,
    width: video?.width ?? null,
    height: video?.height ?? null,
    fps,
  };
}

/*
  CATATAN TENTANG TENGGAT.

  `-timeout` pada ffprobe untuk RTSP adalah tenggat SOKET, bukan tenggat total:
  pemeriksaan yang datanya terus mengalir tidak akan dihentikan olehnya. Yang
  benar-benar menghentikan adalah SIGKILL di bawah, pada `timeoutMs + 1500`.

  Angka bawaan 4000 dulu berarti pembunuhan pada 5500 ms. Diukur pada NVR
  Hikvision 2304x1296 dengan trek AAC: pemeriksaan yang SEHAT butuh 5473 ms —
  hanya 27 ms di bawah ambang pembunuhan. Akibatnya perangkat yang sepenuhnya
  baik kadang dinyatakan gagal, lalu diturunkan diam-diam ke jalur snapshot
  yang kualitasnya jauh di bawah RTSP.

  Pemanggil dari pemindai kini memakai 9000 ms; angka bawaan di sini dibiarkan
  untuk pemanggil lain yang memang hanya butuh pemeriksaan cepat.
*/
function ffprobeUrl(url, { transport = "tcp", timeoutMs = 4000 } = {}) {
  return new Promise((resolve) => {
    const args = [
      "-v", "error",
      ...(transport === "auto" ? [] : ["-rtsp_transport", transport]),
      "-timeout", String(timeoutMs * 1000),
      "-show_entries", "stream=codec_type,codec_name,width,height,r_frame_rate",
      "-of", "json",
      url,
    ];
    const child = spawn(config.ffprobeBin, args, { stdio: ["ignore", "pipe", "pipe"] });
    let out = "";
    let err = "";
    // Tenggat keras: sebagian kamera menggantung koneksi tanpa pernah menutup.
    const timer = setTimeout(() => child.kill("SIGKILL"), timeoutMs + 1500);
    child.stdout.on("data", (c) => { out += c.toString(); });
    child.stderr.on("data", (c) => { err += c.toString(); });
    child.on("close", (code) => {
      clearTimeout(timer);
      if (code !== 0) {
        resolve({ ok: false, error: (err.trim() || `ffprobe exit ${code}`).split("\n")[0].slice(0, 300) });
        return;
      }
      let info = null;
      try { info = JSON.parse(out); } catch { /* keluaran tidak utuh */ }
      // ffprobe bisa keluar 0 tanpa menemukan stream video sama sekali.
      const summary = summarizeStreams(info);
      if (!summary.videoCodec) {
        resolve({ ok: false, error: "tidak ada stream video" });
        return;
      }

      /*
        Codec terbaca tapi dimensinya 0x0 berarti parameter set (VPS/SPS/PPS)
        tidak pernah berhasil diurai. Gejala ini khas codec proprietary seperti
        H.265+ / H.264+ (Hikvision "Smart Codec") dan turunannya di merek lain:
        DVR mengumumkan "H265" di SDP, tetapi bitstream-nya bukan HEVC standar,
        sehingga ffmpeg maupun browser tidak bisa mendekodenya.

        Ini WAJIB dianggap gagal. Kalau diloloskan, kamera tampak "berhasil
        terdeteksi" lalu menghasilkan layar hitam tanpa penjelasan — persis
        kegagalan yang paling sulit dilacak pengguna.
      */
      if (!summary.width || !summary.height) {
        resolve({
          ok: false,
          error: `codec ${summary.videoCodec} terbaca tapi dimensi 0x0 — kemungkinan varian proprietary (H.265+/H.264+ Smart Codec). Ubah encoding perangkat ke H.264 atau H.265 standar.`,
          unsupportedVariant: true,
          videoCodec: summary.videoCodec,
        });
        return;
      }

      resolve({ ok: true, ...summary });
    });
    child.on("error", (error) => {
      clearTimeout(timer);
      resolve({ ok: false, error: error.message });
    });
  });
}

function httpProbe(urlString, timeoutMs = 3000) {
  return new Promise((resolve) => {
    let url;
    try { url = new URL(urlString); } catch { resolve({ ok: false, error: "url tidak valid" }); return; }
    const client = url.protocol === "https:" ? https : http;
    const req = client.request(url, { method: "GET", timeout: timeoutMs }, (res) => {
      const type = String(res.headers["content-type"] || "");
      // MJPEG selalu multipart; 200 dengan tipe lain berarti bukan stream.
      const ok = res.statusCode === 200 && /multipart|mjpeg|image\//i.test(type);
      res.destroy();
      resolve({ ok, statusCode: res.statusCode, contentType: type || null });
    });
    req.once("timeout", () => { req.destroy(); resolve({ ok: false, error: "timeout" }); });
    req.once("error", (err) => resolve({ ok: false, error: err.message }));
    req.end();
  });
}

function callbackCall(target, method, ...args) {
  return new Promise((resolve, reject) => {
    if (typeof target?.[method] !== "function") {
      reject(new Error(`ONVIF method ${method} tidak tersedia`));
      return;
    }
    target[method](...args, (error, result) => {
      if (error) reject(error);
      else resolve(result);
    });
  });
}

function profileTokenOf(profile) {
  return profile?.$?.token || profile?.token || profile?.profileToken || null;
}

/** Strategi 1: tanyakan langsung ke kamera lewat ONVIF. */
async function discoverViaOnvif({ ip, onvifPort, username, password, rtspPort }) {
  if (!OnvifCam) throw new Error("Dependency ONVIF belum terinstall di server");

  const { cam } = await connector.connect({ ip, onvifPort, username, password });
  const profiles = Array.isArray(cam.profiles) ? cam.profiles : [];
  if (profiles.length === 0) throw new Error("ONVIF terhubung tapi tidak melaporkan profile apa pun");

  const found = [];
  for (const profile of profiles) {
    const token = profileTokenOf(profile);
    if (!token) continue;
    let uri;
    try {
      // eslint-disable-next-line no-await-in-loop
      const result = await callbackCall(cam, "getStreamUri", {
        protocol: "RTSP",
        profileToken: token,
      });
      uri = result?.uri || result?.Uri || result?.mediaUri?.uri;
    } catch {
      continue; // profile ini tidak bisa ditanya, lanjut ke berikutnya
    }
    if (!uri) continue;

    let parsed;
    try { parsed = new URL(uri); } catch { continue; }

    const videoCfg = profile?.videoEncoderConfiguration || {};
    const resolution = videoCfg.resolution || {};

    found.push({
      path: `${parsed.pathname}${parsed.search || ""}`,
      // Port yang dilaporkan kamera lebih dipercaya daripada tebakan pengguna.
      rtspPort: Number(parsed.port) || Number(rtspPort) || 554,
      source: "onvif",
      profileName: String(profile?.name || profile?.$?.name || token),
      videoCodec: videoCfg.encoding ? String(videoCfg.encoding).toLowerCase() : null,
      audioCodec: null,
      width: Number(resolution.width) || null,
      height: Number(resolution.height) || null,
      fps: Number(videoCfg?.rateControl?.frameRateLimit) || null,
    });
  }

  if (found.length === 0) throw new Error("ONVIF tidak mengembalikan URI stream yang bisa dipakai");

  // Resolusi terbesar = main stream, taruh paling atas.
  found.sort((a, b) => (b.width || 0) * (b.height || 0) - (a.width || 0) * (a.height || 0));
  return found;
}

/**
 * Strategi 2: coba daftar path yang lazim.
 * Dibatasi konkurensi + tenggat total supaya kamera tidak dibanjiri dan
 * permintaan tidak menggantung lama.
 */
async function discoverViaProbe({
  ip, rtspPort, username, password, brand, transport,
  maxResults = 3,
  budgetMs = 40_000,
  concurrency = 4,
  // Setelah path pertama ketemu, berhenti memindai dalam waktu singkat.
  // Tanpa ini, satu path yang sudah berhasil tetap harus menunggu sisa daftar
  // habis (~30 x timeout) hanya untuk mengejar kemungkinan sub-stream.
  // Jeda pendek ini cukup untuk menangkap sub-stream yang biasanya bersebelahan
  // di daftar, tanpa membuat pengguna menunggu lama.
  graceAfterFirstHitMs = 6_000,
}) {
  const paths = candidatePathsFor(brand);
  const deadline = Date.now() + budgetMs;
  const found = [];
  let tried = 0;
  let index = 0;
  let firstHitAt = 0;
  let authDitolak = false;

  const shouldStop = () => {
    if (authDitolak) return true;
    if (found.length >= maxResults) return true;
    if (Date.now() > deadline) return true;
    if (firstHitAt && Date.now() - firstHitAt > graceAfterFirstHitMs) return true;
    return false;
  };

  /** Coba satu path berikutnya; false bila tidak ada lagi yang perlu dicoba. */
  async function cobaBerikut() {
    if (shouldStop()) return false;
    const i = index;
    index += 1;
    if (i >= paths.length) return false;

    const path = paths[i];
    tried += 1;
    const result = await ffprobeUrl(
      buildRtspUrl({ ip, rtspPort, username, password, path }),
      { transport, timeoutMs: 4000 },
    );
    if (!result.ok && rtspDitolak(result.error)) authDitolak = true;
    if (result.ok) {
      if (!firstHitAt) firstHitAt = Date.now();
      found.push({
        path,
        rtspPort: Number(rtspPort),
        source: "probe",
        profileName: null,
        videoCodec: result.videoCodec,
        audioCodec: result.audioCodec,
        width: result.width,
        height: result.height,
        fps: result.fps,
      });
    }
    return true;
  }

  async function worker() {
    // eslint-disable-next-line no-await-in-loop
    while (await cobaBerikut());
  }

  /*
    Path pertama dicoba SENDIRIAN: bila sandinya salah, perangkat hanya
    mencatat satu login gagal, bukan empat yang terlanjur terbang bersamaan.
  */
  await cobaBerikut();
  await Promise.all(Array.from({ length: Math.min(concurrency, paths.length) }, worker));
  found.sort((a, b) => (b.width || 0) * (b.height || 0) - (a.width || 0) * (a.height || 0));
  return { found, tried, total: paths.length, authDitolak };
}

/**
 * Apakah galat ffprobe/ffmpeg berarti perangkat MENOLAK kredensial?
 *
 * Hikvision (dan banyak merek lain) mengunci IP pemanggil setelah beberapa
 * login gagal. Pemindai yang terus mencoba path atau kanal lain dengan sandi
 * yang sama hanya menambah hitungan itu: satu salah ketik sandi di wizard
 * dulu berarti 30-an login gagal (kamus path) atau belasan (pola URL +
 * cadangan snapshot), cukup untuk mengunci perekam.
 */
export function rtspDitolak(error) {
  return /\b401\b|unauthorized|authorization failed/i.test(String(error || ""));
}

/** Penemuan path MJPEG lewat HTTP. */
async function discoverMjpeg({ ip, httpPort, username, password, budgetMs = 25_000 }) {
  const deadline = Date.now() + budgetMs;
  const auth = username ? `${encodeURIComponent(username)}:${encodeURIComponent(password || "")}@` : "";
  const found = [];
  let tried = 0;

  for (const path of MJPEG_PATHS) {
    if (found.length >= 2 || Date.now() > deadline) break;
    tried += 1;
    // eslint-disable-next-line no-await-in-loop
    const result = await httpProbe(`http://${auth}${ip}:${httpPort}${path}`);
    if (result.ok) {
      found.push({
        path,
        httpPort: Number(httpPort),
        source: "probe",
        profileName: null,
        contentType: result.contentType,
        videoCodec: "mjpeg",
        audioCodec: null,
        width: null,
        height: null,
        fps: null,
      });
    }
  }
  return { found, tried, total: MJPEG_PATHS.length };
}

/** Berapa banyak deteksi boleh berjalan bersamaan di seluruh server. */
const MAX_CONCURRENT_SCANS = 3;
let activeScans = 0;

/**
 * Pindai kanal perekam (DVR / XVR / NVR).
 *
 * Dua tahap, supaya tidak meledak menjadi (template x kanal) percobaan:
 *
 *   Tahap 1 — Cari keluarga URL: coba tiap template HANYA pada kanal 1.
 *             Begitu satu berhasil, pola perekam ini sudah ketahuan.
 *   Tahap 2 — Pindai kanal: pakai template pemenang untuk kanal 2..N,
 *             dijalankan paralel.
 *
 * Contoh: 8 template x 16 kanal = 128 percobaan kalau brute force,
 * menjadi 8 + 15 = 23 percobaan dengan cara ini.
 */
/**
 * Periksa satu kanal sampai FRAME BENAR-BENAR TERDEKODE.
 *
 * Dua tahap, dan urutannya disengaja:
 *   1. ffprobe — murah, cepat menyingkirkan path yang memang salah.
 *   2. dekode satu frame — mahal, hanya dijalankan untuk kandidat yang lolos.
 *
 * Tanpa tahap kedua, kanal bisa dinyatakan "berhasil" hanya karena SDP-nya
 * terbaca, lalu menghasilkan layar hitam. Frame hasil tahap kedua sekaligus
 * dipakai sebagai pratinjau di dialog — satu kali dekode, dua kegunaan.
 */
async function periksaKanal(url, { transport, probeTimeoutMs = 9000, decodeTimeoutMs = 12000 }) {
  const probe = await ffprobeUrl(url, { transport, timeoutMs: probeTimeoutMs });
  if (!probe.ok) {
    return { ok: false, decoded: false, error: probe.error, preview: null };
  }

  const decode = await decodeProbe(url, { transport, timeoutMs: decodeTimeoutMs });
  if (!decode.ok) {
    /*
      Inilah kasus yang dulu lolos diam-diam: parameter stream terbaca, tetapi
      tidak satu frame pun bisa dirakit. Ditandai TIDAK ok, dengan keterangan
      yang menjelaskan bedanya — supaya tidak terbaca sebagai "kamera mati".
    */
    return {
      ok: false,
      decoded: false,
      videoCodec: probe.videoCodec,
      width: probe.width,
      height: probe.height,
      fps: probe.fps,
      error: decode.error || "Stream terbaca tetapi frame tidak bisa didekode",
      preview: null,
    };
  }

  return {
    ok: true,
    decoded: true,
    videoCodec: probe.videoCodec,
    audioCodec: probe.audioCodec,
    width: probe.width,
    height: probe.height,
    fps: probe.fps,
    error: null,
    preview: "data:image/jpeg;base64," + decode.jpeg.toString("base64"),
  };
}

const PESAN_SANDI = "Perangkat menolak username/password (RTSP 401). Pemindaian dihentikan supaya akun perangkat tidak terkunci; periksa kredensial lalu coba lagi.";

async function scanRecorderChannels({
  ip, rtspPort, username, password, brand, transport,
  channelCount,
  concurrency = 4,
  budgetMs = 90_000,
}) {
  const deadline = Date.now() + budgetMs;
  const templates = templatesForBrand(brand);
  let tried = 0;

  // --- Tahap 1: tentukan keluarga URL lewat kanal 1 ---
  let winner = null;
  let firstChannel = null;

  for (const template of templates) {
    if (Date.now() > deadline) break;
    const path = renderChannelPath(template.main, 1);
    tried += 1;
    // eslint-disable-next-line no-await-in-loop
    const result = await periksaKanal(
      buildRtspUrl({ ip, rtspPort, username, password, path }),
      { transport },
    );
    if (!result.ok && rtspDitolak(result.error)) {
      // Sandi salah berlaku untuk SEMUA pola; mencoba pola lain hanya menambah login gagal.
      return { ok: false, template: null, channels: [], tried, authDitolak: true, reason: PESAN_SANDI };
    }
    if (result.ok) {
      winner = template;
      firstChannel = {
        channel: 1,
        path,
        subPath: renderChannelPath(template.sub, 1),
        ok: true,
        decoded: true,
        videoCodec: result.videoCodec,
        audioCodec: result.audioCodec,
        width: result.width,
        height: result.height,
        fps: result.fps,
        preview: result.preview,
      };
      break;
    }
  }

  if (!winner) {
    return {
      ok: false,
      template: null,
      channels: [],
      tried,
      reason: "Tidak ada pola URL kanal yang cocok di kanal 1",
    };
  }

  // --- Tahap 2: pindai kanal sisanya dengan template pemenang ---
  const channels = [firstChannel];
  const queue = [];
  for (let ch = 2; ch <= channelCount; ch += 1) queue.push(ch);

  let qIndex = 0;
  async function worker() {
    for (;;) {
      if (Date.now() > deadline) return;
      const i = qIndex;
      qIndex += 1;
      if (i >= queue.length) return;

      const channel = queue[i];
      const path = renderChannelPath(winner.main, channel);
      tried += 1;
      // eslint-disable-next-line no-await-in-loop
      const result = await periksaKanal(
        buildRtspUrl({ ip, rtspPort, username, password, path }),
        { transport },
      );
      channels.push({
        channel,
        path,
        subPath: renderChannelPath(winner.sub, channel),
        ok: result.ok,
        decoded: result.decoded,
        videoCodec: result.videoCodec ?? null,
        audioCodec: result.audioCodec ?? null,
        width: result.width ?? null,
        height: result.height ?? null,
        fps: result.fps ?? null,
        error: result.error,
        preview: result.preview,
      });
    }
  }

  await Promise.all(Array.from({ length: Math.min(concurrency, queue.length || 1) }, worker));
  channels.sort((a, b) => a.channel - b.channel);

  return {
    ok: true,
    template: { id: winner.id, label: winner.label, main: winner.main, sub: winner.sub },
    channels,
    tried,
  };
}

/**
 * Coba enumerasi kanal lewat ONVIF. NVR yang patuh ONVIF melaporkan satu
 * profile per kanal, lengkap dengan resolusi — jauh lebih akurat daripada
 * menebak pola URL. Banyak DVR/XVR analog TIDAK mendukung ini, karena itu
 * hasilnya selalu divalidasi ulang dan ada jalur cadangan.
 */
async function scanChannelsViaOnvif({ ip, onvifPort, username, password, rtspPort }) {
  const candidates = await discoverViaOnvif({ ip, onvifPort, username, password, rtspPort });
  return candidates.map((c, index) => ({
    channel: index + 1,
    path: c.path,
    subPath: null,
    ok: true,
    videoCodec: c.videoCodec,
    audioCodec: c.audioCodec,
    width: c.width,
    height: c.height,
    fps: c.fps,
    profileName: c.profileName,
    rtspPort: c.rtspPort,
  }));
}

/**
 * Pindai kanal lewat snapshot ISAPI.
 *
 * Jalur cadangan untuk perekam yang RTSP-nya menjawab tetapi mengirim bitstream
 * yang tidak bisa didekode — lihat catatan pada core/snapshotFallback.js.
 * Kanal dicoba berurutan dengan jeda pendek: DVR analog mudah kewalahan bila
 * diminta enam belas gambar sekaligus, dan yang dicari di sini hanya "kanal
 * mana yang ada gambarnya", bukan kecepatan.
 */
async function scanChannelsViaSnapshot({ ip, httpPort, username, password, channelCount, budgetMs = 60_000 }) {
  const device = { ip, httpPort, username, password };
  const deadline = Date.now() + budgetMs;
  const channels = [];

  for (let channel = 1; channel <= channelCount; channel += 1) {
    if (Date.now() > deadline) break;
    try {
      // eslint-disable-next-line no-await-in-loop
      const jpeg = await fetchSnapshot(device, channel, { timeoutMs: 6000 });
      const sah = isJpeg(jpeg);
      channels.push({
        channel,
        path: null,
        subPath: null,
        ok: sah,
        /*
          Untuk jalur snapshot, JPEG yang sah SUDAH merupakan bukti dekode:
          gambarnya utuh dan bisa ditampilkan apa adanya. Tidak perlu tahap
          dekode terpisah seperti pada RTSP.
        */
        decoded: sah,
        bytes: jpeg?.length || 0,
        sourceType: "SNAPSHOT",
        videoCodec: "mjpeg",
        audioCodec: null,
        width: null,
        height: null,
        fps: null,
        preview: sah ? "data:image/jpeg;base64," + jpeg.toString("base64") : null,
      });
    } catch (error) {
      channels.push({
        channel,
        path: null,
        subPath: null,
        ok: false,
        decoded: false,
        bytes: 0,
        sourceType: "SNAPSHOT",
        preview: null,
        error: redactError(error).split(String.fromCharCode(10))[0].slice(0, 160),
      });
      // Kredensial ditolak: kanal berikutnya pasti ditolak juga. Lihat rtspDitolak.
      if (galatAutentikasi(error)) break;
    }
  }

  return markLikelyEmpty(channels);
}

/**
 * Apakah ada server RTSP yang menjawab di port ini? Uji paling murah yang
 * meyakinkan: kirim DESCRIBE tanpa kredensial — server RTSP Hikvision
 * menjawab "RTSP/1.0 401" (atau 200 bila tanpa autentikasi). Port yang
 * tertutup atau dihuni layanan lain tidak menghasilkan jawaban itu.
 */
function rtspMenjawab(ip, port, timeoutMs = 2500) {
  return new Promise((resolve) => {
    const socket = new net.Socket();
    let selesai = false;
    const akhiri = (hasil) => {
      if (selesai) return;
      selesai = true;
      socket.destroy();
      resolve(hasil);
    };
    socket.setTimeout(timeoutMs);
    socket.once("connect", () => {
      socket.write(`DESCRIBE rtsp://${ip}:${port}/Streaming/Channels/101 RTSP/1.0\r\nCSeq: 2\r\nAccept: application/sdp\r\n\r\n`);
    });
    socket.once("data", (chunk) => akhiri(chunk.toString("latin1").startsWith("RTSP/1.0")));
    socket.once("timeout", () => akhiri(false));
    socket.once("error", () => akhiri(false));
    socket.connect(Number(port), ip);
  });
}

/**
 * Deteksi kanal perekam Hikvision lewat protokol perangkatnya sendiri.
 *
 * Dipicu tombol khusus di wizard ("Deteksi Hikvision — Port 8000") untuk
 * perekam yang tidak bisa ditemukan jalur umum: ONVIF mati dan port RTSP
 * bukan 554. Lapangan 5 Nov 2026: NVR 192.168.47.140 — ONVIF 404, RTSP
 * ternyata di 5540; pindai umum selalu berhenti di "port 554 tertutup".
 *
 * Tahapannya meniru cara aplikasi Hikvision menemukan perangkat:
 *   1. Gerbang SDK — layanan SDK (port 8000) harus terjangkau; inilah bukti
 *      perangkatnya Hikvision dan layanannya aktif.
 *   2. Identitas + autentikasi ISAPI — model/serial/firmware sekaligus bukti
 *      kredensial benar (401 di sini = sandi salah, berhenti dengan jelas).
 *   3. Cari port RTSP aktif — perekam boleh memasang RTSP di port tak lazim;
 *      kandidat diuji dengan DESCRIBE murah, bukan ffprobe.
 *   4. Enumerasi kanal dari perangkat sendiri (InputProxy untuk NVR,
 *      Streaming channels sebagai cadangan, rentang 1..N sebagai terakhir).
 *   5. Verifikasi tiap kanal seperti jalur lain: ffprobe + dekode 1 frame.
 */
async function detectHikvisionChannels({
  ip, httpPort, sdkPort, rtspPort, username, password, channelCount, transport,
}) {
  const errors = {};
  let tried = 0;
  const device = { ip, httpPort, username, password };
  const ringkas = (e) => redactError(e).split("\n")[0].slice(0, 300);

  // --- Tahap 1: gerbang SDK port 8000 ---
  const sdk = await tcpProbe(ip, sdkPort);
  if (!sdk.ok) {
    return {
      ok: false,
      method: "hikvision",
      device: null,
      rtspPortDetected: null,
      template: null,
      channels: [],
      tried,
      errors: {
        hikvision: `Layanan SDK Hikvision (port ${sdkPort}) tidak terjangkau di ${ip} (${sdk.error || "koneksi gagal"}). Deteksi ini memerlukan layanan SDK aktif — periksa menu Network > Advanced pada web perekam.`,
      },
    };
  }

  // --- Tahap 2: identitas + autentikasi ISAPI ---
  let deviceInfo = null;
  try {
    deviceInfo = await getDeviceInfo(device);
  } catch (error) {
    if (error?.status === 401) {
      return {
        ok: false,
        method: "hikvision",
        device: null,
        rtspPortDetected: null,
        template: null,
        channels: [],
        tried,
        errors: {
          hikvision: `Port ${sdkPort} terbuka dan perangkat menjawab sebagai Hikvision, tetapi ISAPI menolak kredensial (HTTP 401). Periksa username/password perekam.`,
        },
      };
    }
    errors.device = ringkas(error);
  }

  // --- Tahap 3: cari port RTSP yang benar-benar menjawab ---
  const kandidatPort = [...new Set([rtspPort, 554, 5540, 8554].filter((p) => Number.isInteger(p) && p > 0))];
  let rtspPortDetected = null;
  for (const port of kandidatPort) {
    tried += 1;
    // eslint-disable-next-line no-await-in-loop
    if (await rtspMenjawab(ip, port)) { rtspPortDetected = port; break; }
  }
  if (!rtspPortDetected) {
    errors.rtsp = `Tidak ada server RTSP yang menjawab di ${ip} (port dicoba: ${kandidatPort.join(", ")}). Aktifkan RTSP pada perekam.`;
  }

  // --- Tahap 4: enumerasi kanal dari perangkat ---
  /*
    Daftar Streaming channels adalah SUMBER KEBENARAN penomoran: di situlah
    path RTSP /Streaming/Channels/{ch}01 hidup. InputProxy hanya menyumbang
    nama + status online dengan nomor yang sama. Kasus lapangan
    DS-7608NI-K1(B): InputProxy memuat entri hantu id 0 (offline, tanpa
    nama, tanpa padanan stream) — memakainya sebagai kanal menghasilkan
    path /Streaming/Channels/001 yang ditolak perangkat (HTTP 400).
  */
  let daftar = [];
  let proxy = [];
  try {
    proxy = await listInputProxyChannels(device);
  } catch (error) {
    errors.inputProxy = ringkas(error);
  }
  try {
    const streaming = await listStreamingChannels(device);
    if (streaming.length > 0) {
      daftar = streaming.map((s) => {
        const p = proxy.find((c) => c.channel === s.channel);
        return { channel: s.channel, name: p?.name ?? null, online: p?.online ?? null };
      });
    }
  } catch (error) {
    errors.streaming = ringkas(error);
  }
  if (daftar.length === 0 && proxy.length > 0) {
    // Tanpa daftar stream, pakai InputProxy — buang id 0, kanal hantu yang
    // tidak pernah punya padanan /Streaming/Channels/ pada Hikvision.
    daftar = proxy
      .filter((c) => c.channel >= 1)
      .map((c) => ({ channel: c.channel, name: c.name, online: c.online }));
  }
  if (daftar.length === 0) {
    for (let ch = 1; ch <= channelCount; ch += 1) daftar.push({ channel: ch, name: null, online: null });
  }
  daftar.sort((a, b) => a.channel - b.channel);
  // Jejak diagnosis: sumber enumerasi + identitas menentukan arti kegagalan
  // verifikasi di tahap berikutnya (audit hanya menyimpan hitungan).
  console.log(
    `[Deteksi Hikvision] ${ip} model=${deviceInfo?.model || "?"} rtspPort=${rtspPortDetected || "-"} `
    + `proxy=[${proxy.map((c) => c.channel).join(",")}] `
    + `kanal=[${daftar.map((d) => d.channel).join(",")}]`,
  );

  // --- Tahap 5: verifikasi tiap kanal (ffprobe + dekode frame) ---
  const tpl = CHANNEL_TEMPLATES.find((t) => t.id === "hikvision");
  const channels = [];
  if (rtspPortDetected) {
    const deadline = Date.now() + 150_000;
    let idx = 0;
    async function worker() {
      for (;;) {
        if (Date.now() > deadline) return;
        const i = idx;
        idx += 1;
        if (i >= daftar.length) return;
        const d = daftar[i];
        const path = renderChannelPath(tpl.main, d.channel);
        tried += 1;
        // eslint-disable-next-line no-await-in-loop
        const result = await periksaKanal(
          buildRtspUrl({ ip, rtspPort: rtspPortDetected, username, password, path }),
          { transport },
        );
        console.log(
          `[Deteksi Hikvision] ${ip} CH${d.channel} ok=${result.ok} `
          + `codec=${result.videoCodec || "-"} ${result.width || "?"}x${result.height || "?"} `
          + `error=${result.error ? String(result.error).slice(0, 200) : "-"}`,
        );
        channels.push({
          channel: d.channel,
          path,
          subPath: renderChannelPath(tpl.sub, d.channel),
          rtspPort: rtspPortDetected,
          ok: result.ok,
          decoded: result.decoded,
          videoCodec: result.videoCodec ?? null,
          audioCodec: result.audioCodec ?? null,
          width: result.width ?? null,
          height: result.height ?? null,
          fps: result.fps ?? null,
          profileName: d.name,
          error: result.error,
          preview: result.preview,
        });
      }
    }
    await Promise.all(Array.from({ length: Math.min(4, daftar.length || 1) }, worker));
  } else {
    for (const d of daftar) {
      channels.push({
        channel: d.channel,
        path: renderChannelPath(tpl.main, d.channel),
        subPath: renderChannelPath(tpl.sub, d.channel),
        rtspPort: null,
        ok: false,
        decoded: false,
        videoCodec: null,
        audioCodec: null,
        width: null,
        height: null,
        fps: null,
        profileName: d.name,
        error: "Port RTSP tidak ditemukan — kanal belum bisa diverifikasi",
        preview: null,
      });
    }
  }
  channels.sort((a, b) => a.channel - b.channel);

  /*
    RTSP tidak memberi satu kanal pun yang terdekode, padahal ISAPI sudah
    menerima kredensial (tahap 2). Sebagian DVR Hikvision mengirim RTSP rusak
    sementara snapshot-nya sempurna; pindai biasa sudah punya jalan keluar
    ini, tombol Hikvision dulu tidak, sehingga perangkat semacam PATUHA
    ditolak oleh tombol yang justru dibuat untuk Hikvision.
  */
  if (!channels.some((c) => c.ok) && deviceInfo) {
    try {
      const snapshot = await scanChannelsViaSnapshot({
        ip, httpPort, username, password, channelCount: Math.max(channelCount, daftar.length),
      });
      if (snapshot.some((c) => c.ok)) {
        const nama = new Map(daftar.map((d) => [d.channel, d.name]));
        return {
          ok: true,
          method: "snapshot",
          device: deviceInfo,
          rtspPortDetected,
          template: null,
          channels: snapshot.map((c) => ({ ...c, profileName: nama.get(c.channel) ?? null })),
          tried: tried + snapshot.length,
          errors: { ...errors, rtsp: errors.rtsp || "RTSP tidak menghasilkan gambar yang bisa didekode; memakai snapshot ISAPI" },
        };
      }
    } catch (error) {
      errors.snapshot = ringkas(error);
    }
  }

  return {
    ok: channels.some((c) => c.ok),
    method: "hikvision",
    device: deviceInfo,
    rtspPortDetected,
    template: { id: tpl.id, label: tpl.label, main: tpl.main, sub: tpl.sub },
    channels,
    tried,
    errors,
  };
}

export async function detectRecorderChannels(payload = {}) {
  const ip = String(payload.ip || "").trim();
  if (!ip) {
    const error = new Error("IP perekam wajib diisi");
    error.status = 400;
    throw error;
  }

  const clampPort = (value, fallback) => {
    const n = Number(value);
    return Number.isInteger(n) && n >= 1 && n <= 65535 ? n : fallback;
  };
  const rtspPort = clampPort(payload.rtspPort, 554);
  const onvifPort = clampPort(payload.onvifPort, 80);
  // Port HTTP dipakai jalur cadangan snapshot ISAPI bila RTSP gagal.
  const httpPort = clampPort(payload.httpPort, 80);
  // Port layanan SDK Hikvision, gerbang deteksi metode "hikvision".
  const sdkPort = clampPort(payload.sdkPort, 8000);
  const username = String(payload.username || "");
  const password = String(payload.password || "");
  const brand = String(payload.brand || "Universal");
  const deviceType = DEVICE_TYPES.includes(payload.deviceType) ? payload.deviceType : "DVR";
  const transport = ["tcp", "udp", "auto"].includes(payload.rtspTransport) ? payload.rtspTransport : "tcp";

  const channelCount = Math.max(1, Math.min(64, Number(payload.channelCount) || DEFAULT_CHANNEL_COUNT[deviceType] || 8));

  if (activeScans >= MAX_CONCURRENT_SCANS) {
    const error = new Error("Terlalu banyak pemindaian berjalan bersamaan. Coba lagi sebentar lagi.");
    error.status = 429;
    throw error;
  }

  activeScans += 1;
  const startedAt = Date.now();
  const errors = {};

  try {
    /*
      Metode Hikvision (tombol khusus di wizard): sengaja mendahului probe
      RTSP di bawah, karena justru perekam yang port RTSP-nya tidak lazim
      atau tertutup di 554 yang membutuhkannya — probe itu akan membunuh
      pemindaian sebelum tahap pencarian port RTSP sempat berjalan.
    */
    if (payload.method === "hikvision") {
      const hasil = await detectHikvisionChannels({
        ip, httpPort, sdkPort, rtspPort, username, password, channelCount, transport,
      });
      return { ...hasil, deviceType, durationMs: Date.now() - startedAt };
    }

    const reachable = await tcpProbe(ip, rtspPort);
    if (!reachable.ok) {
      return {
        ok: false,
        method: "none",
        deviceType,
        template: null,
        channels: [],
        tried: 0,
        errors: { tcp: `Port RTSP ${rtspPort} di ${ip} tidak bisa dihubungi (${reachable.error || "gagal"})` },
        durationMs: Date.now() - startedAt,
      };
    }

    // NVR umumnya patuh ONVIF; DVR/XVR analog jarang. Tetap dicoba dulu untuk
    // NVR karena hasilnya paling akurat.
    if (deviceType === "NVR" && payload.useOnvif !== false) {
      try {
        const channels = await scanChannelsViaOnvif({ ip, onvifPort, username, password, rtspPort });
        if (channels.length > 0) {
          return {
            ok: true,
            method: "onvif",
            deviceType,
            template: null,
            channels,
            tried: channels.length,
            errors,
            durationMs: Date.now() - startedAt,
          };
        }
      } catch (error) {
        errors.onvif = redactError(error).split("\n")[0].slice(0, 300);
      }
    }

    const result = await scanRecorderChannels({
      ip, rtspPort, username, password, brand, transport, channelCount,
    });

    if (!result.ok) {
      /*
        RTSP gagal — tapi itu belum tentu berarti perekamnya tidak bisa dipakai.
        Sebagian DVR Hikvision menjawab RTSP dengan bitstream rusak sementara
        snapshot ISAPI-nya sempurna. Menyerah di sini dulu membuat perekam yang
        sehat ditolak dengan pesan yang menyesatkan.
      */
      if (!result.authDitolak && shouldTrySnapshot({ rtspOk: false, httpPort })) {
        try {
          const snapshotChannels = await scanChannelsViaSnapshot({
            ip, httpPort, username, password, channelCount,
          });
          const berhasil = snapshotChannels.filter((c) => c.ok);
          if (berhasil.length > 0) {
            return {
              ok: true,
              method: "snapshot",
              deviceType,
              template: null,
              channels: snapshotChannels,
              tried: result.tried + snapshotChannels.length,
              errors: { ...errors, probe: result.reason },
              durationMs: Date.now() - startedAt,
            };
          }
        } catch (error) {
          errors.snapshot = redactError(error).split(String.fromCharCode(10))[0].slice(0, 300);
        }
      }

      return {
        ok: false,
        method: "none",
        deviceType,
        template: null,
        channels: [],
        tried: result.tried,
        errors: { ...errors, probe: result.reason },
        durationMs: Date.now() - startedAt,
      };
    }

    return {
      ok: true,
      method: "probe",
      deviceType,
      template: result.template,
      channels: result.channels,
      tried: result.tried,
      errors,
      durationMs: Date.now() - startedAt,
    };
  } finally {
    activeScans -= 1;
  }
}


export async function detectStreamPath(payload = {}) {
  const ip = String(payload.ip || "").trim();
  if (!ip) {
    const error = new Error("IP kamera wajib diisi");
    error.status = 400;
    throw error;
  }

  /*
    SNAPSHOT dulu tidak ada di daftar ini, jadi diperlakukan sebagai
    RTSP+ONVIF: deteksi gagal bila port 554 tertutup, dan bila berhasil
    mengisikan path RTSP ke kamera yang sumbernya snapshot ISAPI.
  */
  const sourceType = ["RTSP", "RTSP+ONVIF", "MJPEG", "HLS", "SNAPSHOT"].includes(payload.sourceType)
    ? payload.sourceType
    : "RTSP+ONVIF";

  if (sourceType === "HLS") {
    const error = new Error("Deteksi otomatis belum mendukung sumber HLS. Isi path manual.");
    error.status = 400;
    throw error;
  }

  const clampPort = (value, fallback) => {
    const n = Number(value);
    return Number.isInteger(n) && n >= 1 && n <= 65535 ? n : fallback;
  };
  const rtspPort = clampPort(payload.rtspPort, 554);
  const onvifPort = clampPort(payload.onvifPort, 80);
  const httpPort = clampPort(payload.httpPort, 80);
  const username = String(payload.username || "");
  const password = String(payload.password || "");
  const brand = String(payload.brand || "Universal");
  const transport = ["tcp", "udp", "auto"].includes(payload.rtspTransport) ? payload.rtspTransport : "tcp";

  if (activeScans >= MAX_CONCURRENT_SCANS) {
    const error = new Error("Terlalu banyak deteksi berjalan bersamaan. Coba lagi sebentar lagi.");
    error.status = 429;
    throw error;
  }

  activeScans += 1;
  const startedAt = Date.now();
  const errors = {};

  try {
    if (sourceType === "SNAPSHOT") {
      const channel = resolveSnapshotChannel({ channel: payload.channel, sourcePath: payload.sourcePath });
      const uji = await ujiSnapshot({ ip, httpPort, username, password, channel }, { bersama: false });
      return {
        ok: uji.ok,
        method: uji.ok ? "probe" : "none",
        candidates: uji.ok
          ? [{ path: `/ISAPI/Streaming/channels/${channel}01/picture`, httpPort, source: "probe", videoCodec: "mjpeg", contentType: "image/jpeg" }]
          : [],
        tried: 1,
        errors: uji.ok ? errors : { tcp: `Snapshot ISAPI kanal ${channel} di ${ip}:${httpPort} gagal: ${uji.error}` },
        durationMs: Date.now() - startedAt,
      };
    }

    if (sourceType === "MJPEG") {
      const reachable = await tcpProbe(ip, httpPort);
      if (!reachable.ok) {
        return {
          ok: false,
          method: "none",
          candidates: [],
          errors: { tcp: `Port ${httpPort} di ${ip} tidak bisa dihubungi (${reachable.error || "gagal"})` },
          tried: 0,
          durationMs: Date.now() - startedAt,
        };
      }
      const { found, tried, total } = await discoverMjpeg({ ip, httpPort, username, password });
      return {
        ok: found.length > 0,
        method: found.length > 0 ? "probe" : "none",
        candidates: found,
        tried,
        total,
        errors,
        durationMs: Date.now() - startedAt,
      };
    }

    // --- Keluarga RTSP ---
    // Cek port dulu supaya gagal cepat kalau memang tidak nyambung, daripada
    // menunggu puluhan ffprobe timeout satu per satu.
    const reachable = await tcpProbe(ip, rtspPort);
    if (!reachable.ok) {
      return {
        ok: false,
        method: "none",
        candidates: [],
        errors: { tcp: `Port RTSP ${rtspPort} di ${ip} tidak bisa dihubungi (${reachable.error || "gagal"})` },
        tried: 0,
        durationMs: Date.now() - startedAt,
      };
    }

    // Strategi 1: ONVIF.
    if (sourceType === "RTSP+ONVIF") {
      try {
        const candidates = await discoverViaOnvif({ ip, onvifPort, username, password, rtspPort });
        return {
          ok: true,
          method: "onvif",
          candidates,
          tried: candidates.length,
          errors,
          durationMs: Date.now() - startedAt,
        };
      } catch (error) {
        errors.onvif = redactError(error).split("\n")[0].slice(0, 300);
      }
    }

    // Strategi 2: kamus path.
    const { found, tried, total, authDitolak } = await discoverViaProbe({
      ip, rtspPort, username, password, brand, transport,
    });
    if (authDitolak) errors.auth = PESAN_SANDI;

    return {
      ok: found.length > 0,
      method: found.length > 0 ? "probe" : "none",
      candidates: found,
      tried,
      total,
      errors,
      durationMs: Date.now() - startedAt,
    };
  } finally {
    activeScans -= 1;
  }
}

export const __testing = {
  candidatePathsFor,
  summarizeStreams,
  stripCredentials,
  RTSP_PATHS_GENERIC,
  MJPEG_PATHS,
};

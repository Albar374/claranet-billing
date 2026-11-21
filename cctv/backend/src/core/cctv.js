import { normalizeCountingLine } from "./countingLine.js";
import { normalizeCropEdges } from "./cropEdges.js";
export const DEFAULT_PORTS = {
  RTSP: { primary: 554 },
  "RTSP+ONVIF": { primary: 554, onvif: 80 },
  MJPEG: { primary: 80 },
  HLS: { primary: 443 },
  // Snapshot ISAPI ditarik lewat HTTP, bukan RTSP.
  SNAPSHOT: { primary: 80 },
};

/**
 * Sumber snapshot tidak punya URL: ffmpeg membacanya dari stdin, dan
 * snapshotFeeder yang mengisinya. Beberapa tempat perlu tahu ini agar tidak
 * memperlakukannya seperti sumber jaringan biasa.
 */
export function isSnapshotSource(camera) {
  return (camera?.sourceType || "") === "SNAPSHOT";
}

export function defaultPath(sourceType) {
  switch (sourceType) {
    case "RTSP":
    case "RTSP+ONVIF":
      return "/Streaming/Channels/101";
    case "MJPEG":
      return "/mjpg/video.mjpg";
    case "HLS":
      return "/live/index.m3u8";
    case "SNAPSHOT":
      return "/ISAPI/Streaming/channels/101/picture";
    default:
      return "/";
  }
}

export function normalizePath(p) {
  if (!p) return "/";
  return p.startsWith("/") ? p : `/${p}`;
}

export function buildSourceUrl(camera, opts = {}) {
  const includeAuth = opts.includeAuth !== false;
  const maskPassword = Boolean(opts.maskPassword);
  const sourceType = camera.sourceType || "RTSP";
  /* opts.profile "sub" memilih aliran ringan untuk tampilan grid.
     Tanpa opts.profile, perilakunya persis seperti sebelumnya. */
  const wanted = opts.profile
    ? pathForProfile({ ...camera, sourcePath: camera.sourcePath || defaultPath(sourceType) }, opts.profile)
    : camera.sourcePath;
  const path = normalizePath(wanted || defaultPath(sourceType));
  const username = camera.username || "";
  const auth = includeAuth && username
    ? `${encodeURIComponent(username)}:${maskPassword ? "••••••" : encodeURIComponent(camera.password || "")}@`
    : "";
  const host = camera.ip || "0.0.0.0";

  // ffmpeg membaca JPEG dari stdin; tidak ada URL yang bisa dibuka.
  if (sourceType === "SNAPSHOT") return "pipe:0";

  if (sourceType === "RTSP" || sourceType === "RTSP+ONVIF") {
    const port = Number(camera.rtspPort || DEFAULT_PORTS[sourceType].primary);
    return `rtsp://${auth}${host}:${port}${path}`;
  }
  if (sourceType === "MJPEG") {
    const port = Number(camera.httpPort || DEFAULT_PORTS.MJPEG.primary);
    return `http://${auth}${host}:${port}${path}`;
  }
  const port = Number(camera.httpPort || DEFAULT_PORTS.HLS.primary);
  const proto = port === 443 ? "https" : "http";
  return `${proto}://${auth}${host}:${port}${path}`;
}

export function buildOnvifUrl(camera) {
  const port = Number(camera.onvifPort || 80);
  return `http://${camera.ip || "0.0.0.0"}:${port}/onvif/device_service`;
}

export function normalizeCamera(input, existing = {}) {
  const id = existing.id || input.id || `cam_${Date.now().toString(36)}_${Math.random().toString(36).slice(2, 8)}`;
  const sourceType = input.sourceType || existing.sourceType || "RTSP+ONVIF";
  const now = new Date().toISOString();
  const password = input.clearPassword === true
    ? ""
    : typeof input.password === "string" && input.password.length > 0
      ? input.password
      : existing.password ?? "";
  const camera = {
    id,
    name: String(input.name ?? existing.name ?? "Camera Baru").trim(),
    site: String(input.site ?? existing.site ?? "Default").trim(),
    ip: String(input.ip ?? existing.ip ?? "").trim(),
    brand: input.brand || existing.brand || "Universal",
    enabled: Boolean(input.enabled ?? existing.enabled ?? true),
    status: ["online", "offline", "starting"].includes(String(input.status ?? existing.status ?? "offline")) ? String(input.status ?? existing.status ?? "offline") : "offline",
    sourceType,
    streamType: input.streamType || existing.streamType || "HLS Stable",
    streamQuality: input.streamQuality || existing.streamQuality || "Auto",
    rtspTransport: ["tcp", "udp", "auto"].includes(String(input.rtspTransport ?? existing.rtspTransport ?? "tcp").toLowerCase())
      ? String(input.rtspTransport ?? existing.rtspTransport ?? "tcp").toLowerCase()
      : "tcp",
    hlsMode: String(input.hlsMode ?? existing.hlsMode ?? "copy").toLowerCase() === "transcode" ? "transcode" : "copy",
    rtspPort: Number(input.rtspPort ?? existing.rtspPort ?? DEFAULT_PORTS[sourceType]?.primary ?? 554),
    onvifPort: Number(input.onvifPort ?? existing.onvifPort ?? 80),
    httpPort: Number(input.httpPort ?? existing.httpPort ?? (sourceType === "HLS" ? 443 : 80)),
    sourcePath: normalizePath(input.sourcePath ?? existing.sourcePath ?? defaultPath(sourceType)),
    /*
      Path sub-stream. Kosong berarti diturunkan otomatis dari sourcePath
      (lihat deriveSubPath). Diisi manual bila perangkat memakai penomoran
      yang tidak lazim.
    */
    subPath: String(input.subPath ?? existing.subPath ?? "").trim(),
    /*
      Rasio tampilan yang dipaksakan pada keluaran.

      Diperlukan karena sebagian DVR (mode "1080P Lite" Hikvision, misalnya)
      mengirim gambar anamorphic 960x1080 TANPA menyertakan sample aspect
      ratio. Pemutar lalu menampilkannya 1:1 sehingga gambar tampak tegak dan
      gepeng. "auto" = biarkan apa adanya (perilaku lama, aman untuk kamera
      yang sudah benar); "16:9"/"4:3" = tulis rasio itu ke keluaran.
    */
    displayAspect: ["auto", "16:9", "4:3"].includes(input.displayAspect ?? existing.displayAspect)
      ? (input.displayAspect ?? existing.displayAspect)
      : "auto",
    // Potong tepi (persen per sisi) untuk pita kosong dari DVR; lihat core/cropEdges.js.
    cropEdges: normalizeCropEdges(input.cropEdges ?? existing.cropEdges),
    // Codec video sumber, hasil deteksi ffprobe/ONVIF. Kosong berarti belum
    // pernah diperiksa; pipeline memperlakukannya seperti H.264 (copy) sampai
    // probe pertama memberi kepastian.
    videoCodec: String(input.videoCodec ?? existing.videoCodec ?? "").toLowerCase(),
    // Codec sub-stream, terpisah: sebagian perangkat memakai H.265 di main
    // tetapi H.264 di sub, dan itu menentukan perlu-tidaknya transcode.
    subVideoCodec: String(input.subVideoCodec ?? existing.subVideoCodec ?? "").toLowerCase(),
    // Metadata perekam: menandai kamera ini satu kanal pada DVR/XVR/NVR.
    // "IP" berarti kamera berdiri sendiri (perilaku lama, tetap default).
    deviceType: ["IP", "DVR", "XVR", "NVR"].includes(input.deviceType ?? existing.deviceType)
      ? (input.deviceType ?? existing.deviceType)
      : "IP",
    recorderId: String(input.recorderId ?? existing.recorderId ?? ""),
    recorderName: String(input.recorderName ?? existing.recorderName ?? ""),
    channel: Number(input.channel ?? existing.channel ?? 0) || 0,
    /*
      Laju tarik untuk sourceType "SNAPSHOT". Dibatasi 1-10 fps di
      snapshotFeeder: endpoint /picture pada DVR yang diuji jenuh di ~7 fps,
      dan menaikkannya lebih jauh hanya menambah beban perangkat tanpa
      menambah frame.
    */
    snapshotFps: Number(input.snapshotFps ?? existing.snapshotFps ?? 5) || 5,
    /*
      Resolusi snapshot. "auto" mengikuti resolusi main-stream perangkat, yang
      pada DVR yang diuji 3,1x lebih besar dari ukuran snapshot bawaannya
      dengan laju praktis sama. "device" = ukuran bawaan perangkat (paling
      hemat bandwidth). "LxT" = paksa ukuran tertentu.
    */
    snapshotResolution: String(input.snapshotResolution ?? existing.snapshotResolution ?? "auto").trim() || "auto",
    username: input.username ?? existing.username ?? "",
    password,
    audioMode: ["Auto", "Enable", "Disable"].includes(input.audioMode ?? existing.audioMode)
      ? (input.audioMode ?? existing.audioMode)
      : (input.enableAudio ?? existing.enableAudio) ? "Enable" : "Auto",
    enableAudio: Boolean(input.enableAudio ?? existing.enableAudio ?? (input.audioMode ?? existing.audioMode) !== "Disable"),
    /*
      Hasil pemeriksaan: apakah trek audio sumber benar-benar mengirim paket.
      null = belum pernah diperiksa (perlakukan seperti ada audio, perilaku lama).
      false = diumumkan tetapi bisu; audio HARUS dimatikan, kalau tidak muxer
      menahan seluruh keluaran termasuk video.
    */
    hasAudioPackets: typeof (input.hasAudioPackets ?? existing.hasAudioPackets) === "boolean"
      ? (input.hasAudioPackets ?? existing.hasAudioPackets)
      : null,
    enablePTZ: Boolean(input.enablePTZ ?? existing.enablePTZ ?? false),
    enableRecording: Boolean(input.enableRecording ?? existing.enableRecording ?? false),
    enableNotifications: Boolean(input.enableNotifications ?? existing.enableNotifications ?? false),
    enableSoundDetection: Boolean(input.enableSoundDetection ?? existing.enableSoundDetection ?? false),
    /*
      Sebelumnya field ini dibaca di dua tempat (streamManager) tetapi tidak
      pernah ikut disimpan di sini, sehingga menyalakannya tidak berpengaruh
      apa-apa: nilainya selalu undefined dan keputusan jatuh ke rekaman atau
      notifikasi. Bawaannya sengaja diturunkan dari kedua field itu supaya
      kamera yang sudah ada berperilaku persis seperti sebelumnya.
    */
    enableSmartDetection: Boolean(
      input.enableSmartDetection
      ?? existing.enableSmartDetection
      ?? ((input.enableRecording ?? existing.enableRecording ?? false)
        || (input.enableNotifications ?? existing.enableNotifications ?? false)),
    ),
    motionSensitivity: input.motionSensitivity !== undefined
      ? (isNaN(input.motionSensitivity) ? (String(input.motionSensitivity).toLowerCase() === "high" ? 80 : String(input.motionSensitivity).toLowerCase() === "low" ? 20 : 50) : Number(input.motionSensitivity))
      : (existing.motionSensitivity !== undefined ? (isNaN(existing.motionSensitivity) ? (String(existing.motionSensitivity).toLowerCase() === "high" ? 80 : String(existing.motionSensitivity).toLowerCase() === "low" ? 20 : 50) : Number(existing.motionSensitivity)) : 50),
    detectResolution: ["Auto", "1080p", "720p", "480p", "360p", "144p"].includes(input.detectResolution || existing.detectResolution)
      ? (input.detectResolution || existing.detectResolution)
      : "480p",
    detectFps: input.detectFps !== undefined ? Number(input.detectFps) : (existing.detectFps !== undefined ? Number(existing.detectFps) : 6),
    recordingMode: String(input.recordingMode ?? existing.recordingMode ?? "continuous").toLowerCase() === "event" ? "event" : "continuous",
    recordMode: String(input.recordMode ?? existing.recordMode ?? "").toLowerCase() === "transcode" ? "transcode" : (String(input.recordMode ?? existing.recordMode ?? "") === "copy" ? "copy" : ""),
    recordResolution: ["Auto", "1080p", "720p", "480p", "360p", "144p"].includes(input.recordResolution || existing.recordResolution)
      ? (input.recordResolution || existing.recordResolution)
      : "Auto",
    preMotionSeconds: Number(input.preMotionSeconds ?? existing.preMotionSeconds ?? 15),
    postMotionSeconds: Number(input.postMotionSeconds ?? existing.postMotionSeconds ?? 15),
    segmentDuration: Number(input.segmentDuration ?? existing.segmentDuration ?? 5),
    enableAudioRecording: Boolean(input.enableAudioRecording ?? existing.enableAudioRecording ?? true),
    motionArea: input.motionArea !== undefined
      ? (input.motionArea && typeof input.motionArea === "object"
        ? {
            x: Number(input.motionArea.x ?? 0),
            y: Number(input.motionArea.y ?? 0),
            w: Number(input.motionArea.w ?? 1),
            h: Number(input.motionArea.h ?? 1),
          }
        : null)
      : (existing.motionArea ?? null),
    lastSeen: input.lastSeen || existing.lastSeen || now,
    viewerCount: Number(input.viewerCount ?? existing.viewerCount ?? 0),
    bandwidthKbps: Number(input.bandwidthKbps ?? existing.bandwidthKbps ?? 0),
    latencyMs: Number(input.latencyMs ?? existing.latencyMs ?? 0),
    qualityProfile: input.qualityProfile || existing.qualityProfile || "Medium",
    errorHistory: Array.isArray(input.errorHistory) ? input.errorHistory : Array.isArray(existing.errorHistory) ? existing.errorHistory : [],
    excludeAreas: Array.isArray(input.excludeAreas)
      ? input.excludeAreas.map((area) => {
          if (area.type === "polygon") {
            return {
              type: "polygon",
              points: Array.isArray(area.points)
                ? area.points.map((p) => ({ x: Number(p.x ?? 0), y: Number(p.y ?? 0) }))
                : [],
              enabled: area.enabled !== false,
              name: String(area.name || "Polygon"),
            };
          }
          return {
            type: "rect",
            x: Number(area.x ?? 0),
            y: Number(area.y ?? 0),
            w: Number(area.w ?? 1),
            h: Number(area.h ?? 1),
            enabled: area.enabled !== false,
            name: String(area.name || "Kotak"),
          };
        })
      : Array.isArray(existing.excludeAreas)
        ? existing.excludeAreas
        : [],
    /*
      Garis penghitung masuk/keluar. Koordinatnya dinormalkan 0..1 terhadap
      ukuran frame supaya setelan yang sama tetap benar meski resolusi stream
      berubah — dan memang berubah: grid memakai sub-stream, tampilan tunggal
      memakai main-stream.
    */
    countingLine: normalizeCountingLine(input.countingLine, existing.countingLine),
    detectionModes: Array.isArray(input.detectionModes)
      ? input.detectionModes.map(String)
      : Array.isArray(existing.detectionModes)
        ? existing.detectionModes
        : ["pixel", "human", "pet"],
    aiSensitivity: input.aiSensitivity !== undefined
      ? Number(input.aiSensitivity)
      : existing.aiSensitivity !== undefined
        ? Number(existing.aiSensitivity)
        : 50,
  };
  if (!camera.enabled) camera.status = "offline";
  camera.rtspUrl = buildSourceUrl(camera);
  return camera;
}

export function publicCamera(camera) {
  const { password, ...safe } = camera;
  return {
    ...safe,
    hasPassword: Boolean(password),
    rtspUrl: buildSourceUrl(camera, { maskPassword: true }),
  };
}

/**
 * Turunkan path sub-stream dari path main-stream.
 *
 * KENAPA SUB-STREAM PENTING
 * Menarik main-stream untuk setiap kotak di grid adalah kesalahan klasik: PC
 * penonton harus mendekode semuanya sekaligus. Diukur di lapangan, delapan
 * kanal NVR pada 2304x1296 @25fps berarti ~597 megapiksel per detik yang harus
 * didekode; sub-stream 640x352 @12fps hanya ~22 — sekitar 27 kali lebih
 * ringan. Inilah sebab gambar tersendat meski jaringannya sanggup.
 *
 * Polanya berbeda per merek, jadi diturunkan dari bentuk path-nya:
 *   Hikvision  /Streaming/Channels/101      -> /Streaming/Channels/102
 *   Dahua/Imou /cam/realmonitor?...subtype=0 -> subtype=1
 *
 * Mengembalikan null bila polanya tidak dikenali — pemanggil harus tetap
 * memakai main-stream daripada menebak dan menghasilkan URL yang salah.
 */
export function deriveSubPath(sourcePath) {
  const p = String(sourcePath || "");
  if (!p) return null;

  // Dahua/Imou: subtype 0 = main, 1 = sub.
  if (/[?&]subtype=0(&|$)/.test(p)) return p.replace(/([?&]subtype=)0(&|$)/, "$11$2");

  /*
    Hikvision: digit terakhir pada ID stream menandai profil (1 = main,
    2 = sub), digit sebelumnya adalah nomor kanal. Kanal 12 main = "1201".
    Hanya diubah bila memang berakhiran "01", supaya path yang sudah menunjuk
    sub-stream tidak ikut diutak-atik.
  */
  const hik = /^(.*\/Streaming\/Channels\/)(\d+)01$/.exec(p);
  if (hik) return `${hik[1]}${hik[2]}02`;

  return null;
}

/** Profil stream yang sah. "main" = kualitas penuh, "sub" = ringan untuk grid. */
export function normalizeStreamProfile(value) {
  return String(value || "main").toLowerCase() === "sub" ? "sub" : "main";
}

/**
 * Path yang dipakai untuk profil tertentu.
 *
 * `subPath` yang diisi manual selalu menang atas hasil penurunan otomatis:
 * sebagian perangkat memakai penomoran yang tidak lazim, dan pengguna harus
 * bisa memperbaikinya tanpa menunggu kode diubah.
 */
export function pathForProfile(camera, profile) {
  if (normalizeStreamProfile(profile) !== "sub") return camera.sourcePath;
  const explicit = String(camera.subPath || "").trim();
  if (explicit) return normalizePath(explicit);
  return deriveSubPath(camera.sourcePath) || camera.sourcePath;
}

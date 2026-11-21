import fsSync from "node:fs";
import path from "node:path";

/**
 * Status stream yang eksplisit, beserta buktinya.
 *
 * KENAPA TIDAK CUKUP "online/offline"
 * Sebelumnya sebuah kamera dianggap hidup begitu ffmpeg berjalan dan ada byte
 * mengalir. Itu menyesatkan: DVR bisa mengirim data terus-menerus sementara
 * bitstream-nya tidak bisa didekode sama sekali, sehingga dashboard menyala
 * hijau padahal layar penonton kosong. Bitrate > 0 bukan bukti gambar.
 *
 * Satu-satunya bukti yang dipakai di sini untuk status LIVE adalah FRAME YANG
 * BENAR-BENAR BERHASIL DIDEKODE. Frame itu datang dari pipa MJPEG deteksi
 * gerak: ffmpeg hanya bisa menghasilkannya setelah mendekode video sumber, jadi
 * kehadirannya membuktikan dekode berhasil — bukan sekadar byte sampai.
 */

export const STREAM_STATES = Object.freeze({
  OFFLINE: "OFFLINE",
  CONNECTING: "CONNECTING",
  RTSP_CONNECTED: "RTSP_CONNECTED",
  STREAM_RECEIVING: "STREAM_RECEIVING",
  HLS_READY: "HLS_READY",
  DECODING: "DECODING",
  LIVE: "LIVE",
  ERROR: "ERROR",
});

/** Frame dekode dianggap basi setelah ini; di atasnya stream tidak lagi LIVE. */
const DECODE_STALE_MS = 6000;
/** Segmen HLS dianggap basi setelah ini (segmen terpanjang 2 detik + kelonggaran). */
const SEGMENT_STALE_MS = 10000;

/** Ringkas keluaran HLS di disk: jumlah segmen, umur, dan bitrate nyata. */
function sampleHlsOutput(dir, playlist) {
  const out = {
    playlistReady: false,
    segmentCount: 0,
    segmentBytes: 0,
    newestSegmentAgeMs: null,
    bitrateKbps: null,
  };
  try {
    out.playlistReady = fsSync.existsSync(playlist);
    const entries = fsSync.readdirSync(dir).filter((f) => f.endsWith(".ts"));
    let newestMtime = 0;
    let oldestMtime = Infinity;
    for (const f of entries) {
      const st = fsSync.statSync(path.join(dir, f));
      out.segmentCount += 1;
      out.segmentBytes += st.size;
      if (st.mtimeMs > newestMtime) newestMtime = st.mtimeMs;
      if (st.mtimeMs < oldestMtime) oldestMtime = st.mtimeMs;
    }
    if (newestMtime > 0) {
      out.newestSegmentAgeMs = Math.max(0, Math.round(Date.now() - newestMtime));
      const spanSec = (newestMtime - oldestMtime) / 1000;
      // Butuh rentang yang berarti; dua segmen berdekatan memberi angka ngawur.
      if (spanSec > 2 && out.segmentBytes > 0) {
        out.bitrateKbps = Math.round((out.segmentBytes * 8) / spanSec / 1000);
      }
    }
  } catch {
    // Direktori belum ada atau terhapus saat restart: biarkan nilai bawaan.
  }
  return out;
}

/**
 * Hitung status dan diagnosis satu sesi HLS.
 *
 * `session` diharapkan membawa: child, status, dir, playlist, rawError,
 * decodedFrames, lastFrameAt, firstFrameAt, snapshotFeeder.
 */
export function describeStream(session, { camera = null, childAlive = false } = {}) {
  const now = Date.now();
  const hls = sampleHlsOutput(session.dir, session.playlist);

  const decodedFrames = session.decodedFrames || 0;
  const lastDecodedAgeMs = decodedFrames > 0 && session.lastFrameAt
    ? Math.max(0, now - session.lastFrameAt)
    : null;
  const decodeFresh = lastDecodedAgeMs !== null && lastDecodedAgeMs < DECODE_STALE_MS;
  const segmentFresh = hls.newestSegmentAgeMs !== null && hls.newestSegmentAgeMs < SEGMENT_STALE_MS;

  /* fps dekode nyata, dari rentang waktu frame pertama sampai terakhir.
     Ini fps yang benar-benar sampai ke pendekode, bukan fps yang diminta. */
  let decodedFps = null;
  if (decodedFrames > 1 && session.firstFrameAt && session.lastFrameAt > session.firstFrameAt) {
    decodedFps = Number((decodedFrames / ((session.lastFrameAt - session.firstFrameAt) / 1000)).toFixed(1));
  }

  const snapshot = session.snapshotFeeder ? session.snapshotFeeder.stats() : null;

  let state;
  if (session.status === "error" || (session.exitCode != null && session.exitCode !== 0 && !childAlive)) {
    state = STREAM_STATES.ERROR;
  } else if (!childAlive) {
    state = STREAM_STATES.OFFLINE;
  } else if (decodeFresh && segmentFresh) {
    // Satu-satunya jalan ke LIVE: ada frame terdekode DAN ada segmen segar
    // untuk dikirim ke browser. Salah satu saja tidak cukup.
    state = STREAM_STATES.LIVE;
  } else if (decodedFrames > 0 && hls.playlistReady) {
    state = STREAM_STATES.HLS_READY;
  } else if (decodedFrames > 0) {
    state = STREAM_STATES.DECODING;
  } else if (hls.segmentCount > 0 || (snapshot && snapshot.framesFetched > 0)) {
    // Data sumber sampai, tetapi belum satu pun frame terbukti terdekode.
    // Inilah kondisi DVR bermasalah itu: byte mengalir, gambar tidak ada.
    state = STREAM_STATES.STREAM_RECEIVING;
  } else if (session.sourceOpen) {
    state = STREAM_STATES.RTSP_CONNECTED;
  } else {
    state = STREAM_STATES.CONNECTING;
  }

  return {
    state,
    diagnostics: {
      // Bukti dekode — dasar satu-satunya untuk LIVE.
      decodedFrames,
      decodedFps,
      lastDecodedFrameAt: session.lastFrameAt ? new Date(session.lastFrameAt).toISOString() : null,
      lastDecodedFrameAgeMs: lastDecodedAgeMs,
      // Keluaran HLS.
      playlistReady: hls.playlistReady,
      hlsSegmentCount: hls.segmentCount,
      hlsSegmentAgeMs: hls.newestSegmentAgeMs,
      /* Setiap segmen dibuka keyframe (independent_segments + force_key_frames),
         jadi umur segmen terbaru sekaligus umur keyframe terakhir. */
      lastKeyframeAgeMs: hls.newestSegmentAgeMs,
      bitrateKbps: hls.bitrateKbps,
      // Sifat sumber.
      sourceType: camera?.sourceType || null,
      videoCodec: camera?.videoCodec || null,
      resolution: camera?.resolution || null,
      hlsMode: session.hlsMode || null,
      // Sumber snapshot, bila dipakai.
      snapshot: snapshot && {
        fpsTarget: snapshot.fpsTarget,
        channel: snapshot.channel,
        resolutionMode: snapshot.resolutionMode,
        requestedResolution: snapshot.requestedWidth && snapshot.requestedHeight
          ? `${snapshot.requestedWidth}x${snapshot.requestedHeight}`
          : "bawaan perangkat",
        framesFetched: snapshot.framesFetched,
        framesDropped: snapshot.framesDropped,
        /* Keteraturan frame yang masuk ke ffmpeg — lihat core/snapshotPacing.js. */
        framesStale: snapshot.framesStale ?? 0,
        frameInterval: snapshot.frameInterval ?? null,
        bufferDelayMs: snapshot.bufferDelayMs ?? null,
        errors: snapshot.errors,
        lastError: snapshot.lastError || null,
        kbPerSecond: snapshot.firstFrameAt && snapshot.lastFrameAt > snapshot.firstFrameAt
          ? Math.round(snapshot.bytes / 1024 / ((snapshot.lastFrameAt - snapshot.firstFrameAt) / 1000))
          : null,
      },
      // Error mentah ffmpeg, tidak disembunyikan.
      ffmpegErrors: recentFfmpegErrors(session.rawError),
    },
  };
}

/** Beberapa baris error ffmpeg terakhir yang benar-benar bermakna. */
export function recentFfmpegErrors(rawError, limit = 5) {
  if (!rawError) return [];
  const seen = new Set();
  const lines = [];
  for (const line of String(rawError).split("\n")) {
    const trimmed = line.trim();
    if (!trimmed) continue;
    // Peringatan swscaler muncul di setiap stream dan tidak menandakan masalah.
    if (trimmed.includes("deprecated pixel format")) continue;
    if (seen.has(trimmed)) continue;
    seen.add(trimmed);
    lines.push(trimmed);
  }
  return lines.slice(-limit);
}

export const __testing = { sampleHlsOutput, DECODE_STALE_MS, SEGMENT_STALE_MS };

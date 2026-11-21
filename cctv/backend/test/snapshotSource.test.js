import test from "node:test";
import assert from "node:assert/strict";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import { buildHlsArgs, requiresTranscode, buildSnapshotInputArgs, buildRtspInputArgs } from "../src/stream/ffmpegArgs.js";
import { normalizeSnapshotFps, resolveSnapshotChannel } from "../src/stream/snapshotFeeder.js";
import { describeStream, recentFfmpegErrors, STREAM_STATES } from "../src/stream/streamState.js";
import { normalizeCamera, buildSourceUrl, isSnapshotSource } from "../src/core/cctv.js";

const snapCam = (over = {}) => normalizeCamera({
  name: "CH02", ip: "10.0.0.5", username: "u", password: "p",
  sourceType: "SNAPSHOT", channel: 2, ...over,
}, {});

test("kamera snapshot dikenali dan membaca dari stdin, bukan dari URL", () => {
  const cam = snapCam();
  assert.equal(isSnapshotSource(cam), true);
  // Tidak ada URL yang bisa dibuka ffmpeg: feeder yang mengisi stdin.
  assert.equal(buildSourceUrl(cam), "pipe:0");
});

test("laju snapshot dibatasi 1-10 fps", () => {
  assert.equal(normalizeSnapshotFps(undefined), 5);
  assert.equal(normalizeSnapshotFps(0), 5);
  assert.equal(normalizeSnapshotFps("abc"), 5);
  assert.equal(normalizeSnapshotFps(-3), 5);
  assert.equal(normalizeSnapshotFps(1), 1);
  assert.equal(normalizeSnapshotFps(7), 7);
  // Endpoint /picture jenuh jauh di bawah ini; menaikkannya hanya membebani DVR.
  assert.equal(normalizeSnapshotFps(60), 10);
});

test("kanal snapshot diambil dari field channel, default 1", () => {
  assert.equal(resolveSnapshotChannel({ channel: 4 }), 4);
  assert.equal(resolveSnapshotChannel({ channel: 0 }), 1);
  assert.equal(resolveSnapshotChannel({}), 1);
});

test("sumber snapshot selalu ditranscode; MJPEG tidak bisa diputar lewat HLS", () => {
  assert.equal(requiresTranscode(snapCam()), true);
});

test("argumen ffmpeg snapshot: stdin dibuka, image2pipe, tanpa audio", () => {
  const cam = snapCam({ snapshotFps: 6 });
  const args = buildHlsArgs({ camera: cam, output: "HLS Stable", dir: "/tmp/x", options: {} });
  const joined = args.join(" ");

  // "-nostdin" akan menutup justru saluran yang membawa video.
  assert.ok(!args.includes("-nostdin"), "-nostdin tidak boleh ada untuk sumber snapshot");
  assert.ok(joined.includes("-f image2pipe -vcodec mjpeg"), "input harus image2pipe/mjpeg");
  assert.ok(joined.includes("-i pipe:0"), "input harus dari stdin");
  assert.ok(args.includes("-an"), "tidak ada audio pada sumber snapshot");
  assert.ok(joined.includes("libx264"), "harus dienkode ke H.264");
  // Keluaran tidak melebihi laju sumber: menggandakan frame hanya membakar CPU.
  assert.ok(joined.includes("fps=6"), `fps keluaran harus 6, dapat: ${joined}`);
});

test("argumen RTSP tidak terpengaruh perubahan snapshot", () => {
  const cam = normalizeCamera({ name: "IP", ip: "10.0.0.9", sourceType: "RTSP" }, {});
  const args = buildHlsArgs({ camera: cam, output: "HLS Stable", dir: "/tmp/x", options: {} });
  assert.ok(args.includes("-nostdin"), "sumber non-snapshot tetap memakai -nostdin");
  assert.ok(!args.join(" ").includes("image2pipe -vcodec mjpeg"));
  assert.ok(args.join(" ").includes("rtsp://"));
});

test("buildSnapshotInputArgs memakai laju yang sudah dinormalkan", () => {
  assert.deepEqual(buildSnapshotInputArgs({ snapshotFps: 99 }).slice(-2), ["-framerate", "10"]);
});

// --- Mesin status: LIVE hanya dengan bukti frame terdekode ---

function withHlsDir(fn) {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), "hlsstate-"));
  try { return fn(dir); } finally { fs.rmSync(dir, { recursive: true, force: true }); }
}

const session = (over = {}) => ({
  status: "running", dir: "/nonexistent", playlist: "/nonexistent/index.m3u8",
  rawError: "", decodedFrames: 0, firstFrameAt: null, lastFrameAt: null,
  snapshotFeeder: null, exitCode: null, ...over,
});

test("byte mengalir tanpa satu pun frame terdekode BUKAN status LIVE", () => {
  withHlsDir((dir) => {
    // Persis kondisi DVR yang bermasalah: segmen terus dibuat, tidak ada gambar.
    fs.writeFileSync(path.join(dir, "index.m3u8"), "#EXTM3U");
    fs.writeFileSync(path.join(dir, "seg_000001.ts"), Buffer.alloc(200000));
    const r = describeStream(
      session({ dir, playlist: path.join(dir, "index.m3u8"), decodedFrames: 0 }),
      { childAlive: true },
    );
    assert.equal(r.state, STREAM_STATES.STREAM_RECEIVING);
    assert.notEqual(r.state, STREAM_STATES.LIVE);
    assert.equal(r.diagnostics.decodedFrames, 0);
  });
});

test("frame terdekode segar + segmen segar = LIVE", () => {
  withHlsDir((dir) => {
    fs.writeFileSync(path.join(dir, "index.m3u8"), "#EXTM3U");
    fs.writeFileSync(path.join(dir, "seg_000001.ts"), Buffer.alloc(100000));
    const now = Date.now();
    const r = describeStream(
      session({
        dir, playlist: path.join(dir, "index.m3u8"),
        decodedFrames: 120, firstFrameAt: now - 20000, lastFrameAt: now - 100,
      }),
      { childAlive: true },
    );
    assert.equal(r.state, STREAM_STATES.LIVE);
    assert.equal(r.diagnostics.decodedFrames, 120);
    assert.equal(r.diagnostics.decodedFps, 6);
    // Tiap segmen dibuka keyframe, jadi umur keyframe = umur segmen terbaru.
    assert.equal(r.diagnostics.lastKeyframeAgeMs, r.diagnostics.hlsSegmentAgeMs);
  });
});

test("frame terdekode yang sudah basi menurunkan status dari LIVE", () => {
  withHlsDir((dir) => {
    fs.writeFileSync(path.join(dir, "index.m3u8"), "#EXTM3U");
    fs.writeFileSync(path.join(dir, "seg_000001.ts"), Buffer.alloc(100000));
    const now = Date.now();
    const r = describeStream(
      session({
        dir, playlist: path.join(dir, "index.m3u8"),
        decodedFrames: 120, firstFrameAt: now - 60000, lastFrameAt: now - 30000,
      }),
      { childAlive: true },
    );
    assert.notEqual(r.state, STREAM_STATES.LIVE);
    assert.equal(r.state, STREAM_STATES.HLS_READY);
  });
});

test("proses mati = OFFLINE, exit tidak nol = ERROR", () => {
  assert.equal(describeStream(session(), { childAlive: false }).state, STREAM_STATES.OFFLINE);
  assert.equal(
    describeStream(session({ exitCode: 1 }), { childAlive: false }).state,
    STREAM_STATES.ERROR,
  );
});

test("belum ada apa pun = CONNECTING", () => {
  assert.equal(describeStream(session(), { childAlive: true }).state, STREAM_STATES.CONNECTING);
});

test("error ffmpeg dilaporkan apa adanya, hanya derau swscaler yang dibuang", () => {
  const raw = [
    "[swscaler @ 0x1] deprecated pixel format used, make sure you did set range correctly",
    "[h264 @ 0x2] decode_slice_header error",
    "[h264 @ 0x2] decode_slice_header error",
    "[rtsp @ 0x3] method SETUP failed",
  ].join("\n");
  const out = recentFfmpegErrors(raw);
  assert.ok(!out.some((l) => l.includes("deprecated pixel format")));
  assert.ok(out.includes("[h264 @ 0x2] decode_slice_header error"));
  assert.ok(out.includes("[rtsp @ 0x3] method SETUP failed"));
  assert.equal(recentFfmpegErrors("").length, 0);
});

// --- Resolusi snapshot ---

test("resolusi snapshot: auto, device, dan ukuran eksplisit", async () => {
  const { parseSnapshotResolution } = await import("../src/stream/snapshotFeeder.js");
  assert.deepEqual(parseSnapshotResolution(undefined), { mode: "auto" });
  assert.deepEqual(parseSnapshotResolution("auto"), { mode: "auto" });
  assert.deepEqual(parseSnapshotResolution(""), { mode: "auto" });
  assert.deepEqual(parseSnapshotResolution("device"), { mode: "device" });
  assert.deepEqual(parseSnapshotResolution("960x1080"), { mode: "fixed", width: 960, height: 1080 });
  assert.deepEqual(parseSnapshotResolution(" 704 X 576 "), { mode: "fixed", width: 704, height: 576 });
  // Nilai ngawur tidak boleh mematikan stream.
  assert.deepEqual(parseSnapshotResolution("besar sekali"), { mode: "auto" });
  assert.deepEqual(parseSnapshotResolution("0x0"), { mode: "auto" });
});

test("kamera snapshot default-nya auto (ikut resolusi perangkat)", () => {
  assert.equal(snapCam().snapshotResolution, "auto");
  assert.equal(snapCam({ snapshotResolution: "704x576" }).snapshotResolution, "704x576");
});

test("bitrate sumber snapshot dibatasi ke tingkat yang terukur transparan", () => {
  const snap = buildHlsArgs({ camera: snapCam(), output: "HLS Stable", dir: "/tmp/x", options: {} });
  assert.ok(snap.includes("3000k"), "target bitrate snapshot 3000k");
  assert.ok(snap.includes("4500k"), "maxrate snapshot memberi kelonggaran gerakan");

  // Kamera RTSP biasa tidak boleh ikut terpangkas: plafon kualitasnya berbeda.
  const rtsp = normalizeCamera({ name: "IP", ip: "10.0.0.9", sourceType: "RTSP", hlsMode: "transcode" }, {});
  const args = buildHlsArgs({ camera: rtsp, output: "HLS Stable", dir: "/tmp/x", options: {} });
  assert.ok(args.includes("5000k"), "sumber RTSP tetap 5000k");
  assert.ok(!args.includes("3000k"));
});

// --- Trek audio yang diumumkan tapi tidak pernah mengirim paket ---

test("kegagalan muxer karena audio bisu tidak salah dikira codec proprietary", async () => {
  const { classifyStreamError } = await import("../src/stream/streamError.js");

  /* Perangkat seperti ini biasanya JUGA memuntahkan "PPS id out of range" saat
     decoder mulai di tengah GOP. Pesan itu pulih sendiri dan bukan penyebabnya.
     Kalau salah diklasifikasi, pengguna akan disuruh mengubah encoding di NVR
     yang sebetulnya sudah benar. */
  const raw = [
    "[hevc @ 0x1] PPS id out of range: 0",
    "[hevc @ 0x1] Error parsing NAL unit #0.",
    "[out#0/hls @ 0x2] Nothing was written into output file, because at least one of its streams received no packets.",
  ].join("\n");

  const result = classifyStreamError(raw);
  assert.equal(result.code, "SILENT_AUDIO_TRACK");
  assert.match(result.message, /audio/i);
});

test("codec proprietary tetap dikenali saat muxer tidak mengeluh", async () => {
  const { classifyStreamError } = await import("../src/stream/streamError.js");
  const result = classifyStreamError("[hevc @ 0x1] PPS id out of range: 0\n[hevc @ 0x1] Error parsing NAL unit #0.");
  assert.equal(result.code, "PROPRIETARY_CODEC");
});

test("trek audio yang terbukti bisu mematikan audio, apa pun audioMode-nya", () => {
  const base = { name: "NVR", ip: "10.0.0.7", sourceType: "RTSP", videoCodec: "h264", hlsMode: "transcode" };

  /* Catatan: "-an" saja bukan penanda yang sah — keluaran deteksi gerak selalu
     memakainya. Yang menentukan adalah cabang [0:a] di filter_complex dan
     pemetaan [aout]. */
  const hasAudioBranch = (args) => args.join(" ").includes("[0:a]") && args.join(" ").includes("[aout]");

  // Belum diperiksa (null) -> perilaku lama, audio tetap dipetakan.
  const unknown = normalizeCamera({ ...base, audioMode: "Enable" }, {});
  assert.equal(unknown.hasAudioPackets, null);
  assert.ok(hasAudioBranch(buildHlsArgs({ camera: unknown, output: "HLS Stable", dir: "/tmp/x", options: {} })));

  /* Terbukti bisu -> WAJIB dimatikan. Memetakannya membuat muxer HLS menunggu
     selamanya dan menahan video ikut tertahan, jadi ini tidak boleh bisa
     ditimpa oleh audioMode "Enable" sekalipun. */
  const silent = normalizeCamera({ ...base, audioMode: "Enable", hasAudioPackets: false }, {});
  const args = buildHlsArgs({ camera: silent, output: "HLS Stable", dir: "/tmp/x", options: {} });
  assert.ok(!hasAudioBranch(args), "cabang audio tidak boleh ada untuk trek yang bisu");
  assert.ok(!args.join(" ").includes("[0:a]"), "filter_complex tidak boleh menyentuh trek audio");
});

// --- Lama analisis awal (waktu tunggu sebelum gambar muncul) ---

test("analisis singkat saat codec sudah diketahui, hati-hati saat belum", () => {
  const known = normalizeCamera({ name: "A", ip: "10.0.0.1", sourceType: "RTSP", videoCodec: "h264" }, {});
  const kArgs = buildRtspInputArgs(known, {});
  /* "-analyzeduration" dihitung dalam mikrodetik: 20M = sampai 20 detik
     sebelum frame pertama keluar. Terukur 26,4 detik vs 4,7 detik. */
  assert.deepEqual(kArgs.slice(kArgs.indexOf("-analyzeduration"), kArgs.indexOf("-analyzeduration") + 4),
    ["-analyzeduration", "3M", "-probesize", "8M"]);

  // Belum pernah diprobe -> tetap hati-hati, jangan sampai gambar abu-abu.
  const unknown = normalizeCamera({ name: "B", ip: "10.0.0.2", sourceType: "RTSP" }, {});
  const uArgs = buildRtspInputArgs(unknown, {});
  assert.deepEqual(uArgs.slice(uArgs.indexOf("-analyzeduration"), uArgs.indexOf("-analyzeduration") + 4),
    ["-analyzeduration", "20M", "-probesize", "50M"]);
});

// --- Dekode hemat untuk cabang deteksi ---

test("mode copy tanpa fitur deteksi hanya mendekode keyframe", () => {
  /* Biaya cabang deteksi ada di dekode, bukan penskalaan: diukur 20,2% pada
     fps=6/854px dan 20,4% pada fps=1/320px — menurunkan setelannya tidak
     menghemat apa pun. Melewati frame antara menurunkannya ke 8,1%. */
  const cam = normalizeCamera({
    name: "NVR", ip: "10.0.0.7", sourceType: "RTSP", videoCodec: "h264", hlsMode: "copy",
  }, {});
  const args = buildHlsArgs({ camera: cam, output: "HLS Stable", dir: "/tmp/x", options: {} });
  const at = args.indexOf("-skip_frame");
  assert.ok(at > -1, "harus melewati frame antara");
  assert.equal(args[at + 1], "nokey");
  // Opsi pendekode wajib mendahului "-i", kalau tidak ffmpeg mengabaikannya.
  assert.ok(at < args.indexOf("-i"), "-skip_frame harus sebelum -i");
});

test("frame lengkap tetap didekode saat ada yang membutuhkannya", () => {
  const base = { name: "C", ip: "10.0.0.7", sourceType: "RTSP", videoCodec: "h264" };
  const hasSkip = (over) =>
    buildHlsArgs({ camera: normalizeCamera({ ...base, ...over }, {}), output: "HLS Stable", dir: "/tmp/x", options: {} })
      .includes("-skip_frame");

  // Transcode memakai semua frame untuk keluaran utamanya.
  assert.equal(hasSkip({ hlsMode: "transcode" }), false);
  // Deteksi gerak butuh laju penuh; keyframe tiap beberapa detik tidak cukup.
  assert.equal(hasSkip({ hlsMode: "copy", enableSmartDetection: true }), false);
  assert.equal(hasSkip({ hlsMode: "copy", enableRecording: true }), false);
  assert.equal(hasSkip({ hlsMode: "copy", enableNotifications: true }), false);
  // Tampilan MJPEG akan tampak seperti salindia tanpa frame lengkap.
  assert.equal(hasSkip({ hlsMode: "copy", streamType: "MJPEG" }), false);
});

test("enableSmartDetection benar-benar tersimpan dan mewarisi bawaan lama", () => {
  /* Field ini dibaca streamManager untuk memutuskan apakah mesin deteksi gerak
     dijalankan, tetapi dulu tidak pernah ikut disimpan — menyalakannya tidak
     berpengaruh sama sekali. */
  const base = { name: "C", ip: "1.1.1.1", sourceType: "RTSP" };
  assert.equal(normalizeCamera({ ...base, enableSmartDetection: true }, {}).enableSmartDetection, true);
  assert.equal(normalizeCamera({ ...base }, {}).enableSmartDetection, false);
  // Perilaku lama: rekaman atau notifikasi menyala berarti deteksi ikut aktif.
  assert.equal(normalizeCamera({ ...base, enableRecording: true }, {}).enableSmartDetection, true);
  assert.equal(normalizeCamera({ ...base, enableNotifications: true }, {}).enableSmartDetection, true);
  // Nilai tersimpan bertahan saat pembaruan sebagian.
  const existing = normalizeCamera({ ...base, enableSmartDetection: true }, {});
  assert.equal(normalizeCamera({ name: "C2" }, existing).enableSmartDetection, true);
});

test("input snapshot tanpa probing panjang: keluaran pertama tidak menunggu ~28 frame", () => {
  const a = buildSnapshotInputArgs({ snapshotFps: 1 });
  assert.equal(a[a.indexOf("-probesize") + 1], "32");
  assert.equal(a[a.indexOf("-analyzeduration") + 1], "0");
});

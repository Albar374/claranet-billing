import assert from "node:assert/strict";
import test from "node:test";
import { adaPotongan, cropFilter, normalizeCropEdges } from "../src/core/cropEdges.js";
import { buildFmp4Args, buildHlsArgs, requiresTranscode } from "../src/stream/ffmpegArgs.js";
import { normalizeCamera } from "../src/core/cctv.js";

const snapshot = {
  id: "cam-pita",
  sourceType: "SNAPSHOT",
  streamType: "HLS Low Latency",
  ip: "10.0.0.40",
  httpPort: 80,
  channel: 1,
  displayAspect: "16:9",
  audioMode: "Disable",
};

test("nilai potong dijepit 0-25 persen, sisi kosong jadi 0", () => {
  assert.deepEqual(normalizeCropEdges({ left: 9.24, right: -3, top: 90, bottom: "x" }), {
    left: 9.2, right: 0, top: 25, bottom: 0,
  });
  assert.deepEqual(normalizeCropEdges(undefined), { left: 0, right: 0, top: 0, bottom: 0 });
  assert.equal(adaPotongan({}), false);
  assert.equal(cropFilter({}), "");
});

test("kamera tersimpan mendapat cropEdges dan mempertahankannya saat diedit", () => {
  const baru = normalizeCamera({ ...snapshot, cropEdges: { left: 9.5 } }, {});
  assert.deepEqual(baru.cropEdges, { left: 9.5, right: 0, top: 0, bottom: 0 });
  const diedit = normalizeCamera({ name: "ganti nama" }, baru);
  assert.deepEqual(diedit.cropEdges, baru.cropEdges);
});

test("potongan dipasang sebelum split, jadi live, rekaman, dan deteksi sama-sama terpotong", () => {
  const args = buildHlsArgs({
    camera: { ...snapshot, enableRecording: true, cropEdges: { left: 9.5 } },
    output: "HLS Low Latency",
    dir: "/tmp/live",
    recordDir: "/tmp/rec",
    options: {},
  });
  const fc = args[args.indexOf("-filter_complex") + 1];
  assert.match(fc, /^\[0:v:0\]crop=trunc\(iw\*0\.905\/2\)\*2:trunc\(ih\*1\/2\)\*2:trunc\(iw\*0\.095\/2\)\*2:trunc\(ih\*0\/2\)\*2,split=3/);
  // setdar tetap di ujung cabang: sisa gambar dipenuhkan ke 16:9.
  assert.match(fc, /\[vhls\][^;]*setdar=16\/9\[vhlsout\]/);
});

test("tanpa potongan, filter tidak berubah sama sekali", () => {
  const args = buildHlsArgs({ camera: snapshot, output: "HLS Low Latency", dir: "/tmp/live", options: {} });
  const fc = args[args.indexOf("-filter_complex") + 1];
  assert.match(fc, /^\[0:v:0\]split=2/);
  assert.doesNotMatch(fc, /crop=/);
});

test("kamera RTSP H.264 dengan potongan dipaksa transcode, di HLS maupun realtime", () => {
  const rtsp = {
    id: "cam-rtsp", sourceType: "RTSP", streamType: "HLS Stable", hlsMode: "copy",
    ip: "10.0.0.41", rtspPort: 554, sourcePath: "/Streaming/Channels/101",
    videoCodec: "h264", audioMode: "Disable",
  };
  assert.equal(requiresTranscode(rtsp), false);
  const dipotong = { ...rtsp, cropEdges: { left: 5 } };
  assert.equal(requiresTranscode(dipotong), true);

  const fmp4 = buildFmp4Args({ camera: dipotong, options: {} });
  assert.equal(fmp4.includes("copy"), false);
  assert.match(fmp4[fmp4.indexOf("-vf") + 1], /^crop=/);
  // Tanpa potongan jalur realtime tetap menyalin (biaya nyaris nol).
  assert.ok(buildFmp4Args({ camera: rtsp, options: {} }).includes("copy"));
});

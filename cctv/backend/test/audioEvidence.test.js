import test from "node:test";
import assert from "node:assert/strict";
import { audioTidakAdaDiSumber } from "../src/core/audioEvidence.js";
import { buildHlsArgs } from "../src/stream/ffmpegArgs.js";

const PESAN_GKM = "[fc#0 @ 0x55af27859540] Stream specifier ':a' in filtergraph description [0:v:0]split=2[vhls][vdet];[vhls]fps=20[vhlsout];[vdet]fps=1,scale=854:-2[vdetout];[0:a]volume=3.0,aresample=async=1,asetpts=N/SR/TB[aout] matches no streams.\nError initializing complex filters: Invalid argument";

test("pesan ffmpeg nyata dari GKM dikenali sebagai sumber tanpa audio", () => {
  assert.equal(audioTidakAdaDiSumber(PESAN_GKM), true);
});

test("galat lain tidak disangka sumber tanpa audio", () => {
  assert.equal(audioTidakAdaDiSumber("Connection refused"), false);
  assert.equal(audioTidakAdaDiSumber("Stream specifier ':v' in filtergraph description x matches no streams."), false);
  assert.equal(audioTidakAdaDiSumber(""), false);
  assert.equal(audioTidakAdaDiSumber(undefined), false);
});

const gkm = { id: "g", name: "GKM", sourceType: "RTSP", host: "10.0.0.2", port: 554, sourcePath: "/cam/realmonitor?channel=1&subtype=0", videoCodec: "hevc", hlsMode: "transcode", audioMode: "Enable", enabled: true };

test("audio 'Enable' tetap dipetakan selama sumbernya belum terbukti tanpa audio", () => {
  const args = buildHlsArgs({ camera: gkm, output: "HLS Stable", dir: "/tmp/g", options: {} });
  assert.match(args[args.indexOf("-filter_complex") + 1], /\[0:a\]/);
});

test("sumber terbukti tanpa audio: video jalan tanpa audio walau mode 'Enable'", () => {
  const args = buildHlsArgs({ camera: gkm, output: "HLS Stable", dir: "/tmp/g", options: {}, audioAbsent: true });
  assert.doesNotMatch(args[args.indexOf("-filter_complex") + 1], /\[0:a\]/);
  assert.ok(!args.includes("[aout]"));
  assert.ok(args.includes("-an"));
});

import test from "node:test";
import assert from "node:assert/strict";
import { createBoxSplitter, INIT_BOXES, readAvcCodec } from "../src/stream/mp4Boxes.js";
import { buildFmp4Args } from "../src/stream/ffmpegArgs.js";
import { normalizeCamera } from "../src/core/cctv.js";

/** Susun satu kotak MP4 tingkat atas. */
function box(type, payload = Buffer.alloc(0)) {
  const head = Buffer.alloc(8);
  head.writeUInt32BE(8 + payload.length, 0);
  head.write(type, 4, "ascii");
  return Buffer.concat([head, payload]);
}

test("kotak utuh diurai walau potongan jaringan tidak sejajar batasnya", () => {
  /* Ini inti masalahnya: potongan dari stdout ffmpeg tiba dengan ukuran
     sembarang, sementara MediaSource menuntut fragmen yang lengkap. */
  const stream = Buffer.concat([
    box("ftyp", Buffer.from("isom")),
    box("moov", Buffer.alloc(40, 7)),
    box("moof", Buffer.alloc(12, 1)),
    box("mdat", Buffer.alloc(100, 2)),
  ]);

  const seen = [];
  const push = createBoxSplitter((type, buf) => seen.push([type, buf.length]));

  // Suapkan satu byte pada satu waktu: kasus paling tidak sejajar yang mungkin.
  for (const byte of stream) push(Buffer.from([byte]));

  assert.deepEqual(seen, [
    ["ftyp", 12],
    ["moov", 48],
    ["moof", 20],
    ["mdat", 108],
  ]);
});

test("kotak yang belum lengkap ditahan, bukan diteruskan setengah jadi", () => {
  const full = box("mdat", Buffer.alloc(50, 3));
  const seen = [];
  const push = createBoxSplitter((type) => seen.push(type));

  push(full.subarray(0, 20));
  assert.deepEqual(seen, [], "belum lengkap, belum boleh keluar");
  push(full.subarray(20));
  assert.deepEqual(seen, ["mdat"]);
});

test("beberapa kotak dalam satu potongan semuanya keluar", () => {
  const seen = [];
  const push = createBoxSplitter((type) => seen.push(type));
  push(Buffer.concat([box("moof"), box("mdat"), box("moof"), box("mdat")]));
  assert.deepEqual(seen, ["moof", "mdat", "moof", "mdat"]);
});

test("ukuran kotak yang tidak masuk akal menghentikan pengurai", () => {
  /* Lebih baik berhenti daripada mengirim byte rusak ke peramban: MediaSource
     akan gagal dengan pesan yang tidak menjelaskan apa-apa. */
  const bad = Buffer.alloc(12);
  bad.writeUInt32BE(3, 0); // lebih kecil dari header
  bad.write("mdat", 4, "ascii");
  const push = createBoxSplitter(() => {});
  assert.throws(() => push(bad), /tidak masuk akal/);
});

test("segmen inisialisasi adalah ftyp dan moov", () => {
  assert.ok(INIT_BOXES.has("ftyp"));
  assert.ok(INIT_BOXES.has("moov"));
  assert.ok(!INIT_BOXES.has("moof"));
  assert.ok(!INIT_BOXES.has("mdat"));
});

test("string codec dibaca dari avcC, bukan ditebak", () => {
  /* Peramban menolak SourceBuffer bila string codec tidak cocok dengan isinya,
     jadi menebak satu nilai untuk semua kamera akan gagal pada profil lain. */
  const avcC = Buffer.concat([
    Buffer.from("avcC", "ascii"),
    Buffer.from([0x01, 0x42, 0xc0, 0x32]), // versi, profile, compat, level
  ]);
  assert.equal(readAvcCodec(Buffer.concat([Buffer.alloc(16, 0), avcC])), "avc1.42c032");

  const high = Buffer.concat([
    Buffer.from("avcC", "ascii"),
    Buffer.from([0x01, 0x64, 0x00, 0x28]),
  ]);
  assert.equal(readAvcCodec(high), "avc1.640028");

  assert.equal(readAvcCodec(Buffer.alloc(32, 9)), null);
});

test("argumen fMP4: remux tanpa transcode saat sumbernya sudah H.264", () => {
  const cam = normalizeCamera({
    name: "N", ip: "10.0.0.5", sourceType: "RTSP", videoCodec: "h264", hlsMode: "copy",
  }, {});
  const args = buildFmp4Args({ camera: cam });
  const joined = args.join(" ");

  assert.ok(joined.includes("-c:v copy"), "H.264 cukup disalin, tidak perlu dienkode ulang");
  assert.ok(!joined.includes("libx264"));
  assert.ok(joined.includes("-f mp4"));
  // Bentuk yang diterima MediaSource.
  assert.ok(joined.includes("empty_moov"));
  assert.ok(joined.includes("default_base_moof"));
  assert.ok(joined.includes("frag_keyframe"), "fragmen pertama harus diawali keyframe");
  /* Fragmen dipotong jauh lebih sering daripada jarak keyframe sumbernya —
     itulah yang menekan keterlambatan di bawah satu detik. */
  assert.ok(joined.includes("-frag_duration 200000"));
  assert.equal(args.at(-1), "pipe:1");
  assert.ok(args.includes("-an"), "jalur realtime video saja");
});

test("argumen fMP4: H.264 disalin walau hlsMode kamera 'transcode' (KANTOR GRAND)", () => {
  /* hlsMode adalah setelan HLS; dulu ikut berlaku di sini dan aliran utama
     2304x1296 dienkode ulang dengan 119% CPU per penonton. */
  const cam = normalizeCamera({
    name: "N", ip: "10.0.0.5", sourceType: "RTSP", videoCodec: "h264", hlsMode: "transcode",
  }, {});
  const args = buildFmp4Args({ camera: cam });
  assert.ok(args.join(" ").includes("-c:v copy"));
  assert.ok(!args.includes("libx264"));
});

test("argumen fMP4: waktu kamera, bukan jam dinding saat paket tiba", () => {
  const cam = normalizeCamera({ name: "N", ip: "10.0.0.5", sourceType: "RTSP", videoCodec: "h264" }, {});
  assert.ok(!buildFmp4Args({ camera: cam }).includes("-use_wallclock_as_timestamps"));
  assert.ok(!buildFmp4Args({ camera: cam }).includes("-fpsmax"), "salinan tidak menyentuh laju");
  /* Encode ulang dengan jam dinding: encoder menebak 90000 fps, ribuan frame
     tertumpuk di waktu nol (GKM). */
  const hevc = normalizeCamera({ name: "N", ip: "10.0.0.5", sourceType: "RTSP", videoCodec: "hevc" }, {});
  const args = buildFmp4Args({ camera: hevc });
  assert.ok(!args.includes("-use_wallclock_as_timestamps"));
  assert.equal(args[args.indexOf("-fpsmax") + 1], "25");
  assert.ok(args.indexOf("-fpsmax") > args.indexOf("-i"), "plafon adalah opsi keluaran");
});

test("argumen fMP4: H.265 tetap dienkode ulang karena browser tidak memutarnya", () => {
  const cam = normalizeCamera({
    name: "N", ip: "10.0.0.5", sourceType: "RTSP", videoCodec: "hevc", hlsMode: "copy",
  }, {});
  const joined = buildFmp4Args({ camera: cam }).join(" ");
  assert.ok(joined.includes("libx264"));
  assert.ok(!joined.includes("-c:v copy"));
});

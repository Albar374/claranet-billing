import assert from "node:assert/strict";
import test from "node:test";
import { classifyStreamError, LIVE_FRAME_MAX_AGE_MS, publicStreamError } from "../src/stream/streamError.js";

test("encoder errors become a short public message without FFmpeg command details", () => {
  const result = classifyStreamError(`
    spawn: ffmpeg -i rtsp://admin:secret@10.0.0.8:8554/live
    [libx264 @ 0x123] frame MB size (120x68) > level limit (3600)
  `);

  assert.deepEqual(result, {
    code: "ENCODER_INCOMPATIBLE",
    message: "Resolusi atau codec kamera tidak kompatibel dengan profil transcode.",
  });
  assert.doesNotMatch(JSON.stringify(result), /ffmpeg|rtsp:|admin|secret|level limit/i);
});

test("network and authentication failures have actionable public messages", () => {
  assert.deepEqual(classifyStreamError("Connection timed out"), {
    code: "SOURCE_TIMEOUT",
    message: "Koneksi ke kamera timeout. Periksa IP, port, jaringan, dan status kamera.",
  });
  assert.deepEqual(classifyStreamError("method DESCRIBE failed: 401 Unauthorized"), {
    code: "SOURCE_AUTH_FAILED",
    message: "Autentikasi kamera ditolak. Periksa username dan password kamera.",
  });
});

test("codec proprietary H.265+/H.264+ mendapat pesan yang menunjuk ke setelan perangkat", () => {
  // Gejala nyata dari HIK Media Server saat kanal diset "H.265+": SDP
  // mengumumkan H265, tetapi parameter set bitstream-nya tidak valid.
  // Pesannya harus mengarahkan ke menu DVR, bukan ke pengaturan dashboard,
  // karena di dashboard memang tidak ada yang bisa diperbaiki.
  const stderr = [
    "[hevc @ 0x55] vps_reserved_three_2bits is not three",
    "[hevc @ 0x55] VPS 14 does not exist",
    "[hevc @ 0x55] SPS 0 does not exist.",
    "[hevc @ 0x55] PPS id out of range: 21",
  ].join("\n");

  const result = classifyStreamError(stderr);
  assert.equal(result.code, "PROPRIETARY_CODEC");
  assert.match(result.message, /H\.265\+|H\.264\+/);
  assert.match(result.message, /DVR|NVR/);
  // Tidak boleh membocorkan perintah/URL ffmpeg ke pesan publik.
  assert.equal(/rtsp:\/\//.test(result.message), false);
});

test("peringatan yang tidak berbahaya BUKAN galat", () => {
  /*
    Diukur pada kamera snapshot yang sepenuhnya sehat — 127 frame terdekode,
    10,6 fps, playlist siap — tetapi tetap berlabel STREAM_UNAVAILABLE hanya
    karena ffmpeg menulis peringatan penskala warna. Label yang salah ini
    membuat operator mengejar masalah yang tidak ada.
  */
  const stderr = [
    "[swscaler @ 0x5b5574a12840] deprecated pixel format used, make sure you did set range correctly",
    "[swscaler @ 0x5b5574c72780] deprecated pixel format used, make sure you did set range correctly",
    "    Last message repeated 2 times",
  ].join("\n");

  assert.equal(classifyStreamError(stderr), null);
});

test("peringatan yang bercampur galat sungguhan tetap dilaporkan sebagai galat", () => {
  /*
    Urutan pemeriksaannya penting. Kalau peringatan diperiksa lebih dulu,
    kegagalan autentikasi yang datang bersama peringatan penskala warna akan
    tertelan dan kameranya tampak sehat padahal tidak pernah tersambung.
  */
  const stderr = [
    "[swscaler @ 0x1] deprecated pixel format used, make sure you did set range correctly",
    "method DESCRIBE failed: 401 Unauthorized",
  ].join("\n");

  assert.equal(classifyStreamError(stderr).code, "SOURCE_AUTH_FAILED");
});

test("tidak ada hasil yang membawa keluaran mentah ffmpeg", () => {
  /*
    Keluaran fungsi ini dikirim ke setiap dashboard lewat /api/streams/status,
    setiap detik. Keluaran mentah ffmpeg memuat baris seperti
    `Input #0, rtsp, from 'rtsp://admin:sandi@ip'` — membocorkan kata sandi
    kamera ke siapa pun yang bisa membuka dashboard.
  */
  const contoh = [
    "spawn: ffmpeg -i rtsp://admin:rahasia123@10.0.0.8:8554/live",
    "Connection timed out",
    "method DESCRIBE failed: 401 Unauthorized",
    "Invalid data found when processing input",
    "[hevc @ 0x55] SPS 0 does not exist.",
    "sesuatu yang sama sekali tidak dikenali",
  ];
  for (const teks of contoh) {
    const hasil = classifyStreamError(teks);
    if (!hasil) continue;
    assert.equal(Object.keys(hasil).sort().join(","), "code,message",
      "hasil hanya boleh berisi code dan message, dapat: " + Object.keys(hasil).join(","));
    assert.doesNotMatch(JSON.stringify(hasil), /rtsp:|rahasia123|ffmpeg/i,
      "kredensial atau perintah ffmpeg bocor untuk masukan: " + teks.slice(0, 40));
  }
});

test("aliran yang sedang menghasilkan frame tidak dilaporkan galat", () => {
  /*
    `rawError` menumpuk keluaran ffmpeg dan tidak pernah dibersihkan saat aliran
    pulih, sehingga satu peringatan sesaat saat mulai menempel selamanya.
    Terukur pada sesi yang sedang menyajikan 388 frame pada 4,2 fps dengan
    playlist siap — tetap berlabel STREAM_UNAVAILABLE.
  */
  const hasil = publicStreamError("sesuatu yang aneh dari ffmpeg beberapa menit lalu", {
    state: "LIVE",
    lastDecodedFrameAgeMs: 241,
  });
  assert.equal(hasil, null);
});

test("aliran LIVE yang framenya sudah basi tetap melaporkan galatnya", () => {
  // Proses bisa tetap hidup sementara gambarnya sudah berhenti datang.
  const hasil = publicStreamError("Connection timed out", {
    state: "LIVE",
    lastDecodedFrameAgeMs: LIVE_FRAME_MAX_AGE_MS + 1,
  });
  assert.equal(hasil.code, "SOURCE_TIMEOUT");
});

test("aliran yang belum LIVE tetap melaporkan galatnya", () => {
  const hasil = publicStreamError("method DESCRIBE failed: 401 Unauthorized", {
    state: "STREAM_RECEIVING",
    lastDecodedFrameAgeMs: 100,
  });
  assert.equal(hasil.code, "SOURCE_AUTH_FAILED");
});

test("tanpa informasi keadaan, perilakunya sama seperti sebelumnya", () => {
  assert.equal(publicStreamError("Connection timed out").code, "SOURCE_TIMEOUT");
  assert.equal(publicStreamError(""), null);
});

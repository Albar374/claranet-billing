import test from "node:test";
import assert from "node:assert/strict";
import jpeg from "jpeg-js";
import { dekodeAbu, CameraMotionEngine } from "../src/core/motionEngine.js";

/** JPEG uji: gradien, dengan kotak terang opsional (= "orang" yang bergerak). */
function buatJpeg(w, h, kotak = null) {
  const data = Buffer.alloc(w * h * 4);
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const i = (y * w + x) * 4;
    let v = Math.round((x / w) * 120 + 40);
    if (kotak && x >= kotak.x && x < kotak.x + kotak.w && y >= kotak.y && y < kotak.y + kotak.h) v = 250;
    data[i] = data[i + 1] = data[i + 2] = v; data[i + 3] = 255;
  }
  return jpeg.encode({ data, width: w, height: h }, 90).data;
}

test("dekodeAbu menghasilkan bidang luma seukuran frame", () => {
  const r = dekodeAbu(buatJpeg(320, 180));
  assert.equal(r.width, 320);
  assert.equal(r.height, 180);
  assert.equal(r.data.length, 320 * 180);
  assert.ok(r.data instanceof Uint8Array);
});

test("jalur native (bila ada) dan jalur cadangan memberi nilai yang praktis sama", () => {
  /*
    Di mesin tanpa binding native kedua panggilan memakai jalur yang sama dan
    tes ini lolos trivially; di VPS tes ini yang membuktikan kepekaan gerak
    tidak berubah oleh pergantian pendekode.
  */
  const buf = buatJpeg(320, 180, { x: 100, y: 50, w: 40, h: 80 });
  const a = dekodeAbu(buf), b = dekodeAbu(buf, { paksaJs: true });
  assert.equal(a.width, b.width); assert.equal(a.height, b.height);
  let total = 0; for (let i = 0; i < a.data.length; i++) total += Math.abs(a.data[i] - b.data[i]);
  assert.ok(total / a.data.length < 2, `selisih rata-rata ${total / a.data.length}`);
});

test("mesin gerak tetap melihat objek yang bergerak", () => {
  const e = new CameraMotionEngine("tes-dekode");
  e.processFrame(buatJpeg(426, 240), { sensitivity: 50 });
  const r = e.processFrame(buatJpeg(426, 240, { x: 150, y: 60, w: 60, h: 120 }), { sensitivity: 50 });
  assert.equal(r.motion, true);
  assert.equal(r.width, 426);
});

test("frame yang sama berturut-turut tidak dianggap gerakan", () => {
  const e = new CameraMotionEngine("tes-diam");
  const f = buatJpeg(426, 240);
  e.processFrame(f, { sensitivity: 50 });
  assert.equal(e.processFrame(f, { sensitivity: 50 }).motion, false);
});

test("pergantian resolusi deteksi tidak membuat mesin galat", () => {
  const e = new CameraMotionEngine("tes-ukuran");
  e.processFrame(buatJpeg(426, 240), { sensitivity: 50 });
  const r = e.processFrame(buatJpeg(320, 180), { sensitivity: 50 });
  assert.equal(r.error, undefined);
  assert.equal(r.motion, false);
});

test("JPEG rusak dilaporkan, bukan melempar", () => {
  const e = new CameraMotionEngine("tes-rusak");
  assert.deepEqual(e.processFrame(Buffer.from("bukan jpeg"), {}), { error: "decode_error" });
});

/* ---- buktiGerak: bagian blok kotak yang aktif dalam jendela waktu ---- */

test("buktiGerak tinggi di tempat yang bergerak, nol di tempat yang diam", () => {
  const e = new CameraMotionEngine("tes-bukti");
  e.processFrame(buatJpeg(320, 180), { sensitivity: 50, sekarang: 0 });
  e.processFrame(buatJpeg(320, 180, { x: 48, y: 48, w: 48, h: 72 }), { sensitivity: 50, sekarang: 1000 });
  assert.ok(e.buktiGerak([48, 48, 48, 72], 320, 180, { sekarang: 1000, jendelaMs: 10000 }) > 0.8);
  assert.equal(e.buktiGerak([216, 48, 48, 72], 320, 180, { sekarang: 1000, jendelaMs: 10000 }), 0);
});

test("buktiGerak kedaluwarsa setelah jendela lewat", () => {
  const e = new CameraMotionEngine("tes-bukti-2");
  e.processFrame(buatJpeg(320, 180), { sensitivity: 50, sekarang: 0 });
  e.processFrame(buatJpeg(320, 180, { x: 48, y: 48, w: 48, h: 72 }), { sensitivity: 50, sekarang: 1000 });
  assert.equal(e.buktiGerak([48, 48, 48, 72], 320, 180, { sekarang: 12000, jendelaMs: 10000 }), 0);
});

test("buktiGerak null bila belum ada data atau ukuran bidang lain", () => {
  const e = new CameraMotionEngine("tes-bukti-3");
  assert.equal(e.buktiGerak([0, 0, 10, 10], 320, 180, { jendelaMs: 10000 }), null);
  e.processFrame(buatJpeg(320, 180), { sensitivity: 50 });
  e.processFrame(buatJpeg(320, 180), { sensitivity: 50 });
  assert.equal(e.buktiGerak([0, 0, 10, 10], 400, 180, { jendelaMs: 10000 }), null);
  assert.equal(e.buktiGerak([0, 0, 10, 10], 320, 240, { jendelaMs: 10000 }), null);
});

test("data per blok tidak ikut disiarkan", () => {
  const e = new CameraMotionEngine("tes-bukti-4");
  e.processFrame(buatJpeg(320, 180), { sensitivity: 50 });
  const r = e.processFrame(buatJpeg(320, 180, { x: 48, y: 48, w: 48, h: 72 }), { sensitivity: 50 });
  assert.equal(r.aktif, undefined);
  assert.equal(r.mentah, undefined);
});

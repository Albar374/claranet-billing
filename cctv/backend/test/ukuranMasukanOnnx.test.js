import test from "node:test";
import assert from "node:assert/strict";
import { ukuranMasukanPersegiPanjang } from "../src/core/aiDetectorOnnx.js";

test("frame deteksi 640x352 diproses apa adanya, bukan 640x640", () => {
  assert.deepEqual(ukuranMasukanPersegiPanjang(640, 352), { lebar: 640, tinggi: 352 });
});

test("sisi pendek dibulatkan ke kelipatan 32, sisi panjang = imgsz", () => {
  assert.deepEqual(ukuranMasukanPersegiPanjang(640, 360), { lebar: 640, tinggi: 384 });
  assert.deepEqual(ukuranMasukanPersegiPanjang(1920, 1080), { lebar: 640, tinggi: 384 });
  assert.deepEqual(ukuranMasukanPersegiPanjang(704, 576), { lebar: 640, tinggi: 544 });
  assert.deepEqual(ukuranMasukanPersegiPanjang(480, 640), { lebar: 480, tinggi: 640 });
});

test("persegi tetap persegi; ukuran tak sah jatuh ke persegi penuh", () => {
  assert.deepEqual(ukuranMasukanPersegiPanjang(300, 300), { lebar: 640, tinggi: 640 });
  assert.deepEqual(ukuranMasukanPersegiPanjang(0, 352), { lebar: 640, tinggi: 640 });
});

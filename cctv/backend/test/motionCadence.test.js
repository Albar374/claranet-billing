import test from "node:test";
import assert from "node:assert/strict";
import { intervalGerakMs, INTERVAL_MIN_MS, INTERVAL_MAKS_MS } from "../src/core/motionCadence.js";

test("mengikuti laju deteksi kamera", () => {
  assert.equal(intervalGerakMs(2), 500);
  assert.equal(intervalGerakMs(1), 1000);
  assert.equal(intervalGerakMs(3), 333);
});

test("tidak pernah lebih cepat daripada batas lama 250ms", () => {
  /*
    Batas ini yang menjaga agar kamera ber-fps tinggi tidak membanjiri utas
    utama — pembandingan piksel 854x480 berjalan di sana, bukan di worker.
  */
  assert.equal(intervalGerakMs(6), INTERVAL_MIN_MS);
  assert.equal(intervalGerakMs(20), INTERVAL_MIN_MS);
  assert.equal(intervalGerakMs(100), INTERVAL_MIN_MS);
});

test("tidak pernah lebih lambat daripada satu detik", () => {
  // Di atas itu orang yang lewat cepat bisa terlewat seluruhnya.
  assert.equal(intervalGerakMs(0.5), INTERVAL_MAKS_MS);
  assert.equal(intervalGerakMs(0.1), INTERVAL_MAKS_MS);
});

test("fps tidak sah jatuh ke interval paling hemat", () => {
  for (const buruk of [0, -1, NaN, undefined, null, "dua", Infinity]) {
    assert.equal(intervalGerakMs(buruk), INTERVAL_MAKS_MS, String(buruk));
  }
});

test("pada 1 fps, beban utas utama turun empat kali dibanding 250ms tetap", () => {
  // Inilah penghematan yang dicari: 4 pembandingan per detik menjadi 1.
  assert.equal(INTERVAL_MIN_MS * 4, intervalGerakMs(1));
});

test("batasnya konsisten", () => {
  assert.ok(INTERVAL_MIN_MS < INTERVAL_MAKS_MS);
});

import { sudahWaktunya, perluInferensi, JENDELA_GERAK_MS, DETAK_AI_MS } from "../src/core/motionCadence.js";

test("frame yang tiba tepat pada jedanya tidak dibuang (bug separuh laju)", () => {
  /*
    ffmpeg mengirim frame tepat tiap 1000 ms pada 1 fps. Pemeriksaan `>` yang
    lama membuang frame yang tiba di 990 atau 1000 ms — separuh laju hilang.
  */
  assert.equal(sudahWaktunya(10_000, 11_000, 1000), true);
  assert.equal(sudahWaktunya(10_000, 10_990, 1000), true);
  assert.equal(sudahWaktunya(10_000, 10_900, 1000), true);
});

test("tetap tidak lebih rapat daripada laju yang disetel", () => {
  assert.equal(sudahWaktunya(10_000, 10_500, 1000), false);
  assert.equal(sudahWaktunya(10_000, 10_100, 1000), false);
});

test("belum pernah diproses berarti langsung diproses", () => {
  assert.equal(sudahWaktunya(null, 5, 1000), true);
  assert.equal(sudahWaktunya(undefined, 5, 1000), true);
});

test("ada gerakan: AI berjalan pada laju penuh", () => {
  const s = 100_000;
  assert.equal(perluInferensi({ sekarang: s, aiTerakhir: s - 1000, gerakTerakhir: s - 200, jedaAiMs: 1000 }), true);
});

test("AI tetap berjalan beberapa detik sesudah gerakan berhenti", () => {
  const s = 100_000;
  assert.equal(perluInferensi({ sekarang: s, aiTerakhir: s - 1000, gerakTerakhir: s - JENDELA_GERAK_MS, jedaAiMs: 1000 }), true);
  assert.equal(perluInferensi({ sekarang: s, aiTerakhir: s - 1000, gerakTerakhir: s - JENDELA_GERAK_MS - 1, jedaAiMs: 1000 }), false);
});

test("tanpa gerakan: hanya detak berkala, supaya orang yang diam tetap terlihat", () => {
  const s = 100_000;
  assert.equal(perluInferensi({ sekarang: s, aiTerakhir: s - 3000, gerakTerakhir: null, jedaAiMs: 1000 }), false);
  assert.equal(perluInferensi({ sekarang: s, aiTerakhir: s - DETAK_AI_MS, gerakTerakhir: null, jedaAiMs: 1000 }), true);
  assert.equal(perluInferensi({ sekarang: s, aiTerakhir: null, gerakTerakhir: null, jedaAiMs: 1000 }), true);
});

test("ada yang menonton kotak deteksi: laju penuh walau gambar diam", () => {
  const s = 100_000;
  assert.equal(perluInferensi({ sekarang: s, aiTerakhir: s - 1000, gerakTerakhir: null, jedaAiMs: 1000, adaPenonton: true }), true);
});

test("gerakan maupun penonton tidak pernah melampaui laju yang disetel", () => {
  const s = 100_000;
  assert.equal(perluInferensi({ sekarang: s, aiTerakhir: s - 300, gerakTerakhir: s, jedaAiMs: 1000, adaPenonton: true }), false);
});

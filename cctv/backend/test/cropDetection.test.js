import test from "node:test";
import assert from "node:assert/strict";
import fs from "node:fs";
import { wilayahPotongan, gabungDeteksi, iou, AMBANG_POTONGAN, MAKS_POTONGAN, SISI_MIN_POTONGAN } from "../src/core/cropDetection.js";

const W = 854, H = 480;

test("kotak gerak kecil menjadi potongan persegi selebar minimum, di dalam frame", () => {
  const [r] = wilayahPotongan([{ x: 640, y: 280, w: 30, h: 40 }], W, H);
  assert.equal(r.s, SISI_MIN_POTONGAN);
  assert.ok(r.x <= 640 && r.x + r.s >= 670, "kotak gerak harus di dalam potongan");
  assert.ok(r.y <= 280 && r.y + r.s >= 320);
});

test("potongan di tepi digeser masuk, tidak keluar frame", () => {
  for (const b of [{ x: 0, y: 0, w: 20, h: 20 }, { x: 840, y: 470, w: 14, h: 10 }]) {
    const [r] = wilayahPotongan([b], W, H);
    assert.ok(r.x >= 0 && r.y >= 0 && r.x + r.s <= W && r.y + r.s <= H, JSON.stringify(r));
  }
});

test("kotak yang bertumpuk digabung jadi satu potongan", () => {
  const r = wilayahPotongan([{ x: 100, y: 100, w: 30, h: 60 }, { x: 140, y: 110, w: 30, h: 60 }], W, H);
  assert.equal(r.length, 1);
});

test("paling banyak MAKS_POTONGAN potongan, yang terbesar didahulukan", () => {
  const boxes = [{ x: 10, y: 10, w: 20, h: 20 }, { x: 400, y: 200, w: 60, h: 80 }, { x: 780, y: 400, w: 20, h: 20 }];
  const r = wilayahPotongan(boxes, W, H);
  assert.equal(r.length, MAKS_POTONGAN);
  assert.ok(r[0].x <= 400 && r[0].x + r[0].s >= 460, "potongan pertama harus wilayah terbesar");
});

test("gerakan seluas hampir seluruh frame tidak dipotong (frame utuh sudah cukup)", () => {
  assert.deepEqual(wilayahPotongan([{ x: 0, y: 0, w: 800, h: 460 }], W, H), []);
});

test("masukan kosong atau tidak sah aman", () => {
  assert.deepEqual(wilayahPotongan([], W, H), []);
  assert.deepEqual(wilayahPotongan(null, W, H), []);
  assert.deepEqual(wilayahPotongan([{ x: 1, y: 1, w: 5, h: 5 }], 0, 0), []);
});

test("frame tegak (potret) tetap menghasilkan potongan yang muat", () => {
  const [r] = wilayahPotongan([{ x: 100, y: 500, w: 40, h: 120 }], 540, 960);
  assert.ok(r.x + r.s <= 540 && r.y + r.s <= 960);
});

test("objek yang terlihat di frame utuh dan di potongan dihitung sekali, skor tertinggi", () => {
  // Diukur di NOC: frame utuh 0,34, potongan 0,77 — orang yang sama.
  const g = gabungDeteksi([
    { class: "person", score: 0.34, bbox: [586, 290, 122, 140] },
    { class: "person", score: 0.77, bbox: [600, 285, 105, 135] },
  ]);
  assert.equal(g.length, 1);
  assert.equal(g[0].score, 0.77);
});

test("dua orang berdampingan dan dua kelas berbeda tidak digabung", () => {
  assert.equal(gabungDeteksi([
    { class: "person", score: 0.8, bbox: [100, 100, 40, 100] },
    { class: "person", score: 0.7, bbox: [150, 100, 40, 100] },
  ]).length, 2);
  assert.equal(gabungDeteksi([
    { class: "person", score: 0.8, bbox: [100, 100, 60, 60] },
    { class: "motorcycle", score: 0.7, bbox: [100, 100, 60, 60] },
  ]).length, 2);
});

test("iou kotak identik 1, terpisah 0", () => {
  assert.equal(iou([0, 0, 10, 10], [0, 0, 10, 10]), 1);
  assert.equal(iou([0, 0, 10, 10], [20, 20, 10, 10]), 0);
});

/* Sambungan di worker (model tidak bisa dimuat di tes). */
const src = fs.readFileSync(new URL("../src/core/aiDetector.js", import.meta.url), "utf8");

test("temuan potongan memakai ambangnya sendiri yang lebih tinggi", () => {
  assert.ok(AMBANG_POTONGAN > 0.5);
  assert.match(src, /deteksiTensor\(potong, Math\.max\(ambang, AMBANG_POTONGAN\), x, y\)/);
});

test("hasil frame utuh dan potongan digabung, dan tensor potongan selalu dibebaskan", () => {
  assert.match(src, /if \(jumlahPotongan\) predictions = gabungDeteksi\(predictions\);/);
  assert.match(src, /finally \{\s*potong\.dispose\(\);/);
});

test("penyaring geometri tetap berlaku pada hasil gabungan", () => {
  const i = src.indexOf("gabungDeteksi(predictions)");
  assert.ok(src.indexOf("saringDeteksi(semua", i) > i);
});

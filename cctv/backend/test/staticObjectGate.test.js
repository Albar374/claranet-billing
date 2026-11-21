import test from "node:test";
import assert from "node:assert/strict";
import { saringBendaDiam, SKOR_YAKIN_DIAM, BUKTI_GERAK_MIN, TINGGI_RAKSASA } from "../src/core/staticObjectGate.js";

const orang = (score, extra = {}) => ({ class: "person", score, bbox: [10, 10, 50, 100], frameWidth: 854, frameHeight: 480, ...extra });
const bukti = (v) => () => v;

test("kursi kosong (skor 0,32, tanpa gerakan) dibuang — PATUHA CH02", () => {
  assert.deepEqual(saringBendaDiam([orang(0.32)], bukti(0)), []);
});

test("operator yang duduk diam tetapi yakin (0,85) tetap diterima — NOC", () => {
  assert.equal(saringBendaDiam([orang(0.85)], bukti(0)).length, 1);
});

test("orang berskor rendah yang bergerak tetap diterima", () => {
  assert.equal(saringBendaDiam([orang(0.35)], bukti(0.6)).length, 1);
});

test("batas: tepat di ambang skor atau ambang gerak diterima", () => {
  assert.equal(saringBendaDiam([orang(SKOR_YAKIN_DIAM)], bukti(0)).length, 1);
  assert.equal(saringBendaDiam([orang(0.3)], bukti(BUKTI_GERAK_MIN)).length, 1);
  assert.equal(saringBendaDiam([orang(0.3)], bukti(BUKTI_GERAK_MIN - 0.01)).length, 0);
});

test("tanpa data gerak (aliran baru mulai) kotak tidak dibuang diam-diam", () => {
  assert.equal(saringBendaDiam([orang(0.3)], bukti(null)).length, 1);
});

test("kendaraan terparkir tidak disentuh", () => {
  const motor = { class: "motorcycle", score: 0.3, bbox: [0, 0, 80, 60] };
  assert.equal(saringBendaDiam([motor], bukti(0)).length, 1);
});

test("bukti gerak ditanya untuk kotak dan bidang yang benar", () => {
  let ditanya;
  saringBendaDiam([orang(0.3, { bbox: [1, 2, 3, 4] })], (b, fw, fh) => { ditanya = [b, fw, fh]; return 1; });
  assert.deepEqual(ditanya, [[1, 2, 3, 4], 854, 480]);
});

test("masukan bukan larik aman", () => {
  assert.deepEqual(saringBendaDiam(null, bukti(0)), []);
});

test("meja setinggi bingkai tidak lolos lewat skor — DVR GRAND CH02", () => {
  // Terukur: 350x1047 pada bingkai 960x1080, skor menyentuh 0,50, gerak 0.
  const meja = { class: "person", score: 0.5, bbox: [299, 25, 319, 1042], frameWidth: 960, frameHeight: 1080 };
  assert.deepEqual(saringBendaDiam([meja], () => 0), []);
  assert.deepEqual(saringBendaDiam([{ ...meja, score: 0.95 }], () => 0), []);
  // Bergerak: tetap diterima, walau raksasa.
  assert.equal(saringBendaDiam([meja], () => BUKTI_GERAK_MIN).length, 1);
});

test("batas tinggi raksasa: di bawahnya pintu skor tetap terbuka", () => {
  const H = 1000;
  const kotak = (h) => ({ class: "person", score: 0.9, bbox: [0, 0, 100, h], frameWidth: 500, frameHeight: H });
  assert.equal(saringBendaDiam([kotak(TINGGI_RAKSASA * H - 1)], () => 0).length, 1);
  assert.equal(saringBendaDiam([kotak(TINGGI_RAKSASA * H)], () => 0).length, 0);
  // Tanpa tinggi bingkai tidak bisa dinilai: perilaku lama.
  assert.equal(saringBendaDiam([{ ...kotak(H), frameHeight: undefined }], () => 0).length, 1);
});

test("ambang tinggi raksasa ada di rentang yang didukung data", () => {
  /* Data berlabel: meja 0,95 tinggi bingkai (910/960); orang sungguhan
     tertinggi < 0,7. Ambang di atas 0,9 meloloskan meja yang tercatat itu. */
  assert.ok(TINGGI_RAKSASA >= 0.7 && TINGGI_RAKSASA <= 0.9, String(TINGGI_RAKSASA));
  const meja = { class: "person", score: 0.58, bbox: [259, 45, 290, 910], frameWidth: 854, frameHeight: 960 };
  assert.deepEqual(saringBendaDiam([meja], () => 0.03), []);
});

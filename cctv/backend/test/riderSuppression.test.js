import test from "node:test";
import assert from "node:assert/strict";
import {
  tandaiPengendara,
  orangYangDihitung,
  bagianDiDalam,
  AMBANG_PENGENDARA,
} from "../src/core/riderSuppression.js";

const motor = (bbox) => ({ class: "motorcycle", score: 0.6, bbox });
const orang = (bbox) => ({ class: "person", score: 0.5, bbox });

test("pengendara motor ditandai, bukan dihitung sebagai pejalan kaki", () => {
  /*
    Geometri khas: motor [100,200,120,90], pengendara [120,150,60,120] —
    tubuh atas menonjol di atas motor, pinggul dan kaki di dalamnya.
  */
  const hasil = tandaiPengendara([motor([100, 200, 120, 90]), orang([120, 150, 60, 120])]);
  const p = hasil.find((x) => x.class === "person");
  assert.equal(p.rider, true);
  assert.equal(orangYangDihitung([motor([100, 200, 120, 90]), orang([120, 150, 60, 120])]).length, 0);
});

test("kotak pengendara TIDAK dibuang, hanya ditandai", () => {
  // Operator yang melihat pengendara tanpa kotak akan menyimpulkan deteksi gagal.
  const masuk = [motor([100, 200, 120, 90]), orang([120, 150, 60, 120])];
  assert.equal(tandaiPengendara(masuk).length, 2);
});

test("pejalan kaki jauh dari motor tetap dihitung", () => {
  const hasil = orangYangDihitung([motor([100, 200, 120, 90]), orang([600, 180, 50, 130])]);
  assert.equal(hasil.length, 1);
});

test("pejalan kaki di depan motor terparkir tetap dihitung", () => {
  /*
    Inilah sebabnya ambangnya tidak boleh rendah: orang yang berdiri di depan
    motor memang bersinggungan kotaknya, tetapi hanya sedikit bagian dirinya
    yang berada di dalam kotak motor.
  */
  const m = motor([100, 200, 120, 90]);
  const pejalan = orang([80, 120, 50, 160]);
  assert.ok(bagianDiDalam(pejalan.bbox, m.bbox) < AMBANG_PENGENDARA);
  assert.equal(orangYangDihitung([m, pejalan]).length, 1);
});

test("pengendara sepeda juga ditandai", () => {
  const sepeda = { class: "bicycle", score: 0.5, bbox: [100, 200, 100, 80] };
  const hasil = tandaiPengendara([sepeda, orang([115, 160, 55, 110])]);
  assert.equal(hasil.find((x) => x.class === "person").rider, true);
});

test("mobil TIDAK menandai pengendara", () => {
  /*
    Penumpang mobil praktis tidak pernah terdeteksi sebagai "person" dari
    luar — badan mobil menutupinya. Kalau mobil ikut dimasukkan, pejalan kaki
    yang lewat di depan mobil akan berhenti dihitung.
  */
  const mobil = { class: "car", score: 0.8, bbox: [100, 200, 200, 120] };
  const hasil = orangYangDihitung([mobil, orang([150, 210, 60, 100])]);
  assert.equal(hasil.length, 1);
});

test("dua motor dan dua pengendara: keduanya ditandai", () => {
  const hasil = orangYangDihitung([
    motor([100, 200, 120, 90]), orang([120, 150, 60, 120]),
    motor([400, 200, 120, 90]), orang([420, 150, 60, 120]),
  ]);
  assert.equal(hasil.length, 0);
});

test("satu motor, satu pengendara, satu pejalan kaki", () => {
  const hasil = orangYangDihitung([
    motor([100, 200, 120, 90]),
    orang([120, 150, 60, 120]),
    orang([700, 180, 50, 140]),
  ]);
  assert.equal(hasil.length, 1);
  assert.deepEqual(hasil[0].bbox, [700, 180, 50, 140]);
});

test("tanpa kendaraan sama sekali, semua orang dihitung", () => {
  const hasil = orangYangDihitung([orang([10, 10, 50, 100]), orang([200, 10, 50, 100])]);
  assert.equal(hasil.length, 2);
});

test("daftar kosong atau bukan array tidak melempar", () => {
  for (const buruk of [[], null, undefined, "bukan array", 42]) {
    assert.deepEqual(tandaiPengendara(buruk), []);
  }
});

test("kotak rusak atau luas nol tidak melempar dan tidak dianggap pengendara", () => {
  const hasil = tandaiPengendara([
    motor([100, 200, 120, 90]),
    { class: "person", score: 0.4, bbox: [120, 150, 0, 0] },
    { class: "person", score: 0.4 },
    null,
  ]);
  assert.equal(hasil.filter((p) => p && p.rider).length, 0);
});

test("bagianDiDalam nol saat kotak tidak bersinggungan", () => {
  assert.equal(bagianDiDalam([0, 0, 10, 10], [100, 100, 10, 10]), 0);
});

test("bagianDiDalam satu saat orang sepenuhnya di dalam kendaraan", () => {
  assert.equal(bagianDiDalam([10, 10, 10, 10], [0, 0, 100, 100]), 1);
});

import { buangPengendara } from "../src/core/riderSuppression.js";

test("buangPengendara: pengendara hilang, motornya tetap", () => {
  const hasil = buangPengendara([motor([100, 200, 120, 90]), orang([120, 150, 60, 120])]);
  assert.deepEqual(hasil.map((p) => p.class), ["motorcycle"]);
});

test("buangPengendara: pejalan kaki di samping motor tetap orang", () => {
  const hasil = buangPengendara([motor([100, 200, 120, 90]), orang([400, 150, 50, 140])]);
  assert.deepEqual(hasil.map((p) => p.class).sort(), ["motorcycle", "person"]);
});

test("buangPengendara: tidak membocorkan penanda internal ke hilir", () => {
  const hasil = buangPengendara([orang([10, 10, 40, 100])]);
  assert.equal("rider" in hasil[0], false);
  assert.equal(hasil[0].score, 0.5);
});

test("buangPengendara: masukan kosong atau rusak aman", () => {
  assert.deepEqual(buangPengendara([]), []);
  assert.deepEqual(buangPengendara(null), []);
});

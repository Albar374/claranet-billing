import test from "node:test";
import assert from "node:assert/strict";
import {
  kotakLayak, saringDeteksi, LUAS_MIN_RELATIF, RASIO_MIN_ORANG,
} from "../src/core/detectionQuality.js";

const BIDANG = { frameWidth: 854, frameHeight: 480 };
const orang = (bbox) => ({ class: "person", score: 0.4, bbox });

test("orang berdiri berukuran wajar diterima", () => {
  assert.equal(kotakLayak(orang([100, 100, 60, 150]), BIDANG), true);
});

test("orang kecil di kejauhan tetap diterima", () => {
  /*
    Ini yang dijaga agar TIDAK terbuang. Tujuan filter adalah membuang bercak,
    bukan membuang jarak — orang di ujung halaman memang kecil.
  */
  assert.equal(kotakLayak(orang([400, 200, 14, 34]), BIDANG), true);
});

test("bercak sangat kecil dibuang", () => {
  // 10x10 pada 854x480 hanya 0,024% bidang: pada ukuran itu bayangan, pantulan
  // lampu, dan daun bergerak sama saja bentuknya dengan orang.
  assert.equal(kotakLayak(orang([400, 200, 10, 10]), BIDANG), false);
});

test("ambang luas berada di sekitar 18x18 piksel pada 854x480", () => {
  const luasBidang = 854 * 480;
  const sisi = Math.sqrt(LUAS_MIN_RELATIF * luasBidang);
  assert.ok(sisi > 15 && sisi < 22, "sisi efektif ~18px, dapat " + sisi.toFixed(1));
});

test("kotak orang yang jauh lebih lebar daripada tinggi dibuang", () => {
  // Bayangan memanjang, dua orang menyatu, atau mobil terpotong.
  assert.equal(kotakLayak(orang([100, 200, 200, 40]), BIDANG), false);
});

test("orang membungkuk atau duduk tetap diterima", () => {
  // Batasnya longgar justru untuk kasus ini.
  assert.equal(kotakLayak(orang([100, 200, 80, 60]), BIDANG), true);
  assert.ok(RASIO_MIN_ORANG < 1, "harus mengizinkan lebih lebar daripada tinggi");
});

test("kendaraan TIDAK diperiksa proporsinya", () => {
  // Mobil memang lebar; menerapkan aturan manusia padanya membuang semuanya.
  const mobil = { class: "car", score: 0.8, bbox: [100, 200, 220, 90] };
  assert.equal(kotakLayak(mobil, BIDANG), true);
  const motor = { class: "motorcycle", score: 0.6, bbox: [100, 200, 120, 70] };
  assert.equal(kotakLayak(motor, BIDANG), true);
});

test("tanpa ukuran bidang, pemeriksaan luas dilewati bukan ditolak", () => {
  /*
    Menolak akan mematikan deteksi sepenuhnya pada pemanggil yang tidak
    mengirim ukuran bidang — kerusakan yang jauh lebih besar daripada satu
    bercak yang lolos.
  */
  assert.equal(kotakLayak(orang([400, 200, 10, 25]), {}), true);
  // tetapi aturan proporsi masih berlaku
  assert.equal(kotakLayak(orang([400, 200, 200, 40]), {}), false);
});

test("ukuran bidang bisa diambil dari prediksinya sendiri", () => {
  const p = { class: "person", bbox: [400, 200, 10, 10], frameWidth: 854, frameHeight: 480 };
  assert.equal(kotakLayak(p, {}), false);
});

test("kotak rusak ditolak tanpa melempar", () => {
  for (const buruk of [null, undefined, {}, { bbox: [] }, { bbox: [1, 2] },
    { class: "person", bbox: [0, 0, 0, 0] }, { class: "person", bbox: [0, 0, -5, 10] }]) {
    assert.equal(kotakLayak(buruk, BIDANG), false, JSON.stringify(buruk));
  }
});

test("saringDeteksi menyimpan yang layak dan membuang sisanya", () => {
  const masuk = [
    orang([100, 100, 60, 150]),   // layak
    orang([400, 200, 10, 10]),    // terlalu kecil
    orang([100, 200, 200, 40]),   // terlalu lebar
    { class: "car", score: 0.9, bbox: [10, 10, 200, 90] }, // layak
  ];
  const hasil = saringDeteksi(masuk, BIDANG);
  assert.equal(hasil.length, 2);
  assert.deepEqual(hasil.map((p) => p.class), ["person", "car"]);
});

test("masukan bukan array tidak melempar", () => {
  for (const buruk of [null, undefined, "x", 5, {}]) {
    assert.deepEqual(saringDeteksi(buruk, BIDANG), []);
  }
});

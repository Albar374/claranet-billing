import test from "node:test";
import assert from "node:assert/strict";
import jpeg from "jpeg-js";
import { perbaruiKedip, buatKeadaanKedip, AMBANG_TAHAN, AMBANG_TETANGGA } from "../src/core/flickerSuppression.js";
import { CameraMotionEngine } from "../src/core/motionEngine.js";

function jalankan(pola, frame) {
  const k = buatKeadaanKedip(1);
  for (let i = 0; i < frame; i++) perbaruiKedip(k, Uint8Array.of(pola(i) ? 1 : 0), 1);
  return k;
}

test("blok yang aktif di setiap frame (jam OSD) akhirnya ditahan", () => {
  assert.equal(jalankan(() => true, 40).tertahan[0], 1);
});

test("blok yang dilewati orang beberapa frame tidak pernah ditahan", () => {
  const k = jalankan((i) => i >= 10 && i < 15, 200);
  assert.equal(k.tertahan[0], 0);
});

test("jalan ramai yang aktif separuh waktu tidak ditahan", () => {
  assert.equal(jalankan((i) => i % 2 === 0, 400).tertahan[0], 0);
});

test("blok tertahan pulih sendiri ketika sumbernya berhenti", () => {
  const k = buatKeadaanKedip(1);
  for (let i = 0; i < 60; i++) perbaruiKedip(k, Uint8Array.of(1), 1);
  assert.equal(k.tertahan[0], 1);
  for (let i = 0; i < 30; i++) perbaruiKedip(k, Uint8Array.of(0), 1);
  assert.equal(k.tertahan[0], 0);
});

test("histeresis: skor di antara kedua ambang tidak membuatnya berkedip", () => {
  const k = buatKeadaanKedip(1);
  k.skor[0] = AMBANG_TAHAN - 0.01;
  perbaruiKedip(k, Uint8Array.of(1), 1);
  assert.equal(k.tertahan[0], 1);
  perbaruiKedip(k, Uint8Array.of(0), 1); // turun sedikit, masih di atas ambang lepas
  assert.equal(k.tertahan[0], 1);
});

/* ---- Lewat mesin sungguhan: kasus KANTOR GRAND CH06 ---- */

function frame(w, h, { detik, orang } = {}) {
  const data = Buffer.alloc(w * h * 4);
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const i = (y * w + x) * 4;
    let v = 60 + ((x * 3 + y * 2) % 40);
    /*
      "Jam OSD": angka detik berganti BENTUK tiap frame (0..9), bukan sekadar
      terang/gelap. Pola belang yang bergeser meniru itu — setiap frame
      berbeda dari rata-rata latar, persis seperti angka sungguhan.
    */
    if (x >= w - 40 && x < w - 10 && y >= 10 && y < 34) v = ((x + detik * 7) % 10) < 5 ? 240 : 20;
    if (orang && x >= orang.x && x < orang.x + 40 && y >= 80 && y < 200) v = 230;
    data[i] = data[i + 1] = data[i + 2] = v; data[i + 3] = 255;
  }
  return jpeg.encode({ data, width: w, height: h }, 90).data;
}

test("jam OSD yang berdetak berhenti memicu gerakan, orang yang lewat tetap terdeteksi", () => {
  const e = new CameraMotionEngine("tes-jam-osd");
  const opsi = { sensitivity: 50 };
  const hasil = [];
  for (let d = 0; d < 60; d++) hasil.push(e.processFrame(frame(426, 240, { detik: d }), opsi).motion);
  // Awalnya jam memang terbaca sebagai gerakan — itulah bug-nya...
  assert.equal(hasil.slice(1, 5).every(Boolean), true, "jam OSD harus terbaca gerakan di awal");
  // ...tetapi sesudah ~30 frame ia dikenali sebagai kedip permanen.
  assert.equal(hasil.slice(45).some(Boolean), false, "jam OSD masih memicu gerakan");

  // Orang lewat di tengah gambar sementara jam terus berdetak.
  let terlihat = false;
  for (let d = 60, x = 60; x < 330; d++, x += 40) {
    if (e.processFrame(frame(426, 240, { detik: d, orang: { x } }), opsi).motion) terlihat = true;
  }
  assert.equal(terlihat, true, "orang yang lewat tidak terdeteksi");
});

/* Kisi 3x3: blok tengah = angka detik, sekelilingnya = tepi angka / ruangan. */
function kisi(skorTengah, skorTepi) {
  const k = buatKeadaanKedip(9);
  k.skor.fill(skorTepi); k.skor[4] = skorTengah;
  perbaruiKedip(k, new Uint8Array(9), 3);
  return k;
}

test("tepi angka jam yang sering aktif ikut ditahan bersama intinya", () => {
  const k = kisi(0.99, 0.45);
  assert.equal(k.tertahan[4], 1);
  assert.equal(k.tertahan[0], 1);
  assert.equal(k.tertahan[8], 1);
});

test("tetangga yang jarang aktif tidak ikut ditahan", () => {
  const k = kisi(0.99, AMBANG_TETANGGA - 0.1);
  assert.equal(k.tertahan[4], 1);
  assert.equal(k.tertahan[0], 0);
});

test("aktivitas sedang JAUH dari sumber kedip tetap terdeteksi (orang di meja, 0,37)", () => {
  /*
    Geometri TERUKUR di KANTOR GRAND CH01 (kisi 72x40 pada 854x470): jam di
    blok (68,0) skor 0,98; orang di meja di blok (33,5) skor 0,37.
  */
  const cols = 72, k = buatKeadaanKedip(cols * 40);
  k.skor[0 * cols + 68] = 0.98;
  k.skor[5 * cols + 33] = 0.37;
  perbaruiKedip(k, new Uint8Array(k.skor.length), cols);
  assert.equal(k.tertahan[0 * cols + 68], 1);
  assert.equal(k.tertahan[5 * cols + 33], 0);
});

test("tanpa inti, tidak ada tetangga yang ditahan berapa pun skornya", () => {
  // Di tengah gambar (kisi 40x20, baris 9-11), bukan di pita tepi OSD.
  const cols = 40, k = buatKeadaanKedip(cols * 20);
  for (let y = 9; y <= 11; y++) for (let x = 19; x <= 21; x++) k.skor[y * cols + x] = 0.7;
  perbaruiKedip(k, new Uint8Array(k.skor.length), cols);
  assert.equal([...k.tertahan].some(Boolean), false);
});

import { JANGKAU_PITA, AMBANG_PITA } from "../src/core/flickerSuppression.js";

/* Kisi 40x20: baris 0 = baris jam OSD di tepi atas. */
function kisiOsd() {
  const cols = 40, rows = 20, k = buatKeadaanKedip(cols * rows);
  return { k, cols, rows, i: (x, y) => y * cols + x };
}

test("angka menit di baris yang sama dengan angka detik ikut ditahan", () => {
  const { k, cols, i } = kisiOsd();
  k.skor[i(38, 0)] = 0.99;          // angka detik (inti)
  k.skor[i(34, 0)] = 0.06;          // angka menit: jarang berubah, tapi pernah
  perbaruiKedip(k, new Uint8Array(k.skor.length), cols);
  assert.equal(k.tertahan[i(34, 0)], 1);
});

test("angka menit yang baru berganti setelah semenit diam tetap ditahan (frame 137/197 CH02)", () => {
  const { k, cols, i } = kisiOsd();
  k.skor[i(38, 0)] = 0.99;
  k.skor[i(34, 0)] = 0.05 * 0.95 ** 60; // ~0,002: aktif sekali, semenit lalu
  perbaruiKedip(k, new Uint8Array(k.skor.length), cols);
  assert.equal(k.tertahan[i(34, 0)], 1);
});

test("angka detik yang hanya mencapai 0,76 di tepi tetap menjadi inti (CH02)", () => {
  const { k, cols, i } = kisiOsd();
  k.skor[i(38, 1)] = 0.76;
  perbaruiKedip(k, new Uint8Array(k.skor.length), cols);
  assert.equal(k.tertahan[i(38, 1)], 1);
  assert.equal(k.tertahan[i(30, 1)], 1, "pitanya ikut terbentuk");
});

test("skor yang sama di TENGAH gambar bukan inti", () => {
  const { k, cols, i } = kisiOsd();
  k.skor[i(20, 10)] = 0.76;
  perbaruiKedip(k, new Uint8Array(k.skor.length), cols);
  assert.equal(k.tertahan[i(20, 10)], 0);
});

test("pita hanya menjangkau baris jam, bukan gambar di bawahnya", () => {
  const { k, cols, i } = kisiOsd();
  k.skor[i(38, 0)] = 0.99;
  k.skor[i(34, 4)] = 0.3;           // orang lewat, 4 baris di bawah jam
  perbaruiKedip(k, new Uint8Array(k.skor.length), cols);
  assert.equal(k.tertahan[i(34, 4)], 0);
});

test("pita tidak melampaui jangkauannya", () => {
  const { k, cols, i } = kisiOsd();
  k.skor[i(38, 0)] = 0.99;
  k.skor[i(38 - JANGKAU_PITA - 1, 0)] = 0.3;
  perbaruiKedip(k, new Uint8Array(k.skor.length), cols);
  assert.equal(k.tertahan[i(38 - JANGKAU_PITA - 1, 0)], 0);
});

test("inti di TENGAH gambar (layar TV) tidak membentuk pita", () => {
  const { k, cols, i } = kisiOsd();
  k.skor[i(20, 10)] = 0.99;         // layar di tengah
  k.skor[i(14, 10)] = AMBANG_PITA + 0.05; // orang lewat di depan layar, 6 blok dari inti
  perbaruiKedip(k, new Uint8Array(k.skor.length), cols);
  assert.equal(k.tertahan[i(20, 10)], 1);
  assert.equal(k.tertahan[i(14, 10)], 0);
});

test("jam di tepi BAWAH juga dikenali", () => {
  const { k, cols, rows, i } = kisiOsd();
  k.skor[i(5, rows - 1)] = 0.99;
  k.skor[i(9, rows - 1)] = 0.05;
  perbaruiKedip(k, new Uint8Array(k.skor.length), cols);
  assert.equal(k.tertahan[i(9, rows - 1)], 1);
});

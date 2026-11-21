import test from "node:test";
import assert from "node:assert/strict";
import { hitungUkuranKolam } from "../src/core/aiDetector.js";

/*
  Satu inferensi terukur 109 ms di VPS produksi, jadi tiap worker memakan
  kurang-lebih satu inti penuh saat bekerja. Mesin itu juga menjalankan
  transcode aliran untuk setiap kamera yang dideteksi plus 16 aplikasi pm2
  lain, jadi aturan ini menjaga agar inferensi tidak pernah memakan semuanya.
*/
test("menyisakan mayoritas inti untuk ffmpeg", () => {
  assert.equal(hitungUkuranKolam(8), 2, "8 inti -> 2 worker, 6 sisanya untuk aliran");
  assert.equal(hitungUkuranKolam(16), 4);
  assert.equal(hitungUkuranKolam(4), 1);
});

test("tidak pernah melebihi 4 walau intinya banyak", () => {
  // Di atas ini, keuntungannya kalah oleh biaya memori tiap worker (~400 MB).
  assert.equal(hitungUkuranKolam(64), 4);
  assert.equal(hitungUkuranKolam(128), 4);
});

test("mesin kecil tetap dapat satu worker, bukan nol", () => {
  // Nol worker berarti deteksi mati total tanpa ada yang memintanya.
  for (const inti of [1, 2, 3]) assert.equal(hitungUkuranKolam(inti), 1, String(inti));
});

test("AI_WORKERS yang sah menang atas penurunan otomatis", () => {
  assert.equal(hitungUkuranKolam(8, "6"), 6);
  assert.equal(hitungUkuranKolam(8, 1), 1);
  assert.equal(hitungUkuranKolam(64, 2), 2);
});

test("AI_WORKERS yang tidak masuk akal diabaikan, tidak dituruti", () => {
  for (const buruk of [0, -3, 17, 99, "banyak", "", null, undefined, 2.5, NaN]) {
    assert.equal(hitungUkuranKolam(8, buruk), 2, String(buruk));
  }
});

test("jumlah inti yang rusak tidak membuat kolam nol", () => {
  for (const buruk of [0, -1, NaN, undefined, null, "delapan"]) {
    assert.equal(hitungUkuranKolam(buruk), 1, String(buruk));
  }
});

import test from "node:test";
import assert from "node:assert/strict";
import fs from "node:fs";
import { ambilDariAntrean, MAKS_UMUR_ANTRE_MS } from "../src/core/inferenceQueue.js";

test("tugas segar diambil urut kedatangan", () => {
  const q = [{ id: 1, dibuatPada: 1000 }, { id: 2, dibuatPada: 1100 }];
  assert.equal(ambilDariAntrean(q, 1200).berikut.id, 1);
  assert.equal(ambilDariAntrean(q, 1200).berikut.id, 2);
  assert.equal(ambilDariAntrean(q, 1200).berikut, null);
});

test("tugas yang terlalu lama menunggu dibuang, bukan diproses", () => {
  const q = [{ id: 1, dibuatPada: 0 }, { id: 2, dibuatPada: 0 }, { id: 3, dibuatPada: 1000 }];
  const r = ambilDariAntrean(q, MAKS_UMUR_ANTRE_MS + 1);
  assert.deepEqual(r.basi.map((x) => x.id), [1, 2]);
  assert.equal(r.berikut.id, 3);
  assert.equal(q.length, 0);
});

test("tepat di batas umur masih diproses", () => {
  const r = ambilDariAntrean([{ id: 1, dibuatPada: 0 }], MAKS_UMUR_ANTRE_MS);
  assert.equal(r.berikut.id, 1);
});

test("antrean kosong aman", () => {
  assert.deepEqual(ambilDariAntrean([], 5), { berikut: null, basi: [] });
});

/* Sambungan di aiDetector (worker tidak bisa dijalankan di tes tanpa model). */
const src = fs.readFileSync(new URL("../src/core/aiDetector.js", import.meta.url), "utf8");

test("worker yang mati melepas seluruh antrean, supaya tidak ada kamera yang macet 'aiBusy' selamanya", () => {
  const exit = src.slice(src.indexOf("w.on('exit'"), src.indexOf("pool.push(slot);"));
  assert.match(exit, /antrean\.splice\(0\)/);
});

test("slot yang selesai langsung melayani antrean", () => {
  assert.match(src, /function bebaskan\(slot\)[\s\S]*ambilDariAntrean\(antrean, Date\.now\(\)\)/);
  const pesan = src.slice(src.indexOf("w.on('message'"), src.indexOf("w.on('error'"));
  assert.match(pesan, /bebaskan\(slot\)/);
});

test("antrean dibatasi; selebihnya tetap dibuang seperti dulu", () => {
  assert.match(src, /if \(antrean\.length >= MAKS_ANTREAN\) return resolve\(null\);/);
});

import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { byteKurangDisk } from "../src/services/recordingService.js";

const GB = 1024 ** 3;

test("sisa disk di atas batas: tidak ada yang dihapus", () => {
  assert.equal(byteKurangDisk(25 * GB, 10 * GB), 0);
  assert.equal(byteKurangDisk(10 * GB, 10 * GB), 0);
});

test("sisa disk di bawah batas: hapus selisihnya", () => {
  assert.equal(byteKurangDisk(6.5 * GB, 10 * GB), 3.5 * GB);
  assert.equal(byteKurangDisk(0, 10 * GB), 10 * GB);
});

test("statfs gagal: jangan menghapus berdasarkan angka palsu", () => {
  assert.equal(byteKurangDisk(NaN, 10 * GB), 0);
  assert.equal(byteKurangDisk(undefined, 10 * GB), 0);
});

test("loop pembersih memakai kekurangan disk, bukan hanya kuota", () => {
  const src = readFileSync(new URL("../src/services/recordingService.js", import.meta.url), "utf8");
  assert.match(src, /isOverQuota = totalSize > maxSizeBytes \|\| freedBytes < kurangDisk/);
});

test("kuota/disk menghapus segmen sebelum event", () => {
  const src = readFileSync(new URL("../src/services/recordingService.js", import.meta.url), "utf8");
  assert.match(src, /\(a\.type === "event"\) - \(b\.type === "event"\) \|\| a\.time - b\.time/);
  const urut = [
    { type: "event", time: 1 }, { type: "segment", time: 5 }, { type: "segment", time: 2 },
  ].sort((a, b) => (a.type === "event") - (b.type === "event") || a.time - b.time);
  assert.deepEqual(urut.map((f) => f.type + f.time), ["segment2", "segment5", "event1"]);
});

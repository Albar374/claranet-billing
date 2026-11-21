import { strict as assert } from "node:assert";
import { test } from "node:test";
import { GROUP_GRID_SIZES, normalizeGridSize } from "../src/core/groupStore.js";

/**
 * Penjaga ukuran grid per grup.
 *
 * Nilai ini datang lewat API dan menentukan berapa kamera dirender sekaligus.
 * Angka yang tidak masuk akal — 0, 99, "banyak" — tidak boleh sampai ke
 * frontend: grid 99x99 berarti mencoba mendekode ribuan aliran sekaligus.
 */

test("menerima ukuran yang memang tersedia di UI", () => {
  for (const n of GROUP_GRID_SIZES) {
    assert.equal(normalizeGridSize(n), n);
  }
});

test("menerima angka dalam bentuk teks", () => {
  // Formulir HTML selalu mengirim teks, bahkan untuk input bertipe number.
  assert.equal(normalizeGridSize("4"), 4);
});

test("null berarti ikut pilihan pengguna, bukan dipaksa ke satu angka", () => {
  /*
    Tiap lokasi punya jumlah kamera berbeda. Memaksa bawaan membuat grup
    berisi 4 kamera tampil di petak 6x6 yang kosong melompong.
  */
  assert.equal(normalizeGridSize(null), null);
  assert.equal(normalizeGridSize(undefined), null);
  assert.equal(normalizeGridSize(""), null);
});

test("menolak angka di luar daftar", () => {
  for (const jahat of [0, 1, 5, 7, 99, -3, 2.5]) {
    assert.equal(normalizeGridSize(jahat), null, "seharusnya ditolak: " + jahat);
  }
});

test("menolak masukan yang bukan angka", () => {
  for (const jahat of ["banyak", {}, [], true, NaN, Infinity]) {
    assert.equal(normalizeGridSize(jahat), null, "seharusnya ditolak: " + String(jahat));
  }
});

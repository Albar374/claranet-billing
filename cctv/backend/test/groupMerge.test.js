import { strict as assert } from "node:assert";
import { test } from "node:test";
import { mergeGroups } from "../src/core/groupStore.js";

/**
 * Penjaga penggabungan daftar grup.
 *
 * Kegagalan yang diperbaiki: daftar grup diturunkan murni dari `site` pada
 * kamera, sehingga grup yang BARU DIBUAT — dan memang belum berisi kamera —
 * langsung lenyap. Akibatnya alur "buat grup lalu pindahkan kamera ke sana"
 * tidak mungkin dilakukan sama sekali.
 */

const kamera = (site) => ({ site });

test("grup yang baru dibuat tetap muncul walau belum berisi kamera", () => {
  const hasil = mergeGroups([], [{ name: "Gudang Baru", gridProfile: "sub", singleProfile: "main" }]);
  assert.equal(hasil.length, 1);
  assert.equal(hasil[0].name, "Gudang Baru");
  assert.equal(hasil[0].cameraCount, 0);
});

test("grup yang dipakai kamera tetap muncul walau setelannya belum disimpan", () => {
  const hasil = mergeGroups([kamera("Kantor"), kamera("Kantor")], []);
  assert.equal(hasil[0].name, "Kantor");
  assert.equal(hasil[0].cameraCount, 2);
  // Belum pernah diatur: harus memakai bawaan, bukan undefined.
  assert.equal(hasil[0].gridProfile, "sub");
  assert.equal(hasil[0].singleProfile, "main");
});

test("setelan tersimpan menang atas bawaan, tanpa menghilangkan jumlah kamera", () => {
  const hasil = mergeGroups(
    [kamera("Kantor")],
    [{ name: "Kantor", gridProfile: "main", singleProfile: "main", gridSize: 4 }],
  );
  assert.equal(hasil[0].gridProfile, "main");
  assert.equal(hasil[0].gridSize, 4);
  assert.equal(hasil[0].cameraCount, 1);
});

test("kamera tanpa site masuk ke Default, bukan hilang", () => {
  /*
    Kamera yang site-nya kosong tetap harus bisa ditemukan di suatu tempat;
    kalau tidak, ia lenyap dari seluruh tampilan berbasis grup.
  */
  const hasil = mergeGroups([kamera(""), kamera(null), kamera("   "), {}], []);
  assert.equal(hasil.length, 1);
  assert.equal(hasil[0].name, "Default");
  assert.equal(hasil[0].cameraCount, 4);
});

test("nama grup dirapikan spasinya agar tidak terpecah dua", () => {
  // "Kantor" dan "Kantor " harus dianggap grup yang sama.
  const hasil = mergeGroups([kamera("Kantor"), kamera("Kantor ")], [{ name: " Kantor" }]);
  assert.equal(hasil.length, 1);
  assert.equal(hasil[0].cameraCount, 2);
});

test("daftar diurutkan menurut nama", () => {
  const hasil = mergeGroups([kamera("Zona B"), kamera("Aula")], [{ name: "Mess" }]);
  assert.deepEqual(hasil.map((g) => g.name), ["Aula", "Mess", "Zona B"]);
});

test("masukan yang cacat tidak meledak", () => {
  assert.deepEqual(mergeGroups(null, null), []);
  assert.deepEqual(mergeGroups(undefined, undefined), []);
  // Grup tersimpan tanpa nama diabaikan, bukan bikin grup bernama kosong.
  assert.deepEqual(mergeGroups([], [{ name: "" }, { name: "   " }, {}]), []);
});

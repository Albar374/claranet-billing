import { strict as assert } from "node:assert";
import { test } from "node:test";
import { needsBackgroundStream, planBackgroundStreams } from "../src/core/backgroundStream.js";

/**
 * Penjaga syarat pekerja latar.
 *
 * Yang dulu terjadi: syaratnya hanya melihat `enableRecording` dan
 * `enableNotifications`, tidak pernah `enableSmartDetection`. Menyalakan
 * "Smart Detection" pada formulir karena itu tidak membuat apa pun berjalan —
 * aliran hanya terbuka selama ada orang menonton kamera itu, lalu berhenti.
 *
 * Kegagalannya tidak berbunyi apa pun: tidak ada galat, tidak ada log, hanya
 * angka yang selamanya nol. Karena itu aturannya diuji satu per satu.
 */

function camera(overrides = {}) {
  return {
    enabled: true,
    enableSmartDetection: undefined,
    enableRecording: false,
    enableNotifications: false,
    detectionModes: ["pixel", "human"],
    ...overrides,
  };
}

test("menyalakan Smart Detection saja sudah cukup", () => {
  assert.equal(
    needsBackgroundStream(camera({ enableSmartDetection: true })),
    true,
    "inilah kegagalan aslinya: sakelar Smart Detection tidak diperhatikan",
  );
});

test("kamera yang dimatikan tidak pernah dijaga", () => {
  assert.equal(needsBackgroundStream(camera({ enabled: false, enableSmartDetection: true })), false);
  assert.equal(needsBackgroundStream(camera({ enabled: false, enableRecording: true })), false);
});

test("Smart Detection yang dimatikan secara tegas mengalahkan perekaman", () => {
  /*
    Bila pengguna secara tegas mematikan Smart Detection, itu yang berlaku —
    meski perekaman menyala. Aturan ini disamakan dengan formulir kamera supaya
    apa yang terlihat di layar dan apa yang berjalan di server tidak berbeda.
  */
  assert.equal(
    needsBackgroundStream(camera({ enableSmartDetection: false, enableNotifications: true })),
    false,
  );
});

test("perekaman menjaga aliran walau tidak ada mode objek", () => {
  // Perekaman butuh aliran hidup untuk dirinya sendiri, bukan untuk deteksi.
  assert.equal(
    needsBackgroundStream(camera({ enableRecording: true, detectionModes: ["pixel"] })),
    true,
  );
});

test("deteksi gerak piksel saja TIDAK menjaga aliran", () => {
  /*
    Menjaga belasan aliran hidup untuk kamera yang hanya memakai deteksi gerak
    piksel berarti membayar penuh biaya dekode tanpa satu pun hasil yang
    memerlukannya.
  */
  assert.equal(
    needsBackgroundStream(camera({ enableSmartDetection: true, detectionModes: ["pixel"] })),
    false,
  );
});

test("tiap mode objek menjaga aliran", () => {
  for (const mode of ["human", "vehicle", "object", "pet", "face"]) {
    assert.equal(
      needsBackgroundStream(camera({ enableSmartDetection: true, detectionModes: [mode] })),
      true,
      "mode " + mode + " seharusnya menjaga aliran tetap hidup",
    );
  }
});

test("aturan lama tetap berlaku bila Smart Detection belum pernah diatur", () => {
  assert.equal(needsBackgroundStream(camera({ enableNotifications: true })), true);
  assert.equal(needsBackgroundStream(camera({ enableRecording: true })), true);
  assert.equal(needsBackgroundStream(camera()), false);
});

test("data kamera yang cacat tidak meledak", () => {
  assert.equal(needsBackgroundStream(null), false);
  assert.equal(needsBackgroundStream(undefined), false);
  assert.equal(needsBackgroundStream({ enabled: true, enableSmartDetection: true, detectionModes: null }), false);
});

test("rencana memasukkan kamera yang tidak lagi perlu ke daftar lepas", () => {
  /*
    Inilah kebocoran yang diperbaiki: penanda keepAlive dulu hanya pernah
    dipasang. Kamera yang deteksinya kemudian dimatikan tetap menjalankan
    ffmpeg selamanya karena tidak ada yang melepas penandanya.
  */
  const { jaga, lepas } = planBackgroundStreams([
    { id: "a", enabled: true, enableSmartDetection: true, detectionModes: ["human"] },
    { id: "b", enabled: true, enableSmartDetection: false, detectionModes: ["human"] },
    { id: "c", enabled: false, enableSmartDetection: true, detectionModes: ["human"] },
  ]);
  assert.deepEqual(jaga, ["a"]);
  assert.deepEqual(lepas, ["b", "c"], "kamera yang tidak perlu WAJIB masuk daftar lepas");
});

test("rencana tidak meledak untuk masukan yang cacat", () => {
  assert.deepEqual(planBackgroundStreams(null), { jaga: [], lepas: [] });
  assert.deepEqual(planBackgroundStreams([null, {}]), { jaga: [], lepas: [] });
});

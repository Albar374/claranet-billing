import test from "node:test";
import assert from "node:assert/strict";
import {
  DEFAULT_MATCH_THRESHOLD,
  descriptorDistance,
  distanceToPerson,
  matchFace,
  matchFaces,
  normalizeDescriptor,
} from "../src/core/faceMatching.js";

/** Descriptor 128 dimensi yang seluruh nilainya sama — cukup untuk menguji jarak. */
const flat = (value) => Array.from({ length: 128 }, () => value);

/** Descriptor yang berjarak tepat `d` dari `flat(base)`. */
function atDistance(base, d) {
  // Menggeser satu dimensi sebesar d menghasilkan jarak Euclidean tepat d.
  const v = flat(base);
  v[0] += d;
  return v;
}

test("jarak descriptor", () => {
  assert.equal(descriptorDistance(flat(0), flat(0)), 0);
  assert.ok(Math.abs(descriptorDistance(flat(0), atDistance(0, 0.5)) - 0.5) < 1e-9);
  // Panjang berbeda tidak bisa dibandingkan; jangan diam-diam menganggap cocok.
  assert.equal(descriptorDistance([1, 2], [1, 2, 3]), Infinity);
  assert.equal(descriptorDistance(null, flat(0)), Infinity);
});

test("orang dengan beberapa foto dinilai dari yang paling cocok", () => {
  /* Satu orang bisa didaftarkan dengan beberapa foto: lurus, menyamping,
     berkacamata. Satu foto yang cocok sudah cukup — memakai rata-rata akan
     membuat foto yang kurang mirip menghukum yang sudah cocok. */
  const person = {
    id: "p1",
    name: "Budi",
    descriptors: [atDistance(0, 1.2), atDistance(0, 0.2)],
  };
  assert.ok(Math.abs(distanceToPerson(flat(0), person) - 0.2) < 1e-9);
  assert.equal(distanceToPerson(flat(0), { descriptors: [] }), Infinity);
});

test("wajah yang cukup dekat dikenali, yang jauh tidak", () => {
  const people = [{ id: "p1", name: "Budi", descriptors: [flat(0)] }];

  const near = matchFace(atDistance(0, 0.3), people);
  assert.equal(near.personId, "p1");
  assert.equal(near.name, "Budi");
  assert.ok(near.confidence > 0 && near.confidence <= 1);

  /* Lebih jauh dari ambang -> null, BUKAN tebakan terbaik. Menampilkan nama
     yang salah pada rekaman pengawasan lebih berbahaya daripada menampilkan
     "tidak dikenal". */
  assert.equal(matchFace(atDistance(0, DEFAULT_MATCH_THRESHOLD + 0.1), people), null);
  assert.equal(matchFace(flat(0), []), null);
});

test("yang dipilih adalah orang terdekat, bukan yang pertama cocok", () => {
  const people = [
    { id: "jauh", name: "Jauh", descriptors: [atDistance(0, 0.5)] },
    { id: "dekat", name: "Dekat", descriptors: [atDistance(0, 0.1)] },
  ];
  assert.equal(matchFace(flat(0), people).personId, "dekat");
});

test("satu orang tidak muncul dua kali dalam satu frame", () => {
  /* Dua wajah yang sama-sama paling mirip ke orang yang sama: hanya yang
     paling dekat diberi nama. Tanpa aturan ini, dua bersaudara bisa dilaporkan
     sebagai orang yang sama, dua kali. */
  const people = [{ id: "p1", name: "Budi", descriptors: [flat(0)] }];
  const faces = [
    { descriptor: atDistance(0, 0.4) },  // agak mirip
    { descriptor: atDistance(0, 0.1) },  // lebih mirip
  ];
  const result = matchFaces(faces, people);
  assert.equal(result[0].match, null, "yang kurang dekat harus jadi tidak dikenal");
  assert.equal(result[1].match.personId, "p1");
});

test("wajah tak dikenal tetap dikembalikan, hanya tanpa nama", () => {
  /* Wajah yang tidak terdaftar tetap penting: jumlah wajah adalah hasil Face
     Detection, terlepas dari apakah orangnya dikenali. */
  const faces = [{ descriptor: atDistance(0, 5), box: [1, 2, 3, 4] }];
  const result = matchFaces(faces, [{ id: "p1", name: "Budi", descriptors: [flat(0)] }]);
  assert.equal(result.length, 1);
  assert.equal(result[0].match, null);
  assert.deepEqual(result[0].box, [1, 2, 3, 4], "data wajah lainnya tidak boleh hilang");
});

test("ambang yang lebih ketat menolak kecocokan yang tadinya diterima", () => {
  const people = [{ id: "p1", name: "Budi", descriptors: [flat(0)] }];
  const face = atDistance(0, 0.5);
  assert.ok(matchFace(face, people, 0.6), "longgar: diterima");
  assert.equal(matchFace(face, people, 0.3), null, "ketat: ditolak");
});

test("descriptor dari model dirapikan, yang cacat ditolak", () => {
  assert.deepEqual(normalizeDescriptor(new Float32Array([1, 2, 3])), [1, 2, 3]);
  assert.deepEqual(normalizeDescriptor([0.5, -0.5]), [0.5, -0.5]);
  assert.equal(normalizeDescriptor([]), null);
  assert.equal(normalizeDescriptor(null), null);
  // NaN akan merusak semua perhitungan jarak setelahnya.
  assert.equal(normalizeDescriptor([1, NaN, 3]), null);
});

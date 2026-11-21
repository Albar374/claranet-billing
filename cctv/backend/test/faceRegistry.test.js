import { strict as assert } from "node:assert";
import { test } from "node:test";
import fs from "node:fs/promises";
import os from "node:os";
import path from "node:path";

/**
 * Penjaga kebocoran ciri wajah.
 *
 * Ciri wajah adalah 128 angka hasil pengukuran wajah seseorang. Tidak ada
 * gunanya di peramban, dan lebih baik tidak beredar. Yang dulu terjadi:
 * `listPeople` membuangnya dengan rapi, tetapi jalur TULIS mengembalikan objek
 * mentah — sehingga ciri itu terkirim tepat setelah pendaftaran, sementara
 * daftar yang dibaca sesudahnya bersih dan tampak benar.
 *
 * Karena itu pengujian di sini memeriksa SETIAP jalur yang mengembalikan orang,
 * bukan hanya jalur baca.
 */

const dataDir = await fs.mkdtemp(path.join(os.tmpdir(), "faces-test-"));
process.env.DATA_DIR = dataDir;

const {
  addSample, deletePerson, listPeople, publicPerson, upsertPerson,
} = await import("../src/services/faceRegistry.js");

/** Ciri wajah palsu yang sah bentuknya: 128 angka. */
function descriptor(seed) {
  return Array.from({ length: 128 }, (_, i) => Math.sin(seed + i) * 0.5);
}

/** Apakah sebuah objek membawa ciri wajah, dengan nama bidang apa pun. */
function leaksDescriptor(value) {
  const json = JSON.stringify(value);
  return /"descriptors?"\s*:/.test(json);
}

test("publicPerson membuang ciri wajah dan menghitung jumlah contoh", () => {
  const shaped = publicPerson({
    id: "p1",
    name: "Budi",
    note: "Satpam",
    descriptors: [descriptor(1), descriptor(2)],
    createdAt: "2026-09-26T00:00:00.000Z",
    updatedAt: "2026-09-26T00:00:00.000Z",
  });
  assert.equal(shaped.sampleCount, 2);
  assert.equal(leaksDescriptor(shaped), false);
  assert.equal(shaped.name, "Budi");
});

test("publicPerson tidak meledak untuk orang tanpa bidang descriptors", () => {
  const shaped = publicPerson({ id: "p2", name: "Tanpa Contoh" });
  assert.equal(shaped.sampleCount, 0);
});

test("pendaftaran mengembalikan jumlah contoh, bukan ciri wajahnya", async () => {
  const created = await upsertPerson({
    name: "Citra",
    note: "Resepsionis",
    descriptors: [descriptor(3)],
  });

  assert.equal(
    leaksDescriptor(created),
    false,
    "POST /api/faces membocorkan ciri wajah ke peramban",
  );
  assert.equal(created.sampleCount, 1, "jumlah contoh harus ikut, agar UI tidak menulis 0");
  assert.ok(created.id);

  await deletePerson(created.id);
});

test("penambahan contoh juga tidak membocorkan ciri wajah", async () => {
  const created = await upsertPerson({ name: "Dedi", descriptors: [descriptor(4)] });
  const updated = await addSample(created.id, descriptor(5));

  assert.equal(
    leaksDescriptor(updated),
    false,
    "POST /api/faces/:id/samples membocorkan ciri wajah ke peramban",
  );
  assert.equal(updated.sampleCount, 2, "contoh kedua harus terhitung");

  await deletePerson(created.id);
});

test("penyuntingan nama mempertahankan contoh yang sudah ada tanpa membocorkannya", async () => {
  const created = await upsertPerson({ name: "Eka", descriptors: [descriptor(6)] });
  const renamed = await upsertPerson({ name: "Eka Putri" }, created.id);

  assert.equal(renamed.name, "Eka Putri");
  assert.equal(renamed.sampleCount, 1, "contoh lama tidak boleh hilang saat nama diubah");
  assert.equal(leaksDescriptor(renamed), false, "PUT /api/faces/:id membocorkan ciri wajah");

  await deletePerson(created.id);
});

test("daftar yang dibaca peramban tidak pernah membawa ciri wajah", async () => {
  const created = await upsertPerson({ name: "Fajar", descriptors: [descriptor(7)] });
  const list = await listPeople();

  assert.equal(leaksDescriptor(list), false, "GET /api/faces membocorkan ciri wajah");
  assert.equal(list.find((p) => p.id === created.id)?.sampleCount, 1);

  await deletePerson(created.id);
});

test("pencocokan internal tetap mendapat ciri wajahnya", async () => {
  const created = await upsertPerson({ name: "Gita", descriptors: [descriptor(8)] });
  const internal = await listPeople({ withDescriptors: true });

  const person = internal.find((p) => p.id === created.id);
  assert.ok(
    Array.isArray(person?.descriptors) && person.descriptors.length === 1,
    "tanpa ciri wajah, pengenalan tidak bisa bekerja sama sekali",
  );

  await deletePerson(created.id);
});

test("orang tanpa contoh wajah ditolak, bukan disimpan diam-diam", async () => {
  await assert.rejects(
    () => upsertPerson({ name: "Tanpa Foto", descriptors: [] }),
    /contoh wajah/i,
  );
});

test("nama kosong ditolak", async () => {
  await assert.rejects(() => upsertPerson({ name: "   ", descriptors: [descriptor(9)] }), /nama/i);
});

test.after(async () => {
  await fs.rm(dataDir, { recursive: true, force: true });
});

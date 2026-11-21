import test from "node:test";
import assert from "node:assert/strict";
import fs from "node:fs";
import { pilihAlasan, perluDinaikkan, peringkatAlasan } from "../src/core/eventReason.js";

const SEMUA = ["pixel", "human", "pet", "vehicle"];
const p = (c) => ({ class: c, score: 0.8, bbox: [0, 0, 10, 10] });

test("tanpa deteksi AI: gerak piksel, bila mode pixel aktif", () => {
  assert.deepEqual(pilihAlasan(null, ["pixel"]), { shouldTrigger: true, reason: "motion" });
  assert.deepEqual(pilihAlasan([], ["human"]), { shouldTrigger: false, reason: "motion" });
});

test("orang di mode human menjadi 'person'", () => {
  assert.deepEqual(pilihAlasan([p("person")], ["human"]), { shouldTrigger: true, reason: "person" });
});

test("orang menang walau kendaraan ada di depannya dalam daftar", () => {
  assert.equal(pilihAlasan([p("motorcycle"), p("person")], SEMUA).reason, "person");
});

test("kelas yang tidak diminta mode tidak memicu, kecuali sebagai gerak piksel", () => {
  assert.deepEqual(pilihAlasan([p("car")], ["human"]), { shouldTrigger: false, reason: "motion" });
  assert.deepEqual(pilihAlasan([p("car")], ["pixel", "human"]), { shouldTrigger: true, reason: "motion" });
  assert.deepEqual(pilihAlasan([p("car")], ["vehicle"]), { shouldTrigger: true, reason: "car" });
  assert.deepEqual(pilihAlasan([p("dog")], ["pet"]), { shouldTrigger: true, reason: "dog" });
});

test("event 'motion' dinaikkan ke 'person', tidak sebaliknya", () => {
  assert.equal(perluDinaikkan("motion", "person"), true);
  assert.equal(perluDinaikkan("motion", "car"), true);
  assert.equal(perluDinaikkan("car", "person"), true);
  assert.equal(perluDinaikkan("person", "motion"), false);
  assert.equal(perluDinaikkan("person", "person"), false);
  assert.equal(perluDinaikkan("person", "car"), false);
  assert.equal(perluDinaikkan(undefined, "person"), true);
});

test("tipe tak dikenal setara gerak", () => {
  assert.equal(peringkatAlasan("sound"), peringkatAlasan("motion"));
});

/* Sambungan di streamManager (impor modulnya menyalakan mesin aliran). */
const src = fs.readFileSync(new URL("../src/stream/streamManager.js", import.meta.url), "utf8");
const awal = src.indexOf("async function handleMotionDetected");
const fn = src.slice(awal, src.indexOf("\n}\n", awal));

test("alasan event dipilih lewat pilihAlasan", () => {
  assert.match(fn, /const \{ shouldTrigger, reason \} = pilihAlasan\(predictions, modes\);/);
});

test("event aktif dinaikkan, bukan hanya diperpanjang", () => {
  const ext = fn.slice(fn.indexOf("// Extend the existing event"), fn.indexOf("// Trigger a NEW event"));
  assert.match(ext, /if \(perluDinaikkan\(active\.reason, reason\)\)/);
  assert.match(ext, /naikkanEvent\(active\.eventId, reason, naik\)/);
  assert.match(ext, /if \(active\.eventId === "pending"\) active\.naikTertunda = naik;/);
});

test("event baru mencatat alasannya, dan kenaikan yang tertunda dijalankan", () => {
  assert.match(fn, /activeMotionEvents\.set\(camera\.id, \{ eventId: "pending", lastMotionAt: now, startedAt: now, reason \}\)/);
  assert.match(fn, /if \(active\.naikTertunda\) \{[\s\S]*await naikkanEvent\(newEvent\.id, r, naik\);/);
});

const rec = fs.readFileSync(new URL("../src/services/recordingService.js", import.meta.url), "utf8");

test("kenaikan menulis ulang tipe, skor, dan snapshot event yang sama", () => {
  const i = rec.indexOf("export async function naikkanEvent");
  const f = rec.slice(i, rec.indexOf("\n}\n", i));
  assert.match(f, /evt\.type = type;/);
  assert.match(f, /evt\.score = hitungSkor\(type, predictions\);/);
  assert.match(f, /tulisSnapshot\(snapshotFile, snapshotBuffer, camera, predictions, null, eventId\)/);
  assert.match(f, /`\$\{eventId\}\.jpg`/);
});

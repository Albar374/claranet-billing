import test from "node:test";
import assert from "node:assert/strict";
import {
  classifyDetection,
  isWantedByModes,
  normalizeDetectionModes,
  summarizeDetections,
} from "../src/core/detectionTaxonomy.js";
import { createTracker, iou, centroidOf } from "../src/core/objectTracker.js";
import {
  applyCrossing,
  createCounters,
  createLineCounter,
  normalizeCountingLine,
  sideOf,
} from "../src/core/countingLine.js";

// ─────────────────────────── Taksonomi ───────────────────────────

test("kelas COCO digolongkan ke kategori pengawasan", () => {
  assert.deepEqual(classifyDetection({ class: "person" }), { category: "human", subtype: null });
  assert.deepEqual(classifyDetection({ class: "car" }), { category: "vehicle", subtype: "car" });
  assert.deepEqual(classifyDetection({ class: "motorcycle" }), { category: "vehicle", subtype: "motorcycle" });
  assert.deepEqual(classifyDetection({ class: "truck" }), { category: "vehicle", subtype: "truck" });
  assert.deepEqual(classifyDetection({ class: "bus" }), { category: "vehicle", subtype: "bus" });
  assert.deepEqual(classifyDetection({ class: "dog" }), { category: "pet", subtype: null });
  // Kelas yang tidak relevan tetap punya tempat, bukan dibuang diam-diam.
  assert.deepEqual(classifyDetection({ class: "toothbrush" }), { category: "other", subtype: null });
  assert.deepEqual(classifyDetection({}), { category: "other", subtype: null });
});

test("mengenali wajah mensyaratkan mendeteksi wajah", () => {
  /* Menyalakan pengenalan tanpa deteksi tidak mungkin dijalankan: tidak ada
     wajah untuk dicocokkan. Daripada diam-diam tidak bekerja, "face" ikut
     dinyalakan. */
  assert.deepEqual(normalizeDetectionModes(["faceRecognition"]).sort(), ["face", "faceRecognition"]);
  assert.deepEqual(normalizeDetectionModes(["human", "ngawur"]), ["human"]);
  assert.deepEqual(normalizeDetectionModes(null), []);
  // Tidak ada duplikat meski disebut dua kali.
  assert.deepEqual(normalizeDetectionModes(["face", "faceRecognition", "face"]).sort(),
    ["face", "faceRecognition"]);
});

test("penyaringan mengikuti mode kamera", () => {
  assert.equal(isWantedByModes({ class: "person" }, ["human"]), true);
  assert.equal(isWantedByModes({ class: "person" }, ["vehicle"]), false);
  assert.equal(isWantedByModes({ class: "car" }, ["vehicle"]), true);
  assert.equal(isWantedByModes({ class: "dog" }, ["pet"]), true);

  /* Mode "object" sudah ada sebelum kategori kendaraan dipisah dan berarti
     "benda apa pun selain manusia dan hewan". Kamera yang memakainya tidak
     boleh kehilangan kendaraan hanya karena kategori baru ditambahkan. */
  assert.equal(isWantedByModes({ class: "car" }, ["object"]), true);
  assert.equal(isWantedByModes({ class: "person" }, ["object"]), false);
  assert.equal(isWantedByModes({ class: "dog" }, ["object"]), false);
});

test("ringkasan mencacah per kategori dan jenis kendaraan", () => {
  const summary = summarizeDetections([
    { class: "person" }, { class: "person" },
    { class: "car" }, { class: "car" }, { class: "motorcycle" },
    { class: "dog" },
  ]);
  assert.equal(summary.human, 2);
  assert.equal(summary.vehicle, 3);
  assert.equal(summary.pet, 1);
  assert.deepEqual(summary.vehicleByType, { car: 2, motorcycle: 1 });
});

// ─────────────────────────── Pelacak ───────────────────────────

test("IoU menghitung pertindihan dua kotak", () => {
  assert.equal(iou([0, 0, 10, 10], [0, 0, 10, 10]), 1);
  assert.equal(iou([0, 0, 10, 10], [100, 100, 10, 10]), 0);
  // Setengah bertindih: irisan 50, gabungan 150.
  assert.ok(Math.abs(iou([0, 0, 10, 10], [5, 0, 10, 10]) - 50 / 150) < 1e-9);
});

test("titik tengah kotak", () => {
  assert.deepEqual(centroidOf([10, 20, 30, 40]), { x: 25, y: 40 });
});

test("objek yang sama mempertahankan id-nya antar frame", () => {
  /* Inilah alasan pelacak ada: tanpa id yang bertahan, satu orang yang
     berjalan melintas akan terhitung sekali per frame. */
  const tracker = createTracker({ minHits: 1 });
  const step = (x) => tracker.update([{ bbox: [x, 0, 50, 100], category: "human", score: 0.9 }]);

  const first = step(0);
  assert.equal(first.length, 1);
  const id = first[0].id;

  // Bergerak sedikit demi sedikit: kotaknya masih sangat bertindih.
  for (const x of [5, 10, 15, 20]) {
    const tracks = step(x);
    assert.equal(tracks.length, 1);
    assert.equal(tracks[0].id, id, "id tidak boleh berganti untuk objek yang sama");
  }
});

test("objek berbeda mendapat id berbeda", () => {
  const tracker = createTracker({ minHits: 1 });
  const tracks = tracker.update([
    { bbox: [0, 0, 50, 100], category: "human", score: 0.9 },
    { bbox: [500, 0, 50, 100], category: "human", score: 0.9 },
  ]);
  assert.equal(tracks.length, 2);
  assert.notEqual(tracks[0].id, tracks[1].id);
});

test("orang dan kendaraan tidak pernah saling dicocokkan", () => {
  // Kotak di posisi sama persis, tetapi kategorinya berbeda.
  const tracker = createTracker({ minHits: 1 });
  const a = tracker.update([{ bbox: [0, 0, 50, 50], category: "human", score: 0.9 }]);
  const b = tracker.update([{ bbox: [0, 0, 50, 50], category: "vehicle", subtype: "car", score: 0.9 }]);
  assert.notEqual(a[0].id, b[0].id, "objek tidak berubah jenis");
});

test("deteksi yang berkedip tidak memecah jejak menjadi dua", () => {
  /* Model kerap meleset satu-dua frame. Kalau jejak langsung dilupakan,
     objek yang sama akan dihitung dua kali saat muncul lagi. */
  const tracker = createTracker({ minHits: 1, maxAge: 5 });
  const id = tracker.update([{ bbox: [0, 0, 50, 100], category: "human", score: 0.9 }])[0].id;

  tracker.update([]); // meleset
  tracker.update([]); // meleset lagi

  const back = tracker.update([{ bbox: [6, 0, 50, 100], category: "human", score: 0.9 }]);
  assert.equal(back[0].id, id, "jejak harus disambung kembali, bukan dibuat baru");
});

test("jejak yang hilang terlalu lama akhirnya dilupakan", () => {
  const tracker = createTracker({ minHits: 1, maxAge: 2 });
  tracker.update([{ bbox: [0, 0, 50, 100], category: "human", score: 0.9 }]);
  for (let i = 0; i < 5; i += 1) tracker.update([]);
  assert.equal(tracker.allTracks().length, 0);
});

test("deteksi sekejap tidak dianggap objek sungguhan", () => {
  // minHits bawaan 2: harus terlihat dua kali sebelum dipercaya.
  const tracker = createTracker();
  const first = tracker.update([{ bbox: [0, 0, 50, 100], category: "human", score: 0.9 }]);
  assert.equal(first.length, 0, "sekali terlihat belum cukup");
  const second = tracker.update([{ bbox: [2, 0, 50, 100], category: "human", score: 0.9 }]);
  assert.equal(second.length, 1);
});

// ─────────────────────── Garis penghitung ───────────────────────

test("garis dinormalkan dan nilai di luar 0..1 dijepit", () => {
  const line = normalizeCountingLine({ enabled: true, x1: -5, y1: 2, x2: 0.8, y2: 0.4 });
  assert.equal(line.enabled, true);
  assert.equal(line.x1, 0);
  assert.equal(line.y1, 1);
  assert.equal(line.x2, 0.8);
  assert.equal(line.y2, 0.4);
  assert.equal(line.inDirection, "positive");
  // Arah yang tidak dikenali jatuh ke bawaan, bukan merusak setelan.
  assert.equal(normalizeCountingLine({ inDirection: "ngawur" }).inDirection, "positive");
});

test("sisi titik terhadap garis", () => {
  // Garis mendatar di tengah frame 100x100.
  const line = normalizeCountingLine({ enabled: true, x1: 0, y1: 0.5, x2: 1, y2: 0.5 });
  assert.equal(sideOf(line, { x: 50, y: 10 }, 100, 100), -1, "di atas garis");
  assert.equal(sideOf(line, { x: 50, y: 90 }, 100, 100), 1, "di bawah garis");
  assert.equal(sideOf(line, { x: 50, y: 50 }, 100, 100), 0, "tepat di garis");
});

test("objek yang melintas terhitung sekali, bukan tiap frame", () => {
  /* Ini pokok seluruh fitur: yang dihitung adalah PERPINDAHAN sisi, bukan
     keberadaan di salah satu sisi. */
  const counter = createLineCounter({ enabled: true, x1: 0, y1: 0.5, x2: 1, y2: 0.5 });
  const track = (y) => [{ id: 1, category: "human", subtype: null, centroid: { x: 50, y } }];

  assert.deepEqual(counter.process(track(10), 100, 100), [], "frame pertama hanya mencatat sisi");
  assert.deepEqual(counter.process(track(20), 100, 100), [], "masih di sisi yang sama");

  const crossing = counter.process(track(80), 100, 100);
  assert.equal(crossing.length, 1);
  assert.equal(crossing[0].direction, "in");
  assert.equal(crossing[0].category, "human");

  // Terus bergerak di sisi baru tidak menambah hitungan.
  assert.deepEqual(counter.process(track(90), 100, 100), []);
});

test("melintas balik terhitung sebagai arah sebaliknya", () => {
  const counter = createLineCounter({ enabled: true, x1: 0, y1: 0.5, x2: 1, y2: 0.5 });
  const track = (y) => [{ id: 1, category: "human", subtype: null, centroid: { x: 50, y } }];
  counter.process(track(10), 100, 100);
  assert.equal(counter.process(track(80), 100, 100)[0].direction, "in");
  assert.equal(counter.process(track(10), 100, 100)[0].direction, "out");
});

test("arah masuk bisa dibalik tanpa menggambar ulang garis", () => {
  /* Arah yang benar bergantung pemasangan kamera; pengguna tidak seharusnya
     perlu menggambar ulang garis hanya untuk menukarnya. */
  const counter = createLineCounter({
    enabled: true, x1: 0, y1: 0.5, x2: 1, y2: 0.5, inDirection: "negative",
  });
  const track = (y) => [{ id: 1, category: "human", subtype: null, centroid: { x: 50, y } }];
  counter.process(track(10), 100, 100);
  assert.equal(counter.process(track(80), 100, 100)[0].direction, "out");
});

test("orang yang berdiri tepat di garis tidak terhitung berulang", () => {
  const counter = createLineCounter({ enabled: true, x1: 0, y1: 0.5, x2: 1, y2: 0.5 });
  const track = (y) => [{ id: 1, category: "human", subtype: null, centroid: { x: 50, y } }];
  counter.process(track(10), 100, 100);
  for (let i = 0; i < 5; i += 1) {
    assert.deepEqual(counter.process(track(50), 100, 100), [], "tepat di garis bukan perpindahan");
  }
  // Baru setelah benar-benar menyeberang, terhitung sekali.
  assert.equal(counter.process(track(80), 100, 100).length, 1);
});

test("garis yang dimatikan tidak menghitung apa pun", () => {
  const counter = createLineCounter({ enabled: false, x1: 0, y1: 0.5, x2: 1, y2: 0.5 });
  const track = (y) => [{ id: 1, category: "human", subtype: null, centroid: { x: 50, y } }];
  counter.process(track(10), 100, 100);
  assert.deepEqual(counter.process(track(90), 100, 100), []);
});

test("kendaraan terhitung terpisah beserta jenisnya", () => {
  const counters = createCounters();
  applyCrossing(counters, { category: "human", direction: "in" });
  applyCrossing(counters, { category: "human", direction: "in" });
  applyCrossing(counters, { category: "human", direction: "out" });
  applyCrossing(counters, { category: "vehicle", subtype: "car", direction: "in" });
  applyCrossing(counters, { category: "vehicle", subtype: "motorcycle", direction: "in" });
  applyCrossing(counters, { category: "vehicle", subtype: "car", direction: "out" });

  assert.deepEqual(counters.human, { in: 2, out: 1 });
  assert.deepEqual(counters.vehicle, { in: 2, out: 1 });
  assert.deepEqual(counters.vehicleByType, {
    car: { in: 1, out: 1 },
    motorcycle: { in: 1, out: 0 },
  });
});

test("pelacak dan penghitung bekerja bersama pada lintasan nyata", () => {
  /* Uji ujung-ke-ujung dari deteksi mentah sampai cacah — memastikan kedua
     modul benar-benar cocok, bukan hanya benar sendiri-sendiri. */
  const tracker = createTracker({ minHits: 1 });
  const counter = createLineCounter({ enabled: true, x1: 0, y1: 0.5, x2: 1, y2: 0.5 });
  const counters = createCounters();

  // Satu orang berjalan dari atas ke bawah melewati garis.
  for (const y of [0, 20, 40, 60, 80]) {
    const tracks = tracker.update([{ bbox: [40, y, 20, 20], category: "human", score: 0.9 }]);
    for (const c of counter.process(tracks, 100, 100)) applyCrossing(counters, c);
  }
  assert.deepEqual(counters.human, { in: 1, out: 0 }, "satu orang lewat = satu hitungan");
});

test("kendaraan cepat tetap satu objek meski kotaknya tidak bertindih", () => {
  /*
    Deteksi berjalan beberapa kali per detik, bukan puluhan. Sebuah mobil bisa
    berpindah lebih jauh daripada panjangnya sendiri di antara dua deteksi,
    sehingga IoU-nya nol. Tanpa cadangan berbasis jarak, tiap frame akan
    dianggap mobil baru dan penghitungan kacau.
  */
  const tracker = createTracker({ minHits: 1 });
  const ids = new Set();
  // Kotak 60x40 berpindah 70 piksel tiap frame: sama sekali tidak bertindih.
  for (const x of [0, 70, 140, 210]) {
    const tracks = tracker.update([{ bbox: [x, 100, 60, 40], category: "vehicle", subtype: "car", score: 0.9 }]);
    assert.equal(tracks.length, 1);
    ids.add(tracks[0].id);
  }
  assert.equal(ids.size, 1, "harus tetap satu kendaraan, bukan empat");
});

test("dua objek berjauhan tidak disambung oleh cadangan jarak", () => {
  /* Cadangan jarak tidak boleh begitu longgar sampai menyatukan objek yang
     jelas berbeda — itu akan menyembunyikan objek dari hitungan. */
  const tracker = createTracker({ minHits: 1 });
  const first = tracker.update([{ bbox: [0, 0, 40, 40], category: "human", score: 0.9 }]);
  // Berpindah jauh melebihi batas kewajaran untuk ukuran objeknya.
  const second = tracker.update([{ bbox: [800, 600, 40, 40], category: "human", score: 0.9 }]);
  assert.notEqual(first[0].id, second[0].id, "lompatan sejauh itu pasti objek lain");
});

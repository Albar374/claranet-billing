import { strict as assert } from "node:assert";
import { test } from "node:test";
import fs from "node:fs/promises";
import os from "node:os";
import path from "node:path";
import jpeg from "jpeg-js";

/* Event "motion" yang kemudian dipastikan AI berisi orang harus menjadi "person". */

const dataDir = await fs.mkdtemp(path.join(os.tmpdir(), "event-naik-"));
process.env.DATA_DIR = dataDir;
process.env.STORAGE_DIR = path.join(dataDir, "storage");
await fs.writeFile(path.join(dataDir, "cameras.json"), JSON.stringify([
  { id: "cam_uji", name: "Kamera Uji", site: "Uji", detectionModes: ["pixel", "human"], enableNotifications: false },
]));

const { triggerEvent, naikkanEvent, listEvents } = await import("../src/services/recordingService.js");

function frame(w, h) {
  const data = Buffer.alloc(w * h * 4, 128);
  return jpeg.encode({ data, width: w, height: h }, 90).data;
}

/** Piksel snapshot pada (x, y), sebagai [r, g, b]. */
async function piksel(file, x, y) {
  const im = jpeg.decode(await fs.readFile(file), { useTArray: true });
  const i = (y * im.width + x) * 4;
  return [im.data[i], im.data[i + 1], im.data[i + 2]];
}

test("event gerak dinaikkan menjadi 'person' dengan skor dan snapshot orangnya", async () => {
  const buf = frame(320, 180);
  const evt = await triggerEvent("cam_uji", "motion", { pixelBoxes: [{ x: 10, y: 10, w: 40, h: 40 }], snapshotBuffer: buf });
  assert.equal(evt.type, "motion");
  assert.equal(evt.score, undefined);

  const orang = [{ class: "person", score: 0.83, bbox: [200, 40, 50, 100] }];
  const naik = await naikkanEvent(evt.id, "person", { predictions: orang, snapshotBuffer: buf });
  assert.equal(naik.type, "person");

  const tersimpan = (await listEvents()).find((e) => e.id === evt.id);
  assert.equal(tersimpan.type, "person");
  assert.equal(tersimpan.score, 83);
  assert.equal(tersimpan.ts, evt.ts, "waktu mulai event tidak berubah");

  const snap = path.join(process.env.STORAGE_DIR, "events", `${evt.id}.jpg`);
  const [r, g, b] = await piksel(snap, 201, 41); // tepi kotak orang
  assert.ok(r > 180 && g < 120 && b < 120, `kotak merah orang tidak tergambar: ${[r, g, b]}`);
});

test("event yang tidak ada tidak dibuat diam-diam", async () => {
  assert.equal(await naikkanEvent("evt_tidak_ada", "person", {}), null);
  assert.equal((await listEvents()).some((e) => e.id === "evt_tidak_ada"), false);
});

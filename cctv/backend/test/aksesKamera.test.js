import assert from "node:assert/strict";
import test from "node:test";
import {
  bolehAksesEvent, bolehAksesKamera, bolehPakaiGrup, normalizeCameraAccess, normalizeIdList, saringKamera,
} from "../src/core/aksesKamera.js";

const kamera = [
  { id: "g1", site: "DVR GRAND" },
  { id: "g2", site: "DVR GRAND" },
  { id: "p1", site: "PATUHA" },
  { id: "k1", site: "KANTOR GRAND" },
];
const ids = (auth) => saringKamera(auth, kamera).map((c) => c.id);

test("admin dan mode 'all' melihat semua kamera", () => {
  assert.deepEqual(ids({ role: "admin" }), ["g1", "g2", "p1", "k1"]);
  assert.deepEqual(ids({ role: "guest", cameraAccess: "all" }), ["g1", "g2", "p1", "k1"]);
});

test("mode 'selected': gabungan grup dan kamera satuan dari DVR lain", () => {
  const auth = { role: "guest", cameraAccess: "selected", allowedGroups: ["DVR GRAND"], allowedCameras: ["p1"] };
  assert.deepEqual(ids(auth), ["g1", "g2", "p1"]);
  // Kamera baru yang masuk grup terpilih otomatis ikut.
  assert.equal(bolehAksesKamera(auth, { id: "g9", site: "DVR GRAND" }), true);
  assert.equal(bolehAksesKamera(auth, { id: "k1", site: "KANTOR GRAND" }), false);
});

test("akun lama tanpa cameraAccess dan tanpa pilihan tidak melihat apa pun", () => {
  assert.equal(normalizeCameraAccess(undefined), "selected");
  assert.deepEqual(ids({ role: "guest", allowedGroups: [] }), []);
});

test("server tanpa autentikasi tidak membatasi", () => {
  assert.equal(bolehAksesKamera({}, kamera[3], { requireAuth: false }), true);
});

test("event dinilai dari kamera atau site-nya, termasuk kamera yang sudah dihapus", () => {
  const auth = { role: "guest", cameraAccess: "selected", allowedGroups: ["PATUHA"], allowedCameras: ["k1"] };
  assert.equal(bolehAksesEvent(auth, { cameraId: "hilang", site: "PATUHA" }), true);
  assert.equal(bolehAksesEvent(auth, { cameraId: "k1", site: "KANTOR GRAND" }), true);
  assert.equal(bolehAksesEvent(auth, { cameraId: "g1", site: "DVR GRAND" }), false);
});

test("akun terbatas hanya boleh menaruh kamera di grup miliknya", () => {
  const auth = { role: "teknisi", cameraAccess: "selected", allowedGroups: ["PATUHA"] };
  assert.equal(bolehPakaiGrup(auth, "PATUHA"), true);
  assert.equal(bolehPakaiGrup(auth, "DVR GRAND"), false);
  assert.equal(bolehPakaiGrup({ role: "teknisi", cameraAccess: "all" }, "apa saja"), true);
});

test("rute rekaman dan hapus event dijaga izin yang tepat", async () => {
  const { readFile } = await import("node:fs/promises");
  const stream = await readFile(new URL("../src/routes/streamRoutes.js", import.meta.url), "utf8");
  const event = await readFile(new URL("../src/routes/eventRoutes.js", import.meta.url), "utf8");
  assert.match(stream, /get\("\/:id\/snapshot-at", requirePermission\("canViewPlayback"\)/);
  assert.match(stream, /if \(!bolehPlayback\(req\.auth\)\)/);
  for (const rute of ['delete("/:id"', 'post("/clear"', 'delete("/:id/snapshot"']) {
    assert.ok(event.includes(`${rute}, requirePermission("canManageSettings")`), rute);
  }
});

test("daftar id dibersihkan dari duplikat dan isian kosong", () => {
  assert.deepEqual(normalizeIdList(["a", " a ", "", null, "b"]), ["a", "b"]);
  assert.deepEqual(normalizeIdList("bukan array"), []);
});

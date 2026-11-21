import test from "node:test";
import assert from "node:assert/strict";
import http from "node:http";
import { Writable } from "node:stream";
import { lajuSnapshot } from "../src/core/snapshotRate.js";
import { startSnapshotFeeder } from "../src/stream/snapshotFeeder.js";

test("ada penonton: laju penuh setelan kamera", () => {
  assert.equal(lajuSnapshot({ penuh: 5, detectFps: 1, adaPenonton: true }), 5);
});

test("tanpa penonton: cukup untuk deteksi saja", () => {
  assert.equal(lajuSnapshot({ penuh: 5, detectFps: 1, adaPenonton: false }), 1);
  assert.equal(lajuSnapshot({ penuh: 5, detectFps: 2, adaPenonton: false }), 2);
});

test("tidak pernah melebihi laju penuh, dan tidak pernah nol", () => {
  assert.equal(lajuSnapshot({ penuh: 3, detectFps: 6, adaPenonton: false }), 3);
  assert.equal(lajuSnapshot({ penuh: 5, detectFps: 0, adaPenonton: false }), 1);
  assert.equal(lajuSnapshot({ penuh: 5, detectFps: undefined, adaPenonton: false }), 1);
  assert.equal(lajuSnapshot({ penuh: 0, detectFps: 1, adaPenonton: true }), 1);
});

/* Lewat pengumpan sungguhan dan server HTTP sungguhan: laju benar-benar berubah. */
test("pengumpan menurunkan dan menaikkan laju tariknya saat diminta", async () => {
  const jpeg = Buffer.from([0xff, 0xd8, 0xff, 0xd9]);
  let n = 0;
  const server = http.createServer((_req, res) => { n += 1; res.writeHead(200, { "Content-Type": "image/jpeg" }); res.end(jpeg); });
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  const camera = { id: "laju", ip: "127.0.0.1", httpPort: server.address().port, username: "", password: "",
    sourceType: "SNAPSHOT", snapshotFps: 5, snapshotChannel: 1, snapshotResolution: "640x360" };
  const f = startSnapshotFeeder({ camera, writable: new Writable({ write(_c, _e, cb) { cb(); } }) });
  const hitung = async (ms) => { const a = n; await new Promise((r) => setTimeout(r, ms)); return (n - a) / (ms / 1000); };

  const penuh = await hitung(2000);
  f.aturLaju(1);
  const latar = await hitung(3000);
  f.aturLaju(5);
  const kembali = await hitung(2000);
  f.stop();
  await new Promise((r) => server.close(r));

  /*
    Dibandingkan RELATIF, bukan terhadap angka mutlak: saat seluruh rangkaian
    tes berjalan paralel, laju penuh yang tercapai bisa turun di bawah 5/s
    karena CPU dibagi. Yang dijaga adalah lajunya BERUBAH ke dua arah, dan
    laju latar tidak pernah melebihi laju deteksi.
  */
  const pesan = `penuh ${penuh}/s, latar ${latar}/s, kembali ${kembali}/s`;
  assert.ok(latar <= 1.5, pesan);
  assert.ok(penuh >= latar * 2, pesan);
  assert.ok(kembali >= latar * 2, pesan);
});

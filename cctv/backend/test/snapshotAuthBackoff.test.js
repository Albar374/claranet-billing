import test from "node:test";
import assert from "node:assert/strict";
import http from "node:http";
import { Writable } from "node:stream";
import { startSnapshotFeeder } from "../src/stream/snapshotFeeder.js";

/*
  Perangkat palsu yang SELALU menolak kredensial, lewat HTTP sungguhan.
  Yang diukur: berapa permintaan yang dikirim pengumpan asli dalam 2,5 detik
  pada 3 fps, untuk dua kanal perangkat yang sama. Tanpa jeda angkanya ~16 —
  persis pola yang mengunci DVR.
*/
test("perangkat yang menolak sandi tidak dibanjiri permintaan oleh semua kanalnya", async () => {
  let permintaan = 0;
  const server = http.createServer((req, res) => {
    permintaan += 1;
    res.writeHead(401, { "WWW-Authenticate": 'Digest realm="x", nonce="abc", qop="auth"' });
    res.end("Unauthorized");
  });
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  const port = server.address().port;
  const kamera = (ch) => ({
    id: `uji${ch}`, ip: "127.0.0.1", httpPort: port, username: "admin", password: "salah",
    sourceType: "SNAPSHOT", snapshotFps: 3, snapshotChannel: ch, snapshotResolution: "640x360",
  });
  const tulis = () => new Writable({ write(_c, _e, cb) { cb(); } });
  const f1 = startSnapshotFeeder({ camera: kamera(1), writable: tulis() });
  const f2 = startSnapshotFeeder({ camera: kamera(2), writable: tulis() });
  await new Promise((r) => setTimeout(r, 2500));
  f1.stop(); f2.stop();
  await new Promise((r) => server.close(r));
  /*
    Satu permintaan digest butuh dua pertukaran (tantangan + jawaban), dan
    kedua kanal mulai bersamaan sebelum ada yang tahu jawabannya ditolak.
    Batas 6 memberi ruang untuk itu; tanpa jeda angkanya jauh di atasnya.
  */
  assert.ok(permintaan <= 6, `${permintaan} permintaan ke perangkat yang menolak sandi`);
  assert.ok(permintaan >= 1, "pengumpan harus tetap mencoba sekali");
});

/*
  Enam belas kanal satu DVR menyala BERSAMAAN (start container) ke perangkat
  yang sedang mengunci. Terukur 6 Nov: tanpa percobaan uji tunggal, gelombang
  pertama saja sudah belasan login gagal — cukup untuk memperpanjang kuncian.
*/
for (const resolusi of ["auto", "640x360"]) {
  test(`enam belas kanal menyala serentak ke DVR terkunci: hanya satu login dicoba (resolusi ${resolusi})`, async () => {
    let berkredensial = 0;
    const server = http.createServer((req, res) => {
      if (req.headers.authorization) berkredensial += 1;
      res.writeHead(401, { "WWW-Authenticate": 'Digest realm="x", nonce="abc", qop="auth", stale="FALSE"' });
      res.end(req.headers.authorization ? "<userCheck><lockStatus>lock</lockStatus><unlockTime>600</unlockTime></userCheck>" : "");
    });
    await new Promise((r) => server.listen(0, "127.0.0.1", r));
    const port = server.address().port;
    const tulis = () => new Writable({ write(_c, _e, cb) { cb(); } });
    /* Akun berbeda per varian: penjaga berbagi keadaan sepanjang proses. */
    const feeder = Array.from({ length: 16 }, (_, i) => startSnapshotFeeder({
      camera: { id: `k${i}`, ip: "127.0.0.1", httpPort: port, username: `kunci-${resolusi}`, password: "benar",
        sourceType: "SNAPSHOT", snapshotFps: 3, channel: i + 1, snapshotResolution: resolusi },
      writable: tulis(),
    }));
    await new Promise((r) => setTimeout(r, 6000));
    const galat = feeder.map((f) => f.stats().lastError).filter(Boolean);
    for (const f of feeder) f.stop();
    await new Promise((r) => server.close(r));
    assert.equal(berkredensial, 1, `${berkredensial} login ke DVR yang mengunci`);
    assert.equal(galat.filter((g) => /mengunci IP server/.test(g)).length, 16, "semua kanal menyebut kuncian");
  });
}

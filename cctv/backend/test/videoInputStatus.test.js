import test from "node:test";
import assert from "node:assert/strict";
import http from "node:http";
import { buatStatusMasukan } from "../src/core/videoInputStatus.js";
import { lajuSnapshot, LAJU_TANPA_VIDEO } from "../src/core/snapshotRate.js";
import { readVideoInputs, _lupakanNonce } from "../src/modules/devices/hikvisionIsapi.js";

/* Bentuk jawaban nyata DVR Turbo HD (spasi di depan resDesc juga nyata). */
const XML = `<?xml version="1.0" encoding="UTF-8"?>
<VideoInputChannelList version="2.0">
<VideoInputChannel><id>1</id><inputPort>1</inputPort><videoInputEnabled>true</videoInputEnabled><resDesc>1080P25</resDesc></VideoInputChannel>
<VideoInputChannel><id>2</id><inputPort>2</inputPort><videoInputEnabled>true</videoInputEnabled><resDesc>  1920*1080(1080P)P25</resDesc></VideoInputChannel>
<VideoInputChannel><id>4</id><inputPort>4</inputPort><videoInputEnabled>true</videoInputEnabled><resDesc>NO VIDEO</resDesc></VideoInputChannel>
</VideoInputChannelList>`;

test("readVideoInputs: membedakan NO VIDEO dari kanal bergambar", async () => {
  _lupakanNonce();
  const server = http.createServer((req, res) => {
    if (!req.headers.authorization) {
      res.writeHead(401, { "WWW-Authenticate": 'Digest realm="DVR", qop="auth", nonce="n1"' });
      return res.end();
    }
    assert.equal(req.url, "/ISAPI/System/Video/inputs/channels");
    res.writeHead(200, { "Content-Type": "application/xml" }); res.end(XML);
  });
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  try {
    const m = await readVideoInputs({ ip: "127.0.0.1", httpPort: server.address().port, username: "u", password: "p" });
    assert.deepEqual([...m.keys()], [1, 2, 4]);
    assert.equal(m.get(1).adaVideo, true);
    assert.equal(m.get(2).adaVideo, true);
    assert.equal(m.get(4).adaVideo, false);
    assert.equal(m.get(4).keterangan, "NO VIDEO");
  } finally {
    server.closeAllConnections?.();
    await new Promise((r) => server.close(r));
  }
});

test("status masukan: null sampai terbaca, lalu dari cache satu bacaan per perangkat", async () => {
  let baca = 0;
  const s = buatStatusMasukan({ baca: async () => { baca += 1; return new Map([[1, { adaVideo: true }], [4, { adaVideo: false }]]); } });
  assert.equal(s.tanpaVideo("dvr", {}, 4), null, "belum tahu: jangan menebak");
  s.tanpaVideo("dvr", {}, 1);
  await s.tunggu("dvr");
  assert.equal(s.tanpaVideo("dvr", {}, 4), true);
  assert.equal(s.tanpaVideo("dvr", {}, 1), false);
  assert.equal(s.tanpaVideo("dvr", {}, 9), null, "kanal tak dilaporkan: tidak tahu");
  assert.equal(baca, 1);
});

test("status masukan: dibaca ulang setelah TTL, gagal baca mempertahankan bacaan lama", async () => {
  let t = 0; let gagal = false; let baca = 0;
  const s = buatStatusMasukan({ ttlMs: 1000, sekarang: () => t, baca: async () => {
    baca += 1; if (gagal) throw new Error("timeout"); return new Map([[4, { adaVideo: false }]]);
  } });
  s.tanpaVideo("dvr", {}, 4); await s.tunggu("dvr");
  t = 500; s.tanpaVideo("dvr", {}, 4); await s.tunggu("dvr");
  assert.equal(baca, 1);
  t = 1500; gagal = true; s.tanpaVideo("dvr", {}, 4); await s.tunggu("dvr");
  assert.equal(baca, 2);
  assert.equal(s.tanpaVideo("dvr", {}, 4), true);
});

test("status masukan: tidak membaca saat perangkat sedang dijeda karena kredensial", async () => {
  let baca = 0;
  const s = buatStatusMasukan({ bolehCoba: () => false, baca: async () => { baca += 1; return new Map(); } });
  assert.equal(s.tanpaVideo("dvr", {}, 1), null);
  await s.tunggu("dvr");
  assert.equal(baca, 0);
});

test("laju: kanal NO VIDEO di bawah 1 fps walau ditonton; status tak dikenal tidak mengubah laju", () => {
  assert.equal(LAJU_TANPA_VIDEO, 0.5);
  assert.equal(lajuSnapshot({ penuh: 5, detectFps: 1, adaPenonton: true, tanpaVideo: true }), 0.5);
  assert.equal(lajuSnapshot({ penuh: 5, detectFps: 1, adaPenonton: false, tanpaVideo: true }), 0.5);
  assert.equal(lajuSnapshot({ penuh: 5, detectFps: 1, adaPenonton: true, tanpaVideo: false }), 5);
  assert.equal(lajuSnapshot({ penuh: 5, detectFps: 1, adaPenonton: true, tanpaVideo: null }), 5);
});

test("pengumpan benar-benar menarik 0,5 fps saat diminta, dan kembali penuh", { timeout: 20000 }, async () => {
  const { startSnapshotFeeder } = await import("../src/stream/snapshotFeeder.js");
  const { Writable } = await import("node:stream");
  let n = 0;
  const server = http.createServer((_q, res) => { n += 1; res.writeHead(200, { "Content-Type": "image/jpeg" }); res.end(Buffer.from([0xff, 0xd8, 0xff, 0xd9])); });
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  const f = startSnapshotFeeder({ camera: { id: "nv", ip: "127.0.0.1", httpPort: server.address().port, username: "", password: "",
    sourceType: "SNAPSHOT", snapshotFps: 5, snapshotResolution: "640x360" }, writable: new Writable({ write(_c, _e, cb) { cb(); } }) });
  const hitung = async (ms) => { const a = n; await new Promise((r) => setTimeout(r, ms)); return (n - a) / (ms / 1000); };
  await hitung(300);
  f.aturLaju(LAJU_TANPA_VIDEO);
  const pelan = await hitung(6000);
  assert.equal(f.stats().fpsTarget, 0.5);
  f.aturLaju(5);
  const penuh = await hitung(2000);
  f.stop(); server.closeAllConnections?.(); await new Promise((r) => server.close(r));
  assert.ok(pelan >= 0.3 && pelan <= 0.7, `pelan ${pelan}`);
  assert.ok(penuh >= 4, `penuh ${penuh}`);
});

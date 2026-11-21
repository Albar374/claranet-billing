import test from "node:test";
import assert from "node:assert/strict";
import http from "node:http";
import { Writable } from "node:stream";
import {
  buatGerbangPerangkat, buatPerkiraanTunda, waktuLepas, ringkasJeda,
  TUNDA_MAKS_MS, BATAS_SERENTAK_PERANGKAT, MAKS_TERBANG_KANAL,
} from "../src/core/snapshotPacing.js";
import { startSnapshotFeeder } from "../src/stream/snapshotFeeder.js";
import { _lupakanNonce } from "../src/modules/devices/hikvisionIsapi.js";

test("gerbang perangkat: tidak melebihi batas, giliran urut kedatangan", async () => {
  const g = buatGerbangPerangkat();
  const urutan = [];
  const lepas = await Promise.all([g.ambil("dvr", 2), g.ambil("dvr", 2)]);
  const ketiga = g.ambil("dvr", 2).then((l) => { urutan.push(3); return l; });
  const keempat = g.ambil("dvr", 2).then((l) => { urutan.push(4); return l; });
  await new Promise((r) => setImmediate(r));
  assert.deepEqual(g.keadaan("dvr"), { aktif: 2, antre: 2 });
  lepas[0]();
  lepas[0](); // melepas dua kali tidak boleh membuka dua tempat
  const l3 = await ketiga;
  assert.deepEqual(urutan, [3]);
  assert.deepEqual(g.keadaan("dvr"), { aktif: 2, antre: 1 });
  lepas[1]();
  const l4 = await keempat;
  assert.deepEqual(urutan, [3, 4]);
  l3(); l4();
  assert.deepEqual(g.keadaan("dvr"), { aktif: 0, antre: 0 });
});

test("gerbang perangkat: perangkat berbeda tidak saling menunggu", async () => {
  const g = buatGerbangPerangkat();
  const a = await g.ambil("a", 1);
  const b = await g.ambil("b", 1); // tidak tertahan oleh "a"
  a(); b();
});

test("tunda penyangga: persentil 80 latensi terakhir, dalam batas", () => {
  const t = buatPerkiraanTunda();
  assert.equal(t.tunda(), 0);
  for (const ms of [100, 110, 120, 130, 140, 150, 160, 170, 180, 900]) t.catat(ms);
  assert.equal(t.tunda(), 180, "satu lonjakan tidak menyeret tunda ke 900");
  for (let i = 0; i < 20; i++) t.catat(5000);
  assert.equal(t.tunda(), TUNDA_MAKS_MS);
  t.catat(Number.NaN); t.catat(-1);
  assert.equal(t.tunda(), TUNDA_MAKS_MS);
});

test("waktu lepas: mengikuti jadwal tarikan, bukan saat tiba", () => {
  // Dua tarikan berjarak 200 ms; yang kedua tiba lebih cepat — jaraknya tetap 200.
  assert.equal(waktuLepas({ no: 1, mulai: 1000, tunda: 300, sekarang: 1250, terakhirDilepas: 0 }), 1300);
  assert.equal(waktuLepas({ no: 2, mulai: 1200, tunda: 300, sekarang: 1260, terakhirDilepas: 1 }), 1500);
  // Terlambat melewati tunda: lepas sekarang juga.
  assert.equal(waktuLepas({ no: 3, mulai: 1400, tunda: 300, sekarang: 2000, terakhirDilepas: 2 }), 2000);
  // Frame lebih baru sudah dilepas: buang.
  assert.equal(waktuLepas({ no: 2, mulai: 1200, tunda: 300, sekarang: 1600, terakhirDilepas: 3 }), null);
  assert.equal(waktuLepas({ no: 3, mulai: 1400, tunda: 300, sekarang: 1600, terakhirDilepas: 3 }), null);
});

test("ringkasan jeda", () => {
  assert.deepEqual(ringkasJeda([]), { medianMs: null, p95Ms: null });
  assert.deepEqual(ringkasJeda([200, 200, 210, 190, 600]), { medianMs: 200, p95Ms: 600 });
});

test("batas bawaan masuk akal", () => {
  assert.ok(MAKS_TERBANG_KANAL >= 2);
  assert.ok(BATAS_SERENTAK_PERANGKAT >= MAKS_TERBANG_KANAL);
});

/*
  Ujung ke ujung dengan DVR tiruan yang LAMBAT (300 ms per gambar), target
  5 fps. Dengan satu tarikan per kanal lajunya mentok di ~3,3 fps; dengan dua
  yang terbang dan penyangga getar, laju penuh tercapai dengan jarak rata.
*/
test("pengumpan mencapai target pada perangkat lambat, jaraknya rata", async () => {
  _lupakanNonce();
  const jpeg = Buffer.concat([Buffer.from([0xff, 0xd8]), Buffer.alloc(2000, 1)]);
  const server = http.createServer((req, res) => {
    // Seperti DVR sungguhan: tanpa otorisasi dijawab tantangan digest.
    if (!req.headers.authorization) {
      res.writeHead(401, { "WWW-Authenticate": 'Digest realm="DVR", qop="auth", nonce="n"' });
      return res.end();
    }
    // Latensi berubah-ubah 250-350 ms seperti jaringan sungguhan.
    setTimeout(() => { res.writeHead(200, { "Content-Type": "image/jpeg" }); res.end(jpeg); }, 250 + Math.random() * 100);
  });
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  const camera = { id: "lambat", ip: "127.0.0.1", httpPort: server.address().port, username: "admin", password: "x",
    sourceType: "SNAPSHOT", snapshotFps: 5, snapshotResolution: "640x360" };
  const waktu = [];
  const f = startSnapshotFeeder({ camera, writable: new Writable({ write(_c, _e, cb) { waktu.push(Date.now()); cb(); } }) });
  await new Promise((r) => setTimeout(r, 4000));
  const st = f.stats();
  f.stop();
  server.closeAllConnections?.();
  await new Promise((r) => server.close(r));

  const jeda = waktu.slice(1).map((t, i) => t - waktu[i]).slice(2); // abaikan pemanasan
  const fps = (waktu.length - 1) / ((waktu.at(-1) - waktu[0]) / 1000);
  const { medianMs, p95Ms } = ringkasJeda(jeda);
  const pesan = `fps ${fps.toFixed(2)} median ${medianMs} p95 ${p95Ms} tunda ${st.bufferDelayMs}`;
  assert.ok(fps >= 4, pesan);
  assert.ok(medianMs >= 170 && medianMs <= 230, pesan);
  assert.ok(p95Ms <= 320, pesan);
  assert.equal(st.framesStale, 0, pesan);
  assert.ok(st.frameInterval.medianMs > 0);
});

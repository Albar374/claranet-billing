import test from "node:test";
import assert from "node:assert/strict";
import http from "node:http";
import { Writable } from "node:stream";
import { startSnapshotFeeder } from "../src/stream/snapshotFeeder.js";
import { _lupakanNonce } from "../src/modules/devices/hikvisionIsapi.js";

/*
  ffmpeg mengunci ukuran keluaran pada frame pertama (input tanpa probing).
  Jadi dalam mode "auto" tarikan gambar PERTAMA sudah harus membawa resolusi
  perangkat — bukan ukuran bawaan snapshot-nya.
*/
async function jalankan({ tundaSetelanMs }) {
  _lupakanNonce();
  const gambar = [];
  const server = http.createServer((req, res) => {
    if (req.url.startsWith("/ISAPI/Streaming/channels/101/picture")) {
      gambar.push(req.url);
      res.writeHead(200, { "Content-Type": "image/jpeg" });
      return res.end(Buffer.from([0xff, 0xd8, 0xff, 0xd9]));
    }
    setTimeout(() => {
      res.writeHead(200, { "Content-Type": "application/xml" });
      res.end("<StreamingChannel><Video><videoResolutionWidth>1920</videoResolutionWidth><videoResolutionHeight>1080</videoResolutionHeight></Video></StreamingChannel>");
    }, tundaSetelanMs);
  });
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  const camera = { id: "ukuran", ip: "127.0.0.1", httpPort: server.address().port, username: "", password: "", sourceType: "SNAPSHOT", snapshotFps: 5 };
  const f = startSnapshotFeeder({ camera, writable: new Writable({ write(_c, _e, cb) { cb(); } }) });
  return { gambar, f, server };
}
const tutup = async ({ f, server }) => { f.stop(); server.closeAllConnections?.(); await new Promise((r) => server.close(r)); };

test("mode auto: gambar pertama sudah diminta pada resolusi perangkat", async () => {
  const ctx = await jalankan({ tundaSetelanMs: 300 });
  await new Promise((r) => setTimeout(r, 800));
  await tutup(ctx);
  assert.ok(ctx.gambar.length > 0);
  assert.match(ctx.gambar[0], /videoResolutionWidth=1920&videoResolutionHeight=1080/);
});

test("mode auto: perangkat yang lambat menjawab tidak menahan gambar selamanya", { timeout: 15000 }, async () => {
  const ctx = await jalankan({ tundaSetelanMs: 8000 });
  await new Promise((r) => setTimeout(r, 4800));
  await tutup(ctx);
  assert.ok(ctx.gambar.length > 0, "gambar tetap ditarik setelah batas tunggu");
});

/*
  Enam belas kanal satu perangkat menyala serentak. Sejak percobaan uji
  tunggal (core/authBackoff.js) hanya satu kanal yang boleh mencoba lebih dulu;
  terukur 6 Nov, kanal lain sempat melewatkan bacaan resolusi dan tertahan pada
  ukuran bawaan snapshot. Setiap kanal harus tetap meminta resolusi perangkat.
*/
test("mode auto: enam belas kanal serentak semuanya memakai resolusi perangkat", { timeout: 15000 }, async () => {
  _lupakanNonce();
  const gambar = new Map();
  const server = http.createServer((req, res) => {
    const m = /\/ISAPI\/Streaming\/channels\/(\d+)01\/picture/.exec(req.url);
    if (m) {
      if (!gambar.has(m[1])) gambar.set(m[1], req.url);
      res.writeHead(200, { "Content-Type": "image/jpeg" });
      return res.end(Buffer.from([0xff, 0xd8, 0xff, 0xd9]));
    }
    setTimeout(() => {
      res.writeHead(200, { "Content-Type": "application/xml" });
      res.end("<StreamingChannel><Video><videoResolutionWidth>1920</videoResolutionWidth><videoResolutionHeight>1080</videoResolutionHeight></Video></StreamingChannel>");
    }, 150);
  });
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  const port = server.address().port;
  const feeder = Array.from({ length: 16 }, (_, i) => startSnapshotFeeder({
    camera: { id: `u${i}`, ip: "127.0.0.1", httpPort: port, username: "enambelas", password: "", sourceType: "SNAPSHOT", snapshotFps: 2, channel: i + 1 },
    writable: new Writable({ write(_c, _e, cb) { cb(); } }),
  }));
  await new Promise((r) => setTimeout(r, 2500));
  for (const f of feeder) f.stop();
  server.closeAllConnections?.(); await new Promise((r) => server.close(r));
  assert.equal(gambar.size, 16, `${gambar.size} kanal menarik gambar`);
  const salah = [...gambar.entries()].filter(([, u]) => !/videoResolutionWidth=1920&videoResolutionHeight=1080/.test(u));
  assert.deepEqual(salah, [], "gambar pertama tiap kanal harus pada resolusi perangkat");
});

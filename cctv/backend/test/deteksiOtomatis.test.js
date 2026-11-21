import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import { mkdtemp } from "node:fs/promises";
import http from "node:http";
import net from "node:net";
import os from "node:os";
import path from "node:path";
import test from "node:test";

// cameraService membaca folder data saat diimpor; arahkan ke folder sementara.
process.env.DATA_DIR = await mkdtemp(path.join(os.tmpdir(), "cctv-deteksi-"));
const { createCamera, probeAll, probeCamera, probeTransientCamera } = await import("../src/services/cameraService.js");
const { detectStreamPath } = await import("../src/services/streamDiscovery.js");
const { ujiSnapshot } = await import("../src/stream/snapshotProbe.js");
const { config } = await import("../src/core/config.js");

const JPEG = Buffer.concat([Buffer.from([0xff, 0xd8, 0xff, 0xe0]), Buffer.alloc(4096, 7)]);

/** Perangkat ISAPI palsu: `jawab(req)` -> { status, body }. */
async function perangkat(jawab) {
  const catatan = [];
  const server = http.createServer((req, res) => {
    catatan.push(req.url);
    const { status, body } = jawab(req);
    res.writeHead(status, status === 401
      ? { "WWW-Authenticate": 'Digest realm="x", nonce="abc", qop="auth"' }
      : { "Content-Type": "image/jpeg" });
    res.end(body);
  });
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  return { port: server.address().port, catatan, tutup: () => new Promise((r) => server.close(r)) };
}

test("probe kamera SNAPSHOT menarik satu gambar ISAPI, bukan membuka 'pipe:0'", async () => {
  const dvr = await perangkat(() => ({ status: 200, body: JPEG }));
  try {
    const kamera = { ip: "127.0.0.1", httpPort: dvr.port, username: "probe-ok", password: "x", sourceType: "SNAPSHOT", channel: 3 };
    const { probe } = await probeTransientCamera({ ...kamera, name: "uji" });
    assert.equal(probe.ok, true, probe.error);
    assert.equal(probe.info.streams[0].codec_name, "mjpeg");
    assert.match(dvr.catatan.at(-1), /\/ISAPI\/Streaming\/channels\/301\/picture/);
  } finally { await dvr.tutup(); }
});

test("Probe Semua tidak lagi berhenti di kamera snapshot; status ikut tercatat", async () => {
  const dvr = await perangkat(() => ({ status: 200, body: JPEG }));
  try {
    const dasar = { ip: "127.0.0.1", httpPort: dvr.port, username: "probe-semua", password: "x", sourceType: "SNAPSHOT", site: "UJI" };
    const a = await createCamera({ ...dasar, name: "UJI CH01", channel: 1 });
    const b = await createCamera({ ...dasar, name: "UJI CH02", channel: 2 });
    const hasil = await probeAll();
    assert.equal(hasil.length, 2);
    assert.ok(hasil.every((h) => h.probe.ok), JSON.stringify(hasil.map((h) => h.probe)));
    // Penyaring akses dihormati.
    const sebagian = await probeAll({ boleh: (c) => c.id === b.id });
    assert.deepEqual(sebagian.map((h) => h.camera.id), [b.id]);
    assert.equal((await probeCamera(a.id)).camera.status, "online");
  } finally { await dvr.tutup(); }
});

test("kamera tanpa IP ditolak, edit sebagian tanpa IP tetap boleh", async () => {
  await assert.rejects(createCamera({}), (err) => err.status === 400);
  await assert.rejects(createCamera({ name: "x", ip: "   " }), (err) => err.status === 400);
  const { updateCamera } = await import("../src/services/cameraService.js");
  const cam = await createCamera({ name: "UJI IP", ip: "10.0.0.9", site: "UJI" });
  assert.equal((await updateCamera(cam.id, { enabled: false })).enabled, false);
  await assert.rejects(updateCamera(cam.id, { ip: "" }), (err) => err.status === 400);
});

test("perangkat yang menolak sandi: uji kedua ditunda, tidak menambah login gagal", async () => {
  const dvr = await perangkat(() => ({ status: 401, body: "" }));
  try {
    const kamera = { ip: "127.0.0.1", httpPort: dvr.port, username: "probe-tolak", password: "salah", channel: 1 };
    const pertama = await ujiSnapshot(kamera);
    assert.equal(pertama.ok, false);
    const sebelum = dvr.catatan.length;
    const kedua = await ujiSnapshot(kamera);
    assert.equal(kedua.skipped, true);
    assert.equal(dvr.catatan.length, sebelum, "uji kedua tidak boleh mengetuk perangkat");
  } finally { await dvr.tutup(); }
});

test("uji dari form: sandi kosong tidak dikirim, sandi salah tidak menghentikan live perangkat", async () => {
  const dvr = await perangkat(() => ({ status: 401, body: "" }));
  try {
    const kamera = { ip: "127.0.0.1", httpPort: dvr.port, username: "form-uji", channel: 1 };
    const kosong = await ujiSnapshot({ ...kamera, password: "" }, { bersama: false });
    assert.equal(kosong.ok, false);
    assert.equal(dvr.catatan.length, 0, "sandi kosong tidak boleh dicoba ke perangkat");

    await ujiSnapshot({ ...kamera, password: "salah" }, { bersama: false });
    const { penjagaAutentikasi, kunciPerangkat } = await import("../src/core/authBackoff.js");
    assert.equal(penjagaAutentikasi.dalamJeda(kunciPerangkat({ ...kamera })), false,
      "penolakan sandi ketikan form tidak boleh menjeda pengumpan live");
  } finally { await dvr.tutup(); }
});

test("kamera snapshot manual memakai kanal dari path ISAPI", async () => {
  const { resolveSnapshotChannel } = await import("../src/stream/snapshotFeeder.js");
  assert.equal(resolveSnapshotChannel({ sourcePath: "/ISAPI/Streaming/channels/301/picture" }), 3);
  assert.equal(resolveSnapshotChannel({ sourcePath: "/ISAPI/Streaming/channels/1002/picture" }), 10);
  assert.equal(resolveSnapshotChannel({ channel: 5, sourcePath: "/ISAPI/Streaming/channels/301/picture" }), 5);
  assert.equal(resolveSnapshotChannel({ sourcePath: "/Streaming/Channels/101" }), 1);
});

test("deteksi path untuk SNAPSHOT menguji ISAPI, bukan mengisi path RTSP", async () => {
  const dvr = await perangkat(() => ({ status: 200, body: JPEG }));
  try {
    const r = await detectStreamPath({
      ip: "127.0.0.1", httpPort: dvr.port, sourceType: "SNAPSHOT", username: "deteksi", password: "x", channel: 2,
    });
    assert.equal(r.ok, true);
    assert.equal(r.candidates[0].path, "/ISAPI/Streaming/channels/201/picture");
    assert.equal(r.candidates[0].httpPort, dvr.port);
  } finally { await dvr.tutup(); }
});

const adaFfprobe = spawnSync(config.ffprobeBin, ["-version"]).status === 0;

test("sandi RTSP salah menghentikan kamus path setelah satu percobaan", { skip: !adaFfprobe && "ffprobe tidak terpasang" }, async () => {
  let berkredensial = 0;
  let describe = 0;
  const server = net.createServer((sock) => {
    sock.on("data", (buf) => {
      const teks = buf.toString();
      const cseq = /CSeq:\s*(\d+)/i.exec(teks)?.[1] || "1";
      if (/^OPTIONS/m.test(teks)) {
        sock.write(`RTSP/1.0 200 OK\r\nCSeq: ${cseq}\r\nPublic: DESCRIBE, SETUP, PLAY\r\n\r\n`);
        return;
      }
      describe += 1;
      if (/Authorization:/i.test(teks)) berkredensial += 1;
      sock.write(`RTSP/1.0 401 Unauthorized\r\nCSeq: ${cseq}\r\nWWW-Authenticate: Basic realm="uji"\r\n\r\n`);
    });
    sock.on("error", () => {});
  });
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  try {
    const r = await detectStreamPath({
      ip: "127.0.0.1", rtspPort: server.address().port, sourceType: "RTSP", brand: "Universal",
      username: "admin", password: "salah",
    });
    assert.equal(r.ok, false);
    assert.match(r.errors.auth, /menolak username\/password/);
    assert.equal(r.tried, 1, `${r.tried} path dicoba dengan sandi salah`);
    assert.ok(berkredensial <= 1, `${berkredensial} login gagal`);
    assert.ok(describe >= 1);
  } finally { await new Promise((r) => server.close(r)); }
});

import test from "node:test";
import assert from "node:assert/strict";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import zlib from "node:zlib";
import { precompressAssets, compressedStatic } from "../src/core/staticAssets.js";

function tempDist(files) {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), "dist-"));
  for (const [name, content] of Object.entries(files)) {
    const full = path.join(dir, name);
    fs.mkdirSync(path.dirname(full), { recursive: true });
    fs.writeFileSync(full, content);
  }
  return dir;
}

/** Respons Express tiruan, cukup untuk memeriksa header dan isi. */
function fakeRes() {
  return {
    headers: {},
    statusCode: 0,
    body: null,
    ended: false,
    setHeader(k, v) { this.headers[k.toLowerCase()] = v; },
    status(c) { this.statusCode = c; return this; },
    end(b) { this.ended = true; if (b) this.body = b; return this; },
  };
}

test("aset teks besar dikompresi, yang sudah terkompresi dilewati", () => {
  const dir = tempDist({
    "assets/app.js": "const a = 1;".repeat(500),
    "assets/app.css": ".x{color:red}".repeat(500),
    "assets/logo.png": Buffer.alloc(4000, 7),
    "assets/tiny.js": "x",
  });
  try {
    const table = precompressAssets(dir);
    assert.ok(table.has("/assets/app.js"));
    assert.ok(table.has("/assets/app.css"));
    // Gambar sudah terkompresi; mengompresinya lagi hanya membuang CPU.
    assert.ok(!table.has("/assets/logo.png"));
    // Berkas sangat kecil: header gzip lebih besar daripada hematnya.
    assert.ok(!table.has("/assets/tiny.js"));

    const entry = table.get("/assets/app.js");
    assert.ok(entry.gzip.length < 6000, "harus jauh lebih kecil dari aslinya");
    assert.equal(zlib.gunzipSync(entry.gzip).toString(), "const a = 1;".repeat(500));
  } finally {
    fs.rmSync(dir, { recursive: true, force: true });
  }
});

test("mengirim gzip hanya bila peramban memintanya", () => {
  const dir = tempDist({ "assets/app.js": "const a = 1;".repeat(500) });
  try {
    const mw = compressedStatic(dir);

    // Tanpa Accept-Encoding: diteruskan ke penyaji biasa, jangan dipaksakan.
    let nextCalled = false;
    mw({ method: "GET", path: "/assets/app.js", headers: {} }, fakeRes(), () => { nextCalled = true; });
    assert.equal(nextCalled, true);

    const res = fakeRes();
    mw(
      { method: "GET", path: "/assets/app.js", headers: { "accept-encoding": "gzip, deflate" } },
      res,
      () => { assert.fail("tidak boleh diteruskan"); },
    );
    assert.equal(res.headers["content-encoding"], "gzip");
    assert.equal(res.headers["content-type"], "application/javascript; charset=utf-8");
    // Tanpa Vary, proxy bisa mengirim isi gzip ke klien yang tidak mendukungnya.
    assert.equal(res.headers.vary, "Accept-Encoding");
    assert.equal(zlib.gunzipSync(res.body).toString(), "const a = 1;".repeat(500));
  } finally {
    fs.rmSync(dir, { recursive: true, force: true });
  }
});

test("aset ber-hash boleh di-cache selamanya, index.html tidak boleh", () => {
  const dir = tempDist({
    "assets/app.js": "const a = 1;".repeat(500),
    "index.html": "<html>".repeat(500),
  });
  try {
    const mw = compressedStatic(dir);
    const asset = fakeRes();
    mw({ method: "GET", path: "/assets/app.js", headers: { "accept-encoding": "gzip" } }, asset, () => {});
    assert.match(asset.headers["cache-control"], /immutable/);

    /* index.html tidak boleh ikut: di situlah nama berkas ber-hash yang baru
       diumumkan. Kalau ia ikut di-cache selamanya, pengguna terjebak di versi
       lama meski rilis baru sudah terpasang. */
    const html = fakeRes();
    mw({ method: "GET", path: "/index.html", headers: { "accept-encoding": "gzip" } }, html, () => {});
    assert.equal(html.headers["cache-control"], "no-cache");
  } finally {
    fs.rmSync(dir, { recursive: true, force: true });
  }
});

test("ETag yang cocok dijawab 304 tanpa mengirim isi", () => {
  const dir = tempDist({ "assets/app.js": "const a = 1;".repeat(500) });
  try {
    const mw = compressedStatic(dir);
    const first = fakeRes();
    mw({ method: "GET", path: "/assets/app.js", headers: { "accept-encoding": "gzip" } }, first, () => {});
    const etag = first.headers.etag;
    assert.ok(etag);

    const second = fakeRes();
    mw(
      { method: "GET", path: "/assets/app.js", headers: { "accept-encoding": "gzip", "if-none-match": etag } },
      second,
      () => {},
    );
    assert.equal(second.statusCode, 304);
    assert.equal(second.body, null);
  } finally {
    fs.rmSync(dir, { recursive: true, force: true });
  }
});

test("berkas yang tidak ada dijawab 404, rute aplikasi tetap dapat index.html", async () => {
  const { isFileRequest } = await import("../src/core/staticAssets.js");

  /* Menjawab permintaan BERKAS dengan index.html membuat peramban menjalankan
     HTML sebagai JavaScript: modul gagal diurai dan seluruh halaman kosong
     tanpa pesan. Ini baru terlihat setelah kode dipecah per halaman, saat sesi
     lama meminta nama potongan yang sudah terhapus. */
  for (const p of [
    "/assets/index-abc123.js",
    "/assets/style-xyz.css",
    "/assets/nested/chunk.js",
    "/favicon.ico",
    "/img/pgt1.png",
    "/manifest.webmanifest",
  ]) {
    assert.equal(isFileRequest(p), true, `${p} seharusnya dianggap berkas`);
  }

  // Rute aplikasi HARUS tetap dijawab index.html agar tautan langsung bekerja.
  for (const p of ["/", "/live", "/cameras", "/playback", "/events", "/users", "/settings", "/login"]) {
    assert.equal(isFileRequest(p), false, `${p} seharusnya dianggap rute`);
  }
});

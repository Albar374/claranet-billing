import test from "node:test";
import assert from "node:assert/strict";
import { buatPenjagaAutentikasi, kunciPerangkat, galatAutentikasi, JEDA_AWAL_MS, JEDA_MAKS_MS, UJI_MS, MARGIN_KUNCIAN_MS } from "../src/core/authBackoff.js";

function jam() { let t = 1_000_000; return { now: () => t, maju: (ms) => { t += ms; } }; }

test("sesudah satu 401, perangkat tidak dicoba lagi selama jeda", () => {
  const j = jam(); const p = buatPenjagaAutentikasi({ sekarang: j.now });
  assert.equal(p.bolehCoba("dvr"), true);
  p.ditolak("dvr");
  assert.equal(p.bolehCoba("dvr"), false);
  j.maju(JEDA_AWAL_MS - 1);
  assert.equal(p.bolehCoba("dvr"), false);
  j.maju(1);
  assert.equal(p.bolehCoba("dvr"), true);
});

test("jeda berlipat setiap kali ditolak lagi, dengan batas atas", () => {
  const p = buatPenjagaAutentikasi({ sekarang: jam().now });
  assert.equal(p.ditolak("dvr"), JEDA_AWAL_MS);
  assert.equal(p.ditolak("dvr"), JEDA_AWAL_MS * 2);
  assert.equal(p.ditolak("dvr"), JEDA_AWAL_MS * 4);
  for (let i = 0; i < 10; i++) p.ditolak("dvr");
  assert.equal(p.ditolak("dvr"), JEDA_MAKS_MS);
});

test("satu keberhasilan menghapus jeda", () => {
  const p = buatPenjagaAutentikasi({ sekarang: jam().now });
  p.ditolak("dvr"); p.berhasil("dvr");
  assert.equal(p.bolehCoba("dvr"), true);
  assert.equal(p.ditolak("dvr"), JEDA_AWAL_MS, "jeda harus mulai dari awal lagi");
});

test("semua kanal satu perangkat berbagi jeda; perangkat lain tidak terpengaruh", () => {
  const ch1 = { ip: "192.168.47.160", httpPort: 80, username: "admin" };
  const ch8 = { ip: "192.168.47.160", httpPort: 80, username: "admin" };
  const lain = { ip: "192.168.47.190", httpPort: 80, username: "admin" };
  assert.equal(kunciPerangkat(ch1), kunciPerangkat(ch8));
  assert.notEqual(kunciPerangkat(ch1), kunciPerangkat(lain));
  const p = buatPenjagaAutentikasi({ sekarang: jam().now });
  p.ditolak(kunciPerangkat(ch1));
  assert.equal(p.bolehCoba(kunciPerangkat(ch8)), false);
  assert.equal(p.bolehCoba(kunciPerangkat(lain)), true);
});

test("hanya penolakan autentikasi yang memicu jeda, bukan timeout", () => {
  assert.equal(galatAutentikasi(Object.assign(new Error("Snapshot kanal 1 gagal (HTTP 401)"), { status: 401 })), true);
  assert.equal(galatAutentikasi(Object.assign(new Error("Snapshot kanal 1 gagal (HTTP 403)"), { status: 502 })), true);
  assert.equal(galatAutentikasi(new Error("ISAPI timeout")), false);
  assert.equal(galatAutentikasi(Object.assign(new Error("Snapshot kanal 4 gagal (HTTP 404)"), { status: 502 })), false);
  assert.equal(galatAutentikasi(null), false);
});

test("perangkat yang belum terbukti hanya diberi SATU percobaan uji, bukan enam belas", () => {
  const j = jam(); const p = buatPenjagaAutentikasi({ sekarang: j.now });
  const izin = Array.from({ length: 16 }, () => p.bolehCoba("dvr"));
  assert.equal(izin.filter(Boolean).length, 1);
  p.berhasil("dvr");
  assert.ok(Array.from({ length: 16 }, () => p.bolehCoba("dvr")).every(Boolean), "setelah terbukti semua kanal jalan");
});

test("sesudah jeda habis pun hanya satu kanal yang menguji", () => {
  const j = jam(); const p = buatPenjagaAutentikasi({ sekarang: j.now });
  p.berhasil("dvr"); p.ditolak("dvr");
  j.maju(JEDA_AWAL_MS);
  assert.equal(Array.from({ length: 16 }, () => p.bolehCoba("dvr")).filter(Boolean).length, 1);
});

test("percobaan uji yang tak berkabar (timeout) tidak menahan perangkat selamanya", () => {
  const j = jam(); const p = buatPenjagaAutentikasi({ sekarang: j.now });
  assert.equal(p.bolehCoba("dvr"), true);
  assert.equal(p.bolehCoba("dvr"), false);
  j.maju(UJI_MS);
  assert.equal(p.bolehCoba("dvr"), true);
});

test("jeda mengikuti sisa kuncian yang dilaporkan perangkat", () => {
  const j = jam(); const p = buatPenjagaAutentikasi({ sekarang: j.now });
  const lama = p.ditolak("dvr", { kunciDetik: 788 });
  assert.equal(lama, 788_000 + MARGIN_KUNCIAN_MS);
  assert.equal(p.terkunci("dvr"), true);
  j.maju(788_000);
  assert.equal(p.terkunci("dvr"), false);
  assert.equal(p.bolehCoba("dvr"), false, "masih dalam kelonggaran");
  j.maju(MARGIN_KUNCIAN_MS);
  assert.equal(p.bolehCoba("dvr"), true);
});

test("dalamJeda tidak mengambil jatah percobaan uji", () => {
  const p = buatPenjagaAutentikasi({ sekarang: jam().now });
  for (let i = 0; i < 5; i++) assert.equal(p.dalamJeda("dvr"), false);
  assert.equal(p.bolehCoba("dvr"), true);
});

import test from "node:test";
import assert from "node:assert/strict";
import {
  isRealtimeSessionStale,
  canServeRealtimeSession,
  REALTIME_STALE_MS,
  REALTIME_STARTUP_GRACE_MS,
} from "../src/core/realtimeHealth.js";

const NOW = 1_760_000_000_000;

test("sesi yang baru saja mengirim fragmen masih hidup", () => {
  assert.equal(isRealtimeSessionStale({ lastFragmentAt: NOW - 200 }, NOW), false);
  assert.equal(isRealtimeSessionStale({ lastFragmentAt: NOW - REALTIME_STALE_MS }, NOW), false);
});

test("sesi yang berhenti mengirim fragmen dianggap basi", () => {
  assert.equal(isRealtimeSessionStale({ lastFragmentAt: NOW - REALTIME_STALE_MS - 1 }, NOW), true);
});

test("kasus nyata dari produksi: fragmen terakhir 73 jam lalu", () => {
  // Dua sesi seperti ini ditemukan hidup di VPS pada 17 Okt 2026.
  const umur73Jam = 263_441_730;
  assert.equal(isRealtimeSessionStale({ lastFragmentAt: NOW - umur73Jam }, NOW), true);
});

test("penonton hantu TIDAK membuat sesi basi terlihat sehat", () => {
  /*
    Sesi zombie di produksi memegang `viewers: 1`. Kalau jumlah penonton ikut
    jadi syarat, pemanen akan melewatkannya persis seperti `scheduleIdleStop`.
  */
  const zombie = { lastFragmentAt: NOW - 999_999, clients: new Set([{}]), viewers: 1 };
  assert.equal(isRealtimeSessionStale(zombie, NOW), true);
  assert.equal(canServeRealtimeSession(zombie, NOW), false);
});

test("sesi yang belum menghasilkan fragmen diberi tenggang", () => {
  const baru = { lastFragmentAt: 0, startedAt: new Date(NOW - 1000).toISOString() };
  assert.equal(isRealtimeSessionStale(baru, NOW), false, "baru lahir, belum boleh dibunuh");

  const lama = { lastFragmentAt: 0, startedAt: new Date(NOW - REALTIME_STARTUP_GRACE_MS - 1).toISOString() };
  assert.equal(isRealtimeSessionStale(lama, NOW), true);
});

test("tenggang awal melebihi batas tunggu penonton 45 detik", () => {
  // Kalau tidak, pemanen membunuh sesi yang masih sah sedang dinantikan.
  assert.ok(REALTIME_STARTUP_GRACE_MS > 45000);
});

test("startedAt boleh berupa angka maupun ISO", () => {
  assert.equal(isRealtimeSessionStale({ lastFragmentAt: 0, startedAt: NOW - 1000 }, NOW), false);
  assert.equal(isRealtimeSessionStale({ lastFragmentAt: 0, startedAt: NOW - 999_999 }, NOW), true);
});

test("startedAt rusak tidak membuat sesi dibunuh tanpa dasar", () => {
  for (const buruk of [undefined, null, "", "bukan tanggal", 0, NaN]) {
    assert.equal(
      isRealtimeSessionStale({ lastFragmentAt: 0, startedAt: buruk }, NOW),
      false,
      String(buruk),
    );
  }
});

test("sesi kosong atau tidak ada tidak dianggap basi maupun layak disajikan", () => {
  assert.equal(isRealtimeSessionStale(null, NOW), false);
  assert.equal(isRealtimeSessionStale(undefined, NOW), false);
  assert.equal(canServeRealtimeSession(null, NOW), false);
  assert.equal(canServeRealtimeSession(undefined, NOW), false);
});

test("sesi sehat boleh disajikan ke penonton baru", () => {
  assert.equal(canServeRealtimeSession({ lastFragmentAt: NOW - 300 }, NOW), true);
});

test("ambang basi sama dengan yang dipakai penilaian HLS", async () => {
  // Satu aliran tidak boleh dinilai hidup oleh satu bagian sistem dan mati
  // oleh bagian lain.
  const { FRAGMENT_STALE_MS } = await import("../src/core/runtimeStatus.js");
  assert.equal(REALTIME_STALE_MS, FRAGMENT_STALE_MS);
});

import test from "node:test";
import assert from "node:assert/strict";
import { shouldStopForIdle } from "../src/core/idleStop.js";

const NOW = 1_760_000_000_000;
const IDLE = 15000;

test("penonton aktif mempertahankan aliran walau lastRequestAt sudah basi", () => {
  /*
    Inti perbaikannya, dan kasus nyata dari produksi: pemutar memanggil
    `/start` sekali lalu hanya mem-ping, sehingga lastRequestAt membeku di
    detik nol sementara penontonnya masih menonton.
  */
  assert.equal(shouldStopForIdle({
    lastRequestAt: NOW - 600_000,
    activeViewers: 1,
    now: NOW,
    idleMs: IDLE,
  }), false);
});

test("tanpa penonton dan permintaan sudah basi, aliran dihentikan", () => {
  assert.equal(shouldStopForIdle({
    lastRequestAt: NOW - IDLE - 1,
    activeViewers: 0,
    now: NOW,
    idleMs: IDLE,
  }), true);
});

test("tepat di ambang belum dihentikan", () => {
  assert.equal(shouldStopForIdle({
    lastRequestAt: NOW - IDLE, activeViewers: 0, now: NOW, idleMs: IDLE,
  }), false);
});

test("penanda jaga-hidup deteksi latar selalu menang", () => {
  assert.equal(shouldStopForIdle({
    lastRequestAt: NOW - 999_999, activeViewers: 0, keepAlive: true, now: NOW, idleMs: IDLE,
  }), false);
});

test("sesi tanpa catatan permintaan tidak dihentikan di sini", () => {
  // Penjaga lain (stall awal, watchdog beku) yang menanganinya.
  for (const kosong of [undefined, null, 0]) {
    assert.equal(shouldStopForIdle({
      lastRequestAt: kosong, activeViewers: 0, now: NOW, idleMs: IDLE,
    }), false, String(kosong));
  }
});

test("jumlah penonton aneh tidak pernah mempertahankan aliran secara keliru", () => {
  for (const aneh of [undefined, null, 0, -1, NaN, "0"]) {
    assert.equal(shouldStopForIdle({
      lastRequestAt: NOW - IDLE - 1, activeViewers: aneh, now: NOW, idleMs: IDLE,
    }), true, String(aneh));
  }
});

test("banyak penonton tetap mempertahankan aliran", () => {
  assert.equal(shouldStopForIdle({
    lastRequestAt: NOW - 600_000, activeViewers: 9, now: NOW, idleMs: IDLE,
  }), false);
});

test("dipanggil tanpa argumen tidak melempar", () => {
  assert.equal(shouldStopForIdle(), false);
});

test("skenario produksi: ping tiap 5 detik selama 2 menit, tidak pernah berhenti", () => {
  /*
    Jeda ping 5 detik dengan masa berlaku penonton 18 detik; selama ping masuk,
    activeViewers tetap 1 dan aliran harus bertahan sepanjang waktu itu.
  */
  const mulai = NOW;
  let berhenti = 0;
  for (let t = 0; t <= 120_000; t += 2500) {
    if (shouldStopForIdle({
      lastRequestAt: mulai,      // membeku, seperti di produksi
      activeViewers: 1,          // ping terus masuk
      now: mulai + t,
      idleMs: IDLE,
    })) berhenti += 1;
  }
  assert.equal(berhenti, 0, "aliran yang ditonton tidak boleh berhenti sekali pun");
});

test("skenario: penonton menutup tab, aliran berhenti setelah ambang", () => {
  const mulai = NOW;
  const tutupPada = 30_000;       // tab ditutup
  const ttlPenonton = 18_000;     // VIEWER_TTL_MS
  let berhentiPada = null;
  for (let t = 0; t <= 120_000; t += 1000) {
    const adaPenonton = t < tutupPada + ttlPenonton ? 1 : 0;
    const terakhirMinta = adaPenonton ? mulai + t : mulai + tutupPada + ttlPenonton;
    if (berhentiPada === null && shouldStopForIdle({
      lastRequestAt: terakhirMinta, activeViewers: adaPenonton, now: mulai + t, idleMs: IDLE,
    })) berhentiPada = t;
  }
  assert.ok(berhentiPada !== null, "aliran yang benar-benar ditinggalkan harus berhenti");
  assert.ok(berhentiPada >= tutupPada, "tapi tidak sebelum penontonnya pergi");
});

import { strict as assert } from "node:assert";
import { test } from "node:test";
import { deriveRuntimeStatus, FRAGMENT_STALE_MS } from "../src/core/runtimeStatus.js";

/**
 * Penjaga status kamera.
 *
 * Kegagalan yang diperbaiki: kamera yang gambarnya jelas tampil di layar tetap
 * dilaporkan "starting". Sebabnya status hanya melihat sesi HLS dan MJPEG,
 * sedangkan dashboard memakai jalur fMP4/MSE yang tidak pernah menulis
 * playlist. Tidak ada galat apa pun — hanya label yang salah selamanya.
 */

test("aliran fMP4 yang fragmennya mengalir berarti online", () => {
  assert.equal(
    deriveRuntimeStatus({ realtime: { fragments: 42, lastFragmentAgeMs: 300 } }),
    "online",
    "inilah kegagalan aslinya: jalur fMP4 tidak pernah dianggap online",
  );
});

test("sesi fMP4 yang belum mengirim fragmen masih starting", () => {
  // Proses sudah jalan tapi gambarnya belum ada — memang belum online.
  assert.equal(deriveRuntimeStatus({ realtime: { fragments: 0, lastFragmentAgeMs: null } }), "starting");
});

test("fragmen yang sudah basi tidak dianggap online", () => {
  /*
    Proses bisa tetap hidup sementara alirannya sudah mati. Tanpa batas usia,
    kamera yang berhenti mengirim gambar akan terus dilaporkan online.
  */
  assert.equal(
    deriveRuntimeStatus({ realtime: { fragments: 99, lastFragmentAgeMs: FRAGMENT_STALE_MS + 1 } }),
    "starting",
  );
  assert.equal(
    deriveRuntimeStatus({ realtime: { fragments: 99, lastFragmentAgeMs: FRAGMENT_STALE_MS } }),
    "online",
  );
});

test("jalur HLS tetap berlaku seperti sebelumnya", () => {
  assert.equal(deriveRuntimeStatus({ hls: { alive: true, status: "running" } }), "online");
  assert.equal(deriveRuntimeStatus({ hls: { alive: true, status: "starting", playlistReady: true } }), "online");
  assert.equal(deriveRuntimeStatus({ hls: { alive: true, status: "starting", playlistReady: false } }), "starting");
});

test("proses HLS yang sudah mati diabaikan", () => {
  assert.equal(deriveRuntimeStatus({ hls: { alive: false, status: "running" } }), null);
});

test("jalur MJPEG tetap berlaku", () => {
  assert.equal(deriveRuntimeStatus({ mjpeg: { alive: true, status: "running" } }), "online");
  assert.equal(deriveRuntimeStatus({ mjpeg: { alive: true, status: "starting" } }), "starting");
});

test("realtime didahulukan atas HLS", () => {
  /*
    Dashboard memakai jalur realtime untuk kamera RTSP. Bila keduanya ada,
    yang menentukan adalah yang benar-benar dilihat penonton.
  */
  assert.equal(
    deriveRuntimeStatus({
      realtime: { fragments: 10, lastFragmentAgeMs: 100 },
      hls: { alive: true, status: "starting", playlistReady: false },
    }),
    "online",
  );
});

test("tanpa sesi apa pun mengembalikan null", () => {
  // null berarti "tidak tahu", sehingga pemanggil memakai status tersimpan.
  assert.equal(deriveRuntimeStatus({}), null);
  assert.equal(deriveRuntimeStatus(), null);
  assert.equal(deriveRuntimeStatus({ realtime: null, hls: null, mjpeg: null }), null);
});

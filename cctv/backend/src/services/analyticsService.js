import path from "node:path";
import { JsonStore } from "../core/jsonStore.js";
import { config } from "../core/config.js";
import { createTracker } from "../core/objectTracker.js";
import { applyCrossing, createCounters, createLineCounter } from "../core/countingLine.js";
import { classifyDetection, summarizeDetections } from "../core/detectionTaxonomy.js";

/**
 * Analitik per kamera: pelacakan objek, penghitungan lintasan, dan cacah
 * sesaat.
 *
 * Bagian yang menghitung sendiri ada di modul murni (objectTracker,
 * countingLine, detectionTaxonomy) supaya bisa diuji tanpa video. Berkas ini
 * hanya menyimpan keadaan per kamera dan menyambungkannya ke pipeline.
 *
 * Cacah kumulatif disimpan PER HARI. Angka yang terus bertambah selamanya
 * tidak berarti apa-apa bagi operator; yang berguna adalah "berapa orang masuk
 * hari ini". Pergantian hari terjadi sendiri saat tanggalnya berubah.
 */

const store = new JsonStore(path.join(config.dataDir, "analytics.json"), {});

/** Keadaan yang hanya hidup di memori — pelacak tidak perlu bertahan restart. */
const states = new Map();

/** Tanggal lokal dalam bentuk YYYY-MM-DD, sebagai kunci cacah harian. */
export function todayKey(now = new Date()) {
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, "0");
  const d = String(now.getDate()).padStart(2, "0");
  return `${y}-${m}-${d}`;
}

function stateFor(cameraId, line) {
  let state = states.get(cameraId);
  if (!state) {
    state = {
      tracker: createTracker(),
      counter: createLineCounter(line),
      counters: createCounters(),
      day: todayKey(),
      live: { human: 0, vehicle: 0, pet: 0, other: 0, vehicleByType: {} },
      lastUpdate: 0,
      pendingSave: false,
    };
    states.set(cameraId, state);
  }
  return state;
}

/** Ganti hari bila tanggal sudah berganti, menyimpan cacah hari sebelumnya. */
async function rollOverIfNeeded(cameraId, state) {
  const today = todayKey();
  if (state.day === today) return;
  await persist(cameraId, state.day, state.counters);
  state.day = today;
  state.counters = createCounters();
  state.counter.reset();
}

async function persist(cameraId, day, counters) {
  await store.update((data) => {
    const forCamera = data[cameraId] || (data[cameraId] = {});
    forCamera[day] = counters;
    /* Simpan 31 hari terakhir saja. Riwayat lebih panjang tidak pernah dibaca
       dashboard dan hanya membuat berkas tumbuh tanpa batas. */
    const days = Object.keys(forCamera).sort();
    while (days.length > 31) delete forCamera[days.shift()];
    return data;
  });
}

/**
 * Masukkan hasil deteksi satu frame.
 *
 * `predictions` adalah keluaran model apa adanya (punya `class`, `bbox`,
 * `score`, `frameWidth`, `frameHeight`). Mengembalikan ringkasan terkini
 * beserta lintasan yang baru terjadi.
 */
export async function ingestDetections(camera, predictions = []) {
  const state = stateFor(camera.id, camera.countingLine);
  await rollOverIfNeeded(camera.id, state);

  // Garis bisa diubah pengguna kapan saja; ikuti setelan terbaru.
  const wanted = camera.countingLine;
  if (wanted && JSON.stringify(state.counter.config) !== JSON.stringify({
    ...state.counter.config, ...wanted,
  })) {
    state.counter.setLine(wanted);
  }

  const detections = (predictions || []).map((p) => {
    const { category, subtype } = classifyDetection(p);
    return { bbox: p.bbox, category, subtype, score: p.score };
  }).filter((d) => d.category === "human" || d.category === "vehicle" || d.category === "pet");

  const tracks = state.tracker.update(detections);

  const frameWidth = predictions[0]?.frameWidth || 0;
  const frameHeight = predictions[0]?.frameHeight || 0;
  const crossings = state.counter.process(tracks, frameWidth, frameHeight);
  for (const crossing of crossings) applyCrossing(state.counters, crossing);

  state.live = summarizeDetections(predictions);
  state.lastUpdate = Date.now();

  /* Simpan hanya saat ada perubahan, dan tidak lebih sering daripada sekali
     per beberapa detik: menulis berkas pada setiap frame akan membebani disk
     tanpa manfaat. */
  if (crossings.length && !state.pendingSave) {
    state.pendingSave = true;
    setTimeout(() => {
      state.pendingSave = false;
      void persist(camera.id, state.day, state.counters).catch(() => {});
    }, 3000).unref?.();
  }

  return { live: state.live, counters: state.counters, crossings, tracks };
}

/** Keadaan analitik satu kamera untuk ditampilkan. */
export function analyticsFor(cameraId) {
  const state = states.get(cameraId);
  if (!state) {
    return {
      cameraId,
      day: todayKey(),
      live: { human: 0, vehicle: 0, pet: 0, other: 0, vehicleByType: {} },
      counters: createCounters(),
      lastUpdate: null,
    };
  }
  return {
    cameraId,
    day: state.day,
    live: state.live,
    counters: state.counters,
    lastUpdate: state.lastUpdate ? new Date(state.lastUpdate).toISOString() : null,
  };
}

export function allAnalytics() {
  return [...states.keys()].map((id) => analyticsFor(id));
}

/** Riwayat harian tersimpan untuk satu kamera. */
export async function historyFor(cameraId) {
  const data = await store.read();
  return data[cameraId] || {};
}

/** Nolkan cacah hari ini. Pelacak ikut dibersihkan agar tidak ada sisa jejak. */
export async function resetCounts(cameraId) {
  const state = states.get(cameraId);
  if (state) {
    state.counters = createCounters();
    state.counter.reset();
    state.tracker.reset();
    await persist(cameraId, state.day, state.counters);
  }
  return analyticsFor(cameraId);
}

export const __testing = { states, stateFor };

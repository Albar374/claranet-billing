/**
 * Snapshot LIVE satu frame untuk thumbnail (daftar kamera billing & APK).
 *
 * Mesin asli tidak punya endpoint ini: UI React selalu memutar video. Daftar
 * kamera di APK cukup menampilkan gambar diam, jadi satu frame diambil
 * langsung dari sumber:
 * - SNAPSHOT (ISAPI): satu GET /picture lewat penjaga kredensial yang sama
 *   dengan pengumpan live (Hikvision mengunci IP setelah login gagal).
 * - Sumber lain: ffmpeg membuka URL sumber dan mengambil satu frame.
 *
 * Hasil di-cache singkat per kamera+profil dan permintaan serentak untuk
 * kamera yang sama digabung, supaya membuka daftar berisi puluhan kamera
 * tidak menelurkan puluhan ffmpeg sekaligus. Jumlah ffmpeg serentak dibatasi.
 */
import { spawn } from "node:child_process";
import { config } from "../core/config.js";
import { buildSourceUrl, isSnapshotSource } from "../core/cctv.js";
import { buildRtspInputArgs } from "./ffmpegArgs.js";
import { fetchSnapshot } from "../modules/devices/hikvisionIsapi.js";
import { galatAutentikasi, kunciPerangkat, penjagaAutentikasi } from "../core/authBackoff.js";
import { gerbangPerangkat } from "../core/snapshotPacing.js";
import { resolveSnapshotChannel } from "./snapshotFeeder.js";

const CACHE_MS = 10_000;
const TIMEOUT_MS = 12_000;
const MAKS_SERENTAK = 3;

const cache = new Map(); // key -> { buf, ts }
const terbang = new Map(); // key -> Promise<Buffer>
let aktif = 0;
const antre = [];

function httpError(message, status) {
  return Object.assign(new Error(message), { status });
}

async function ambilSlot() {
  if (aktif < MAKS_SERENTAK) { aktif += 1; return; }
  await new Promise((resolve) => antre.push(resolve));
  aktif += 1;
}

function lepasSlot() {
  aktif -= 1;
  const next = antre.shift();
  if (next) next();
}

function viaFfmpeg(camera, profile) {
  return new Promise((resolve, reject) => {
    const url = buildSourceUrl(camera, { profile });
    /* Analisis panjang (s.d. 20 dtk untuk kamera yang belum diprobe) tidak
       perlu untuk satu frame JPEG: diganti nilai pendek. */
    const masukan = buildRtspInputArgs(camera, config, { jamDinding: false });
    const ringkas = [];
    for (let i = 0; i < masukan.length; i += 1) {
      if (masukan[i] === "-analyzeduration" || masukan[i] === "-probesize") { i += 1; continue; }
      ringkas.push(masukan[i]);
    }
    const args = [
      "-hide_banner", "-loglevel", "error",
      ...ringkas,
      "-analyzeduration", "5M", "-probesize", "10M",
      "-i", url,
      "-frames:v", "1",
      "-vf", "scale='min(960,iw)':-2",
      "-q:v", "5",
      "-f", "image2", "-c:v", "mjpeg",
      "pipe:1",
    ];
    const child = spawn(config.ffmpegBin, args, { stdio: ["ignore", "pipe", "ignore"] });
    const chunks = [];
    const timer = setTimeout(() => child.kill("SIGKILL"), TIMEOUT_MS);
    child.stdout.on("data", (c) => chunks.push(c));
    child.on("error", (err) => { clearTimeout(timer); reject(httpError(`ffmpeg gagal: ${err.message}`, 500)); });
    child.on("close", () => {
      clearTimeout(timer);
      const buf = Buffer.concat(chunks);
      if (buf.length > 100 && buf[0] === 0xff && buf[1] === 0xd8) resolve(buf);
      else reject(httpError("Kamera tidak mengirim gambar sebelum batas waktu", 504));
    });
  });
}

async function viaIsapi(camera, profile) {
  const device = { ip: camera.ip, httpPort: camera.httpPort || 80, username: camera.username, password: camera.password };
  const kunci = kunciPerangkat(device);
  if (!penjagaAutentikasi.bolehCoba(kunci)) {
    throw httpError("Perangkat sedang dijeda karena menolak kredensial", 503);
  }
  const lepas = await gerbangPerangkat.ambil(kunci);
  try {
    const buf = await fetchSnapshot(device, resolveSnapshotChannel(camera), { sub: profile === "sub", timeoutMs: 8000 });
    penjagaAutentikasi.berhasil(kunci);
    return buf;
  } catch (err) {
    if (galatAutentikasi(err) && !penjagaAutentikasi.dalamJeda(kunci)) {
      penjagaAutentikasi.ditolak(kunci, { kunciDetik: err.kunciDetik ?? null });
    }
    throw httpError("Gagal mengambil snapshot dari perangkat", 504);
  } finally {
    lepas();
  }
}

/** @param camera kamera DENGAN password (revealSecret). */
export async function liveSnapshot(camera, { profile = "sub" } = {}) {
  if (!camera.enabled) throw httpError("Kamera dinonaktifkan", 409);
  const key = `${camera.id}:${profile}`;
  const hit = cache.get(key);
  if (hit && Date.now() - hit.ts < CACHE_MS) return hit.buf;
  if (terbang.has(key)) return terbang.get(key);

  const kerja = (async () => {
    await ambilSlot();
    try {
      const buf = isSnapshotSource(camera) ? await viaIsapi(camera, profile) : await viaFfmpeg(camera, profile);
      cache.set(key, { buf, ts: Date.now() });
      return buf;
    } finally {
      lepasSlot();
    }
  })();
  terbang.set(key, kerja);
  try {
    return await kerja;
  } finally {
    terbang.delete(key);
  }
}

import fs from "node:fs";
import fsp from "node:fs/promises";
import path from "node:path";
import { config } from "../core/config.js";
import { listCameras } from "./cameraService.js";
import { getSettings } from "./recordingService.js";
import { needsBackgroundStream } from "../core/backgroundStream.js";
import { penjagaAutentikasi, kunciPerangkat } from "../core/authBackoff.js";
import {
  startHls,
  stopHls,
  setBackgroundKeepAlive,
  streamRuntimeStatusFor,
  getActiveViewerList,
} from "../stream/streamManager.js";

/*
 * Layanan penyembuhan mandiri (self-healing) dashboard CCTV.
 *
 * Kasus-kasus yang dipelajari dari riwayat proyek ini:
 *  1. Storage rekaman membengkak (107 ribu segmen 2 detik) — pemindaian
 *     berkala atas puluhan ribu berkas membuat thread utama tersendat
 *     berdetik-detik dan halaman berhenti di "Memvalidasi sesi...".
 *     → Jumlah segmen & total byte dipantau; saat menekan performa,
 *       segmen tertua DIBUANG OTOMATIS (auto-prune) sampai target aman.
 *  2. Sesi latar mati diam-diam (ffmpeg SIGKILL, umpan snapshot macet) —
 *     kamera berhenti live & merekam tanpa ada yang menyadari.
 *     → Sesi yang wajib hidup tetapi basi > AMBANG_BASI_MS dihidupkan ulang
 *       lewat jalur resmi streamManager, dengan pendinginan per kamera.
 *  3. Akun DVR terkunci (kasus PATUHA 192.168.47.190, 2026-11-05): DVR
 *     Hikvision mengunci akun sesudah rangkaian percobaan auth gagal;
 *     mencoba terus hanya memperpanjang kunci.
 *     → Perangkat yang sedang dalam jeda authBackoff TIDAK disentuh.
 *  4. Direktori HLS yatim di /tmp/cctv_hls milik kamera yang sudah dihapus.
 *     → Dibereskan agar tmpfs tidak penuh oleh sisa kamera lama.
 *  5. Kemacetan thread utama (event loop) — diukur dari drift setInterval;
 *     menjadi pemicu gabungan untuk auto-prune dan dicatat sebagai insiden.
 *
 * Semua tindakan dibatasi laju, dicatat ke console ([Self-Heal]), ke berkas
 * logs/self-heal.ndjson, dan ringkasannya ditulis ke
 * data/self-heal-status.json setiap siklus. Nonaktifkan dengan
 * SELF_HEAL_ENABLED=0.
 */

const AKTIF = process.env.SELF_HEAL_ENABLED !== "0";
const SIKLUS_MS = 60_000;
const MULAI_MS = 45_000;

const JUMLAH_WASPADA = Number(process.env.SELF_HEAL_COUNT_WARN || 60_000);
const JUMLAH_PANGKAS = Number(process.env.SELF_HEAL_COUNT_PRUNE || 90_000);
const JUMLAH_TARGET = Number(process.env.SELF_HEAL_COUNT_TARGET || 70_000);
const UMUR_MINIMAL_PANGKAS_MS = 30 * 60_000; // jangan sentuh segmen < 30 menit
const MAKS_HAPUS_PER_SIKLUS = 20_000;

const AMBANG_BASI_MS = 4 * 60_000;
const PENDINGINAN_KAMERA_MS = 10 * 60_000;
const MAKS_RESTART_PER_JAM = 3;
const MAKS_RESTART_PER_SIKLUS = 6;

const LAG_WASPADA_MS = 1_500;

const jedaSejenak = () => new Promise((r) => setImmediate(r));

let timerSiklus = null;
let timerLag = null;
let sedangBerjalan = false;

const status = {
  mulaiSejak: null,
  cekTerakhir: null,
  jumlahSegmen: null,
  byteRekaman: null,
  kuotaByte: null,
  lagP95Ms: null,
  tindakanTerakhir: [],
  totalTindakan: 0,
  totalSegmenDipangkas: 0,
  totalSesiDipulihkan: 0,
};

const riwayatRestart = new Map(); // id kamera -> [timestamp percobaan]
const sampelLag = []; // drift ms, maks 300 sampel terakhir

function catat(tindakan, detail = {}) {
  const entri = { waktu: new Date().toISOString(), tindakan, ...detail };
  status.tindakanTerakhir.unshift(entri);
  status.tindakanTerakhir = status.tindakanTerakhir.slice(0, 50);
  status.totalTindakan += 1;
  console.log(`[Self-Heal] ${tindakan} ${JSON.stringify(detail)}`);
  const berkas = path.join(config.logDir, "self-heal.ndjson");
  fsp
    .mkdir(config.logDir, { recursive: true })
    .then(() => fsp.appendFile(berkas, JSON.stringify(entri) + "\n"))
    .catch(() => {});
}

async function tulisStatus() {
  try {
    await fsp.mkdir(config.dataDir, { recursive: true });
    await fsp.writeFile(
      path.join(config.dataDir, "self-heal-status.json"),
      JSON.stringify(status, null, 2),
    );
  } catch { /* status hanya ringkasan; gagal menulis tidak fatal */ }
}

/* ── Pemindaian storage: ringan (nama saja) + dalam (dengan ukuran) ── */

async function pindaiJumlahSegmen() {
  const basis = path.join(config.storageDir, "record_hls");
  let jumlah = 0;
  let dirKamera = [];
  try {
    dirKamera = await fsp.readdir(basis);
  } catch {
    return { jumlah, dirKamera: [] };
  }
  for (const dir of dirKamera) {
    try {
      const berkas = await fsp.readdir(path.join(basis, dir));
      jumlah += berkas.filter((b) => b.startsWith("seg_") && b.endsWith(".ts")).length;
    } catch { /* abaikan dir yang hilang di tengah jalan */ }
    await jedaSejenak();
  }
  return { jumlah, dirKamera };
}

async function pangkasStorage(alasan, targetJumlah) {
  // Nama segmen rekaman memuat waktu pembuatannya: seg_<unix>.ts (strftime %s).
  // Usia & urutan tertua dibaca dari NAMA — tanpa stat sama sekali, supaya
  // memangkas 100 ribu segmen tidak berubah menjadi badai stat yang justru
  // membuat thread utama tersendat (pelajaran dari versi pertama layanan ini).
  const basis = path.join(config.storageDir, "record_hls");
  const batasNama = Math.floor((Date.now() - UMUR_MINIMAL_PANGKAS_MS) / 1000);
  let dirKamera = [];
  try {
    dirKamera = await fsp.readdir(basis);
  } catch {
    return 0;
  }
  const kandidat = [];
  let jumlahAwal = 0;
  for (const dir of dirKamera) {
    let berkas = [];
    try {
      berkas = await fsp.readdir(path.join(basis, dir));
    } catch {
      continue;
    }
    for (const nama of berkas) {
      const cocok = /^seg_(\d+)\.ts$/.exec(nama);
      if (!cocok) continue;
      jumlahAwal += 1;
      const detik = Number(cocok[1]);
      if (detik < batasNama) kandidat.push({ path: path.join(basis, dir, nama), detik });
    }
    await jedaSejenak();
  }
  kandidat.sort((a, b) => a.detik - b.detik);
  let terhapus = 0;
  let sisa = jumlahAwal;
  for (const k of kandidat) {
    if (terhapus >= MAKS_HAPUS_PER_SIKLUS || sisa <= targetJumlah) break;
    try {
      await fsp.unlink(k.path);
      terhapus += 1;
      sisa -= 1;
    } catch { /* sudah hilang */ }
    if (terhapus % 200 === 0) await jedaSejenak();
  }
  status.totalSegmenDipangkas += terhapus;
  catat("pangkas-storage", {
    alasan,
    terhapus,
    jumlahSebelum: jumlahAwal,
    jumlahSesudah: sisa,
  });
  return terhapus;
}

/* ── Pemulihan sesi latar yang mati/basi ── */

async function segmenLiveTerbaru(id) {
  const basis = path.join("/tmp/cctv_hls", id);
  let terbaru = 0;
  let subDirs = [basis];
  try {
    const isi = await fsp.readdir(basis, { withFileTypes: true });
    subDirs = [basis, ...isi.filter((e) => e.isDirectory()).map((e) => path.join(basis, e.name))];
  } catch {
    return 0;
  }
  for (const dir of subDirs) {
    try {
      const berkas = await fsp.readdir(dir);
      for (const nama of berkas) {
        if (!nama.endsWith(".ts")) continue;
        try {
          const st = await fsp.stat(path.join(dir, nama));
          if (st.mtime.getTime() > terbaru) terbaru = st.mtime.getTime();
        } catch { /* abaikan */ }
      }
    } catch { /* abaikan */ }
  }
  return terbaru;
}

function bolehRestart(id, sekarang) {
  const daftar = (riwayatRestart.get(id) || []).filter((t) => sekarang - t < 3_600_000);
  riwayatRestart.set(id, daftar);
  if (daftar.length >= MAKS_RESTART_PER_JAM) return false;
  const terakhir = daftar[daftar.length - 1] || 0;
  return sekarang - terakhir >= PENDINGINAN_KAMERA_MS;
}

async function pulihkanSesi(cameras) {
  const sekarang = Date.now();
  let dipulihkan = 0;
  for (const camera of cameras) {
    if (dipulihkan >= MAKS_RESTART_PER_SIKLUS) break;
    if (!needsBackgroundStream(camera)) continue;
    // Kasus kunci DVR: perangkat dalam jeda autentikasi jangan disentuh.
    try {
      if (penjagaAutentikasi.dalamJeda(kunciPerangkat(camera))) continue;
    } catch { /* kunci tak terbaca; lanjut dengan hati-hati */ }

    const terbaru = await segmenLiveTerbaru(camera.id);
    const basi = !terbaru || sekarang - terbaru >= AMBANG_BASI_MS;
    if (!basi) continue;
    // Sesi zombie ikut dipulihkan: runtime boleh mengaku "running", tetapi
    // bila segmen live sudah basi penonton hanya melihat layar berhenti.
    if (getActiveViewerList(camera.id).length > 0) continue;
    if (!bolehRestart(camera.id, sekarang)) continue;

    riwayatRestart.get(camera.id).push(sekarang);
    try {
      await stopHls(camera.id).catch(() => {});
      const sesi = await startHls(camera.id, camera.streamType, { preferProfile: "sub" });
      if (sesi) setBackgroundKeepAlive(camera.id, true);
      dipulihkan += 1;
      status.totalSesiDipulihkan += 1;
      catat("pulihkan-sesi", { kamera: camera.name, id: camera.id });
    } catch (err) {
      catat("pulihkan-sesi-gagal", { kamera: camera.name, id: camera.id, galat: String(err?.message || err) });
    }
    await jedaSejenak();
  }
  return dipulihkan;
}

/* ── Direktori HLS yatim ── */

async function bereskanHlsYatim(cameras) {
  const sah = new Set(cameras.map((c) => c.id));
  let isi = [];
  try {
    isi = await fsp.readdir("/tmp/cctv_hls");
  } catch {
    return;
  }
  let dibersihkan = 0;
  for (const nama of isi) {
    if (dibersihkan >= 10) break;
    if (sah.has(nama)) continue;
    try {
      await fsp.rm(path.join("/tmp/cctv_hls", nama), { recursive: true, force: true });
      dibersihkan += 1;
      catat("bersihkan-hls-yatim", { dir: nama });
    } catch { /* abaikan */ }
    await jedaSejenak();
  }
}

/* ── Audit transcode (deteksi saja, tanpa mengubah konfigurasi) ── */

let auditTerakhir = 0;
function auditTranscode(cameras) {
  const sekarang = Date.now();
  if (sekarang - auditTerakhir < 30 * 60_000) return;
  auditTerakhir = sekarang;
  const mencurigakan = cameras.filter(
    (c) =>
      c.enabled &&
      c.sourceType === "RTSP" &&
      c.hlsMode === "transcode" &&
      String(c.videoCodec).toLowerCase() === "h264" &&
      String(c.subVideoCodec || "h264").toLowerCase() === "h264",
  );
  if (mencurigakan.length > 0) {
    catat("audit-transcode", {
      catatan: "kamera H.264 tersetel transcode; pertimbangkan mode copy",
      kamera: mencurigakan.map((c) => c.name),
    });
  }
}

/* Jalankan satu fase dengan batas waktu: satu fase yang menggantung tidak
   boleh membekukan seluruh layanan (pernah terjadi: status berhenti
   diperbarui >25 menit karena satu siklus tidak pernah selesai). */
async function denganBatas(fn, nama, batasMs = 50_000) {
  let timer;
  try {
    return await Promise.race([
      fn(),
      new Promise((_, tolak) => {
        timer = setTimeout(() => tolak(new Error(`fase ${nama} melewati ${batasMs}ms`)), batasMs);
      }),
    ]);
  } finally {
    clearTimeout(timer);
  }
}

/* ── Siklus utama ── */

async function siklus() {
  if (sedangBerjalan) return;
  sedangBerjalan = true;
  try {
    status.cekTerakhir = new Date().toISOString();
    const lagTersusun = [...sampelLag].sort((a, b) => a - b);
    status.lagP95Ms = lagTersusun.length
      ? Math.round(lagTersusun[Math.min(lagTersusun.length - 1, Math.floor(lagTersusun.length * 0.95))])
      : null;

    await tulisStatus();
    const cameras = await listCameras({ revealSecret: true });
    const { jumlah } = await pindaiJumlahSegmen();
    status.jumlahSegmen = jumlah;

    let settings = null;
    try {
      settings = await getSettings();
    } catch { /* pengaturan tak terbaca; lewati pemicu byte */ }
    const kuotaByte = settings ? settings.maxStorageGb * 1024 * 1024 * 1024 : null;
    status.kuotaByte = kuotaByte;

    const lagTinggi = status.lagP95Ms != null && status.lagP95Ms > LAG_WASPADA_MS;
    const tekanJumlah = jumlah > JUMLAH_PANGKAS || (jumlah > JUMLAH_WASPADA && lagTinggi);

    if (tekanJumlah) {
      catat("tekanan-storage", { jumlahSegmen: jumlah, lagP95Ms: status.lagP95Ms });
      // Sengaja TIDAK memanggil runStorageCleanup() di sini: pembersihan
      // kuota berjalan sendiri tiap 30 menit, dan menunggu sapuan penuhnya
      // pernah membuat siklus ini menggantung belasan menit. Pangkas di
      // bawah adalah jalur cepat khusus jumlah segmen.
      await denganBatas(() => pangkasStorage(
        lagTinggi ? "jumlah segmen tinggi + thread utama tersendat" : "jumlah segmen melewati ambang",
        JUMLAH_TARGET,
      ), "pangkas-storage");
      const sesudah = await pindaiJumlahSegmen();
      status.jumlahSegmen = sesudah.jumlah;
    }

    await denganBatas(() => pulihkanSesi(cameras), "pulihkan-sesi");
    await denganBatas(() => bereskanHlsYatim(cameras), "hls-yatim");
    auditTranscode(cameras);
    await tulisStatus();
  } catch (err) {
    console.error("[Self-Heal] siklus gagal:", err?.message || err);
  } finally {
    sedangBerjalan = false;
  }
}

export function startSelfHealingWorker() {
  if (!AKTIF) {
    console.log("[Self-Heal] nonaktif (SELF_HEAL_ENABLED=0)");
    return;
  }
  if (timerSiklus) return;
  status.mulaiSejak = new Date().toISOString();
  // Sentinel kemacetan thread utama: drift setInterval 1 detik.
  let target = Date.now() + 1000;
  timerLag = setInterval(() => {
    const kini = Date.now();
    const drift = Math.max(0, kini - target);
    target = kini + 1000;
    sampelLag.push(drift);
    if (sampelLag.length > 300) sampelLag.shift();
  }, 1000);
  timerLag.unref?.();
  setTimeout(() => void siklus(), MULAI_MS).unref?.();
  timerSiklus = setInterval(() => void siklus(), SIKLUS_MS);
  timerSiklus.unref?.();
  console.log("[Self-Heal] aktif: pantau storage, sesi, dan kemacetan thread utama tiap 60 detik");
}

export function stopSelfHealingWorker() {
  if (timerSiklus) clearInterval(timerSiklus);
  if (timerLag) clearInterval(timerLag);
  timerSiklus = null;
  timerLag = null;
}

export function getSelfHealStatus() {
  return status;
}

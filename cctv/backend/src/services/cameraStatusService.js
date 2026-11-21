import net from "node:net";
import http from "node:http";
import { listCameras, markCameraStatus } from "./cameraService.js";
import { isSnapshotSource } from "../core/cctv.js";
import { penjagaAutentikasi, kunciPerangkat } from "../core/authBackoff.js";

/*
  Pemeriksa status kamera: "online" harus berarti perangkatnya hidup dan
  terjangkau, bukan "sedang ditonton seseorang".

  Sebelumnya status hanya ditulis oleh jalur stream (starting saat sesi
  dibuka, online saat playlist siap, offline saat sesi mati). Akibatnya
  kamera yang sehat tetapi tidak sedang dibuka selalu terbaca offline di
  ringkasan dashboard — dari 49 kamera hanya yang berdeteksi pintar (yang
  alirannya memang dijaga hidup) yang terbaca online.

  Pemeriksa ini sengaja DANGKAL: cukup buktikan perangkat merespons di
  jaringan. Tanpa kredensial (respons 401 pun bukti hidup, dan tidak akan
  memicu jeda penolakan sandi per perangkat di authBackoff), tanpa menarik
  video, tanpa menyalakan ffmpeg. Stream tetap menyala sesuai permintaan;
  yang berubah hanya kejujuran angkanya.

  Aturan mainnya:
  - Kamera nonaktif (enabled=false) tidak disentuh; tampilannya memang beda.
  - Status "online" yang baru saja dipelihara jalur stream (lastSeen segar)
    tidak ditimpa — jalur stream tahu lebih banyak daripada probe jaringan.
  - Turun ke offline butuh DUA kegagalan beruntun supaya satu timeout
    sesaat tidak membuat status berkedip; naik ke online cukup satu sukses.
  - Status hanya ditulis saat berubah, supaya cameras.json tidak ditulis
    ulang percuma setiap sapuan.
  - Kamera SNAPSHOT yang perangkatnya sedang menolak kredensial atau mengunci
    IP ini (core/authBackoff.js) BUKAN online: halaman loginnya menjawab,
    tetapi gambarnya tidak bisa diambil. Terukur 6 Nov pada PATUHA: probe
    menulis online, sesi menulis starting/offline — status berganti tiap
    beberapa detik. Kini tetap offline sampai perangkat menerima lagi.
*/

const JEDA_SWEEP_MS = Number(process.env.STATUS_PROBE_INTERVAL_MS || 60000);
const MULAI_PERTAMA_MS = 15000;
const BATAS_GAGAL = 2;
const SERENTAK = 6;
const TIMEOUT_MS = 3000;
const SEGAR_MS = 120000;

const gagalBeruntun = new Map();
let timer = null;
let sedangJalan = false;

function probeTcp(host, port) {
  return new Promise((resolve) => {
    const soket = net.connect({ host, port });
    const selesai = (ok) => { soket.destroy(); resolve(ok); };
    soket.setTimeout(TIMEOUT_MS, () => selesai(false));
    soket.once("connect", () => selesai(true));
    soket.once("error", () => selesai(false));
  });
}

function probeHttp(host, port, path) {
  return new Promise((resolve) => {
    const req = http.get({ host, port, path: path || "/", timeout: TIMEOUT_MS, agent: false }, (res) => {
      res.resume();
      resolve(true);
    });
    req.once("timeout", () => { req.destroy(); resolve(false); });
    req.once("error", () => resolve(false));
  });
}

/** Fungsi probe untuk satu kamera, atau null bila targetnya tidak diketahui. */
function targetProbe(camera) {
  if (camera.sourceType === "SNAPSHOT") {
    if (!camera.ip) return null;
    return () => probeHttp(camera.ip, camera.httpPort || 80, camera.sourcePath || "/");
  }
  let host = camera.ip;
  let port = camera.rtspPort || 554;
  try {
    const u = new URL(camera.rtspUrl);
    if (u.hostname) { host = u.hostname; port = Number(u.port) || port; }
  } catch { /* rtspUrl tak terbaca: pakai ip + rtspPort kamera */ }
  if (!host) return null;
  return () => probeTcp(host, port);
}

async function sapuSekali() {
  if (sedangJalan) return;
  sedangJalan = true;
  try {
    const cameras = await listCameras();
    const kini = Date.now();
    const calon = cameras.filter((camera) => {
      if (!camera?.id || !camera.enabled) return false;
      if (camera.status === "online" && camera.lastSeen
        && kini - new Date(camera.lastSeen).getTime() < SEGAR_MS) return false;
      return true;
    });
    let terjangkau = 0;
    const mati = [];
    const ditolak = [];
    for (let i = 0; i < calon.length; i += SERENTAK) {
      const grup = calon.slice(i, i + SERENTAK);
      // eslint-disable-next-line no-await-in-loop
      await Promise.all(grup.map(async (camera) => {
        if (isSnapshotSource(camera) && penjagaAutentikasi.dalamJeda(kunciPerangkat(camera))) {
          ditolak.push(camera.name || camera.id);
          if (camera.status !== "offline") await markCameraStatus(camera.id, { status: "offline" });
          return;
        }
        const probe = targetProbe(camera);
        if (!probe) return;
        const ok = await probe();
        if (ok) {
          gagalBeruntun.set(camera.id, 0);
          terjangkau += 1;
          if (camera.status !== "online") {
            await markCameraStatus(camera.id, { status: "online", lastSeen: new Date().toISOString() });
          }
        } else {
          const n = (gagalBeruntun.get(camera.id) || 0) + 1;
          gagalBeruntun.set(camera.id, n);
          if (n >= BATAS_GAGAL) {
            mati.push(camera.name || camera.id);
            if (camera.status !== "offline") {
              await markCameraStatus(camera.id, { status: "offline" });
            }
          }
        }
      }));
    }
    console.log(`[Status Kamera] ${terjangkau} terjangkau, ${mati.length} tak terjangkau${mati.length ? `: ${mati.join(", ")}` : ""}${ditolak.length ? `; ${ditolak.length} perangkat menolak/mengunci login: ${ditolak.join(", ")}` : ""}`);
  } catch (err) {
    console.error("[Status Kamera] sapuan gagal:", err.message);
  } finally {
    sedangJalan = false;
  }
}

export function startCameraStatusWorker() {
  if (timer) return;
  setTimeout(() => void sapuSekali(), MULAI_PERTAMA_MS);
  timer = setInterval(() => void sapuSekali(), JEDA_SWEEP_MS);
}

export function stopCameraStatusWorker() {
  if (timer) clearInterval(timer);
  timer = null;
}

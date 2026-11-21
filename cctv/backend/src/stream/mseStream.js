import { spawn } from "node:child_process";
import { config } from "../core/config.js";
import { getCamera, markCameraStatus, logCameraError } from "../services/cameraService.js";
import { isSnapshotSource, normalizeStreamProfile } from "../core/cctv.js";
import { isRealtimeSessionStale, canServeRealtimeSession } from "../core/realtimeHealth.js";
import { buildFmp4Args } from "./ffmpegArgs.js";
import { createBoxSplitter, INIT_BOXES, readAvcCodec } from "./mp4Boxes.js";
import { classifyStreamError } from "./streamError.js";

/**
 * Live view realtime lewat fragmented MP4 + MediaSource.
 *
 * Jalur ini berdampingan dengan HLS, tidak menggantikannya. HLS tetap dipakai
 * untuk rekaman, playback, dan sebagai cadangan; jalur ini khusus untuk
 * menonton langsung, di mana keterlambatan HLS terasa mengganggu: pemutar HLS
 * harus menunggu satu segmen selesai ditulis lalu menahan beberapa segmen
 * sebagai buffer, dan panjang segmen tidak selalu bisa diatur karena dalam mode
 * copy ffmpeg hanya boleh memotong di keyframe.
 *
 * Satu proses ffmpeg per kamera, dibagi ke semua penonton — sama seperti sesi
 * HLS. Penonton yang baru bergabung dikirimi segmen inisialisasi yang disimpan,
 * lalu ikut menerima fragmen yang sedang mengalir.
 */

/*
  Kunci peta memuat PROFIL, bukan hanya id kamera.

  Satu kamera bisa ditonton dalam dua bentuk sekaligus: grid memakai
  sub-stream yang ringan, sementara satu kamera yang dibuka besar memakai
  main-stream. Keduanya proses ffmpeg terpisah dan tidak boleh saling menimpa.
*/
const sessions = new Map();

function sessionKey(id, profile) {
  return id + ":" + normalizeStreamProfile(profile);
}

/**
 * Berhenti setelah sekian lama tanpa penonton.
 *
 * Sengaja tidak pendek: memulai ulang sebuah sesi berarti menyambung RTSP,
 * menganalisis, lalu menunggu keyframe berikutnya — pada NVR di lapangan itu
 * beberapa detik layar hitam. Menahan sesi sebentar membuat pindah halaman
 * atau menutup-buka kamera terasa seketika.
 */
const IDLE_MS = 60000;

/**
 * Penjaga, bukan pengatur giliran.
 *
 * Nilainya sengaja longgar. Sempat dicoba 3, dengan dugaan bahwa penyambungan
 * serentak ke perangkat yang sama saling memperlambat — ternyata keliru:
 * membuka 10 kamera tanpa antrean membuat yang terakhir siap pada 15,8 detik,
 * sedangkan dengan antrean 3 justru mundur ke 19,9 detik. Biaya mulai ternyata
 * didominasi menunggu keyframe berikutnya dari kamera (GOP 4 detik), bukan
 * kontensi, dan mengantre hanya menambahkan penundaan di atasnya.
 *
 * Yang tersisa di sini hanya pagar terhadap lonjakan yang tidak wajar.
 */
const MAX_CONCURRENT_STARTS = 12;
/** Batas antrean per penonton; di atasnya fragmen dibuang, tidak ditumpuk. */
const MAX_PENDING_BYTES = 4 * 1024 * 1024;

export function supportsRealtime(camera) {
  /*
    Sumber snapshot membaca dari stdin yang diisi pemasok di dalam proses, jadi
    ia tidak bisa dijalankan sebagai proses kedua yang berdiri sendiri. Lagi
    pula lajunya hanya 5-7 fps dan sudah tampil sekitar 3 detik lewat HLS, jadi
    tidak ada yang perlu diperbaiki di situ.
  */
  if (!camera || isSnapshotSource(camera)) return false;
  return camera.sourceType === "RTSP" || camera.sourceType === "RTSP+ONVIF";
}

function stopSession(key, session) {
  if (session.idleTimer) clearTimeout(session.idleTimer);
  session.idleTimer = null;
  sessions.delete(key);
  const child = session.child;
  if (child && child.exitCode === null && child.signalCode === null) {
    child.kill("SIGTERM");
    const hard = setTimeout(() => {
      if (child.exitCode === null && child.signalCode === null) child.kill("SIGKILL");
    }, 2000);
    hard.unref?.();
  }
}

function scheduleIdleStop(key, session) {
  if (session.idleTimer) clearTimeout(session.idleTimer);
  session.idleTimer = setTimeout(() => {
    if (session.clients.size === 0) stopSession(key, session);
  }, IDLE_MS);
  session.idleTimer.unref?.();
}

/** Kirim satu potongan ke penonton, membuangnya bila penonton tertinggal jauh. */
function writeTo(client, chunk) {
  if (client.res.writableEnded || client.res.destroyed) return;
  /*
    Video langsung: penonton yang lambat lebih baik kehilangan fragmen daripada
    menumpuk antrean yang membuatnya makin tertinggal. Menumpuk hanya menunda
    gambar yang sudah basi.
  */
  if (client.res.writableLength > MAX_PENDING_BYTES) {
    client.dropped += 1;
    return;
  }
  client.res.write(chunk);
}

function broadcast(session, chunk) {
  for (const client of session.clients) writeTo(client, chunk);
}

/*
  PEMANEN SESI BASI.

  `scheduleIdleStop` saja tidak cukup: ia hanya bekerja ketika jumlah penonton
  mencapai nol, dan penonton hantu — soket mati yang tidak pernah memancarkan
  "close" — membuat hitungan itu tidak pernah turun. Dua sesi di produksi
  karena itu hidup tiga hari penuh dengan ffmpeg yang terus berjalan dan ~3 GB
  terbuang per sesi, untuk gambar yang tidak sampai ke siapa pun.

  Pemanen ini melihat bukti aliran, bukan jumlah penonton. Selang 10 detik
  cukup rapat untuk membereskan sesi mati sebelum pengguna menatap layar
  abu-abu lama, dan cukup jarang untuk tidak berarti apa-apa bagi beban.
*/
const REAPER_INTERVAL_MS = 10000;

const reaper = setInterval(() => {
  const now = Date.now();
  for (const [key, session] of [...sessions.entries()]) {
    if (!isRealtimeSessionStale(session, now)) continue;
    const umurMs = session.lastFragmentAt ? now - session.lastFragmentAt : null;
    console.warn(
      `[Realtime] sesi ${session.id} (${session.profile}) basi; dihentikan. `
      + `fragmen=${session.fragments} usiaFragmenTerakhir=${umurMs === null ? "belum pernah" : umurMs + "ms"} `
      + `penonton=${session.clients.size}`,
    );
    stopSession(key, session);
  }
}, REAPER_INTERVAL_MS);
reaper.unref?.();

let startsInFlight = 0;
const startQueue = [];

function releaseStartSlot() {
  startsInFlight -= 1;
  const next = startQueue.shift();
  if (next) {
    startsInFlight += 1;
    next();
  }
}

/** Tunggu giliran menyambung, agar perangkat tidak diserbu sekaligus. */
function acquireStartSlot() {
  if (startsInFlight < MAX_CONCURRENT_STARTS) {
    startsInFlight += 1;
    return Promise.resolve();
  }
  return new Promise((resolve) => startQueue.push(resolve));
}

async function createSession(id, profile) {
  const camera = await getCamera(id, { revealSecret: true });
  if (!camera) return null;
  if (!camera.enabled) throw Object.assign(new Error("Kamera dinonaktifkan"), { status: 409 });
  if (!supportsRealtime(camera)) {
    throw Object.assign(new Error("Kamera ini tidak mendukung mode realtime"), { status: 409 });
  }

  // Tunggu giliran sebelum menyambung ke perangkat; slot dilepas begitu
  // inisialisasi siap atau prosesnya mati.
  await acquireStartSlot();
  const key = sessionKey(id, profile);
  if (sessions.has(key)) { releaseStartSlot(); return sessions.get(key); }

  const args = buildFmp4Args({ camera, options: config, profile });
  const child = spawn(config.ffmpegBin, args, { stdio: ["ignore", "pipe", "pipe"] });

  const session = {
    id,
    key,
    profile: normalizeStreamProfile(profile),
    child,
    pid: child.pid,
    startedAt: new Date().toISOString(),
    clients: new Set(),
    /* Segmen inisialisasi (ftyp+moov) disimpan: setiap penonton baru harus
       menerimanya lebih dulu, termasuk yang bergabung jauh belakangan. */
    init: null,
    initParts: [],
    codec: null,
    /* moof ditahan sampai mdat pasangannya tiba, supaya penonton tidak pernah
       menerima fragmen setengah jadi. */
    pendingMoof: null,
    fragments: 0,
    bytes: 0,
    lastFragmentAt: 0,
    rawError: "",
    idleTimer: null,
    slotReleased: false,
  };
  sessions.set(key, session);

  const split = createBoxSplitter((type, box) => {
    if (INIT_BOXES.has(type)) {
      session.initParts.push(box);
      if (type === "moov") {
        session.codec = readAvcCodec(box);
        session.init = Buffer.concat(session.initParts);
        if (!session.slotReleased) { session.slotReleased = true; releaseStartSlot(); }
        for (const client of session.clients) {
          if (!client.sentInit) {
            client.sentInit = true;
            writeTo(client, session.init);
          }
        }
      }
      return;
    }
    if (type === "moof") {
      session.pendingMoof = box;
      return;
    }
    if (type === "mdat" && session.pendingMoof) {
      const fragment = Buffer.concat([session.pendingMoof, box]);
      session.pendingMoof = null;
      session.fragments += 1;
      session.bytes += fragment.length;
      session.lastFragmentAt = Date.now();
      broadcast(session, fragment);
    }
    // Kotak lain (mis. mfra di akhir) tidak berguna untuk pemutaran langsung.
  });

  child.stdout.on("data", (chunk) => {
    try {
      split(chunk);
    } catch (err) {
      // Aliran rusak: hentikan daripada mengirim data cacat ke peramban.
      session.rawError += `\n${err.message}`;
      stopSession(key, session);
    }
  });

  child.stderr.on("data", (chunk) => {
    session.rawError = `${session.rawError}${chunk.toString()}`.slice(-4000);
  });

  child.on("close", async (code, signal) => {
    if (!session.slotReleased) { session.slotReleased = true; releaseStartSlot(); }
    sessions.delete(key);
    for (const client of session.clients) {
      if (!client.res.writableEnded) client.res.end();
    }
    session.clients.clear();
    if (code !== 0 && signal !== "SIGTERM" && session.fragments === 0) {
      await markCameraStatus(id, { status: "offline" }).catch(() => {});
      await logCameraError(id, `Realtime stream gagal (code ${code})`).catch(() => {});
    }
  });

  child.on("error", (err) => {
    session.rawError += `\n${err.message}`;
    stopSession(key, session);
  });

  return session;
}

/**
 * Sambungkan satu penonton. Respons dibiarkan terbuka dan diisi terus-menerus
 * (HTTP chunked), jadi pemanggil tidak boleh menutupnya sendiri.
 *
 * Mengembalikan sesi bila inisialisasi sudah terkirim, atau null bila stream
 * tidak kunjung menghasilkan apa pun sampai batas waktu.
 */
export async function attachRealtimeViewer(id, res, { timeoutMs = 45000, profile = "main" } = {}) {
  const key = sessionKey(id, profile);
  let session = sessions.get(key);

  /*
    Sesi basi DIBUANG, tidak dipakai ulang.

    Tanpa penjaga ini, sesi yang alirannya sudah berhenti tetap punya
    `session.init` dari entah berapa lama lalu. Cabang `if (session.init)` di
    bawah akan mengirim segmen inisialisasi itu dan melaporkan berhasil,
    sehingga peramban menerima header lalu tidak pernah menerima satu fragmen
    media pun — video abu-abu selamanya, tanpa galat yang terlihat. Terukur di
    produksi dengan fragmen terakhir berumur 73 jam.
  */
  if (session && !canServeRealtimeSession(session)) {
    stopSession(key, session);
    session = null;
  }

  if (!session) session = await createSession(id, profile);
  if (!session) return null;

  const client = { res, sentInit: false, dropped: 0 };
  session.clients.add(client);
  if (session.idleTimer) {
    clearTimeout(session.idleTimer);
    session.idleTimer = null;
  }

  res.on("close", () => {
    session.clients.delete(client);
    if (session.clients.size === 0) scheduleIdleStop(key, session);
  });

  if (session.init) {
    client.sentInit = true;
    res.write(session.init);
    return session;
  }

  return new Promise((resolve) => {
    const timer = setTimeout(() => {
      clearInterval(check);
      if (client.sentInit) {
        resolve(session);
        return;
      }
      session.clients.delete(client);
      if (session.clients.size === 0) scheduleIdleStop(key, session);
      resolve(null);
    }, timeoutMs);
    timer.unref?.();

    const check = setInterval(() => {
      if (client.sentInit || session.init) {
        clearInterval(check);
        clearTimeout(timer);
        resolve(session);
      } else if (!sessions.has(key)) {
        clearInterval(check);
        clearTimeout(timer);
        resolve(null);
      }
    }, 100);
    check.unref?.();
  });
}

/**
 * Hentikan SEMUA sesi realtime, untuk dipakai saat proses akan berakhir.
 *
 * KENAPA INI HARUS ADA
 * `stopAllStreams` di streamManager hanya memanggil `stopHls` dan membersihkan
 * sesi MJPEG — sesi realtime tidak pernah ikut dihentikan. Akibatnya setiap
 * kali backend dimatikan atau di-restart, setiap proses ffmpeg realtime yang
 * sedang aktif kehilangan induknya dan terus berjalan tanpa batas.
 *
 * Terukur di produksi: dua proses ffmpeg dari 14 Okt 2026 masih berjalan pada
 * 17 Okt dengan `ppid=1`, masing-masing sudah menghabiskan ~28 menit waktu CPU
 * dan ~3 GB keluaran, untuk gambar yang tidak sampai ke siapa pun. Jumlahnya
 * bertambah setiap restart, dan tidak ada apa pun di sistem yang akan
 * membereskannya — pemanen sesi basi pun hanya melihat peta di memori proses
 * yang baru, yang sudah tidak lagi mengenal proses-proses itu.
 *
 * @returns {number} berapa sesi yang dihentikan
 */
export function stopAllRealtime() {
  let jumlah = 0;
  for (const [key, session] of [...sessions.entries()]) {
    stopSession(key, session);
    jumlah += 1;
  }
  if (jumlah > 0) console.log(`[Realtime] ${jumlah} sesi dihentikan saat proses berakhir.`);
  return jumlah;
}

export function realtimeError(id, profile = "main") {
  const session = sessions.get(sessionKey(id, profile));
  return session ? classifyStreamError(session.rawError) : null;
}

export function realtimeStatus() {
  const now = Date.now();
  return [...sessions.values()].map((s) => ({
    id: s.id,
    profile: s.profile,
    pid: s.pid,
    startedAt: s.startedAt,
    viewers: s.clients.size,
    codec: s.codec,
    fragments: s.fragments,
    bytes: s.bytes,
    lastFragmentAgeMs: s.lastFragmentAt ? now - s.lastFragmentAt : null,
  }));
}

/** Hentikan semua profil untuk satu kamera. */
export async function stopRealtime(id) {
  let stopped = false;
  for (const [key, session] of [...sessions.entries()]) {
    if (session.id !== id) continue;
    stopSession(key, session);
    stopped = true;
  }
  return stopped;
}

export const __testing = { sessions, IDLE_MS, MAX_PENDING_BYTES };

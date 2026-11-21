import net from "node:net";
import http from "node:http";
import https from "node:https";
import { spawn } from "node:child_process";
import { URL } from "node:url";
import path from "node:path";
import { JsonStore } from "../core/jsonStore.js";
import { config } from "../core/config.js";
import { buildSourceUrl, isSnapshotSource, normalizeCamera, publicCamera } from "../core/cctv.js";
import { ujiSnapshot } from "../stream/snapshotProbe.js";
import { readGroupMap, withGroupProfiles } from "../core/groupStore.js";
import { requestGo2rtcSync, withRtc } from "../stream/go2rtcSync.js";

const store = new JsonStore(path.join(config.dataDir, "cameras.json"), []);

export async function listCameras({ revealSecret = false } = {}) {
  const cameras = await store.read();
  /*
    Profil aliran dilekatkan pada SEMUA jalur, termasuk revealSecret.
    Flag itu soal menyembunyikan password, bukan soal profil — dan rute
    /api/cameras memakai revealSecret untuk akun admin, jadi membatasinya
    membuat admin justru tidak menerima profilnya.
  */
  const groups = await readGroupMap();
  const shaped = revealSecret ? cameras : cameras.map(publicCamera);
  /* `rtc` = nama stream go2rtc ({main, sub}) atau null; lihat go2rtcSync.js. */
  return shaped.map((c) => withRtc(withGroupProfiles(c, groups)));
}

export async function getCamera(id, { revealSecret = false } = {}) {
  const cameras = await store.read();
  const found = cameras.find((c) => c.id === id);
  if (!found) return null;
  const groups = await readGroupMap();
  return withRtc(withGroupProfiles(revealSecret ? found : publicCamera(found), groups));
}

/*
  Kamera tanpa alamat tidak bisa dialirkan, dicek, maupun dideteksi, tetapi
  dulu tetap tersimpan: POST berisi {} menghasilkan "Camera Baru" di grup
  "Default" yang selamanya berstatus starting (terjadi 6 Nov saat uji izin).
*/
function wajibAlamat(ip) {
  if (!String(ip ?? "").trim()) {
    throw Object.assign(new Error("IP / host kamera wajib diisi"), { status: 400 });
  }
}

export async function createCamera(payload, { revealSecret = false } = {}) {
  wajibAlamat(payload?.ip);
  let created;
  await store.update((cameras) => {
    created = normalizeCamera({ ...payload, id: undefined });
    return [...cameras, created].sort((a, b) => a.site.localeCompare(b.site) || a.name.localeCompare(b.name));
  });
  requestGo2rtcSync();
  return withRtc(revealSecret ? created : publicCamera(created));
}

export async function updateCamera(id, payload, { revealSecret = false } = {}) {
  // Edit sebagian (mis. hanya `enabled`) boleh tanpa ip; mengosongkannya tidak.
  if (payload && "ip" in payload) wajibAlamat(payload.ip);
  let updated = null;
  await store.update((cameras) => cameras.map((camera) => {
    if (camera.id !== id) return camera;
    updated = normalizeCamera(payload, camera);
    return updated;
  }).sort((a, b) => a.site.localeCompare(b.site) || a.name.localeCompare(b.name)));
  if (updated) requestGo2rtcSync();
  return updated ? withRtc(revealSecret ? updated : publicCamera(updated)) : null;
}

export async function deleteCamera(id) {
  let deleted = false;
  await store.update((cameras) => {
    deleted = cameras.some((c) => c.id === id);
    return cameras.filter((c) => c.id !== id);
  });
  if (deleted) requestGo2rtcSync();
  return deleted;
}


export async function replaceCameras(payload, { mode = "replace" } = {}) {
  if (!Array.isArray(payload)) throw new Error("Payload cameras harus array");
  const normalized = payload.map((item) => normalizeCamera(item));
  let result = [];
  await store.update((cameras) => {
    const next = mode === "append" ? [...cameras, ...normalized] : normalized;
    const dedup = new Map();
    for (const camera of next) dedup.set(camera.id, camera);
    result = Array.from(dedup.values()).sort((a, b) => a.site.localeCompare(b.site) || a.name.localeCompare(b.name));
    return result;
  });
  requestGo2rtcSync();
  return result.map((c) => withRtc(publicCamera(c)));
}

export async function markCameraStatus(id, patch) {
  if (patch?.status && patch.status !== "online") onlineTercatat.delete(id);
  let updated = null;
  await store.update((cameras) => cameras.map((camera) => {
    if (camera.id !== id) return camera;
    updated = normalizeCamera({ ...camera, ...patch }, camera);
    return updated;
  }));
  return updated ? withRtc(publicCamera(updated)) : null;
}

/*
  Penanda "kamera online" dari jalur stream.

  Dipanggil di SETIAP permintaan playlist — sekitar sekali per detik per
  kamera per penonton. markCameraStatus menulis ulang seluruh cameras.json
  (140 KB: baca, parse, stringify, tulis) lewat SATU antrean tulis global.
  Terukur 6 Nov: dua penulisan per permintaan playlist membuat antrean itu
  tumbuh lebih cepat daripada habisnya; playlist DVR GRAND menunggu 10-20
  detik, hls.js membatalkannya, dan video berhenti.

  Perubahan status tetap dicatat seketika. Yang dijarangkan hanya penyegaran
  lastSeen untuk kamera yang sudah online — pemakainya (cameraStatusService)
  menganggapnya segar selama 120 detik, jauh di atas jeda ini.
*/
export const JEDA_TULIS_ONLINE_MS = 30_000;
const onlineTercatat = new Map(); // id -> waktu penulisan "online" terakhir

export async function tandaiOnline(id, sekarang = Date.now()) {
  const lalu = onlineTercatat.get(id);
  if (lalu !== undefined && sekarang - lalu < JEDA_TULIS_ONLINE_MS) return;
  onlineTercatat.set(id, sekarang);
  try {
    await markCameraStatus(id, { status: "online", lastSeen: new Date(sekarang).toISOString() });
  } catch (err) {
    onlineTercatat.delete(id);
    throw err;
  }
}

export async function logCameraError(id, message) {
  let updated = null;
  await store.update((cameras) => cameras.map((camera) => {
    if (camera.id !== id) return camera;
    const errorHistory = Array.isArray(camera.errorHistory) ? [...camera.errorHistory] : [];
    errorHistory.unshift({ timestamp: new Date().toISOString(), message });
    if (errorHistory.length > 10) errorHistory.length = 10;
    updated = normalizeCamera({ ...camera, errorHistory }, camera);
    return updated;
  }));
  return updated ? publicCamera(updated) : null;
}

function tcpProbe(host, port, timeoutMs = 1500) {
  return new Promise((resolve) => {
    const socket = new net.Socket();
    let done = false;
    const finish = (ok, error) => {
      if (done) return;
      done = true;
      socket.destroy();
      resolve({ ok, error });
    };
    socket.setTimeout(timeoutMs);
    socket.once("connect", () => finish(true));
    socket.once("timeout", () => finish(false, "timeout"));
    socket.once("error", (err) => finish(false, err.message));
    socket.connect(Number(port), host);
  });
}

function httpProbe(urlString, timeoutMs = 1800) {
  return new Promise((resolve) => {
    let url;
    try { url = new URL(urlString); } catch { resolve({ ok: false, error: "invalid url" }); return; }
    const client = url.protocol === "https:" ? https : http;
    const req = client.request(url, { method: "HEAD", timeout: timeoutMs }, (res) => {
      res.resume();
      resolve({ ok: res.statusCode >= 200 && res.statusCode < 500, statusCode: res.statusCode });
    });
    req.once("timeout", () => { req.destroy(); resolve({ ok: false, error: "timeout" }); });
    req.once("error", (err) => resolve({ ok: false, error: err.message }));
    req.end();
  });
}

function ffprobeCamera(camera, timeoutMs = 4000) {
  return new Promise((resolve) => {
    const source = buildSourceUrl(camera);
    const transport = ["tcp", "udp", "auto"].includes(String(camera.rtspTransport || "tcp")) ? String(camera.rtspTransport || "tcp") : "tcp";
    const args = [
      "-v", "error",
      ...(transport === "auto" ? [] : ["-rtsp_transport", transport]),
      "-timeout", String(timeoutMs * 1000),
      /*
        Batasi lama analisis.

        Tanpa batas ini ffprobe menggantung selamanya pada perangkat yang
        mengumumkan trek audio tetapi tidak pernah mengirimkannya: ia menunggu
        data audio untuk melengkapi info stream, sementara "-timeout" tidak
        pernah menolong karena soketnya memang aktif mengirim video. Akibatnya
        probe di-SIGKILL dan kamera yang sebetulnya sehat dilaporkan offline.

        Dengan batas ini ffprobe menyerah pada trek yang diam lalu melaporkan
        apa yang sudah didapat — yang untuk kebutuhan probe sudah cukup.
      */
      "-analyzeduration", "3000000", "-probesize", "5000000",
      "-show_entries", "stream=codec_type,codec_name,width,height,r_frame_rate",
      "-of", "json",
      source,
    ];
    const child = spawn(config.ffprobeBin, args, { stdio: ["ignore", "pipe", "pipe"] });
    let out = "";
    let err = "";
    const timer = setTimeout(() => child.kill("SIGKILL"), timeoutMs + 1000);
    child.stdout.on("data", (chunk) => { out += chunk.toString(); });
    child.stderr.on("data", (chunk) => { err += chunk.toString(); });
    child.on("close", (code) => {
      clearTimeout(timer);
      if (code === 0) {
        try {
          const info = JSON.parse(out);
          const video = (info.streams || []).find((st) => st.codec_type === "video");
          resolve({ ok: true, info, videoCodec: video?.codec_name || "" });
        }
        catch { resolve({ ok: true }); }
      } else {
        resolve({ ok: false, error: err.trim() || `ffprobe exit ${code}` });
      }
    });
    child.on("error", (error) => {
      clearTimeout(timer);
      resolve({ ok: false, error: error.message });
    });
  });
}

/**
 * Hitung paket audio yang benar-benar diterima dalam beberapa detik.
 *
 * KENAPA PERLU
 * Sebagian NVR/kamera mengumumkan trek audio di SDP padahal mikrofonnya tidak
 * terpasang, sehingga trek itu tidak pernah mengirim satu paket pun. Muxer HLS
 * menunggu trek tersebut untuk menyisipkan (interleave), dan selama menunggu ia
 * menahan SELURUH keluaran — video sekalipun. Akibatnya layar kosong total
 * padahal videonya terdekode normal. Memeriksa header saja tidak cukup: di
 * header trek itu tampak ada dan sehat.
 */
function ffprobeAudioPackets(camera, timeoutMs = 7000) {
  return new Promise((resolve) => {
    const transport = ["tcp", "udp", "auto"].includes(String(camera.rtspTransport || "tcp"))
      ? String(camera.rtspTransport || "tcp")
      : "tcp";
    const args = [
      "-v", "error",
      ...(transport === "auto" ? [] : ["-rtsp_transport", transport]),
      "-analyzeduration", "3000000", "-probesize", "5000000",
      "-select_streams", "a",
      "-show_entries", "packet=pts",
      "-read_intervals", "%+4",
      "-of", "csv=p=0",
      buildSourceUrl(camera),
    ];
    const child = spawn(config.ffprobeBin, args, { stdio: ["ignore", "pipe", "pipe"] });
    let out = "";
    const timer = setTimeout(() => child.kill("SIGKILL"), timeoutMs);
    child.stdout.on("data", (chunk) => { out += chunk.toString(); });
    child.on("close", () => {
      clearTimeout(timer);
      resolve(out.split("\n").filter((line) => line.trim()).length);
    });
    child.on("error", () => {
      clearTimeout(timer);
      // Gagal memeriksa bukan berarti audionya bisu; jangan matikan audio
      // hanya karena pemeriksaannya sendiri bermasalah.
      resolve(-1);
    });
  });
}

export async function probeCamera(id, { deep = false } = {}) {
  const camera = await getCamera(id, { revealSecret: true });
  if (!camera) return null;
  if (!camera.enabled) {
    const updated = await markCameraStatus(id, { status: "offline" });
    return { camera: updated, probe: { ok: false, skipped: true, reason: "camera disabled" } };
  }
  let probe;
  let audioPackets = null;
  if (deep && (camera.sourceType === "RTSP" || camera.sourceType === "RTSP+ONVIF")) {
    probe = await ffprobeCamera(camera);
    // Hanya diperiksa kalau headernya memang menyebut ada trek audio.
    const hasAudioStream = (probe.info?.streams || []).some((st) => st.codec_type === "audio");
    if (probe.ok && hasAudioStream) audioPackets = await ffprobeAudioPackets(camera);
  } else if (camera.sourceType === "RTSP" || camera.sourceType === "RTSP+ONVIF") {
    probe = await tcpProbe(camera.ip, camera.rtspPort || 554);
  } else if (isSnapshotSource(camera)) {
    probe = await ujiSnapshot(camera);
    // Uji yang ditunda (perangkat sedang dijeda) bukan bukti kamera mati.
    if (probe.skipped) return { camera: publicCamera(camera), probe };
  } else {
    probe = await httpProbe(buildSourceUrl(camera));
  }
  const patch = probe.ok
    ? {
        status: "online",
        lastSeen: new Date().toISOString(),
        // Codec hanya ditimpa kalau probe kali ini benar-benar membacanya;
        // probe dangkal (TCP saja) tidak boleh menghapus hasil deteksi lama.
        ...(probe.videoCodec ? { videoCodec: probe.videoCodec } : {}),
        // -1 berarti pemeriksaannya sendiri gagal; jangan ambil kesimpulan.
        ...(audioPackets !== null && audioPackets >= 0
          ? { hasAudioPackets: audioPackets > 0 }
          : {}),
      }
    : { status: "offline" };
  const updated = await markCameraStatus(id, patch);
  return { camera: updated, probe };
}

export async function probeTransientCamera(payload) {
  const tempCamera = normalizeCamera(payload);
  let probe;
  if (tempCamera.sourceType === "RTSP" || tempCamera.sourceType === "RTSP+ONVIF") {
    probe = await ffprobeCamera(tempCamera);
  } else if (isSnapshotSource(tempCamera)) {
    // Isian form yang belum disimpan: lihat `bersama` di ujiSnapshot.
    probe = await ujiSnapshot(tempCamera, { bersama: false });
  } else {
    probe = await httpProbe(buildSourceUrl(tempCamera));
  }
  return { camera: publicCamera(tempCamera), probe };
}

/**
 * Probe setiap kamera berurutan. `boleh` menyaring kamera yang boleh disentuh
 * pemanggil (akses per akun). Satu kamera yang galat dicatat sebagai hasil
 * gagal miliknya sendiri: dulu galat pertama menggagalkan seluruh putaran,
 * sehingga kamera sesudahnya tidak pernah diperiksa.
 */
export async function probeAll({ deep = false, boleh = () => true } = {}) {
  const cameras = (await listCameras({ revealSecret: true })).filter(boleh);
  const results = [];
  for (const camera of cameras) {
    try {
      // eslint-disable-next-line no-await-in-loop
      results.push(await probeCamera(camera.id, { deep }));
    } catch (err) {
      results.push({
        camera: publicCamera(camera),
        probe: { ok: false, error: String(err?.message || "Probe gagal").split("\n")[0].slice(0, 300) },
      });
    }
  }
  return results;
}

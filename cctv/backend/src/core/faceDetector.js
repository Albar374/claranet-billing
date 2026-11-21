import { Worker, isMainThread, parentPort } from "node:worker_threads";
import path from "node:path";
import { fileURLToPath } from "node:url";

/**
 * Deteksi dan pengenalan wajah, dijalankan di worker thread tersendiri.
 *
 * KENAPA WORKER TERPISAH DARI DETEKTOR OBJEK
 * Keduanya memuat model berukuran megabyte dan menahan thread saat bekerja.
 * Menjalankannya dalam satu worker berarti deteksi wajah dan deteksi objek
 * saling menunggu; dipisah, keduanya bisa berjalan tanpa saling menghambat —
 * dan bila model wajah gagal dimuat, deteksi objek tetap hidup.
 *
 * Model yang dipakai sengaja yang paling ringan: `tiny_face_detector` untuk
 * menemukan wajah, ditambah landmark dan pengenalan hanya bila pengenalan
 * memang diminta. Server ini berbagi CPU dengan belasan proses ffmpeg, jadi
 * model besar bukan pilihan.
 */

const MODELS_DIR = path.resolve(fileURLToPath(new URL("../../models", import.meta.url)));

let worker = null;
let ready = false;
let busy = false;
let nextId = 0;
const pending = new Map();
const queued = [];
let unavailableReason = null;

/** Kenapa deteksi wajah tidak tersedia, bila memang tidak. */
export function faceUnavailableReason() {
  return unavailableReason;
}

function ensureWorker() {
  if (worker || unavailableReason) return;
  worker = new Worker(fileURLToPath(import.meta.url), { workerData: { modelsDir: MODELS_DIR } });

  worker.on("message", (msg) => {
    if (msg.type === "ready") {
      ready = true;
      console.log("[Face] Worker siap, model wajah termuat.");
      for (const m of queued.splice(0)) worker.postMessage(m);
      return;
    }
    if (msg.type === "unavailable") {
      unavailableReason = msg.error;
      console.error(`[Face] Tidak tersedia: ${msg.error}`);
      for (const [, cb] of pending) cb.resolve([]);
      pending.clear();
      busy = false;
      return;
    }
    const cb = pending.get(msg.id);
    if (!cb) return;
    pending.delete(msg.id);
    busy = pending.size > 0;
    if (msg.type === "result") cb.resolve(msg.faces);
    else cb.resolve([]); // kegagalan satu frame bukan alasan mematikan stream
  });

  worker.on("error", (err) => {
    console.error("[Face] Worker error:", err.message);
    busy = false;
  });
  worker.on("exit", () => {
    worker = null;
    ready = false;
    busy = false;
  });
}

/**
 * Temukan wajah pada satu frame JPEG.
 *
 * Mengembalikan `[{ box, score, descriptor }]`. `descriptor` hanya terisi bila
 * `withDescriptors` diminta — menghitungnya jauh lebih mahal daripada sekadar
 * menemukan wajah, jadi hanya dijalankan saat pengenalan memang dinyalakan.
 *
 * Mengembalikan `null` bila worker sedang sibuk: frame dilewati, bukan
 * diantrekan. Untuk video langsung, frame yang menunggu giliran sudah basi
 * sebelum sempat diproses.
 */
export function detectFaces(jpegBuffer, { withDescriptors = false, minScore = 0.5, regions = null } = {}) {
  if (!isMainThread) return Promise.resolve([]);
  if (unavailableReason) return Promise.resolve([]);
  if (busy) return Promise.resolve(null);

  ensureWorker();
  if (!worker) return Promise.resolve([]);

  return new Promise((resolve) => {
    const id = (nextId += 1);
    pending.set(id, { resolve });
    busy = true;

    const message = { id, buffer: jpegBuffer, withDescriptors, minScore, regions };
    if (ready) worker.postMessage(message);
    else queued.push(message);

    /* Jaring pengaman: kalau worker tersangkut, frame ini dilepas supaya
       pipeline tidak ikut berhenti selamanya. */
    setTimeout(() => {
      if (!pending.has(id)) return;
      pending.delete(id);
      busy = pending.size > 0;
      resolve([]);
    }, 30000).unref?.();
  });
}

// ─────────────────────────── Worker thread ───────────────────────────

if (!isMainThread) {
  (async () => {
    const { workerData } = await import("node:worker_threads");
    try {
      const tf = await import("@tensorflow/tfjs-node");
      const faceapi = await import("@vladmandic/face-api");

      const modelsDir = workerData.modelsDir;
      await faceapi.nets.tinyFaceDetector.loadFromDisk(modelsDir);
      await faceapi.nets.faceLandmark68Net.loadFromDisk(modelsDir);
      await faceapi.nets.faceRecognitionNet.loadFromDisk(modelsDir);

      parentPort.postMessage({ type: "ready" });

      parentPort.on("message", async (msg) => {
        if (!msg?.buffer) return;
        let tensor = null;
        try {
          tensor = tf.node.decodeImage(msg.buffer, 3);
          const frameHeight = tensor.shape[0];
          const frameWidth = tensor.shape[1];

          const options = new faceapi.TinyFaceDetectorOptions({
            inputSize: 320,
            scoreThreshold: msg.minScore,
          });

          /** Jalankan model pada satu tensor; kembalikan kotak + descriptor. */
          const runOn = async (input) => {
            if (msg.withDescriptors) {
              return faceapi
                .detectAllFaces(input, options)
                /* Tanpa argumen = memakai jaringan landmark PENUH, yang memang
                   dimuat di atas. Memberi `true` meminta varian "tiny" yang
                   tidak dimuat, dan inferensinya gagal. */
                .withFaceLandmarks()
                .withFaceDescriptors();
            }
            const detections = await faceapi.detectAllFaces(input, options);
            return detections.map((d) => ({ detection: d, descriptor: null }));
          };

          const toFace = (r, offsetX = 0, offsetY = 0, scale = 1) => {
            const box = r.detection?.box ?? r.box;
            return {
              // Format kotak disamakan dengan detektor objek: [x, y, lebar, tinggi].
              box: [
                offsetX + box.x / scale,
                offsetY + box.y / scale,
                box.width / scale,
                box.height / scale,
              ],
              score: r.detection?.score ?? r.score ?? 0,
              descriptor: r.descriptor ? Array.from(r.descriptor) : null,
              frameWidth,
              frameHeight,
            };
          };

          let faces = [];
          if (Array.isArray(msg.regions) && msg.regions.length) {
            /*
              MENCARI WAJAH DI SEKITAR ORANG, BUKAN DI SELURUH FRAME.

              Model memperkecil masukan ke 320 piksel. Pada frame CCTV selebar
              2304 piksel itu berarti pengecilan 7x: wajah setinggi 25 piksel
              menyusut jadi 3 piksel dan mustahil ditemukan. Dengan memotong
              area di sekitar orang yang SUDAH terdeteksi lalu memperbesarnya,
              wajah kembali berukuran wajar — sekaligus lebih murah, karena
              hanya bagian yang mungkin berisi wajah yang diproses.
            */
            for (const region of msg.regions.slice(0, 4)) {
              const [rx, ry, rw, rh] = region;
              // Beri margin: kotak orang kadang memotong bagian atas kepala.
              const pad = Math.max(rw, rh) * 0.15;
              const x = Math.max(0, Math.round(rx - pad));
              const y = Math.max(0, Math.round(ry - pad));
              const w = Math.min(frameWidth - x, Math.round(rw + pad * 2));
              const h = Math.min(frameHeight - y, Math.round(rh + pad * 2));
              if (w < 24 || h < 24) continue;

              let crop = null;
              let scaled = null;
              try {
                crop = tf.slice(tensor, [y, x, 0], [h, w, 3]);
                // Perbesar sampai sisi terpendek mencapai ukuran masukan model.
                const scale = Math.max(1, 320 / Math.min(w, h));
                if (scale > 1) {
                  scaled = tf.image.resizeBilinear(crop, [Math.round(h * scale), Math.round(w * scale)]);
                }
                const input = scaled || crop;
                const results = await runOn(input.toInt());
                for (const r of results) faces.push(toFace(r, x, y, scale));
              } finally {
                crop?.dispose();
                scaled?.dispose();
              }
            }
          } else {
            const results = await runOn(tensor);
            faces = results.map((r) => toFace(r));
          }

          parentPort.postMessage({ type: "result", id: msg.id, faces });
        } catch (err) {
          parentPort.postMessage({ type: "error", id: msg.id, error: err.message });
        } finally {
          tensor?.dispose();
        }
      });
    } catch (err) {
      /*
        Model wajah tidak bisa dimuat — bobot belum diunduh, atau paketnya
        tidak terpasang. Dilaporkan sekali dan fitur wajah dimatikan; sisa
        aplikasi tidak boleh ikut mati karenanya.
      */
      parentPort.postMessage({ type: "unavailable", error: err.message });
    }
  })();
}

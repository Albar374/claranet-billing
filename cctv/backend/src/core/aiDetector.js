import './tfEnv.js';
import { Worker, isMainThread, parentPort } from 'worker_threads';
import { fileURLToPath } from 'url';
import os from 'node:os';
import { saringDeteksi } from './detectionQuality.js';
import { ambilDariAntrean } from './inferenceQueue.js';
import { AMBANG_POTONGAN, MAKS_POTONGAN, gabungDeteksi } from './cropDetection.js';

/*
  SAKELAR MESIN DETEKSI - AI_ENGINE=onnx memakai YOLO11n (aiDetectorOnnx.js),
  selain itu COCO-SSD/tfjs seperti biasa. Default COCO: mengaktifkan ONNX
  harus keputusan sadar lewat env, dan mematikannya semudah melepas env itu
  lalu me-restart backend - tidak ada perubahan kode untuk kembali.
*/
const MESIN_ONNX = process.env.AI_ENGINE === 'onnx';
let modulOnnx = null;
async function ambilModulOnnx() {
  if (!modulOnnx) modulOnnx = await import('./aiDetectorOnnx.js');
  return modulOnnx;
}
if (MESIN_ONNX) console.log('[AI] Mesin deteksi: ONNX YOLO11n');


/*
  KOLAM WORKER DETEKSI.

  Sebelumnya hanya ada SATU worker, dan frame dibuang begitu ia sibuk
  (`if (isWorkerBusy) return null`). Satu inferensi terukur 109 ms di VPS ini,
  jadi seluruh sistem mentok sekitar 9 deteksi per detik — dibagi SEMUA kamera
  yang menyala. Dengan 38 kamera itu berarti satu deteksi tiap 4 detik per
  kamera, sementara orang melintasi sebuah frame dalam 2-3 detik: sebagian
  besar orang tidak akan pernah terlihat.

  Menambah kamera karena itu dulu tidak membuat deteksi lebih luas, hanya lebih
  jarang. Kolam ini yang memperbaikinya: N worker berarti N kali lebih banyak
  inferensi per detik, dengan biaya yang tetap terikat jelas pada N inti.

  Ukuran kolam SENGAJA konservatif. Mesin ini 8 inti dan juga menjalankan
  transcode aliran untuk setiap kamera yang dideteksi plus 16 aplikasi pm2
  lain; memakai semua inti untuk inferensi akan membuat aliran tersendat, dan
  itu jauh lebih terasa daripada deteksi yang sedikit lebih jarang.
*/
/**
 * Murni, supaya aturannya bisa diuji tanpa menyalakan satu worker pun.
 *
 * @param {number} inti jumlah inti CPU
 * @param {*} diminta nilai AI_WORKERS bila disetel
 */
export function hitungUkuranKolam(inti, diminta) {
  const n = Number(diminta);
  if (Number.isInteger(n) && n >= 1 && n <= 16) return n;
  const c = Number(inti);
  if (!Number.isFinite(c) || c < 1) return 1;
  /* Sisakan mayoritas inti untuk ffmpeg: seperempat untuk AI, minimal 1. */
  return Math.max(1, Math.min(4, Math.floor(c / 4)));
}

function ukuranKolam() {
  return hitungUkuranKolam(os.cpus()?.length || 2, process.env.AI_WORKERS);
}

const POOL_SIZE = ukuranKolam();
const pool = [];
let taskId = 0;
/** id tugas -> { resolve, reject, slot } */
const callbacks = new Map();
/* Antrean pendek untuk menyerap lonjakan; lihat core/inferenceQueue.js. */
const MAKS_ANTREAN = POOL_SIZE * 2;
const antrean = []; // { msg, cb: { resolve, reject }, dibuatPada }

function kirim(slot, msg, cb) {
  slot.busy = true;
  callbacks.set(msg.id, { ...cb, slot });
  if (slot.ready) slot.worker.postMessage(msg);
  else slot.tertunda.push(msg);

  // Jaring pengaman bila worker menggantung.
  setTimeout(() => {
    if (!callbacks.has(msg.id)) return;
    callbacks.delete(msg.id);
    cb.resolve([]);
    bebaskan(slot);
  }, 60000);
}

/** Slot selesai: layani antrean, buang yang sudah basi. */
function bebaskan(slot) {
  slot.busy = false;
  if (!pool.includes(slot)) return;
  const { berikut, basi } = ambilDariAntrean(antrean, Date.now());
  for (const b of basi) b.cb.resolve(null);
  if (berikut) kirim(slot, berikut.msg, berikut.cb);
}

function buatSlot() {
  const slot = { worker: null, ready: false, busy: false, tertunda: [] };
  const w = new Worker(fileURLToPath(import.meta.url));
  slot.worker = w;

  w.on('message', (msg) => {
    if (msg.type === 'ready') {
      slot.ready = true;
      for (const m of slot.tertunda) w.postMessage(m);
      slot.tertunda = [];
      return;
    }
    if (msg.type !== 'result' && msg.type !== 'error') return;
    const cb = callbacks.get(msg.id);
    callbacks.delete(msg.id);
    if (cb) {
      if (msg.type === 'result') cb.resolve(msg.predictions);
      else cb.reject(new Error(msg.error));
    }
    bebaskan(slot);
  });

  w.on('error', (err) => {
    console.error('[AI Worker Error]', err);
    slot.busy = false;
  });

  w.on('exit', (code) => {
    if (code !== 0) console.error(`[AI Worker] berhenti dengan kode ${code}`);
    /*
      Slot yang mati DIBUANG dari kolam, dan tugas yang menggantung padanya
      diselesaikan kosong. Tanpa ini satu worker yang jatuh memotong kapasitas
      kolam secara permanen sampai backend di-restart, dan gejalanya hanya
      terlihat sebagai deteksi yang makin jarang — sangat sulit dikenali.
      `pastikanKolam` akan membuat penggantinya pada permintaan berikutnya.
    */
    const i = pool.indexOf(slot);
    if (i >= 0) pool.splice(i, 1);
    for (const [id, cb] of [...callbacks.entries()]) {
      if (cb.slot === slot) { callbacks.delete(id); cb.resolve([]); }
    }
    /*
      Antrean juga dilepas (sebagai "dibuang"). Tanpa ini tugas yang menunggu
      bisa tidak pernah dilayani bila tidak ada slot lain yang selesai, dan
      kamera pemiliknya tertahan `aiBusy` selamanya — deteksinya berhenti
      tanpa satu pun galat.
    */
    for (const t of antrean.splice(0)) t.cb.resolve(null);
  });

  pool.push(slot);
  return slot;
}

function pastikanKolam() {
  while (pool.length < POOL_SIZE) buatSlot();
}

/** Slot yang tidak sedang bekerja, atau null bila semua sibuk. */
function slotBebas() {
  pastikanKolam();
  return pool.find((s) => !s.busy && s.ready)
    || pool.find((s) => !s.busy) /* belum siap: pesannya ditahan di `tertunda` */
    || null;
}

export async function getModel() {
  // Dipertahankan untuk kompatibilitas pemanggil lama.
  return true;
}

/** Keadaan kolam, untuk diagnosa kapasitas deteksi. */
export function kapasitasDeteksi() {
  if (MESIN_ONNX) {
    if (modulOnnx) return modulOnnx.kapasitasDeteksi();
    return { mesin: 'onnx', ukuranKolam: 0, aktif: 0, sibuk: 0, antre: 0, siap: 0 };
  }
  return {
    ukuranKolam: POOL_SIZE,
    aktif: pool.length,
    sibuk: pool.filter((s) => s.busy).length,
    antre: antrean.length,
    siap: pool.filter((s) => s.ready).length,
  };
}

/**
 * @param {Buffer} jpegBuffer
 * @param {number} threshold
 * @param {{ potongan?: Array<{x:number,y:number,s:number}> }} [opsi]
 *   wilayah gerak yang dideteksi ulang dari dekat; lihat core/cropDetection.js
 */
export async function detectObjects(jpegBuffer, threshold = 0.5, opsi = {}) {
  if (!isMainThread) return [];
  if (MESIN_ONNX) return (await ambilModulOnnx()).detectObjects(jpegBuffer, threshold, opsi);

  const slot = slotBebas();
  const potongan = Array.isArray(opsi.potongan) ? opsi.potongan.slice(0, MAKS_POTONGAN) : [];
  return new Promise((resolve, reject) => {
    const msg = { id: ++taskId, buffer: jpegBuffer, threshold, potongan };
    if (slot) return kirim(slot, msg, { resolve, reject });
    /*
      Semua worker sibuk: tunggu sebentar di antrean pendek. Antrean yang
      penuh tetap berarti frame dibuang (null), dan yang menunggu terlalu
      lama dibuang saat diambil — gambar basi tidak pernah dianalisis.
    */
    if (antrean.length >= MAKS_ANTREAN) return resolve(null);
    antrean.push({ msg, cb: { resolve, reject }, dibuatPada: Date.now() });
  });
}

if (!isMainThread) {
  // Worker Thread
  (async () => {
    try {
      const { createRequire } = await import('module');
      const require = createRequire(import.meta.url);
      const util = require('util');
      if (typeof util.isNullOrUndefined !== 'function') {
        util.isNullOrUndefined = function (val) {
          return val === null || val === undefined;
        };
      }
      
      let tf;
      let isNode = false;
      try {
        tf = await import('@tensorflow/tfjs-node');
        isNode = true;
      } catch (e) {
        tf = await import('@tensorflow/tfjs');
        tf.setBackend('cpu');
      }
      
      const cocoSsd = await import('@tensorflow-models/coco-ssd');
      
      console.log(`[AI Worker] Loading COCO-SSD model (using ${isNode ? 'tfjs-node' : 'tfjs-cpu'})...`);
      /*
        Basis mobilenet_v2, BUKAN lite_mobilenet_v2.

        Diukur pada satu frame KANTOR GRAND CH06 (tempat parkir motor):
          lite_mobilenet_v2 -> "snowboard 58%, motorcycle 19%"
          mobilenet_v2      -> "motorcycle 49%, motorcycle 45%, person 11%"

        Varian ringan lebih suka menebak benda yang tidak ada daripada melihat
        motor yang jelas terparkir di sana. Yang menentukan: waktu deteksinya
        hampir sama — 128 ms berbanding 139 ms — karena yang berbeda terutama
        ukuran bobotnya, dan itu hanya dibayar sekali saat dimuat (2,4 detik
        berbanding 0,9 detik). Untuk pekerjaan yang berjalan terus-menerus,
        akurasi yang jauh lebih baik dengan biaya per-frame yang sama adalah
        pilihan yang mudah.
      */
      const model = await cocoSsd.load({ base: 'mobilenet_v2' });
      parentPort.postMessage({ type: 'ready' });

      parentPort.on('message', async (msg) => {
        if (!msg.buffer) return;
        try {
          let imageTensor;
          let frameWidth, frameHeight;
          
          if (isNode) {
            imageTensor = tf.node.decodeImage(msg.buffer);
            frameWidth = imageTensor.shape[1];
            frameHeight = imageTensor.shape[0];
          } else {
            const jpeg = await import('jpeg-js');
            const rawImageData = jpeg.default.decode(msg.buffer, { useTArray: true });
            frameWidth = rawImageData.width;
            frameHeight = rawImageData.height;
            const numPixels = frameWidth * frameHeight;
            const values = new Int32Array(numPixels * 3);
            for (let i = 0; i < numPixels; i++) {
              values[i * 3 + 0] = rawImageData.data[i * 4 + 0]; // R
              values[i * 3 + 1] = rawImageData.data[i * 4 + 1]; // G
              values[i * 3 + 2] = rawImageData.data[i * 4 + 2]; // B
            }
            const outShape = [frameHeight, frameWidth, 3];
            imageTensor = tf.tensor3d(values, outShape, 'int32');
          }
          
          const start = Date.now();

          /* Deteksi satu tensor (frame utuh atau potongan), kotak dikembalikan ke koordinat frame. */
          const deteksiTensor = async (t, minScore, ox = 0, oy = 0) => {
            const [h, w] = t.shape;
            let processTensor = t;
            let scaleX = 1;
            let scaleY = 1;
            // Model memperkecil ke 300 sendiri; memperkecil di sini lebih murah.
            if (w > 300 || h > 300) {
              const scale = Math.min(300 / w, 300 / h);
              const newWidth = Math.round(w * scale);
              const newHeight = Math.round(h * scale);
              const resized = tf.image.resizeBilinear(t, [newHeight, newWidth]);
              processTensor = resized.toInt();
              resized.dispose();
              scaleX = w / newWidth;
              scaleY = h / newHeight;
            }
            const raw = await model.detect(processTensor, 20, minScore);
            if (processTensor !== t) processTensor.dispose();
            return raw.map((p) => ({
              class: p.class,
              score: p.score,
              bbox: [p.bbox[0] * scaleX + ox, p.bbox[1] * scaleY + oy, p.bbox[2] * scaleX, p.bbox[3] * scaleY],
            }));
          };

          /*
            Ambang yang DIKIRIM PEMANGGIL yang dipakai, bukan angka tetap.

            Baris ini sebelumnya memaku 0,10 sehingga
            `threshold = (camera.aiSensitivity ?? 50) / 100` di streamManager
            tidak pernah berpengaruh: slider "AI Sensitivity" di setelan kamera
            tidak melakukan apa pun, dan setiap dugaan di atas 10% dilaporkan
            sebagai deteksi. Pada 10% bentuk apa pun yang samar bisa muncul
            sebagai "person", dan itulah sumber deteksi palsu yang terlihat
            seperti motor dikira manusia.

            Nilai dijaga tetap di rentang yang sah: `detect` menolak ambang di
            luar 0..1, dan sensitivitas yang belum tersetel tidak boleh
            berarti "laporkan segalanya".
          */
          const ambang = Number.isFinite(msg.threshold)
            ? Math.min(0.95, Math.max(0.05, msg.threshold))
            : 0.5;
          let predictions = await deteksiTensor(imageTensor, ambang);
          /*
            Potongan di sekitar gerakan (core/cropDetection.js), dari tensor
            yang sama — JPEG tidak didekode dua kali. Ambangnya sendiri yang
            lebih tinggi, karena dari dekat model juga lebih berani menebak
            daun bergerak sebagai orang.
          */
          let jumlahPotongan = 0;
          for (const w of (Array.isArray(msg.potongan) ? msg.potongan : []).slice(0, MAKS_POTONGAN)) {
            const s = Math.floor(Math.min(w.s, frameWidth, frameHeight));
            const x = Math.max(0, Math.min(Math.round(w.x), frameWidth - s));
            const y = Math.max(0, Math.min(Math.round(w.y), frameHeight - s));
            if (!(s >= 32)) continue;
            const potong = imageTensor.slice([y, x, 0], [s, s, -1]);
            try {
              predictions.push(...await deteksiTensor(potong, Math.max(ambang, AMBANG_POTONGAN), x, y));
              jumlahPotongan++;
            } finally {
              potong.dispose();
            }
          }
          if (jumlahPotongan) predictions = gabungDeteksi(predictions);
          const duration = Date.now() - start;
          imageTensor.dispose();

          const semua = predictions.map(p => ({
            class: p.class,
            score: p.score,
            bbox: p.bbox,
            frameWidth,
            frameHeight
          }));

          /*
            Disaring DI SINI, di satu tempat, supaya semua yang di hilir ikut
            bersih: kotak di layar, cacah "terlihat", penghitung lintasan, dan
            event yang tercatat. Menyaringnya di masing-masing pemakai berarti
            empat tempat yang harus dijaga selaras.
          */
          const formatted = saringDeteksi(semua, { frameWidth, frameHeight });
          const dibuang = semua.length - formatted.length;

          console.log(`[AI Worker] Detection took ${duration}ms${jumlahPotongan ? ` (+${jumlahPotongan} potongan)` : ""}. Found ${formatted.length} objects${dibuang > 0 ? ` (${dibuang} disaring)` : ""}: ${formatted.map(p => `${p.class} (${Math.round(p.score * 100)}%)`).join(', ')}`);

          parentPort.postMessage({ type: 'result', id: msg.id, predictions: formatted });
        } catch (err) {
          parentPort.postMessage({ type: 'error', id: msg.id, error: err.message });
        }
      });
    } catch (err) {
      console.error("[AI Worker Init Error]", err);
    }
  })();
}

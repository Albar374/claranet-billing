import { Worker, isMainThread, parentPort, workerData } from 'worker_threads';
import { fileURLToPath } from 'url';
import os from 'node:os';
import { saringDeteksi } from './detectionQuality.js';
import { ambilDariAntrean } from './inferenceQueue.js';
import { AMBANG_POTONGAN, MAKS_POTONGAN, gabungDeteksi } from './cropDetection.js';

/*
  MESIN DETEKSI ONNX (YOLO11n) — pengganti COCO-SSD/tfjs di aiDetector.js.

  Kenapa diganti: tfjs COCO-SSD terukur 550-700 ms per tugas di mesin ini
  (kolam 4 worker, sekitar 5 tugas/detik untuk 19 kamera), dan percobaan
  menambah worker maupun menakar thread tfjs justru memperburuknya —
  batasnya memang komputasi mentah model itu. YOLO11n ONNX pada CPU di
  literatur terukur 12 ms (input 320) sampai 42 ms (input 640).

  Kontraknya SENGAJA identik dengan aiDetector.js: tanda tangan
  detectObjects sama, pesan worker sama, penyaringan akhir sama
  (saringDeteksi; gabungDeteksi untuk potongan), format log sama.
  streamManager tidak tahu mesin mana yang berjalan; sakelarnya
  AI_ENGINE=onnx di aiDetector.js. Kembali ke COCO-SSD cukup dengan
  melepas env itu lalu me-restart backend.

  Kelas keluaran = 80 kelas COCO dengan nama yang sama persis seperti
  keluaran coco-ssd, jadi taksonomi di hilir (detectionTaxonomy,
  riderSuppression, staticObjectGate) tidak berubah sama sekali.
*/

const KELAS_COCO = [
  'person', 'bicycle', 'car', 'motorcycle', 'airplane', 'bus', 'train',
  'truck', 'boat', 'traffic light', 'fire hydrant', 'stop sign',
  'parking meter', 'bench', 'bird', 'cat', 'dog', 'horse', 'sheep', 'cow',
  'elephant', 'bear', 'zebra', 'giraffe', 'backpack', 'umbrella', 'handbag',
  'tie', 'suitcase', 'frisbee', 'skis', 'snowboard', 'sports ball', 'kite',
  'baseball bat', 'baseball glove', 'skateboard', 'surfboard',
  'tennis racket', 'bottle', 'wine glass', 'cup', 'fork', 'knife', 'spoon',
  'bowl', 'banana', 'apple', 'sandwich', 'orange', 'broccoli', 'carrot',
  'hot dog', 'pizza', 'donut', 'cake', 'chair', 'couch', 'potted plant',
  'bed', 'dining table', 'toilet', 'tv', 'laptop', 'mouse', 'remote',
  'keyboard', 'cell phone', 'microwave', 'oven', 'toaster', 'sink',
  'refrigerator', 'book', 'clock', 'vase', 'scissors', 'teddy bear',
  'hair drier', 'toothbrush',
];

/*
  Ukuran masukan untuk FRAME UTUH: sisi panjang = imgsz, sisi pendek hanya
  dibulatkan ke kelipatan langkah model (32) — bukan dipaksa persegi.

  Frame deteksi di sini 640x352. Letterbox persegi 640x640 membuat ~45%
  masukan model berupa padding abu-abu tanpa informasi. Model YOLO11n ini
  berbentuk dinamis, jadi 640x352 diproses apa adanya: skala dan detail
  piksel sama persis, komputasinya ~45% lebih kecil. Ultralytics melakukan
  hal yang sama saat prediksi (LetterBox auto=True: padding minimal ke
  kelipatan stride). Terukur 6 Nov pada E5-2630L v2, 1 thread, 75 frame
  nyata dari semua kamera: 373 -> 224 ms per frame (termasuk dekode).

  Hasilnya TIDAK identik dengan letterbox persegi: kotak yang sama cocok
  dengan IoU rata-rata 0,96, tetapi deteksi di dekat ambang (50-60%)
  bergeser — pada sampel itu tiap cara punya ~4 deteksi benar dan ~2 salah
  yang tidak dimiliki cara lain (diperiksa mata). Kembali ke cara lama:
  AI_ONNX_RECT=0.
*/
const PERSEGI_PANJANG = process.env.AI_ONNX_RECT !== '0';
export function ukuranMasukanPersegiPanjang(w, h, imgsz = 640, langkah = 32) {
  if (!(w > 0) || !(h > 0)) return { lebar: imgsz, tinggi: imgsz };
  const skala = Math.min(imgsz / w, imgsz / h);
  const bulat = (v) => Math.min(imgsz, Math.max(langkah, Math.ceil(v / langkah) * langkah));
  return { lebar: bulat(Math.round(w * skala)), tinggi: bulat(Math.round(h * skala)) };
}

function hitungUkuranKolamOnnx(inti, diminta) {
  const n = Number(diminta);
  if (Number.isInteger(n) && n >= 1 && n <= 16) return n;
  const c = Number(inti);
  if (!Number.isFinite(c) || c < 1) return 1;
  /* Inferensi ONNX jauh lebih murah daripada tfjs; seperlima inti cukup. */
  return Math.max(2, Math.min(5, Math.floor(c / 5)));
}

const INTRA_OP = (() => {
  const n = Number(process.env.AI_ONNX_INTRAOP);
  return Number.isInteger(n) && n >= 1 && n <= 16 ? n : 3;
})();

const POOL_SIZE = hitungUkuranKolamOnnx(os.cpus()?.length || 2, process.env.AI_ONNX_WORKERS);
const pool = [];
let taskId = 0;
/** id tugas -> { resolve, reject, slot } */
const callbacks = new Map();
/* Antrean pendek yang sama seperti mesin lama: lonjakan diserap sebentar,
   frame basi dibuang, bukan dianalisis. */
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

function bebaskan(slot) {
  slot.busy = false;
  if (!pool.includes(slot)) return;
  const { berikut, basi } = ambilDariAntrean(antrean, Date.now());
  for (const b of basi) b.cb.resolve(null);
  if (berikut) kirim(slot, berikut.msg, berikut.cb);
}

function buatSlot() {
  const slot = { worker: null, ready: false, busy: false, tertunda: [] };
  const w = new Worker(fileURLToPath(import.meta.url), {
    workerData: { intraOp: INTRA_OP },
    /* Bila ORT dibangun dengan OpenMP, OMP_NUM_THREADS-lah yang berlaku,
       bukan opsi sesi — pasang keduanya supaya takarannya benar-benar jalan. */
    env: { ...process.env, OMP_NUM_THREADS: String(INTRA_OP) },
  });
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
    console.error('[AI ONNX Worker Error]', err);
    slot.busy = false;
  });

  w.on('exit', (code) => {
    if (code !== 0) console.error(`[AI ONNX Worker] berhenti dengan kode ${code}`);
    const i = pool.indexOf(slot);
    if (i >= 0) pool.splice(i, 1);
    for (const [id, cb] of [...callbacks.entries()]) {
      if (cb.slot === slot) { callbacks.delete(id); cb.resolve([]); }
    }
    for (const t of antrean.splice(0)) t.cb.resolve(null);
  });

  pool.push(slot);
  return slot;
}

function pastikanKolam() {
  while (pool.length < POOL_SIZE) buatSlot();
}

function slotBebas() {
  pastikanKolam();
  return pool.find((s) => !s.busy && s.ready)
    || pool.find((s) => !s.busy)
    || null;
}

export async function getModel() {
  return true;
}

export function kapasitasDeteksi() {
  return {
    mesin: 'onnx',
    ukuranKolam: POOL_SIZE,
    aktif: pool.length,
    sibuk: pool.filter((s) => s.busy).length,
    antre: antrean.length,
    siap: pool.filter((s) => s.ready).length,
  };
}

export async function detectObjects(jpegBuffer, threshold = 0.5, opsi = {}) {
  if (!isMainThread) return [];

  const slot = slotBebas();
  const potongan = Array.isArray(opsi.potongan) ? opsi.potongan.slice(0, MAKS_POTONGAN) : [];
  return new Promise((resolve, reject) => {
    const msg = { id: ++taskId, buffer: jpegBuffer, threshold, potongan };
    if (slot) return kirim(slot, msg, { resolve, reject });
    if (antrean.length >= MAKS_ANTREAN) return resolve(null);
    antrean.push({ msg, cb: { resolve, reject }, dibuatPada: Date.now() });
  });
}

if (!isMainThread) {
  // Worker Thread — mesin ONNX.
  (async () => {
    try {
      const ort = await import('onnxruntime-node');
      const jpeg = (await import('jpeg-js')).default;

      const IMGSZ = (() => {
        const n = Number(process.env.AI_ONNX_IMGSZ);
        return Number.isInteger(n) && n >= 160 && n <= 1280 ? n : 640;
      })();
      const AMBANG_NMS = 0.45;

      const modelUrl = new URL('../../models/yolo11n.onnx', import.meta.url);
      const session = await ort.InferenceSession.create(fileURLToPath(modelUrl), {
        intraOpNumThreads: workerData?.intraOp || 3,
        interOpNumThreads: 1,
        executionMode: 'sequential',
        graphOptimizationLevel: 'all',
      });
      const namaInput = session.inputNames[0];
      console.log(`[AI ONNX Worker] YOLO11n siap (input ${IMGSZ}, frame utuh ${PERSEGI_PANJANG ? 'persegi panjang' : 'persegi'}, intraOp ${workerData?.intraOp || 3})`);
      parentPort.postMessage({ type: 'ready' });

      /*
        Letterbox: wilayah sumber (region) diskalakan masuk kanvas KW x KT
        dengan padding abu-abu 114, persis seperti pelatihan YOLO.
        Penskala bilinear satu lintasan langsung dari piksel JPEG yang sudah
        didekode — tanpa gambar perantara. Mengembalikan tensor + pemetaan
        balik koordinat.
      */
      function buatTensor(bitmap, region, KW, KT) {
        const { width: W, height: H, data } = bitmap;
        const rw = region.w;
        const rh = region.h;
        const scale = Math.min(KW / rw, KT / rh);
        const newW = Math.max(1, Math.round(rw * scale));
        const newH = Math.max(1, Math.round(rh * scale));
        const padX = Math.floor((KW - newW) / 2);
        const padY = Math.floor((KT - newH) / 2);
        const tensor = new Float32Array(3 * KW * KT).fill(114 / 255);
        const langkahX = rw / newW;
        const langkahY = rh / newH;
        for (let dy = 0; dy < newH; dy++) {
          let sy = region.y + (dy + 0.5) * langkahY - 0.5;
          if (sy < region.y) sy = region.y;
          if (sy > region.y + rh - 1) sy = region.y + rh - 1;
          const y0 = Math.floor(sy);
          const y1 = Math.min(y0 + 1, region.y + rh - 1);
          const fy = sy - y0;
          for (let dx = 0; dx < newW; dx++) {
            let sx = region.x + (dx + 0.5) * langkahX - 0.5;
            if (sx < region.x) sx = region.x;
            if (sx > region.x + rw - 1) sx = region.x + rw - 1;
            const x0 = Math.floor(sx);
            const x1 = Math.min(x0 + 1, region.x + rw - 1);
            const fx = sx - x0;
            const i00 = (y0 * W + x0) * 4;
            const i10 = (y0 * W + x1) * 4;
            const i01 = (y1 * W + x0) * 4;
            const i11 = (y1 * W + x1) * 4;
            const pos = (padY + dy) * KW + (padX + dx);
            for (let c = 0; c < 3; c++) {
              const atas = data[i00 + c] * (1 - fx) + data[i10 + c] * fx;
              const bawah = data[i01 + c] * (1 - fx) + data[i11 + c] * fx;
              tensor[c * KW * KT + pos] = (atas * (1 - fy) + bawah * fy) / 255;
            }
          }
        }
        return { tensor, scale, padX, padY };
      }

      function iou(a, b) {
        const x1 = Math.max(a[0], b[0]);
        const y1 = Math.max(a[1], b[1]);
        const x2 = Math.min(a[0] + a[2], b[0] + b[2]);
        const y2 = Math.min(a[1] + a[3], b[1] + b[3]);
        const lebar = Math.max(0, x2 - x1);
        const tinggi = Math.max(0, y2 - y1);
        const iris = lebar * tinggi;
        const gab = a[2] * a[3] + b[2] * b[3] - iris;
        return gab > 0 ? iris / gab : 0;
      }

      /* Satu inferensi atas wilayah sumber; kotak dikembalikan dalam
         koordinat frame utuh. */
      /* Model berbentuk tetap menolak masukan non-persegi; sekali ditolak,
         semua inferensi berikutnya kembali ke persegi IMGSZ. */
      let hanyaPersegi = false;

      async function inferWilayah(bitmap, region, ambang, { persegiPanjang = false } = {}) {
        const kanvas = persegiPanjang && PERSEGI_PANJANG && !hanyaPersegi
          ? ukuranMasukanPersegiPanjang(region.w, region.h, IMGSZ)
          : { lebar: IMGSZ, tinggi: IMGSZ };
        let { tensor, scale, padX, padY } = buatTensor(bitmap, region, kanvas.lebar, kanvas.tinggi);
        let hasil;
        try {
          hasil = await session.run({ [namaInput]: new ort.Tensor('float32', tensor, [1, 3, kanvas.tinggi, kanvas.lebar]) });
        } catch (err) {
          if (kanvas.lebar === kanvas.tinggi) throw err;
          hanyaPersegi = true;
          console.warn(`[AI ONNX Worker] model menolak masukan ${kanvas.lebar}x${kanvas.tinggi}, kembali ke ${IMGSZ}x${IMGSZ}: ${err.message}`);
          ({ tensor, scale, padX, padY } = buatTensor(bitmap, region, IMGSZ, IMGSZ));
          hasil = await session.run({ [namaInput]: new ort.Tensor('float32', tensor, [1, 3, IMGSZ, IMGSZ]) });
        }
        const keluaran = hasil[session.outputNames[0]];
        const dat = keluaran.data;
        const jumlah = keluaran.dims[2];
        const mentah = [];
        for (let i = 0; i < jumlah; i++) {
          let skor = 0;
          let kelas = -1;
          for (let k = 0; k < 80; k++) {
            const v = dat[(4 + k) * jumlah + i];
            if (v > skor) { skor = v; kelas = k; }
          }
          if (kelas < 0 || skor < ambang) continue;
          const cx = dat[0 * jumlah + i];
          const cy = dat[1 * jumlah + i];
          const w = dat[2 * jumlah + i];
          const h = dat[3 * jumlah + i];
          const x = (cx - w / 2 - padX) / scale + region.x;
          const y = (cy - h / 2 - padY) / scale + region.y;
          mentah.push({
            class: KELAS_COCO[kelas],
            score: skor,
            bbox: [x, y, w / scale, h / scale],
          });
        }
        /* NMS per kelas, tertinggi dulu. */
        mentah.sort((a, b) => b.score - a.score);
        const terpilih = [];
        for (const m of mentah) {
          if (terpilih.some((t) => t.class === m.class && iou(t.bbox, m.bbox) > AMBANG_NMS)) continue;
          terpilih.push(m);
        }
        return terpilih;
      }

      parentPort.on('message', async (msg) => {
        if (!msg.buffer) return;
        try {
          const decoded = jpeg.decode(msg.buffer, { useTArray: true });
          const bitmap = { width: decoded.width, height: decoded.height, data: decoded.data };
          const frameWidth = bitmap.width;
          const frameHeight = bitmap.height;

          const start = Date.now();

          const ambang = Number.isFinite(msg.threshold)
            ? Math.min(0.95, Math.max(0.05, msg.threshold))
            : 0.5;
          let predictions = await inferWilayah(
            bitmap,
            { x: 0, y: 0, w: frameWidth, h: frameHeight },
            ambang,
            { persegiPanjang: true },
          );

          /* Potongan di sekitar gerakan, sama seperti mesin lama: ambang
             lebih tinggi, kotak digabung dengan deteksi frame utuh. */
          let jumlahPotongan = 0;
          for (const w of (Array.isArray(msg.potongan) ? msg.potongan : []).slice(0, MAKS_POTONGAN)) {
            const s = Math.floor(Math.min(w.s, frameWidth, frameHeight));
            const x = Math.max(0, Math.min(Math.round(w.x), frameWidth - s));
            const y = Math.max(0, Math.min(Math.round(w.y), frameHeight - s));
            if (!(s >= 32)) continue;
            predictions.push(...await inferWilayah(
              bitmap,
              { x, y, w: s, h: s },
              Math.max(ambang, AMBANG_POTONGAN),
            ));
            jumlahPotongan++;
          }
          if (jumlahPotongan) predictions = gabungDeteksi(predictions);
          const duration = Date.now() - start;

          const semua = predictions.map((p) => ({
            class: p.class,
            score: p.score,
            bbox: p.bbox,
            frameWidth,
            frameHeight,
          }));
          const formatted = saringDeteksi(semua, { frameWidth, frameHeight });
          const dibuang = semua.length - formatted.length;

          console.log(`[AI Worker] Detection took ${duration}ms${jumlahPotongan ? ` (+${jumlahPotongan} potongan)` : ''} (onnx). Found ${formatted.length} objects${dibuang > 0 ? ` (${dibuang} disaring)` : ''}: ${formatted.map((p) => `${p.class} (${Math.round(p.score * 100)}%)`).join(', ')}`);

          parentPort.postMessage({ type: 'result', id: msg.id, predictions: formatted });
        } catch (err) {
          parentPort.postMessage({ type: 'error', id: msg.id, error: err.message });
        }
      });
    } catch (err) {
      console.error('[AI ONNX Worker Init Error]', err);
    }
  })();
}

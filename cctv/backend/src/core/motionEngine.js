import "./tfEnv.js";
import EventEmitter from "node:events";
import { createRequire } from "node:module";
import jpeg from "jpeg-js";
import { buatKeadaanKedip, perbaruiKedip } from "./flickerSuppression.js";

export const motionEmitter = new EventEmitter();

function clamp(v, min, max) { return Math.max(min, Math.min(max, v)); }

export function rgbaToGray(rgba, width, height) {
  const out = new Uint8Array(width * height);
  let j = 0;
  for (let i = 0; i < rgba.length; i += 4) {
    out[j++] = Math.round(0.299 * rgba[i] + 0.587 * rgba[i + 1] + 0.114 * rgba[i + 2]);
  }
  return out;
}

/*
  DEKODE JPEG NATIVE, LANGSUNG KE ABU-ABU.

  Mesin gerak berjalan di UTAS UTAMA — utas yang sama yang menyajikan HLS dan
  menjawab API. Dekodenya dulu memakai jpeg-js, pendekode JavaScript murni,
  lalu mengubah RGBA ke abu-abu piksel demi piksel. Terukur di VPS pada frame
  deteksi 854x470: 36 ms per frame. Pada 38 kamera x 1 fps itu 1,4 detik kerja
  per detik di satu utas — mustahil, dan setiap milidetiknya adalah penundaan
  bagi semua penonton video.

  libjpeg-turbo di dalam tfjs-node (sudah terpasang untuk worker AI) mendekode
  frame yang sama LANGSUNG ke kanal luma dalam 4,9 ms — 7x lebih cepat, pada
  resolusi yang SAMA. Resolusinya sengaja tidak diturunkan: ambang mesin gerak
  dikalibrasi pada ukuran blok piksel, dan mengecilkan gambar akan diam-diam
  membuat objek kecil di kejauhan lebih sulit terdeteksi.

  Nilai abu-abunya praktis identik: selisih rata-rata 0,52 dari 255 terhadap
  jalur lama (luma JPEG adalah rumus 0,299/0,587/0,114 yang sama), sementara
  ambang gerak adalah selisih rata-rata 30 per blok. Kepekaan tidak berubah.

  jpeg-js tetap menjadi cadangan bila binding native tidak ada (mis. mesin
  pengembang Windows), supaya tidak ada lingkungan yang kehilangan deteksi.
*/
const requireLokal = createRequire(import.meta.url);
let tfNative; // undefined = belum dicoba, null = tidak tersedia

function muatTfNative() {
  if (tfNative === undefined) {
    try {
      tfNative = requireLokal("@tensorflow/tfjs-node");
    } catch {
      tfNative = null;
    }
  }
  return tfNative;
}

/**
 * JPEG -> bidang luma 8-bit.
 * @param {Buffer} jpegBytes
 * @param {{ paksaJs?: boolean }} [opsi] paksaJs untuk membandingkan kedua jalur di tes
 * @returns {{ data: Uint8Array, width: number, height: number, native: boolean }}
 */
export function dekodeAbu(jpegBytes, { paksaJs = false } = {}) {
  const tf = paksaJs ? null : muatTfNative();
  if (tf) {
    const t = tf.node.decodeJpeg(jpegBytes, 1);
    try {
      const [height, width] = t.shape;
      return { data: new Uint8Array(t.dataSync()), width, height, native: true };
    } finally {
      t.dispose();
    }
  }
  const d = jpeg.decode(jpegBytes, { useTArray: true });
  return { data: rgbaToGray(d.data, d.width, d.height), width: d.width, height: d.height, native: false };
}

export function blendBackground(prev, curr, alpha) {
  const out = new Uint8Array(curr.length);
  const inv = 1 - alpha;
  for (let i = 0; i < curr.length; i++) {
    out[i] = Math.round(prev[i] * inv + curr[i] * alpha);
  }
  return out;
}

export function pointInPolygon(nx, ny, points) {
  let inside = false;
  for (let i = 0, j = points.length - 1; i < points.length; j = i++) {
    const xi = points[i].x, yi = points[i].y;
    const xj = points[j].x, yj = points[j].y;
    const intersect = ((yi > ny) !== (yj > ny)) && (nx < (xj - xi) * (ny - yi) / ((yj - yi) || 1e-9) + xi);
    if (intersect) inside = !inside;
  }
  return inside;
}

export function isIgnoredPoint(nx, ny, ignoreZones) {
  for (const z of ignoreZones) {
    if (z.enabled === false) continue;
    if (z.type === "polygon") {
      if (pointInPolygon(nx, ny, z.points || [])) return true;
      continue;
    }
    // rectangle fallback
    if (z.x != null && z.y != null && z.w != null && z.h != null) {
      if (nx >= z.x && ny >= z.y && nx <= z.x + z.w && ny <= z.y + z.h) return true;
    }
  }
  return false;
}

export function detectMotion(prev, curr, width, height, options) {
  const BLOCK_SIZE = 12;
  const cols = Math.ceil(width / BLOCK_SIZE);
  const rows = Math.ceil(height / BLOCK_SIZE);
  
  // Konversi sensitivitas (1-100) ke threshold pixel-diff
  const sensitivity = clamp(Number(options.sensitivity) || 50, 1, 100);
  const offset = sensitivity - 50;
  const DEFAULT_DIFF = 30;
  const DEFAULT_MIN_BLOCKS = 4;
  
  const diffThreshold = clamp(Math.round(DEFAULT_DIFF - (offset * 0.42)), 8, 80);
  const baseMinBlocks = clamp(Math.round(DEFAULT_MIN_BLOCKS - (offset * 0.06)), 1, 60);

  const resolutionFactor = clamp(Math.sqrt((width * height) / (854 * 480)), 0.20, 1.6);
  const effectiveMinMotionBlocks = clamp(Math.round(baseMinBlocks * resolutionFactor), 1, 160);
  const effectiveMinBoxWidth = clamp(Math.round(18 * resolutionFactor), 6, 18 * 4);
  const effectiveMinBoxHeight = clamp(Math.round(18 * resolutionFactor), 6, 18 * 4);
  
  const active = new Uint8Array(cols * rows);
  /* Keaktifan sebelum penahanan kedip — dipakai untuk menilai blok itu sendiri. */
  const mentah = new Uint8Array(cols * rows);
  const tertahan = options.tertahan && options.tertahan.length === cols * rows ? options.tertahan : null;
  let activeCount = 0;
  const ignoreZones = options.excludeAreas || [];

  for (let by = 0; by < rows; by++) {
    for (let bx = 0; bx < cols; bx++) {
      let sum = 0, count = 0;
      const x0 = bx * BLOCK_SIZE, y0 = by * BLOCK_SIZE;
      const x1 = Math.min(width, x0 + BLOCK_SIZE), y1 = Math.min(height, y0 + BLOCK_SIZE);
      for (let y = y0; y < y1; y++) {
        const row = y * width;
        for (let x = x0; x < x1; x++) { sum += Math.abs(curr[row + x] - prev[row + x]); count++; }
      }
      const centerX = (x0 + x1) / 2 / width;
      const centerY = (y0 + y1) / 2 / height;
      if (isIgnoredPoint(centerX, centerY, ignoreZones)) continue;
      if ((sum / Math.max(1, count)) >= diffThreshold) {
        const i = by * cols + bx;
        mentah[i] = 1;
        if (tertahan && tertahan[i]) continue;
        active[i] = 1; activeCount++;
      }
    }
  }

  const visited = new Uint8Array(cols * rows);
  const boxes = [];
  for (let i = 0; i < active.length; i++) {
    if (!active[i] || visited[i]) continue;
    const queue = [i]; visited[i] = 1;
    let minBx = cols, maxBx = 0, minBy = rows, maxBy = 0, blocks = 0;
    while (queue.length) {
      const idx = queue.pop();
      const bx = idx % cols; const by = Math.floor(idx / cols);
      blocks++; 
      minBx = Math.min(minBx, bx); maxBx = Math.max(maxBx, bx); 
      minBy = Math.min(minBy, by); maxBy = Math.max(maxBy, by);
      
      for (const [nx, ny] of [[bx - 1, by], [bx + 1, by], [bx, by - 1], [bx, by + 1]]) {
        if (nx < 0 || ny < 0 || nx >= cols || ny >= rows) continue;
        const nIdx = ny * cols + nx;
        if (!active[nIdx] || visited[nIdx]) continue;
        visited[nIdx] = 1; queue.push(nIdx);
      }
    }
    if (blocks < effectiveMinMotionBlocks) continue;
    const x = minBx * BLOCK_SIZE, y = minBy * BLOCK_SIZE;
    const w = Math.min(width, (maxBx + 1) * BLOCK_SIZE) - x;
    const h = Math.min(height, (maxBy + 1) * BLOCK_SIZE) - y;
    if (w < effectiveMinBoxWidth || h < effectiveMinBoxHeight) continue;
    boxes.push({ x, y, w, h, blocks });
  }
  return { motion: boxes.length > 0, boxes, activity: activeCount, mentah, aktif: active, cols, rows };
}

export class CameraMotionEngine {
  constructor(cameraId) {
    this.cameraId = cameraId;
    this.previousGray = null;
    /** Skor kedip per blok; lihat core/flickerSuppression.js. */
    this.kedip = null;
    /** Waktu terakhir tiap blok aktif (sesudah penahanan kedip); lihat buktiGerak. */
    this.terakhirAktif = null;
    this.kisi = null;
  }

  /**
   * Bagian blok di dalam sebuah kotak yang aktif dalam `jendelaMs` terakhir.
   * Bukti bahwa ada sesuatu yang bergerak DI kotak itu — lihat
   * core/staticObjectGate.js. Null bila mesin belum punya data untuk ukuran
   * bidang ini (pemanggil harus menganggapnya "tidak diketahui", bukan diam).
   */
  buktiGerak(bbox, frameWidth, frameHeight, { sekarang = Date.now(), jendelaMs }) {
    const k = this.kisi;
    if (!k || !this.terakhirAktif || k.width !== frameWidth || k.height !== frameHeight) return null;
    const [x, y, w, h] = bbox;
    const bx0 = Math.max(0, Math.floor(x / 12)), by0 = Math.max(0, Math.floor(y / 12));
    const bx1 = Math.min(k.cols - 1, Math.floor((x + w - 1) / 12)), by1 = Math.min(k.rows - 1, Math.floor((y + h - 1) / 12));
    let total = 0, aktif = 0;
    const batas = sekarang - jendelaMs;
    for (let by = by0; by <= by1; by++) for (let bx = bx0; bx <= bx1; bx++) {
      total++;
      if (this.terakhirAktif[by * k.cols + bx] >= batas) aktif++;
    }
    return total ? aktif / total : 0;
  }

  processFrame(jpegBytes, options) {
    let decoded;
    try {
      decoded = dekodeAbu(jpegBytes);
    } catch (e) {
      return { error: "decode_error" };
    }
    const gray = decoded.data;
    /* Resolusi deteksi bisa diubah pengguna; latar lama berukuran lain tidak bisa dibandingkan. */
    if (this.previousGray && this.previousGray.length !== gray.length) this.previousGray = null;
    if (!this.previousGray) { 
      this.previousGray = gray; 
      return { motion: false, boxes: [], activity: 0 }; 
    }
    const motion = detectMotion(this.previousGray, gray, decoded.width, decoded.height, {
      ...options,
      tertahan: this.kedip?.tertahan,
    });
    if (!this.kedip || this.kedip.skor.length !== motion.mentah.length) {
      this.kedip = buatKeadaanKedip(motion.mentah.length);
    }
    perbaruiKedip(this.kedip, motion.mentah, motion.cols);
    if (!this.terakhirAktif || this.terakhirAktif.length !== motion.aktif.length) {
      this.terakhirAktif = new Float64Array(motion.aktif.length).fill(-Infinity);
      this.kisi = { cols: motion.cols, rows: motion.rows, width: decoded.width, height: decoded.height };
    }
    const sekarang = options?.sekarang ?? Date.now();
    for (let i = 0; i < motion.aktif.length; i++) if (motion.aktif[i]) this.terakhirAktif[i] = sekarang;
    /* Data per blok hanya untuk mesin ini, tidak ikut disiarkan ke peramban. */
    delete motion.mentah; delete motion.aktif; delete motion.cols; delete motion.rows;
    this.previousGray = blendBackground(this.previousGray, gray, motion.motion ? 0.08 : 0.18);
    
    // Siarkan ke klien secara real-time
    motionEmitter.emit(`motion-${this.cameraId}`, {
      ts: new Date().toISOString(),
      motion: motion.motion,
      boxes: motion.boxes,
      activity: motion.activity,
      frame: { width: decoded.width, height: decoded.height }
    });

    motion.width = decoded.width;
    motion.height = decoded.height;
    return motion;
  }
}

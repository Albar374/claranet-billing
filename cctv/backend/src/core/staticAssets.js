import fs from "node:fs";
import path from "node:path";
import zlib from "node:zlib";

/**
 * Penyajian aset frontend dengan kompresi.
 *
 * KENAPA PERLU
 * Aset dikirim mentah sebelumnya: berkas CSS 141 KB dikirim utuh 141 KB,
 * padahal bentuk gzip-nya 23 KB. Untuk JavaScript perbandingannya serupa. Di
 * jaringan mana pun selain LAN, itu bagian terbesar dari waktu tunggu sebelum
 * halaman muncul — jauh lebih besar daripada yang bisa dihemat dengan memecah
 * bundle.
 *
 * Kompresi dilakukan SEKALI saat server mulai, bukan per permintaan. Server ini
 * berbagi CPU dengan proses ffmpeg, dan mengompresi ulang berkas yang sama pada
 * setiap pemuatan halaman adalah pemborosan yang bisa dihindari sepenuhnya:
 * berkasnya statis, hasilnya selalu sama.
 */

/** Tipe yang layak dikompresi. Gambar dan video sudah terkompresi. */
const COMPRESSIBLE = new Set([".js", ".css", ".html", ".json", ".svg", ".map", ".txt"]);
/** Di bawah ini, biaya header gzip lebih besar daripada hematnya. */
const MIN_BYTES = 1024;

const MIME = {
  ".js": "application/javascript; charset=utf-8",
  ".css": "text/css; charset=utf-8",
  ".html": "text/html; charset=utf-8",
  ".json": "application/json; charset=utf-8",
  ".svg": "image/svg+xml",
  ".map": "application/json; charset=utf-8",
  ".txt": "text/plain; charset=utf-8",
};

/**
 * Siapkan versi terkompresi dari seluruh aset di `dir`.
 * Mengembalikan peta: path URL -> { gzip, type, etag }.
 */
export function precompressAssets(dir) {
  const table = new Map();
  if (!fs.existsSync(dir)) return table;

  const walk = (current, prefix) => {
    for (const entry of fs.readdirSync(current, { withFileTypes: true })) {
      const full = path.join(current, entry.name);
      const urlPath = `${prefix}/${entry.name}`;
      if (entry.isDirectory()) {
        walk(full, urlPath);
        continue;
      }
      const ext = path.extname(entry.name).toLowerCase();
      if (!COMPRESSIBLE.has(ext)) continue;

      const raw = fs.readFileSync(full);
      if (raw.length < MIN_BYTES) continue;

      const gzip = zlib.gzipSync(raw, { level: zlib.constants.Z_BEST_COMPRESSION });
      // Kalau tidak lebih kecil, tidak ada gunanya dikirim terkompresi.
      if (gzip.length >= raw.length) continue;

      const stat = fs.statSync(full);
      table.set(urlPath, {
        gzip,
        type: MIME[ext] || "application/octet-stream",
        etag: `W/"${stat.size.toString(16)}-${stat.mtimeMs.toString(16)}"`,
      });
    }
  };

  walk(dir, "");
  return table;
}

/**
 * Middleware yang menyajikan versi terkompresi bila peramban memintanya.
 *
 * Yang tidak ada di tabel diteruskan ke penyaji statis biasa, jadi gambar,
 * font, dan berkas kecil tetap dilayani seperti sebelumnya.
 */
export function compressedStatic(dir, { immutablePrefix = "/assets/" } = {}) {
  const table = precompressAssets(dir);

  const middleware = (req, res, next) => {
    if (req.method !== "GET" && req.method !== "HEAD") return next();
    const entry = table.get(req.path);
    if (!entry) return next();
    if (!/\bgzip\b/.test(req.headers["accept-encoding"] || "")) return next();

    res.setHeader("Content-Type", entry.type);
    res.setHeader("Content-Encoding", "gzip");
    // Proxy mana pun di depan harus tahu jawabannya berbeda per encoding.
    res.setHeader("Vary", "Accept-Encoding");
    res.setHeader("ETag", entry.etag);
    /*
      Berkas di /assets/ dinamai dengan hash isinya, jadi isinya tidak akan
      pernah berubah untuk nama yang sama — aman disimpan selamanya. index.html
      tidak boleh ikut, karena di situlah nama-nama baru diumumkan.
    */
    res.setHeader(
      "Cache-Control",
      req.path.startsWith(immutablePrefix) ? "public, max-age=31536000, immutable" : "no-cache",
    );

    if (req.headers["if-none-match"] === entry.etag) {
      res.status(304).end();
      return;
    }
    res.setHeader("Content-Length", entry.gzip.length);
    if (req.method === "HEAD") {
      res.status(200).end();
      return;
    }
    res.status(200).end(entry.gzip);
  };

  middleware.assetCount = table.size;
  middleware.compressedBytes = [...table.values()].reduce((sum, e) => sum + e.gzip.length, 0);
  return middleware;
}

/**
 * Apakah path ini permintaan BERKAS, bukan rute aplikasi?
 *
 * Dipakai untuk menentukan mana yang boleh dijawab dengan index.html. Berkas
 * yang tidak ada harus dijawab 404: menjawabnya dengan HTML membuat peramban
 * mencoba menjalankan HTML sebagai JavaScript, dan seluruh halaman mati tanpa
 * pesan apa pun. Rute aplikasi ("/live", "/cameras") justru HARUS dijawab
 * index.html supaya tautan langsung tetap bekerja.
 */
export function isFileRequest(pathname) {
  const p = String(pathname || "");
  if (p.startsWith("/assets/")) return true;
  // Segmen terakhir mengandung titik diikuti ekstensi -> ini nama berkas.
  const last = p.slice(p.lastIndexOf("/") + 1);
  return /\.[a-z0-9]+$/i.test(last);
}

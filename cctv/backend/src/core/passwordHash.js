import { randomBytes, scrypt, timingSafeEqual } from "node:crypto";
import { promisify } from "node:util";

const scryptAsync = promisify(scrypt);

/*
  KENAPA scrypt BAWAAN NODE, BUKAN bcrypt

  Server ini sudah menjalankan ffmpeg untuk belasan kamera di VPS yang sama.
  Menambah dependensi — apalagi yang perlu dikompilasi seperti `bcrypt` —
  berarti menambah satu hal lagi yang bisa gagal saat deploy, demi fungsi yang
  sudah ada di dalam Node. scrypt memenuhi syaratnya: lambat secara sengaja,
  diparameterkan, dan tahan perangkat keras khusus karena butuh memori.

  Versi ASINKRON yang dipakai, bukan `scryptSync`. Proses ini memuxing video
  untuk semua penonton; menghentikan event loop ~100 ms di tengah permintaan
  login akan membuat setiap aliran yang sedang jalan tersendat. scrypt
  asinkron bekerja di threadpool libuv, jadi muxing tetap berjalan.
*/

/** Biaya CPU/memori. N*r*128 = 16 MB, masih di bawah batas maxmem bawaan. */
const N = 16384;
const R = 8;
const P = 1;
const KEYLEN = 32;
const SALTLEN = 16;
const PREFIX = "scrypt";

/**
 * Hash untuk disimpan.
 *
 * Parameternya ikut tertulis di dalam hasil, sehingga biaya bisa dinaikkan
 * kelak tanpa membuat hash lama tidak bisa diverifikasi lagi.
 *
 * @returns {Promise<string>} `scrypt$N$r$p$salt$hash` (salt dan hash base64url)
 */
export async function hashPassword(plain) {
  const password = String(plain ?? "");
  if (!password) throw new Error("Tidak boleh membuat hash dari sandi kosong");
  const salt = randomBytes(SALTLEN);
  const key = await scryptAsync(password, salt, KEYLEN, { N, r: R, p: P });
  return [PREFIX, N, R, P, salt.toString("base64url"), key.toString("base64url")].join("$");
}

/** Apakah nilai tersimpan sudah berupa hash, bukan sandi polos. */
export function isHashed(stored) {
  return typeof stored === "string" && stored.startsWith(PREFIX + "$");
}

/**
 * Apakah sandi cocok dengan nilai tersimpan.
 *
 * MENERIMA SANDI POLOS WARISAN — dan itu disengaja.
 *
 * Seluruh `users.json` yang ada sekarang berisi sandi polos. Kalau verifikasi
 * hanya menerima hash, semua orang langsung terkunci di luar dan dashboard
 * CCTV-nya mati sampai ada yang menyetel ulang basis data pengguna secara
 * manual. Jalur warisan ini membuat perpindahannya tanpa henti layanan:
 * sandi polos masih diterima sekali, lalu `needsRehash` menandainya untuk
 * segera ditulis ulang sebagai hash — lihat pemanggilnya di `login`.
 *
 * Perbandingan sandi polos pun dibuat tahan-waktu, supaya baris warisan ini
 * tidak menjadi lubang pengukuran waktu selama masa perpindahan.
 */
export async function verifyPassword(plain, stored) {
  const password = String(plain ?? "");
  if (typeof stored !== "string" || !stored) return false;

  if (!isHashed(stored)) return samaAman(password, stored);

  const bagian = stored.split("$");
  if (bagian.length !== 6) return false;
  const [, n, r, p, saltB64, hashB64] = bagian;
  const N_ = Number(n), R_ = Number(r), P_ = Number(p);
  if (!Number.isInteger(N_) || !Number.isInteger(R_) || !Number.isInteger(P_)) return false;
  if (N_ < 2 || N_ > 1048576 || R_ < 1 || R_ > 32 || P_ < 1 || P_ > 16) return false;

  let salt, diharap;
  try {
    salt = Buffer.from(saltB64, "base64url");
    diharap = Buffer.from(hashB64, "base64url");
  } catch {
    return false;
  }
  if (!salt.length || !diharap.length) return false;

  let didapat;
  try {
    didapat = await scryptAsync(password, salt, diharap.length, { N: N_, r: R_, p: P_ });
  } catch {
    return false; // parameter di luar batas maxmem, dsb.
  }
  return timingSafeEqual(didapat, diharap);
}

/** Apakah nilai tersimpan perlu ditulis ulang dengan skema sekarang. */
export function needsRehash(stored) {
  return !isHashed(stored);
}

/**
 * Perbandingan dua string yang lamanya tidak bergantung pada isinya.
 *
 * `timingSafeEqual` menolak buffer berbeda panjang, jadi keduanya di-hash
 * dahulu ke panjang tetap. Panjang sandi memang masih bisa tersimpulkan dari
 * hal lain, tetapi isinya tidak.
 */
function samaAman(a, b) {
  const ba = Buffer.from(a, "utf8");
  const bb = Buffer.from(b, "utf8");
  if (ba.length !== bb.length) {
    // Tetap lakukan satu perbandingan agar lamanya tidak bercerita.
    timingSafeEqual(ba, ba);
    return false;
  }
  return timingSafeEqual(ba, bb);
}

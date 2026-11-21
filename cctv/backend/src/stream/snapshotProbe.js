import { fetchSnapshot } from "../modules/devices/hikvisionIsapi.js";
import { galatAutentikasi, kunciPerangkat, penjagaAutentikasi } from "../core/authBackoff.js";
import { gerbangPerangkat } from "../core/snapshotPacing.js";
import { resolveSnapshotChannel } from "./snapshotFeeder.js";

/**
 * Uji sumber SNAPSHOT: tarik SATU gambar ISAPI dari kanal kamera ini.
 *
 * KENAPA ADA
 * buildSourceUrl untuk SNAPSHOT adalah "pipe:0" (ffmpeg membaca stdin), jadi
 * uji HTTP yang dulu dipakai melempar 'Protocol "pipe:" not supported'.
 * Terukur 6 Nov: tombol Probe pada kesepuluh kamera snapshot berakhir HTTP
 * 500, dan Probe Semua berhenti total di kamera snapshot pertama.
 *
 * Hikvision mengunci IP setelah beberapa login gagal, jadi uji ini tidak
 * pernah mengetuk perangkat yang sedang dijeda karena menolak sandi.
 *
 * `bersama`:
 *   true  — kamera TERSIMPAN (Probe, Probe Semua). Sandinya sama dengan yang
 *           dipakai pengumpan live, jadi hasilnya dicatat ke penjaga bersama.
 *   false — isian FORM yang belum disimpan. Sandi yang diketik bisa saja
 *           salah sementara kamera tersimpannya benar; mencatat penolakan
 *           itu akan ikut menghentikan live seluruh kanal perangkat tersebut.
 *
 * @returns {Promise<{ ok: boolean, skipped?: boolean, error?: string, bytes?: number,
 *   info?: { streams: Array<{ codec_type: string, codec_name: string }> } }>}
 */
export async function ujiSnapshot(camera, { timeoutMs = 6000, bersama = true } = {}) {
  if (camera.username && !camera.password) {
    return { ok: false, error: "Password perangkat kosong; isi password sebelum menguji snapshot" };
  }
  const device = {
    ip: camera.ip,
    httpPort: camera.httpPort || 80,
    username: camera.username,
    password: camera.password,
  };
  const kunci = kunciPerangkat(device);
  const boleh = bersama ? penjagaAutentikasi.bolehCoba(kunci) : !penjagaAutentikasi.dalamJeda(kunci);
  if (!boleh) {
    const detik = Math.ceil(penjagaAutentikasi.sisaMs(kunci) / 1000);
    return {
      ok: false,
      skipped: true,
      error: detik > 0
        ? `Perangkat sedang dijeda karena menolak kredensial (sisa ${detik} detik); uji ditunda agar akun tidak terkunci`
        : "Kredensial perangkat sedang diuji kanal lain; coba lagi beberapa detik lagi",
    };
  }
  const lepas = await gerbangPerangkat.ambil(kunci);
  try {
    const jpeg = await fetchSnapshot(device, resolveSnapshotChannel(camera), { timeoutMs });
    if (bersama) penjagaAutentikasi.berhasil(kunci);
    return {
      ok: true,
      bytes: jpeg.length,
      info: { streams: [{ codec_type: "video", codec_name: "mjpeg" }] },
    };
  } catch (err) {
    if (bersama) {
      if (galatAutentikasi(err)) {
        if (!penjagaAutentikasi.dalamJeda(kunci)) {
          penjagaAutentikasi.ditolak(kunci, { kunciDetik: err.kunciDetik ?? null });
        }
      } else if (err.status === 502) {
        // Perangkat menjawab (isi bukan JPEG / kanal kosong): sandinya diterima.
        penjagaAutentikasi.berhasil(kunci);
      }
    }
    return { ok: false, error: String(err?.message || "Snapshot gagal").split("\n")[0].slice(0, 300) };
  } finally {
    lepas();
  }
}

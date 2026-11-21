import { strict as assert } from "node:assert";
import { test } from "node:test";
import { ringkasKegagalan } from "../src/core/decodeProbe.js";

/**
 * Penjaga ringkasan kegagalan dekode.
 *
 * Keluaran ffmpeg memuat baris `Input #0, rtsp, from 'rtsp://admin:sandi@ip'`.
 * Kalau diteruskan apa adanya ke dialog, kata sandi kamera terbaca siapa pun
 * yang membukanya — kesalahan yang sama persis dengan yang baru diperbaiki
 * pada streamError.js.
 */

const STDERR_ASLI = `
[rtsp @ 0x5] method DESCRIBE failed: 401 Unauthorized
Input #0, rtsp, from 'rtsp://admin:rahasia123@192.168.1.10:554/Streaming/Channels/101':
`;

test("tidak pernah meneruskan URL atau kata sandi", () => {
  const hasil = ringkasKegagalan(STDERR_ASLI);
  assert.doesNotMatch(hasil, /rtsp:|rahasia123|admin|192\.168/i);
});

test("mengenali kegagalan autentikasi", () => {
  assert.match(ringkasKegagalan(STDERR_ASLI), /Autentikasi/i);
});

test("mengenali codec proprietary dan mengarahkan ke menu DVR", () => {
  /*
    Gejala DVR Hikvision yang diset H.265+: sambungan berhasil, tetapi
    parameter set-nya tidak sah sehingga tidak satu frame pun bisa dirakit.
    Pesannya harus mengarah ke setelan PERANGKAT, karena di dashboard memang
    tidak ada yang bisa diperbaiki.
  */
  const teks = "[hevc @ 0x1] SPS 0 does not exist.\n[hevc @ 0x1] PPS id out of range: 2";
  assert.match(ringkasKegagalan(teks), /proprietary|DVR/i);
});

test("mengenali path salah dan waktu tunggu habis", () => {
  assert.match(ringkasKegagalan("method DESCRIBE failed: 404 Not Found"), /tidak ditemukan/i);
  assert.match(ringkasKegagalan("Connection timed out"), /Waktu tunggu/i);
  assert.match(ringkasKegagalan("Connection refused"), /ditolak/i);
});

test("stderr kosong tetap menghasilkan keterangan yang bisa dibaca", () => {
  // Diam bukan penjelasan: pengguna harus tetap tahu apa yang terjadi.
  assert.match(ringkasKegagalan(""), /tidak ada frame/i);
  assert.match(ringkasKegagalan(null), /tidak ada frame/i);
});

test("keluaran yang tak dikenal tidak dibocorkan mentah-mentah", () => {
  const aneh = "sesuatu yang tidak dikenal dari ffmpeg dengan rtsp://user:pw@ip di dalamnya";
  const hasil = ringkasKegagalan(aneh);
  assert.doesNotMatch(hasil, /rtsp:|pw@/i);
  assert.match(hasil, /Gagal mendekode/i);
});

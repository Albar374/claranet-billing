import { strict as assert } from "node:assert";
import { test } from "node:test";
import { isJpeg, markLikelyEmpty, shouldTrySnapshot } from "../src/core/snapshotFallback.js";

/**
 * Penjaga jalur cadangan snapshot.
 *
 * Kegagalan yang diperbaiki: DVR yang sehat ditolak saat ditambahkan, dengan
 * pesan "Tidak ada pola URL kanal yang cocok" — yang terbaca seolah alamat atau
 * kredensialnya salah. Padahal RTSP-nya memang mengirim bitstream rusak,
 * sementara snapshot ISAPI-nya sempurna di 16 dari 16 kanal.
 */

function jpeg(size = 4096) {
  const b = Buffer.alloc(size);
  b[0] = 0xff; b[1] = 0xd8;
  return b;
}

test("mengenali JPEG dari penanda awalnya", () => {
  assert.equal(isJpeg(jpeg()), true);
});

test("menolak balasan yang bukan JPEG", () => {
  /*
    Perangkat kadang menjawab HTTP 200 dengan halaman galat HTML. Tanpa
    pemeriksaan ini, HTML itu masuk ke pipeline dan tampil sebagai frame rusak.
  */
  assert.equal(isJpeg(Buffer.from("<html>error</html>")), false);
  assert.equal(isJpeg(null), false);
  assert.equal(isJpeg(Buffer.alloc(0)), false);
});

test("menolak gambar yang terlalu kecil untuk berarti", () => {
  assert.equal(isJpeg(jpeg(200)), false);
});

test("snapshot hanya dicoba setelah RTSP gagal", () => {
  // RTSP yang berhasil selalu lebih baik: video sungguhan, bukan rentetan gambar.
  assert.equal(shouldTrySnapshot({ rtspOk: true, httpPort: 80 }), false);
  assert.equal(shouldTrySnapshot({ rtspOk: false, httpPort: 80 }), true);
});

test("port HTTP yang tidak masuk akal membatalkan jalur cadangan", () => {
  assert.equal(shouldTrySnapshot({ rtspOk: false, httpPort: 0 }), false);
  assert.equal(shouldTrySnapshot({ rtspOk: false, httpPort: 70000 }), false);
  assert.equal(shouldTrySnapshot({ rtspOk: false, httpPort: undefined }), false);
});

test("menandai kanal yang gambarnya seragam sebagai kemungkinan kosong", () => {
  /*
    DVR 16 kanal dengan 5 kamera terpasang mengembalikan layar "no signal" yang
    sama persis untuk 11 sisanya — ukurannya identik sampai byte terakhir.
  */
  const hasil = markLikelyEmpty([
    { channel: 1, ok: true, bytes: 21024 },
    { channel: 2, ok: true, bytes: 14568 },
    { channel: 3, ok: true, bytes: 8700 },
    { channel: 4, ok: true, bytes: 8700 },
    { channel: 5, ok: true, bytes: 8700 },
  ]);
  assert.equal(hasil[0].likelyEmpty, false);
  assert.equal(hasil[1].likelyEmpty, false);
  assert.equal(hasil[2].likelyEmpty, true);
  assert.equal(hasil[4].likelyEmpty, true);
});

test("dua kanal berukuran sama TIDAK cukup untuk dianggap kosong", () => {
  // Dua kamera menghadap tembok putih bisa saja berukuran sama.
  const hasil = markLikelyEmpty([
    { channel: 1, ok: true, bytes: 9000 },
    { channel: 2, ok: true, bytes: 9000 },
  ]);
  assert.equal(hasil[0].likelyEmpty, false);
});

test("kanal yang gagal tidak ikut ditandai", () => {
  const hasil = markLikelyEmpty([{ channel: 1, ok: false, bytes: 0 }]);
  assert.equal(hasil[0].likelyEmpty, false);
});

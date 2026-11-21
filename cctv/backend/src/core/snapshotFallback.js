/**
 * Kapan pemindaian kanal perekam harus beralih ke snapshot ISAPI.
 *
 * KENAPA JALUR CADANGAN INI ADA
 * Sebagian DVR Hikvision menjawab RTSP dengan benar tetapi mengirim bitstream
 * yang tidak bisa didekode: ffprobe melaporkan `VPS does not exist`,
 * `SPS 0 does not exist`, `PPS id out of range`, dan tidak satu pun informasi
 * aliran keluar. Perangkatnya sendiri sehat — snapshot ISAPI-nya mengembalikan
 * JPEG yang sempurna untuk setiap kanal.
 *
 * Sebelum ini pemindaian hanya mencoba RTSP, lalu menyerah dengan pesan
 * "Tidak ada pola URL kanal yang cocok" — yang terbaca seolah alamat atau
 * kredensialnya salah, padahal keduanya benar. Diukur pada DS-7216HQHI-K1/E
 * di 192.168.47.190: 14 pola RTSP dicoba, semuanya gagal; ISAPI mengembalikan
 * JPEG sah pada 16 dari 16 kanal.
 */

/** Ukuran minimum agar sebuah balasan layak disebut gambar. */
const MIN_JPEG_BYTES = 1024;

/** Apakah isi balasan benar-benar JPEG. */
export function isJpeg(buffer) {
  return Buffer.isBuffer(buffer)
    && buffer.length >= MIN_JPEG_BYTES
    && buffer[0] === 0xff
    && buffer[1] === 0xd8;
}

/**
 * Apakah layak mencoba snapshot setelah RTSP gagal.
 *
 * Hanya bila RTSP-nya memang gagal DAN port HTTP-nya masuk akal. Kalau RTSP
 * berhasil, jalur itu selalu lebih baik: video sungguhan, bukan rentetan gambar.
 */
export function shouldTrySnapshot({ rtspOk, httpPort }) {
  if (rtspOk) return false;
  const port = Number(httpPort);
  return Number.isInteger(port) && port >= 1 && port <= 65535;
}

/**
 * Kanal mana yang layak ditawarkan untuk ditambahkan.
 *
 * Kanal yang gambarnya identik ukurannya dengan banyak kanal lain hampir selalu
 * layar "no signal" yang sama — DVR 16 kanal dengan 5 kamera terpasang
 * mengembalikan gambar biru yang sama persis untuk 11 sisanya. Kanal itu tetap
 * DITAWARKAN, tapi ditandai agar bisa dibedakan: menyembunyikannya berisiko
 * membuang kanal yang kebetulan mirip, sedangkan menandainya hanya memberi
 * informasi.
 */
export function markLikelyEmpty(channels) {
  const jumlahPerUkuran = new Map();
  for (const c of channels) {
    if (!c.ok || !c.bytes) continue;
    jumlahPerUkuran.set(c.bytes, (jumlahPerUkuran.get(c.bytes) || 0) + 1);
  }
  // Ambang 3: dua kamera menghadap tembok putih bisa saja berukuran sama.
  return channels.map((c) => ({
    ...c,
    likelyEmpty: Boolean(c.ok && c.bytes && (jumlahPerUkuran.get(c.bytes) || 0) >= 3),
  }));
}

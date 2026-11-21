/**
 * Pemisah kotak (box) MP4 untuk aliran fragmented MP4.
 *
 * fMP4 dari ffmpeg datang sebagai rentetan kotak tingkat atas: `ftyp` dan
 * `moov` di awal (segmen inisialisasi), lalu pasangan `moof`+`mdat` berulang
 * (fragmen media). MediaSource di peramban menuntut urutan itu utuh: setiap
 * penonton baru HARUS menerima segmen inisialisasi lebih dulu, dan sesudahnya
 * hanya boleh menerima fragmen yang lengkap.
 *
 * Karena itu aliran dari stdout ffmpeg tidak bisa diteruskan apa adanya —
 * potongan yang datang dari pipa tidak sejajar dengan batas kotak. Modul ini
 * menyusunnya kembali menjadi kotak-kotak utuh.
 */

/** Ukuran header kotak: 4 byte ukuran + 4 byte tipe. */
const HEADER = 8;

/**
 * Pengurai aliran. Panggil `push(chunk)`; callback dipanggil sekali untuk
 * setiap kotak tingkat atas yang lengkap.
 */
export function createBoxSplitter(onBox) {
  let buffer = Buffer.alloc(0);

  return function push(chunk) {
    buffer = buffer.length ? Buffer.concat([buffer, chunk]) : chunk;

    for (;;) {
      if (buffer.length < HEADER) return;
      const size = buffer.readUInt32BE(0);
      const type = buffer.toString("ascii", 4, 8);

      /*
        Ukuran 0 berarti "sampai akhir berkas" dan ukuran 1 berarti ukuran
        64-bit menyusul. Keduanya tidak pernah dipakai muxer fMP4 ffmpeg untuk
        aliran langsung; kalau muncul, aliran ini tidak bisa dipercaya lagi dan
        lebih baik berhenti daripada mengirim data rusak ke peramban.
      */
      if (size < HEADER) throw new Error(`Ukuran kotak MP4 tidak masuk akal: ${size} (${type})`);
      if (buffer.length < size) return;

      onBox(type, buffer.subarray(0, size));
      buffer = buffer.subarray(size);
    }
  };
}

/** Kotak yang menyusun segmen inisialisasi, sebelum fragmen pertama. */
export const INIT_BOXES = new Set(["ftyp", "moov"]);

/**
 * Baca string codec untuk MediaSource dari kotak `moov`.
 *
 * Peramban menolak SourceBuffer bila string codec-nya tidak cocok dengan isi
 * sebenarnya, jadi menebak "avc1.640028" untuk semua kamera akan gagal pada
 * perangkat berprofil lain. Nilainya dibaca langsung dari kotak `avcC`:
 * byte 1-3 setelah versinya adalah profile_idc, profile_compatibility, dan
 * level_idc — persis tiga byte yang membentuk string itu.
 */
export function readAvcCodec(moov) {
  const at = moov.indexOf("avcC", 0, "ascii");
  if (at === -1 || at + 8 > moov.length) return null;
  // Setelah "avcC" ada 1 byte configurationVersion, lalu tiga byte profil.
  const profile = moov[at + 5];
  const compat = moov[at + 6];
  const level = moov[at + 7];
  const hex = (n) => n.toString(16).padStart(2, "0");
  return `avc1.${hex(profile)}${hex(compat)}${hex(level)}`;
}

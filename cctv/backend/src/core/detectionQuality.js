/*
  MENYARING DETEKSI YANG TIDAK MUNGKIN BENAR.

  Model objek selalu mengeluarkan sebagian dugaan yang salah, dan menaikkan
  ambang kepercayaan saja bukan jawabannya: terukur di kamera terpasang,
  orang yang NYATA hanya mendapat skor 0,18-0,50 karena sudutnya tinggi dan
  jauh. Menaikkan ambang sampai salah-positif hilang juga menghapus orang
  yang sungguh ada.

  Yang dipakai di sini geometri, bukan kepercayaan. Dua hal yang bisa
  dinyatakan dengan pasti tentang sebuah kotak:

  1. Kotak yang terlalu KECIL tidak membawa informasi yang cukup untuk
     dipercaya. Pada masukan deteksi 854x480 (410 ribu piksel), kotak 18x18
     piksel hanya sekitar 0,08% bidang — pada ukuran itu bercak bayangan,
     pantulan lampu, dan daun bergerak sama saja bentuknya dengan orang.

  2. Orang BERDIRI lebih tinggi daripada lebar. Kotak "person" yang jauh lebih
     lebar daripada tingginya hampir selalu sesuatu yang lain: bayangan
     memanjang, dua orang yang menyatu, atau mobil yang terpotong. Batasnya
     dibuat longgar supaya orang yang membungkuk, duduk, atau jongkok tetap
     lolos.

  Keduanya murni, jadi bisa diuji tanpa model apa pun.
*/

/**
 * Luas minimum sebuah kotak, sebagai bagian dari luas bidang.
 *
 * 0,0008 = 0,08%. Pada 854x480 itu sekitar 328 piksel persegi, kurang lebih
 * 18x18. Sengaja rendah: orang di ujung halaman memang kecil, dan tujuannya
 * membuang bercak, bukan membuang jarak.
 */
export const LUAS_MIN_RELATIF = 0.0008;

/**
 * Rasio tinggi/lebar paling rendah yang masih mungkin untuk seorang manusia.
 *
 * 0,6 berarti kotak boleh sampai sekitar 1,7 kali lebih lebar daripada
 * tinggi sebelum ditolak. Angka itu jauh lebih longgar daripada proporsi
 * manusia berdiri (sekitar 2,5 tinggi berbanding lebar) supaya orang
 * membungkuk, duduk, jongkok, dan yang terpotong di tepi bidang tidak ikut
 * terbuang.
 */
export const RASIO_MIN_ORANG = 0.6;

/** Kelas yang diperiksa proporsinya. Kendaraan memang lebar, jadi dikecualikan. */
const DIPERIKSA_PROPORSI = new Set(["person"]);

/**
 * Apakah sebuah kotak layak dipercaya.
 *
 * @param {{class?: string, bbox?: number[]}} p
 * @param {{frameWidth?: number, frameHeight?: number}} bidang
 */
export function kotakLayak(p, bidang = {}) {
  if (!p || !Array.isArray(p.bbox) || p.bbox.length < 4) return false;
  const [, , w, h] = p.bbox.map(Number);
  if (!(w > 0) || !(h > 0)) return false;

  const lebarBidang = Number(bidang.frameWidth ?? p.frameWidth);
  const tinggiBidang = Number(bidang.frameHeight ?? p.frameHeight);

  /*
    Tanpa ukuran bidang yang sah, pemeriksaan luas dilewati — bukan ditolak.
    Menolak akan mematikan deteksi sepenuhnya pada pemanggil mana pun yang
    tidak mengirim ukuran bidang, dan itu kerusakan yang jauh lebih besar
    daripada membiarkan satu bercak lolos.
  */
  if (Number.isFinite(lebarBidang) && Number.isFinite(tinggiBidang)
    && lebarBidang > 0 && tinggiBidang > 0) {
    const bagian = (w * h) / (lebarBidang * tinggiBidang);
    if (bagian < LUAS_MIN_RELATIF) return false;
  }

  if (DIPERIKSA_PROPORSI.has(String(p.class)) && h / w < RASIO_MIN_ORANG) return false;

  return true;
}

/** Buang kotak yang tidak layak dipercaya. */
export function saringDeteksi(predictions, bidang = {}) {
  if (!Array.isArray(predictions)) return [];
  return predictions.filter((p) => kotakLayak(p, bidang));
}

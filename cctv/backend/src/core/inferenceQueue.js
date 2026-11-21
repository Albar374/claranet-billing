/*
  ANTREAN PENDEK DI DEPAN KOLAM WORKER.

  Frame dulu langsung DIBUANG begitu semua worker sibuk. Dengan 24 kamera
  terukur 167 dari 528 permintaan per menit terbuang (~30%), padahal kolam
  hanya menyelesaikan 6,6 inferensi/detik dari kapasitas ~12,5. Kapasitasnya
  cukup; yang terjadi adalah LONJAKAN — cabang deteksi semua kamera mengirim
  frame pada detik yang sama, dan yang datang saat kedua worker sedang sibuk
  terbuang walau sepersekian detik kemudian worker itu menganggur. Yang paling
  dirugikan justru kamera yang ramai gerakan, karena merekalah yang meminta
  pada laju penuh.

  Antrean pendek menyerap lonjakan itu. Prinsip lamanya tetap dijaga: frame
  yang sudah terlalu lama menunggu tetap dibuang, karena deteksi pada gambar
  basi lebih menyesatkan daripada tidak ada deteksi. Pada 1 fps, 1,5 detik
  berarti frame itu masih yang terbaru dari kameranya — streamManager tidak
  mengirim frame kedua selama yang pertama belum selesai (`aiBusy`).
*/
export const MAKS_UMUR_ANTRE_MS = 1500;

/**
 * Ambil tugas berikutnya yang masih segar; yang basi dikembalikan terpisah
 * supaya pemanggil bisa menyelesaikannya sebagai "dibuang".
 *
 * @param {Array<{ dibuatPada: number }>} antrean diubah di tempat (FIFO)
 * @param {number} sekarang
 * @param {number} [maksUmur]
 */
export function ambilDariAntrean(antrean, sekarang, maksUmur = MAKS_UMUR_ANTRE_MS) {
  const basi = [];
  while (antrean.length) {
    const x = antrean.shift();
    if (sekarang - x.dibuatPada > maksUmur) { basi.push(x); continue; }
    return { berikut: x, basi };
  }
  return { berikut: null, basi };
}

/*
  LAJU TARIK SNAPSHOT: PENUH UNTUK PENONTON, SECUKUPNYA UNTUK DETEKSI.

  Perangkat snapshot berbagi satu kapasitas untuk semua kanalnya. Terukur
  pada DVR PATUHA di 1920x1080: sekitar 11-12 gambar per detik TOTAL. Dengan
  deteksi latar menyala di 16 kanal, tiap kanal hanya mendapat ~1,05 fps;
  mematikan 10 kanal "NO VIDEO" menaikkan 6 kanal sisanya ke ~1,9 fps.

  Artinya kanal yang ditarik tanpa ada yang menonton mengambil jatah gambar
  dari kanal yang SEDANG ditonton. Padahal deteksi hanya memakai 1 frame per
  detik (`fps=` pada cabang deteksi) — menarik 5 fps untuk kanal yang tidak
  dilihat siapa pun membuang empat perlima kapasitas perangkat.

  Jadi: ada penonton -> laju penuh setelan kamera; tidak ada -> laju deteksi.

  Kanal yang dilaporkan perangkat "NO VIDEO" ditarik 0,5 fps walau ditonton:
  isinya hanya layar hitam dan jam OSD (lihat core/videoInputStatus.js).
  Terukur 24 Okt di PATUHA: pada 1 fps sepuluh kanal kosong tetap memakan
  ~10 dari ~16 gambar/detik kapasitas perangkat, dan enam kanal bergambar
  tertahan di ~1,1 fps. Di bawah 1 fps barulah kapasitasnya benar-benar
  berpindah ke kanal bergambar. Jamnya tetap bergerak, per dua detik.
*/
export const LAJU_TANPA_VIDEO = 0.5;

export function lajuSnapshot({ penuh, detectFps, adaPenonton, tanpaVideo = false }) {
  const p = Number(penuh) > 0 ? Number(penuh) : 1;
  if (tanpaVideo === true) return LAJU_TANPA_VIDEO;
  if (adaPenonton) return p;
  const d = Number(detectFps);
  const latar = Number.isFinite(d) && d > 0 ? Math.ceil(d) : 1;
  return Math.max(1, Math.min(p, latar));
}

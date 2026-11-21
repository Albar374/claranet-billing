/*
  BENDA DIAM YANG DIKIRA ORANG.

  37 dari 42 event "person" dalam dua jam (24 Okt) ternyata benda yang tidak
  pernah bergerak, terdeteksi ulang setiap beberapa menit:
    - PATUHA CH02: kursi kosong (18 event);
    - DVR GRAND CH02: kotak raksasa di atas meja koridor (10);
    - DVR GRAND CH04: tas merah muda di sudut (9).

  Ambang kepercayaan saja tidak bisa memisahkannya: kursi itu 0,32, tetapi
  orang sungguhan di frame utuh sering juga 0,3-0,4. Yang membedakan adalah
  GERAKAN di dalam kotaknya. Diukur pada 1800 frame nyata: kursi dan meja
  0,00-0,01 bagian bloknya aktif dalam 10 detik terakhir, orang yang
  berjalan 0,4-0,9.

  Gerakan saja juga tidak cukup: operator NOC yang duduk diam bisa 0,00
  selama puluhan detik. Tetapi dari potongan ia berskor 0,85, sementara benda
  diam tetap rendah. Jadi kotak "person" diterima bila YAKIN (skor >= 0,5)
  ATAU ada gerakan di dalamnya. Pada data berlabel itu presisi naik dari
  79% ke 97% dengan kehilangan 5 dari 176 deteksi benar.

  Hanya "person". Kendaraan yang terparkir memang diam dan memang ada.

  Pintu "yakin" tidak berlaku bagi kotak setinggi hampir seluruh bingkai.
  Meja koridor DVR GRAND CH02 terbaca sebagai orang setinggi 97% bingkai,
  skor 0,30-0,46 tanpa gerak sama sekali — sesekali menyentuh 0,50, dan tiap
  kali itu jadi event "person" (4 event dalam 3 jam, 24 Okt). Di data
  berlabel tidak ada SATU pun orang sungguhan setinggi >= 70% bingkai (33
  kotak, semuanya meja); orang paling tinggi di NOC 33%. Kotak raksasa
  tetap diterima bila ada gerakan di dalamnya.
*/

export const SKOR_YAKIN_DIAM = 0.5;
export const TINGGI_RAKSASA = 0.85;
export const BUKTI_GERAK_MIN = 0.1;
export const JENDELA_BUKTI_MS = 10000;
const KELAS_DIGERBANG = new Set(["person"]);

/**
 * @param {Array<{class:string, score:number, bbox:number[], frameWidth?:number, frameHeight?:number}>} predictions
 * @param {(bbox:number[], frameWidth:number, frameHeight:number) => number|null} buktiGerak
 *   bagian blok kotak yang aktif dalam jendela; null = tidak diketahui
 */
export function saringBendaDiam(predictions, buktiGerak) {
  if (!Array.isArray(predictions)) return [];
  return predictions.filter((p) => {
    if (!KELAS_DIGERBANG.has(p.class)) return true;
    const raksasa = p.bbox[3] >= TINGGI_RAKSASA * p.frameHeight;
    if (p.score >= SKOR_YAKIN_DIAM && !raksasa) return true;
    const bukti = buktiGerak(p.bbox, p.frameWidth, p.frameHeight);
    /*
      Tanpa data gerak (mesin baru mulai, ukuran frame berubah) kotak
      DITERIMA: menolak berarti deteksi orang mati diam-diam setiap kali
      aliran dimulai ulang.
    */
    if (bukti === null || bukti === undefined) return true;
    return bukti >= BUKTI_GERAK_MIN;
  });
}

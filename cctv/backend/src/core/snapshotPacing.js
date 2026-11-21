/*
  Penjadwalan tarikan snapshot: adil per perangkat, dan frame yang berjarak rata.

  Diukur 24 Okt pada kamera yang ditonton (target 5/3 fps):
    PATUHA  7 kanal ~1 fps, 9 kanal 0,17 fps;  PALAPA 0,1-0,7 fps;  DVR GRAND 2,8-3,5.
  Padahal di atas feeder yang sedang jalan perangkat masih sanggup melayani
  +13,8 / +4,9 / +15,4 frame/s lagi bila diminta serentak. Yang membatasi
  bukan perangkatnya, melainkan cara menarik:

  1. Satu tarikan per kanal sekaligus — laju mentok di 1/latensi
     (PALAPA 780 ms → paling banyak 1,3 fps) walau perangkat bisa paralel.
     Kini: sampai MAKS_TERBANG_KANAL tarikan per kanal.
  2. Tanpa antrean, enam belas kanal berebut; yang kalah kelaparan.
     Kini: antrean FIFO per perangkat dengan batas serentak, seperti batas
     koneksi per host di peramban — tiap kanal dapat giliran yang sama.
  3. Frame masuk ke ffmpeg saat TIBA, dan ffmpeg memberinya waktu jam dinding
     — getaran latensi jadi getaran gerak. Kini: penyangga getar (jitter
     buffer, seperti pada RTP/WebRTC): frame dilepas pada "waktu mulai
     tarikan + tunda tetap", jadi jaraknya mengikuti jadwal tarikan yang rata.
*/

export const MAKS_TERBANG_KANAL = 2;
/*
  Diturunkan dari 8 (6 Nov). Log DVR PATUHA (DS-7216HQHI-K1/E, V4.21.100)
  mencatat stopAbnormal -> devicePowerOn 76 kali sejak 22 Okt, dan hari ini
  DVR hanya reboot pada rentang saat aplikasi menariknya (tidak sekali pun
  selama ~1 jam ia terkunci dan tidak ditarik). Delapan encode JPEG serentak
  terlalu banyak untuk DVR kelas ini; empat masih melayani ~8-10 gambar/dtk
  pada latensi terukur 250-480 ms.
*/
export const BATAS_SERENTAK_PERANGKAT = 4;
/* Tunda penyangga: persentil latensi terakhir, dalam batas ini. */
export const TUNDA_MIN_MS = 0;
export const TUNDA_MAKS_MS = 1500;
const PERSENTIL_TUNDA = 0.8;
const JENDELA_LATENSI = 20;

/**
 * Antrean serentak per perangkat. `ambil(kunci, batas)` menunggu giliran
 * (urut kedatangan) dan mengembalikan fungsi pelepas yang aman dipanggil
 * berkali-kali.
 */
export function buatGerbangPerangkat() {
  const per = new Map();
  const keadaan = (kunci) => {
    let s = per.get(kunci);
    if (!s) { s = { aktif: 0, antre: [] }; per.set(kunci, s); }
    return s;
  };
  function lanjutkan(kunci, batas) {
    const s = per.get(kunci);
    if (!s) return;
    while (s.aktif < batas && s.antre.length) {
      s.aktif += 1;
      s.antre.shift()();
    }
    if (!s.aktif && !s.antre.length) per.delete(kunci);
  }
  return {
    ambil(kunci, batas = BATAS_SERENTAK_PERANGKAT) {
      const s = keadaan(kunci);
      return new Promise((resolve) => {
        s.antre.push(() => {
          let lepas = false;
          resolve(() => {
            if (lepas) return;
            lepas = true;
            s.aktif -= 1;
            lanjutkan(kunci, batas);
          });
        });
        lanjutkan(kunci, batas);
      });
    },
    /** Untuk pengamatan dan pengujian. */
    keadaan(kunci) {
      const s = per.get(kunci);
      return s ? { aktif: s.aktif, antre: s.antre.length } : { aktif: 0, antre: 0 };
    },
  };
}

/** Gerbang bersama semua feeder di proses ini. */
export const gerbangPerangkat = buatGerbangPerangkat();

/** Perkiraan tunda penyangga dari latensi tarikan terakhir. */
export function buatPerkiraanTunda() {
  const lat = [];
  return {
    catat(ms) {
      if (!Number.isFinite(ms) || ms < 0) return;
      lat.push(ms);
      if (lat.length > JENDELA_LATENSI) lat.shift();
    },
    tunda() {
      if (!lat.length) return TUNDA_MIN_MS;
      const urut = [...lat].sort((a, b) => a - b);
      const p = urut[Math.min(urut.length - 1, Math.floor(urut.length * PERSENTIL_TUNDA))];
      return Math.min(TUNDA_MAKS_MS, Math.max(TUNDA_MIN_MS, Math.round(p)));
    },
  };
}

/**
 * Kapan frame bernomor `no` (tarikannya dimulai `mulai`) dilepas ke ffmpeg.
 * Null = buang: frame yang lebih baru sudah dilepas, jadi frame ini basi dan
 * melepasnya akan membuat gambar mundur.
 */
export function waktuLepas({ no, mulai, tunda, sekarang, terakhirDilepas }) {
  if (no <= terakhirDilepas) return null;
  return Math.max(sekarang, mulai + tunda);
}

/** Median dan p95 jarak antarframe yang dilepas, untuk statistik. */
export function ringkasJeda(jeda) {
  if (!jeda.length) return { medianMs: null, p95Ms: null };
  const u = [...jeda].sort((a, b) => a - b);
  return { medianMs: Math.round(u[u.length >> 1]), p95Ms: Math.round(u[Math.min(u.length - 1, Math.floor(u.length * 0.95))]) };
}

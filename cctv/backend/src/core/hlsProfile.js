import { normalizeStreamProfile } from "./cctv.js";

/**
 * Profil yang benar-benar dipakai saat sebuah sesi HLS dimulai.
 *
 * `preferProfile` adalah PERMINTAAN HALUS, bukan perintah.
 *
 * Deteksi latar memintanya "sub" karena substream jauh lebih murah didekode,
 * dan sesi deteksi hidup terus-menerus sepanjang hari. Tetapi tidak semua
 * perangkat punya substream: kalau kanal sub tidak ada, ffmpeg tidak
 * menghasilkan satu frame pun dan deteksi untuk kamera itu mati total — bukan
 * sekadar lebih berat. Karena itu kamera yang sudah terbukti gagal di sub
 * dikembalikan ke main, dan permintaan eksplisit penonton selalu dituruti.
 */
export function profileForStart({ preferProfile, subFailed = false } = {}) {
  if (normalizeStreamProfile(preferProfile) !== "sub") return "main";
  return subFailed ? "main" : "sub";
}

/**
 * Apakah sesi yang sudah hidup perlu dimulai ulang demi profil yang diminta.
 *
 * HANYA NAIK (sub -> main). TIDAK PERNAH TURUN.
 *
 * Sesi HLS dikunci hanya oleh id kamera: satu kamera berarti satu proses
 * ffmpeg, dipakai bersama oleh penonton dan oleh deteksi latar. Kalau
 * penurunan profil juga memicu restart, kedua pemakai itu akan saling
 * membongkar sesi satu sama lain tanpa henti — penonton meminta main,
 * pemeriksa deteksi meminta sub beberapa detik kemudian, penonton meminta main
 * lagi — dan gambar di layar terputus terus selama ada penonton.
 *
 * Karena hanya naik, keadaannya monoton sehingga tidak mungkin berosilasi:
 * begitu ada yang benar-benar butuh main, sesi bertahan di main sampai ia
 * berhenti sendiri. Biayanya satu kamera kadang tetap di main padahal
 * penontonnya sudah pergi, dan itu jauh lebih murah daripada aliran
 * putus-nyambung.
 */
export function needsProfileRestart(existingProfile, wantedProfile) {
  return normalizeStreamProfile(existingProfile) === "sub"
    && normalizeStreamProfile(wantedProfile) === "main";
}

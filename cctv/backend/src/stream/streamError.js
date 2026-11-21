/*
  KELUARAN FUNGSI INI BERSIFAT PUBLIK.

  Hasilnya dikirim apa adanya lewat /api/streams/status ke setiap dashboard yang
  terbuka, setiap detik. Karena itu tidak boleh memuat keluaran mentah ffmpeg:
  di dalamnya ada baris seperti `Input #0, rtsp, from 'rtsp://admin:sandi@ip'`
  yang membocorkan kata sandi kamera ke siapa pun yang bisa membuka dashboard.

  Dulu setiap cabang menyertakan `raw: text`. Tidak ada satu pun pemakai di
  seluruh kode yang membacanya — jadi yang tersisa hanyalah permukaan kebocoran,
  ditambah 12 KB keluaran ffmpeg per sesi yang dikirim ulang setiap detik.
  Untuk mendiagnosis, pakai log server dan bidang `diagnostics`.
*/
const GENERIC_ERROR = {
  code: "STREAM_UNAVAILABLE",
  message: "Stream kamera tidak dapat diproses. Periksa koneksi dan konfigurasi kamera.",
};

/*
  Baris yang MEMANG hanya peringatan, bukan kegagalan.

  ffmpeg menulis peringatan semacam ini pada aliran yang sepenuhnya sehat —
  terutama sumber snapshot, yang setiap gambarnya melewati penskala warna.
  Selama ini baris seperti itu jatuh ke galat generik, sehingga sesi yang
  jelas-jelas bekerja dilaporkan ERROR: terukur pada kamera snapshot dengan
  127 frame terdekode, 10,6 fps, dan playlist siap — tetap berlabel
  STREAM_UNAVAILABLE hanya karena peringatan penskala warna.
*/
const BENIGN_PATTERNS = [
  /deprecated pixel format used/i,
  /Last message repeated \d+ times?/i,
  /Could not find ref with POC/i,
  /co located POCs unavailable/i,
  /Increasing reorder buffer/i,
  /^\s*$/,
];

/** Apakah seluruh isi teks hanya berupa peringatan tak berbahaya. */
function onlyBenign(text) {
  const lines = text.split(String.fromCharCode(10)).map((l) => l.trim()).filter(Boolean);
  if (!lines.length) return false;
  return lines.every((line) => BENIGN_PATTERNS.some((p) => p.test(line)));
}

export function classifyStreamError(value) {
  const text = String(value || "");
  if (!text.trim()) return null;

  if (/frame MB size.+level limit|error while opening encoder|failed to open encoder|height not divisible by 2/i.test(text)) {
    return {
      code: "ENCODER_INCOMPATIBLE",
      message: "Resolusi atau codec kamera tidak kompatibel dengan profil transcode.",
    };
  }
  if (/401 unauthorized|method describe failed:\s*401|authentication failed|unauthorized/i.test(text)) {
    return {
      code: "SOURCE_AUTH_FAILED",
      message: "Autentikasi kamera ditolak. Periksa username dan password kamera.",
    };
  }
  if (/connection timed out|network timeout|timed out|etimedout/i.test(text)) {
    return {
      code: "SOURCE_TIMEOUT",
      message: "Koneksi ke kamera timeout. Periksa IP, port, jaringan, dan status kamera.",
    };
  }
  if (/connection refused|econnrefused/i.test(text)) {
    return {
      code: "SOURCE_REFUSED",
      message: "Koneksi kamera ditolak. Periksa IP, port RTSP, dan layanan kamera.",
    };
  }
  if (/no route to host|network is unreachable|ehostunreach|enetunreach/i.test(text)) {
    return {
      code: "SOURCE_UNREACHABLE",
      message: "Kamera tidak dapat dijangkau dari server. Periksa jaringan dan alamat IP.",
    };
  }
  if (/404 not found|server returned 404|method describe failed:\s*404/i.test(text)) {
    return {
      code: "SOURCE_NOT_FOUND",
      message: "Path stream kamera tidak ditemukan. Periksa RTSP path kamera.",
    };
  }
  /*
    Trek audio yang diumumkan tetapi tidak pernah mengirim paket.

    Diperiksa SEBELUM pemeriksaan codec proprietary di bawah, dan itu disengaja.
    Perangkat seperti ini biasanya juga memuntahkan "PPS id out of range" saat
    decoder mulai di tengah GOP sebelum parameter set pertama tiba — pesan yang
    lalu pulih sendiri dan tidak ada hubungannya dengan masalah sebenarnya.
    Kalau urutannya dibalik, kegagalan ini akan terbaca sebagai "codec
    proprietary" dan pengguna dikirim mengubah setelan encoding yang sebetulnya
    sudah benar.

    Tanda pastinya adalah kalimat muxer di bawah: video mengalir normal, tetapi
    muxer menahan seluruh keluaran karena menunggu trek audio yang tidak akan
    pernah datang (mis. NVR mengumumkan AAC padahal mikrofon tidak terpasang).
  */
  if (/Nothing was written into output file.*received no packets/is.test(text)) {
    return {
      code: "SILENT_AUDIO_TRACK",
      message: "Kamera mengumumkan trek audio tetapi tidak pernah mengirimkannya, sehingga video ikut tertahan. Audio dimatikan otomatis untuk kamera ini.",
    };
  }
  // H.265+/H.264+ (Smart Codec) dan sejenisnya: DVR mengumumkan H265/H264 di
  // SDP, tapi parameter set-nya tidak valid sehingga decoder gagal sejak awal.
  // Dibedakan dari "codec tidak didukung" biasa karena solusinya spesifik:
  // ubah setelan encoding di PERANGKAT, bukan di dashboard.
  if (/vps_reserved_three_2bits|VPS \d+ does not exist|SPS \d+ does not exist|PPS id out of range/i.test(text)) {
    return {
      code: "PROPRIETARY_CODEC",
      message: "Perangkat memakai codec proprietary (H.265+/H.264+ Smart Codec) yang tidak bisa diputar. Ubah encoding di menu DVR/NVR ke H.264 atau H.265 standar.",
    };
  }
  if (/invalid data found|could not find codec parameters|unsupported codec/i.test(text)) {
    return {
      code: "SOURCE_FORMAT_UNSUPPORTED",
      message: "Format video kamera tidak didukung. Coba mode transcode atau substream H.264.",
    };
  }
  /*
    Hanya teks yang SELURUH barisnya peringatan yang dianggap bukan galat.

    Syarat "seluruh baris" itulah yang menjaga keamanannya, bukan posisinya di
    sini: teks bercampur — peringatan penskala warna ditambah kegagalan
    autentikasi sungguhan — tidak akan pernah lolos, di mana pun pemeriksaan ini
    diletakkan. Diuji dengan memindahkannya ke paling awal: hasilnya tidak
    berubah. Posisinya di akhir sekadar agar pola galat yang dikenal terbaca
    lebih dulu saat membaca fungsi ini.
  */
  if (onlyBenign(text)) return null;

  return { ...GENERIC_ERROR };
}

/**
 * Galat yang layak ditampilkan untuk sebuah sesi, dengan melihat keadaannya.
 *
 * KENAPA KEADAAN IKUT MENENTUKAN
 * `rawError` menumpuk seluruh keluaran ffmpeg dan TIDAK pernah dibersihkan saat
 * aliran pulih. Satu peringatan sesaat saat mulai karena itu menempel selamanya:
 * terukur pada sesi yang sedang menyajikan 388 frame pada 4,2 fps, playlist
 * siap, frame terakhir 241 ms lalu — tetap berlabel STREAM_UNAVAILABLE.
 *
 * Mendaftar setiap peringatan ffmpeg yang mungkin muncul adalah pekerjaan tanpa
 * ujung. Bukti yang jauh lebih kuat sudah tersedia: aliran yang SEDANG
 * menghasilkan frame tidak sedang gagal, apa pun yang pernah ditulisnya ke
 * stderr beberapa menit lalu.
 *
 * @param {string} rawError keluaran stderr yang terkumpul
 * @param {{ state?: string, lastDecodedFrameAgeMs?: number|null }} keadaan
 */
export function publicStreamError(rawError, keadaan = {}) {
  const segar = typeof keadaan.lastDecodedFrameAgeMs === "number"
    && keadaan.lastDecodedFrameAgeMs <= LIVE_FRAME_MAX_AGE_MS;

  if (keadaan.state === "LIVE" && segar) return null;

  return classifyStreamError(rawError);
}

/**
 * Batas usia frame agar sebuah aliran dianggap masih menghasilkan gambar.
 *
 * Longgar terhadap tersendat sesaat, tetapi tetap cukup cepat untuk jujur: bila
 * frame terakhir sudah lebih tua dari ini, galat yang tercatat memang layak
 * ditampilkan lagi.
 */
export const LIVE_FRAME_MAX_AGE_MS = 10000;

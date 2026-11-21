/**
 * Aturan: kamera mana yang alirannya perlu dijaga tetap hidup di latar belakang.
 *
 * Modul ini sengaja MURNI dan tanpa impor. Aturannya dulu tertanam di dalam
 * `motionDetectionService.js`, yang menarik `streamManager.js` — sehingga
 * mengujinya berarti menyalakan seluruh mesin aliran, dan prosesnya tidak
 * pernah selesai. Dipisahkan, aturannya bisa diuji sendiri dalam milidetik.
 *
 * APA YANG DULU SALAH
 * Syaratnya hanya `enableRecording || enableNotifications`, dan sama sekali
 * tidak melihat `enableSmartDetection` — padahal itulah sakelar yang tertulis
 * "Smart Detection" pada formulir kamera. Akibatnya menyalakan deteksi tidak
 * membuat apa pun berjalan: aliran baru terbuka saat ada orang membuka kamera
 * itu di layar, lalu berhenti lagi begitu ia berpindah halaman. Deteksi hanya
 * hidup selama ditonton — kebalikan dari gunanya. Tidak ada galat, tidak ada
 * log; hanya angka yang selamanya nol.
 */

/** Mode yang benar-benar memerlukan gambar untuk diperiksa. */
const MODE_BUTUH_GAMBAR = ["human", "vehicle", "object", "pet", "face"];

export function needsBackgroundStream(camera) {
  if (!camera?.enabled) return false;

  /*
    Aturannya disamakan persis dengan formulir kamera: bila
    `enableSmartDetection` pernah diatur, itu yang menentukan; bila belum
    pernah, perekaman atau pemberitahuan yang menyala dianggap menyalakannya.
    Kalau kedua sisi memakai aturan berbeda, apa yang terlihat di layar dan apa
    yang berjalan di server akan berbeda tanpa ada yang menyadarinya.
  */
  const smartOn = camera.enableSmartDetection
    ?? Boolean(camera.enableRecording || camera.enableNotifications);
  if (!smartOn) return false;

  // Perekaman butuh aliran hidup untuk dirinya sendiri, apa pun mode deteksinya.
  if (camera.enableRecording) return true;

  /*
    Harus ada yang BISA dideteksi. Menjaga belasan aliran tetap hidup untuk
    kamera yang hanya memakai deteksi gerak piksel berarti membayar penuh biaya
    dekode tanpa satu pun hasil yang memerlukannya.
  */
  const modes = Array.isArray(camera.detectionModes) ? camera.detectionModes : [];
  return modes.some((mode) => MODE_BUTUH_GAMBAR.includes(mode));
}

/**
 * Rencana aliran latar: mana yang harus dijaga hidup, mana yang harus dilepas.
 *
 * KENAPA "DILEPAS" SAMA PENTINGNYA DENGAN "DIJAGA"
 * Penanda `keepAlive` pada sebuah sesi membuat peredam idle terus menyegarkan
 * waktu permintaan terakhirnya, sehingga sesi itu tidak pernah berhenti.
 * Sebelumnya penanda itu hanya pernah DIPASANG, tidak pernah dilepas — jadi
 * kamera yang deteksinya kemudian dimatikan tetap menjalankan ffmpeg selamanya.
 *
 * Terukur: enam kamera yang deteksinya sudah dimatikan masih menjalankan
 * ffmpeg selama sepuluh menit tanpa penonton, masing-masing ~100% satu inti,
 * dan beban sistem mencapai 30 pada mesin delapan inti yang dipakai bersama.
 *
 * Mengembalikan dua daftar id, bukan melakukan apa pun sendiri, supaya
 * keputusannya bisa diuji tanpa menyalakan mesin aliran apa pun.
 */
export function planBackgroundStreams(cameras, opsi = {}) {
  const jaga = [];
  const lepas = [];
  for (const camera of Array.isArray(cameras) ? cameras : []) {
    if (!camera?.id) continue;
    /* Mode panaskan-semua (PREWARM_ALL_CAMERAS): setiap kamera aktif dijaga
       hidup agar membuka dashboard tidak menunggu aliran dimulai dari nol. */
    const perlu = needsBackgroundStream(camera)
      || (opsi.semua && Boolean(camera.enabled) && camera.sourceType !== "SNAPSHOT");
    if (perlu) jaga.push(camera.id);
    else lepas.push(camera.id);
  }
  return { jaga, lepas };
}

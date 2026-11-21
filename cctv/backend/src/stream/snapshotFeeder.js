import { fetchSnapshot, readChannelEncoding } from "../modules/devices/hikvisionIsapi.js";
import { penjagaAutentikasi, kunciPerangkat, galatAutentikasi } from "../core/authBackoff.js";
import {
  MAKS_TERBANG_KANAL, gerbangPerangkat, buatPerkiraanTunda, waktuLepas, ringkasJeda,
} from "../core/snapshotPacing.js";

/**
 * Sumber video dari polling snapshot ISAPI.
 *
 * KENAPA INI ADA
 * Sebagian DVR/XVR Hikvision mengeluarkan RTSP live yang bitstream H.264-nya
 * tidak bisa didekode: framing NAL-nya benar (SPS/PPS/IDR muncul teratur),
 * tetapi isi parameter set in-band tidak valid — profile_idc terbaca 171,
 * sementara `sprop-parameter-sets` di SDP perangkat yang sama menyebut
 * profile_idc 100. Akibatnya ffmpeg hanya mendapat belasan frame per 10 detik
 * dengan `decode_slice_header error` dan `illegal POC type`, dan browser tidak
 * pernah menerima gambar. Ini terjadi pada main-stream maupun sub-stream, pada
 * H.264 maupun H.265 — jadi bukan soal codec, resolusi, atau transport.
 *
 * Yang masih utuh pada perangkat yang sama: RTSP playback (terdekode bersih)
 * dan endpoint snapshot ISAPI `/picture`, yang mengeluarkan JPEG live dengan
 * timestamp OSD terkini. Keduanya tidak melewati encoder streaming yang rusak.
 *
 * Modul ini memakai yang kedua: JPEG ditarik berulang lalu dialirkan ke stdin
 * ffmpeg sebagai `image2pipe`, dan dari sana masuk ke pipeline HLS yang sama
 * seperti sumber lain. Frame yang tampil adalah frame asli dari DVR — bukan
 * placeholder, bukan gambar statis.
 *
 * BATASNYA, supaya jelas: laju maksimum diukur ~7 fps pada perangkat ini
 * (~15 KB/frame, ~104 KB/s), dan endpoint snapshot tidak membawa audio. Jadi
 * jalur ini hanya dipakai bila diminta secara eksplisit lewat sourceType, tidak
 * pernah menggantikan RTSP yang sehat.
 */

const MIN_FPS = 1;
/* Laju tarik terendah yang boleh diminta lewat aturLaju; lihat core/snapshotRate.js. */
export const LAJU_TARIK_MIN = 0.5;
const MAX_FPS = 10;
/* Batas menunggu resolusi perangkat sebelum frame pertama; lihat ukuranSiap. */
export const TUNGGU_UKURAN_MS = 4000;

export function normalizeSnapshotFps(value) {
  const n = Number(value);
  if (!Number.isFinite(n) || n <= 0) return 5;
  return Math.min(MAX_FPS, Math.max(MIN_FPS, Math.round(n)));
}

/**
 * Resolusi snapshot yang diminta.
 *
 * "auto" (bawaan) = ikuti resolusi main-stream perangkat, dibaca sekali lewat
 * ISAPI saat stream dimulai. Ini penting: tanpa parameter apa pun perangkat
 * mengirim ukuran snapshot bawaannya yang jauh lebih kecil dari yang sebenarnya
 * ia rekam — pada DVR-216G-K1, 704x576 padahal main-stream-nya 960x1080.
 *
 * "device" = biarkan perangkat memilih (perilaku lama, paling hemat bandwidth).
 * "LxT" = paksa ukuran tertentu, mis. "704x576".
 */
export function parseSnapshotResolution(value) {
  const v = String(value ?? "auto").trim().toLowerCase();
  if (v === "" || v === "auto") return { mode: "auto" };
  if (v === "device" || v === "default") return { mode: "device" };
  const m = /^(\d{2,5})\s*[x*]\s*(\d{2,5})$/.exec(v);
  if (m) return { mode: "fixed", width: Number(m[1]), height: Number(m[2]) };
  // Nilai tak dikenal tidak boleh mematikan stream; jatuh ke perilaku aman.
  return { mode: "auto" };
}

/**
 * Kanal snapshot: `channel` bila kamera adalah kanal recorder. Kamera snapshot
 * yang ditambahkan lewat form tidak punya `channel` (form tidak memintanya),
 * tetapi kanalnya tertulis di path ISAPI .../channels/{kanal}0{stream}/picture;
 * dulu path itu diabaikan dan setiap kamera manual menarik kanal 1.
 */
export function resolveSnapshotChannel(camera) {
  const n = Number(camera?.channel);
  if (Number.isFinite(n) && n > 0) return n;
  const dariPath = /\/channels\/(\d+)0\d\/picture/i.exec(String(camera?.sourcePath || ""));
  return dariPath && Number(dariPath[1]) > 0 ? Number(dariPath[1]) : 1;
}

/**
 * Mulai memompa snapshot ke `writable` (stdin ffmpeg).
 *
 * Mengembalikan handle dengan `stop()` dan `stats()`. Pemanggil wajib
 * memanggil `stop()` saat sesi berakhir, jika tidak polling akan terus
 * membebani perangkat setelah ffmpeg mati.
 */
export function startSnapshotFeeder({ camera, writable, onError = () => {}, onFirstFrame = () => {}, log = () => {} }) {
  const fps = normalizeSnapshotFps(camera.snapshotFps);
  const intervalMs = Math.round(1000 / fps);
  const channel = resolveSnapshotChannel(camera);
  const device = {
    ip: camera.ip,
    httpPort: camera.httpPort || 80,
    username: camera.username,
    password: camera.password,
  };

  /* Jeda penolakan sandi dibagi semua kanal perangkat ini; lihat core/authBackoff.js. */
  const kunci = kunciPerangkat(device);
  const wanted = parseSnapshotResolution(camera.snapshotResolution);
  /* Mulai tanpa paksaan ukuran supaya gambar langsung muncul; begitu resolusi
     perangkat terbaca, tarikan berikutnya otomatis memakai ukuran penuh. */
  let target = wanted.mode === "fixed" ? { width: wanted.width, height: wanted.height } : null;

  const stats = {
    source: "snapshot",
    fpsTarget: fps,
    channel,
    resolutionMode: wanted.mode,
    requestedWidth: target?.width || null,
    requestedHeight: target?.height || null,
    framesFetched: 0,
    framesWritten: 0,
    framesDropped: 0,
    /* Tiba setelah frame yang lebih baru sudah dilepas — dibuang agar gambar tidak mundur. */
    framesStale: 0,
    bytes: 0,
    errors: 0,
    consecutiveErrors: 0,
    lastError: "",
    lastErrorAt: null,
    firstFrameAt: null,
    lastFrameAt: null,
  };

  let stopped = false;
  let timer = null;
  /* Lihat core/snapshotPacing.js: beberapa tarikan terbang, antre per perangkat,
     dan frame dilepas berjarak rata lewat penyangga getar. */
  const jalurBebas = Array.from({ length: MAKS_TERBANG_KANAL }, (_, i) => i);
  let nomorBerikut = 0;
  let terakhirDilepas = -1;
  let lepasTerakhirAt = null;
  const tundaPenyangga = buatPerkiraanTunda();
  const jedaLepas = [];
  const timerLepas = new Set();
  /* Backpressure: saat stdin ffmpeg penuh, frame dibuang, tidak diantre.
     Video live — frame basi tidak ada gunanya dan antrean hanya menambah lag. */
  let draining = false;

  const onDrain = () => { draining = false; };
  writable.on("drain", onDrain);

  const handleWriteError = (err) => {
    // Callback write() dipanggil dengan null saat penulisan berhasil.
    if (!err) return;
    // EPIPE normal saat ffmpeg berhenti lebih dulu; bukan kegagalan perangkat.
    if (stopped || err.code === "EPIPE" || err.code === "ERR_STREAM_DESTROYED") return;
    stats.errors += 1;
    stats.lastError = `stdin: ${err.message}`;
    stats.lastErrorAt = new Date().toISOString();
  };
  writable.on("error", handleWriteError);

  function lepaskan(no, jpeg) {
    if (stopped || no <= terakhirDilepas || writable.destroyed || writable.writableEnded) {
      if (!stopped && no <= terakhirDilepas) stats.framesStale += 1;
      return;
    }
    if (draining) { stats.framesDropped += 1; return; }
    terakhirDilepas = no;
    const now = Date.now();
    if (lepasTerakhirAt !== null) {
      jedaLepas.push(now - lepasTerakhirAt);
      if (jedaLepas.length > 50) jedaLepas.shift();
    }
    lepasTerakhirAt = now;
    if (!stats.firstFrameAt) {
      stats.firstFrameAt = now;
      onFirstFrame();
    }
    stats.lastFrameAt = now;
    const ok = writable.write(jpeg, handleWriteError);
    stats.framesWritten += 1;
    if (!ok) draining = true;
  }

  async function tick() {
    if (stopped || !jalurBebas.length) return;
    if (draining || writable.destroyed || writable.writableEnded) {
      if (draining) stats.framesDropped += 1;
      return;
    }
    if (!penjagaAutentikasi.bolehCoba(kunci)) return;
    const jalur = jalurBebas.shift();
    const no = nomorBerikut++;
    const mulai = Date.now();
    const lepasGerbang = await gerbangPerangkat.ambil(kunci);
    try {
      if (stopped) return;
      const jpeg = await fetchSnapshot(device, channel, {
        timeoutMs: Math.max(4000, intervalMs * 6),
        width: target?.width || 0,
        height: target?.height || 0,
        jalur,
      });
      if (stopped || writable.destroyed || writable.writableEnded) return;
      const now = Date.now();
      stats.framesFetched += 1;
      stats.bytes += jpeg.length;
      stats.consecutiveErrors = 0;
      penjagaAutentikasi.berhasil(kunci);
      tundaPenyangga.catat(now - mulai);
      const kapan = waktuLepas({ no, mulai, tunda: tundaPenyangga.tunda(), sekarang: now, terakhirDilepas });
      if (kapan === null) {
        stats.framesStale += 1;
      } else if (kapan <= now) {
        lepaskan(no, jpeg);
      } else {
        const t = setTimeout(() => { timerLepas.delete(t); lepaskan(no, jpeg); }, kapan - now);
        timerLepas.add(t);
      }
    } catch (err) {
      if (stopped) return;
      stats.errors += 1;
      stats.consecutiveErrors += 1;
      stats.lastError = err.message;
      stats.lastErrorAt = new Date().toISOString();
      /* Perangkat menjawab selain 401/403 (kanal kosong, isi bukan JPEG):
         kredensialnya diterima, jadi kanal lain boleh ikut menarik. */
      if (err.status === 502 && !galatAutentikasi(err)) penjagaAutentikasi.berhasil(kunci);
      if (galatAutentikasi(err)) {
        /*
          Hanya kanal yang PERTAMA ditolak yang memasang jeda; kanal lain yang
          permintaannya sudah terlanjur berjalan tidak boleh melipatgandakannya.
        */
        if (!penjagaAutentikasi.dalamJeda(kunci)) {
          const lama = penjagaAutentikasi.ditolak(kunci, { kunciDetik: err.kunciDetik ?? null });
          log(err.kunciDetik != null
            ? `perangkat sedang MENGUNCI IP ini (sisa ${err.kunciDetik} detik); semua kanal perangkat ini berhenti mencoba selama ${Math.round(lama / 1000)} detik`
            : `perangkat menolak kredensial; semua kanal perangkat ini berhenti mencoba selama ${Math.round(lama / 1000)} detik agar akun tidak terkunci`);
          onError(err);
        }
        return;
      }
      /* Laporkan hanya saat gagal berturut-turut: satu snapshot yang timeout
         itu wajar pada DVR yang sibuk dan tidak berarti sumbernya mati. */
      if (stats.consecutiveErrors === 5) {
        log(`snapshot gagal 5x berturut-turut: ${err.message}`);
        onError(err);
      }
    } finally {
      lepasGerbang();
      jalurBebas.push(jalur);
    }
  }

  /*
    ffmpeg membaca input tanpa probing panjang (lihat buildSnapshotInputArgs),
    jadi ukuran keluaran terkunci pada frame PERTAMA. Dalam mode "auto" frame
    pertama karena itu ditunggu sampai resolusi perangkat terbaca — kalau
    tidak, kanal 1920x1080 tampil selamanya pada ukuran bawaan 704x576.
    Penantiannya dibatasi agar perangkat yang lambat menjawab tidak menahan
    gambar.
  */
  let ukuranSiap = Promise.resolve();
  if (wanted.mode === "auto") {
    ukuranSiap = (async () => {
      try {
        /*
          Perangkat yang belum terbukti hanya memberi satu percobaan uji
          (core/authBackoff.js); kanal lain menunggu hasilnya, bukan melewatkan
          bacaan resolusi — kalau dilewatkan, kanal itu terkunci pada ukuran
          bawaan snapshot selamanya. Penantian ini tetap dibatasi.
        */
        const batas = Date.now() + TUNGGU_UKURAN_MS;
        while (!penjagaAutentikasi.bolehCoba(kunci)) {
          if (stopped || penjagaAutentikasi.dalamJeda(kunci) || Date.now() >= batas) return;
          // eslint-disable-next-line no-await-in-loop
          await new Promise((r) => setTimeout(r, 100));
        }
        const enc = await readChannelEncoding(device, channel);
        penjagaAutentikasi.berhasil(kunci);
        if (stopped || !enc.width || !enc.height) return;
        target = { width: enc.width, height: enc.height };
        stats.requestedWidth = enc.width;
        stats.requestedHeight = enc.height;
        log(`resolusi mengikuti perangkat: ${enc.width}x${enc.height}`);
      } catch (err) {
        if (galatAutentikasi(err) && !penjagaAutentikasi.dalamJeda(kunci)) {
          penjagaAutentikasi.ditolak(kunci, { kunciDetik: err.kunciDetik ?? null });
        }
        // Bukan kegagalan fatal: stream tetap jalan pada ukuran bawaan perangkat.
        log(`gagal membaca resolusi perangkat, memakai ukuran bawaan: ${err.message}`);
      }
    })();
  }

  /* Laju bisa diubah selama berjalan; lihat core/snapshotRate.js. */
  let lajuSekarang = fps;
  let berjalan = false;
  const jadwalkan = () => {
    if (!berjalan || stopped) return;
    if (timer) clearInterval(timer);
    timer = setInterval(() => { void tick(); }, Math.round(1000 / lajuSekarang));
  };
  void Promise.race([ukuranSiap, new Promise((r) => setTimeout(r, TUNGGU_UKURAN_MS))]).then(() => {
    if (stopped) return;
    berjalan = true;
    jadwalkan();
    void tick();
  });

  /* Alasan yang sama untuk SEMUA kanal yang sedang dijeda, bukan hanya kanal yang kebetulan menguji. */
  const alasanJeda = () => {
    if (!penjagaAutentikasi.dalamJeda(kunci)) return null;
    const menit = Math.ceil(penjagaAutentikasi.sisaMs(kunci) / 60_000);
    return penjagaAutentikasi.terkunci(kunci)
      ? `Perangkat mengunci IP server setelah login gagal; dicoba lagi dalam ±${menit} menit`
      : `Perangkat menolak kredensial; dicoba lagi dalam ±${menit} menit`;
  };

  return {
    stats: () => ({
      ...stats,
      lastError: alasanJeda() || stats.lastError,
      fpsTarget: lajuSekarang,
      bufferDelayMs: tundaPenyangga.tunda(),
      frameInterval: ringkasJeda(jedaLepas),
    }),
    aturLaju(lajuBaru) {
      /* Laju tarik boleh di bawah 1 fps (kanal NO VIDEO); setelan kamera tidak. */
      const f = Number(lajuBaru) >= LAJU_TARIK_MIN && Number(lajuBaru) < MIN_FPS ? Number(lajuBaru) : normalizeSnapshotFps(lajuBaru);
      if (stopped || f === lajuSekarang) return;
      lajuSekarang = f;
      jadwalkan();
    },
    stop() {
      if (stopped) return;
      stopped = true;
      if (timer) clearInterval(timer);
      timer = null;
      for (const t of timerLepas) clearTimeout(t);
      timerLepas.clear();
      writable.off("drain", onDrain);
      writable.off("error", handleWriteError);
      if (!writable.destroyed && !writable.writableEnded) {
        try { writable.end(); } catch { /* ffmpeg sudah tutup */ }
      }
    },
  };
}

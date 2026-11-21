import path from "node:path";
import { buildSourceUrl, isSnapshotSource, normalizeStreamProfile } from "../core/cctv.js";
import { adaPotongan, cropFilter } from "../core/cropEdges.js";
import { normalizeSnapshotFps } from "./snapshotFeeder.js";

export function normalizeRtspTransport(value, options = {}) {
  const normalized = String(value || options.rtspTransport || "tcp").toLowerCase();
  return ["tcp", "udp", "auto"].includes(normalized) ? normalized : "tcp";
}

export function normalizeHlsMode(value, options = {}) {
  const normalized = String(value || options.streamProfile || "copy").toLowerCase();
  return normalized === "transcode" ? "transcode" : "copy";
}

/**
 * Samakan penamaan codec dari berbagai sumber ke satu bentuk baku.
 * ffprobe melaporkan "hevc", ONVIF melaporkan "H265", sebagian firmware
 * menulis "H.265" — ketiganya hal yang sama.
 */
export function normalizeVideoCodec(value) {
  const v = String(value || "").toLowerCase().replace(/[.\s_-]/g, "").trim();
  if (!v) return "";
  if (["hevc", "h265", "x265", "hev1", "hvc1"].includes(v)) return "hevc";
  if (["h264", "avc", "avc1", "x264"].includes(v)) return "h264";
  return v;
}

/**
 * Codec yang TIDAK bisa diputar browser lewat HLS segmen MPEG-TS.
 *
 * H.265/HEVC adalah kasus utamanya: Chrome, Firefox, dan Edge sama sekali
 * tidak mendukungnya di HLS, sementara Safari hanya mendukung lewat fMP4 —
 * bukan mpegts yang dipakai pipeline ini. Jadi `-vcodec copy` pada sumber
 * H.265 menghasilkan playlist yang termuat tapi gambarnya tidak pernah
 * tampil, tanpa pesan galat yang jelas. Satu-satunya jalan agar tetap bisa
 * dilihat di browser adalah transcode ke H.264.
 */
const BROWSER_INCOMPATIBLE_CODECS = new Set(["hevc", "mpeg4", "vp9", "av1"]);

/** Perlukah kamera ini dipaksa transcode karena codec sumbernya? */
export function requiresTranscode(camera) {
  // Sumber snapshot masuk sebagai MJPEG; browser tidak memutarnya lewat HLS,
  // jadi encode ke H.264 wajib, bukan pilihan.
  if (isSnapshotSource(camera)) return true;
  // Memotong tepi berarti mendekode dan mengenkode ulang; copy tidak bisa.
  if (adaPotongan(camera)) return true;
  return BROWSER_INCOMPATIBLE_CODECS.has(normalizeVideoCodec(camera?.videoCodec));
}

/**
 * Mode stream efektif. Pilihan pengguna dihormati, KECUALI saat codec sumber
 * mustahil diputar browser — di situ transcode dipaksa, karena alternatifnya
 * adalah layar kosong.
 */
export function resolveHlsMode(camera, options = {}) {
  if (requiresTranscode(camera)) return "transcode";
  return normalizeHlsMode(camera?.hlsMode, options);
}

export function normalizeRtspTimeoutOption(value, options = {}) {
  const normalized = String(value || options.rtspTimeoutOption || "none").toLowerCase();
  return ["none", "rw_timeout", "stimeout", "timeout"].includes(normalized)
    ? normalized
    : "none";
}

/**
 * Argumen input untuk sourceType "SNAPSHOT": ffmpeg membaca rentetan JPEG dari
 * stdin yang diisi snapshotFeeder.
 *
 * Timestamp diambil dari jam dinding, bukan dari laju tetap, karena laju tarik
 * snapshot tidak pernah persis konstan — memaksa CFR di input akan membuat
 * keluaran perlahan tertinggal dari waktu nyata. Filter fps di keluaran yang
 * menormalkannya kembali.
 */
export function buildSnapshotInputArgs(camera) {
  return [
    "-f", "image2pipe",
    "-vcodec", "mjpeg",
    "-use_wallclock_as_timestamps", "1",
    /* Isinya sudah pasti MJPEG; probing bawaan menunggu ~28 frame sebelum
       keluaran pertama — 28 detik pada 1 fps, melewati watchdog 26 detik
       sehingga kanal yang ditarik pelan tidak pernah tampil. Terukur:
       28,8 dtk -> 3,1 dtk. */
    "-probesize", "32",
    "-analyzeduration", "0",
    "-framerate", String(normalizeSnapshotFps(camera?.snapshotFps)),
  ];
}

export function buildRtspInputArgs(camera, options = {}, { jamDinding = true } = {}) {
  if (camera.sourceType !== "RTSP" && camera.sourceType !== "RTSP+ONVIF") return [];
  const transport = normalizeRtspTransport(camera.rtspTransport, options);
  const args = [];
  if (transport !== "auto") args.push("-rtsp_transport", transport);
  if (jamDinding) args.push("-use_wallclock_as_timestamps", "1");
  /*
    Lama analisis sebelum ffmpeg mulai mengeluarkan frame.

    Nilai besar dipakai HANYA saat isi stream belum diketahui. Sebagian DVR
    mengirim I-frame berjarak jauh dan tidak mengulang parameter set sesering
    kamera IP; dengan analisis bawaan ffmpeg bisa mulai di tengah GOP dan yang
    tampil hanya residu P-frame — gambar abu-abu berbayang, seolah stream rusak
    padahal datanya utuh.

    Tetapi nilai itu TIDAK gratis: "-analyzeduration" dihitung dalam mikrodetik,
    jadi 20M berarti ffmpeg boleh menganalisis sampai 20 detik sebelum frame
    pertama keluar. Diukur pada NVR DS-7616NI-Q1: 26,4 detik hingga frame
    pertama dengan 20M, dibanding 4,7 detik dengan 3M — selisih yang langsung
    terasa sebagai "lama sekali sebelum gambar muncul" setiap kali kamera
    dibuka.

    Begitu probe berhasil membaca codec sumbernya, ffmpeg tidak perlu lagi
    menebak-nebak, jadi analisis singkat sudah cukup. Kamera yang belum pernah
    diprobe tetap memakai nilai hati-hati.
  */
  if (normalizeVideoCodec(camera.videoCodec)) {
    args.push("-analyzeduration", "3M", "-probesize", "8M");
  } else {
    args.push("-analyzeduration", "20M", "-probesize", "50M");
  }
  const timeoutOption = normalizeRtspTimeoutOption(camera.rtspTimeoutOption, options);
  const timeoutUs = Number(camera.streamReadTimeoutUs || options.streamReadTimeoutUs || 0);
  if (timeoutOption !== "none" && timeoutUs > 0) {
    args.push(`-${timeoutOption}`, String(timeoutUs));
  }
  return args;
}

function isAudioEnabled(camera, audioFallback, audioAbsent = false) {
  /* Terbukti tidak ada trek audio di sumber — lihat core/audioEvidence.js. */
  if (audioAbsent) return false;
  // Endpoint /picture hanya mengeluarkan gambar; tidak ada trek audio sama sekali.
  if (isSnapshotSource(camera)) return false;
  /*
    Trek audio yang diumumkan tetapi terbukti tidak pernah mengirim paket.
    Memetakannya akan membuat muxer HLS menunggu selamanya dan menahan video
    ikut tertahan — layar kosong total. Lihat ffprobeAudioPackets.
  */
  if (camera.hasAudioPackets === false) return false;
  if (camera.audioMode === "Disable") return false;
  if (camera.audioMode === "Auto" && audioFallback) return false;
  return true;
}

// Audio args untuk record output (tanpa filter_complex — pakai direct map)
function audioArgsRecord(camera, audioFallback, audioAbsent = false) {
  if (!isAudioEnabled(camera, audioFallback, audioAbsent)) return ["-an"];
  return ["-map", "[arecout]", "-c:a", "aac", "-ar", "44100", "-b:a", "128k", "-ac", "2"];
}

export function buildHlsArgs({ camera, output, dir, recordDir, options = {}, audioFallback = false, audioAbsent = false, profile = "main" }) {
  const wantSub = normalizeStreamProfile(profile) === "sub";
  /*
    Opsi profil hanya diteruskan ketika substream yang diminta.

    `buildSourceUrl` menempuh cabang `pathForProfile` begitu `opts.profile`
    terisi. Untuk "main" cabang itu menghasilkan path yang sama, tetapi
    membiarkannya tidak terpanggil membuat jalur main di sini benar-benar
    identik dengan sebelum profil ada — tidak ada kamera yang berubah
    perilakunya hanya karena parameter baru ini ditambahkan.
  */
  const source = buildSourceUrl(camera, wantSub ? { profile: "sub" } : {});
  const snapshotSource = isSnapshotSource(camera);
  const lowLatency = output === "HLS Low Latency";
  const hlsTime = "1";
  
  /* Codec yang relevan adalah codec ALIRAN YANG DISAJIKAN: sesi profil sub
     menyajikan substream, jadi codec sub (videoCodecSub) yang menentukan -
     kamera dengan main HEVC tetapi sub H.264 tidak perlu transcode untuk
     sesi sub. Tanpa videoCodecSub, perilaku lama (videoCodec utama). */
  const kameraMode = wantSub && camera.subVideoCodec
    ? { ...camera, videoCodec: camera.subVideoCodec }
    : camera;
  const streamMode = resolveHlsMode(kameraMode, options);
  const streamResolution = camera.streamQuality === "Auto" ? null : (camera.streamQuality || null);

  // Rekaman ikut dipaksa H.264 saat sumbernya HEVC. Menyimpan H.265 memang
  // lebih hemat ruang, tetapi playback rekaman memakai pipeline HLS yang sama,
  // jadi rekaman H.265 akan ikut tidak bisa diputar di browser.
  const recordMode = requiresTranscode(kameraMode) ? "transcode" : (camera.recordMode || streamMode);
  const recordResolution = camera.recordResolution === "Auto" ? null : (camera.recordResolution || null);

  /*
    Profil yang diminta ikut menentukan, bukan hanya path yang tersimpan.
    Saat sesi dimulai dengan profil "sub", URL sumbernya sudah ditukar ke path
    substream di atas — menebaknya lagi dari `camera.sourcePath` akan salah,
    karena yang tersimpan di kamera tetap path utama.
  */
  const isSubStream = wantSub
    || Boolean(camera.sourcePath && (camera.sourcePath.includes("102") || camera.sourcePath.includes("sub")));
  /*
    Keluaran tidak dinaikkan melebihi laju sumber. Untuk sumber snapshot laju
    masuknya memang rendah (5 fps bawaan), dan memaksa 20 fps hanya membuat
    encoder menggandakan frame yang sama — menambah beban CPU tanpa menambah
    satu pun gambar baru.
  */
  /*
    Laju frame TIDAK lagi ditentukan oleh pilihan resolusi.

    Dulu barisnya: `streamResolution ? (lowLatency ? "15" : "12") : "20"` —
    artinya begitu pengguna memilih kualitas stream (mis. 720p), laju frame
    ikut jatuh dari 20 ke 12 tanpa ada yang memintanya. Kedua hal itu tidak
    berhubungan: menurunkan resolusi justru MEMBUAT ruang untuk laju yang
    lebih tinggi, bukan sebaliknya. Ini salah satu sumber keluhan "fps lemot"
    yang paling tidak kelihatan, karena hanya menimpa kamera yang resolusinya
    disetel manual.

    Mode latensi rendah tetap lebih tinggi: segmennya 1 detik, jadi laju yang
    lebih padat membuat gerakan terlihat lebih mulus tanpa menambah penundaan.

    Untuk sumber snapshot laju masuknya memang rendah dan ditentukan perangkat;
    memaksanya naik hanya membuat encoder menggandakan frame yang sama.
  */
  const fps = snapshotSource
    ? String(normalizeSnapshotFps(camera.snapshotFps))
    : lowLatency ? "25" : "20";
  const gop = String(Number(fps) * Number(hlsTime));

  /*
    Untuk RTSP yang videonya dienkode ulang seluruhnya, laju di atas adalah
    PLAFON (-fpsmax), bukan laju yang dipaksakan (filter fps=), dan waktunya
    diambil dari kamera, bukan dari jam dinding saat paket tiba.

    Diukur pada substream KANTOR GRAND (15 fps): dulu "fps=20" menggandakan
    satu dari tiga frame — 20 fps keluar, jeda tidak rata, gerakan tersendat.
    Jam dinding tanpa fps= pun bergetar (jeda p95 133 ms, seharusnya 67).
    Waktu kamera + plafon: 15 fps dengan jeda 67 ms rata. Aliran utama 25 fps
    (GKM, NOC, KANTOR main) tetap dipangkas rata ke 20 — CPU sama dengan dulu.

    Salinan (copy) tetap memakai jam dinding: belum diukur, jangan diubah.
  */
  const lajuKamera = !snapshotSource
    && streamMode === "transcode"
    && (!recordDir || recordMode === "transcode");
  
  const detectFps = (camera.detectFps !== undefined && camera.detectFps > 0) ? camera.detectFps : (options.mjpegFps || 8);
  const resMap = { "1080p": 1920, "720p": 1280, "480p": 854, "360p": 640, "144p": 256 };
  const detectWidth = (camera.detectResolution && camera.detectResolution !== "Auto" && resMap[camera.detectResolution]) ? resMap[camera.detectResolution] : (options.mjpegWidth || 640);
  const detectFilter = `fps=${detectFps},scale=${detectWidth}:-2`;

  /*
    program_date_time juga untuk mode copy, bukan hanya transcode.

    Tag ini menulis waktu dinding setiap segmen ke playlist. Tanpanya pemutar
    hanya tahu urutan segmen, bukan seberapa jauh ia tertinggal dari waktu
    nyata — dan diagnosis latensi jadi tidak mungkin diukur, hanya bisa ditebak.
    Biayanya satu baris teks per segmen.
  */
  /*
    delete_segments selalu, juga saat merekam: rekaman ditulis ke keluaran
    terpisah (storage/record_hls), bukan ke folder live. Dulu syaratnya
    `!enableRecording`, sisa desain lama; segmen live 1 dtk menumpuk di tmpfs
    /tmp/cctv_hls (terukur 6 Nov: ~190 MB/menit untuk 41 kamera, 1585 berkas
    per kamera) sampai pembersih 30 menit lewat, dan stat ke puluhan ribu
    berkas itu membuat fase pulihkan-sesi Self-Heal melewati batas waktunya.
  */
  const streamFlags = ["omit_endlist", "independent_segments", "temp_file", "program_date_time", "delete_segments"];

  const recordFlags = ["omit_endlist", "independent_segments", "temp_file"];
  if (recordMode === "transcode") recordFlags.push("program_date_time");

  /*
    setdar dipasang di ujung rantai filter, setelah fps dan scale.
    ffmpeg menghitung sendiri sample aspect ratio yang diperlukan dari dimensi
    yang ada, jadi rumus ini benar untuk resolusi apa pun — bukan hanya
    960x1080. Kalau dipasang sebelum scale, hasilnya akan dihitung ulang dan
    rasionya kembali salah.
  */
  const darFilter = camera.displayAspect === "16:9" ? ",setdar=16/9"
    : camera.displayAspect === "4:3" ? ",setdar=4/3"
      : "";

  const buildTranscodeArgs = (resolution, isLowLatency) => {
    /*
      Tidak pernah MEMPERBESAR. Kualitas stream adalah batas atas, bukan
      ukuran yang dipaksakan: tiga kanal KANTOR GRAND disetel 720p tetapi
      deteksi latarnya berjalan di substream, dan `scale=-2:720` membesarkan
      gambar kecil itu ke 720p — 30-37% CPU per kanal untuk piksel hasil
      tebakan yang tidak menambah detail apa pun. Sumber yang lebih besar
      tetap diperkecil persis seperti sebelumnya.
    */
    const scaleFilter = resolution ? `,scale=-2:'min(${resolution.replace("p", "")},ih)'` : "";
    const filter = lajuKamera
      ? (`${scaleFilter}${darFilter}`.slice(1) || "null")
      : `fps=${fps}${scaleFilter}${darFilter}`;
    /*
      Sumber snapshot punya plafon kualitas yang diketahui: JPEG yang masuk.
      Diukur pada 960x1080 @ 5 fps, laju sumbernya 1604 kbps, dan SSIM keluaran
      terhadap sumber itu 0,9997 pada 3000 kbps versus 0,9999 pada 5000 kbps —
      selisih yang tidak terlihat, tetapi bandwidth-nya berbeda ~28%. Itu nyata
      bagi penonton jarak jauh yang membuka beberapa kanal sekaligus.

      maxrate tetap diberi kelonggaran di atas target supaya adegan ramai
      gerakan tidak ikut terpangkas.
    */
    const autoBitrate = snapshotSource ? "3000k" : isSubStream ? "1000k" : "5000k";
    const autoMaxrate = snapshotSource ? "4500k" : isSubStream ? "1500k" : "6000k";
    const autoBufsize = snapshotSource ? "9000k" : isSubStream ? "2000k" : "12000k";
    const bitrate = resolution ? (isLowLatency ? "2500k" : "3000k") : autoBitrate;
    const maxrate = resolution ? (isLowLatency ? "3500k" : "4000k") : autoMaxrate;
    const bufsize = resolution ? (isLowLatency ? "5000k" : "8000k") : autoBufsize;

    return {
      filter,
      args: [
        "-c:v", options.videoEncoder || "libx264",
        ...(((options.videoEncoder || "libx264") === "libx264") ? [
          "-preset", isLowLatency ? "ultrafast" : "veryfast",
          "-tune", "zerolatency",
          /*
            `high` (atau `main` untuk substream), BUKAN `baseline`.

            Baseline membuang CABAC, dan pada bitrate yang sama itu berarti
            gambar yang kelihatan lebih kasar — penyebab langsung keluhan
            "burik". Satu-satunya alasan memakai baseline adalah peramban yang
            sangat tua; dashboard ini sendiri sudah mensyaratkan MediaSource
            dan HTTP/2, yang jauh lebih baru daripada dukungan profil high.

            Latensi tidak berubah: `-tune zerolatency` tetap mematikan B-frame,
            jadi yang didapat murni efisiensi entropi, bukan penundaan.
            Encoder non-libx264 di cabang bawah memang sudah memakai
            main/high — baris ini menyelaraskan libx264 dengan niat itu.
          */
          "-profile:v", isSubStream ? "main" : "high",
          "-pix_fmt", "yuv420p",
        ] : (options.videoEncoder || "").includes("v4l2m2m") ? [
          "-pix_fmt", "yuv420p",
        ] : [
          "-profile:v", isSubStream ? "main" : "high",
          "-pix_fmt", "yuv420p",
        ]),
        ...(lajuKamera ? ["-fpsmax", fps] : []),
        "-g", gop,
        "-keyint_min", gop,
        "-sc_threshold", "0",
        "-force_key_frames", `expr:gte(t,n_forced*${hlsTime})`,
        "-b:v", bitrate,
        "-maxrate", maxrate,
        "-bufsize", bufsize,
      ]
    };
  };

  /*
    Dekode hanya keyframe untuk cabang deteksi, bila tidak ada yang memerlukan
    frame lengkap.

    Keluaran HLS selalu punya cabang kedua: aliran MJPEG beresolusi kecil yang
    dipakai mesin deteksi gerak, untuk tampilan MJPEG, dan sebagai BUKTI bahwa
    video benar-benar bisa didekode (dasar status LIVE — lihat streamState.js).

    Masalahnya, biaya cabang itu ada di dekode H.264-nya, bukan di penskalaan.
    Filter "fps=" membuang frame SETELAH didekode, jadi menurunkan fps atau
    resolusi deteksi tidak menghemat apa pun. Diukur pada sumber 2304x1296:
    fps=6/854px 20,2% — fps=1/320px 20,4% — tanpa cabang sama sekali 0,8%.

    "-skip_frame nokey" menyuruh pendekode melewati frame antara, sehingga
    hanya keyframe yang benar-benar didekode: 28,5% turun menjadi 8,1% per
    kanal. Bukti dekode tetap ada — kalau bitstream-nya rusak, keyframe pun
    gagal dan cacah frame tetap nol, yang justru kasus kegagalan yang dijaga.

    Hanya dipakai bila TIDAK ada yang butuh frame lengkap:
    - mode transcode butuh semua frame untuk keluaran utamanya;
    - deteksi gerak/rekaman/notifikasi butuh laju penuh agar gerakan terdeteksi;
    - tampilan MJPEG butuh laju penuh agar tidak seperti salindia.
  */
  const smartActive = Boolean(
    camera.enableSmartDetection ?? (camera.enableRecording || camera.enableNotifications),
  );
  const keyframeOnlyDecode =
    streamMode === "copy" && !smartActive && camera.streamType !== "MJPEG";

  const args = [
    "-hide_banner",
    // "-nostdin" dilepas hanya untuk sumber snapshot: di situ stdin JUSTRU
    // saluran videonya. Untuk sumber lain flag ini tetap ada agar ffmpeg tidak
    // menelan stdin proses induk.
    ...(snapshotSource ? [] : ["-nostdin"]),
    "-fflags", "nobuffer+genpts",
    "-loglevel", options.ffmpegLogLevel || "warning",
    ...(snapshotSource
      ? buildSnapshotInputArgs(camera)
      : buildRtspInputArgs(camera, options, { jamDinding: !lajuKamera })),
    // Opsi pendekode; harus mendahului "-i" agar berlaku untuk input tersebut.
    ...(keyframeOnlyDecode ? ["-skip_frame", "nokey"] : []),
    "-i", source,
  ];

  const audioEnabled = isAudioEnabled(camera, audioFallback, audioAbsent);

  // Audio filter masuk ke dalam filter_complex untuk menghindari konflik -af vs -filter_complex
  // (FFmpeg 7+ tidak mengizinkan -af bersamaan dengan -filter_complex)
  let audioFilterChain = "";
  if (audioEnabled) {
    if (recordDir) {
      audioFilterChain = ";[0:a]asplit=2[ain1][ain2];[ain1]volume=3.0,aresample=async=1,asetpts=N/SR/TB[aout];[ain2]aresample=async=1,asetpts=N/SR/TB[arecout]";
    } else {
      audioFilterChain = ";[0:a]volume=3.0,aresample=async=1,asetpts=N/SR/TB[aout]";
    }
  }

  /*
    Potong tepi dipasang SEBELUM split, jadi live, rekaman, dan deteksi
    memakai gambar yang sama — AI tidak ikut memeriksa pita kosongnya.
  */
  const potong = cropFilter(camera);
  const masuk = potong ? `[0:v:0]${potong},` : "[0:v:0]";

  let filterComplex = "";
  if (streamMode === "transcode" && recordDir && recordMode === "transcode") {
    const streamTc = buildTranscodeArgs(streamResolution, lowLatency);
    const recordTc = buildTranscodeArgs(recordResolution, false);
    filterComplex = `${masuk}split=3[vhls][vrec][vdet];[vhls]${streamTc.filter}[vhlsout];[vrec]${recordTc.filter}[vrecout];[vdet]${detectFilter}[vdetout]${audioFilterChain}`;
  } else if (streamMode === "transcode") {
    const streamTc = buildTranscodeArgs(streamResolution, lowLatency);
    filterComplex = `${masuk}split=2[vhls][vdet];[vhls]${streamTc.filter}[vhlsout];[vdet]${detectFilter}[vdetout]${audioFilterChain}`;
  } else if (recordDir && recordMode === "transcode") {
    const recordTc = buildTranscodeArgs(recordResolution, false);
    filterComplex = `${masuk}split=2[vrec][vdet];[vrec]${recordTc.filter}[vrecout];[vdet]${detectFilter}[vdetout]${audioFilterChain}`;
  } else {
    filterComplex = `${masuk}${detectFilter}[vdetout]${audioFilterChain}`;
  }

  args.push("-filter_complex", filterComplex);

  // 1. Live Stream Output
  if (streamMode === "transcode") {
    const streamTc = buildTranscodeArgs(streamResolution, lowLatency);
    args.push("-map", "[vhlsout]", ...streamTc.args);
  } else {
    /*
      JANGAN pasang bitstream filter dump_extra di sini.

      Secara teori dump_extra menolong: banyak DVR mengirim parameter set
      (SPS/PPS/VPS) hanya di SDP, tidak in-band, sehingga hasil salinan ke
      MPEG-TS kehilangan parameter itu. Tetapi pada perangkat yang justru
      punya masalah tersebut (diuji pada DVR-216G-K1), memasangnya membuat
      keluaran ffmpeg nyaris kosong — 1,3 KB dalam 20 detik, dibanding 737 KB
      tanpa filter. Sumber tanpa extradata membuat filter ini membuang paket,
      bukan melengkapinya.

      Sumber yang parameter set-nya tidak lengkap ditangani lewat mode
      transcode: encoder menulis parameter set sendiri di tiap keyframe.
    */
    args.push("-map", "0:v:0", "-vsync", "0", "-vcodec", "copy");
  }

  // Audio: gunakan [aout] dari filter_complex jika audio enabled, atau -an jika disabled
  if (audioEnabled) {
    args.push("-map", "[aout]", "-c:a", "aac", "-ar", "44100", "-b:a", "128k", "-ac", "2");
  } else {
    args.push("-an");
  }

  args.push(
    "-f", "hls",
    "-hls_time", hlsTime,
    "-hls_list_size", "90",
    "-hls_delete_threshold", "2",
    "-hls_flags", streamFlags.join("+"),
    "-hls_allow_cache", "0",
    "-hls_segment_type", "mpegts",
    "-hls_segment_filename", path.join(dir, "seg_%06d.ts"),
    path.join(dir, "index.m3u8")
  );

  // 2. Record HLS Output
  if (recordDir) {
    if (recordMode === "transcode") {
      const recordTc = buildTranscodeArgs(recordResolution, false);
      args.push("-map", "[vrecout]", ...recordTc.args);
    } else {
      // Alasan sama seperti output live di atas: dump_extra justru mengosongkan
      // keluaran pada sumber yang extradata-nya tidak lengkap.
      args.push("-map", "0:v:0", "-vsync", "0", "-vcodec", "copy");
    }

    // Record audio: direct map dari input (tidak perlu volume boost)
    args.push(
      ...audioArgsRecord(camera, audioFallback, audioAbsent),
      "-f", "hls",
      "-hls_time", "6",
      "-hls_list_size", "20",
      "-hls_delete_threshold", "3",
      "-hls_flags", recordFlags.join("+"),
      "-hls_allow_cache", "0",
      "-hls_segment_type", "mpegts",
      "-strftime", "1",
      "-hls_segment_filename", path.join(recordDir, "seg_%s.ts"),
      path.join(recordDir, "index.m3u8")
    );
  }

  // 3. Motion Detection Output
  args.push(
    "-map", "[vdetout]",
    "-an",
    "-vcodec", "mjpeg",
    "-q:v", String(options.mjpegQuality || 7),
    "-f", "image2pipe",
    "pipe:1"
  );

  return args;
}

/**
 * Argumen untuk aliran fragmented MP4 realtime (jalur MediaSource).
 *
 * KENAPA ADA JALUR KEDUA DI SAMPING HLS
 * HLS bekerja per segmen: pemutar harus menunggu satu segmen utuh selesai
 * ditulis sebelum bisa memutarnya, lalu menahan beberapa segmen sebagai buffer.
 * Dengan segmen 4 detik — dan panjang segmen tidak selalu bisa kita atur,
 * karena dalam mode copy ffmpeg hanya boleh memotong di keyframe — itu berarti
 * keterlambatan 8 detik atau lebih. Aplikasi bawaan perangkat tidak memakai
 * HLS sama sekali; ia memutar aliran RTSP dengan buffer nyaris nol.
 *
 * fMP4 memberi hal yang sama untuk peramban: ffmpeg mengeluarkan fragmen kecil
 * terus-menerus (diukur 0,23 detik per fragmen) dan peramban memutarnya lewat
 * MediaSource begitu tiba. Tidak ada playlist, tidak ada segmen yang harus
 * lengkap dulu.
 *
 * Biayanya nyaris nol saat sumbernya sudah H.264: hanya remux, tanpa dekode
 * maupun enkode — diukur 0,8% CPU per kanal.
 *
 * Video saja. Aliran dua trek menambah kerumitan string codec MediaSource,
 * sementara kamera di sini tidak mengirim audio sama sekali; yang butuh audio
 * tetap bisa memakai jalur HLS.
 */
export function buildFmp4Args({ camera, options = {}, profile = "main" }) {
  const wanted = normalizeStreamProfile(profile);
  /*
    Codec sub-stream bisa berbeda dari main-stream. Pada salah satu kamera di
    lapangan main-nya H.265 sementara sub-nya H.264 — kalau codec main yang
    dipakai sebagai acuan, sub yang sebenarnya cukup disalin akan ikut
    dienkode ulang tanpa alasan.
  */
  const codecForProfile = wanted === "sub" && camera.subVideoCodec
    ? camera.subVideoCodec
    : camera.videoCodec;
  /*
    H.264 SELALU disalin di jalur ini, apa pun `hlsMode` kamera.

    `hlsMode` adalah setelan HLS. Kanal KANTOR GRAND disetel "transcode" dan
    jalur ini dulu ikut mengenkode ulang aliran utama 2304x1296: diukur
    119% CPU per penonton, 4,5 detik sampai gambar pertama — dan selama ada
    yang menonton, CPU mesin 91% terpakai sehingga SEMUA kamera tersendat.
    Disalin: 7% CPU, 1,3 detik, 25 fps asli. Peramban membaca string codec
    dari kotak avcC (lihat src/lib/realtimePlayer.ts), jadi profil Main dari
    kamera diputar sama baiknya dengan High dari encoder.
  */
  const transcode = adaPotongan(camera) || (normalizeVideoCodec(codecForProfile) === "h264"
    ? false
    : resolveHlsMode({ ...camera, videoCodec: codecForProfile }, options) === "transcode");

  const args = [
    "-hide_banner", "-nostdin",
    "-fflags", "nobuffer+genpts",
    "-flags", "low_delay",
    "-loglevel", options.ffmpegLogLevel || "warning",
    /*
      Saat disalin, waktu tiap frame diambil dari kamera (RTP), bukan dari jam
      dinding saat paketnya TIBA. Jam dinding memindahkan getaran jaringan ke
      gambar: diukur p95 jeda frame 80 ms pada aliran 25 fps (seharusnya 40),
      yang terlihat sebagai patah-patah. Dengan waktu kamera: 40 ms rata,
      p95 40 ms.

      Saat dienkode ulang pun sama, dan di sana jam dinding malah merusak:
      tanpa laju yang diketahui, encoder menebak 90000 fps dan menumpuk
      ribuan frame pada waktu nol (GKM: 3232 frame dalam "0 detik", 176%
      CPU). Waktu kamera + plafon -fpsmax di bawah: 25 fps rata, 82% CPU.
    */
    ...buildRtspInputArgs(camera, options, { jamDinding: false }),
    /*
      Analisis dipersingkat khusus jalur ini.

      Argumen input bersama memakai nilai yang aman untuk segala keperluan,
      tetapi di sini codec sumbernya sudah diketahui dan tidak ada yang
      didekode — muxer hanya perlu cukup data untuk menyusun "moov", lalu ia
      tetap menunggu keyframe pertama karena frag_keyframe. Analisis panjang
      jadi murni penundaan sebelum gambar muncul. Diukur 3x per setelan:
      4140 ms pada 3M, 3129 ms pada 1M.

      Ditulis SESUDAH buildRtspInputArgs supaya menimpa nilainya; ffmpeg
      memakai kemunculan terakhir dari opsi yang sama.
    */
    "-analyzeduration", "1M", "-probesize", "2M",
    "-i", buildSourceUrl(camera, { profile: wanted }),
    "-map", "0:v:0",
    "-an",
  ];

  if (transcode) {
    /* GOP pendek supaya fragmen pertama (yang harus diawali keyframe) tiba
       cepat; penonton tidak menunggu lama saat membuka kamera. */
    const fps = 25;
    args.push(
      // Plafon, bukan laju paksa: sumber 25 fps tetap 25 (NOC), tidak lebih.
      "-fpsmax", String(fps),
      ...(adaPotongan(camera) ? ["-vf", cropFilter(camera)] : []),
      "-c:v", options.videoEncoder || "libx264",
      "-preset", "veryfast",
      "-tune", "zerolatency",
      // Alasan yang sama seperti di jalur HLS: baseline membuang CABAC dan
      // membuat gambar terlihat lebih kasar pada bitrate yang sama.
      "-profile:v", wanted === "sub" ? "main" : "high",
      "-pix_fmt", "yuv420p",
      "-g", String(fps),
      "-keyint_min", String(fps),
      "-sc_threshold", "0",
      "-b:v", "3000k", "-maxrate", "4000k", "-bufsize", "6000k",
    );
  } else {
    args.push("-c:v", "copy");
  }

  args.push(
    "-f", "mp4",
    /*
      empty_moov + default_base_moof + frag_keyframe: bentuk yang diterima
      MediaSource. frag_keyframe memastikan fragmen PERTAMA diawali keyframe,
      syarat peramban untuk mulai mendekode; frag_duration memotong fragmen
      berikutnya jauh lebih sering daripada jarak keyframe sumbernya, dan itu
      yang menekan keterlambatan.
    */
    "-movflags", "+frag_keyframe+empty_moov+default_base_moof",
    "-frag_duration", "200000",
    "pipe:1",
  );

  return args;
}

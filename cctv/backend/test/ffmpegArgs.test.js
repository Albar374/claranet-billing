import assert from "node:assert/strict";
import test from "node:test";
import { buildHlsArgs, buildRtspInputArgs } from "../src/stream/ffmpegArgs.js";

test("transcode HLS lets x264 select a compatible level for full-HD sources", () => {
  const args = buildHlsArgs({
    camera: {
      id: "cam-full-hd",
      sourceType: "RTSP+ONVIF",
      streamType: "HLS Low Latency",
      hlsMode: "transcode",
      rtspTransport: "tcp",
      ip: "10.0.0.8",
      rtspPort: 8554,
      sourcePath: "/Streaming/Channels/101",
      username: "admin",
      password: "secret",
      enableAudio: true,
    },
    output: "HLS Low Latency",
    dir: "/tmp/hls/cam-full-hd",
    options: {
      ffmpegLogLevel: "warning",
      streamProfile: "copy",
      rtspTransport: "tcp",
      rtspTimeoutOption: "none",
      streamReadTimeoutUs: 0,
    },
  });

  assert.equal(args.includes("-level"), false);
  assert.equal(args.includes("3.1"), false);
  assert.equal(args.includes("libx264"), true);

  /*
    Profil `high` untuk main-stream, bukan `baseline`.

    Tes ini sebenarnya menjaga agar `-level` tidak dipaku; profilnya ikut
    tercatat di sini sekadar sebagai keadaan saat itu. Baseline membuang CABAC
    dan membuat gambar terlihat lebih kasar pada bitrate yang sama — penyebab
    keluhan "burik" — jadi yang dijaga sekarang adalah profil yang benar,
    bukan yang kebetulan dulu dipakai.
  */
  assert.equal(args.includes("baseline"), false);
  assert.equal(args[args.indexOf("-profile:v") + 1], "high");
});

test("sumber H.265 dipaksa transcode meski pengguna memilih copy", () => {
  // Browser tidak bisa memutar HEVC lewat HLS/MPEG-TS. Dengan `-vcodec copy`,
  // playlist tetap termuat tapi gambar tidak pernah tampil dan tidak ada galat
  // yang jelas — karena itu transcode dipaksa, bukan sekadar disarankan.
  const base = {
    id: "cam-hevc",
    sourceType: "RTSP",
    streamType: "HLS Stable",
    hlsMode: "copy",
    rtspTransport: "tcp",
    ip: "10.0.0.9",
    rtspPort: 554,
    sourcePath: "/cam/realmonitor?channel=1&subtype=0",
    audioMode: "Disable",
  };

  for (const codec of ["hevc", "h265", "H.265", "hvc1"]) {
    const args = buildHlsArgs({
      camera: { ...base, videoCodec: codec },
      output: "HLS Stable",
      dir: "/tmp/hls/cam-hevc",
      options: {},
    });
    assert.equal(args.includes("libx264"), true, `${codec} harus ditranscode ke H.264`);
    assert.equal(
      args.some((a, i) => a === "-vcodec" && args[i + 1] === "copy"),
      false,
      `${codec} tidak boleh memakai -vcodec copy`,
    );
  }
});

test("sumber H.264 tetap copy — tidak membuang CPU tanpa alasan", () => {
  const args = buildHlsArgs({
    camera: {
      id: "cam-h264",
      sourceType: "RTSP",
      streamType: "HLS Stable",
      hlsMode: "copy",
      rtspTransport: "tcp",
      ip: "10.0.0.10",
      rtspPort: 554,
      sourcePath: "/Streaming/Channels/101",
      videoCodec: "h264",
      audioMode: "Disable",
    },
    output: "HLS Stable",
    dir: "/tmp/hls/cam-h264",
    options: {},
  });

  assert.equal(args.some((a, i) => a === "-vcodec" && args[i + 1] === "copy"), true);
  assert.equal(args.includes("libx264"), false);
});

test("codec belum terdeteksi diperlakukan seperti H.264 (copy)", () => {
  // Kamera lama yang belum pernah diprobe tidak boleh mendadak ditranscode:
  // itu akan menaikkan beban CPU server secara diam-diam.
  for (const codec of ["", undefined, null]) {
    const args = buildHlsArgs({
      camera: {
        id: "cam-unknown",
        sourceType: "RTSP",
        streamType: "HLS Stable",
        hlsMode: "copy",
        ip: "10.0.0.11",
        rtspPort: 554,
        sourcePath: "/live/ch0",
        videoCodec: codec,
        audioMode: "Disable",
      },
      output: "HLS Stable",
      dir: "/tmp/hls/cam-unknown",
      options: {},
    });
    assert.equal(args.some((a, i) => a === "-vcodec" && args[i + 1] === "copy"), true);
  }
});

test("rekaman H.265 ikut ditranscode agar playback bisa diputar", () => {
  // Menyimpan H.265 memang lebih hemat ruang, tetapi playback memakai pipeline
  // HLS yang sama — rekaman HEVC akan ikut gagal diputar di browser.
  const args = buildHlsArgs({
    camera: {
      id: "cam-hevc-rec",
      sourceType: "RTSP",
      streamType: "HLS Stable",
      hlsMode: "copy",
      recordMode: "copy",
      ip: "10.0.0.12",
      rtspPort: 554,
      sourcePath: "/cam/realmonitor?channel=2&subtype=0",
      videoCodec: "hevc",
      enableRecording: true,
      audioMode: "Disable",
    },
    output: "HLS Stable",
    dir: "/tmp/hls/cam-hevc-rec",
    recordDir: "/tmp/rec/cam-hevc-rec",
    options: {},
  });

  // Tidak boleh ada satu pun output yang memakai copy.
  assert.equal(args.some((a, i) => a === "-vcodec" && args[i + 1] === "copy"), false);
  // Dua output video ter-encode (live + rekaman).
  assert.equal(args.filter((a) => a === "libx264").length, 2);
});

test("displayAspect 16:9 memperbaiki sumber anamorphic, auto tidak mengubah apa pun", () => {
  // Mode "1080P Lite" Hikvision mengirim 960x1080 tanpa sample aspect ratio,
  // sehingga pemutar menampilkannya tegak dan gepeng. setdar memperbaikinya
  // tanpa menskala ulang piksel (hampir tanpa biaya CPU tambahan).
  const base = {
    id: "cam-aspect",
    sourceType: "RTSP",
    streamType: "HLS Stable",
    ip: "10.0.0.20",
    rtspPort: 554,
    sourcePath: "/Streaming/tracks/201",
    videoCodec: "hevc",
    audioMode: "Disable",
  };
  const filterOf = (camera) => {
    const args = buildHlsArgs({ camera, output: "HLS Stable", dir: "/tmp/a", options: {} });
    return args[args.indexOf("-filter_complex") + 1];
  };

  assert.match(filterOf({ ...base, displayAspect: "16:9" }), /setdar=16\/9/);
  assert.match(filterOf({ ...base, displayAspect: "4:3" }), /setdar=4\/3/);

  // "auto" dan nilai yang tidak diisi harus benar-benar netral.
  assert.doesNotMatch(filterOf({ ...base, displayAspect: "auto" }), /setdar/);
  assert.doesNotMatch(filterOf(base), /setdar/);
});

test("setdar dipasang SETELAH scale agar rasionya tidak dihitung ulang", () => {
  const args = buildHlsArgs({
    camera: {
      id: "cam-order",
      sourceType: "RTSP",
      streamType: "HLS Stable",
      ip: "10.0.0.21",
      rtspPort: 554,
      sourcePath: "/Streaming/tracks/301",
      videoCodec: "hevc",
      streamQuality: "720p",
      displayAspect: "16:9",
      audioMode: "Disable",
    },
    output: "HLS Stable",
    dir: "/tmp/a2",
    options: {},
  });
  const filter = args[args.indexOf("-filter_complex") + 1];
  const scaleAt = filter.indexOf("scale=");
  const darAt = filter.indexOf("setdar=");
  assert.ok(scaleAt > -1 && darAt > -1, "scale dan setdar harus ada");
  assert.ok(darAt > scaleAt, "setdar harus berada setelah scale");
});

test("endpoint playback Hikvision tidak boleh masuk daftar path live", async () => {
  // Regresi nyata: /Streaming/tracks/ sempat dipakai sebagai path live karena
  // ia BERHASIL didekode saat /Streaming/Channels/ gagal. Tapi tracks/ adalah
  // endpoint PLAYBACK — dashboard jadi menampilkan rekaman lama seolah siaran
  // langsung. Kegagalan senyap seperti ini berbahaya pada sistem pemantauan,
  // jadi dikunci dengan tes.
  const { CHANNEL_TEMPLATES } = await import("../src/core/recorders.js");
  const { __testing } = await import("../src/services/streamDiscovery.js");

  for (const tpl of CHANNEL_TEMPLATES) {
    assert.equal(
      /tracks/i.test(tpl.main) || /tracks/i.test(tpl.sub || ""),
      false,
      `template ${tpl.id} memakai endpoint playback`,
    );
  }

  for (const brand of ["Hikvision", "EZVIZ", "Universal", "Dahua", "Imou"]) {
    assert.equal(
      __testing.candidatePathsFor(brand).some((p) => /tracks/i.test(p)),
      false,
      `kamus path ${brand} memuat endpoint playback`,
    );
  }
});

test("mode copy tidak memakai dump_extra", () => {
  // dump_extra terlihat seperti perbaikan yang tepat untuk sumber tanpa
  // parameter set in-band, tetapi pada DVR-216G-K1 justru mengosongkan
  // keluaran: 1,3 KB per 20 detik dibanding 737 KB tanpa filter. Dikunci
  // dengan tes supaya tidak dipasang ulang karena terlihat masuk akal.
  const camera = {
    id: "cam-copy",
    sourceType: "RTSP",
    streamType: "HLS Stable",
    hlsMode: "copy",
    ip: "10.0.0.30",
    rtspPort: 554,
    sourcePath: "/Streaming/Channels/201",
    videoCodec: "h264",
    audioMode: "Disable",
  };
  const args = buildHlsArgs({ camera, output: "HLS Stable", dir: "/tmp/c", options: {} });
  assert.equal(args.includes("-bsf:v"), false);
  assert.equal(args.some((a) => String(a).includes("dump_extra")), false);
  assert.equal(args.some((a, i) => a === "-vcodec" && args[i + 1] === "copy"), true);
});

test("input RTSP memakai probesize/analyzeduration besar", () => {
  // Nilai bawaan ffmpeg membuat dekoder sering mulai di tengah GOP pada DVR
  // yang jarak I-frame-nya jauh, sehingga yang tampil hanya residu P-frame
  // (gambar abu berbayang). Terukur pada DVR-216G-K1: frame naik dari ~0-20 KB
  // menjadi ~62 KB.
  const args = buildRtspInputArgs({ sourceType: "RTSP", rtspTransport: "tcp" }, {});
  const ad = args.indexOf("-analyzeduration");
  const ps = args.indexOf("-probesize");
  assert.ok(ad > -1 && ps > -1, "keduanya harus ada");
  assert.equal(args[ad + 1], "20M");
  assert.equal(args[ps + 1], "50M");

  // Sumber non-RTSP tidak terpengaruh.
  assert.deepEqual(buildRtspInputArgs({ sourceType: "MJPEG" }, {}), []);
});

/* Laju frame tidak boleh bergantung pada pilihan resolusi. */
const kameraDasar = {
  id: "cam-fps",
  sourceType: "RTSP",
  hlsMode: "transcode",
  rtspTransport: "tcp",
  ip: "10.0.0.20",
  rtspPort: 554,
  sourcePath: "/Streaming/Channels/101",
  username: "admin",
  password: "secret",
  audioMode: "Disable",
};
const opsiDasar = {
  ffmpegLogLevel: "warning",
  streamProfile: "transcode",
  rtspTransport: "tcp",
  rtspTimeoutOption: "none",
  streamReadTimeoutUs: 0,
};
const lajuDari = (args) => {
  const f = args[args.indexOf("-filter_complex") + 1] || args.join(" ");
  const m = f.match(/\[vhls\]fps=(\d+)/);
  if (m) return Number(m[1]);
  const i = args.indexOf("-fpsmax");
  return i >= 0 ? Number(args[i + 1]) : null;
};

test("RTSP transcode: laju kamera dengan plafon, bukan frame digandakan", () => {
  /* Substream 15 fps yang dipaksa fps=20 menggandakan sepertiga frame-nya —
     gerakan tersendat. Plafon hanya memangkas sumber yang lebih cepat. */
  const args = buildHlsArgs({
    camera: kameraDasar, output: "HLS Stable", dir: "/tmp/a", recordDir: null, options: opsiDasar,
  });
  const fc = args[args.indexOf("-filter_complex") + 1];
  assert.ok(!/\[vhls\]fps=/.test(fc), fc);
  assert.match(fc, /\[vhls\]null\[vhlsout\]/);
  assert.equal(args[args.indexOf("-fpsmax") + 1], "20");
  assert.ok(args.indexOf("-fpsmax") > args.indexOf("[vhlsout]"), "plafon milik keluaran HLS");
  assert.ok(!args.includes("-use_wallclock_as_timestamps"), "waktu kamera, bukan jam dinding");
});

test("RTSP transcode dengan skala: filter skala tetap, tanpa fps=", () => {
  const args = buildHlsArgs({
    camera: { ...kameraDasar, streamQuality: "720p", displayAspect: "16:9" },
    output: "HLS Stable", dir: "/tmp/a", recordDir: null, options: opsiDasar,
  });
  const fc = args[args.indexOf("-filter_complex") + 1];
  assert.match(fc, /\[vhls\]scale=-2:'min\(720,ih\)',setdar=16\/9\[vhlsout\]/);
});

test("rekaman disalin: jam dinding dan fps= tetap seperti dulu", () => {
  /* Jalur salinan belum diukur dengan waktu kamera, jadi tidak diubah. */
  const args = buildHlsArgs({
    camera: { ...kameraDasar, recordMode: "copy" },
    output: "HLS Stable", dir: "/tmp/a", recordDir: "/tmp/r", options: opsiDasar,
  });
  assert.ok(args.includes("-use_wallclock_as_timestamps"));
  assert.ok(!args.includes("-fpsmax"));
  assert.equal(lajuDari(args), 20);
  const salin = buildHlsArgs({
    camera: { ...kameraDasar, hlsMode: "copy" },
    output: "HLS Stable", dir: "/tmp/a", recordDir: null, options: { ...opsiDasar, streamProfile: "copy" },
  });
  assert.ok(salin.includes("-use_wallclock_as_timestamps"));
  assert.ok(!salin.includes("-fpsmax"));
});

test("memilih kualitas stream TIDAK menurunkan laju frame", () => {
  /*
    Dulu `streamQuality` yang terisi menjatuhkan laju dari 20 ke 12 tanpa ada
    yang meminta — salah satu sumber keluhan "fps lemot" yang paling tidak
    kelihatan, karena hanya menimpa kamera yang resolusinya disetel manual.
  */
  const auto = buildHlsArgs({
    camera: { ...kameraDasar, streamQuality: "Auto" },
    output: "HLS Stable", dir: "/tmp/a", recordDir: null, options: opsiDasar,
  });
  const p720 = buildHlsArgs({
    camera: { ...kameraDasar, streamQuality: "720p" },
    output: "HLS Stable", dir: "/tmp/b", recordDir: null, options: opsiDasar,
  });

  assert.equal(lajuDari(auto), 20);
  assert.equal(lajuDari(p720), 20, "720p harus tetap 20 fps, bukan 12");
  assert.equal(lajuDari(auto), lajuDari(p720));
});

test("mode latensi rendah memakai laju lebih tinggi", () => {
  // Segmennya 1 detik, jadi laju lebih padat terasa lebih mulus tanpa
  // menambah penundaan.
  const ll = buildHlsArgs({
    camera: { ...kameraDasar, streamQuality: "720p" },
    output: "HLS Low Latency", dir: "/tmp/c", recordDir: null, options: opsiDasar,
  });
  assert.equal(lajuDari(ll), 25);
});

test("sumber snapshot tetap memakai snapshotFps perangkatnya", () => {
  // Memaksa laju naik di atas kemampuan perangkat hanya membuat encoder
  // menggandakan frame yang sama.
  const snap = buildHlsArgs({
    camera: {
      ...kameraDasar, sourceType: "SNAPSHOT", sourcePath: "/ISAPI/Streaming/channels/101/picture",
      channel: 1, snapshotFps: 2, streamQuality: "720p",
    },
    output: "HLS Low Latency", dir: "/tmp/d", recordDir: null, options: opsiDasar,
  });
  assert.equal(lajuDari(snap), 2);
});

test("kualitas stream adalah batas atas: substream kecil tidak diperbesar", () => {
  const cam = { id: "x", name: "x", sourceType: "RTSP", host: "10.0.0.1", port: 554, sourcePath: "/Streaming/Channels/101", videoCodec: "h264", hlsMode: "transcode", streamQuality: "720p", enabled: true };
  const args = buildHlsArgs({ camera: cam, output: "HLS Stable", dir: "/tmp/x", options: {}, profile: "sub" });
  const fc = args[args.indexOf("-filter_complex") + 1];
  assert.match(fc, /scale=-2:'min\(720,ih\)'/);
  assert.doesNotMatch(fc, /scale=-2:720[^,]/);
});

test("segmen live tetap dihapus ffmpeg walau kamera merekam", () => {
  // Rekaman punya keluaran sendiri; folder live (tmpfs) tidak boleh menumpuk.
  const camera = {
    id: "cam-rekam",
    sourceType: "RTSP",
    streamType: "HLS Low Latency",
    hlsMode: "copy",
    ip: "10.0.0.30",
    rtspPort: 554,
    sourcePath: "/Streaming/Channels/102",
    videoCodec: "h264",
    enableRecording: true,
    audioMode: "Disable",
  };
  const args = buildHlsArgs({ camera, output: "HLS Low Latency", dir: "/tmp/live", recordDir: "/tmp/rec", options: {} });
  const flags = args.flatMap((a, i) => (a === "-hls_flags" ? [args[i + 1]] : []));
  const tujuan = args.flatMap((a, i) => (a === "-hls_segment_filename" ? [args[i + 1]] : []));
  assert.equal(flags.length, 2);
  const live = flags[tujuan.findIndex((t) => /[\\/]live[\\/]/.test(t))];
  const rekam = flags[tujuan.findIndex((t) => /[\\/]rec[\\/]/.test(t))];
  assert.match(live, /delete_segments/);
  // Retensi rekaman diatur layanan penyimpanan, bukan ffmpeg.
  assert.doesNotMatch(rekam, /delete_segments/);
});

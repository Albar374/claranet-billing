/**
 * Template URL kanal untuk perekam: DVR / XVR / NVR.
 *
 * Kenapa perlu berkas terpisah dari kamus path kamera tunggal:
 * perekam mengekspos BANYAK kanal di SATU alamat IP. Kamera analog tidak
 * punya IP sendiri — ia tersambung ke DVR/XVR lewat koaksial, dan DVR yang
 * menerjemahkannya menjadi kanal RTSP. Jadi polanya bukan "satu path", tapi
 * "satu pola path + nomor kanal".
 *
 * `{ch}` diganti nomor kanal (mulai dari 1).
 */

/** DVR = analog murni, XVR = hibrida analog+IP, NVR = IP murni. */
export const DEVICE_TYPES = ["DVR", "XVR", "NVR"];

/**
 * Tiap entri: satu "keluarga" URL. Deteksi bekerja dua tahap — cari dulu
 * keluarga mana yang cocok memakai kanal 1, baru kanal sisanya dipindai
 * dengan keluarga yang menang. Ini memangkas percobaan dari
 * (jumlah template x jumlah kanal) menjadi (jumlah template + jumlah kanal).
 */
export const CHANNEL_TEMPLATES = [
  /*
    JANGAN tambahkan /Streaming/tracks/ di sini.

    Pada ISAPI Hikvision, /Streaming/tracks/ adalah endpoint PLAYBACK
    (rekaman), sementara /Streaming/Channels/ adalah live. Keduanya menjawab
    dan sama-sama menghasilkan video yang valid, jadi probe otomatis tidak
    bisa membedakannya — yang membedakan hanya jam pada overlay gambar.
    Memakai tracks/ untuk live view membuat dashboard menampilkan rekaman
    lama seolah-olah siaran langsung: salah secara diam-diam, dan berbahaya
    untuk perangkat pemantauan.
  */
  {
    id: "hikvision",
    label: "Hikvision / HiLook",
    // ch1 -> 101, ch2 -> 201, ch10 -> 1001
    main: "/Streaming/Channels/{ch}01",
    sub: "/Streaming/Channels/{ch}02",
    brands: ["Hikvision"],
  },
  {
    id: "hikvision-legacy",
    label: "Hikvision (firmware lama)",
    main: "/h264/ch{ch}/main/av_stream",
    sub: "/h264/ch{ch}/sub/av_stream",
    brands: ["Hikvision", "EZVIZ"],
  },
  {
    id: "dahua",
    label: "Dahua / Imou / Amcrest / XVR umum",
    main: "/cam/realmonitor?channel={ch}&subtype=0",
    sub: "/cam/realmonitor?channel={ch}&subtype=1",
    // Imou memakai firmware Dahua, jadi pola kanalnya sama persis.
    brands: ["Universal", "Dahua", "Imou"],
  },
  {
    id: "uniview",
    label: "Uniview",
    main: "/unicast/c{ch}/s0/live",
    sub: "/unicast/c{ch}/s1/live",
    brands: ["Universal"],
  },
  {
    id: "generic-live",
    label: "Generic /live",
    main: "/live/ch{ch}",
    sub: null,
    brands: ["Universal", "Bardi"],
  },
  {
    id: "generic-chid",
    label: "Generic chID",
    main: "/chID={ch}&streamType=main",
    sub: "/chID={ch}&streamType=sub",
    brands: ["Universal"],
  },
  {
    id: "generic-ch-slash",
    label: "Generic /ch{n}/0",
    main: "/ch{ch}/0",
    sub: "/ch{ch}/1",
    brands: ["Universal"],
  },
  {
    id: "generic-numeric",
    label: "Generic numerik",
    // XVR murah sering memakai pola 1x/1xx: ch1 -> 11, ch2 -> 21
    main: "/{ch}1",
    sub: "/{ch}2",
    brands: ["Universal", "Bardi"],
  },
];

/** Isi {ch} pada template. */
export function renderChannelPath(template, channel) {
  if (!template) return null;
  return template.replace(/\{ch\}/g, String(channel));
}

/**
 * Urutkan template: yang cocok dengan merek terpilih didahulukan, sisanya
 * tetap diikutkan sebagai cadangan (banyak XVR memakai pola Dahua walau
 * mereknya bukan Dahua).
 */
export function templatesForBrand(brand) {
  const preferred = CHANNEL_TEMPLATES.filter((t) => t.brands.includes(brand));
  const rest = CHANNEL_TEMPLATES.filter((t) => !t.brands.includes(brand));
  return [...preferred, ...rest];
}

/** Jumlah kanal lazim per jenis perangkat, dipakai sebagai nilai awal di UI. */
export const DEFAULT_CHANNEL_COUNT = {
  DVR: 8,
  XVR: 8,
  NVR: 16,
};

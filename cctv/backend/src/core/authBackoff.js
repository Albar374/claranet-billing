/*
  JANGAN MENGUNCI PERANGKAT DENGAN SANDI YANG DITOLAK.

  Pengumpan snapshot menarik gambar beberapa kali per detik per kanal. Saat
  perangkat menjawab 401, ia dulu langsung mencoba lagi pada laju yang sama,
  selamanya. Pada DVR delapan kanal di 3 fps itu ~24 login gagal per detik.
  DVR Hikvision mengunci IP/akun setelah beberapa kegagalan (umumnya 30 menit),
  dan percobaan yang terus berdatangan membuatnya tidak pernah terbuka —
  termasuk untuk operator yang login lewat aplikasi atau browser perangkat.

  Ini bukan kemungkinan teoretis: pada 2026-10-24 enam belas permintaan uji
  dengan kredensial keliru dari VPS sudah cukup membuat DVR PALAPA menolak
  kredensial yang benar sekalipun.

  Karena itu penolakan autentikasi ditangani PER PERANGKAT, dibagi semua
  kanalnya: setelah satu 401, tidak ada kanal perangkat itu yang mencoba
  selama jeda, dan jeda itu berlipat setiap kali ditolak lagi. Satu
  keberhasilan menghapusnya.
*/
export const JEDA_AWAL_MS = 60_000;
export const JEDA_MAKS_MS = 15 * 60_000;
/*
  Satu percobaan uji per perangkat; bila tak berkabar sejauh ini, yang lain
  boleh. DVR yang mengunci menjawab 401 dalam milidetik, jadi jendela sependek
  ini cukup — dan perangkat yang sekadar lambat tidak menahan gambar lama.
*/
export const UJI_MS = 3_000;
/* Kelonggaran di atas unlockTime perangkat, supaya tidak mengetuk tepat saat masih terkunci. */
export const MARGIN_KUNCIAN_MS = 30_000;

/** Kunci perangkat: semua kanal dengan alamat dan akun yang sama berbagi jeda. */
export function kunciPerangkat(device) {
  return `${device?.ip || ""}:${device?.httpPort || 80}:${device?.username || ""}`;
}

/** Apakah galat ini penolakan autentikasi (bukan timeout atau kanal kosong)? */
export function galatAutentikasi(err) {
  if (!err) return false;
  if (err.status === 401 || err.status === 403) return true;
  return /\(HTTP 40[13]\)/.test(String(err.message || ""));
}

/*
  Pemutus sirkuit setengah terbuka. Jeda saja tidak cukup: begitu jeda habis —
  atau saat proses baru menyala — keenam belas kanal mencoba BERSAMAAN, dan
  semua yang sudah terbang gagal sebelum ada yang sempat memasang jeda. Terukur
  6 Nov di PATUHA: satu jendela seperti itu = 8-16 login gagal, di atas ambang
  kuncian Hikvision. Kini perangkat yang belum terbukti menerima kredensial
  hanya diberi SATU percobaan uji; kanal lain menunggu hasilnya.

  Bila perangkat melaporkan sedang mengunci (unlockTime), jeda mengikuti sisa
  kunciannya, bukan tebakan 1-2-4 menit yang terus mengetuk pintu terkunci.
*/
export function buatPenjagaAutentikasi({ sekarang = () => Date.now() } = {}) {
  const per = new Map(); // kunci -> { terbukti, sampai, lama, ujiSampai, kunciSampai }
  const keadaan = (kunci) => {
    let s = per.get(kunci);
    if (!s) { s = { terbukti: false, sampai: 0, lama: 0, ujiSampai: 0, kunciSampai: 0 }; per.set(kunci, s); }
    return s;
  };
  return {
    /**
     * Boleh mengirim permintaan berkredensial sekarang? Untuk perangkat yang
     * belum terbukti, `true` berarti PEMANGGIL INI yang memegang percobaan uji.
     */
    bolehCoba(kunci) {
      const s = keadaan(kunci);
      const t = sekarang();
      if (t < s.sampai) return false;
      if (s.terbukti) return true;
      if (t < s.ujiSampai) return false;
      s.ujiSampai = t + UJI_MS;
      return true;
    },
    /** Sedang dalam jeda? Tanpa mengambil jatah percobaan uji. */
    dalamJeda(kunci) {
      const s = per.get(kunci);
      return Boolean(s && sekarang() < s.sampai);
    },
    /**
     * @param {{ kunciDetik?: number|null }} [info] sisa kuncian dari perangkat
     * @returns {number} lama jeda yang baru dipasang (ms)
     */
    ditolak(kunci, { kunciDetik = null } = {}) {
      const s = keadaan(kunci);
      const t = sekarang();
      const lama = s.lama ? Math.min(JEDA_MAKS_MS, s.lama * 2) : JEDA_AWAL_MS;
      s.lama = lama;
      s.terbukti = false;
      s.ujiSampai = 0;
      s.kunciSampai = Number.isFinite(kunciDetik) && kunciDetik !== null ? t + kunciDetik * 1000 : 0;
      s.sampai = Math.max(t + lama, s.kunciSampai ? s.kunciSampai + MARGIN_KUNCIAN_MS : 0);
      return s.sampai - t;
    },
    berhasil(kunci) {
      per.set(kunci, { terbukti: true, sampai: 0, lama: 0, ujiSampai: 0, kunciSampai: 0 });
    },
    sisaMs(kunci) {
      const s = per.get(kunci);
      return s ? Math.max(0, s.sampai - sekarang()) : 0;
    },
    /** Apakah perangkat melaporkan sedang mengunci (bukan sekadar sandi ditolak)? */
    terkunci(kunci) {
      const s = per.get(kunci);
      return Boolean(s && sekarang() < s.kunciSampai);
    },
  };
}

/** Satu penjaga untuk seluruh proses: pengumpan tiap kanal berbagi keadaannya. */
export const penjagaAutentikasi = buatPenjagaAutentikasi();

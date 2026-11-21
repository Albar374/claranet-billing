/*
  Kanal mana yang benar-benar bergambar, menurut perangkat sendiri.

  Snapshot ISAPI berbagi satu kapasitas per DVR. Terukur 24 Okt: PATUHA
  melayani ~16 gambar/detik total dan membaginya rata ke 16 kanal (~1 fps
  masing-masing) — padahal 10 kanalnya "NO VIDEO", gambar hitam yang hanya
  berisi jam OSD. Jam itu berganti sekali per detik, jadi 1 fps sudah
  menampilkannya utuh; sisa kapasitasnya lebih berguna untuk kanal bergambar.

  Status dibaca dari perangkat (lihat readVideoInputs), sekali per perangkat
  per TTL, dibagi semua kanalnya. Kalau belum terbaca atau gagal, jawabannya
  "tidak tahu" (null) dan laju tidak diubah — tidak pernah menebak kanal mati.
*/
export const TTL_STATUS_MS = 60_000;

export function buatStatusMasukan({ baca, bolehCoba = () => true, ttlMs = TTL_STATUS_MS, sekarang = () => Date.now() }) {
  const per = new Map();
  function segarkan(kunci, device) {
    let s = per.get(kunci);
    if (!s) { s = { kanal: null, dibacaAt: -Infinity, berjalan: null }; per.set(kunci, s); }
    if (s.berjalan || sekarang() - s.dibacaAt < ttlMs || !bolehCoba(kunci)) return s;
    s.berjalan = Promise.resolve()
      .then(() => baca(device))
      .then((kanal) => { s.kanal = kanal; }, () => { /* tetap pada bacaan terakhir */ })
      .finally(() => { s.dibacaAt = sekarang(); s.berjalan = null; });
    return s;
  }
  return {
    /** true = perangkat melaporkan NO VIDEO; false = bergambar; null = belum tahu. */
    tanpaVideo(kunci, device, kanal) {
      const s = segarkan(kunci, device);
      const k = s.kanal?.get(Number(kanal));
      return k ? !k.adaVideo : null;
    },
    /** Untuk pengujian: tunggu bacaan yang sedang berjalan. */
    tunggu(kunci) { return per.get(kunci)?.berjalan || Promise.resolve(); },
  };
}

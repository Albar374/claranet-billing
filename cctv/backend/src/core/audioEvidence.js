/*
  SUMBER TANPA TREK AUDIO TIDAK BOLEH MEMATIKAN VIDEONYA.

  Diamati pada kamera GKM: audioMode disetel "Enable", lalu perangkatnya
  berhenti mengirim audio. ffmpeg menolak seluruh filtergraph —
    Stream specifier ':a' in filtergraph description ... matches no streams.
  — dan keluar 2,5 detik setelah mulai, sehingga gambarnya ikut hilang
  selamanya. Cadangan tanpa-audio yang sudah ada hanya berlaku untuk mode
  "Auto", jadi kamera yang audionya sengaja dinyalakan justru yang tidak
  pernah pulih.

  Pesan ini BUKTI, bukan dugaan: ffmpeg sendiri menyatakan tidak ada trek
  audio pada sumbernya. Tidak ada suara yang hilang dengan mematikan audio
  pada kondisi ini — yang diselamatkan adalah videonya.
*/
const POLA_TANPA_AUDIO = /Stream specifier '[^']*:a[^']*'[^\n]*matches no streams/;

export function audioTidakAdaDiSumber(teks) {
  return POLA_TANPA_AUDIO.test(String(teks || ""));
}

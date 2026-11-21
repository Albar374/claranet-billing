/*
  BATAS UTAS TENSORFLOW — harus dipasang SEBELUM tfjs-node dimuat di mana pun.

  Tanpa batas, TensorFlow membuat kolam utas sebanyak jumlah inti untuk SETIAP
  konteks (tiap worker AI punya sendiri), dan utas-utas itu berputar menunggu
  pekerjaan. Terukur di VPS pada satu frame 854x470:

    bawaan (8 utas)      wall 123 ms   CPU 300 ms per inferensi
    intra=2, inter=1     wall 147 ms   CPU 232 ms
    intra=1, inter=1     wall 170 ms   CPU 194 ms

  Bawaan memang sedikit lebih cepat untuk SATU inferensi, tetapi membayar
  hampir dua kali lipat CPU untuk itu — dan kolam worker sudah menjalankan
  beberapa inferensi bersamaan, jadi paralelisme di dalam satu inferensi
  hanya merebut inti dari ffmpeg. Di thread profile produksi terlihat sebagai
  delapan utas yang masing-masing memakan 7% tanpa berbuat apa-apa.

  TensorFlow membaca nilai ini lewat getenv() saat konteksnya dibuat. Di utas
  utama Node, menulis process.env benar-benar memanggil setenv(), sehingga
  worker yang dibuat sesudahnya ikut mewarisinya. Nilai yang sudah disetel
  operator (mis. lewat pm2) tidak ditimpa.
*/
process.env.TF_NUM_INTRAOP_THREADS ??= "1";
process.env.TF_NUM_INTEROP_THREADS ??= "1";
/* Pesan "binary is optimized with oneDNN" di setiap pemuatan hanya mengotori log. */
process.env.TF_CPP_MIN_LOG_LEVEL ??= "1";

export const TF_THREADS = Object.freeze({
  intra: process.env.TF_NUM_INTRAOP_THREADS,
  inter: process.env.TF_NUM_INTEROP_THREADS,
});

/*
  SUMBER KEDIP PERMANEN BUKAN GERAKAN.

  Event "motion" di dua kamera terlama terukur berlangsung RATA-RATA 895 detik
  — tepat batas paksa 15 menit — dan langsung dibuka ulang, delapan kali per
  jam, termasuk pukul 00.00-04.00. Itu bukan gerakan berulang, melainkan SATU
  "gerakan" yang tidak pernah berhenti. Kotak gerak pada snapshot event-nya
  menunjukkan penyebabnya:
    - KANTOR GRAND CH06: angka DETIK pada jam OSD perekam (berubah tiap frame);
    - NOC: layar TV di dinding yang menampilkan dashboard.
  Dua orang yang ada di ruangan NOC justru tidak terkotak.

  Jam OSD ada di hampir setiap kanal DVR, jadi menggambar zona abaikan secara
  manual untuk 38 kamera bukan jawaban. Yang membedakan sumber seperti ini
  dari gerakan sungguhan adalah KETEKUNANNYA di tempat yang sama: orang yang
  lewat mengaktifkan satu blok selama 1-5 frame; jam berdetak mengaktifkan
  blok yang sama di setiap frame, selamanya.

  Karena itu setiap blok menyimpan skor rata-rata bergerak dari keaktifannya.
  Blok yang aktif di >= 80% frame terakhir ditahan, dan dilepas lagi begitu
  skornya turun di bawah 50% (histeresis, supaya tidak berkedip
  tertahan/terlepas). Jalan ramai yang bloknya aktif separuh waktu tidak
  pernah ditahan. Blok yang tertahan tetap dinilai dari keaktifan MENTAHNYA,
  jadi ia pulih sendiri ketika sumbernya berhenti.

  Deteksi AI tidak terpengaruh: orang yang duduk mengetik di bawah layar yang
  tertahan tetap ditemukan lewat detak AI berkala.
*/

/** Bobot frame terbaru. 0,05 ~ ingatan sekitar 20 frame. */
export const LAJU_SKOR = 0.05;
/** Di atas ini sebuah blok dianggap sumber kedip permanen. */
export const AMBANG_TAHAN = 0.8;
/** Di bawah ini blok inti yang tertahan dilepas lagi. */
export const AMBANG_LEPAS = 0.5;
/*
  Tepi sumber kedip. Diukur pada 120 frame nyata dua kanal KANTOR GRAND:
  blok yang memuat angka detik aktif 0,98 dan 1,00 — tertahan dengan benar —
  tetapi blok di sekelilingnya, yang hanya terkena sebagian angka, ada di
  0,39-0,66. Di bawah ambang inti, namun bersama-sama masih membentuk kotak
  gerak, sehingga jam tetap memicu event (21 -> 6 frame, bukan 0).

  Karena itu tetangga sebuah blok inti ikut ditahan, tetapi HANYA bila ia
  sendiri sering aktif. Orang yang bekerja di meja pada kanal yang sama
  terukur 0,37 — di atas ambang ini — namun tidak bersebelahan dengan blok
  inti mana pun, jadi tetap terdeteksi.
*/
export const AMBANG_TETANGGA = 0.25;

/*
  BARIS TEKS OSD.

  Setelah angka detik tertahan, event "motion" yang tersisa di KANTOR GRAND
  CH02 terlihat pada snapshot-nya sebagai kotak di angka MENIT ("11:3[7]:00").
  Angka menit hanya berubah sekali per menit, jadi skornya tidak pernah naik
  ke ambang inti — tetapi latar belakang dicampur perlahan (8% per frame saat
  ada gerakan), sehingga angka yang baru tetap "berbeda dari latar" selama
  beberapa frame dan cukup untuk membuka atau memperpanjang event setiap
  menit.

  Jam adalah SEBARIS teks: angka menit dan jam berada di baris blok yang sama
  dengan angka detik, beberapa karakter ke kiri. Jadi begitu inti ditemukan,
  blok di baris yang sama (+/- 1 baris) dalam jangkauan beberapa blok ikut
  ditahan bila pernah aktif sama sekali.

  Hanya untuk inti di pita tepi atas/bawah gambar, tempat OSD berada. Inti di
  tengah gambar (mis. layar TV di NOC) tidak membentuk pita, supaya orang yang
  lewat di depannya tidak kehilangan sebaris penuh deteksi.

  Dua ukuran dari rekaman 1 fps KANTOR GRAND CH02 menentukan angkanya:
    - Angka menit aktif SEKALI per 60 frame; skornya sudah turun ke ~0,002
      saat menit berikutnya berganti, jadi syarat "skor >= 0,02" selalu
      meloloskan frame pertama tiap menit (kotak di frame 137 dan 197).
      Pita karena itu ditahan tanpa syarat skor.
    - Blok angka detik di kanal ini hanya mencapai 0,76-0,83, sehingga inti
      kadang tidak terbentuk dan pita ikut hilang. Di pita tepi, inti cukup
      0,6. Hasilnya, kotak di pojok jam setelah pemanasan turun dari 15 ke 0
      frame. Hitungan kotak di tengah gambar tetap sama persis pada keempat
      rekaman, dan kotak orang di CH01 (408,12) juga tidak berubah.
*/
export const JANGKAU_PITA = 10;
export const AMBANG_PITA = 0;
export const TEPI_OSD = 0.15;
export const AMBANG_TAHAN_TEPI = 0.6;

/**
 * Perbarui skor tiap blok dari keaktifan mentah frame ini, dan tentukan blok
 * mana yang ditahan untuk frame BERIKUTNYA.
 *
 * @param {{ skor: Float32Array, inti: Uint8Array, tertahan: Uint8Array }} k diubah di tempat
 * @param {Uint8Array} mentah keaktifan blok frame ini, sebelum penahanan
 * @param {number} cols lebar kisi blok, untuk mencari tetangga
 */
export function perbaruiKedip(k, mentah, cols) {
  const { skor, inti, tertahan } = k;
  const n = skor.length;
  const rows = Math.ceil(n / cols);
  const batasAtas = Math.floor(rows * TEPI_OSD);
  const batasBawah = rows - 1 - Math.floor(rows * TEPI_OSD);
  for (let i = 0; i < n; i++) {
    skor[i] = skor[i] * (1 - LAJU_SKOR) + (mentah[i] ? LAJU_SKOR : 0);
    const y = Math.floor(i / cols);
    const ambang = y <= batasAtas || y >= batasBawah ? AMBANG_TAHAN_TEPI : AMBANG_TAHAN;
    if (inti[i]) {
      if (skor[i] < AMBANG_LEPAS) inti[i] = 0;
    } else if (skor[i] >= ambang) {
      inti[i] = 1;
    }
  }
  const pita = new Uint8Array(n);
  for (let i = 0; i < n; i++) {
    if (!inti[i]) continue;
    const x = i % cols, y = Math.floor(i / cols);
    if (y > batasAtas && y < batasBawah) continue;
    for (let dy = -1; dy <= 1; dy++) {
      const ny = y + dy;
      if (ny < 0 || ny >= rows) continue;
      for (let dx = -JANGKAU_PITA; dx <= JANGKAU_PITA; dx++) {
        const nx = x + dx;
        if (nx >= 0 && nx < cols) pita[ny * cols + nx] = 1;
      }
    }
  }
  for (let i = 0; i < n; i++) {
    if (inti[i]) { tertahan[i] = 1; continue; }
    if (pita[i] && skor[i] >= AMBANG_PITA) { tertahan[i] = 1; continue; }
    tertahan[i] = 0;
    if (skor[i] < AMBANG_TETANGGA) continue;
    const x = i % cols, y = Math.floor(i / cols);
    for (let dy = -1; dy <= 1 && !tertahan[i]; dy++) {
      for (let dx = -1; dx <= 1; dx++) {
        const nx = x + dx, ny = y + dy;
        if (nx < 0 || ny < 0 || nx >= cols || ny >= rows) continue;
        if (inti[ny * cols + nx]) { tertahan[i] = 1; break; }
      }
    }
  }
}

/** Keadaan kosong untuk sebuah kisi blok. */
export function buatKeadaanKedip(jumlahBlok) {
  return {
    skor: new Float32Array(jumlahBlok),
    inti: new Uint8Array(jumlahBlok),
    tertahan: new Uint8Array(jumlahBlok),
  };
}

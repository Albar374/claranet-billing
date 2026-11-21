/* MyAsistant — Ruang kantor agen: setiap agen AI adalah seorang karyawan di
 * mejanya sendiri, dalam ruangan tiga dimensi yang bisa diputar.
 *
 * Tiga dimensinya dari transform CSS, bukan WebGL. Seluruh perabot disusun
 * dari satu bentuk, yaitu kotak enam sisi, jadi meja, kursi, monitor, dan
 * badan orang memakai aturan ukuran yang sama. Kedalaman, perspektif, dan
 * urutan tumpuk diurus browser lewat preserve-3d, jadi tidak ada penyortiran
 * kedalaman manual yang bisa salah.
 *
 * Yang dibalik menghadap kamera hanya papan nama, karena ia tulisan.
 * Perabotnya tidak: itu memang geometri, dan membaliknya akan membuat meja
 * ikut berputar mengikuti kamera seperti stiker.
 *
 * Ruangannya aria-hidden. Yang dibaca pembaca layar adalah daftar teks di
 * bawahnya, yang memuat angka yang sama — jadi visualisasi ini tambahan, bukan
 * satu-satunya jalan ke informasinya.
 */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "knowledge") return;
  var W = window.WA, el = W.el, qs = W.qs;

  var host = qs("[data-astage]");
  if (!host) return;
  var world = qs("[data-astage-world]", host);
  var emptyEl = qs("[data-astage-empty]", host);
  var chatEl = qs("[data-astage-chat]", host);
  var feedEl = qs("[data-astage-feed]", host);
  var listEl = qs("[data-astage-list]");
  var countEl = qs("[data-astage-count]");
  var hintEl = qs("[data-astage-hint]", host);

  var S = {
    agents: [],
    aiReady: false,
    pods: [],
    yaw: -22, pitch: 19, zoom: 0.74,
    // Ruangan diam secara bawaan — tidak berputar sendiri. Tombol putar
    // (data-astage-spin) tetap bisa menyalakannya, dan geser/zoom/panah jalan
    // terus tanpa bergantung pada ini.
    spin: false,
    pickedID: null,
    chat: {},          // id agen -> daftar giliran, bertahan selama halaman terbuka
    act: {},           // id agen -> apa yang sedang dikerjakannya sekarang
    topik: [],         // topik yang sedang ramai, bahan obrolan agen
    obrolAI: [],       // obrolan yang disusun AI (otak LLM), bukan templat
    feed: [],          // baris obrolan ruangan untuk panel 2D di tengah
    denah: null,       // titik-titik tempat orang bisa berada
    raf: 0, last: 0
  };

  /* Geseran tegak supaya isi ruangan jatuh di tengah kartu. Angkanya
     setengah tinggi isi ruangan, dari lantai sampai papan nama tertinggi. */
  var SESUAI_TENGAH = 96;

  var kurangiGerak = false;
  try {
    kurangiGerak = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  } catch (e) { /* noop */ }
  if (kurangiGerak) S.spin = false;

  /* ---- panel obrolan 2D di tengah -------------------------------------- *
   * Dibuat di ruang LAYAR (2D), BUKAN di dalam dunia 3D, jadi ia tidak ikut
   * berputar/miring dan tidak pernah terbalik — selalu menghadap penonton.
   * Isinya umpan baris terakhir dari semua peserta: aktivitas agen, obrolan
   * antar-agen, dan arahan supervisor. */
  function pushFeed(nama, teks) {
    if (!feedEl) return;
    teks = String(teks || "").trim();
    if (!teks) return;
    var last = S.feed[S.feed.length - 1];
    if (last && last.nama === nama && last.teks === teks) return; // jangan ulang baris sama
    S.feed.push({ nama: nama || "", teks: teks });
    if (S.feed.length > 8) S.feed = S.feed.slice(-8);
    renderFeed();
  }

  function renderFeed() {
    if (!feedEl) return;
    feedEl.textContent = "";
    if (!S.feed.length) { feedEl.hidden = true; return; }
    feedEl.hidden = false;
    feedEl.appendChild(el("div.astage-feed-head", { text: "Obrolan ruangan" }));
    S.feed.forEach(function (f) {
      var sup = f.nama === "Supervisor";
      feedEl.appendChild(el("div.astage-feed-line" + (sup ? ".is-sup" : ""), null, [
        el("span.astage-feed-nama", { text: f.nama ? f.nama + ": " : "" }),
        el("span.astage-feed-teks", { text: f.teks })
      ]));
    });
  }

  /* ---- primitif: satu kotak enam sisi ---------------------------------- */

  /* Seluruh isi ruangan dibangun dari bentuk ini. Ukuran dan warna lewat
     variabel CSS supaya tidak ada angka yang ditulis dua kali, di sini maupun
     di stylesheet. Titik acuan kotak di tengahnya, lalu digeser; acuan di
     sudut membuat setiap perhitungan posisi harus ingat setengah ukuran. */
  function box(w, h, d, warna, x, y, z, kelas) {
    var b = el("div.ob" + (kelas ? "." + kelas : ""));
    b.style.setProperty("--w", w + "px");
    b.style.setProperty("--h", h + "px");
    b.style.setProperty("--d", d + "px");
    b.style.setProperty("--c", warna);
    b.style.transform = "translate3d(" + (x - w / 2) + "px," + (y - h / 2) + "px," + z + "px)";
    ["f-fr", "f-bk", "f-rt", "f-lf", "f-tp", "f-bt"].forEach(function (f) { b.appendChild(el("i." + f)); });
    return b;
  }

  /* grup menempatkan sekumpulan kotak pada satu titik dan satu arah hadap,
     sehingga perabot bisa ditulis sekali lalu dipasang menghadap ke mana pun. */
  function grup(x, z, hadap) {
    var g = el("div.og");
    g.style.transform = "translate3d(" + x + "px,0," + z + "px) rotateY(" + (hadap || 0) + "deg)";
    return g;
  }

  var C = {
    meja: "#a97b53", kakiMeja: "#6f5236", kursi: "#3f4a63", layar: "#1f2430",
    kulit: "#d9a57c", rambut: "#2e2b2a", celana: "#394150", sepatu: "#23262e",
    cpu: "#5b6372", sofa: "#4c5a7a", sofaDudukan: "#5d6d91", kayu: "#8a6240",
    kulkas: "#c9ced8", pantry: "#b9c0cc", galon: "#5fb6e8", daun: "#3f8f5f",
    pot: "#9c6b4a", papan: "#eef2f7", dinding: "#2a3040", pintu: "#7d6246",
    karpet: "#2f3647", kertas: "#e8edf5"
  };

  /* ---- perabot ---------------------------------------------------------- */

  function sofaTiga() {
    var g = el("div.og-isi");
    g.appendChild(box(190, 16, 72, C.sofaDudukan, 0, -40, 0));   // dudukan
    g.appendChild(box(190, 56, 16, C.sofa, 0, -66, -28));        // sandaran
    g.appendChild(box(18, 40, 72, C.sofa, -86, -52, 0));         // lengan kiri
    g.appendChild(box(18, 40, 72, C.sofa, 86, -52, 0));          // lengan kanan
    [-60, 0, 60].forEach(function (x) { g.appendChild(box(8, 32, 8, C.kayu, x, -16, 26)); });
    return g;
  }

  function mejaTamu() {
    var g = el("div.og-isi");
    g.appendChild(box(110, 8, 60, C.kayu, 0, -40, 0));
    [[-46, -22], [46, -22], [-46, 22], [46, 22]].forEach(function (p) {
      g.appendChild(box(7, 36, 7, C.kakiMeja, p[0], -18, p[1]));
    });
    g.appendChild(box(26, 4, 20, C.kertas, -18, -46, 0));        // majalah
    g.appendChild(box(14, 14, 14, C.daun, 30, -51, 0));          // tanaman kecil
    return g;
  }

  function televisi() {
    var g = el("div.og-isi");
    g.appendChild(box(120, 34, 36, C.cpu, 0, -17, 0));           // bufet
    g.appendChild(box(10, 16, 10, C.layar, 0, -42, 0));          // kaki
    var bing = box(150, 86, 6, C.layar, 0, -94, 0);
    bing.querySelector(".f-fr").appendChild(el("div.otv-kaca"));
    g.appendChild(bing);
    return g;
  }

  function kulkas() {
    var g = el("div.og-isi");
    g.appendChild(box(64, 150, 58, C.kulkas, 0, -75, 0));
    g.appendChild(box(4, 148, 2, C.cpu, 0, -75, 30));            // garis pintu
    g.appendChild(box(6, 26, 4, C.cpu, 20, -110, 31));           // gagang atas
    g.appendChild(box(6, 26, 4, C.cpu, 20, -44, 31));            // gagang bawah
    return g;
  }

  function galonAir() {
    var g = el("div.og-isi");
    g.appendChild(box(40, 76, 40, C.kulkas, 0, -38, 0));         // dispenser
    g.appendChild(box(34, 46, 34, C.galon, 0, -100, 0, "ogalon"));// galon
    g.appendChild(box(12, 8, 10, C.cpu, 0, -56, 20));            // keran
    return g;
  }

  function pantryMeja() {
    var g = el("div.og-isi");
    g.appendChild(box(220, 12, 60, C.pantry, 0, -84, 0));        // meja
    g.appendChild(box(216, 76, 56, C.cpu, 0, -44, 0));           // lemari bawah
    g.appendChild(box(70, 40, 50, C.pantry, -60, -110, -4));     // rak atas
    g.appendChild(box(26, 30, 22, C.layar, 46, -103, 0));        // mesin kopi
    g.appendChild(box(16, 18, 16, C.kertas, 80, -97, 0));        // gelas
    return g;
  }

  function toilet() {
    var g = el("div.og-isi");
    // Bilik, bukan ruangan: dua sekat dan satu pintu, supaya dari luar jelas
    // itu toilet tanpa perlu menutup pandangan ke dalam kantor.
    g.appendChild(box(10, 170, 110, C.dinding, -55, -85, 0));
    g.appendChild(box(10, 170, 110, C.dinding, 55, -85, 0));
    g.appendChild(box(120, 170, 10, C.dinding, 0, -85, -55));
    g.appendChild(box(96, 160, 8, C.pintu, 0, -80, 52));
    g.appendChild(box(10, 10, 6, C.cpu, 34, -80, 57));           // gagang
    g.appendChild(box(26, 26, 4, C.kertas, 0, -130, 57));        // papan tanda
    return g;
  }

  function papanTulis() {
    var g = el("div.og-isi");
    g.appendChild(box(230, 120, 8, C.papan, 0, -120, 0, "opapan"));
    g.appendChild(box(230, 8, 14, C.cpu, 0, -58, 2));            // rak spidol
    return g;
  }

  function tanaman(tinggi) {
    var g = el("div.og-isi");
    g.appendChild(box(34, 34, 34, C.pot, 0, -17, 0));
    g.appendChild(box(26, tinggi, 26, C.daun, 0, -34 - tinggi / 2, 0));
    return g;
  }

  function rakBuku() {
    var g = el("div.og-isi");
    g.appendChild(box(120, 150, 36, C.kayu, 0, -75, 0));
    [-40, -90, -140].forEach(function (y, i) {
      g.appendChild(box(110, 6, 30, C.kakiMeja, 0, y, 0));
      for (var k = -3; k <= 3; k++) {
        if ((k + i) % 2 === 0) g.appendChild(box(10, 34, 24, k % 2 ? C.sofa : C.daun, k * 14, y - 20, 0));
      }
    });
    return g;
  }

  function printer() {
    var g = el("div.og-isi");
    g.appendChild(box(84, 60, 60, C.cpu, 0, -30, 0));
    g.appendChild(box(70, 6, 46, C.kertas, 0, -62, 4));
    return g;
  }

  /* ---- meja kerja ------------------------------------------------------- */

  function mejaKerja() {
    var g = el("div.og-isi");
    g.appendChild(box(160, 10, 76, C.meja, 0, -72, 0));
    g.appendChild(box(10, 72, 72, C.kakiMeja, -72, -36, 0));
    g.appendChild(box(10, 72, 72, C.kakiMeja, 72, -36, 0));
    g.appendChild(box(48, 5, 28, C.cpu, 0, -77, -10));
    g.appendChild(box(9, 14, 9, C.cpu, 0, -86, -10));
    var bing = box(72, 38, 5, C.layar, 0, -110, -10);
    var glass = el("div.oscreen-glass");
    // Baris-baris seperti log/kode yang bergulir — hanya bergerak saat agennya
    // bekerja (digerakkan murni oleh kelas .is-kerja/.is-busy di CSS, tanpa JS).
    glass.appendChild(el("div.oscreen-lines"));
    bing.querySelector(".f-fr").appendChild(glass);
    g.appendChild(bing);
    g.appendChild(box(56, 3, 20, C.cpu, 0, -70, 16));            // papan ketik
    g.appendChild(box(14, 16, 14, C.kertas, 56, -80, 10));       // cangkir
    // Kursi kerja di sisi DEKAT penonton, bukan di seberang meja.
    //
    // Layar monitor menghadap penonton, jadi kursi di seberang berarti
    // karyawannya duduk menatap punggung layarnya sendiri. Dengan kursi di
    // sisi ini, ia benar-benar menghadap layarnya, dan layarnya tetap
    // terlihat dari kamera — yang penting karena kedipan layar itu penanda
    // status, bukan hiasan. Sandaran ada di sisi penonton supaya bentuk
    // kursinya tetap terbaca.
    g.appendChild(box(48, 6, 48, C.kursi, 0, -46, 66));
    g.appendChild(box(48, 56, 6, C.kursi, 0, -76, 88));
    g.appendChild(box(9, 44, 9, C.kursi, 0, -23, 66));
    g.appendChild(box(44, 5, 44, C.kursi, 0, -3, 66));
    return g;
  }

  /* ---- karakter --------------------------------------------------------- */

  /* Orang dibangun dengan kaki yang benar-benar berengsel di pinggul, bukan
     kotak yang ditempel. Itu syarat supaya ia bisa berjalan: animasi berputar
     pada pangkal paha, sementara posisi orangnya diatur JavaScript. Dua
     pembungkus dipakai untuk tiap anggota badan karena keduanya memakai
     transform, dan satu elemen hanya punya satu. */
  function anggota(x, y, z, kelas, isi) {
    var pos = el("div.oanggota" + (kelas ? "." + kelas : ""));
    pos.style.transform = "translate3d(" + x + "px," + y + "px," + z + "px)";
    var ayun = el("div.oayun");
    isi.forEach(function (b) { ayun.appendChild(b); });
    pos.appendChild(ayun);
    return pos;
  }

  function orang(a, i) {
    var baju = i % 3 === 0 ? "#4a6fa5" : (i % 3 === 1 ? "#5a8f6e" : "#8a5a7a");
    var root = el("div.oper", { "data-id": String(a.id) });
    var tubuh = el("div.oper-tubuh");

    // Kaki: paha berengsel di pinggul, sepatu menempel di ujungnya.
    tubuh.appendChild(anggota(-11, 0, 0, "okaki.is-kiri", [
      box(14, 48, 14, C.celana, 0, 24, 0), box(16, 8, 22, C.sepatu, 0, 48, 3)
    ]));
    tubuh.appendChild(anggota(11, 0, 0, "okaki.is-kanan", [
      box(14, 48, 14, C.celana, 0, 24, 0), box(16, 8, 22, C.sepatu, 0, 48, 3)
    ]));

    // Badan, lengan, kepala.
    tubuh.appendChild(box(44, 52, 26, baju, 0, -26, 0));
    tubuh.appendChild(anggota(-27, -46, 0, "olengan.is-kiri", [box(11, 44, 11, baju, 0, 22, 0)]));
    tubuh.appendChild(anggota(27, -46, 0, "olengan.is-kanan", [box(11, 44, 11, baju, 0, 22, 0)]));
    tubuh.appendChild(box(28, 28, 26, C.kulit, 0, -66, 0));
    tubuh.appendChild(box(30, 11, 28, C.rambut, 0, -79, 0));

    root.appendChild(tubuh);

    // Gelembung di atas kepala: apa yang sedang ia kerjakan atau tanyakan.
    var bub = el("div.obubble", { hidden: true });
    root.appendChild(bub);
    return { root: root, bubble: bub };
  }

  /* ---- denah ruangan ---------------------------------------------------- */

  /* Titik-titik tempat orang bisa berada. Dipisah dari perabotnya supaya
     posisi berdiri tidak ikut berubah setiap kali satu perabot digeser. */
  function denah(n) {
    var meja = [];
    for (var i = 0; i < n; i++) {
      var kol = i % 2, bar = Math.floor(i / 2);
      meja.push({ x: -330 + kol * 215, z: 210 - bar * 230 });
    }
    return {
      meja: meja,
      // Tempat yang didatangi kalau memang ada keperluannya. Tidak ada yang
      // didatangi secara acak.
      tempat: {
        papan:  { x: -120, z: -400, hadap: 0,   duduk: false },
        rak:    { x: 455,  z: 60,   hadap: 270, duduk: false },
        sofa:   { x: 335,  z: 250,  hadap: 180, duduk: true }
      },
      papan: { x: -120, z: -400, hadap: 0 }
    };
  }

  function bangunRuangan(n) {
    var D = denah(n);
    var room = el("div.oroom");
    room.appendChild(el("div.oplane.ofloor"));
    room.appendChild(el("div.oplane.okarpet"));

    function pasang(isi, x, z, hadap) {
      var g = grup(x, z, hadap);
      g.appendChild(isi);
      room.appendChild(g);
      return g;
    }

    // Area tamu di kanan depan.
    pasang(sofaTiga(), 335, 300, 180);
    pasang(mejaTamu(), 335, 180, 0);
    pasang(televisi(), 335, 40, 0);
    pasang(tanaman(70), 470, 300, 0);

    // Pantry di kanan belakang.
    pasang(pantryMeja(), 330, -320, 0);
    pasang(kulkas(), 470, -320, 0);
    pasang(galonAir(), 170, -330, 0);

    // Toilet di kiri belakang, papan tulis di tengah belakang.
    pasang(toilet(), -520, -330, 0);
    pasang(papanTulis(), D.papan.x, D.papan.z - 40, 0);

    // Perlengkapan kantor lain.
    pasang(rakBuku(), 500, 60, 270);
    pasang(printer(), -520, 60, 90);
    pasang(tanaman(90), -520, 250, 0);
    pasang(tanaman(60), 60, -120, 0);

    return { room: room, denah: D };
  }

  /* ---- membangun seluruh adegan ----------------------------------------- */

  /* Satu pod: meja + papan nama + orang pada titik (px,pz). i menentukan warna
     baju & tinggi papan nama. sup menandai SUPERVISOR: tampil beda, tidak
     pernah ngeluyur/ngobrol, dan tidak bisa diajak obrol dari daftar. */
  function buatPod(room, a, px, pz, i, hadap, sup) {
    var gm = grup(px, pz, 0);
    gm.appendChild(mejaKerja());
    var dot = el("span.astage-dot");
    var kerja = el("div.oname-kerja");
    var nama = el("div.oname", null, [
      el("div.oname-top", null, [dot, el("span.oname-name", { text: a.name || "Tanpa nama" })]),
      el("div.oname-sub", { text: sup ? "pengawas · eskalasi" : (a.model || "model belum diisi"), title: a.model || "" }),
      kerja,
      sup ? el("div.oname-meta") : el("div.oname-meta", null, [
        el("span", null, [el("b", { text: W.fmtNum(a.connected || 0) }), document.createTextNode(" perangkat")]),
        el("span", null, [el("b", { text: W.fmtNum(a.replies_24h || 0) }), document.createTextNode(" balasan")])
      ])
    ]);
    nama.dataset.y = String(-210 - (sup ? 0 : Math.floor(i / 2) * 22));
    gm.appendChild(nama);
    gm.appendChild(el("div.odesk-hit"));
    gm.classList.add("odesk");
    if (sup) gm.classList.add("is-supervisor");
    gm.dataset.id = String(a.id);
    if (!sup) gm.addEventListener("click", function (ev) { ev.stopPropagation(); pilih(a.id); });
    room.appendChild(gm);

    var o = orang(a, i);
    room.appendChild(o.root);

    var tk = {
      pod: gm, nama: nama, kerja: kerja, agent: a, orang: o.root, bubble: o.bubble,
      supervisor: !!sup,
      x: px, z: pz + 66, dir: hadap == null ? 180 : hadap, duduk: true,
      tujuan: null, pose: "meja",
      chatWith: null, chatUntil: 0,
      obrolCooldown: Date.now() + 6000 + Math.random() * 16000, obrolNext: 0, lastObrol: ""
    };
    S.pods.push(tk);
    taruhOrang(tk);
    setKerja(tk);
    return tk;
  }

  function build() {
    world.textContent = "";
    S.pods = [];
    // Supervisor dipisah dari agen biasa: ia tidak menempati kisi meja, dan
    // ruangan kosong dinilai dari jumlah AGEN, bukan dari ada/tidaknya pengawas.
    var reals = S.agents.filter(function (a) { return a && a.role !== "supervisor"; });
    var sup = null;
    S.agents.forEach(function (a) { if (a && a.role === "supervisor") sup = a; });

    emptyEl.hidden = reals.length > 0;
    hintEl.hidden = reals.length === 0;
    if (!reals.length) { render(); renderFeed(); return; }

    var hasil = bangunRuangan(reals.length);
    var room = hasil.room;
    S.denah = hasil.denah;

    reals.forEach(function (a, i) {
      buatPod(room, a, S.denah.meja[i].x, S.denah.meja[i].z, i, 180, false);
    });
    // Supervisor memantau dari depan-tengah ruangan, menghadap tim.
    if (sup) buatPod(room, sup, 130, -300, 0, 0, true);

    world.appendChild(room);
    render();
    renderFeed();
  }

  /* ---- gerak ------------------------------------------------------------ */

  var LAJU = 95;            // piksel per detik, kecepatan jalan kaki

  function taruhOrang(tk) {
    tk.orang.style.transform =
      "translate3d(" + tk.x.toFixed(1) + "px,0," + tk.z.toFixed(1) + "px) rotateY(" + tk.dir.toFixed(1) + "deg)";
    tk.orang.classList.toggle("is-duduk", !!tk.duduk);
    tk.orang.classList.toggle("is-jalan", !!tk.tujuan);
  }

  function kursiSendiri(tk, i) {
    var m = S.denah.meja[i];
    // hadap 180 berarti menghadap ke dalam ruangan, yaitu ke arah mejanya.
    return { x: m.x, z: m.z + 66, hadap: 180, duduk: true, pose: "meja" };
  }

  /* ---- ngobrol antar-agen saat menganggur ------------------------------ */

  /* Saat tidak ada pekerjaan, sesekali seorang agen meninggalkan mejanya,
     mendatangi rekan yang juga sedang santai, dan mereka mengobrol sebentar
     lalu kembali. Dijaga agar tidak kacau: satu obrolan baru per bingkai,
     pakai jeda (cooldown), tidak pernah mengganggu agen yang sedang bekerja,
     dan kalau hanya ada satu agen tidak ada yang ngeluyur. */

  var OBROL = [
    "lagi santai nih", "rame juga ya hari ini", "udah makan belum?",
    "ngopi dulu lah", "sinyal aman semua?", "nanti lanjut lagi ya",
    "capek juga ya seharian", "tadi ada gangguan di blok C", "semangat terus bro",
    "jaringan lancar hari ini", "istirahat bentar yuk"
  ];

  function podById(id) {
    for (var i = 0; i < S.pods.length; i++) if (S.pods[i].agent.id === id) return S.pods[i];
    return null;
  }
  function indexById(id) {
    for (var i = 0; i < S.pods.length; i++) if (S.pods[i].agent.id === id) return i;
    return -1;
  }
  function namaDepan(s) { return String(s || "").trim().split(/\s+/)[0] || "rekan"; }

  // Menganggur = tidak sedang mengerjakan apa pun (kind kosong/"diam").
  function menganggur(tk) {
    var st = S.act[tk.agent.id];
    return !(st && st.kind && st.kind !== "diam");
  }
  // Ada rekan yang sedang berdiri mengunjungi agen ini untuk ngobrol.
  function adaPengunjung(id) {
    return S.pods.some(function (p) {
      return p.chatWith === id && p.pose === "ngobrol" && !p.tujuan;
    });
  }
  function sedangNgobrol(tk) {
    return tk.chatWith != null || adaPengunjung(tk.agent.id);
  }

  // Ada "keperluan" untuk ngobrol = setidaknya satu AGEN (bukan supervisor)
  // sedang mengerjakan sesuatu. Kalau ruangan benar-benar sepi, tidak ada yang
  // ngeluyur dan tidak ada obrolan.
  function adaKesibukan() {
    return S.pods.some(function (p) {
      if (p.supervisor) return false;
      var st = S.act[p.agent.id];
      return st && st.kind && st.kind !== "diam";
    });
  }

  // Satu baris obrolan. Sumber utamanya OTAK AI: kalimat yang disusun LLM dari
  // keadaan nyata (apa yang sedang dikerjakan + topik ramai), diambil dari kolam
  // S.obrolAI yang diisi /api/agents/chatter — jadi tidak lagi dari templat.
  // Kadang diselingi "kesadaran" langsung ke tugas rekan yang sibuk. Kalau AI
  // belum siap / kolam kosong, jatuh ke kalimat cadangan supaya ruangan tidak
  // pernah bisu. Tidak mengulang baris yang sama berturut-turut.
  var obrolPutar = 0;
  function dariKolamAI() {
    if (!S.obrolAI.length) return "";
    return S.obrolAI[(obrolPutar++) % S.obrolAI.length];
  }
  function cadanganObrol() {
    if (S.topik.length) {
      var t = S.topik[(obrolPutar++) % S.topik.length];
      return ["banyak soal " + t + " hari ini ya", "topik " + t + " lagi rame",
        "pelanggan pada ngeluh " + t + " nih", "gimana " + t + ", aman?"][Math.floor(Math.random() * 4)];
    }
    return OBROL[Math.floor(Math.random() * OBROL.length)];
  }
  function barisObrol(tk) {
    var line;
    var sibuk = S.pods.filter(function (p) {
      if (p.supervisor) return false;
      var st = S.act[p.agent.id];
      return st && st.kind && st.kind !== "diam" && st.label;
    });
    // Sesekali kesadaran langsung ke rekan yang sibuk (data live, spesifik).
    if (sibuk.length && Math.random() < 0.35) {
      var p = sibuk[Math.floor(Math.random() * sibuk.length)];
      line = "si " + namaDepan(p.agent.name) + " lagi " + S.act[p.agent.id].label;
    } else {
      line = dariKolamAI() || cadanganObrol();
    }
    if (tk && line === tk.lastObrol) {
      line = dariKolamAI() || cadanganObrol();
    }
    if (tk) tk.lastObrol = line;
    return line;
  }

  function tulisGelembungObrol(tk, now) {
    if (now < (tk.obrolNext || 0)) return;
    tk.obrolNext = now + 3500 + Math.random() * 2500;
    var line = barisObrol(tk);
    tk.bubble.textContent = "";
    tk.bubble.appendChild(el("span.obubble-aksi", { text: line }));
    tk.bubble.hidden = false;
    tk.bubble.classList.add("is-ngobrol");
    tk.bubble.classList.remove("is-tanya", "is-hasil", "is-masuk", "is-keluar");
    pushFeed(namaDepan(tk.agent.name), line);
  }

  function mungkinMulaiObrol(now) {
    // Hanya ngobrol kalau ada keperluan: minimal dua agen DAN ada yang sibuk.
    // Ruangan yang benar-benar sepi tetap tenang.
    if (S.pods.length < 2 || !adaKesibukan()) return;
    for (var i = 0; i < S.pods.length; i++) {
      var tk = S.pods[i];
      if (tk.supervisor) continue;
      if (tk.chatWith != null || tk.tujuan || tk.pose !== "meja") continue;
      if (!menganggur(tk) || now < (tk.obrolCooldown || 0)) continue;
      if (Math.random() > 0.012) continue;     // jarang, supaya ruangan tenang
      var kand = [];
      for (var j = 0; j < S.pods.length; j++) {
        var p = S.pods[j];
        if (p === tk || p.supervisor || p.chatWith != null || p.tujuan) continue;
        if (!menganggur(p) || adaPengunjung(p.agent.id)) continue;
        kand.push(p);
      }
      if (!kand.length) continue;
      var partner = kand[Math.floor(Math.random() * kand.length)];
      tk.chatWith = partner.agent.id;
      tk.chatUntil = now + 10000 + Math.random() * 10000;
      tk.obrolNext = 0;
      break;                                    // satu obrolan baru per bingkai
    }
  }

  function kelolaObrol(now) {
    // Akhiri obrolan yang sudah waktunya, atau yang salah satunya jadi sibuk.
    S.pods.forEach(function (tk) {
      if (tk.chatWith == null) return;
      var partner = podById(tk.chatWith);
      if (!menganggur(tk) || !partner || !menganggur(partner) || now > tk.chatUntil) {
        tk.chatWith = null;
        tk.obrolCooldown = now + 9000 + Math.random() * 13000;
        setKerja(tk);
        if (partner) setKerja(partner);
      }
    });
    mungkinMulaiObrol(now);
    // Gelembung obrolan untuk pasangan yang sudah berdiri bersama.
    S.pods.forEach(function (tk) {
      if (tk.chatWith == null || tk.pose !== "ngobrol" || tk.tujuan) return;
      tulisGelembungObrol(tk, now);
      var partner = podById(tk.chatWith);
      if (partner) tulisGelembungObrol(partner, now);
    });
  }

  /* Ke mana seorang agen seharusnya berada, dari apa yang sedang ia kerjakan.
     Inilah satu-satunya tempat keadaan nyata diterjemahkan menjadi tempat:
     geraknya mengikuti pekerjaannya, bukan sebaliknya. */
  function tujuanDari(tk, i) {
    // Supervisor tidak pernah ngeluyur: ia memantau dari tempatnya.
    if (tk.supervisor) return null;
    var st = S.act[tk.agent.id];
    var kind = st && st.kind;
    if (kind === "tanya_rekan" && st.detail) {
      // Mendatangi meja rekan yang ditanya, lalu berdiri di sampingnya.
      for (var j = 0; j < S.pods.length; j++) {
        if (S.pods[j].agent.name === st.detail) {
          var m = S.denah.meja[j];
          return { x: m.x + 125, z: m.z + 50, hadap: 270, duduk: false, pose: "tamu" };
        }
      }
    }
    if (kind === "belajar") {
      return { x: S.denah.papan.x, z: S.denah.papan.z, hadap: 0, duduk: false, pose: "papan" };
    }
    if (kind && kind !== "diam") return kursiSendiri(tk, i);

    // Menganggur tapi sedang mendatangi rekan untuk ngobrol: berdiri di sisi
    // meja rekan itu, memakai geometri yang sama dengan langkah bertanya.
    if (tk.chatWith != null) {
      var pj = indexById(tk.chatWith);
      if (pj >= 0) {
        var mm = S.denah.meja[pj];
        return { x: mm.x + 125, z: mm.z + 50, hadap: 270, duduk: false, pose: "ngobrol" };
      }
    }

    // Tidak ada pekerjaan: kembali ke meja dan diam di sana.
    //
    // Sebelumnya agen yang menganggur berkeliling ke sofa dan pantry secara
    // acak. Itu terlihat ramai tapi menyesatkan: mata operator tertarik ke
    // gerakan, dan gerakan yang tidak berarti apa-apa melatihnya untuk
    // mengabaikan gerakan yang berarti. Sekarang ia hanya berjalan kalau ada
    // keperluan, dan menganggur berarti duduk.
    if (tk.pose !== "meja") return kursiSendiri(tk, i);
    return null;
  }

  function majukan(tk, dt) {
    if (!tk.tujuan) return;
    var t = tk.tujuan;
    var dx = t.x - tk.x, dz = t.z - tk.z;
    var jarak = Math.sqrt(dx * dx + dz * dz);
    if (jarak < 3) {
      tk.x = t.x; tk.z = t.z; tk.dir = t.hadap;
      tk.duduk = !!t.duduk; tk.pose = t.pose;
      tk.tujuan = null;
      taruhOrang(tk);
      return;
    }
    var langkah = Math.min(jarak, LAJU * dt);
    tk.x += dx / jarak * langkah;
    tk.z += dz / jarak * langkah;
    // Menghadap ke arah jalan. atan2 memakai sumbu layar: x ke kanan, z ke
    // arah penonton, dan rotateY nol berarti menghadap penonton.
    tk.dir = Math.atan2(dx, dz) * 180 / Math.PI;
    tk.duduk = false;
    taruhOrang(tk);
  }

  function aturGerak(dt) {
    kelolaObrol(Date.now());
    S.pods.forEach(function (tk, i) {
      if (!tk.tujuan) {
        var t = tujuanDari(tk, i);
        if (t && (Math.abs(t.x - tk.x) > 4 || Math.abs(t.z - tk.z) > 4)) {
          tk.tujuan = t;
          tk.duduk = false;
        } else if (t) {
          tk.dir = t.hadap; tk.duduk = !!t.duduk; tk.pose = t.pose;
          taruhOrang(tk);
        }
      }
      majukan(tk, dt);
    });
  }

  /* ---- keadaan kerja ---------------------------------------------------- */

  function setKerja(tk) {
    var st = S.act[tk.agent.id];
    var hidup = st && st.kind && st.kind !== "diam";
    tk.kerja.textContent = hidup ? st.label : "";
    tk.kerja.hidden = !hidup;
    tk.pod.classList.toggle("is-kerja", !!hidup);
    tk.pod.classList.toggle("is-tanya", !!(st && st.kind === "tanya_rekan"));
    // Gelembung di atas kepala mengikuti orangnya, bukan mejanya. Isinya dua
    // bagian: apa yang sedang dikerjakan, dan — untuk pesan masuk dan keluar
    // — kutipan pesannya. Label saja tidak cukup: "membalas Budi" tidak
    // memberi tahu apa yang dibalas.
    if (hidup) {
      tk.bubble.textContent = "";
      tk.bubble.hidden = false;
      tk.bubble.appendChild(el("span.obubble-aksi", { text: st.label }));
      if (st.text) {
        tk.bubble.appendChild(el("span.obubble-teks", {
          text: (st.kind === "mengirim" ? "\u201c" : "\u201c") + st.text + "\u201d"
        }));
      }
      tk.bubble.classList.remove("is-ngobrol");
    } else if (!sedangNgobrol(tk)) {
      // Menganggur dan tidak sedang ngobrol: gelembung kosong. Saat ngobrol,
      // gelembungnya diurus kelolaObrol, jadi jangan disembunyikan di sini.
      tk.bubble.textContent = "";
      tk.bubble.hidden = true;
      tk.bubble.classList.remove("is-ngobrol");
    }
    tk.bubble.classList.toggle("is-tanya", !!(st && st.kind === "tanya_rekan"));
    tk.bubble.classList.toggle("is-hasil", !!(st && st.kind === "hasil"));
    tk.bubble.classList.toggle("is-masuk", !!(st && st.kind === "membaca" && st.text));
    tk.bubble.classList.toggle("is-keluar", !!(st && st.kind === "mengirim" && st.text));
  }

  function kelas(pod, a) {
    pod.classList.toggle("is-off", a.enabled === false);
    pod.classList.toggle("is-busy", !!a.busy && a.enabled !== false);
    pod.classList.toggle("is-idle", !a.busy && a.enabled !== false);
    pod.classList.toggle("is-pick", S.pickedID === a.id);
  }

  /* ---- kamera ----------------------------------------------------------- */

  function render() {
    world.style.transform =
      "translateY(" + SESUAI_TENGAH + "px) translateZ(" + (-120 * (1 / S.zoom)) + "px) rotateX(" +
      (-S.pitch) + "deg) rotateY(" + S.yaw + "deg) scale(" + S.zoom + ")";
    var balik = " rotateY(" + (-S.yaw) + "deg) rotateX(" + S.pitch + "deg)";
    S.pods.forEach(function (p) {
      // Papan nama digantung di meja (hadap tetap), cukup dibalik kamera.
      p.nama.style.transform = "translate3d(0," + (p.nama.dataset.y || -210) + "px,-10px)" + balik;
      // Gelembung menempel di orangnya yang ikut berputar (rotateY(dir)), jadi
      // pembalikannya harus MENIADAKAN dir ITU JUGA — kalau tidak, saat orangnya
      // menghadap arah lain (mis. duduk dir=180) tulisannya ikut terbalik. Maka
      // ditambah -dir di sini supaya selalu tegak menghadap penonton.
      p.bubble.style.transform = "translate3d(0,-150px,0) rotateY(" +
        (-(S.yaw + (p.dir || 0))) + "deg) rotateX(" + S.pitch + "deg)";
    });
  }

  function tick(ts) {
    S.raf = 0;
    var dt = S.last ? Math.min(0.064, (ts - S.last) / 1000) : 0.016;
    S.last = ts;
    if (!document.hidden) {
      if (S.spin) S.yaw = (S.yaw + dt * 4) % 360;
      if (!kurangiGerak) aturGerak(dt);
      // Digambar ulang tiap bingkai supaya gelembung mengikuti orang yang
      // bergerak dan tetap tegak menghadap penonton, bukan hanya saat kamera
      // digeser.
      render();
    }
    loop();
  }
  function loop() { if (!S.raf) S.raf = requestAnimationFrame(tick); }

  /* ---- orbit, zoom, layar penuh ---------------------------------------- */

  var drag = null;
  host.addEventListener("pointerdown", function (ev) {
    if (ev.target.closest("[data-astage-chat]")) return;
    drag = { x: ev.clientX, y: ev.clientY, yaw: S.yaw, pitch: S.pitch, moved: false };
    host.classList.add("is-drag");
    try { host.setPointerCapture(ev.pointerId); } catch (e) { /* noop */ }
  });
  host.addEventListener("pointermove", function (ev) {
    if (!drag) return;
    var dx = ev.clientX - drag.x, dy = ev.clientY - drag.y;
    if (Math.abs(dx) + Math.abs(dy) > 3) drag.moved = true;
    S.yaw = drag.yaw + dx * 0.4;
    // Kemiringan dibatasi: melewati tegak lurus membuat lantai terlihat dari
    // bawah dan panggungnya kehilangan acuan atas-bawah.
    // Dibatasi supaya kamera tetap di dalam ruangan: terlalu rendah
    // menembus lantai, terlalu tinggi menatap dari atas tembok.
    S.pitch = Math.max(2, Math.min(48, drag.pitch + dy * 0.3));
    render();
  });
  function lepas() { if (drag) { host.classList.remove("is-drag"); drag = null; } }
  host.addEventListener("pointerup", lepas);
  host.addEventListener("pointercancel", lepas);

  host.addEventListener("wheel", function (ev) {
    if (ev.target.closest("[data-astage-chat]")) return;
    ev.preventDefault();
    S.zoom = Math.max(0.28, Math.min(1.6, S.zoom * (ev.deltaY > 0 ? 0.93 : 1.07)));
    render();
  }, { passive: false });

  // Papan tuts: panggung bisa diputar tanpa tetikus sama sekali.
  host.addEventListener("keydown", function (ev) {
    var step = ev.shiftKey ? 12 : 4;
    switch (ev.key) {
      case "ArrowLeft":  S.yaw -= step; break;
      case "ArrowRight": S.yaw += step; break;
      case "ArrowUp":    S.pitch = Math.min(48, S.pitch + step); break;
      case "ArrowDown":  S.pitch = Math.max(2, S.pitch - step); break;
      case "Escape":     if (S.pickedID) { tutupChat(); return; } return;
      default: return;
    }
    ev.preventDefault();
    render();
  });

  var spinBtn = qs("[data-astage-spin]");
  if (spinBtn) {
    spinBtn.setAttribute("aria-pressed", S.spin ? "true" : "false");
    spinBtn.addEventListener("click", function () {
      S.spin = !S.spin;
      spinBtn.setAttribute("aria-pressed", S.spin ? "true" : "false");
      if (S.spin) loop();
    });
  }

  var fullBtn = qs("[data-astage-full]");
  if (fullBtn) {
    fullBtn.addEventListener("click", function () {
      var on = !host.classList.contains("is-full");
      host.classList.toggle("is-full", on);
      fullBtn.setAttribute("aria-pressed", on ? "true" : "false");
      // Layar penuh di sini CSS, bukan Fullscreen API: elemennya tetap di
      // dalam dokumen, jadi panel obrolan, fokus papan tuts, dan modal
      // aplikasi tetap bekerja seperti biasa.
      document.body.style.overflow = on ? "hidden" : "";
      if (on) host.focus();
      render();
    });
  }
  document.addEventListener("keydown", function (ev) {
    if (ev.key === "Escape" && host.classList.contains("is-full") && !S.pickedID) {
      host.classList.remove("is-full");
      if (fullBtn) fullBtn.setAttribute("aria-pressed", "false");
      document.body.style.overflow = "";
      render();
    }
  });

  /* ---- daftar teks ----------------------------------------------------- */

  function renderList() {
    listEl.textContent = "";
    // Supervisor bukan "agen" yang bisa diajak ngobrol dari daftar, jadi tidak
    // ikut dihitung maupun ditampilkan di sini.
    var daftar = S.agents.filter(function (a) { return a && a.role !== "supervisor"; });
    if (countEl) countEl.textContent = W.fmtNum(daftar.length) + " agen";
    daftar.forEach(function (a) {
      var st = S.act[a.id];
      var status;
      if (a.enabled === false) status = "nonaktif";
      else if (st && st.kind && st.kind !== "diam") status = st.label;
      else status = a.busy ? "baru saja membalas" : "siap";
      var li = el("li", null, [
        el("span.astage-dot" + (a.enabled === false ? "" : (a.busy ? ".is-on" : ""))),
        el("span.astage-list-name", { text: (a.name || "Tanpa nama") + " · " + status }),
        el("span.astage-list-num", {
          text: W.fmtNum(a.connected || 0) + " perangkat tersambung, " +
                W.fmtNum(a.replies_24h || 0) + " balasan 24 jam"
        }),
        el("button.btn.btn-sm", { type: "button", text: "Obrol" })
      ]);
      li.querySelector("button").addEventListener("click", function () { pilih(a.id); });
      listEl.appendChild(li);
    });
  }

  /* ---- obrolan dengan satu agen ---------------------------------------- */

  function agentByID(id) {
    for (var i = 0; i < S.agents.length; i++) if (S.agents[i].id === id) return S.agents[i];
    return null;
  }

  function tutupChat() {
    S.pickedID = null;
    chatEl.hidden = true;
    chatEl.textContent = "";
    S.pods.forEach(function (p) { kelas(p.pod, p.agent); });
  }

  function pilih(id) {
    var a = agentByID(id);
    if (!a) return;
    S.pickedID = id;
    S.pods.forEach(function (p) { kelas(p.pod, p.agent); });
    bukaChat(a);
  }

  function bukaChat(a) {
    chatEl.textContent = "";
    chatEl.hidden = false;

    var tutup = el("button.btn-icon.btn-icon-sm", { type: "button", "aria-label": "Tutup obrolan", html: W.icon("x") });
    tutup.addEventListener("click", tutupChat);
    chatEl.appendChild(el("div.astage-chat-head", null, [
      el("span.astage-dot" + (a.busy ? ".is-on" : "")),
      el("div", null, [
        el("strong", { text: a.name || "Tanpa nama" }),
        el("small", { text: " " + (a.model || "model belum diisi") })
      ]),
      tutup
    ]));

    var log = el("div.astage-chat-log", { role: "log", "aria-live": "polite" });
    chatEl.appendChild(log);

    var turns = S.chat[a.id] || (S.chat[a.id] = []);
    turns.forEach(function (t) { tulis(log, t.role, t.text); });

    if (!a.system_prompt) {
      chatEl.appendChild(el("p.astage-note", {
        text: "Agen ini belum punya instruksi sistem, jadi jawabannya belum mencerminkan persona apa pun. Isi dulu di menu Agen AI."
      }));
    }
    if (!S.aiReady) {
      chatEl.appendChild(el("p.astage-note", { text: "AI belum dikonfigurasi. Isi API key di Pengaturan dulu." }));
      return;
    }
    if (a.enabled === false) {
      chatEl.appendChild(el("p.astage-note", { text: "Agen ini nonaktif. Aktifkan dulu di menu Agen AI." }));
      return;
    }

    var input = el("input.input", { type: "text", placeholder: "Tulis pesan ke " + (a.name || "agen") + "…", "aria-label": "Pesan untuk agen" });
    var kirim = el("button.btn.btn-primary.btn-sm", { type: "button", html: W.icon("send") });
    var form = el("form.astage-chat-form", null, [input, kirim]);
    chatEl.appendChild(form);
    chatEl.appendChild(el("p.astage-note", {
      text: "Percakapan ini hanya di dashboard. Tidak ada pesan WhatsApp yang terkirim ke siapa pun."
    }));

    form.addEventListener("submit", function (ev) {
      ev.preventDefault();
      var text = input.value.trim();
      if (!text) return;
      input.value = "";
      turns.push({ role: "user", text: text });
      tulis(log, "user", text);
      var undo = W.busy(kirim, "");
      // Riwayat yang dikirim TIDAK memuat giliran terakhir; itu dikirim
      // terpisah sebagai `message` supaya server tidak perlu menebak mana
      // yang baru.
      W.api("POST", "/api/agents/" + a.id + "/chat", {
        message: text,
        history: turns.slice(0, -1).map(function (t) { return { role: t.role, text: t.text }; })
      }).then(function (res) {
        var reply = (res && res.reply) || "(agen tidak mengirim apa pun)";
        turns.push({ role: "assistant", text: reply });
        tulis(log, "assistant", reply);
      }).catch(function (e) {
        tulis(log, "error", e.message);
      }).then(function () {
        undo();
        input.focus();
      });
    });
    input.focus();
  }

  function tulis(log, role, text) {
    var cls = role === "user" ? ".is-me" : (role === "error" ? ".is-err" : ".is-them");
    log.appendChild(el("div.astage-msg" + cls, { text: text }));
    log.scrollTop = log.scrollHeight;
  }

  /* ---- muat & segarkan ------------------------------------------------- */

  /* Agen nonaktif tidak muncul di ruang kantor sama sekali — ruangan hanya
     menampilkan agen yang sedang bertugas. Pengaturannya tetap ada di menu
     Agen AI; yang hilang cuma kehadirannya di panggung. */
  function aktifSaja(list) {
    return (Array.isArray(list) ? list : []).filter(function (a) {
      return a && a.enabled !== false;
    });
  }

  // Seed panel obrolan dari aktivitas yang sedang berlangsung, supaya halaman
  // yang baru dibuka tidak kosong sampai siaran berikutnya datang.
  function seedFeed() {
    S.feed = [];
    S.agents.forEach(function (a) {
      var st = S.act[a.id];
      if (st && st.kind && st.kind !== "diam" && st.label) {
        pushFeed(a.role === "supervisor" ? "Supervisor" : namaDepan(a.name), st.label);
      }
    });
  }

  // Ambil kolam obrolan dari otak AI. Diam-diam: kalau gagal/kosong, kolam lama
  // (atau kalimat cadangan) tetap dipakai, jadi ruangan tak pernah rusak. Server
  // meng-cache beberapa menit, jadi aman dipanggil berkala.
  function ambilObrolAI() {
    W.api("GET", "/api/agents/chatter").then(function (res) {
      var lines = (res && Array.isArray(res.lines)) ? res.lines : [];
      if (lines.length) S.obrolAI = lines;
    }).catch(function () { /* diam: pakai kolam lama / cadangan */ });
  }

  function load() {
    return W.api("GET", "/api/agents/stage").then(function (res) {
      S.agents = aktifSaja(res && res.agents);
      S.aiReady = !!(res && res.ai_ready);
      S.act = (res && res.activity) || {};
      S.topik = (res && Array.isArray(res.topik)) ? res.topik : [];
      build();
      seedFeed();
      renderList();
      loop();
      ambilObrolAI();
    }).catch(function (e) {
      emptyEl.hidden = false;
      emptyEl.textContent = "";
      emptyEl.appendChild(W.errorState(e.message, load));
    });
  }

  // Balasan bot mengubah angka di panggung, jadi panggung ikut disegarkan —
  // dengan jeda, supaya satu percakapan ramai tidak memanggil API tiap pesan.
  var segarkan = W.debounce(function () {
    W.api("GET", "/api/agents/stage").then(function (res) {
      if (!res || !Array.isArray(res.agents)) return;
      S.agents = aktifSaja(res.agents);
      S.aiReady = !!res.ai_ready;
      S.act = res.activity || {};
      S.topik = Array.isArray(res.topik) ? res.topik : [];
      // Pod tidak dibangun ulang kalau jumlah dan urutannya sama: membangun
      // ulang akan mengedipkan seluruh panggung dan menutup panel obrolan.
      var sama = S.pods.length === S.agents.length && S.pods.every(function (p, i) {
        return p.agent.id === S.agents[i].id;
      });
      if (!sama) { build(); renderList(); return; }
      S.pods.forEach(function (p, i) {
        p.agent = S.agents[i];
        kelas(p.pod, p.agent);
        setKerja(p);
        var meta = p.nama.querySelectorAll(".oname-meta b");
        if (meta.length === 2) {
          meta[0].textContent = W.fmtNum(p.agent.connected || 0);
          meta[1].textContent = W.fmtNum(p.agent.replies_24h || 0);
        }
      });
      renderList();
    }).catch(function () { /* diam: panggung yang basi lebih baik dari toast beruntun */ });
  }, 4000);

  W.onEvent("message", segarkan);
  W.onEvent("device", segarkan);
  /* Keadaan kerja datang sebagai siaran tersendiri dan diterapkan langsung,
     tanpa memanggil API: inilah yang membuat ruangan terasa hidup, dan
     memanggil API tiap langkah akan berarti beberapa panggilan per balasan. */
  W.onEvent("agent", function (st) {
    if (!st || !st.agent_id) return;
    S.act[st.agent_id] = st;
    for (var i = 0; i < S.pods.length; i++) {
      if (S.pods[i].agent.id === st.agent_id) { setKerja(S.pods[i]); break; }
    }
    // Umpan ke panel 2D di tengah: aktivitas nyata + arahan supervisor.
    if (st.kind && st.kind !== "diam" && st.label) {
      pushFeed(st.agent_id < 0 ? "Supervisor" : namaDepan(st.agent || ""), st.label);
    }
    renderList();
  });

  document.addEventListener("visibilitychange", function () { if (!document.hidden) loop(); });
  // Segarkan kolam obrolan AI berkala (server-nya meng-cache, jadi murah). Hanya
  // saat tab terlihat, supaya tab yang tersembunyi tidak memanggil apa pun.
  setInterval(function () { if (!document.hidden) ambilObrolAI(); }, 180000);
  load();
})();

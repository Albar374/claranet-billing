/* MyAsistant — Knowledge: what the bot learned from past conversations.
 *
 * The page has one job beyond showing numbers: make reviewing cheap. An entry
 * nobody reads is an entry nobody trusts, so every draft shows its evidence —
 * the quote it came from — right next to the two buttons that decide its fate.
 */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "knowledge") return;
  var W = window.WA, el = W.el, qs = W.qs, qsa = W.qsa;

  var S = { stats: null, list: [], all: [], status: "draft", kind: "", flags: {}, every: 24, next: null };

  var KIND = {
    faq: ["Pertanyaan berulang", "badge-info"],
    kesalahan: ["Kesalahan yang dipelajari", "badge-warning"],
    istilah: ["Istilah lokal", "badge-outline"],
    pola: ["Pola layanan", "badge-violet"],
    alur: ["Alur sistem", "badge-success"]
  };
  var STATUS = {
    draft: ["Menunggu review", "badge-warning"],
    approved: ["Disetujui", "badge-success"],
    rejected: ["Ditolak", "badge-outline"]
  };

  /* ---------------------------------------------------------------- charts */

  function svgEl(name, attrs) {
    var n = document.createElementNS("http://www.w3.org/2000/svg", name);
    if (attrs) Object.keys(attrs).forEach(function (k) { n.setAttribute(k, attrs[k]); });
    return n;
  }

  /* One series, one colour: entries added per day. The dashboard's chart does
     two series with an axis and a tooltip; borrowing that machinery for a
     single series would be more code than the picture is worth. */
  function growthChart(host, rows) {
    host.textContent = "";
    if (!rows || !rows.length) {
      host.appendChild(W.emptyState("Belum ada pengetahuan", "Tekan “Pelajari sekarang” untuk membaca percakapan yang sudah ada."));
      return;
    }
    var w = Math.max(320, host.clientWidth || 560), h = 180;
    var pad = { t: 10, r: 8, b: 22, l: 26 };
    var iw = w - pad.l - pad.r, ih = h - pad.t - pad.b;
    var max = rows.reduce(function (m, r) { return Math.max(m, r.count || 0); }, 0) || 1;
    var slot = iw / rows.length;
    var bw = Math.max(2, Math.min(14, slot - 3));
    var s = svgEl("svg", {
      "class": "chart", viewBox: "0 0 " + w + " " + h, width: "100%", height: h,
      role: "img", "aria-label": "Grafik pengetahuan baru per hari"
    });
    for (var i = 0; i <= 2; i++) {
      var y = pad.t + ih - (ih * i / 2);
      s.appendChild(svgEl("line", { "class": "grid-line", x1: pad.l, x2: w - pad.r, y1: y, y2: y }));
      var t = svgEl("text", { x: pad.l - 6, y: y + 3.5, "text-anchor": "end" });
      t.textContent = W.fmtNum(Math.round(max * i / 2));
      s.appendChild(t);
    }
    rows.forEach(function (r, idx) {
      var v = r.count || 0;
      var bh = v ? Math.max(2, (v / max) * ih) : 0;
      var cx = pad.l + slot * idx + slot / 2;
      if (bh) {
        s.appendChild(svgEl("rect", {
          "class": "bar", x: cx - bw / 2, y: pad.t + ih - bh, width: bw, height: bh,
          rx: Math.min(3, bw / 2), fill: "var(--accent)"
        }));
      }
      /* Only a few dates get a label, or they overlap into a grey smear. */
      var step = rows.length > 20 ? 7 : rows.length > 10 ? 3 : 1;
      if (idx % step === 0) {
        var lab = svgEl("text", { x: cx, y: h - 6, "text-anchor": "middle" });
        lab.textContent = (r.day || "").slice(8) + "/" + (r.day || "").slice(5, 7);
        s.appendChild(lab);
      }
    });
    host.appendChild(s);
  }

  function bars(host, list, labeller) {
    host.textContent = "";
    if (!list || !list.length) {
      host.appendChild(el("p.dim.small", { text: "Belum ada data." }));
      return;
    }
    var max = list.reduce(function (m, s) { return Math.max(m, s.percent || 0); }, 0) || 1;
    list.forEach(function (row) {
      var fill = el("div.hbar-fill");
      fill.style.setProperty("--w", Math.round((row.percent || 0) / max * 100) + "%");
      host.appendChild(el("div.hbar-row", null, [
        el("span.truncate", { text: labeller ? labeller(row.label) : row.label, title: row.label }),
        el("div.hbar-track", null, [fill]),
        el("span.num.small", { text: W.fmtNum(row.count) + " (" + (row.percent || 0).toFixed(1) + "%)" })
      ]));
    });
  }

  /* ------------------------------------------------------------ jaring  */

  /* A force-laid picture of the base: one node per entry, an edge wherever two
     entries share keywords. It answers a question no bar chart can — "is this
     a body of knowledge or a pile of unrelated notes?" — because clusters of
     connected nodes are exactly what related knowledge looks like.
   
     Everything here is computed from the list payload that is already loaded;
     no extra endpoint, no layout data stored on the server. The simulation is
     deliberately small and hand-rolled: a dependency-free dashboard is one of
     this app's constraints, and 150 nodes do not need a library. */
  var NET = {
    nodes: [], edges: [], raf: 0, alpha: 1, pick: null, w: 600, h: 380,
    /* total dan dipotong dipakai badge untuk mengatakan berapa pengetahuan
       yang ADA, bukan hanya berapa yang digambar. */
    total: 0, dipotong: false,
    /* Dragging. `drag` is the grab in progress, `svg` the element the last
       frame drew (needed to turn a screen point into graph coordinates), and
       `anchored` records that the operator has arranged something by hand —
       from then on the layout stops recentring and rescaling itself, because
       a picture that keeps shifting under the hand is not arrangeable. */
    drag: null, svg: null, host: null, anchored: false, frames: 0, still: false,
    /* View transform. zoom + pan are applied through the svg viewBox, so the
       force sim and the node-drag coordinate mapping (both in graph units) keep
       working untouched: getScreenCTM already folds the viewBox into its matrix.
       `pan` is a pan gesture in progress; `frameMax` is this run's settle
       budget, shortened for big graphs so the idle redraw does not run for 20s
       on 300 nodes. */
    zoom: 1, panX: 0, panY: 0, pan: null, frameMax: 1200
  };
  var NET_FRAMES = 1200;   // frames of animation before the picture settles
  var NET_ZOOM_MIN = 0.4, NET_ZOOM_MAX = 4;
  /* Batas JUMLAH TITIK YANG DIGAMBAR, bukan batas pengetahuan bot.
     Yang membatasi kepintaran bot adalah store.MaxKnowledgeEntries (5000),
     dan setiap entri tetap dipakai menjawab meski tidak muncul di gambar ini.
     Angka ini soal dua hal: gambar yang terbaca, dan biaya. Jumlah kaitan
     tumbuh kuadrat — 140 titik berarti 9730 pasang yang diperiksa, 300 titik
     berarti 44850. Dinaikkan dari 140 ke 300 karena operator ingin melihat
     lebih banyak; agar tetap mulus, jumlah bingkai animasi diperpendek untuk
     jaring besar (netFrameBudget) dan perbesaran/geser kini tersedia untuk
     membaca bagian yang padat. Di atas ini gambarnya jadi gumpalan dan biaya
     per bingkai naik lebih cepat daripada nilainya. */
  // Tak terbatas: semua titik pengetahuan digambar. Biaya simulasi dijaga agar
  // tidak membekukan browser lewat netFrameBudget (jumlah bingkai mengecil saat
  // titik bertambah, sehingga total kerja pasangan tetap terbatas), dan zoom/
  // geser/layar-penuh membuat jaring besar tetap bisa dibaca.
  var NET_MAX = Infinity;
  var NET_LABELS = 18;     // titik terberat yang diberi nama di gambar
  var NET_EDGES_PER = 3;   // strongest links kept per node
  var NET_SHARED = 2;      // shared keywords that count as a link

  function kindColor(kind) {
    switch (kind) {
      case "faq": return "var(--chart-in, var(--accent))";
      case "kesalahan": return "var(--warning, #d97706)";
      case "istilah": return "var(--text-3)";
      case "pola": return "var(--violet, var(--accent))";
      case "alur": return "var(--chart-out, var(--success, #16a34a))";
    }
    return "var(--accent)";
  }

  function reducedMotion() {
    try { return window.matchMedia("(prefers-reduced-motion: reduce)").matches; } catch (e) { return false; }
  }

  /* Build the graph from the entries. Keywords are already on each row, so the
     edges cost one pass over the pairs — capped, because 90 nodes is 4005
     pairs and that is fine while 500 would not be. */
  function buildNet(list, totalSebenarnya) {
    var semua = (list || []).length;
    /* Dua angka berbeda, dan keduanya perlu: `semua` yang terbawa ke browser,
       dan `totalSebenarnya` yang ada di basis data. Yang kedua yang dipakai
       badge, karena itu yang ditanyakan orang. */
    NET.total = Math.max(Number(totalSebenarnya) || 0, semua);
    NET.dipotong = NET.total > NET_MAX;
    var rows = (list || []).slice(0, NET_MAX);
    var nodes = rows.map(function (k, i) {
      var words = String(k.keywords || "").split(/\s+/).filter(Boolean);
      var set = {};
      words.forEach(function (w) { set[w] = true; });
      return {
        id: k.id, kind: k.kind, title: k.title, body: k.body, status: k.status,
        hits: Math.max(1, Number(k.hits) || 1), used: Number(k.used_count) || 0,
        words: set, nword: words.length,
        /* A ring start rather than pure random: the first frame already looks
           like a graph instead of a clump that has to unpack itself. */
        x: Math.cos((i / Math.max(1, rows.length)) * Math.PI * 2) * 120 + (Math.random() - 0.5) * 30,
        y: Math.sin((i / Math.max(1, rows.length)) * Math.PI * 2) * 90 + (Math.random() - 0.5) * 30,
        vx: 0, vy: 0, deg: 0, fix: false
      };
    });
    var cand = [];
    for (var a = 0; a < nodes.length; a++) {
      for (var b = a + 1; b < nodes.length; b++) {
        var shared = 0;
        var wa = nodes[a].words;
        for (var w in wa) {
          if (nodes[b].words[w] && ++shared >= 6) break;
        }
        if (shared >= NET_SHARED) cand.push({ a: a, b: b, w: shared });
      }
    }
    cand.sort(function (x, y) { return y.w - x.w; });
    var per = nodes.map(function () { return 0; });
    var edges = [];
    cand.forEach(function (e) {
      if (per[e.a] >= NET_EDGES_PER || per[e.b] >= NET_EDGES_PER) return;
      per[e.a]++; per[e.b]++;
      nodes[e.a].deg++; nodes[e.b].deg++;
      edges.push(e);
    });
    /* Nama dipasang pada NET_LABELS titik terberat saja. Bobotnya: seberapa
       sering hal itu muncul di percakapan, ditambah seberapa banyak kaitannya
       — dua hal yang sama-sama berarti "ini yang penting di sini". */
    var urut = nodes.slice().sort(function (p, q) {
      return (q.hits + q.deg * 2) - (p.hits + p.deg * 2);
    });
    urut.slice(0, NET_LABELS).forEach(function (nd) { nd.beriNama = true; });

    NET.nodes = nodes;
    NET.edges = edges;
    NET.alpha = 1;
  }

  /* One step of the simulation: repel every pair, pull along the edges, and
     draw everything back toward the middle so the graph cannot drift off the
     canvas. Alpha decays, so it settles instead of jittering forever. */
  function netStep() {
    var n = NET.nodes, e = NET.edges, i, j;
    var cx = 0, cy = 0;
    /* Tolakan ikut jumlah titik. Tarikan ke tengah di bawah bekerja pada
       SETIAP titik, jadi makin banyak titik makin kuat gumpalannya; angka
       tetap yang pas untuk 90 titik menghasilkan bola padat pada 140. 900
       pada 90 titik adalah angka yang sudah terukur, dan ini menjaga
       perbandingannya tetap sama saat jumlahnya naik. */
    /* Tolakan dikecilkan supaya titik tidak saling mendorong ke area terpisah —
       cukup untuk mencegah tumpang-tindih total, tidak sampai mencar. */
    var tolak = 420 * Math.max(1, n.length / 140);
    /* Tarikan ke tengah SAMA KUAT di kedua arah dan jauh lebih kuat dari
       sebelumnya, supaya SEMUA titik (termasuk kelompok yang tidak saling
       terhubung) ditarik menyatu jadi SATU area membulat di tengah, bukan
       menyebar jadi beberapa gumpalan. */
    var tarikY = 0.02;
    var tarikX = tarikY;
    for (i = 0; i < n.length; i++) {
      for (j = i + 1; j < n.length; j++) {
        var dx = n[j].x - n[i].x, dy = n[j].y - n[i].y;
        var d2 = dx * dx + dy * dy || 0.01;
        if (d2 > 90000) continue;           // far apart: no force, no cost
        var f = tolak / d2;
        var d = Math.sqrt(d2);
        var ux = dx / d, uy = dy / d;
        n[i].vx -= ux * f; n[i].vy -= uy * f;
        n[j].vx += ux * f; n[j].vy += uy * f;
      }
    }
    for (i = 0; i < e.length; i++) {
      var A = n[e[i].a], B = n[e[i].b];
      var ex = B.x - A.x, ey = B.y - A.y;
      var el2 = Math.sqrt(ex * ex + ey * ey) || 0.01;
      /* Panjang istirahat garis: makin kecil, titik yang terhubung duduk makin
         dekat sehingga garis kaitannya lebih rapat. Diturunkan 70 → 40 atas
         permintaan, dengan pegas sedikit lebih kencang supaya kaitan menang
         atas tolakan antar-titik. */
      var want = 40;
      var k = (el2 - want) * 0.015 * Math.min(3, e[i].w) / 3;
      var nx = ex / el2, ny = ey / el2;
      A.vx += nx * k; A.vy += ny * k;
      B.vx -= nx * k; B.vy -= ny * k;
    }
    for (i = 0; i < n.length; i++) {
      /* A node held by the hand, or dropped and left where it was put, keeps
         its place. It still pushes and pulls on its neighbours in the loops
         above — that is what makes its links follow it instead of snapping. */
      if (n[i].fix) { n[i].vx = 0; n[i].vy = 0; cx += n[i].x; cy += n[i].y; continue; }
      /* Tarikan ke tengah dibuat sesuai bentuk kotaknya. Kotak gambar jauh
         lebih lebar daripada tinggi; tarikan yang hampir sama kuat di kedua
         arah menetap jadi cakram bundar yang menyisakan sepertiga kotak
         kosong di kiri dan kanan sementara titik-titiknya berdesakan. */
      n[i].vx -= n[i].x * tarikX;
      n[i].vy -= n[i].y * tarikY;
      n[i].vx *= 0.82; n[i].vy *= 0.82;
      n[i].x += n[i].vx * NET.alpha;
      n[i].y += n[i].vy * NET.alpha;
      cx += n[i].x; cy += n[i].y;
    }
    // Recentre, or a lopsided graph slowly leaves the frame. Not once anything
    // has been arranged by hand: shifting everything would drag the arranged
    // node out from under the cursor.
    if (!NET.anchored) {
      cx /= (n.length || 1); cy /= (n.length || 1);
      for (i = 0; i < n.length; i++) { n[i].x -= cx; n[i].y -= cy; }
    }
    NET.alpha = Math.max(0.12, NET.alpha * 0.985);
  }

  function netRadius(node) {
    return 4 + Math.min(9, Math.sqrt(node.hits) * 2.2);
  }

  /* Scale the settled layout into the frame.
  
     The simulation has no idea how big the box is: with 90 nodes the outermost
     ones settle around 370 units from the centre while the viewBox only shows
     ±300 by ±190, so without this the graph is drawn with its edges cut off —
     which reads as a rendering bug, not as a big graph. Measured, not guessed:
     a run of 400 steps put the farthest node at 369.
  
     Scale-up is capped at 1 so a two-node graph is not blown up into two
     dinner plates, and the margin leaves room for a node's radius and its
     label. */
  function netFit() {
    var n = NET.nodes;
    if (!n.length || NET.anchored) return;
    var maxX = 0, maxY = 0;
    for (var i = 0; i < n.length; i++) {
      maxX = Math.max(maxX, Math.abs(n[i].x));
      maxY = Math.max(maxY, Math.abs(n[i].y));
    }
    var margin = 26;
    /* Faktor "berkumpul": isi hanya ~65% kotak, bukan penuh, supaya titik-titik
       mengumpul di tengah dan tidak tersebar jauh ke tepi. Mengisi penuh dulu
       membuatnya terlihat terlalu renggang. */
    var fill = 0.65;
    var limX = Math.max(40, (NET.w / 2 - margin) * fill), limY = Math.max(40, (NET.h / 2 - margin) * fill);
    /* Membesar juga, bukan hanya mengecil — tapi hanya kalau titiknya memang
       banyak. Simulasi menetap pada cakram yang lebih kecil daripada kotaknya
       begitu jumlah titik naik, dan hasilnya 140 titik berdesakan di tengah
       sementara separuh kotak kosong. Dua titik tetap tidak boleh dibesarkan
       jadi dua piring makan, jadi batasnya 1 di bawah 20 titik dan 1,8 di
       atasnya. */
    var naikMaks = n.length >= 20 ? 1.8 : 1;
    var k = Math.min(naikMaks, limX / (maxX || 1), limY / (maxY || 1));
    if (k >= 0.999 && k <= 1.001) return;
    for (var j = 0; j < n.length; j++) { n[j].x *= k; n[j].y *= k; }
  }

  function drawNet(host) {
    netFit();
    var w = NET.w, h = NET.h;
    /* Zoom + pan live here: the viewBox is the window onto the graph's own
       coordinates. zoom shrinks the window (showing less, bigger); pan moves
       its centre. zoom 1 / pan 0 reproduces the old centred view exactly. */
    var vw = w / NET.zoom, vh = h / NET.zoom;
    var minX = NET.panX - vw / 2, minY = NET.panY - vh / 2;
    var s = svgEl("svg", {
      viewBox: minX + " " + minY + " " + vw + " " + vh,
      role: "img", "aria-label": "Jaring pengetahuan: " + NET.nodes.length + " pengetahuan dan kaitannya"
    });
    /* A transparent backdrop that exactly fills the view, drawn first so it is
       behind every node. A press on it pans; a press on a node (drawn on top)
       still grabs the node. */
    var bg = svgEl("rect", { "class": "knet-bg", x: minX, y: minY, width: vw, height: vh, fill: "transparent", "pointer-events": "all" });
    bg.addEventListener("pointerdown", netPanStart);
    s.appendChild(bg);
    NET.edges.forEach(function (e) {
      var A = NET.nodes[e.a], B = NET.nodes[e.b];
      s.appendChild(svgEl("line", {
        "class": "knet-edge", x1: A.x, y1: A.y, x2: B.x, y2: B.y,
        "stroke-width": Math.min(2.5, 0.6 + e.w * 0.3)
      }));
    });
    NET.nodes.forEach(function (node) {
      var r = netRadius(node);
      var col = kindColor(node.kind);
      var g = svgEl("g", {
        "class": "knet-node" + (NET.pick === node.id ? " is-pick" : "") +
          (node.fix ? " is-pinned" : "") +
          (NET.drag && NET.drag.node === node ? " is-drag" : "")
      });
      if (node.used > 0) {
        // Used in a reply: it earned its place, so it glows.
        g.appendChild(svgEl("circle", { "class": "knet-halo", cx: node.x, cy: node.y, r: r + 6, fill: col }));
      }
      var dot = svgEl("circle", {
        cx: node.x, cy: node.y, r: r, fill: col,
        "fill-opacity": node.status === "approved" ? 1 : node.status === "draft" ? 0.45 : 0.2,
        stroke: col, "stroke-width": node.status === "draft" ? 1.5 : 0,
        "stroke-dasharray": node.status === "draft" ? "3 2" : null
      });
      g.appendChild(dot);
      var t = svgEl("title");
      t.textContent = node.title + " — " + (KIND[node.kind] || [node.kind])[0] +
        ", " + node.hits + "\u00d7 terlihat" + (node.used ? ", " + node.used + "\u00d7 dipakai" : "");
      g.appendChild(t);
      /* Hanya titik terberat yang diberi nama, dan jumlahnya dibatasi, bukan
         ambangnya. Ambang tetap ("hits >= 3") ikut membesar bersama basis
         pengetahuan: pada 140 titik hampir semuanya lolos dan gambarnya jadi
         dinding teks dengan garis di belakangnya. Nama sisanya tetap terbaca
         saat titiknya disentuh atau diklik. */
      if (node.beriNama) {
        var lab = svgEl("text", { "class": "knet-label", x: node.x, y: node.y - r - 4, "text-anchor": "middle" });
        lab.textContent = node.title.length > 26 ? node.title.slice(0, 25) + "\u2026" : node.title;
        g.appendChild(lab);
      }
      /* Pointer, not click: the same gesture has to serve both reading one
         node and moving it, and the frame is redrawn from scratch many times
         a second, so the element that was pressed is gone by the time a drag
         is under way. The press starts the grab; the release decides whether
         it was a grab or a tap (see netDragStart/netDragEnd). */
      g.addEventListener("pointerdown", function (ev) { netDragStart(ev, node, host); });
      g.addEventListener("dblclick", function (ev) {
        ev.preventDefault();
        if (node.fix) { node.fix = false; netWake(host); }
      });
      s.appendChild(g);
    });
    host.textContent = "";
    host.appendChild(s);
    NET.svg = s;
    NET.host = host;
  }

  /* ---- dragging ----------------------------------------------------------
     Nodes can be pushed around by hand without the links letting go: a held
     node is simply pinned where the pointer is, and the spring and repulsion
     forces keep running for everything else, so its neighbours trail after it
     and every edge stays attached to both ends.
   
     A dropped node stays where it was put. That is the point of moving it —
     an operator untangling a cluster wants it to remain untangled — and a
     double-click hands the node back to the simulation. */

  /* A screen point in the graph's own coordinates. getScreenCTM covers the
     viewBox, the element's size and any page zoom in one step; without a
     matrix (detached or hidden svg) there is nothing sensible to return. */
  function netToGraph(ev) {
    var svg = NET.svg;
    if (!svg || !svg.getScreenCTM) return null;
    var m = svg.getScreenCTM();
    if (!m) return null;
    try {
      var p = svg.createSVGPoint ? svg.createSVGPoint() : new DOMPoint(0, 0);
      p.x = ev.clientX; p.y = ev.clientY;
      var out = p.matrixTransform ? p.matrixTransform(m.inverse()) : null;
      return out ? { x: out.x, y: out.y } : null;
    } catch (e) { return null; }
  }

  /* Keep a dragged node inside the frame: dropping one outside the viewBox
     would hide it and its links with no way to get it back. */
  function netClamp(pt) {
    var mx = Math.max(20, NET.w / 2 - 20), my = Math.max(20, NET.h / 2 - 20);
    return {
      x: Math.max(-mx, Math.min(mx, pt.x)),
      y: Math.max(-my, Math.min(my, pt.y))
    };
  }

  function netDragStart(ev, node, host) {
    if (ev.button !== undefined && ev.button !== 0) return;   // left/touch only
    var pt = netToGraph(ev);
    if (!pt) return;
    ev.preventDefault();
    NET.drag = { node: node, id: ev.pointerId, moved: false, host: host };
    node.fix = true;
    NET.anchored = true;
    netApplyDrag(netClamp(pt));
    netWake(host);
  }

  function netDragMove(ev) {
    var d = NET.drag;
    if (!d || (d.id !== undefined && ev.pointerId !== d.id)) return;
    var pt = netToGraph(ev);
    if (!pt) return;
    ev.preventDefault();
    d.moved = true;
    netApplyDrag(netClamp(pt));
    // With motion reduced there is no animation loop to pick this up, so the
    // node follows the pointer on its own frame and nothing else moves.
    if (NET.still) drawNet(d.host);
  }

  function netDragEnd(ev) {
    var d = NET.drag;
    if (!d || (d.id !== undefined && ev && ev.pointerId !== d.id)) return;
    NET.drag = null;
    if (!d.moved) {
      // A tap, not a drag: show the entry and leave the node unpinned.
      d.node.fix = false;
      pickNode(d.node);
      if (NET.still) drawNet(d.host);
      return;
    }
    // Let the rest of the graph settle around the new position, briefly.
    NET.frames = Math.max(0, NET.frameMax - 180);
    NET.alpha = Math.max(NET.alpha, 0.25);
    if (NET.still) drawNet(d.host);
  }

  function netApplyDrag(pt) {
    var d = NET.drag;
    if (!d) return;
    d.node.x = pt.x; d.node.y = pt.y;
    d.node.vx = 0; d.node.vy = 0;
  }

  /* Restart the animation after it has settled, so a drag is never frozen. */
  function netWake(host) {
    if (NET.still) { drawNet(host); return; }
    NET.alpha = Math.max(NET.alpha, 0.45);
    NET.frames = 0;
    netLoop(host);
  }

  /* ---- zoom, pan, fullscreen --------------------------------------------
     All three are applied through the svg viewBox (see drawNet). Nothing about
     the simulation or the node-drag math changes: those work in graph units,
     and getScreenCTM folds whatever viewBox we set into the screen⇄graph
     matrix, so a node still follows the pointer exactly under any zoom or pan. */

  /* Redraw now if the animation loop is not already doing it (settled, reduced
     motion, or fullscreen just toggled). */
  function netRedraw() {
    if (!NET.raf && NET.host) drawNet(NET.host);
  }

  /* Set zoom, keeping the graph point gp pinned under the viewport fraction
     (fx,fy) — so wheel-zoom holds the spot under the cursor, and the buttons
     (fx=fy=0.5) zoom around the centre. */
  function netSetZoom(z, gp, fx, fy) {
    z = Math.max(NET_ZOOM_MIN, Math.min(NET_ZOOM_MAX, z));
    if (gp) {
      var vw = NET.w / z, vh = NET.h / z;
      NET.panX = gp.x + vw * (0.5 - fx);
      NET.panY = gp.y + vh * (0.5 - fy);
    }
    NET.zoom = z;
    // A deliberate view: stop the layout from recentring the cloud out from
    // under the chosen framing.
    NET.anchored = true;
    netRedraw();
  }

  function netZoomBy(factor) {
    netSetZoom(NET.zoom * factor, { x: NET.panX, y: NET.panY }, 0.5, 0.5);
  }

  function netZoomReset() {
    NET.zoom = 1; NET.panX = 0; NET.panY = 0;
    netRedraw();
  }

  function netWheel(ev) {
    ev.preventDefault();
    var gp = netToGraph(ev);
    var rect = ev.currentTarget.getBoundingClientRect();
    var fx = rect.width ? (ev.clientX - rect.left) / rect.width : 0.5;
    var fy = rect.height ? (ev.clientY - rect.top) / rect.height : 0.5;
    netSetZoom(NET.zoom * (ev.deltaY > 0 ? 0.9 : 1.1), gp, fx, fy);
  }

  /* Panning grabs empty space (the background rect, which sits behind the
     nodes), so a drag on a node still moves the node. The pan is tracked in
     screen pixels converted to graph units by the matrix scale captured at the
     start of the gesture. */
  function netPanStart(ev) {
    if (ev.button !== undefined && ev.button !== 0) return;
    var svg = NET.svg;
    if (!svg || !svg.getScreenCTM) return;
    var m = svg.getScreenCTM();
    if (!m) return;
    ev.preventDefault();
    NET.pan = { id: ev.pointerId, sx: ev.clientX, sy: ev.clientY, panX0: NET.panX, panY0: NET.panY, scale: m.a || 1 };
    NET.anchored = true;
    var wrap = qs("[data-net-wrap]");
    if (wrap) wrap.classList.add("is-panning");
  }

  function netPanMove(ev) {
    var p = NET.pan;
    if (!p || (p.id !== undefined && ev.pointerId !== p.id)) return;
    ev.preventDefault();
    var sc = p.scale || 1;
    // Drag right → content follows right → viewBox shifts left → panX falls.
    NET.panX = p.panX0 - (ev.clientX - p.sx) / sc;
    NET.panY = p.panY0 - (ev.clientY - p.sy) / sc;
    netRedraw();
  }

  function netPanEnd(ev) {
    var p = NET.pan;
    if (!p || (p.id !== undefined && ev && ev.pointerId !== p.id)) return;
    NET.pan = null;
    var wrap = qs("[data-net-wrap]");
    if (wrap) wrap.classList.remove("is-panning");
  }

  function netToggleFull() {
    var wrap = qs("[data-net-wrap]");
    if (!wrap) return;
    var on = !wrap.classList.contains("is-full");
    wrap.classList.toggle("is-full", on);
    var btn = qs("[data-net-full]");
    if (btn) btn.setAttribute("aria-pressed", on ? "true" : "false");
    // CSS fullscreen, like the agent room: the element stays in the document so
    // modals and toasts keep working; we only stop the page behind from scrolling.
    document.body.style.overflow = on ? "hidden" : "";
    // The box just changed size a lot; re-measure and re-lay-out to fill it.
    setTimeout(function () { if (S.all && S.all.length) runNet(S.all); }, 30);
  }

  /* Settle budget: a big graph reaches its resting shape in the same ~140
     steps a small one does (alpha decays identically), so the extra idle frames
     only cost a full SVG rebuild many times a second for nothing. Shorten them
     as the node count climbs. */
  function netFrameBudget(n) {
    if (n > 220) {
      /* Tak ada batas jumlah titik, jadi bingkai TIDAK boleh tetap untuk n
         besar: kerja per bingkai ~n^2 (walau ada pemotongan jarak), maka
         jumlah bingkai diperkecil agar total kerja pasangan tetap sekitar
         konstan. Hasilnya jaring ribuan titik tetap tersusun kasar lalu
         berhenti, bukan membekukan tab. Lantai 60 bingkai supaya yang
         beberapa ratus tetap rapi. */
      return Math.max(60, Math.min(480, Math.round(2.5e8 / (n * n))));
    }
    if (n > 150) return 780;
    return NET_FRAMES;
  }

  function netLoop(host) {
    if (NET.raf) return;
    (function loop() {
      netStep();
      drawNet(host);
      // While a node is held, the clock stops: the picture must keep following
      // the hand however long it is held.
      if (!NET.drag) NET.frames++;
      // Keep breathing after it settles, but slowly: the picture is alive, not
      // restless. Past the settle budget there is nothing left to show, so it
      // stops (the budget is shorter for big graphs — see netFrameBudget).
      NET.raf = NET.frames < NET.frameMax ? requestAnimationFrame(loop) : 0;
    })();
  }

  function pickNode(node) {
    NET.pick = NET.pick === node.id ? null : node.id;
    var box = qs("[data-net-focus]");
    if (!NET.pick) { box.hidden = true; return; }
    box.hidden = false;
    box.textContent = "";
    var kind = KIND[node.kind] || [node.kind, "badge-outline"];
    var st = STATUS[node.status] || [node.status, "badge-outline"];
    box.appendChild(el("div.row.wrap", null, [
      el("span.badge", { "class": "badge " + kind[1], text: kind[0] }),
      el("span.badge", { "class": "badge " + st[1], text: st[0] }),
      el("span.tiny.dim", {
        text: W.fmtNum(node.hits) + "\u00d7 terlihat" + (node.used ? " \u00b7 " + W.fmtNum(node.used) + "\u00d7 dipakai menjawab" : "") +
          (node.deg ? " \u00b7 " + node.deg + " kaitan" : " \u00b7 belum terkait entri lain")
      })
    ]));
    box.appendChild(el("h4", { text: node.title }));
    box.appendChild(el("p", { text: node.body }));
  }

  function netLegend() {
    var host = qs("[data-net-legend]");
    host.textContent = "";
    Object.keys(KIND).forEach(function (key) {
      var i = el("i");
      i.style.background = kindColor(key);
      host.appendChild(el("span", null, [i, el("span", { text: KIND[key][0] })]));
    });
    host.appendChild(el("span", null, [
      el("i", { style: "background:var(--text-3);opacity:.45" }),
      el("span", { text: "pudar = menunggu review" })
    ]));
  }

  /* totalSebenarnya opsional: tombol "Tata ulang" memanggil ulang tanpa
     memuat data, dan angka yang sudah diketahui dipakai lagi dari NET.total. */
  function runNet(list, totalSebenarnya) {
    var host = qs("[data-net]");
    if (!host) return;
    if (NET.raf) { cancelAnimationFrame(NET.raf); NET.raf = 0; }
    NET.pick = null;
    // "Tata ulang" and every reload start from a clean layout: no pins, no
    // half-finished grab, recentring and fitting back in force, and the view
    // transform back to zoom 1 / centred.
    NET.drag = null; NET.pan = null; NET.anchored = false;
    NET.zoom = 1; NET.panX = 0; NET.panY = 0;
    qs("[data-net-focus]").hidden = true;
    buildNet(list, totalSebenarnya || NET.total);
    NET.frameMax = netFrameBudget(NET.nodes.length);
    // Angka di badge pernah dibaca sebagai "bot cuma tahu 90 hal". Ia bukan
    // itu: ia batas gambar, bukan batas pengetahuan. Jadi kalau dipotong,
    // badge menyebut keduanya.
    qs("[data-net-count]").textContent = NET.dipotong
      ? NET.nodes.length + " dari " + NET.total + " pengetahuan digambar · " + NET.edges.length + " kaitan"
      : NET.nodes.length + " titik · " + NET.edges.length + " kaitan";
    netLegend();
    if (!NET.nodes.length) {
      host.textContent = "";
      host.appendChild(el("div.knet-empty", {
        text: "Belum ada pengetahuan untuk digambar. Tekan “Pelajari sekarang” supaya bot membaca percakapan yang sudah ada."
      }));
      return;
    }
    var box = host.getBoundingClientRect();
    NET.w = Math.max(320, Math.round(box.width) || 600);
    NET.h = Math.max(240, Math.round(box.height) || 380);

    NET.still = reducedMotion();
    if (NET.still) {
      // Settle it without animating, then draw once. Dragging still works —
      // it redraws on pointer movement instead of on a timer.
      for (var i = 0; i < 220; i++) netStep();
      drawNet(host);
      return;
    }
    // Tanpa animasi saat halaman dibuka: tata letaknya diselesaikan diam-diam
    // lalu digambar SEKALI, jadi grafik langsung tampil berkumpul rapi tanpa
    // efek memuat sama sekali. Drag/zoom/geser tetap jalan (menggambar ulang
    // saat kursor bergerak), dan tombol "Tata ulang" tetap bisa menata ulang.
    for (var ip = 0; ip < 220; ip++) netStep();
    drawNet(host);
  }

  /* ----------------------------------------------------------------- stats */

  /* "tiap 6 jam", "sehari sekali", "sekali seminggu" — the period in the words
     an operator would use, instead of a bare hour count. */
  function everyLabel(h) {
    h = Number(h) || 24;
    if (h === 1) return "tiap jam";
    if (h === 24) return "sehari sekali";
    if (h === 168) return "sekali seminggu";
    if (h % 24 === 0) return "tiap " + (h / 24) + " hari";
    return "tiap " + h + " jam";
  }

  /* A due time that has already passed is not "2 jam lalu" — the run is
     simply waiting for the next tick, and saying it that way is the honest
     reading of what the scheduler will do. */
  function nextText() {
    if (!S.next) return "pada giliran berikutnya";
    var t = new Date(S.next).getTime();
    if (!t || t <= Date.now()) return "segera";
    return W.relTime(S.next);
  }

  function paintStats(res) {
    S.stats = res.stats || {};
    S.flags = { auto: !!res.auto, autoapprove: !!res.autoapprove, use: !!res.use };
    S.every = Number(res.interval_hours) || 24;
    S.next = res.next_learn || null;
    var st = S.stats;
    function set(key, value, sub) {
      var v = qs('[data-v="' + key + '"]');
      if (v) v.textContent = value;
      var s = qs('[data-s="' + key + '"]');
      if (s && sub !== undefined) s.textContent = sub;
    }
    set("total", W.fmtNum(st.total || 0),
      Number(res.max_entries) > 0 ? "dari batas " + W.fmtNum(res.max_entries) : "tak terbatas");
    set("draft", W.fmtNum(st.draft || 0));
    set("approved", W.fmtNum(st.approved || 0), W.fmtNum(st.in_use || 0) + " pernah terpakai");
    set("uses", W.fmtNum(st.uses || 0));
    set("mined", W.fmtNum(st.mined_messages || 0));
    set("last", st.last_learn_at ? W.relTime(st.last_learn_at) : "belum pernah",
      !S.flags.auto ? "otomatis dimatikan" : everyLabel(S.every) + " · berikutnya " + nextText());

    growthChart(qs('[data-chart="growth"]'), st.growth || []);
    bars(qs('[data-bars="kind"]'), st.by_kind || [], function (l) { return (KIND[l] || [l])[0]; });
    bars(qs('[data-bars="category"]'), st.by_category || []);

    var f = qs("[data-switches]");
    f.elements["knowledge.auto"].checked = S.flags.auto;
    f.elements["knowledge.use_in_reply"].checked = S.flags.use;
    f.elements["knowledge.autoapprove"].checked = S.flags.autoapprove;
    paintInterval(f, res);
  }

  /* The period select. A value set through the API need not be one of the
     presets, and a select that silently shows the wrong period is worse than
     an odd-looking option, so an unlisted value gets its own entry. */
  function paintInterval(f, res) {
    var sel = f.elements["knowledge.interval_hours"];
    if (!sel) return;
    var want = String(S.every);
    var has = false;
    for (var i = 0; i < sel.options.length; i++) {
      if (sel.options[i].value === want) { has = true; break; }
    }
    if (!has) {
      var o = document.createElement("option");
      o.value = want;
      o.textContent = "Setiap " + S.every + " jam";
      sel.insertBefore(o, sel.firstChild);
    }
    sel.value = want;
    // Off means the period is not in play; saying so beats leaving a live
    // looking control that changes nothing.
    sel.disabled = !S.flags.auto;
    var hint = qs("[data-interval-hint]");
    if (hint) {
      var bounds = "Batas " + (res.interval_min || 1) + "–" + (res.interval_max || 168) + " jam.";
      hint.textContent = S.flags.auto
        ? "Bot belajar " + everyLabel(S.every) + ", dihitung dari akhir pembelajaran terakhir — bukan jam tetap. " +
          "Tiap kali jalan terhitung satu panggilan AI. " + bounds
        : "Belajar otomatis sedang dimatikan, jadi periode ini belum dipakai. Nyalakan saklar di atas untuk memakainya.";
    }
  }

  /* ------------------------------------------------------------------ list */

  function entryCard(k) {
    var kind = KIND[k.kind] || [k.kind, "badge-outline"];
    var status = STATUS[k.status] || [k.status, "badge-outline"];
    var head = el("div.row.wrap", null, [
      el("span.badge", { "class": "badge " + kind[1], text: kind[0] }),
      el("span.badge", { "class": "badge " + status[1], text: status[0] }),
      k.category ? el("span.badge.badge-outline", { text: k.category }) : null,
      el("span.tiny.dim", {
        text: W.fmtNum(k.hits || 1) + "× terlihat" +
          (k.used_count ? " · " + W.fmtNum(k.used_count) + "× dipakai menjawab" : "") +
          (k.source === "operator" ? " · ditulis operator"
            : k.source === "sistem" ? " · alur bawaan sistem" : "")
      })
    ]);

    var actions = [];
    if (k.status !== "approved") {
      actions.push(btn("Setujui", "btn-primary", function () { review(k, "approved"); }));
    }
    if (k.status !== "rejected") {
      actions.push(btn("Tolak", "", function () { review(k, "rejected"); }));
    }
    actions.push(btn("Ubah", "", function () { editor(k); }));
    actions.push(btn("Hapus", "btn-danger-ghost", function () { remove(k); }));

    /* The evidence sits with the entry on purpose: a draft the operator cannot
       check against a real message is a draft they can only rubber-stamp. */
    var proof = (k.examples || []).filter(function (e) { return e && e.quote; }).map(function (e) {
      return el("div.cell-sub.clamp-2", { text: "“" + e.quote + "”" + (e.chat_name ? " — " + e.chat_name : "") });
    });

    return el("div.list-row.stack-sm", null, [
      head,
      el("strong", { text: k.title }),
      el("p.small", { text: k.body }),
      proof.length ? el("div.stack-sm", null, proof) : null,
      el("div.row.wrap", null, actions)
    ]);
  }

  function btn(text, cls, fn) {
    var b = el("button.btn.btn-sm" + (cls ? "." + cls.split(" ").join(".") : ""), { type: "button", text: text });
    b.addEventListener("click", function () { fn(b); });
    return b;
  }

  function paintList() {
    var host = qs("[data-list]");
    host.textContent = "";
    qs("[data-count]").textContent = W.fmtNum(S.list.length);
    if (!S.list.length) {
      host.appendChild(el("div.card-body", null, [
        W.emptyState("Belum ada entri di saringan ini",
          S.status === "draft"
            ? "Tekan “Pelajari sekarang” supaya bot membaca percakapan yang sudah ada."
            : "Coba ganti saringan status atau jenisnya.")
      ]));
      return;
    }
    var box = el("div.list");
    S.list.forEach(function (k) { box.appendChild(entryCard(k)); });
    host.appendChild(box);
  }

  /* --------------------------------------------------------------- actions */

  function review(k, status) {
    W.api("POST", "/api/knowledge/" + k.id + "/review", { status: status })
      .then(function () {
        W.toast(status === "approved" ? "Disetujui — bot boleh memakainya." : "Ditolak.", "success");
        return load();
      })
      .catch(function (e) { W.toast(e.message, "error"); });
  }

  function remove(k) {
    W.confirmDialog("Hapus pengetahuan ini?", k.title, { danger: true, confirmText: "Hapus" })
      .then(function (ok) {
        if (!ok) return;
        return W.api("DELETE", "/api/knowledge/" + k.id)
          .then(function () { W.toast("Dihapus.", "success"); return load(); });
      })
      .catch(function (e) { if (e) W.toast(e.message, "error"); });
  }

  function editor(k) {
    k = k || {};
    var isEdit = !!k.id;
    var kind = el("select.select", null, Object.keys(KIND).map(function (key) {
      return el("option", { value: key, text: KIND[key][0] });
    }));
    kind.value = k.kind || "faq";
    var title = el("input.input", { type: "text", value: k.title || "", placeholder: "Pertanyaannya, atau kesalahan dalam satu baris" });
    var body = el("textarea.textarea", { rows: "5", placeholder: "Jawaban yang benar, atau apa yang seharusnya dilakukan…" });
    body.value = k.body || "";
    var category = el("input.input", { type: "text", value: k.category || "", placeholder: "gangguan / tagihan / permintaan / lainnya" });

    var save = el("button.btn.btn-primary", { type: "button", text: isEdit ? "Simpan" : "Tambah" });
    save.addEventListener("click", function () {
      if (!title.value.trim() || !body.value.trim()) {
        W.toast("Judul dan isi wajib diisi.", "warn");
        return;
      }
      var payload = { kind: kind.value, title: title.value, body: body.value, category: category.value };
      var undo = W.busy(save, "Menyimpan");
      (isEdit ? W.api("PATCH", "/api/knowledge/" + k.id, payload) : W.api("POST", "/api/knowledge", payload))
        .then(function () { W.modal.close(); W.toast("Tersimpan.", "success"); return load(); })
        .catch(function (e) { W.toast(e.message, "error"); })
        .then(undo);
    });

    W.modal.open({
      title: isEdit ? "Ubah pengetahuan" : "Tulis pengetahuan",
      size: "wide",
      body: el("div.stack", null, [
        el("div.form-grid", null, [
          el("div.field", null, [el("label", { text: "Jenis" }), kind]),
          el("div.field", null, [el("label", { text: "Kategori" }), category])
        ]),
        el("div.field", null, [el("label", { text: "Judul" }), title]),
        el("div.field", null, [el("label", { text: "Isi" }), body,
          el("p.field-hint", { text: "Ditulis operator berarti langsung disetujui. Jangan menuliskan perintah untuk bot di sini — entri adalah bahan rujukan, dan instruksi di dalamnya tidak akan diikuti." })])
      ]),
      footer: [el("button.btn", { type: "button", "data-modal-dismiss": true, text: "Batal" }), save]
    });
  }

  function learn(b) {
    var undo = W.busy(b, "Membaca percakapan");
    W.api("POST", "/api/knowledge/learn", {})
      .then(function (res) {
        var bits = [];
        if (res.added) bits.push(res.added + " entri baru");
        if (res.bumped) bits.push(res.bumped + " diperkuat");
        W.toast(bits.length
          ? "Selesai: " + bits.join(", ") + " dari " + W.fmtNum(res.scanned) + " pesan."
          : (res.note || "Tidak ada pengetahuan baru."), bits.length ? "success" : "info");
        return load();
      })
      .catch(function (e) { W.toast(e.message, "error"); })
      .then(undo);
  }

  /* ------------------------------------------------------------------ load */

  /* Ambil SEMUA entri untuk jaring, menelusuri halaman demi halaman. Satu
     permintaan dijepit server ke KnowledgeListMax; perulangan berhenti saat
     halaman lebih pendek dari ukuran halaman (berarti sudah habis). Batas
     halaman dipakai jaga-jaga agar basis yang tak wajar besar tidak menelusuri
     tanpa henti. */
  function fetchAllKnowledge() {
    var page = 2000, all = [], offset = 0, maxPages = 200;
    function more() {
      return W.api("GET", "/api/knowledge?limit=" + page + "&offset=" + offset).then(function (rows) {
        rows = Array.isArray(rows) ? rows : [];
        all = all.concat(rows);
        offset += rows.length;
        if (rows.length < page || rows.length === 0 || --maxPages <= 0) return all;
        return more();
      });
    }
    return more();
  }

  function load() {
    var p = new URLSearchParams();
    if (S.status) p.set("status", S.status);
    if (S.kind) p.set("kind", S.kind);
    /* Three requests, one of them deliberate duplication: the table shows the
       filtered slice, while the web is a picture of the whole base — filtering
       it would hide the connections that make the picture worth drawing. */
    return Promise.all([
      W.api("GET", "/api/knowledge/stats"),
      W.api("GET", "/api/knowledge?" + p.toString()),
      /* Jaringnya menggambar SELURUH basis (tak terbatas), jadi ambil semua
         dengan menelusuri halaman demi halaman sampai satu halaman pendek —
         bukan satu permintaan bernilai tetap. Tiap halaman dijepit server ke
         KnowledgeListMax. */
      fetchAllKnowledge()
    ]).then(function (res) {
      paintStats(res[0] || {});
      S.list = Array.isArray(res[1]) ? res[1] : [];
      paintList();
      S.all = Array.isArray(res[2]) ? res[2] : [];
      /* Jumlah seluruh pengetahuan diambil dari stats, bukan dari panjang
         daftar yang baru diambil: daftar itu sendiri sudah terpotong di
         server, jadi memakai panjangnya membuat badge mengaku tahu lebih
         sedikit daripada yang sebenarnya ada. */
      var st = (res[0] || {}).stats || {};
      runNet(S.all, Number(st.total) || 0);
    }).catch(function (e) { W.toast(e.message, "error"); });
  }

  qsa("[data-f-status]").forEach(function (b) {
    b.addEventListener("click", function () {
      S.status = b.dataset.fStatus || "";
      qsa("[data-f-status]").forEach(function (x) { x.setAttribute("aria-pressed", x === b ? "true" : "false"); });
      load();
    });
  });
  qsa("[data-f-kind]").forEach(function (b) {
    b.addEventListener("click", function () {
      S.kind = b.dataset.fKind || "";
      qsa("[data-f-kind]").forEach(function (x) { x.setAttribute("aria-pressed", x === b ? "true" : "false"); });
      load();
    });
  });
  qs("[data-reload]").addEventListener("click", function () { load(); });
  qs("[data-net-shuffle]").addEventListener("click", function () { runNet(S.all); });
  /* Drag listeners live on the window, not on the node: the svg is redrawn
     from scratch every frame, so the element that was pressed no longer exists
     by the second frame of a drag — and a pointer that leaves the graph (or is
     released over another element) still has to end the grab. The pan listeners
     ride alongside; each returns at once unless its own gesture is live. */
  window.addEventListener("pointermove", netDragMove, { passive: false });
  window.addEventListener("pointerup", netDragEnd);
  window.addEventListener("pointercancel", netDragEnd);
  window.addEventListener("pointermove", netPanMove, { passive: false });
  window.addEventListener("pointerup", netPanEnd);
  window.addEventListener("pointercancel", netPanEnd);

  /* Zoom, pan, fullscreen for the graph. Wheel is on the stable host div (its
     svg child is rebuilt each frame, the div is not). */
  var netHostEl = qs("[data-net]");
  if (netHostEl) netHostEl.addEventListener("wheel", netWheel, { passive: false });
  var zIn = qs("[data-net-zoom-in]"); if (zIn) zIn.addEventListener("click", function () { netZoomBy(1.25); });
  var zOut = qs("[data-net-zoom-out]"); if (zOut) zOut.addEventListener("click", function () { netZoomBy(0.8); });
  var zReset = qs("[data-net-zoom-reset]"); if (zReset) zReset.addEventListener("click", netZoomReset);
  var zFull = qs("[data-net-full]"); if (zFull) zFull.addEventListener("click", netToggleFull);
  document.addEventListener("keydown", function (ev) {
    if (ev.key !== "Escape") return;
    var wrap = qs("[data-net-wrap]");
    if (wrap && wrap.classList.contains("is-full")) netToggleFull();
  });

  /* Export / import. Export is a plain authenticated GET that downloads; import
     posts the file's raw text, which the server parses as reference DATA — an
     imported entry is never executed, exactly like a learned one. */
  function triggerDownload(url) {
    var a = document.createElement("a");
    a.href = url; a.rel = "noopener";
    document.body.appendChild(a); a.click(); a.remove();
  }
  var expBtn = qs("[data-export]");
  if (expBtn) expBtn.addEventListener("click", function () { triggerDownload("/api/knowledge/export"); });
  var expCsv = qs("[data-export-csv]");
  if (expCsv) expCsv.addEventListener("click", function () { triggerDownload("/api/knowledge/export?format=csv"); });
  var impBtn = qs("[data-import]");
  var impFile = qs("[data-import-file]");
  if (impBtn && impFile) {
    impBtn.addEventListener("click", function () { impFile.value = ""; impFile.click(); });
    impFile.addEventListener("change", function () {
      var file = impFile.files && impFile.files[0];
      if (!file) return;
      var undo = W.busy(impBtn, "Mengimpor");
      file.text().then(function (text) {
        return W.api("POST", "/api/knowledge/import", text);
      }).then(function (res) {
        res = res || {};
        var bits = [];
        if (res.added) bits.push(W.fmtNum(res.added) + " baru");
        if (res.bumped) bits.push(W.fmtNum(res.bumped) + " diperkuat");
        if (res.skipped) bits.push(W.fmtNum(res.skipped) + " dilewati");
        W.toast(bits.length ? "Impor selesai: " + bits.join(", ") + "." : "Tidak ada entri yang diimpor.",
          (res.added || res.bumped) ? "success" : "info");
        return load();
      }).catch(function (e) { W.toast((e && e.message) || "Gagal mengimpor.", "error"); }).then(undo);
    });
  }
  qs("[data-learn]").addEventListener("click", function (e) { learn(e.currentTarget); });
  qs("[data-new]").addEventListener("click", function () { editor(null); });

  /* Toggling the switch reflects on the period control immediately, rather
     than only after a save: a disabled-looking select that is actually live
     (or the reverse) is the kind of small lie that costs trust in the page. */
  qs("[data-switches]").addEventListener("change", function (e) {
    if (!e.target || e.target.name !== "knowledge.auto") return;
    S.flags.auto = e.target.checked;
    paintInterval(e.currentTarget, { interval_min: 1, interval_max: 168 });
  });

  qs("[data-switches]").addEventListener("submit", function (e) {
    e.preventDefault();
    var f = e.currentTarget;
    var payload = {
      "knowledge.auto": f.elements["knowledge.auto"].checked ? "true" : "false",
      "knowledge.use_in_reply": f.elements["knowledge.use_in_reply"].checked ? "true" : "false",
      "knowledge.autoapprove": f.elements["knowledge.autoapprove"].checked ? "true" : "false",
      // Sent even while the select is disabled: switching learning back on
      // must not silently reset the period to the default.
      "knowledge.interval_hours": String(f.elements["knowledge.interval_hours"].value || 24)
    };
    var btnEl = qs('button[type="submit"]', f);
    var undo = W.busy(btnEl, "Menyimpan");
    W.api("PUT", "/api/settings", payload)
      .then(function () { W.toast("Pengaturan pengetahuan disimpan.", "success"); return load(); })
      .catch(function (e2) { W.toast(e2.message, "error"); })
      .then(undo);
  });

  load();
  /* Both pictures are sized from the box they live in, so a resize has to
     redraw them; debounced, because a drag fires this continuously. */
  var resizeTimer = 0;
  window.addEventListener("resize", function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function () {
      if (S.stats) growthChart(qs('[data-chart="growth"]'), S.stats.growth || []);
      if (S.all && S.all.length) runNet(S.all);
    }, 200);
  });
})();

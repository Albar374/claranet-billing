/**
 * Halaman Live View CCTV (port pages/LiveView.tsx + VideoWall.tsx +
 * CameraPlayerModal.tsx + NotificationBell.tsx dari UI mesin).
 *
 * Markup & kelas Tailwind ada di resources/views/cctv/live.blade.php
 * (template <template>), file ini hanya merangkai DOM + CctvPlayer.
 */
(function () {
  "use strict";

  var P = window.CctvPlayer;
  var C = window.CCTV || {};
  var root = document.getElementById("cctv-live");
  if (!root || !P) return;

  var esc = P.esc;
  var $ = function (sel, el) { return (el || document).querySelector(sel); };
  var $$ = function (sel, el) { return Array.prototype.slice.call((el || document).querySelectorAll(sel)); };

  /* ───────────── Preferensi (localStorage, aman bila diblokir) ───────────── */
  var PREF_KEY = "cctv.live.prefs.v1";
  var GRIDS = [1, 4, 9, 16];
  var prefs = { site: "all", grid: 4, gridBySite: {}, quality: "auto", mode: "auto", status: "all", grouped: false, ai: true, latency: false, sound: true };
  try {
    var raw = localStorage.getItem(PREF_KEY);
    if (raw) {
      var p = JSON.parse(raw);
      if (p && typeof p === "object") prefs = Object.assign(prefs, p);
    }
  } catch (e) { /* localStorage tidak tersedia */ }
  if (GRIDS.indexOf(Number(prefs.grid)) < 0) prefs.grid = 4;
  if (!prefs.gridBySite || typeof prefs.gridBySite !== "object") prefs.gridBySite = {};
  function savePrefs() { try { localStorage.setItem(PREF_KEY, JSON.stringify(prefs)); } catch (e) { /* */ } }

  /* ───────────── State ───────────── */
  var state = {
    cameras: [], streamStatus: [], loaded: false, loadError: null,
    q: "", page: 1, tiles: new Map(), audioId: null, offlineSeen: null,
    modal: null, wallFs: false,
  };
  var role = C.role || "guest";
  var canPtzRole = role === "admin" || role === "teknisi" || !!(C.can && C.can.ptz);

  /* ───────────── Elemen ───────────── */
  var el = {
    site: $("#cl-site"), search: $("#cl-search"), status: $("#cl-status"), quality: $("#cl-quality"),
    mode: $("#cl-mode"), grouped: $("#cl-grouped"), ai: $("#cl-ai"), latency: $("#cl-latency"),
    wallWrap: $("#cl-wall-wrap"), wall: $("#cl-wall"), empty: $("#cl-empty"), pager: $("#cl-pager"),
    pageInfo: $("#cl-page-info"), prev: $("#cl-prev"), next: $("#cl-next"), count: $("#cl-count"),
    wallBtn: $("#cl-wall-btn"), reloadBtn: $("#cl-reload"),
    bellBtn: $("#cl-bell"), bellBadge: $("#cl-bell-badge"), bellPanel: $("#cl-bell-panel"), bellList: $("#cl-bell-list"),
    bellCount: $("#cl-bell-count"), bellSound: $("#cl-bell-sound"),
    modal: $("#cl-modal"), wallHud: $("#cl-wall-hud"),
  };
  var tplTile = $("#cl-tile-tpl");
  var tplSection = $("#cl-section-tpl");

  P.MODES.forEach(function (m) {
    var o = document.createElement("option");
    o.value = m.id; o.textContent = m.label;
    el.mode.appendChild(o);
  });
  el.mode.value = prefs.mode;
  el.quality.value = prefs.quality;
  el.status.value = prefs.status;
  el.grouped.checked = !!prefs.grouped;
  el.ai.checked = prefs.ai !== false;
  el.latency.checked = !!prefs.latency;

  /* ───────────── Data ───────────── */
  function sites() {
    var set = {};
    state.cameras.forEach(function (c) { set[c.site || "Tanpa Grup"] = (set[c.site || "Tanpa Grup"] || 0) + 1; });
    return Object.keys(set).sort(function (a, b) { return a.localeCompare(b, "id"); }).map(function (s) { return { name: s, count: set[s] }; });
  }
  function siteOf(c) { return c.site || "Tanpa Grup"; }

  function isOnline(c) { return c.enabled && c.status === "online"; }
  function isOffline(c) { return c.enabled && c.status === "offline"; }

  function filtered() {
    var q = state.q.trim().toLowerCase();
    return state.cameras.filter(function (c) {
      if (prefs.site !== "all" && siteOf(c) !== prefs.site) return false;
      if (prefs.status === "online" && !isOnline(c)) return false;
      if (prefs.status === "offline" && !isOffline(c)) return false;
      if (prefs.status === "disabled" && c.enabled) return false;
      if (q && [c.name, c.site, c.brand, c.recorderName].join(" ").toLowerCase().indexOf(q) < 0) return false;
      return true;
    }).sort(function (a, b) {
      var s = siteOf(a).localeCompare(siteOf(b), "id");
      if (s) return s;
      if (a.recorderId && a.recorderId === b.recorderId && a.channel && b.channel) return a.channel - b.channel;
      return String(a.name).localeCompare(String(b.name), "id", { numeric: true });
    });
  }

  function currentGrid() {
    var g = prefs.site !== "all" ? Number(prefs.gridBySite[prefs.site]) : NaN;
    return GRIDS.indexOf(g) >= 0 ? g : prefs.grid;
  }
  function cols(grid) { return Math.round(Math.sqrt(grid)); }

  /** Kualitas efektif: grid besar memakai sub-stream (hemat dekode & bandwidth). */
  function effQuality(grid) {
    if (prefs.quality === "main" || prefs.quality === "sub") return prefs.quality;
    return grid <= 1 ? "main" : "sub";
  }

  function loadCameras(initial) {
    return P.api("GET", "/cameras").then(function (list) {
      state.cameras = Array.isArray(list) ? list : [];
      state.loaded = true;
      state.loadError = null;
      renderSites();
      if (initial) render(); else refreshTiles();
      updateBell();
    }).catch(function (err) {
      state.loadError = (err && err.message) || "Gagal memuat kamera";
      if (!state.loaded) render();
    });
  }
  function loadStatus() {
    return P.stream.status().then(function (items) {
      state.streamStatus = Array.isArray(items) ? items : [];
      updateBell();
    }).catch(function () { /* */ });
  }

  /* ───────────── Toolbar ───────────── */
  function renderSites() {
    var cur = prefs.site;
    var list = sites();
    var html = '<option value="all">Semua site (' + state.cameras.length + ")</option>";
    list.forEach(function (s) { html += '<option value="' + esc(s.name) + '">' + esc(s.name) + " (" + s.count + ")</option>"; });
    el.site.innerHTML = html;
    if (cur !== "all" && !list.some(function (s) { return s.name === cur; })) cur = "all";
    prefs.site = cur;
    el.site.value = cur;
  }
  function renderGridButtons() {
    var g = currentGrid();
    $$("[data-grid]").forEach(function (b) {
      var on = Number(b.getAttribute("data-grid")) === g;
      b.classList.toggle("bg-blue-700", on);
      b.classList.toggle("text-white", on);
      b.classList.toggle("border-blue-700", on);
      b.classList.toggle("bg-white", !on);
      b.classList.toggle("text-gray-600", !on);
      b.setAttribute("aria-pressed", on ? "true" : "false");
    });
    el.grouped.disabled = prefs.site !== "all";
    el.grouped.closest("label").classList.toggle("opacity-50", prefs.site !== "all");
  }

  el.site.addEventListener("change", function () { prefs.site = el.site.value; state.page = 1; savePrefs(); render(); });
  el.status.addEventListener("change", function () { prefs.status = el.status.value; state.page = 1; savePrefs(); render(); });
  var searchTimer = null;
  el.search.addEventListener("input", function () {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(function () { state.q = el.search.value; state.page = 1; render(); }, 250);
  });
  $$("[data-grid]").forEach(function (b) {
    b.addEventListener("click", function () {
      var g = Number(b.getAttribute("data-grid"));
      // Layout per site: pilihan grid diingat per site; "Semua site" memakai grid umum.
      if (prefs.site !== "all") prefs.gridBySite[prefs.site] = g; else prefs.grid = g;
      state.page = 1; savePrefs(); render();
    });
  });
  el.quality.addEventListener("change", function () {
    prefs.quality = el.quality.value; savePrefs();
    var q = effQuality(currentGrid());
    state.tiles.forEach(function (t) { if (!t.fs) t.player.setQuality(q); });
  });
  el.mode.addEventListener("change", function () {
    prefs.mode = el.mode.value; savePrefs();
    state.tiles.forEach(function (t) { t.player.setMode(prefs.mode); });
  });
  el.grouped.addEventListener("change", function () { prefs.grouped = el.grouped.checked; state.page = 1; savePrefs(); render(); });
  el.ai.addEventListener("change", function () { prefs.ai = el.ai.checked; savePrefs(); render(true); });
  el.latency.addEventListener("change", function () {
    prefs.latency = el.latency.checked; savePrefs();
    state.tiles.forEach(function (t) { t.player.setShowLatency(prefs.latency); });
  });
  el.prev.addEventListener("click", function () { if (state.page > 1) { state.page--; render(); } });
  el.next.addEventListener("click", function () { state.page++; render(); });
  el.reloadBtn.addEventListener("click", function () {
    loadCameras(false).then(function () { state.tiles.forEach(function (t) { t.player.reload(); }); });
  });

  /* ───────────── Render grid ───────────── */
  function destroyTile(id) {
    var t = state.tiles.get(id);
    if (!t) return;
    t.player.destroy();
    if (t.node.parentNode) t.node.parentNode.removeChild(t.node);
    state.tiles.delete(id);
  }
  function destroyAll() { Array.from(state.tiles.keys()).forEach(destroyTile); }

  function dotClass(c, status) {
    if (!c.enabled) return "#6b7280";
    if (status === "playing") return "#10b981";
    if (status === "loading" || c.status === "starting") return "#f59e0b";
    if (status === "error" || status === "reconnecting" || c.status === "offline") return "#ef4444";
    return c.status === "online" ? "#10b981" : "#9ca3af";
  }

  function ptzAllowed(c) {
    return canPtzRole && c.enabled && c.enablePTZ && c.sourceType === "RTSP+ONVIF";
  }

  function buildTile(c, grid) {
    var node = tplTile.content.firstElementChild.cloneNode(true);
    node.setAttribute("data-id", c.id);
    var t = { id: c.id, node: node, camera: c, status: "idle", fs: false, player: null };
    var videoBox = $(".cl-video", node);
    t.player = P.mount(videoBox, c, {
      quality: effQuality(grid),
      mode: prefs.mode,
      muted: state.audioId !== c.id,
      ai: prefs.ai !== false,
      showLatency: !!prefs.latency,
      lazy: true,
      onStatus: function (s, info) { t.status = s; t.info = info; paintTile(t); },
    });
    paintTile(t);

    var ptzBtn = $('[data-act="ptz"]', node);
    if (!ptzAllowed(c)) ptzBtn.remove();

    node.addEventListener("click", function (e) {
      var btn = e.target.closest("[data-act]");
      if (!btn) { node.classList.toggle("show-ui"); return; }
      e.stopPropagation();
      var act = btn.getAttribute("data-act");
      if (act === "mute") toggleAudio(c.id);
      else if (act === "snapshot") t.player.snapshot({ download: true }).then(function (d) { if (!d) toast("warning", "Gambar belum tersedia untuk di-snapshot."); });
      else if (act === "reload") t.player.reload();
      else if (act === "open" || act === "ptz") openModal(t.camera, act === "ptz");
      else if (act === "fullscreen") tileFullscreen(t);
    });
    node.addEventListener("dblclick", function (e) {
      if (e.target.closest("[data-act]")) return;
      tileFullscreen(t);
    });
    return t;
  }

  function paintTile(t) {
    var c = t.camera, n = t.node;
    $(".cl-name", n).textContent = c.name || c.id;
    $(".cl-name2", n).textContent = c.name || c.id;
    $(".cl-site", n).textContent = siteOf(c) + (c.channel ? " · CH" + c.channel : "");
    var color = dotClass(c, t.status);
    $$(".cl-dot", n).forEach(function (d) { d.style.background = color; d.style.boxShadow = "0 0 8px " + color; });
    var info = t.info || {};
    var modeTxt = info.modeLabel ? info.modeLabel + (info.quality ? " · " + info.quality.toUpperCase() : "") : "";
    $(".cl-mode", n).textContent = modeTxt;
    $(".cl-mode", n).style.display = modeTxt ? "" : "none";
    var muted = state.audioId !== c.id;
    var mb = $('[data-act="mute"] i', n);
    if (mb) mb.className = "fas " + (muted ? "fa-volume-xmark" : "fa-volume-high");
    n.classList.toggle("cl-audio", !muted);
    var rec = $(".cl-rec", n);
    if (rec) rec.style.display = c.enableRecording ? "" : "none";
  }

  function toggleAudio(id) {
    state.audioId = state.audioId === id ? null : id;
    state.tiles.forEach(function (t) { t.player.setMuted(state.audioId !== t.id); paintTile(t); });
  }

  function tileFullscreen(t) {
    var n = t.node;
    if (document.fullscreenElement === n) { exitFs(); return; }
    if (!n.requestFullscreen) { openModal(t.camera); return; }
    n.requestFullscreen().then(function () {
      t.fs = true;
      t.player.setQuality("main"); // satu kamera layar penuh → main-stream
    }).catch(function () { openModal(t.camera); });
  }
  function exitFs() { if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen().catch(function () { /* */ }); }

  document.addEventListener("fullscreenchange", function () {
    var fsEl = document.fullscreenElement;
    state.tiles.forEach(function (t) {
      if (t.fs && fsEl !== t.node) { t.fs = false; t.player.setQuality(effQuality(currentGrid())); }
    });
    var wasWall = state.wallFs;
    state.wallFs = fsEl === el.wallWrap;
    el.wallWrap.classList.toggle("cl-is-fs", state.wallFs);
    el.wallHud.style.display = state.wallFs ? "" : "none";
    if (wasWall !== state.wallFs) render(); // video wall selalu berhalaman N×N (tanpa kelompok)
    applyGridStyle(el.wall, currentGrid());
    $$(".cl-section-grid", el.wall).forEach(function (g) { applyGridStyle(g, currentGrid()); });
  });

  el.wallBtn.addEventListener("click", function () {
    if (document.fullscreenElement === el.wallWrap) { exitFs(); return; }
    if (el.wallWrap.requestFullscreen) el.wallWrap.requestFullscreen().catch(function () { toast("warning", "Peramban menolak mode layar penuh."); });
  });

  function applyGridStyle(gridEl, grid) {
    var n = cols(grid);
    var narrow = window.innerWidth < 640 && !state.wallFs;
    var c = narrow ? Math.min(n, 2) : n;
    gridEl.style.gridTemplateColumns = "repeat(" + c + ", minmax(0, 1fr))";
    gridEl.style.gridTemplateRows = state.wallFs && gridEl === el.wall ? "repeat(" + n + ", minmax(0, 1fr))" : "";
  }
  var resizeTimer = null;
  window.addEventListener("resize", function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function () {
      applyGridStyle(el.wall, currentGrid());
      $$(".cl-section-grid", el.wall).forEach(function (g) { applyGridStyle(g, currentGrid()); });
    }, 150);
  });

  /**
   * Render ulang grid. Player hanya dibuat ulang bila kamera di layar
   * berubah; full = paksa bangun ulang semua (mis. overlay AI diubah).
   */
  function render(full) {
    renderGridButtons();
    var grid = currentGrid();
    var list = filtered();
    el.count.textContent = list.length + " kamera";

    if (!state.loaded) {
      showEmpty(state.loadError ? "error" : "loading");
      return;
    }
    if (!list.length) {
      destroyAll();
      el.wall.innerHTML = "";
      showEmpty(state.cameras.length ? "nomatch" : "none");
      el.pager.style.display = "none";
      return;
    }
    el.empty.style.display = "none";
    el.wall.style.display = "";

    var grouped = prefs.grouped && prefs.site === "all" && !state.wallFs;
    var show;
    if (grouped) {
      show = list;
      el.pager.style.display = "none";
    } else {
      var pages = Math.max(1, Math.ceil(list.length / grid));
      if (state.page > pages) state.page = pages;
      if (state.page < 1) state.page = 1;
      show = list.slice((state.page - 1) * grid, state.page * grid);
      el.pager.style.display = pages > 1 ? "" : "none";
      el.pageInfo.textContent = "Halaman " + state.page + " / " + pages;
      el.prev.disabled = state.page <= 1;
      el.next.disabled = state.page >= pages;
      el.wallHud.textContent = (prefs.site === "all" ? "Semua site" : prefs.site) + " · " + state.page + "/" + pages;
    }

    var wanted = {};
    show.forEach(function (c) { wanted[c.id] = true; });
    var sig = (grouped ? "g" : "f") + "|" + grid;
    if (full || el.wall.getAttribute("data-sig") !== sig) { destroyAll(); el.wall.innerHTML = ""; }
    el.wall.setAttribute("data-sig", sig);
    Array.from(state.tiles.keys()).forEach(function (id) { if (!wanted[id]) destroyTile(id); });

    var q = effQuality(grid);
    if (grouped) {
      el.wall.className = "cl-wall space-y-5";
      el.wall.style.gridTemplateColumns = "";
      el.wall.style.gridTemplateRows = "";
      var bySite = {};
      show.forEach(function (c) { (bySite[siteOf(c)] = bySite[siteOf(c)] || []).push(c); });
      Object.keys(bySite).sort(function (a, b) { return a.localeCompare(b, "id"); }).forEach(function (s) {
        var sec = $$(".cl-section", el.wall).filter(function (x) { return x.getAttribute("data-site") === s; })[0];
        if (!sec) {
          sec = tplSection.content.firstElementChild.cloneNode(true);
          sec.setAttribute("data-site", s);
          el.wall.appendChild(sec);
        }
        var on = bySite[s].filter(isOnline).length;
        $(".cl-section-title", sec).textContent = s;
        $(".cl-section-meta", sec).textContent = on + "/" + bySite[s].length + " online";
        var g = $(".cl-section-grid", sec);
        applyGridStyle(g, grid);
        bySite[s].forEach(function (c) { placeTile(g, c, grid, q); });
      });
      $$(".cl-section", el.wall).forEach(function (x) { if (!bySite[x.getAttribute("data-site")]) x.remove(); });
    } else {
      el.wall.className = "cl-wall grid gap-1.5";
      applyGridStyle(el.wall, grid);
      show.forEach(function (c) { placeTile(el.wall, c, grid, q); });
      // Petak kosong menggenapi N×N agar wall tetap simetris.
      $$(".cl-filler", el.wall).forEach(function (f) { f.remove(); });
      if (grid > 1) {
        for (var i = show.length; i < grid; i++) {
          var f = document.createElement("div");
          f.className = "cl-filler cl-tile-box rounded-lg bg-gray-900/80";
          el.wall.appendChild(f);
        }
      }
    }
  }

  function placeTile(container, c, grid, q) {
    var t = state.tiles.get(c.id);
    if (!t) { t = buildTile(c, grid); state.tiles.set(c.id, t); }
    else { t.camera = c; t.player.update(c); if (!t.fs) t.player.setQuality(q); paintTile(t); }
    container.appendChild(t.node); // appendChild memindahkan node sesuai urutan
  }

  /** Data kamera diperbarui (poll): perbarui status petak tanpa memutus stream. */
  function refreshTiles() {
    var byId = {};
    state.cameras.forEach(function (c) { byId[c.id] = c; });
    var needRender = false;
    state.tiles.forEach(function (t) {
      var c = byId[t.id];
      if (!c) { needRender = true; return; }
      t.camera = c;
      t.player.update(c);
      paintTile(t);
    });
    var list = filtered();
    var shownIds = Array.from(state.tiles.keys());
    if (needRender || (!shownIds.length && list.length)) render();
    else if (prefs.grouped && prefs.site === "all" && list.length !== shownIds.length) render();
    else el.count.textContent = list.length + " kamera";
    if (state.modal) {
      var mc = byId[state.modal.camera.id];
      if (mc) { state.modal.camera = mc; state.modal.player.update(mc); paintModal(); }
    }
  }

  function showEmpty(kind) {
    el.wall.style.display = "none";
    el.empty.style.display = "";
    var icon = "fa-video-slash", title = "", desc = "";
    if (kind === "loading") { icon = "fa-circle-notch fa-spin"; title = "Memuat kamera…"; }
    else if (kind === "error") { icon = "fa-plug-circle-xmark"; title = "Daftar kamera gagal dimuat"; desc = state.loadError + " — mencoba lagi otomatis."; }
    else if (kind === "nomatch") { title = "Tidak ada kamera yang cocok"; desc = "Ubah filter site, status, atau kata kunci pencarian."; }
    else { title = "Belum ada kamera"; desc = C.can && C.can.edit_cameras ? "Tambahkan kamera di menu Kamera & Grup." : "Belum ada kamera yang dapat Anda lihat. Hubungi admin untuk akses grup kamera."; }
    el.empty.innerHTML = '<i class="fas ' + icon + ' text-3xl text-gray-300"></i><p class="mt-3 text-sm font-semibold text-gray-700">' + esc(title) + "</p>" +
      (desc ? '<p class="mt-1 text-xs text-gray-500">' + esc(desc) + "</p>" : "");
  }

  /* ───────────── Modal kamera (port CameraPlayerModal + PTZ) ───────────── */
  var PTZ_BTNS = [
    ["upLeft", "fa-arrow-up rotate-[-45deg]"], ["up", "fa-arrow-up"], ["upRight", "fa-arrow-up rotate-45"],
    ["left", "fa-arrow-left"], ["home", "fa-house"], ["right", "fa-arrow-right"],
    ["downLeft", "fa-arrow-down rotate-45"], ["down", "fa-arrow-down"], ["downRight", "fa-arrow-down rotate-[-45deg]"],
  ];

  function openModal(camera, focusPtz) {
    closeModal();
    var m = el.modal;
    m.style.display = "flex";
    document.body.style.overflow = "hidden";
    var box = $(".cl-modal-video", m);
    box.innerHTML = "";
    var md = { camera: camera, status: "idle", info: {}, clock: null, ptzTimer: null, ptzPointer: null };
    // Kamera besar dibuka: petak yang sama di grid dijeda dulu agar tidak dobel tarik stream.
    var t = state.tiles.get(camera.id);
    if (t) t.player.pause();
    md.player = P.mount(box, camera, {
      quality: "main", mode: prefs.mode === "snapshot" ? "auto" : prefs.mode, muted: true,
      ai: prefs.ai !== false, showLatency: true, fit: "contain", lazy: false,
      onStatus: function (s, info) { md.status = s; md.info = info; paintModal(); },
    });
    state.modal = md;
    var sel = $(".cl-modal-mode", m);
    sel.innerHTML = P.MODES.map(function (x) { return '<option value="' + x.id + '">' + esc(x.label) + "</option>"; }).join("");
    sel.value = prefs.mode === "snapshot" ? "auto" : prefs.mode;
    $(".cl-modal-quality", m).value = "main";
    md.muted = true;
    renderPtz(md);
    md.clock = setInterval(function () {
      var ck = $(".cl-modal-clock", m);
      if (ck) ck.textContent = new Date().toLocaleString("id-ID", { hour12: false });
    }, 1000);
    paintModal();
    if (focusPtz) { var pz = $(".cl-ptz", m); if (pz) pz.scrollIntoView({ block: "nearest" }); }
  }

  function closeModal() {
    var md = state.modal;
    if (!md) return;
    if (md.ptzTimer) clearTimeout(md.ptzTimer);
    clearInterval(md.clock);
    md.player.destroy();
    state.modal = null;
    el.modal.style.display = "none";
    document.body.style.overflow = "";
    var t = state.tiles.get(md.camera.id);
    if (t) t.player.resume();
  }

  function paintModal() {
    var md = state.modal;
    if (!md) return;
    var c = md.camera, m = el.modal, info = md.info || {};
    $(".cl-modal-name", m).textContent = c.name || c.id;
    $(".cl-modal-site", m).textContent = [siteOf(c), c.brand, c.recorderName ? c.recorderName + (c.channel ? " CH" + c.channel : "") : null].filter(Boolean).join(" · ");
    var statusTxt = { playing: "Live", loading: "Menyambung…", reconnecting: "Menyambung ulang", error: "Gagal", paused: "Dijeda", disabled: "Nonaktif", idle: "-" }[md.status] || md.status;
    var lat = info.latency;
    var cells = [
      ["fa-signal", "Status", statusTxt + (c.status && c.enabled ? " (" + c.status + ")" : "")],
      ["fa-film", "Mode", info.modeLabel || "-"],
      ["fa-stopwatch", "Latensi", typeof lat === "number" ? Math.round(lat * 1000) + " ms" : "-"],
      ["fa-users", "Penonton", String(Math.max(0, Number(c.viewerCount) || 0))],
      ["fa-gauge-high", "Bandwidth", c.bandwidthKbps ? (c.bandwidthKbps / 1000).toFixed(2) + " Mbps" : "-"],
      ["fa-microchip", "Codec", (c.videoCodec || "-").toUpperCase()],
    ];
    $(".cl-modal-metrics", m).innerHTML = cells.map(function (x) {
      return '<div><div class="flex items-center gap-1 text-[10px] uppercase tracking-wider text-gray-400"><i class="fas ' + x[0] + '"></i>' + x[1] + '</div><div class="text-sm font-semibold text-gray-800 mt-0.5 truncate">' + esc(x[2]) + "</div></div>";
    }).join("");
    var errBox = $(".cl-modal-error", m);
    if ((md.status === "error" || md.status === "reconnecting") && info.message) {
      errBox.style.display = "";
      errBox.textContent = info.message;
    } else errBox.style.display = "none";
    var mb = $('[data-mact="mute"] i', m);
    if (mb) mb.className = "fas " + (md.muted ? "fa-volume-xmark" : "fa-volume-high");
  }

  function renderPtz(md) {
    var wrap = $(".cl-ptz", el.modal);
    if (!ptzAllowed(md.camera)) { wrap.style.display = "none"; wrap.innerHTML = ""; return; }
    wrap.style.display = "";
    var grid = PTZ_BTNS.map(function (b) {
      return '<button type="button" data-ptz="' + b[0] + '" title="' + b[0] + '" class="cl-ptz-btn w-10 h-10 rounded-lg border border-gray-200 bg-white text-gray-600 hover:bg-blue-50 hover:text-blue-700 active:bg-blue-700 active:text-white flex items-center justify-center touch-none"><i class="fas ' + b[1] + '"></i></button>';
    }).join("");
    wrap.innerHTML = '<p class="text-xs font-semibold text-gray-700 mb-2"><i class="fas fa-arrows-up-down-left-right mr-1 text-blue-700"></i>Kontrol PTZ <span class="cl-ptz-fb ml-1 font-normal text-gray-400"></span></p>' +
      '<div class="flex items-center gap-4"><div class="grid grid-cols-3 gap-1.5 w-max">' + grid + "</div>" +
      '<div class="flex flex-col gap-1.5">' +
      '<button type="button" data-ptz="zoomIn" title="Zoom in" class="cl-ptz-btn w-10 h-10 rounded-lg border border-gray-200 bg-white text-gray-600 hover:bg-blue-50 hover:text-blue-700 active:bg-blue-700 active:text-white flex items-center justify-center touch-none"><i class="fas fa-magnifying-glass-plus"></i></button>' +
      '<button type="button" data-ptz="zoomOut" title="Zoom out" class="cl-ptz-btn w-10 h-10 rounded-lg border border-gray-200 bg-white text-gray-600 hover:bg-blue-50 hover:text-blue-700 active:bg-blue-700 active:text-white flex items-center justify-center touch-none"><i class="fas fa-magnifying-glass-minus"></i></button>' +
      "</div></div><p class=\"text-[11px] text-gray-400 mt-2\">Tahan tombol untuk menggerakkan; lepas untuk berhenti.</p>";
    $$("[data-ptz]", wrap).forEach(function (b) {
      var action = b.getAttribute("data-ptz");
      b.addEventListener("pointerdown", function (e) {
        e.preventDefault();
        md.ptzPointer = e.pointerId;
        try { b.setPointerCapture(e.pointerId); } catch (x) { /* */ }
        sendPtz(md, action);
        if (action === "home") return;
        // Seperti UI asli: berhenti otomatis setelah 550 ms bila pointerup hilang.
        if (md.ptzTimer) clearTimeout(md.ptzTimer);
        md.ptzTimer = setTimeout(function () { md.ptzTimer = null; md.ptzPointer = null; sendPtz(md, "stop"); }, 550);
      });
      var stop = function (e) {
        if (action === "home" || md.ptzPointer !== e.pointerId) return;
        md.ptzPointer = null;
        if (md.ptzTimer) { clearTimeout(md.ptzTimer); md.ptzTimer = null; }
        sendPtz(md, "stop");
      };
      b.addEventListener("pointerup", stop);
      b.addEventListener("pointercancel", stop);
    });
  }

  function sendPtz(md, action) {
    var fb = $(".cl-ptz-fb", el.modal);
    if (fb && action !== "stop") { fb.textContent = "mengirim…"; fb.style.color = ""; }
    P.ptz(md.camera.id, action).then(function (r) {
      if (!fb || action === "stop") return;
      if (r && r.warning) { fb.textContent = r.warning.message || "terkirim (peringatan)"; fb.style.color = "#d97706"; }
      else { fb.textContent = "terkirim"; fb.style.color = "#059669"; }
    }).catch(function (err) {
      if (fb) { fb.textContent = "gagal"; fb.style.color = "#dc2626"; }
      if (action !== "stop") toast("error", (err && err.message) || "PTZ gagal");
    });
  }

  el.modal.addEventListener("click", function (e) {
    if (e.target === el.modal) { closeModal(); return; }
    var b = e.target.closest("[data-mact]");
    if (!b || !state.modal) return;
    var act = b.getAttribute("data-mact"), md = state.modal;
    if (act === "close") closeModal();
    else if (act === "snapshot") md.player.snapshot({ download: true }).then(function (d) { if (!d) toast("warning", "Gambar belum tersedia untuk di-snapshot."); });
    else if (act === "reload") md.player.reload();
    else if (act === "mute") { md.muted = !md.muted; md.player.setMuted(md.muted); paintModal(); }
    else if (act === "fullscreen") {
      var v = $(".cl-modal-video", el.modal);
      if (document.fullscreenElement === v) exitFs();
      else if (v.requestFullscreen) v.requestFullscreen().catch(function () { /* */ });
    }
  });
  $(".cl-modal-video", el.modal).addEventListener("dblclick", function (e) {
    if (e.target.closest("button")) return;
    var v = e.currentTarget;
    if (document.fullscreenElement === v) exitFs(); else if (v.requestFullscreen) v.requestFullscreen().catch(function () { /* */ });
  });
  $(".cl-modal-mode", el.modal).addEventListener("change", function (e) { if (state.modal) state.modal.player.setMode(e.target.value); });
  $(".cl-modal-quality", el.modal).addEventListener("change", function (e) { if (state.modal) state.modal.player.setQuality(e.target.value); });

  /* ───────────── Keyboard: ESC & panah ───────────── */
  document.addEventListener("keydown", function (e) {
    var tag = (e.target && e.target.tagName) || "";
    if (e.key === "Escape") {
      if (document.fullscreenElement) return; // ESC bawaan peramban keluar dari layar penuh
      if (state.modal) { closeModal(); return; }
      if (!el.bellPanel.classList.contains("hidden")) { el.bellPanel.classList.add("hidden"); return; }
      $$(".cl-tile.show-ui").forEach(function (n) { n.classList.remove("show-ui"); });
      return;
    }
    if (/INPUT|SELECT|TEXTAREA/.test(tag) || state.modal) return;
    if (e.key === "ArrowLeft" && !el.prev.disabled && el.pager.style.display !== "none") el.prev.click();
    else if (e.key === "ArrowRight" && !el.next.disabled && el.pager.style.display !== "none") el.next.click();
  });

  /* ───────────── Bel notifikasi kamera offline (port NotificationBell) ───────────── */
  function playChime() {
    if (prefs.sound === false) return;
    try {
      var AC = window.AudioContext || window.webkitAudioContext;
      if (!AC) return;
      var ctx = new AC(), now = ctx.currentTime;
      var tone = function (freq, start, dur) {
        var o = ctx.createOscillator(), g = ctx.createGain();
        o.type = "sine"; o.frequency.setValueAtTime(freq, start);
        g.gain.setValueAtTime(0.12, start);
        g.gain.exponentialRampToValueAtTime(0.001, start + dur);
        o.connect(g); g.connect(ctx.destination);
        o.start(start); o.stop(start + dur);
      };
      tone(523.25, now, 0.15);
      tone(659.25, now + 0.12, 0.25);
      setTimeout(function () { try { ctx.close(); } catch (e) { /* */ } }, 800);
    } catch (e) { /* */ }
  }

  function relTime(ts) {
    var s = Math.floor((Date.now() - ts) / 1000);
    if (s < 15) return "Baru saja";
    if (s < 60) return s + " detik lalu";
    var m = Math.floor(s / 60);
    if (m < 60) return m + " menit lalu";
    var h = Math.floor(m / 60);
    if (h < 24) return h + " jam lalu";
    return new Date(ts).toLocaleString("id-ID", { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit", hour12: false });
  }

  function offlineItems() {
    var items = [];
    state.cameras.forEach(function (c) {
      if (!isOffline(c)) return;
      var se = null;
      for (var i = 0; i < state.streamStatus.length; i++) {
        var s = state.streamStatus[i];
        if (s && s.id === c.id && (s.status === "error" || s.error)) { se = s; break; }
      }
      var hist = Array.isArray(c.errorHistory) && c.errorHistory.length ? c.errorHistory[c.errorHistory.length - 1] : null;
      var reason = (se && se.error && se.error.message) || (hist && hist.message) || "Kamera offline. Periksa koneksi jaringan dan konfigurasi kamera.";
      var ts = hist && hist.timestamp ? new Date(hist.timestamp).getTime() : (c.lastSeen ? new Date(c.lastSeen).getTime() : Date.now());
      items.push({ camera: c, reason: reason, time: isFinite(ts) ? ts : Date.now() });
    });
    return items.sort(function (a, b) { return b.time - a.time; });
  }

  function updateBell() {
    var items = offlineItems();
    var n = items.length;
    el.bellBadge.textContent = n > 9 ? "9+" : String(n);
    el.bellBadge.style.display = n ? "" : "none";
    el.bellCount.textContent = n ? n + " kamera offline" : "";
    if (!n) {
      el.bellList.innerHTML = '<div class="p-6 text-center"><i class="fas fa-bell text-3xl text-gray-200"></i><p class="text-sm text-gray-600 mt-2">Tidak ada pemberitahuan</p><p class="text-xs text-gray-400">Semua kamera normal.</p></div>';
    } else {
      el.bellList.innerHTML = items.map(function (it) {
        var c = it.camera;
        return '<button type="button" data-cam="' + esc(c.id) + '" class="w-full flex items-start gap-3 px-4 py-3 text-left hover:bg-gray-50 border-b border-gray-100 last:border-0">' +
          '<i class="fas fa-circle-exclamation text-red-500 mt-0.5"></i><div class="min-w-0 flex-1">' +
          '<p class="text-sm font-medium text-gray-800 truncate">Offline: ' + esc(c.name) + "</p>" +
          '<p class="text-xs text-gray-500 mt-0.5 line-clamp-2">' + esc(it.reason) + "</p>" +
          '<p class="text-[10px] text-gray-400 mt-1 font-mono">' + esc(siteOf(c)) + " · " + esc(relTime(it.time)) + "</p></div>" +
          '<i class="fas fa-chevron-right text-gray-300 self-center text-xs"></i></button>';
      }).join("");
    }
    // Kamera yang BARU offline (bukan saat muat pertama) → bunyi + toast.
    var ids = {};
    items.forEach(function (it) { ids[it.camera.id] = it; });
    if (state.offlineSeen) {
      var fresh = items.filter(function (it) { return !state.offlineSeen[it.camera.id]; });
      if (fresh.length) {
        playChime();
        fresh.slice(0, 3).forEach(function (it) { toast("warning", "Kamera offline: " + it.camera.name + " (" + siteOf(it.camera) + ")"); });
        if (fresh.length > 3) toast("warning", (fresh.length - 3) + " kamera lain juga offline.");
      }
    }
    state.offlineSeen = ids;
  }

  el.bellBtn.addEventListener("click", function (e) { e.stopPropagation(); el.bellPanel.classList.toggle("hidden"); });
  document.addEventListener("click", function (e) {
    if (!el.bellPanel.classList.contains("hidden") && !e.target.closest("#cl-bell-wrap")) el.bellPanel.classList.add("hidden");
  });
  el.bellList.addEventListener("click", function (e) {
    var b = e.target.closest("[data-cam]");
    if (!b) return;
    el.bellPanel.classList.add("hidden");
    var cam = state.cameras.filter(function (c) { return c.id === b.getAttribute("data-cam"); })[0];
    if (cam) openModal(cam);
  });
  function paintSound() {
    var i = $("i", el.bellSound);
    i.className = "fas " + (prefs.sound === false ? "fa-volume-xmark" : "fa-volume-high");
    el.bellSound.title = prefs.sound === false ? "Suara notifikasi mati" : "Suara notifikasi aktif";
  }
  el.bellSound.addEventListener("click", function (e) { e.stopPropagation(); prefs.sound = prefs.sound === false; savePrefs(); paintSound(); });
  paintSound();

  function toast(type, msg) {
    if (window.CctvApi && typeof window.CctvApi.toast === "function") window.CctvApi.toast(type, msg);
    else if (typeof window.showToast === "function") window.showToast(type, msg);
  }

  /* ───────────── Mulai ───────────── */
  renderSites();
  render();
  loadCameras(true);
  loadStatus();
  // Poll ringan; dilewati saat tab disembunyikan.
  setInterval(function () { if (!document.hidden) loadCameras(false); }, 15000);
  setInterval(function () { if (!document.hidden) loadStatus(); }, 15000);
  window.addEventListener("pagehide", function () { destroyAll(); closeModal(); });
})();

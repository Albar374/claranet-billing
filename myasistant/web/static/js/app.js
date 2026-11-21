/* MyAsistant — shared frontend runtime. Exposes window.WA. */
(function () {
  "use strict";

  var WA = (window.WA = window.WA || {});

  /* ---------------------------------------------------------------- utils */

  function escapeHtml(v) {
    if (v === null || v === undefined) return "";
    return String(v)
      .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;").replace(/'/g, "&#39;");
  }

  function initials(name) {
    var s = (name || "").trim();
    if (!s) return "?";
    var parts = s.split(/\s+/).filter(Boolean);
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
  }

  function debounce(fn, ms) {
    var t;
    return function () {
      var self = this, args = arguments;
      clearTimeout(t);
      t = setTimeout(function () { fn.apply(self, args); }, ms || 250);
    };
  }

  /** el('div.card', {attrs}, [children|string]) */
  function el(spec, attrs, children) {
    var m = String(spec).split(/([.#])/);
    var node = document.createElement(m[0] || "div");
    for (var i = 1; i < m.length; i += 2) {
      if (m[i] === ".") node.classList.add(m[i + 1]);
      else node.id = m[i + 1];
    }
    if (attrs) {
      Object.keys(attrs).forEach(function (k) {
        var v = attrs[k];
        if (v === null || v === undefined || v === false) return;
        if (k === "text") node.textContent = v;
        else if (k === "html") node.innerHTML = v;
        else if (k === "dataset") Object.keys(v).forEach(function (d) { node.dataset[d] = v[d]; });
        else if (k.slice(0, 2) === "on" && typeof v === "function") node.addEventListener(k.slice(2), v);
        else if (v === true) node.setAttribute(k, "");
        else node.setAttribute(k, v);
      });
    }
    (Array.isArray(children) ? children : children ? [children] : []).forEach(function (c) {
      if (c === null || c === undefined || c === false) return;
      node.appendChild(typeof c === "string" ? document.createTextNode(c) : c);
    });
    return node;
  }

  function qs(sel, root) { return (root || document).querySelector(sel); }
  function qsa(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

  /** inline SVG icon by name, as a string (kept in sync with partials/icons.html) */
  var ICONS = {
    check: "m20 6-11 11-5-5",
    x: "M18 6 6 18M6 6l12 12",
    warning: "M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0zM12 9v4M12 17h.01",
    info: "M12 16v-5M12 8h.01",
    clock: "M12 7v5l3 2",
    sparkles: "M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z",
    pin: "M12 17v5M9 10.76a2 2 0 0 1-1.11 1.79l-1.78.9A2 2 0 0 0 5 15.24V16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-.76a2 2 0 0 0-1.11-1.79l-1.78-.9A2 2 0 0 1 15 10.76V7a1 1 0 0 1 1-1 2 2 0 0 0 0-4H8a2 2 0 0 0 0 4 1 1 0 0 1 1 1z",
    group: "M3 20v-1.5A3.5 3.5 0 0 1 6.5 15h5a3.5 3.5 0 0 1 3.5 3.5V20M17 14.2a3 3 0 0 1 4 2.8V20",
    trash: "M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M10 11v6M14 11v6",
    edit: "M11 4H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h13a2 2 0 0 0 2-2v-6M18.5 2.5a2.12 2.12 0 0 1 3 3L12 15l-4 1 1-4z",
    play: "M6 4.5v15l13-7.5z",
    eye: "M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z",
    eye_off: "M9.9 4.24A9.1 9.1 0 0 1 12 4c6.4 0 10 7 10 7a18 18 0 0 1-2.48 3.57M6.1 6.1A18 18 0 0 0 2 11s3.6 7 10 7a9.1 9.1 0 0 0 4.2-.98M14.12 14.12a3 3 0 1 1-4.24-4.24M2 2l20 20",
    plus: "M12 5v14M5 12h14",
    refresh: "M21 12a9 9 0 0 1-9 9 9 9 0 0 1-7.9-4.7M3 12a9 9 0 0 1 9-9 9 9 0 0 1 7.9 4.7M21 3v5h-5M3 21v-5h5",
    copy: "M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1",
    search: "m21 21-4.3-4.3",
    send: "M22 2 11 13m11-11-7 20-4-9-9-4z",
    archive: "M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8M10 12h4",
    user: "M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1",
    report: "M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 18v-3M12 18v-6M16 18v-4",
    device: "M11 18h2",
    chevron: "m9 18 6-6-6-6",
    dots: "M12 5h.01M12 12h.01M12 19h.01",
  };
  var ICON_EXTRA = {
    eye: '<circle cx="12" cy="12" r="3"/>',
    info: '<circle cx="12" cy="12" r="9"/>',
    clock: '<circle cx="12" cy="12" r="9"/>',
    search: '<circle cx="11" cy="11" r="7"/>',
    group: '<circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.4"/>',
    user: '<circle cx="12" cy="8" r="4"/>',
    archive: '<rect x="2" y="3" width="20" height="5" rx="1.5"/>',
    device: '<rect x="5" y="2" width="14" height="20" rx="2.5"/>'
  };
  function icon(name, cls) {
    var d = ICONS[name];
    if (!d) return "";
    return '<svg class="ico' + (cls ? " " + cls : "") + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
      'stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
      (ICON_EXTRA[name] || "") + '<path d="' + d + '"/></svg>';
  }

  /* ------------------------------------------------------------ formatters */

  var MONTHS = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];
  var MONTHS_LONG = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli",
    "Agustus", "September", "Oktober", "November", "Desember"];
  var DAYS = ["Minggu", "Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu"];

  function toDate(v) {
    if (!v) return null;
    if (v instanceof Date) return v;
    var d = new Date(v);
    return isNaN(d.getTime()) ? null : d;
  }
  function pad(n) { return n < 10 ? "0" + n : "" + n; }

  function fmtTime(v) {
    var d = toDate(v); if (!d) return "—";
    return pad(d.getHours()) + ":" + pad(d.getMinutes());
  }
  function fmtDate(v) {
    var d = toDate(v); if (!d) return "—";
    return d.getDate() + " " + MONTHS[d.getMonth()] + " " + d.getFullYear();
  }
  function fmtDateTime(v) {
    var d = toDate(v); if (!d) return "—";
    return fmtDate(d) + ", " + fmtTime(d);
  }
  function fmtDayLong(v) {
    var d = toDate(v); if (!d) return "—";
    return DAYS[d.getDay()] + ", " + d.getDate() + " " + MONTHS_LONG[d.getMonth()] + " " + d.getFullYear();
  }
  function isSameDay(a, b) {
    return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
  }
  function dayLabel(v) {
    var d = toDate(v); if (!d) return "";
    var now = new Date();
    var yest = new Date(now.getTime() - 86400000);
    if (isSameDay(d, now)) return "Hari ini";
    if (isSameDay(d, yest)) return "Kemarin";
    return fmtDayLong(d);
  }
  function relTime(v) {
    var d = toDate(v); if (!d) return "—";
    var s = Math.round((Date.now() - d.getTime()) / 1000);
    if (s < 0) {
      var fut = Math.abs(s);
      if (fut < 60) return "sebentar lagi";
      if (fut < 3600) return "dalam " + Math.round(fut / 60) + " menit";
      if (fut < 86400) return "dalam " + Math.round(fut / 3600) + " jam";
      return fmtDateTime(d);
    }
    if (s < 45) return "baru saja";
    if (s < 3600) return Math.round(s / 60) + " menit lalu";
    if (s < 86400) {
      var now = new Date();
      if (isSameDay(d, now)) return Math.round(s / 3600) + " jam lalu";
    }
    var yest = new Date(Date.now() - 86400000);
    if (isSameDay(d, yest)) return "kemarin";
    if (s < 604800) return Math.round(s / 86400) + " hari lalu";
    return fmtDate(d);
  }
  /** compact time for chat lists: 09:41 today, "Kemarin", else 12 Okt */
  function shortTime(v) {
    var d = toDate(v); if (!d) return "";
    var now = new Date();
    if (isSameDay(d, now)) return fmtTime(d);
    if (isSameDay(d, new Date(Date.now() - 86400000))) return "Kemarin";
    if (now.getFullYear() === d.getFullYear()) return d.getDate() + " " + MONTHS[d.getMonth()];
    return fmtDate(d);
  }
  function fmtNum(n) {
    var v = Number(n || 0);
    return v.toLocaleString("id-ID");
  }

  /* ------------------------------------------------------------------ api */

  function ApiError(message, status, body) {
    var e = new Error(message);
    e.name = "ApiError"; e.status = status; e.body = body;
    return e;
  }

  function api(method, path, body) {
    var opts = {
      method: (method || "GET").toUpperCase(),
      credentials: "same-origin",
      headers: { "X-Requested-With": "fetch", "Accept": "application/json" }
    };
    if (body !== undefined && body !== null) {
      opts.headers["Content-Type"] = "application/json";
      opts.body = typeof body === "string" ? body : JSON.stringify(body);
    }
    return fetch(path, opts).then(function (res) {
      if (res.status === 401) {
        var next = encodeURIComponent(location.pathname + location.search);
        location.href = "/login?next=" + next;
        throw ApiError("Sesi berakhir, silakan masuk lagi.", 401, null);
      }
      var ct = res.headers.get("Content-Type") || "";
      var parse = ct.indexOf("application/json") >= 0 ? res.json() : res.text();
      return parse.catch(function () { return null; }).then(function (data) {
        if (!res.ok) {
          var msg = (data && data.error) || (typeof data === "string" && data.slice(0, 180)) ||
            ("Permintaan gagal (" + res.status + ")");
          throw ApiError(msg, res.status, data);
        }
        return data;
      });
    }, function (err) {
      if (err && err.name === "ApiError") throw err;
      throw ApiError("Tidak dapat menghubungi server. Periksa koneksi Anda.", 0, null);
    });
  }

  /* ---------------------------------------------------------------- toast */

  function toast(msg, level) {
    var stack = qs("#toastStack");
    if (!stack) { console.warn(msg); return; }
    var lv = level || "info";
    var map = { success: "check", error: "warning", warn: "warning", info: "info" };
    var node = el("div.toast", { "class": "toast toast-" + lv });
    node.innerHTML = icon(map[lv] || "info") + '<div class="grow"></div>';
    node.lastChild.textContent = msg;
    stack.appendChild(node);
    var close = function () {
      node.classList.add("is-out");
      setTimeout(function () { node.remove(); }, 260);
    };
    node.addEventListener("click", close);
    setTimeout(close, lv === "error" ? 7000 : 4200);
    return node;
  }

  /* ---------------------------------------------------------- focus trap  */

  var FOCUSABLE = 'a[href],button:not([disabled]),input:not([disabled]):not([type="hidden"]),' +
    'select:not([disabled]):not([tabindex="-1"]),textarea:not([disabled]),' +
    '[tabindex]:not([tabindex="-1"])';

  function trapFocus(container, ev) {
    var items = qsa(FOCUSABLE, container).filter(function (n) { return n.offsetParent !== null || n === document.activeElement; });
    if (!items.length) { ev.preventDefault(); return; }
    var first = items[0], last = items[items.length - 1];
    if (ev.shiftKey && document.activeElement === first) { ev.preventDefault(); last.focus(); }
    else if (!ev.shiftKey && document.activeElement === last) { ev.preventDefault(); first.focus(); }
  }

  /* ---------------------------------------------------------------- modal */

  var modal = (function () {
    var root, card, titleEl, bodyEl, footEl, lastFocus = null, current = null;

    function ensure() {
      root = qs("#modalRoot");
      if (!root) return false;
      card = qs(".modal-card", root);
      titleEl = qs("[data-modal-title]", root);
      bodyEl = qs("[data-modal-body]", root);
      footEl = qs("[data-modal-foot]", root);
      return true;
    }

    function close() {
      // Resolve the element even if nothing has opened the dialog yet, so a
      // dismiss click can always put the shell back to its hidden state.
      if (!root && !ensure()) return;
      if (root.hidden) return;
      root.hidden = true;
      document.body.style.removeProperty("overflow");
      bodyEl.textContent = ""; footEl.textContent = "";
      card.classList.remove("is-wide", "is-narrow");
      if (current && current.onClose) { try { current.onClose(); } catch (e) { /* noop */ } }
      current = null;
      if (lastFocus && document.contains(lastFocus)) lastFocus.focus();
      lastFocus = null;
    }

    /**
     * open({title, body:Node|string, footer:Node|Array|string, size:'wide'|'narrow',
     *       onMount(bodyEl), onClose()})
     */
    function open(opts) {
      if (!ensure()) return null;
      opts = opts || {};
      lastFocus = document.activeElement;
      current = opts;
      titleEl.textContent = opts.title || "";
      bodyEl.textContent = ""; footEl.textContent = "";
      if (typeof opts.body === "string") bodyEl.innerHTML = opts.body;
      else if (opts.body) bodyEl.appendChild(opts.body);
      if (opts.footer) {
        (Array.isArray(opts.footer) ? opts.footer : [opts.footer]).forEach(function (f) {
          if (typeof f === "string") footEl.insertAdjacentHTML("beforeend", f);
          else if (f) footEl.appendChild(f);
        });
        footEl.hidden = false;
      } else { footEl.hidden = true; }
      if (opts.size === "wide") card.classList.add("is-wide");
      if (opts.size === "narrow") card.classList.add("is-narrow");
      root.hidden = false;
      document.body.style.overflow = "hidden";
      if (opts.onMount) opts.onMount(bodyEl, footEl);
      var focusTarget = qs("[autofocus]", bodyEl) || qsa(FOCUSABLE, bodyEl)[0] || card;
      setTimeout(function () { try { focusTarget.focus(); } catch (e) { /* noop */ } }, 30);
      return { body: bodyEl, foot: footEl, close: close };
    }

    function isOpen() { return !!(root && !root.hidden); }

    // The dialog shell ships in every page and must start closed. Assert that
    // in script too: a stylesheet rule that outranks the hidden attribute would
    // otherwise leave an empty dialog on screen that nothing can dismiss.
    function hideAtStart() {
      if (ensure()) {
        root.hidden = true;
        document.body.style.removeProperty("overflow");
      }
    }
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", hideAtStart);
    } else {
      hideAtStart();
    }

    document.addEventListener("click", function (e) {
      if (e.target.closest && e.target.closest("[data-modal-dismiss]")) close();
    });
    document.addEventListener("keydown", function (e) {
      if (!isOpen()) return;
      if (e.key === "Escape") { e.preventDefault(); close(); }
      else if (e.key === "Tab") trapFocus(card, e);
    });

    return { open: open, close: close, isOpen: isOpen, body: function () { return bodyEl; } };
  })();

  /* ------------------------------------------------------- confirm dialog */

  function confirmDialog(title, text, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var prev = document.activeElement;
      var root = el("div.modal-root");
      root.innerHTML =
        '<div class="modal-backdrop"></div>' +
        '<div class="modal-card is-narrow" role="alertdialog" aria-modal="true" tabindex="-1">' +
        '<header class="modal-head"><h2></h2></header>' +
        '<div class="modal-body"><p class="muted"></p></div>' +
        '<footer class="modal-foot">' +
        '<button type="button" class="btn" data-no></button>' +
        '<button type="button" class="btn ' + (opts.danger === false ? "btn-primary" : "btn-danger") + '" data-yes></button>' +
        "</footer></div>";
      qs("h2", root).textContent = title || "Konfirmasi";
      qs("p", root).textContent = text || "";
      qs("[data-no]", root).textContent = opts.cancelText || "Batal";
      qs("[data-yes]", root).textContent = opts.confirmText || "Ya, lanjutkan";
      document.body.appendChild(root);
      var card = qs(".modal-card", root);

      function done(v) {
        document.removeEventListener("keydown", onKey, true);
        root.remove();
        if (prev && document.contains(prev)) prev.focus();
        resolve(v);
      }
      function onKey(e) {
        if (e.key === "Escape") { e.preventDefault(); e.stopPropagation(); done(false); }
        else if (e.key === "Tab") trapFocus(card, e);
      }
      qs("[data-yes]", root).addEventListener("click", function () { done(true); });
      qs("[data-no]", root).addEventListener("click", function () { done(false); });
      qs(".modal-backdrop", root).addEventListener("click", function () { done(false); });
      document.addEventListener("keydown", onKey, true);
      setTimeout(function () { qs("[data-yes]", root).focus(); }, 30);
    });
  }

  /* ---------------------------------------------------------------- theme */

  var theme = (function () {
    function stored() {
      try { return localStorage.getItem("theme"); } catch (e) { return null; }
    }
    function systemDark() {
      return window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches;
    }
    function current() {
      var t = document.documentElement.getAttribute("data-theme");
      if (t === "dark" || t === "light") return t;
      return systemDark() ? "dark" : "light";
    }
    function set(t) {
      document.documentElement.setAttribute("data-theme", t);
      try { localStorage.setItem("theme", t); } catch (e) { /* noop */ }
      document.dispatchEvent(new CustomEvent("wa:theme", { detail: { theme: t } }));
    }
    function toggle() { set(current() === "dark" ? "light" : "dark"); }
    if (window.matchMedia) {
      try {
        window.matchMedia("(prefers-color-scheme: dark)").addEventListener("change", function () {
          if (!stored()) document.dispatchEvent(new CustomEvent("wa:theme", { detail: { theme: current() } }));
        });
      } catch (e) { /* older browsers */ }
    }
    return { current: current, set: set, toggle: toggle };
  })();

  /** read a CSS custom property from :root (charts use this on theme change) */
  function cssVar(name, fallback) {
    var v = getComputedStyle(document.documentElement).getPropertyValue(name);
    return (v && v.trim()) || fallback || "";
  }

  /* ------------------------------------------------------------ websocket */

  var bus = (function () {
    var handlers = {};
    var ws = null, tries = 0, timer = null, closed = false, state = "connecting";

    function setState(s) {
      state = s;
      var text = s === "online" ? "Terhubung" : s === "connecting" ? "Menghubungkan…" : "Terputus";
      qsa("[data-conn-pill]").forEach(function (n) { n.setAttribute("data-state", s); });
      qsa("[data-conn-dot]").forEach(function (n) {
        n.className = "dot " + (s === "online" ? "dot-success dot-live" : s === "connecting" ? "dot-warning" : "dot-danger");
      });
      qsa("[data-conn-text]").forEach(function (n) { n.textContent = text; });
      document.dispatchEvent(new CustomEvent("wa:conn", { detail: { state: s } }));
    }

    function emit(type, payload, frame) {
      (handlers[type] || []).slice().forEach(function (fn) {
        try { fn(payload, frame); } catch (e) { console.error("handler " + type, e); }
      });
      (handlers["*"] || []).slice().forEach(function (fn) {
        try { fn(frame); } catch (e) { console.error("handler *", e); }
      });
    }

    function connect() {
      if (closed) return;
      var proto = location.protocol === "https:" ? "wss:" : "ws:";
      try { ws = new WebSocket(proto + "//" + location.host + "/api/ws"); }
      catch (e) { schedule(); return; }
      setState(tries === 0 ? "connecting" : "connecting");

      ws.onopen = function () { tries = 0; setState("online"); };
      ws.onmessage = function (ev) {
        var frame;
        try { frame = JSON.parse(ev.data); } catch (e) { return; }
        if (!frame || !frame.type) return;
        emit(frame.type, frame.payload, frame);
      };
      ws.onclose = function () { ws = null; setState("offline"); schedule(); };
      ws.onerror = function () { if (ws) { try { ws.close(); } catch (e) { /* noop */ } } };
    }

    function schedule() {
      if (closed || timer) return;
      tries = Math.min(tries + 1, 8);
      var wait = Math.min(30000, 800 * Math.pow(1.7, tries - 1)) + Math.random() * 400;
      timer = setTimeout(function () { timer = null; connect(); }, wait);
    }

    function onEvent(type, fn) {
      (handlers[type] = handlers[type] || []).push(fn);
      return function () {
        handlers[type] = (handlers[type] || []).filter(function (h) { return h !== fn; });
      };
    }

    document.addEventListener("visibilitychange", function () {
      if (!document.hidden && !ws && !timer) { tries = 0; connect(); }
    });
    window.addEventListener("online", function () { if (!ws && !timer) { tries = 0; connect(); } });

    return { connect: connect, onEvent: onEvent, state: function () { return state; } };
  })();

  /* ------------------------------------------------------------- chrome   */

  function initChrome() {
    /* Collapsible nav groups behave as an accordion: every group starts
       closed except the one holding the current page, and opening a group
       closes whichever other one was open. Nothing is remembered between
       pages on purpose: the sidebar always shows one expanded group at most,
       so it never grows back into a wall of menus. */
    var groups = [];
    qsa("[data-nav-group]").forEach(function (g) {
      var btn = qs("[data-nav-toggle]", g), list = qs(".nav-list", g);
      if (!btn || !list) return;
      try { localStorage.removeItem("nav." + g.dataset.navGroup); } catch (e) { /* old per-group memory */ }
      var paint = function (on) {
        list.hidden = !on;
        btn.setAttribute("aria-expanded", on ? "true" : "false");
      };
      var entry = { paint: paint, list: list };
      groups.push(entry);
      paint(!!qs(".nav-item.is-active", g));
      btn.addEventListener("click", function () {
        var on = list.hidden;
        groups.forEach(function (o) { if (o !== entry) o.paint(false); });
        paint(on);
      });
    });

    /* Sidebar visibility. One button in the sidebar's head, one in the topbar
       that only shows while the sidebar is hidden. On a wide screen they
       collapse the sidebar (remembered per browser); on a phone the same
       buttons open and close the drawer. */
    var body = document.body;
    var root = document.documentElement;
    var mobile = window.matchMedia("(max-width: 1023px)");
    function setSidebar(open) {
      body.classList.toggle("sidebar-open", open);
      qsa("[data-sidebar-open]").forEach(function (b) { b.setAttribute("aria-expanded", open ? "true" : "false"); });
    }
    function paintCollapse() {
      var on = root.classList.contains("sidebar-collapsed");
      qsa(".sidebar .sidebar-toggle").forEach(function (b) {
        b.setAttribute("aria-label", mobile.matches ? "Tutup menu" : "Sembunyikan menu samping");
        b.setAttribute("data-tip", mobile.matches ? "Tutup menu" : "Sembunyikan menu");
      });
      qsa(".sidebar .sidebar-toggle").forEach(function (b) {
        b.setAttribute("aria-expanded", on ? "false" : "true");
        if (on && !mobile.matches) { b.setAttribute("aria-label", "Tampilkan menu samping"); b.setAttribute("data-tip", "Tampilkan menu"); }
      });
    }
    paintCollapse();
    mobile.addEventListener("change", paintCollapse);
    qsa("[data-sidebar-toggle]").forEach(function (b) {
      b.addEventListener("click", function () {
        if (mobile.matches) { setSidebar(!body.classList.contains("sidebar-open")); return; }
        var on = root.classList.toggle("sidebar-collapsed");
        try { localStorage.setItem("sidebar", on ? "collapsed" : "open"); } catch (e) { /* ignore */ }
        paintCollapse();
      });
    });
    qsa("[data-sidebar-open]").forEach(function (b) { b.addEventListener("click", function () { setSidebar(true); }); });
    qsa("[data-sidebar-close],[data-sidebar-scrim]").forEach(function (b) {
      b.addEventListener("click", function () { setSidebar(false); });
    });
    qsa(".nav-item").forEach(function (a) { a.addEventListener("click", function () { setSidebar(false); }); });

    /* theme toggle */
    qsa("[data-theme-toggle]").forEach(function (b) { b.addEventListener("click", theme.toggle); });

    /* dropdown menus */
    qsa("[data-menu]").forEach(function (menu) {
      var trigger = qs("[data-menu-trigger]", menu);
      var panel = qs("[data-menu-panel]", menu);
      if (!trigger || !panel) return;
      function shut() { panel.hidden = true; trigger.setAttribute("aria-expanded", "false"); }
      trigger.addEventListener("click", function (e) {
        e.stopPropagation();
        var open = panel.hidden;
        qsa("[data-menu-panel]").forEach(function (p) { p.hidden = true; });
        qsa("[data-menu-trigger]").forEach(function (t) { t.setAttribute("aria-expanded", "false"); });
        panel.hidden = !open;
        trigger.setAttribute("aria-expanded", open ? "true" : "false");
      });
      panel.addEventListener("click", function (e) { e.stopPropagation(); });
      menu.addEventListener("keydown", function (e) { if (e.key === "Escape") { shut(); trigger.focus(); } });
    });
    document.addEventListener("click", function () {
      qsa("[data-menu-panel]").forEach(function (p) { p.hidden = true; });
      qsa("[data-menu-trigger]").forEach(function (t) { t.setAttribute("aria-expanded", "false"); });
    });

    /* global search */
    var form = qs("[data-global-search]");
    if (form) {
      var input = qs("input", form);
      var out = qs("[data-search-results]", form);
      form.addEventListener("submit", function (e) { e.preventDefault(); });

      var run = debounce(function () {
        var q = input.value.trim();
        if (q.length < 2) { out.hidden = true; out.textContent = ""; return; }
        api("GET", "/api/search?q=" + encodeURIComponent(q) + "&limit=8").then(function (res) {
          out.textContent = "";
          var chats = (res && res.chats) || [], msgs = (res && res.messages) || [];
          if (!chats.length && !msgs.length) {
            out.appendChild(el("p.search-group-label", { text: "Tidak ada hasil" }));
          }
          if (chats.length) {
            out.appendChild(el("p.search-group-label", { text: "Chat" }));
            chats.forEach(function (c) {
              out.appendChild(el("a.search-hit", { href: "/inbox?chat=" + c.id }, [
                el("span", { text: c.name || c.jid }),
                el("small", { text: (c.is_group ? "Grup · " : "Pribadi · ") + (c.jid || "") })
              ]));
            });
          }
          if (msgs.length) {
            out.appendChild(el("p.search-group-label", { text: "Pesan" }));
            msgs.forEach(function (m) {
              out.appendChild(el("a.search-hit", { href: "/inbox?chat=" + m.chat_id }, [
                el("span", { text: (m.body || "").slice(0, 90) }),
                el("small", { text: (m.sender_name || m.chat_jid || "") + " · " + relTime(m.timestamp) })
              ]));
            });
          }
          out.hidden = false;
        }).catch(function (err) { toast(err.message, "error"); });
      }, 280);

      input.addEventListener("input", run);
      input.addEventListener("focus", function () { if (out.childNodes.length) out.hidden = false; });
      document.addEventListener("click", function (e) { if (!form.contains(e.target)) out.hidden = true; });
      input.addEventListener("keydown", function (e) {
        if (e.key === "Escape") { input.value = ""; out.hidden = true; input.blur(); }
      });
      document.addEventListener("keydown", function (e) {
        if (e.key === "/" && !/^(INPUT|TEXTAREA|SELECT)$/.test((e.target.tagName || "")) && !e.target.isContentEditable) {
          e.preventDefault(); input.focus(); input.select();
        }
      });
    }

    /* unread badge in the sidebar */
    var badge = qs("[data-nav-unread]");
    if (badge) {
      var paint = function (n) {
        if (n > 0) { badge.textContent = n > 99 ? "99+" : String(n); badge.hidden = false; }
        else badge.hidden = true;
      };
      api("GET", "/api/me").then(function (res) {
        if (res && res.stats) paint(res.stats.unread_chats || 0);
      }).catch(function () { /* the badge is cosmetic */ });
      var refresh = debounce(function () {
        api("GET", "/api/me").then(function (res) {
          if (res && res.stats) paint(res.stats.unread_chats || 0);
        }).catch(function () { /* noop */ });
      }, 4000);
      bus.onEvent("chat", refresh);
    }

    /* open follow-ups badge in the sidebar, same source, same pacing */
    var fuBadge = qs("[data-nav-followups]");
    if (fuBadge) {
      var paintFu = function (n) {
        if (n > 0) { fuBadge.textContent = n > 99 ? "99+" : String(n); fuBadge.hidden = false; }
        else fuBadge.hidden = true;
      };
      var loadFu = function () {
        api("GET", "/api/me").then(function (res) {
          if (res && res.stats) paintFu(res.stats.open_followups || 0);
        }).catch(function () { /* cosmetic */ });
      };
      loadFu();
      bus.onEvent("followup", debounce(loadFu, 2000));
    }

    /* active maintenance badge */
    var mtBadge = qs("[data-nav-maintenance]");
    if (mtBadge) {
      var paintMt = function (n) {
        if (n > 0) { mtBadge.textContent = n > 99 ? "99+" : String(n); mtBadge.hidden = false; }
        else mtBadge.hidden = true;
      };
      var loadMt = function () {
        api("GET", "/api/me").then(function (res) {
          if (res && res.stats) paintMt(res.stats.active_maintenances || 0);
        }).catch(function () { /* cosmetic */ });
      };
      loadMt();
      bus.onEvent("maintenance", debounce(loadMt, 2000));
    }

    /* new sales leads badge */
    var prBadge = qs("[data-nav-prospects]");
    if (prBadge) {
      var paintPr = function (n) {
        if (n > 0) { prBadge.textContent = n > 99 ? "99+" : String(n); prBadge.hidden = false; }
        else prBadge.hidden = true;
      };
      var loadPr = function () {
        api("GET", "/api/me").then(function (res) {
          if (res && res.stats) paintPr(res.stats.new_prospects || 0);
        }).catch(function () { /* cosmetic */ });
      };
      loadPr();
      bus.onEvent("prospect", debounce(loadPr, 2000));
    }

    /* server-pushed notices */
    bus.onEvent("notice", function (p) {
      if (!p || !p.text) return;
      toast(p.text, p.level === "warn" ? "warn" : p.level === "error" ? "error" : "info");
    });

    /* A WhatsApp device that is not connected means the bot is deaf on that
       number, so it is announced in a large centred dialog on every page, not
       as a toast that scrolls away. Dismissing it snoozes that exact set of
       devices for ten minutes; a new device dropping, or the same one dropping
       again later, brings it back. The devices page is exempt: the cards there
       already show it and the dialog would sit on top of the pairing flow. */
    (function deviceAlarm() {
      if (WA.page === "devices" || WA.page === "login" || !qs("#modalRoot")) return;
      var SNOOZE_MS = 10 * 60 * 1000;
      var LABEL = { disconnected: "Terputus", logged_out: "Keluar dari WhatsApp (perlu pindai QR lagi)",
        connecting: "Sedang menghubungkan…", qr: "Menunggu pemindaian QR" };
      var shown = false, lastKey = "", closingOurselves = false;

      function offline(d) { return !(d.connected || d.status === "connected"); }
      function keyOf(list) { return list.map(function (d) { return d.id + ":" + d.status; }).sort().join("|"); }
      function snoozed(key) {
        try {
          return sessionStorage.getItem("devAlarmKey") === key && Date.now() < Number(sessionStorage.getItem("devAlarmUntil") || 0);
        } catch (e) { return false; }
      }
      function snooze(key) {
        try { sessionStorage.setItem("devAlarmKey", key); sessionStorage.setItem("devAlarmUntil", String(Date.now() + SNOOZE_MS)); }
        catch (e) { /* private mode */ }
      }

      function render(list, key) {
        var rows = list.map(function (d) {
          return el("li.dev-alarm-item", null, [
            el("span.dot.dot-danger"),
            el("div.grow", null, [
              el("strong", { text: d.name || "Perangkat" }),
              el("div.tiny.dim", { text: (LABEL[d.status] || d.status || "Tidak terhubung")
                + (d.jid ? " · " + d.jid.split("@")[0] : "")
                + (d.last_seen_at ? " · terakhir aktif " + relTime(d.last_seen_at) : "") })
            ])
          ]);
        });
        var body = el("div.dev-alarm", null, [
          el("div.dev-alarm-ico", { html: icon("warning", "ico-xl") }),
          el("h3", { text: list.length === 1 ? "Satu perangkat WhatsApp tidak terhubung" : list.length + " perangkat WhatsApp tidak terhubung" }),
          el("p", { text: "Selama terputus, bot tidak menerima dan tidak membalas pesan pelanggan di nomor ini. Pesan terjadwal dan laporan dari perangkat ini juga tertunda." }),
          el("ul.dev-alarm-list", null, rows),
          el("p.tiny.dim", { text: "Buka halaman Perangkat untuk menyambungkan ulang atau memindai QR. Dialog ini muncul lagi dalam 10 menit bila belum tersambung." })
        ]);
        var openBtn = el("a.btn.btn-primary", { href: "/devices", html: icon("device") + "<span>Buka halaman Perangkat</span>" });
        var later = el("button.btn", { type: "button", text: "Ingatkan 10 menit lagi" });
        later.addEventListener("click", function () { modal.close(); });
        var h = modal.open({
          title: "Perhatian: perangkat tidak terhubung", size: "wide", body: body, footer: [later, openBtn],
          onMount: function (bodyEl) { var card = bodyEl.closest(".modal-card"); if (card) card.classList.add("is-alarm"); },
          onClose: function () {
            shown = false;
            var card = qs("#modalRoot .modal-card"); if (card) card.classList.remove("is-alarm");
            if (!closingOurselves) snooze(key);
            closingOurselves = false;
          }
        });
        if (h) { shown = true; lastKey = key; }
      }

      var retry = null;
      function check() {
        api("GET", "/api/devices").then(function (list) {
          var bad = (list || []).filter(offline);
          if (!bad.length) {
            if (shown) { closingOurselves = true; modal.close(); toast("Semua perangkat WhatsApp tersambung kembali.", "success"); }
            return;
          }
          var key = keyOf(bad);
          if (shown && key === lastKey) return;
          if (!shown && snoozed(key)) return;
          if (modal.isOpen() && !shown) {
            // Somebody is in the middle of another dialog; come back shortly.
            if (!retry) retry = setTimeout(function () { retry = null; check(); }, 20000);
            return;
          }
          if (shown) { closingOurselves = true; modal.close(); }
          render(bad, key);
        }).catch(function () { /* the next event or poll tries again */ });
      }

      check();
      bus.onEvent("device", debounce(check, 1500));
      // Backstop for a dropped websocket: a slow poll keeps the alarm honest.
      setInterval(check, 2 * 60 * 1000);
    })();
  }

  /* ------------------------------------------------------------- helpers  */

  /** flip a button into a loading state; returns a restore function */
  function busy(btn, label) {
    if (!btn) return function () { };
    var html = btn.innerHTML, disabled = btn.disabled;
    btn.disabled = true; btn.classList.add("is-busy");
    btn.innerHTML = '<span class="spinner"></span>' + (label ? "<span>" + escapeHtml(label) + "</span>" : "");
    return function () { btn.innerHTML = html; btn.disabled = disabled; btn.classList.remove("is-busy"); };
  }

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text)
        .then(function () { toast("Disalin ke papan klip.", "success"); })
        .catch(function () { toast("Gagal menyalin.", "error"); });
    }
    var ta = el("textarea.offscreen", { value: text });
    document.body.appendChild(ta); ta.select();
    try { document.execCommand("copy"); toast("Disalin ke papan klip.", "success"); }
    catch (e) { toast("Gagal menyalin.", "error"); }
    ta.remove();
    return Promise.resolve();
  }

  /** read a bootstrapped JSON <script type="application/json" id="..."> */
  function bootstrap(id, fallback) {
    var node = document.getElementById(id);
    if (!node) return fallback;
    try { return JSON.parse(node.textContent); } catch (e) { return fallback; }
  }

  function skeletonRows(host, n, cls) {
    if (!host) return;
    host.textContent = "";
    for (var i = 0; i < (n || 4); i++) host.appendChild(el("div.skeleton", { "class": "skeleton " + (cls || "sk-row") }));
  }

  function emptyState(title, text, action) {
    var node = el("div.empty", null, [
      el("div.empty-art", { html: icon("info", "ico-lg") }),
      el("h3", { text: title }),
      el("p", { text: text || "" })
    ]);
    if (action) node.appendChild(action);
    return node;
  }

  function errorState(message, onRetry) {
    var btn = el("button.btn.btn-sm", { type: "button", text: "Coba lagi" });
    if (onRetry) btn.addEventListener("click", onRetry);
    return el("div.empty", null, [
      el("div.empty-art", { html: icon("warning", "ico-lg") }),
      el("h3", { text: "Gagal memuat data" }),
      el("p", { text: message || "Terjadi kesalahan." }),
      onRetry ? btn : null
    ]);
  }

  /* --------------------------------------------------- searchable select */

  /* Progressive enhancement over a native <select>, never a replacement.
     The <select> stays in the DOM and keeps owning the value: page scripts go
     on reading and writing `.value`, rewriting the options and listening for
     `change`. We only take the control out of sight and render a combobox
     beside it — a button with the selected label plus a popup holding a search
     box and the filtered list. Picking an option writes `select.value` and
     dispatches a real `change` event, so every existing listener fires.

     Which selects are enhanced:
     - `<select multiple>` is left alone entirely. It is a different control
       with a different interaction model (several values, shift-range
       selection); this combobox picks exactly one option.
     - `data-no-search`, on the select or on any ancestor, opts out.
     - Every other single-choice dropdown is enhanced, however short. A search
       box over three options is arguably noise, but a dashboard where some
       dropdowns search and others do not is worse: the operator cannot tell
       which is which without clicking. Consistency wins, and the search field
       simply goes unused on a short list.
     - A select with fewer than MIN_OPTIONS (2) options has nothing to choose
       between, so it is left as-is. Selects filled from the API start empty and
       cross that line later, so the document observer re-checks them whenever
       their options change. */

  var selectKit = (function () {
    var MIN_OPTIONS = 2;      // one option is not a choice, so nothing to search
    var MAX_ROWS = 300;       // keep a 5k-contact list from freezing the popup
    var LIST_ID = "waCbxList";
    var uid = 0;
    var registry = [];        // every enhanced select, for the light value poll
    var pop = null, searchEl = null, listEl = null;
    var openState = null;     // the state object whose popup is on screen

    /* Peranti sentuh diperlakukan berbeda di dua tempat di bawah, jadi
       pertanyaannya dijawab sekali di sini. Yang ditanya kemampuan peranti,
       bukan merek atau lebar layar: tablet dengan papan tuts layar juga kena,
       dan jendela desktop yang dikecilkan tidak. */
    function peranti_sentuh() {
      try {
        return !!(window.matchMedia &&
          window.matchMedia("(hover: none) and (pointer: coarse)").matches);
      } catch (e) { return false; }
    }
    var rows = [];            // rendered option rows, in visual order
    var activeRow = -1;
    var pollTimer = null;

    /* ---- text folding: case-insensitive and diacritic-tolerant ---------- */

    /* Folds per character so the folded string can be mapped back to offsets
       in the original label, which is what lets us highlight the matched run
       even when the label contains accents. */
    function fold(s) {
      var text = "", map = [], i, j, c;
      s = String(s == null ? "" : s);
      for (i = 0; i < s.length; i++) {
        c = s.charAt(i);
        try { c = c.normalize("NFD").replace(/[̀-ͯ]/g, ""); } catch (e) { /* older engines */ }
        c = c.toLowerCase();
        for (j = 0; j < c.length; j++) { text += c.charAt(j); map.push(i); }
      }
      return { text: text, map: map };
    }

    /* ---- reading the native select ------------------------------------- */

    function optionLabel(o) {
      return o.label || o.text || o.value || "";
    }

    function readItems(sel) {
      var out = [], opts = sel.options, i, o, p;
      for (i = 0; i < opts.length; i++) {
        o = opts[i];
        p = o.parentNode;
        var inGroup = p && p.tagName === "OPTGROUP";
        var label = optionLabel(o);
        out.push({
          index: i,
          label: label,
          folded: fold(label),
          group: inGroup ? (p.label || "") : "",
          disabled: !!(o.disabled || (inGroup && p.disabled))
        });
      }
      return out;
    }

    function currentLabel(sel) {
      if (!sel.options.length) return { text: "Tidak ada pilihan", empty: true };
      var i = sel.selectedIndex;
      if (i < 0) return { text: sel.getAttribute("data-placeholder") || "Pilih…", empty: true };
      var t = optionLabel(sel.options[i]);
      return { text: t || (sel.getAttribute("data-placeholder") || "Pilih…"), empty: !t };
    }

    /* ---- the trigger ---------------------------------------------------- */

    function syncLabel(st) {
      var cur = currentLabel(st.sel);
      st.valueCache = st.sel.value;
      st.indexCache = st.sel.selectedIndex;
      st.labelEl.textContent = cur.text;
      st.trigger.classList.toggle("is-empty", !!cur.empty);
      st.trigger.title = cur.empty ? "" : cur.text;
    }

    /* The scripts toggle these selects with the hidden attribute (the manual
       entry switch in the schedule and agent pickers does), and they disable
       them (the role select for your own account). Mirror both onto the
       trigger so the combobox follows the control it stands in for. */
    function syncState(st) {
      var hide = st.sel.hidden;
      if (st.trigger.hidden !== hide) st.trigger.hidden = hide;
      st.trigger.disabled = !!st.sel.disabled;
      if (openState === st && (hide || st.sel.disabled)) close(false);
    }

    function describe(st) {
      var sel = st.sel;
      var lbl = sel.getAttribute("aria-label");
      if (lbl) { st.trigger.setAttribute("aria-label", lbl); return; }
      var by = sel.getAttribute("aria-labelledby");
      if (by) { st.trigger.setAttribute("aria-labelledby", by); return; }
      var tag = sel.id ? document.querySelector('label[for="' + sel.id.replace(/"/g, '\\"') + '"]') : null;
      if (!tag) {
        var field = sel.closest ? sel.closest(".field") : null;
        if (field) tag = field.querySelector("label,.label");
      }
      if (!tag) return;
      var text = (tag.textContent || "").trim();
      if (text) st.trigger.setAttribute("aria-label", text);
    }

    /* ---- the shared popup ----------------------------------------------- */

    function ensurePop() {
      if (pop) return;
      pop = el("div.cbx-pop", { hidden: true });
      var box = el("div.cbx-search", { html: icon("search") });
      searchEl = el("input.cbx-input", {
        type: "text", autocomplete: "off", spellcheck: "false",
        placeholder: "Cari…", "aria-label": "Cari pilihan",
        "aria-controls": LIST_ID, "aria-autocomplete": "list", role: "searchbox"
      });
      box.appendChild(searchEl);
      listEl = el("div.cbx-list", { id: LIST_ID, role: "listbox", tabindex: "-1" });
      pop.appendChild(box);
      pop.appendChild(listEl);
      document.body.appendChild(pop);

      searchEl.addEventListener("input", function () {
        if (!openState) return;
        render(openState, searchEl.value);
        place();
      });
      pop.addEventListener("keydown", onPopKey);
      pop.addEventListener("mousedown", function (e) {
        // keep the search input focused when the list is clicked
        //
        // Hanya untuk tetikus. Di peranti sentuh tidak ada fokus yang perlu
        // dijaga, dan membatalkan mousedown di sana berisiko ikut membatalkan
        // click yang menyusul, jadi pilihan tidak bisa ditekan sama sekali.
        if (peranti_sentuh()) return;
        if (e.target !== searchEl) e.preventDefault();
      });
      listEl.addEventListener("click", function (e) {
        var row = e.target.closest ? e.target.closest(".cbx-opt") : null;
        if (!row) return;
        var k = Number(row.getAttribute("data-k"));
        if (!isNaN(k)) pick(k);
      });
      listEl.addEventListener("mousemove", function (e) {
        var row = e.target.closest ? e.target.closest(".cbx-opt") : null;
        if (!row) return;
        var k = Number(row.getAttribute("data-k"));
        if (!isNaN(k) && k !== activeRow) setActive(k, false);
      });

      document.addEventListener("click", function (e) {
        if (!openState) return;
        if (pop.contains(e.target) || e.target === openState.trigger ||
          (openState.trigger.contains && openState.trigger.contains(e.target))) return;
        close(false);
      });
      /* Dulu scroll dan resize langsung menutup popup, seperti menu aksi
         pesan. Di ponsel itu membuat filter tidak bisa dipakai sama sekali:
         papan tuts layar yang muncul saat kotak cari difokuskan datang sebagai
         resize di Android dan sebagai scroll di iOS, jadi popup menutup diri
         pada detik yang sama ia dibuka, dan dari luar terlihat seperti tombol
         yang tidak bisa ditekan.

         Sekarang keduanya hanya memasang ulang posisi. Yang menutup popup
         adalah hilangnya benda yang jadi jangkarnya, bukan gerakan layar. */
      function jangkar_hilang() {
        var t = openState && openState.trigger;
        if (!t || !document.contains(t)) return true;
        var r = t.getBoundingClientRect();
        var vh = document.documentElement.clientHeight;
        var vw = document.documentElement.clientWidth;
        // Benar-benar di luar layar, bukan sekadar terpotong di tepi.
        return r.bottom < 0 || r.top > vh || r.right < 0 || r.left > vw;
      }
      /* Capture so a scroll in any container — the inbox thread, the modal
         body, the page — is noticed. */
      document.addEventListener("scroll", function (e) {
        if (!openState) return;
        var t = e.target;
        if (t && t.nodeType === 1 && pop.contains(t)) return;
        if (jangkar_hilang()) close(false); else place();
      }, true);
      window.addEventListener("resize", function () {
        if (!openState) return;
        if (jangkar_hilang()) close(false); else place();
      });
    }

    /* Anchored with position:fixed against the trigger's bounding rect so no
       scrolling ancestor can clip it, flipped above when there is no room
       below, and clamped to the viewport so it never widens the document. */
    function place() {
      if (!openState) return;
      var r = openState.trigger.getBoundingClientRect();
      var vw = document.documentElement.clientWidth;
      var vh = document.documentElement.clientHeight;
      var w = Math.min(Math.max(r.width, 200), vw - 16);
      var left = Math.min(Math.max(8, r.left), Math.max(8, vw - w - 8));
      pop.style.width = Math.round(w) + "px";
      pop.style.left = Math.round(left) + "px";

      var below = vh - r.bottom - 14, above = r.top - 14;
      var room = Math.max(below, above);
      pop.style.maxHeight = Math.max(140, Math.min(340, room)) + "px";
      var h = pop.offsetHeight;
      var top = (below >= h || below >= above) ? r.bottom + 6 : r.top - h - 6;
      top = Math.max(8, Math.min(top, vh - h - 8));
      pop.style.top = Math.round(top) + "px";
    }

    /* ---- rendering the list --------------------------------------------- */

    function note(text) {
      return el("p.cbx-note", { text: text, role: "presentation" });
    }

    function render(st, query) {
      listEl.textContent = "";
      rows = []; activeRow = -1;
      var q = fold(query || "").text;
      var items = st.items, lastGroup = null, shown = 0, matched = 0, i;

      for (i = 0; i < items.length; i++) {
        var it = items[i], at = -1;
        if (q) {
          at = it.folded.text.indexOf(q);
          if (at < 0) continue;
        }
        matched++;
        if (shown >= MAX_ROWS) continue;
        if (it.group && it.group !== lastGroup) {
          listEl.appendChild(el("div.cbx-group", { text: it.group, role: "presentation" }));
        }
        if (!it.group) lastGroup = null; else lastGroup = it.group;

        var k = rows.length;
        var row = el("div.cbx-opt", {
          role: "option", id: "waCbxRow" + k, "data-k": String(k),
          "aria-selected": it.index === st.sel.selectedIndex ? "true" : "false"
        });
        if (it.disabled) row.setAttribute("aria-disabled", "true");
        var txt = el("span.cbx-txt");
        if (q && at >= 0) {
          var s = it.folded.map[at];
          var endIdx = at + q.length - 1;
          var e2 = endIdx < it.folded.map.length ? it.folded.map[endIdx] + 1 : it.label.length;
          txt.appendChild(document.createTextNode(it.label.slice(0, s)));
          txt.appendChild(el("mark", { text: it.label.slice(s, e2) }));
          txt.appendChild(document.createTextNode(it.label.slice(e2)));
        } else {
          txt.textContent = it.label;
        }
        row.appendChild(txt);
        if (it.index === st.sel.selectedIndex) row.insertAdjacentHTML("beforeend", icon("check"));
        listEl.appendChild(row);
        rows.push({ node: row, item: it });
        shown++;
      }

      if (!rows.length) {
        listEl.appendChild(note(st.items.length ? "Tidak ada hasil" : "Tidak ada pilihan"));
      } else if (matched > shown) {
        listEl.appendChild(note("Menampilkan " + shown + " dari " + matched + " hasil. Persempit pencarian."));
      }

      var start = -1;
      for (i = 0; i < rows.length; i++) {
        if (rows[i].item.index === st.sel.selectedIndex) { start = i; break; }
      }
      if (start < 0) {
        for (i = 0; i < rows.length; i++) { if (!rows[i].item.disabled) { start = i; break; } }
      }
      if (start >= 0) setActive(start, true);
      else searchEl.removeAttribute("aria-activedescendant");
    }

    function setActive(k, scroll) {
      if (activeRow >= 0 && rows[activeRow]) rows[activeRow].node.classList.remove("is-active");
      activeRow = k;
      var r = rows[k];
      if (!r) { searchEl.removeAttribute("aria-activedescendant"); return; }
      r.node.classList.add("is-active");
      searchEl.setAttribute("aria-activedescendant", r.node.id);
      if (scroll !== false && r.node.scrollIntoView) r.node.scrollIntoView({ block: "nearest" });
    }

    function move(step) {
      if (!rows.length) return;
      var k = activeRow;
      for (var n = 0; n < rows.length; n++) {
        k = (k + step + rows.length) % rows.length;
        if (!rows[k].item.disabled) { setActive(k); return; }
      }
    }

    function edge(which) {
      if (!rows.length) return;
      var i;
      if (which === "home") {
        for (i = 0; i < rows.length; i++) if (!rows[i].item.disabled) { setActive(i); return; }
      } else {
        for (i = rows.length - 1; i >= 0; i--) if (!rows[i].item.disabled) { setActive(i); return; }
      }
    }

    /* ---- open / close / pick -------------------------------------------- */

    function open(st) {
      ensurePop();
      if (openState) close(false);
      if (st.sel.disabled || st.sel.hidden) return;
      openState = st;
      st.items = readItems(st.sel);   // light poll of the select on every open
      syncLabel(st);
      st.trigger.setAttribute("aria-expanded", "true");
      pop.hidden = false;
      searchEl.value = "";
      render(st, "");
      place();
      /* Di ponsel fokus otomatis memanggil papan tuts layar, yang menutupi
         justru daftar yang hendak disaring. Kotak carinya tetap ada dan tetap
         bisa ditekan sendiri kalau daftarnya panjang. */
      if (!peranti_sentuh()) searchEl.focus();
      place();
    }

    function close(refocus) {
      if (!openState) return;
      var t = openState.trigger;
      openState = null; rows = []; activeRow = -1;
      pop.hidden = true;
      listEl.textContent = "";
      searchEl.value = "";
      searchEl.removeAttribute("aria-activedescendant");
      t.setAttribute("aria-expanded", "false");
      if (refocus && document.contains(t)) t.focus();
    }

    function pick(k) {
      var st = openState, r = rows[k];
      if (!st || !r || r.item.disabled) return;
      var sel = st.sel;
      var changed = sel.selectedIndex !== r.item.index;
      sel.selectedIndex = r.item.index;
      close(true);
      syncLabel(st);
      /* Native selects stay quiet when the same option is re-picked, so match
         that; otherwise fire the real events every existing listener expects. */
      if (changed) {
        sel.dispatchEvent(new Event("input", { bubbles: true }));
        sel.dispatchEvent(new Event("change", { bubbles: true }));
      }
    }

    function onPopKey(e) {
      if (!openState) return;
      var k = e.key;
      if (k === "Escape") {
        e.preventDefault();
        e.stopPropagation();   // an open popup must not also close the modal
        close(true);
      } else if (k === "Tab") {
        close(true);           // focus goes back to the trigger, then moves on
      } else if (k === "ArrowDown") {
        e.preventDefault(); move(1);
      } else if (k === "ArrowUp") {
        e.preventDefault(); move(-1);
      } else if (k === "Home") {
        e.preventDefault(); edge("home");
      } else if (k === "End") {
        e.preventDefault(); edge("end");
      } else if (k === "Enter") {
        e.preventDefault();
        e.stopPropagation();
        if (activeRow >= 0) pick(activeRow);
      }
    }

    /* ---- enhancement ----------------------------------------------------- */

    function eligible(sel) {
      if (!sel || sel.nodeType !== 1 || sel.tagName !== "SELECT") return false;
      if (sel.multiple) return false;
      if (sel.hasAttribute("data-no-search")) return false;
      if (sel.closest && sel.closest("[data-no-search]")) return false;
      if (sel.hasAttribute("data-search")) return true;
      return sel.options.length >= MIN_OPTIONS;
    }

    function enhance(sel) {
      if (!sel || sel.nodeType !== 1 || sel.tagName !== "SELECT") return null;
      if (sel.waCbx) return sel.waCbx;
      if (!eligible(sel)) return null;

      var st = { sel: sel, items: [], valueCache: null, indexCache: -2 };
      st.labelEl = el("span.cbx-value");
      st.trigger = el("button", {
        type: "button", id: "waCbx" + (++uid), role: "combobox",
        "aria-haspopup": "listbox", "aria-expanded": "false", "aria-controls": LIST_ID
      }, [st.labelEl]);
      /* Carry the select's own classes over so page styling still applies,
         then make sure `select` (the shared form look) is on exactly once. */
      var cls = String(sel.className || "").split(/\s+/).filter(function (c) {
        return c && c !== "select" && c !== "cbx-native";
      });
      cls.unshift("select");
      cls.push("cbx-trigger");
      st.trigger.className = cls.join(" ");
      sel.classList.add("cbx-native");
      sel.setAttribute("tabindex", "-1");
      sel.setAttribute("aria-hidden", "true");
      sel.waCbx = st;

      describe(st);
      syncLabel(st);
      syncState(st);
      if (sel.parentNode) sel.parentNode.insertBefore(st.trigger, sel.nextSibling);

      st.trigger.addEventListener("click", function (e) {
        e.preventDefault(); e.stopPropagation();
        if (openState === st) close(true); else open(st);
      });
      st.trigger.addEventListener("keydown", function (e) {
        if (e.key === "Enter" || e.key === " " || e.key === "Spacebar" ||
          e.key === "ArrowDown" || e.key === "ArrowUp") {
          e.preventDefault();
          open(st);
        }
      });
      st.trigger.addEventListener("mouseenter", function () { syncLabel(st); });
      sel.addEventListener("change", function () { syncLabel(st); });

      /* Catch up when other code rewrites the options or flips the select. */
      if (window.MutationObserver) {
        st.mo = new MutationObserver(function () {
          syncLabel(st);
          syncState(st);
          if (openState === st) {
            st.items = readItems(sel);
            render(st, searchEl.value);
            place();
          }
        });
        st.mo.observe(sel, {
          childList: true, subtree: true, characterData: true,
          attributes: true, attributeFilter: ["hidden", "disabled", "aria-label", "data-placeholder"]
        });
      }

      registry.push(st);
      startPoll();
      return st;
    }

    function consider(sel) {
      if (!sel || sel.tagName !== "SELECT") return;
      if (sel.waCbx) { syncLabel(sel.waCbx); syncState(sel.waCbx); }
      else enhance(sel);
    }

    function refresh(sel) {
      if (!sel) return null;
      if (!sel.waCbx) return enhance(sel);
      var st = sel.waCbx;
      syncLabel(st); syncState(st);
      if (openState === st) { st.items = readItems(sel); render(st, searchEl.value); place(); }
      return st;
    }

    function refreshAll(root) {
      qsa("select", root || document).forEach(consider);
    }

    /* A cheap safety net for the rare `select.value = x` that neither fires a
       change event nor touches the options. Two string compares per enhanced
       select, paused while the tab is hidden; it also reaps selects that went
       away with their modal. */
    function startPoll() {
      if (pollTimer || !registry.length) return;
      pollTimer = setInterval(function () {
        if (!registry.length) { clearInterval(pollTimer); pollTimer = null; return; }
        var keep = [], i, st;
        for (i = 0; i < registry.length; i++) {
          st = registry[i];
          if (!document.contains(st.sel)) {
            if (st.mo) st.mo.disconnect();
            if (st.trigger && st.trigger.parentNode) st.trigger.remove();
            st.sel.waCbx = null;
            continue;
          }
          keep.push(st);
          if (document.hidden) continue;
          if (st.valueCache !== st.sel.value || st.indexCache !== st.sel.selectedIndex) syncLabel(st);
        }
        registry = keep;
      }, 1200);
    }

    function watchDocument() {
      if (!window.MutationObserver) return;
      new MutationObserver(function (recs) {
        for (var i = 0; i < recs.length; i++) {
          var rec = recs[i], t = rec.target, j, n;
          if (t && t.nodeType === 1) {
            if (t.tagName === "SELECT") consider(t);
            else if ((t.tagName === "OPTION" || t.tagName === "OPTGROUP") && t.closest) consider(t.closest("select"));
          }
          for (j = 0; j < rec.addedNodes.length; j++) {
            n = rec.addedNodes[j];
            if (!n || n.nodeType !== 1) continue;
            if (n.tagName === "SELECT") consider(n);
            else if (n.querySelectorAll && n.getElementsByTagName("select").length) refreshAll(n);
          }
        }
      }).observe(document.documentElement, { childList: true, subtree: true });
    }

    function init() {
      ensurePop();
      refreshAll(document);
      watchDocument();
    }

    return {
      init: init,
      enhance: enhance,
      refresh: refresh,
      refreshAll: refreshAll,
      close: function () { close(false); },
      isEnhanced: function (sel) { return !!(sel && sel.waCbx); },
      minOptions: MIN_OPTIONS
    };
  })();

  /* --------------------------------------------------- paged table view */

  /* One component behind every list table in the dashboard: Pesan Terjadwal,
     Laporan Terjadwal, Aturan Balasan, Pengguna and the gateway keys. They all
     used to render their whole array at once, which is fine with twelve rows
     and unusable with four hundred.

     Division of labour. The page keeps owning its data, its own dropdown
     filters and its row markup; it hands over an array and a row builder and
     gets a controller back. The free-text query is applied on top of whatever
     array the page passed, so a page-level filter (the device dropdown on
     Aturan Balasan) and the box compose instead of fighting: the page narrows
     the array, the box narrows it again.

     The shell — filter box, table container, footer — is built once and then
     reused. Rebuilding it per keystroke would blur the filter box in the
     middle of a word, and rebuilding it per load would lose the page you were
     on. Only the rows and the footer text are redrawn.

     The pager sits outside the horizontally scrolling table box on purpose: a
     table wide enough to scroll sideways at phone width must not carry its own
     controls off screen with it.

     Nothing here uses innerHTML. Every cell in these tables can hold a
     customer name, a group name or a URL that came from outside, so values
     reach the DOM only as `text`, which el() assigns with textContent. */

  var PAGE_SIZES = [10, 25, 50];
  var tvSeq = 0;

  function tvClean(v) {
    return String(v === null || v === undefined ? "" : v).trim();
  }

  /**
   * tableView({host, label, columns, row, text, empty, perPage, onRender})
   *   host     element the table lives in (its contents are replaced)
   *   label    what the rows are, lowercase — names the filter box for
   *            screen readers ("Cari aturan"), which is the only wording
   *            that differs between tables
   *   columns  header cells: "Nama" or ["Terkirim", "right"]
   *   row      item -> <tr>, called only for the rows on screen
   *   text     item -> array of the strings the operator can see in that row;
   *            the filter matches against these and nothing else
   *   empty    {title, text, action} for "no data yet"; action may be a
   *            function returning a fresh node, since it is rebuilt per draw
   *   onRender callback with {total, matched, shown, from, to, page, pages,
   *            query} — pages use it to update their count badge
   * Returns {setItems, resetPage, clearQuery, refresh, matched, node}.
   */
  function tableView(opts) {
    opts = opts || {};
    var host = opts.host;
    if (!host) return null;

    var id = "tv" + (++tvSeq);
    var sizes = opts.sizes || PAGE_SIZES;
    var perPage = opts.perPage || sizes[0];
    var items = [], query = "", page = 1;

    /* ---- filter box ---- */
    var qInput = el("input.input.tv-q", {
      type: "search", id: id + "q", autocomplete: "off", spellcheck: "false",
      placeholder: "Cari…"
    });
    var bar = el("div.tv-bar", null, [
      el("label.sr-only", { "for": id + "q", text: opts.label ? "Cari " + opts.label : "Cari di tabel" }),
      qInput
    ]);

    /* ---- rows ---- */
    var wrap = el("div.table-wrap");

    /* ---- footer ---- */
    /* A plain <select> on purpose: WA.select enhances every single-choice
       dropdown in the document into the searchable combobox, this one
       included, so the control matches every other dropdown in the app. */
    var size = el("select.select.tv-size-select", { id: id + "s" }, sizes.map(function (n) {
      return el("option", { value: String(n), text: String(n) });
    }));
    size.value = String(perPage);
    /* role=status so the position is announced after paging or filtering;
       the buttons themselves carry no state worth announcing. */
    var countEl = el("p.tv-count", { role: "status", "aria-live": "polite" });
    var prev = el("button.btn.btn-sm.tv-prev", { type: "button", text: "Sebelumnya", "aria-label": "Halaman sebelumnya" });
    var next = el("button.btn.btn-sm.tv-next", { type: "button", text: "Berikutnya", "aria-label": "Halaman berikutnya" });
    var foot = el("div.tv-foot", null, [
      el("div.tv-size", null, [
        el("label.tv-size-label", { "for": id + "s", text: "Baris per halaman" }),
        size
      ]),
      countEl,
      el("div.tv-nav", null, [prev, next])
    ]);

    var shell = el("div.tv", null, [bar, wrap, foot]);

    /* ---- matching ---- */

    /* Fields are joined with a newline rather than a space so a multi-word
       query cannot match by straddling two columns that merely sit next to
       each other. Case is folded and both sides are trimmed. */
    function haystack(item) {
      var f = opts.text ? opts.text(item) : [];
      if (!Array.isArray(f)) f = [f];
      var out = [], i, s;
      for (i = 0; i < f.length; i++) {
        s = tvClean(f[i]);
        if (s) out.push(s);
      }
      return out.join("\n").toLowerCase();
    }

    function matching() {
      var q = query.trim().toLowerCase();
      if (!q) return items;
      return items.filter(function (it) { return haystack(it).indexOf(q) >= 0; });
    }

    /* ---- empty states: two different situations, two different words ---- */

    function blankState() {
      var e = opts.empty || {};
      var action = typeof e.action === "function" ? e.action() : null;
      return emptyState(e.title || "Belum ada data", e.text || "", action);
    }

    function noMatchState() {
      var btn = el("button.btn.btn-sm", { type: "button", text: "Hapus pencarian" });
      btn.addEventListener("click", function () { setQuery(""); qInput.focus(); });
      return emptyState("Tidak ada hasil",
        "Tidak ada baris yang cocok dengan “" + query.trim() + "”.", btn);
    }

    /* ---- drawing ---- */

    function draw() {
      // Re-mount after an error state replaced the host's contents.
      if (host.firstChild !== shell || host.childNodes.length !== 1) {
        host.textContent = "";
        host.appendChild(shell);
      }

      var rows = matching();
      var matched = rows.length;
      var pages = Math.max(1, Math.ceil(matched / perPage));
      // Deleting the last row of the last page must not strand the operator
      // on a page that no longer exists.
      if (page > pages) page = pages;
      if (page < 1) page = 1;
      var start = (page - 1) * perPage;
      var slice = rows.slice(start, start + perPage);

      wrap.textContent = "";
      if (!matched) {
        wrap.appendChild(items.length ? noMatchState() : blankState());
      } else {
        wrap.appendChild(el("table.table", null, [
          el("thead", null, [el("tr", null, (opts.columns || []).map(function (c) {
            var head = Array.isArray(c) ? c : [c, null];
            return el("th", { text: head[0], "class": head[1] || null });
          }))]),
          el("tbody", null, slice.map(function (it) { return opts.row(it); }))
        ]));
      }

      var from = matched ? start + 1 : 0;
      var to = Math.min(start + perPage, matched);
      countEl.textContent = matched
        ? from + "–" + to + " dari " + fmtNum(matched) + " · Halaman " + page + " dari " + pages
        : "0 dari 0";
      // Disabled, not hidden: the row of controls keeps its shape at both ends.
      prev.disabled = page <= 1;
      next.disabled = page >= pages;
      // With nothing loaded at all there is nothing to filter or page through.
      bar.hidden = !items.length;
      foot.hidden = !items.length;

      if (opts.onRender) {
        opts.onRender({
          total: items.length, matched: matched, shown: slice.length,
          from: from, to: to, page: page, pages: pages, query: query
        });
      }
      return matched;
    }

    function setQuery(v) {
      query = String(v || "");
      if (qInput.value !== query) qInput.value = query;
      page = 1;              // a narrower list makes page 7 meaningless
      draw();
    }

    /* ---- wiring ---- */

    qInput.addEventListener("input", function () { setQuery(qInput.value); });
    qInput.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && qInput.value) { e.stopPropagation(); setQuery(""); }
    });

    size.addEventListener("change", function () {
      var n = Number(size.value) || sizes[0];
      // Keep the first row currently on screen on screen.
      var anchor = (page - 1) * perPage;
      perPage = n;
      page = Math.floor(anchor / perPage) + 1;
      draw();
    });

    function go(delta, btn) {
      page += delta;
      draw();
      // A button that just went disabled would drop focus onto the document.
      if (btn && btn.disabled) (delta < 0 ? next : prev).focus();
    }
    prev.addEventListener("click", function () { go(-1, prev); });
    next.addEventListener("click", function () { go(1, next); });

    return {
      /** replace the rows; keeps the query and, where it still exists, the page */
      setItems: function (list) { items = Array.isArray(list) ? list : []; return draw(); },
      /** back to page one, query untouched — for when a page-level filter changes */
      resetPage: function () { page = 1; draw(); },
      clearQuery: function () { setQuery(""); },
      refresh: draw,
      matched: function () { return matching().length; },
      node: shell
    };
  }

  /* ------------------------------------------------------------ cacti    */

  /* A Cacti graph schedule used to carry a whole pasted URL. It now carries
     only the two things that ever differ — the graph id and the time window —
     while the server address lives once in Pengaturan › Cacti.

     This is the *preview* builder: it renders the address the operator is
     about to commit to, so a wrong base URL shows up while editing instead of
     after the first silent failure. The authority at fetch time is the Go side
     (internal/cacti), and if the two ever drift the preview is the one that is
     wrong — keep the shape below matching cacti.GraphURL. */

  var cacti = (function () {
    // Offered windows, in seconds. Anything else positive is still accepted by
    // the server; these are just the ones worth one click.
    var RANGES = [
      [3600, "1 jam"],
      [21600, "6 jam"],
      [86400, "24 jam"],
      [604800, "7 hari"],
      [2592000, "30 hari"]
    ];
    // Both mirror internal/cacti: DefaultRangeSeconds and GraphEndOffsetSeconds.
    var DEFAULT_RANGE = 86400;
    var END_OFFSET = 300;

    /** "24 jam" for an offered window, a derived label for anything else */
    function rangeLabel(secs) {
      var n = Number(secs) || 0;
      for (var i = 0; i < RANGES.length; i++) if (RANGES[i][0] === n) return RANGES[i][1];
      if (n <= 0) return "";
      if (n % 86400 === 0) return (n / 86400) + " hari";
      if (n % 3600 === 0) return (n / 3600) + " jam";
      return fmtNum(n) + " detik";
    }

    /* Mirrors cacti.NormalizeBaseURL for the shapes an operator actually has
       in the clipboard: the installation root, the root with trailing slashes,
       or a whole graph_image.php address with its query. Returns "" for
       anything without an http(s) scheme and a host. */
    function normalizeBase(raw) {
      var s = String(raw == null ? "" : raw).trim();
      var i = s.indexOf("://");
      if (i < 0) return "";
      var scheme = s.slice(0, i).toLowerCase();
      if (scheme !== "http" && scheme !== "https") return "";
      var rest = s.slice(i + 3).split("#")[0].split("?")[0];
      var cut = rest.indexOf("/");
      var host = cut < 0 ? rest : rest.slice(0, cut);
      if (!host) return "";
      var path = (cut < 0 ? "" : rest.slice(cut)).replace(/\/+$/, "");
      // A last segment carrying a dot is a file (graph_image.php, graph.php);
      // the installation root is its directory.
      var segs = path.split("/");
      if (segs.length && segs[segs.length - 1].indexOf(".") >= 0) segs.pop();
      path = segs.join("/").replace(/\/+$/, "");
      return scheme + "://" + host + path;
    }

    /** the graph image address for an id and a window; "" when either is unusable */
    function url(base, id, secs) {
      var root = normalizeBase(base);
      id = String(id == null ? "" : id).trim();
      var n = Number(secs);
      if (!(n > 0)) n = DEFAULT_RANGE;
      if (!root || !/^\d+$/.test(id)) return "";
      return root + "/graph_image.php?local_graph_id=" + id +
        "&rra_id=0&graph_start=-" + n + "&graph_end=-" + END_OFFSET;
    }

    /* Reads the id and the window back out of a legacy pasted URL so an
       operator converting one does not have to retype what is already there.
       Returns {id, range}; either may be empty when the URL does not say. */
    function fromURL(raw) {
      var s = String(raw == null ? "" : raw);
      var id = s.match(/[?&](?:local_)?graph_id=(\d+)/);
      // Only a relative start is a window. An absolute timestamp is the bug
      // this feature exists to end, so it is deliberately not carried over.
      var start = s.match(/[?&]graph_start=-(\d+)\b/);
      return { id: id ? id[1] : "", range: start ? Number(start[1]) : 0 };
    }

    return {
      RANGES: RANGES, DEFAULT_RANGE: DEFAULT_RANGE, END_OFFSET: END_OFFSET,
      rangeLabel: rangeLabel, normalizeBase: normalizeBase, url: url, fromURL: fromURL
    };
  })();

  /* ------------------------------------------------------------- exports  */

  WA.cacti = cacti;
  WA.api = api;
  WA.toast = toast;
  WA.confirmDialog = confirmDialog;
  WA.modal = modal;
  WA.select = selectKit;
  WA.theme = theme;
  WA.cssVar = cssVar;
  WA.onEvent = bus.onEvent;
  WA.connState = bus.state;
  WA.escapeHtml = escapeHtml;
  WA.initials = initials;
  WA.debounce = debounce;
  WA.el = el;
  WA.qs = qs;
  WA.qsa = qsa;
  WA.icon = icon;
  WA.busy = busy;
  WA.copyText = copyText;
  WA.bootstrap = bootstrap;
  WA.skeletonRows = skeletonRows;
  WA.emptyState = emptyState;
  WA.tableView = tableView;
  WA.errorState = errorState;
  WA.fmtTime = fmtTime;
  WA.fmtDate = fmtDate;
  WA.fmtDateTime = fmtDateTime;
  WA.fmtDayLong = fmtDayLong;
  WA.fmtNum = fmtNum;
  WA.dayLabel = dayLabel;
  WA.relTime = relTime;
  WA.shortTime = shortTime;
  WA.isSameDay = isSameDay;
  WA.page = document.body ? document.body.dataset.page : "";
  WA.user = document.body ? document.body.dataset.user : "";
  WA.role = document.body ? document.body.dataset.role : "";

  /* ---------------------------------------------------------------- boot  */

  function boot() {
    WA.page = document.body.dataset.page || "";
    WA.user = document.body.dataset.user || "";
    WA.role = document.body.dataset.role || "";
    initChrome();
    selectKit.init();
    bus.connect();
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", boot);
  else boot();
})();

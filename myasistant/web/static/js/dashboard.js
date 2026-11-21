/* MyAsistant — dashboard: stat tiles, hand-built SVG charts, device list, activity feed. */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "dashboard") return;
  var W = window.WA, el = W.el, qs = W.qs, qsa = W.qsa;

  var NS = "http://www.w3.org/2000/svg";
  var state = { data: null, loading: false };

  function svg(tag, attrs) {
    var n = document.createElementNS(NS, tag);
    if (attrs) Object.keys(attrs).forEach(function (k) {
      if (attrs[k] === null || attrs[k] === undefined) return;
      n.setAttribute(k, attrs[k]);
    });
    return n;
  }
  function palette() {
    return {
      in: W.cssVar("--chart-in", "#10b981"),
      out: W.cssVar("--chart-out", "#8b5cf6"),
      grid: W.cssVar("--chart-grid", "#e2e8f0"),
      axis: W.cssVar("--chart-axis", "#94a3b8")
    };
  }
  function niceMax(v) {
    if (v <= 4) return 4;
    var mag = Math.pow(10, Math.floor(Math.log10(v)));
    var steps = [1, 2, 2.5, 5, 10];
    for (var i = 0; i < steps.length; i++) {
      if (steps[i] * mag >= v) return Math.ceil(steps[i] * mag);
    }
    return Math.ceil(v);
  }

  /* --------------------------------------------------------------- tooltip */

  function attachTip(host, svgNode, columns) {
    var tip = el("div.chart-tip", { hidden: true });
    host.appendChild(tip);
    function hide() { tip.hidden = true; }
    columns.forEach(function (col) {
      col.hit.addEventListener("mouseenter", function () {
        tip.textContent = "";
        tip.appendChild(el("strong", { text: col.label }));
        tip.appendChild(el("br"));
        tip.appendChild(el("span", { text: "Masuk: " + W.fmtNum(col.in) }));
        tip.appendChild(el("br"));
        tip.appendChild(el("span", { text: "Keluar: " + W.fmtNum(col.out) }));
        var box = svgNode.getBoundingClientRect(), hbox = host.getBoundingClientRect();
        tip.style.setProperty("--x", (box.left - hbox.left + col.cx * (box.width / col.vbWidth)) + "px");
        tip.style.setProperty("--y", (box.top - hbox.top + 10) + "px");
        tip.hidden = false;
      });
      col.hit.addEventListener("mouseleave", hide);
    });
    svgNode.addEventListener("mouseleave", hide);
  }

  /* ------------------------------------------------------- grouped bars    */

  function renderBars(host, rows) {
    host.textContent = "";
    if (!rows || !rows.length) { host.appendChild(W.emptyState("Belum ada lalu lintas", "Pesan yang masuk akan muncul di grafik ini.")); return; }
    var c = palette();
    var w = Math.max(320, host.clientWidth || 640), h = 200;
    var pad = { t: 12, r: 8, b: 26, l: 34 };
    var iw = w - pad.l - pad.r, ih = h - pad.t - pad.b;
    var max = niceMax(rows.reduce(function (m, r) { return Math.max(m, r.in || 0, r.out || 0); }, 0));
    var slot = iw / rows.length;
    var bw = Math.max(2, Math.min(9, slot / 2 - 2));

    var s = svg("svg", { "class": "chart", viewBox: "0 0 " + w + " " + h, width: "100%", height: h,
      role: "img", "aria-label": "Grafik batang pesan masuk dan keluar per jam" });

    for (var i = 0; i <= 4; i++) {
      var y = pad.t + ih - (ih * i / 4);
      s.appendChild(svg("line", { "class": "grid-line", x1: pad.l, x2: w - pad.r, y1: y, y2: y }));
      var t = svg("text", { x: pad.l - 7, y: y + 3.5, "text-anchor": "end" });
      t.textContent = W.fmtNum(Math.round(max * i / 4));
      s.appendChild(t);
    }

    var cols = [];
    rows.forEach(function (r, idx) {
      var cx = pad.l + slot * idx + slot / 2;
      var g = svg("g", null);
      [["in", c.in, -1], ["out", c.out, 1]].forEach(function (def) {
        var v = r[def[0]] || 0;
        var bh = max ? Math.max(v > 0 ? 2 : 0, (v / max) * ih) : 0;
        if (!bh) return;
        g.appendChild(svg("rect", {
          "class": "bar", x: cx + (def[2] < 0 ? -bw - 1 : 1), y: pad.t + ih - bh,
          width: bw, height: bh, rx: Math.min(3, bw / 2), fill: def[1]
        }));
      });
      var hit = svg("rect", { x: pad.l + slot * idx, y: pad.t, width: slot, height: ih, fill: "transparent" });
      g.insertBefore(hit, g.firstChild);
      s.appendChild(g);
      cols.push({ hit: hit, cx: cx, label: r.label, in: r.in || 0, out: r.out || 0, vbWidth: w });

      var step = rows.length > 16 ? 4 : rows.length > 8 ? 2 : 1;
      if (idx % step === 0) {
        var lt = svg("text", { x: cx, y: h - 8, "text-anchor": "middle" });
        lt.textContent = r.label;
        s.appendChild(lt);
      }
    });

    s.appendChild(svg("line", { "class": "grid-line", x1: pad.l, x2: w - pad.r, y1: pad.t + ih, y2: pad.t + ih }));
    host.appendChild(s);
    attachTip(host, s, cols);
  }

  /* ------------------------------------------------------- smooth area     */

  function smoothPath(pts) {
    if (pts.length < 2) return pts.length ? "M" + pts[0][0] + "," + pts[0][1] : "";
    var d = "M" + pts[0][0] + "," + pts[0][1];
    for (var i = 0; i < pts.length - 1; i++) {
      var p0 = pts[i - 1] || pts[i], p1 = pts[i], p2 = pts[i + 1], p3 = pts[i + 2] || p2;
      var c1x = p1[0] + (p2[0] - p0[0]) / 6, c1y = p1[1] + (p2[1] - p0[1]) / 6;
      var c2x = p2[0] - (p3[0] - p1[0]) / 6, c2y = p2[1] - (p3[1] - p1[1]) / 6;
      d += "C" + c1x.toFixed(2) + "," + c1y.toFixed(2) + " " + c2x.toFixed(2) + "," + c2y.toFixed(2) +
        " " + p2[0].toFixed(2) + "," + p2[1].toFixed(2);
    }
    return d;
  }

  function renderArea(host, rows) {
    host.textContent = "";
    if (!rows || !rows.length) { host.appendChild(W.emptyState("Belum ada data harian", "Tren akan terbentuk setelah beberapa hari pemakaian.")); return; }
    var c = palette();
    var w = Math.max(320, host.clientWidth || 640), h = 200;
    var pad = { t: 12, r: 10, b: 26, l: 34 };
    var iw = w - pad.l - pad.r, ih = h - pad.t - pad.b;
    var max = niceMax(rows.reduce(function (m, r) { return Math.max(m, r.in || 0, r.out || 0); }, 0));
    var stepX = rows.length > 1 ? iw / (rows.length - 1) : 0;
    var uid = "g" + Math.random().toString(36).slice(2, 8);

    var s = svg("svg", { "class": "chart", viewBox: "0 0 " + w + " " + h, width: "100%", height: h,
      role: "img", "aria-label": "Grafik garis tren pesan 14 hari" });

    var defs = svg("defs", null);
    [["in", c.in], ["out", c.out]].forEach(function (def) {
      var lg = svg("linearGradient", { id: uid + def[0], x1: "0", y1: "0", x2: "0", y2: "1" });
      lg.appendChild(svg("stop", { offset: "0%", "stop-color": def[1], "stop-opacity": ".28" }));
      lg.appendChild(svg("stop", { offset: "100%", "stop-color": def[1], "stop-opacity": "0" }));
      defs.appendChild(lg);
    });
    s.appendChild(defs);

    for (var i = 0; i <= 4; i++) {
      var y = pad.t + ih - (ih * i / 4);
      s.appendChild(svg("line", { "class": "grid-line", x1: pad.l, x2: w - pad.r, y1: y, y2: y }));
      var t = svg("text", { x: pad.l - 7, y: y + 3.5, "text-anchor": "end" });
      t.textContent = W.fmtNum(Math.round(max * i / 4));
      s.appendChild(t);
    }

    function pointsFor(key) {
      return rows.map(function (r, idx) {
        return [pad.l + stepX * idx, pad.t + ih - (max ? ((r[key] || 0) / max) * ih : 0)];
      });
    }

    [["in", c.in], ["out", c.out]].forEach(function (def) {
      var pts = pointsFor(def[0]);
      var line = smoothPath(pts);
      s.appendChild(svg("path", {
        d: line + "L" + pts[pts.length - 1][0] + "," + (pad.t + ih) + "L" + pts[0][0] + "," + (pad.t + ih) + "Z",
        fill: "url(#" + uid + def[0] + ")", stroke: "none"
      }));
      s.appendChild(svg("path", { d: line, fill: "none", stroke: def[1], "stroke-width": "2",
        "stroke-linecap": "round", "stroke-linejoin": "round" }));
    });

    var cols = [];
    var inPts = pointsFor("in"), outPts = pointsFor("out");
    rows.forEach(function (r, idx) {
      var cx = pad.l + stepX * idx;
      var hit = svg("rect", { x: cx - stepX / 2, y: pad.t, width: Math.max(stepX, 8), height: ih, fill: "transparent" });
      s.appendChild(hit);
      s.appendChild(svg("circle", { cx: cx, cy: inPts[idx][1], r: 2.4, fill: c.in }));
      s.appendChild(svg("circle", { cx: cx, cy: outPts[idx][1], r: 2.4, fill: c.out }));
      cols.push({ hit: hit, cx: cx, label: labelDay(r.label), in: r.in || 0, out: r.out || 0, vbWidth: w });
      var step = rows.length > 10 ? 3 : 2;
      if (idx % step === 0 || idx === rows.length - 1) {
        var lt = svg("text", { x: cx, y: h - 8, "text-anchor": idx === 0 ? "start" : idx === rows.length - 1 ? "end" : "middle" });
        lt.textContent = labelDay(r.label);
        s.appendChild(lt);
      }
    });

    host.appendChild(s);
    attachTip(host, s, cols);
  }

  function labelDay(v) {
    var d = new Date(String(v) + "T00:00:00");
    if (isNaN(d.getTime())) return String(v);
    return d.getDate() + "/" + (d.getMonth() + 1);
  }

  /* ----------------------------------------------------------- sections    */

  function paintStats(st) {
    function set(key, val, sub) {
      var n = qs('[data-stat="' + key + '"]');
      if (n) n.textContent = W.fmtNum(val || 0);
      if (sub) { var s = qs('[data-stat-sub="' + key + '"]'); if (s) s.textContent = sub; }
    }
    set("messages_today", st.messages_today, W.fmtNum(st.incoming_today || 0) + " masuk · " + W.fmtNum(st.outgoing_today || 0) + " keluar");
    set("ai_replies_today", st.ai_replies_today, W.fmtNum(st.manual_replies_today || 0) + " balasan manual");
    set("chats", st.chats, W.fmtNum(st.groups || 0) + " grup · " + W.fmtNum(st.private_chats || 0) + " pribadi");
    set("devices_online", st.devices_online, "dari " + W.fmtNum(st.devices || 0) + " perangkat");
    set("active_schedules", st.active_schedules, W.fmtNum(st.unread_chats || 0) + " chat belum dibaca");
    set("reports", st.reports, W.fmtNum(st.messages_total || 0) + " pesan tersimpan");
  }

  function paintTopChats(rows) {
    var host = qs("[data-top-chats]");
    host.textContent = "";
    if (!rows || !rows.length) {
      host.appendChild(W.emptyState("Belum ada percakapan", "Chat teraktif akan tampil di sini."));
      return;
    }
    var max = rows.reduce(function (m, r) { return Math.max(m, r.count || 0); }, 0) || 1;
    rows.forEach(function (r) {
      var pct = Math.round(((r.count || 0) / max) * 100);
      var bar = el("div.hbar-track", null, [el("div.hbar-fill")]);
      bar.firstChild.style.setProperty("--w", pct + "%");
      host.appendChild(el("div.top-chat", null, [
        el("span.avatar.avatar-sm" + (r.is_group ? ".avatar-group" : ""), { text: W.initials(r.name || r.jid), "aria-hidden": "true" }),
        el("span.truncate.grow", { text: r.name || r.jid, title: r.jid || "" }),
        el("span.bar", null, [bar]),
        el("b.num.small", { text: W.fmtNum(r.count || 0) })
      ]));
    });
  }

  var DEV_LABEL = { connected: "Terhubung", connecting: "Menghubungkan", qr: "Menunggu QR",
    disconnected: "Terputus", logged_out: "Keluar" };

  function paintDevices(rows) {
    var host = qs("[data-devices]");
    host.textContent = "";
    if (!rows || !rows.length) {
      host.appendChild(W.emptyState("Belum ada perangkat", "Tambahkan perangkat WhatsApp untuk mulai menerima pesan.",
        el("a.btn.btn-sm.btn-primary", { href: "/devices", text: "Tambah perangkat" })));
      return;
    }
    rows.forEach(function (d) {
      var online = d.connected || d.status === "connected";
      var action;
      if (online) {
        action = el("span.badge.badge-success", { text: "Online" });
      } else {
        action = el("button.btn.btn-sm", { type: "button", "data-connect": d.id, html: W.icon("refresh") + "<span>Hubungkan</span>" });
        action.addEventListener("click", function () {
          var undo = W.busy(action);
          W.api("POST", "/api/devices/" + encodeURIComponent(d.id) + "/connect")
            .then(function () { W.toast("Menghubungkan " + (d.name || "perangkat") + "…", "info"); })
            .catch(function (e) { W.toast(e.message, "error"); })
            .then(undo);
        });
      }
      host.appendChild(el("div.dev-row", null, [
        el("span.dot" + (online ? ".dot-success.dot-live" : d.status === "connecting" || d.status === "qr" ? ".dot-warning" : ".dot-idle")),
        el("span.grow.truncate", null, [
          el("strong", { text: d.name || "Perangkat" }),
          el("small", { text: d.jid || DEV_LABEL[d.status] || "belum terhubung" })
        ]),
        action
      ]));
    });
  }

  function activityNode(a) {
    return el("div.feed-item", null, [
      el("span.feed-dot"),
      el("div.feed-body.grow", null, [
        el("div", null, [el("strong", { text: a.actor || "sistem" }), document.createTextNode(" " + (a.action || ""))]),
        a.detail ? el("div.tiny.dim.clamp-2", { text: a.detail }) : null
      ]),
      el("span.feed-time", { text: W.relTime(a.created_at), title: W.fmtDateTime(a.created_at) })
    ]);
  }

  function paintActivity(rows) {
    var host = qs("[data-activity]");
    host.textContent = "";
    var count = qs("[data-feed-count]");
    if (count) count.textContent = W.fmtNum((rows || []).length);
    if (!rows || !rows.length) {
      host.appendChild(W.emptyState("Belum ada aktivitas", "Semua tindakan operator dan bot akan tercatat di sini."));
      return;
    }
    var feed = el("div.feed");
    rows.forEach(function (a) { feed.appendChild(activityNode(a)); });
    host.appendChild(feed);
  }

  /* ----------------------------------------------------------- load        */

  function render() {
    if (!state.data) return;
    var d = state.data;
    paintStats(d.stats || {});
    renderBars(qs('[data-chart="hour"]'), d.per_hour || []);
    renderArea(qs('[data-chart="day"]'), d.per_day || []);
    paintTopChats(d.top_chats || []);
    paintDevices(d.devices || []);
    paintActivity(d.activity || []);
    var stamp = qs("[data-updated]");
    if (stamp) stamp.textContent = "Diperbarui " + W.fmtTime(new Date());
  }

  function load() {
    if (state.loading) return;
    state.loading = true;
    W.api("GET", "/api/stats").then(function (res) {
      state.data = res || {};
      render();
    }).catch(function (err) {
      W.toast(err.message, "error");
      var hour = qs('[data-chart="hour"]');
      if (hour) { hour.textContent = ""; hour.appendChild(W.errorState(err.message, load)); }
    }).then(function () { state.loading = false; });
  }

  qsa("[data-refresh]").forEach(function (b) {
    b.addEventListener("click", function () { var undo = W.busy(b, "Memuat"); load(); setTimeout(undo, 600); });
  });

  document.addEventListener("wa:theme", render);
  window.addEventListener("resize", W.debounce(function () {
    if (!state.data) return;
    renderBars(qs('[data-chart="hour"]'), state.data.per_hour || []);
    renderArea(qs('[data-chart="day"]'), state.data.per_day || []);
  }, 220));

  var bump = W.debounce(load, 6000);
  W.onEvent("message", function (m) {
    bump();
    if (!state.data) return;
    var st = state.data.stats || (state.data.stats = {});
    st.messages_today = (st.messages_today || 0) + 1;
    if (m && m.from_me) {
      st.outgoing_today = (st.outgoing_today || 0) + 1;
      if (m.source === "ai") st.ai_replies_today = (st.ai_replies_today || 0) + 1;
      if (m.source === "manual") st.manual_replies_today = (st.manual_replies_today || 0) + 1;
    } else {
      st.incoming_today = (st.incoming_today || 0) + 1;
    }
    paintStats(st);
  });
  W.onEvent("device", function () { bump(); });
  W.onEvent("report", function () { bump(); });

  setInterval(load, 120000);
  load();
})();

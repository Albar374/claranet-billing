/* MyAsistant — Laporan Chat: handled vs not, problems, causes, fixes, shares. */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "chat_report") return;
  var W = window.WA, el = W.el, qs = W.qs, qsa = W.qsa;

  var form = qs("[data-range]");
  var preset = qs("[data-preset]");
  function pad(n) { return (n < 10 ? "0" : "") + n; }
  function ymd(d) { return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate()); }
  /* The hour-scale presets cannot be expressed as a pair of dates, so they are
     resolved on the server and sent as range=. The day presets stay as they
     were: the browser fills the date boxes, which keeps "Rentang kustom"
     working as an edit of whatever was last applied. */
  var QUICK = { "1h": 1, "12h": 1, "today": 1 };
  function isQuick(v) { return !!QUICK[v]; }

  function applyPreset(v) {
    var now = new Date(), from = new Date(now);
    if (v === "custom") return;
    if (isQuick(v)) {
      /* The date boxes would lie about an hour-long period, so they are
         emptied and disabled while a quick range is active. */
      form.elements.from.value = "";
      form.elements.to.value = "";
    } else if (v === "month") {
      from = new Date(now.getFullYear(), now.getMonth(), 1);
      form.elements.from.value = ymd(from);
      form.elements.to.value = ymd(now);
    } else {
      from.setDate(now.getDate() - Number(v));
      form.elements.from.value = ymd(from);
      form.elements.to.value = ymd(now);
    }
    [form.elements.from, form.elements.to].forEach(function (i) { i.disabled = isQuick(v); });
  }
  applyPreset(preset.value);
  preset.addEventListener("change", function () { applyPreset(preset.value); load(); });
  form.addEventListener("submit", function (e) {
    e.preventDefault();
    /* Editing the dates means a custom range; changing only the status keeps
       whichever range is applied, including a quick one. */
    if (!isQuick(preset.value)) preset.value = "custom";
    load();
  });
  qs("[data-status]").addEventListener("change", function () { load(); });

  var STATUS = { open: ["Terbuka", "badge-warning"], progress: ["Diproses", "badge-info"], done: ["Selesai", "badge-success"] };
  var CATEGORY = { gangguan: "Gangguan", tagihan: "Tagihan", permintaan: "Permintaan", lainnya: "Lainnya" };

  function bars(host, list, emptyText) {
    host.textContent = "";
    if (!list || !list.length) { host.appendChild(el("p.dim.small", { text: emptyText || "Belum ada data pada periode ini." })); return; }
    var max = list.reduce(function (m, s) { return Math.max(m, s.percent || 0); }, 0) || 1;
    list.forEach(function (s) {
      var fill = el("div.hbar-fill");
      fill.style.setProperty("--w", Math.round((s.percent || 0) / max * 100) + "%");
      host.appendChild(el("div.hbar-row", null, [
        el("span.truncate", { text: s.label, title: s.label }),
        el("div.hbar-track", null, [fill]),
        el("b.num.small", { text: (s.percent || 0).toLocaleString("id-ID") + "% (" + W.fmtNum(s.count) + ")" })
      ]));
    });
  }

  /* --- donut pie (hand-rolled inline SVG, no library) ------------------- */

  function svg(tag, attrs) {
    var n = document.createElementNS("http://www.w3.org/2000/svg", tag);
    if (attrs) Object.keys(attrs).forEach(function (k) {
      if (k === "text") n.textContent = attrs[k]; else n.setAttribute(k, attrs[k]);
    });
    return n;
  }
  /* The validated categorical palette, fixed order, light/dark aware (CSS vars
     --cat-1..8 in app.css; see the dataviz skill). Colour follows the slice's
     position, never its rank, so a status filter never repaints survivors. */
  function palette() {
    var out = [];
    for (var i = 1; i <= 8; i++) out.push(W.cssVar("--cat-" + i, "#888"));
    return out;
  }

  /* A donut drawn as stroked arcs on one circle: robust at 100% (a single
     slice is a full ring) and gives a clean 2px gap between fills. Identity is
     carried by the legend beside it, never colour alone. */
  function pie(host, list, emptyText) {
    host.textContent = "";
    list = (list || []).filter(function (s) { return (s.count || 0) > 0; });
    var total = list.reduce(function (m, s) { return m + (s.count || 0); }, 0);
    if (!total) { host.appendChild(el("p.dim.small", { text: emptyText || "Belum ada data pada periode ini." })); return; }
    var pal = palette();
    var cx = 60, cy = 60, thick = 22, rad = 44, C = 2 * Math.PI * rad;
    var gap = list.length > 1 ? 1.6 : 0;
    var s = svg("svg", { viewBox: "0 0 120 120", class: "pie-svg", role: "img", "aria-label": "Diagram lingkaran" });
    var g = svg("g", { transform: "rotate(-90 " + cx + " " + cy + ")" });
    var acc = 0;
    list.forEach(function (sh, i) {
      var len = (sh.count / total) * C;
      var c = svg("circle", {
        cx: cx, cy: cy, r: rad, fill: "none", stroke: pal[i % pal.length], "stroke-width": thick,
        "stroke-dasharray": Math.max(0, len - gap) + " " + (C - Math.max(0, len - gap)),
        "stroke-dashoffset": -acc, class: "pie-slice"
      });
      c.appendChild(svg("title", { text: sh.label + ": " + W.fmtNum(sh.count) + " (" + (sh.percent || 0).toLocaleString("id-ID") + "%)" }));
      g.appendChild(c);
      acc += len;
    });
    s.appendChild(g);
    s.appendChild(svg("text", { x: cx, y: cy - 1, "text-anchor": "middle", class: "pie-total", text: W.fmtNum(total) }));
    s.appendChild(svg("text", { x: cx, y: cy + 11, "text-anchor": "middle", class: "pie-total-sub", text: "kendala" }));
    var leg = el("ul.pie-legend");
    list.forEach(function (sh, i) {
      leg.appendChild(el("li", null, [
        el("i.pie-sw", { style: "background:" + pal[i % pal.length] }),
        el("span.truncate", { text: sh.label, title: sh.label }),
        el("b.num.small", { text: (sh.percent || 0).toLocaleString("id-ID") + "% (" + W.fmtNum(sh.count) + ")" })
      ]));
    });
    host.appendChild(el("div.pie-wrap", null, [s, leg]));
  }

  var RESOLVER = { ai: "Oleh AI", petugas: "Oleh petugas", belum: "Belum selesai" };
  function resolverText(it) {
    var base = RESOLVER[it.resolver] || "—";
    if (it.resolver === "petugas" && it.resolved_by && it.resolved_by !== "pelanggan") base = "Oleh " + it.resolved_by;
    return base;
  }

  /* Many customers carry a street address as their "area" until billing
     sends zones; forty one-item rows are noise. Keep the top n, fold the
     rest into one row, and keep the unknown bucket last. */
  function capAreas(list, n) {
    var unknown = list.filter(function (a) { return a.key === "tidak diketahui"; });
    var known = list.filter(function (a) { return a.key !== "tidak diketahui"; });
    if (known.length <= n + 1) return known.concat(unknown);
    var top = known.slice(0, n), rest = known.slice(n);
    var count = rest.reduce(function (m, a) { return m + a.count; }, 0);
    var pct = Math.round(rest.reduce(function (m, a) { return m + a.percent; }, 0) * 10) / 10;
    return top.concat([{ key: "lainnya", label: "Area lain (" + W.fmtNum(rest.length) + " area)", count: count, percent: pct }], unknown);
  }

  function row(it) {
    var st = STATUS[it.status] || [it.status, "badge-outline"];
    var tr = el("tr", { tabindex: "0", role: "button" }, [
      el("td", null, [el("div.trunc", { text: W.fmtDateTime(it.created_at) }), el("div.cell-sub.trunc", { text: CATEGORY[it.category] || it.category })]),
      el("td", null, [el("div.cell-main.trunc", { text: it.customer_name || "—" }), el("div.cell-sub.mono.trunc", { text: (it.customer_id || "") + (it.phone ? " · " + it.phone : "") })]),
      el("td", null, [el("div.trunc", { text: it.kind_label }), el("div.cell-sub.trunc", { text: it.area ? "Area " + it.area : "—" })]),
      el("td", null, [el("div.trunc", { text: it.issue || "—", title: it.issue || "" })]),
      el("td", null, [el("div.trunc", { text: it.cause || "—", title: it.cause || "" })]),
      el("td", null, [el("div.trunc", { text: it.system_check || "—", title: it.system_check || "" }),
        el("div.cell-sub.trunc", { text: [it.conn_status === "online" ? "Online" : it.conn_status === "offline" ? "Offline" : "", it.signal].filter(Boolean).join(" · ") || "—" })]),
      el("td", null, [el("div.trunc", { text: it.note || it.suggestion || "—", title: it.note || it.suggestion || "" })]),
      el("td", null, [el("span.badge." + st[1], { text: st[0] }), el("div.cell-sub.trunc", { text: it.handled ? (it.hours ? it.hours + " jam" : "selesai") : "belum selesai" })]),
      el("td", null, [el("div.trunc", { text: resolverText(it) }),
        el("div.cell-sub.trunc", { text: it.needs_visit ? "Perlu kunjungan" : "Bisa jarak jauh" })])
    ]);
    tr.addEventListener("click", function () { detail(it); });
    tr.addEventListener("keydown", function (e) { if (e.key === "Enter") detail(it); });
    return tr;
  }
  function text(it) { return [it.customer_name, it.customer_id, it.phone, it.area, it.kind_label, it.issue, it.cause, it.system_check, it.suggestion, it.note, CATEGORY[it.category], (STATUS[it.status] || [it.status])[0], resolverText(it), it.needs_visit ? "perlu kunjungan visit" : "jarak jauh"]; }

  function detail(it) {
    var body = el("div.stack");
    var dl = el("dl.info-list");
    [["Pelanggan", it.customer_name], ["ID / WA", ((it.customer_id || "") + " " + (it.phone || "")).trim()], ["Area", it.area], ["Kategori", CATEGORY[it.category] || it.category],
     ["Jenis", it.kind_label], ["Prioritas", it.priority], ["Koneksi", it.conn_status || "belum dicek"], ["Redaman", it.signal], ["Status", (STATUS[it.status] || [it.status])[0]],
     ["Perlu kunjungan", it.needs_visit ? "Ya — teknisi ke lokasi" : "Tidak — bisa jarak jauh"], ["Diselesaikan oleh", resolverText(it)],
     ["Dibuat", W.fmtDateTime(it.created_at)], ["Selesai", it.resolved_at ? W.fmtDateTime(it.resolved_at) + " (" + it.hours + " jam)" : "—"]]
      .forEach(function (p) { dl.appendChild(el("div.info-row", null, [el("dt", { text: p[0] }), el("dd", { text: p[1] || "—" })])); });
    body.appendChild(dl);
    [["Kendala", it.issue], ["Penyebab", it.cause], ["Hasil pengecekan sistem", it.system_check], ["Saran perbaikan", it.suggestion], ["Catatan penutup", it.note]].forEach(function (p) {
      body.appendChild(el("div.field", null, [el("span.label", { text: p[0] }), el("p", { text: p[1] || "—" })]));
    });
    var foot = [el("button.btn", { type: "button", text: "Tutup", "data-modal-dismiss": true })];
    if (it.chat_id) foot.push(el("a.btn", { href: "/inbox?chat=" + encodeURIComponent(it.chat_id), text: "Buka chat" }));
    foot.push(el("a.btn.btn-primary", { href: "/followups?q=" + encodeURIComponent(it.customer_id || it.customer_name || ""), text: "Buka di Tindak Lanjut" }));
    W.modal.open({ title: "Kendala #" + it.id, size: "wide", body: body, footer: foot });
  }

  var view = W.tableView({
    host: qs("[data-items]"), label: "kendala",
    columns: ["Waktu", "Pelanggan", "Jenis", "Kendala", "Penyebab", "Pengecekan", "Perbaikan", "Status", "Penyelesaian"],
    row: row, text: text,
    empty: { title: "Tidak ada kendala", text: "Tidak ada kendala tercatat pada periode ini." },
    onRender: function (info) { qs("[data-count]").textContent = W.fmtNum(info.matched); }
  });

  function pct(part, total) { return total ? Math.round(part * 1000 / total) / 10 : 0; }

  function paint(res) {
    var r = res.report;
    /* The label comes from the server: a one-hour period written from the
       date fields alone would read as "26 Okt – 26 Okt". */
    var period = res.label || (W.fmtDate(res.from) + " – " + W.fmtDate(res.to));
    qs("[data-period]").textContent = "Periode " + period + ". Tertangani = dijawab dan tidak menyisakan kendala atau eskalasi terbuka.";
    var set = function (k, v, sub) { var n = qs('[data-v="' + k + '"]'); if (n) n.textContent = v; var s = qs('[data-s="' + k + '"]'); if (s && sub !== undefined) s.textContent = sub; };
    set("chats", W.fmtNum(r.chats), W.fmtNum(r.incoming) + " pesan masuk");
    set("handled", W.fmtNum(r.handled), pct(r.handled, r.chats) + "% dari chat masuk");
    set("unhandled", W.fmtNum(r.unhandled), pct(r.unhandled, r.chats) + "% · " + W.fmtNum(r.unanswered) + " tanpa balasan");
    set("problems", W.fmtNum(r.problems), W.fmtNum(r.problems_done) + " selesai / " + W.fmtNum(r.problems_open) + " terbuka");
    set("avg", r.avg_resolve_hours ? r.avg_resolve_hours.toLocaleString("id-ID") : "—");
    set("escalations", W.fmtNum(r.escalations), W.fmtNum(r.open_escalations) + " masih terbuka");
    set("replies", W.fmtNum(r.ai_replies + r.manual_replies), W.fmtNum(r.ai_replies) + " AI / " + W.fmtNum(r.manual_replies) + " operator");
    set("prospects", W.fmtNum(r.prospects));
    var top = (r.by_area || []).filter(function (a) { return a.key !== "tidak diketahui"; })[0];
    set("top_area", r.top_area || "\u2014", top ? W.fmtNum(top.count) + " kendala (" + top.percent.toLocaleString("id-ID") + "%)" : "belum ada area tercatat");
    qsa("[data-bars]").forEach(function (h) {
      var list = r[h.dataset.bars] || [];
      if (h.dataset.bars === "by_area") list = capAreas(list, 10);
      bars(h, list);
    });
    qsa("[data-pie]").forEach(function (h) { pie(h, r[h.dataset.pie] || []); });
    view.setItems(r.items || []);
  }

  /* One place builds the query, so the PDF cannot export a different period
     from the one on screen — which is exactly what it used to do, because the
     export was a plain link with no parameters at all. */
  function params() {
    var p = new URLSearchParams();
    if (isQuick(preset.value)) {
      p.set("range", preset.value);
    } else {
      if (form.elements.from.value) p.set("from", form.elements.from.value);
      if (form.elements.to.value) p.set("to", form.elements.to.value);
    }
    var st = qs("[data-status]").value;
    if (st && st !== "all") p.set("status", st);
    return p;
  }

  function syncExport(p) {
    var a = qs("[data-export-pdf]");
    if (a) a.href = "/api/reports/chat/export.pdf?" + p.toString();
  }

  function load() {
    var p = params();
    syncExport(p);
    return W.api("GET", "/api/reports/chat?" + p.toString()).then(paint).catch(function (e) {
      W.toast(e.message, "error");
      qs("[data-period]").textContent = e.message;
    });
  }
  load();
})();

/* MyAsistant — reports: filterable grid + detail view with safe summary rendering. */
(function () {
  "use strict";
  if (!window.WA) return;
  if (document.body.dataset.page !== "reports" && !document.querySelector("[data-report-detail]")) return;
  var W = window.WA, el = W.el, qs = W.qs, qsa = W.qsa;

  /* ---------------------------------------------- safe markdown-ish text */

  /** Renders **bold** inside a text run, escaping everything else. */
  function inlineBold(text, host) {
    var parts = String(text).split(/(\*\*[^*]+\*\*)/g);
    parts.forEach(function (p) {
      if (!p) return;
      if (p.length > 4 && p.slice(0, 2) === "**" && p.slice(-2) === "**") {
        host.appendChild(el("strong", { text: p.slice(2, -2) }));
      } else {
        host.appendChild(document.createTextNode(p));
      }
    });
  }

  /** Plain text with simple markdown-ish lines -> DOM. Never uses innerHTML. */
  function renderSummary(text, host) {
    host.textContent = "";
    var lines = String(text || "").replace(/\r/g, "").split("\n");
    var list = null, para = null;

    function flushPara() { para = null; }
    function flushList() { list = null; }

    lines.forEach(function (raw) {
      var line = raw.trim();
      if (!line) { flushPara(); flushList(); return; }

      var head = line.match(/^(#{1,4})\s+(.*)$/);
      if (head) {
        flushPara(); flushList();
        var h = el("h4"); inlineBold(head[2], h); host.appendChild(h); return;
      }
      var bullet = line.match(/^[-*•]\s+(.*)$/);
      if (bullet) {
        flushPara();
        if (!list) { list = el("ul"); host.appendChild(list); }
        var li = el("li"); inlineBold(bullet[1], li); list.appendChild(li); return;
      }
      var numbered = line.match(/^(\d+)[.)]\s+(.*)$/);
      if (numbered) {
        flushPara();
        if (!list) { list = el("ul"); host.appendChild(list); }
        var nli = el("li"); inlineBold(numbered[2], nli); list.appendChild(nli); return;
      }
      /* a short line ending with a colon reads as a sub-heading */
      if (line.length < 70 && /:$/.test(line) && !para) {
        flushList();
        var sh = el("h4"); inlineBold(line.replace(/:$/, ""), sh); host.appendChild(sh); return;
      }
      flushList();
      if (!para) { para = el("p"); host.appendChild(para); }
      else para.appendChild(document.createTextNode(" "));
      inlineBold(line, para);
    });

    if (!host.childNodes.length) host.appendChild(el("p.dim", { text: "Ringkasan kosong." }));
  }

  function excerpt(text, n) {
    var s = String(text || "").replace(/[#*]/g, "").replace(/\s+/g, " ").trim();
    return s.length > n ? s.slice(0, n).trim() + "…" : s;
  }

  function parseSenders(raw) {
    if (!raw) return [];
    if (Array.isArray(raw)) return raw;
    try { var v = JSON.parse(raw); return Array.isArray(v) ? v : []; } catch (e) { return []; }
  }

  /* ------------------------------------------------------------- detail */

  var detail = qs("[data-report-detail]");
  if (detail) {
    var id = detail.dataset.reportId || (location.pathname.match(/\/reports\/(\d+)/) || [])[1];
    if (!id) {
      W.toast("ID laporan tidak ditemukan.", "error");
      return;
    }

    var current = null;

    function paintDetail(r) {
      current = r;
      qs("[data-report-title]").textContent = r.chat_name || r.chat_jid || "Laporan";
      qs("[data-report-period]").textContent =
        "Periode " + W.fmtDateTime(r.period_start) + " – " + W.fmtDateTime(r.period_end);
      document.title = (r.chat_name || "Laporan") + " · Laporan";
      renderSummary(r.summary, qs("[data-summary]"));
      qs("[data-stat-messages]").textContent = W.fmtNum(r.message_count || 0);
      qs("[data-stat-participants]").textContent = W.fmtNum(r.participants || 0);

      var senders = parseSenders(r.top_senders);
      var host = qs("[data-top-senders]");
      host.textContent = "";
      if (!senders.length) {
        host.appendChild(W.emptyState("Tidak ada data pengirim", "Laporan ini tidak mencatat kontributor."));
      } else {
        var max = senders.reduce(function (m, s) { return Math.max(m, s.count || 0); }, 0) || 1;
        senders.slice(0, 10).forEach(function (s) {
          var fill = el("div.hbar-fill");
          fill.style.setProperty("--w", Math.round(((s.count || 0) / max) * 100) + "%");
          host.appendChild(el("div.hbar-row", null, [
            el("span.truncate", { text: s.name || "—", title: s.name || "" }),
            el("div.hbar-track", null, [fill]),
            el("b.num.small", { text: W.fmtNum(s.count || 0) })
          ]));
        });
      }

      var info = qs("[data-report-info]");
      info.textContent = "";
      [["Grup", r.chat_name || "—"], ["JID", r.chat_jid || "—"],
       ["Perangkat", r.device_id || "—"], ["Dibuat", W.fmtDateTime(r.created_at)],
       ["Sumber", r.job_id ? "Laporan terjadwal" : "Dibuat manual"],
       ["Dikirim ke WhatsApp", r.delivered ? "Ya" : "Tidak"]].forEach(function (p) {
        info.appendChild(el("div.info-row", null, [el("dt", { text: p[0] }), el("dd", { text: p[1] })]));
      });
    }

    function loadDetail() {
      W.api("GET", "/api/reports/" + encodeURIComponent(id)).then(paintDetail).catch(function (e) {
        W.toast(e.message, "error");
        var s = qs("[data-summary]"); s.textContent = ""; s.appendChild(W.errorState(e.message, loadDetail));
      });
    }

    qs("[data-copy]").addEventListener("click", function () {
      if (!current) return;
      W.copyText((current.chat_name || "Laporan") + "\n" +
        W.fmtDateTime(current.period_start) + " – " + W.fmtDateTime(current.period_end) + "\n\n" +
        (current.summary || ""));
    });
    qs("[data-print]").addEventListener("click", function () { window.print(); });
    qs("[data-delete]").addEventListener("click", function () {
      W.confirmDialog("Hapus laporan ini?", "Laporan akan dihapus permanen dan tidak bisa dikembalikan.").then(function (ok) {
        if (!ok) return;
        W.api("DELETE", "/api/reports/" + encodeURIComponent(id)).then(function () {
          W.toast("Laporan dihapus.", "success");
          location.href = "/reports";
        }).catch(function (e) { W.toast(e.message, "error"); });
      });
    });

    loadDetail();
    return;
  }

  /* --------------------------------------------------------------- list */

  var grid = qs("[data-report-grid]");
  if (!grid) return;
  var footHost = qs("[data-report-foot]");
  // Reports accumulate daily, so this list is paged by the server — unlike the
  // tables whose whole dataset already sits in the browser. That also fixes a
  // quiet bug: the search box used to filter only the rows already downloaded,
  // so looking for an older group found nothing and said so, which reads
  // exactly like "that report does not exist".
  var S = { items: [], page: 0, perPage: 10, total: 0, deviceID: "", q: "" };

  /* One report per row. The grid of cards showed three per line and buried
     the rest below the fold; a list keeps them scannable in date order, which
     is how this page is actually read. */
  function row(r) {
    var name = r.chat_name || r.chat_jid || "Grup";
    var node = el("a.list-row.report-row", { href: "/reports/" + r.id });

    node.appendChild(el("span.avatar.avatar-group", {
      text: W.initials(name), "aria-hidden": "true"
    }));

    var main = el("div.report-row-main");
    main.appendChild(el("div.row.report-row-title", null, [
      el("strong.truncate", { text: name, title: name }),
      r.job_id ? el("span.badge.badge-outline.badge-xs", { text: "Terjadwal" }) : null
    ]));
    main.appendChild(el("div.tiny.dim.truncate", {
      text: W.fmtDateTime(r.period_start) + " – " + W.fmtDateTime(r.period_end),
      title: W.fmtDateTime(r.period_start) + " – " + W.fmtDateTime(r.period_end)
    }));
    var snippet = excerpt(r.summary, 160);
    main.appendChild(el("div.tiny.dim.truncate.report-row-excerpt", {
      text: snippet || "Ringkasan belum tersedia.", title: snippet || ""
    }));
    node.appendChild(main);

    node.appendChild(el("div.report-row-meta", null, [
      el("span.tiny.dim", null, [
        el("b", { text: W.fmtNum(r.message_count || 0) }), document.createTextNode(" pesan")
      ]),
      el("span.tiny.dim", null, [
        el("b", { text: W.fmtNum(r.participants || 0) }), document.createTextNode(" partisipan")
      ]),
      el("span.tiny.dim", { text: W.relTime(r.created_at) })
    ]));

    node.appendChild(r.delivered
      ? el("span.badge.badge-success", { text: "Terkirim" })
      : el("span.badge.badge-outline", { text: "Dashboard" }));
    node.appendChild(el("span.report-row-go", { html: W.icon("chevron"), "aria-hidden": "true" }));
    return node;
  }

  /* The footer mirrors WA.tableView's, class for class, so this list and the
     five tables page the same way. It is built by hand rather than reusing the
     component because that one owns a <table>, and reports are deliberately a
     list of rows. */
  var sizeSel = el("select.select", { "aria-label": "Baris per halaman" });
  [10, 25, 50].forEach(function (n) {
    sizeSel.appendChild(el("option", { value: String(n), text: String(n) }));
  });
  sizeSel.value = String(S.perPage);
  var countEl = el("p.tv-count", { role: "status", "aria-live": "polite" });
  var prevBtn = el("button.btn.btn-sm", { type: "button", text: "Sebelumnya", "aria-label": "Halaman sebelumnya" });
  var nextBtn = el("button.btn.btn-sm", { type: "button", text: "Berikutnya", "aria-label": "Halaman berikutnya" });
  var foot = el("div.tv-foot", null, [
    el("div.tv-size", null, [el("span.tv-size-label", { text: "Baris per halaman" }), sizeSel]),
    countEl,
    el("div.tv-nav", null, [prevBtn, nextBtn])
  ]);
  if (footHost) footHost.appendChild(foot);

  function pages() { return Math.max(1, Math.ceil(S.total / S.perPage)); }

  function paintFoot() {
    var from = S.total ? S.page * S.perPage + 1 : 0;
    var to = Math.min(S.total, (S.page + 1) * S.perPage);
    countEl.textContent = S.total
      ? from + "–" + to + " dari " + W.fmtNum(S.total) + " · Halaman " + (S.page + 1) + " dari " + pages()
      : "0 dari 0";
    // Disabled, never hidden: a footer that changes shape as you page is
    // harder to use than one that stays put.
    prevBtn.disabled = S.page <= 0;
    nextBtn.disabled = S.page + 1 >= pages();
    foot.hidden = S.total === 0 && !S.q;
  }

  function render() {
    grid.textContent = "";
    if (!S.items.length) {
      grid.appendChild(S.q
        ? W.emptyState("Tidak ada hasil", "Tidak ada laporan yang cocok dengan “" + S.q + "”.",
            el("button.btn.btn-sm", { type: "button", text: "Hapus pencarian", onclick: function () {
              var box = qs("[data-filter-q]"); if (box) box.value = "";
              S.q = ""; S.page = 0; load();
            } }))
        : W.emptyState("Belum ada laporan",
            "Buat laporan dari inbox, atau jadwalkan ringkasan otomatis.",
            el("a.btn.btn-sm.btn-primary", { href: "/schedules", text: "Jadwalkan laporan" })));
      paintFoot();
      return;
    }
    S.items.forEach(function (r) { grid.appendChild(row(r)); });
    paintFoot();
  }

  function load() {
    var p = new URLSearchParams();
    p.set("limit", String(S.perPage));
    p.set("offset", String(S.page * S.perPage));
    p.set("with_total", "1");
    if (S.deviceID) p.set("device_id", S.deviceID);
    // The search goes to the server: filtering here would only ever search the
    // one page on screen.
    if (S.q) p.set("q", S.q);
    return W.api("GET", "/api/reports?" + p.toString()).then(function (res) {
      res = res || {};
      S.items = res.items || [];
      S.total = res.total || 0;
      // A page that no longer exists (the last row of it was deleted, or the
      // filter narrowed the set) must not strand the operator on nothing.
      if (!S.items.length && S.page > 0 && S.total > 0) {
        S.page = pages() - 1;
        return load();
      }
      render();
    }).catch(function (err) {
      grid.textContent = "";
      grid.appendChild(W.errorState(err.message, function () { load(); }));
      W.toast(err.message, "error");
    });
  }

  qs("[data-filter-device]").addEventListener("change", function (e) {
    S.deviceID = e.target.value; S.page = 0; load();
  });
  qs("[data-filter-q]").addEventListener("input", W.debounce(function (e) {
    S.q = e.target.value.trim(); S.page = 0; load();
  }, 250));
  sizeSel.addEventListener("change", function () {
    // Keep the first row on screen in view rather than jumping to page 1.
    var first = S.page * S.perPage;
    S.perPage = parseInt(sizeSel.value, 10) || 10;
    S.page = Math.floor(first / S.perPage);
    load();
  });
  prevBtn.addEventListener("click", function () { if (S.page > 0) { S.page--; load(); } });
  nextBtn.addEventListener("click", function () { if (S.page + 1 < pages()) { S.page++; load(); } });
  qs("[data-reload]").addEventListener("click", function (e) { var u = W.busy(e.currentTarget, "Memuat"); load().then(u); });

  W.api("GET", "/api/devices").then(function (rows) {
    var sel = qs("[data-filter-device]");
    (rows || []).forEach(function (d) { sel.appendChild(el("option", { value: d.id, text: d.name || d.id })); });
  }).catch(function () { /* filter is optional */ });

  W.onEvent("report", function () { load(); });

  load();
})();

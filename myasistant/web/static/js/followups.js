/* MyAsistant — Tindak Lanjut: searchable table of customer problems. */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "followups") return;
  var W = window.WA, el = W.el, qs = W.qs;

  var S = { rows: [], total: 0, page: 0, perPage: 25,
    filter: { q: "", status: "active", category: "", priority: "", conn: "", from: "", to: "" } };

  var STATUS = {
    open: ["Terbuka", "badge-warning"],
    progress: ["Diproses", "badge-info"],
    done: ["Selesai", "badge-success"]
  };
  var PRIORITY = { tinggi: "badge-danger", sedang: "badge-warning", rendah: "badge-outline" };
  var CATEGORY = { gangguan: "Gangguan", tagihan: "Tagihan", permintaan: "Permintaan", lainnya: "Lainnya" };
  var KIND = { putus_total: "Putus total / LOS", redaman: "Redaman tinggi", pppoe: "Sesi PPPoE tidak naik", lambat: "Lambat / tidak stabil", perangkat: "Perangkat (modem/ONT)", kabel: "Kabel / drop core", listrik: "Listrik padam", isolir: "Isolir / tagihan", lainnya: "Lainnya", "": "Belum diklasifikasi" };

  function badge(text, cls) { return el("span.badge." + (cls || "badge-outline"), { text: text }); }
  function dash(v) { return v && String(v).trim() ? String(v) : "—"; }

  function connCell(f) {
    var st = f.conn_status === "online" ? badge("Online", "badge-success")
      : f.conn_status === "offline" ? badge("Offline", "badge-danger") : badge("Belum dicek", "badge-outline");
    var bits = [];
    if (f.ip) bits.push(f.ip);
    if (f.signal) bits.push(f.signal);
    if (f.last_seen) bits.push(f.last_seen);
    var box = el("div", null, [el("div", null, [st])]);
    box.appendChild(el("div.cell-sub.trunc", { text: bits.length ? bits.join(" · ") : "—", title: bits.join(" · ") }));
    return box;
  }

  function iconBtn(ico, label, fn, extra) {
    var b = el("button.btn-icon.btn-icon-sm" + (extra ? "." + extra : ""), {
      type: "button", "aria-label": label, "data-tip": label, html: W.icon(ico)
    });
    b.addEventListener("click", function (e) { e.stopPropagation(); fn(b); });
    return b;
  }

  /* One floating menu for the whole table: the row's actions open under a
     single dots button, so the cell stays one icon wide however many actions
     a row has. The panel lives on <body> and is positioned fixed, so the
     table's horizontal scroll never clips it. */
  var rowMenu = (function () {
    var panel = null, trigger = null;
    function ensure() {
      if (panel) return panel;
      panel = el("div.dropdown.msg-menu", { role: "menu", hidden: true, "aria-label": "Aksi tindak lanjut" });
      panel.addEventListener("click", function (e) { e.stopPropagation(); });
      panel.addEventListener("keydown", function (e) {
        var items = qsa('[role="menuitem"]', panel);
        var i = items.indexOf(document.activeElement);
        if (e.key === "Escape") { e.preventDefault(); close(true); }
        else if (e.key === "Tab") { close(false); }
        else if (e.key === "ArrowDown") { e.preventDefault(); if (items.length) items[(i + 1 + items.length) % items.length].focus(); }
        else if (e.key === "ArrowUp") { e.preventDefault(); if (items.length) items[(i - 1 + items.length) % items.length].focus(); }
      });
      document.body.appendChild(panel);
      return panel;
    }
    function isOpen() { return !!(panel && !panel.hidden); }
    function close(refocus) {
      if (!isOpen()) return;
      panel.hidden = true; panel.textContent = "";
      var t = trigger; trigger = null;
      if (t) { t.setAttribute("aria-expanded", "false"); if (refocus && document.contains(t)) t.focus(); }
    }
    function place(btn) {
      var r = btn.getBoundingClientRect();
      panel.style.left = "0px"; panel.style.top = "0px";
      var w = panel.offsetWidth, h = panel.offsetHeight;
      var left = Math.min(Math.max(8, r.right - w), window.innerWidth - w - 8);
      var top = r.bottom + 6;
      if (top + h > window.innerHeight - 8) top = Math.max(8, r.top - h - 6);
      panel.style.left = Math.round(left) + "px"; panel.style.top = Math.round(top) + "px";
    }
    function item(ico, label, fn, extra) {
      var b = el("button.dropdown-item" + (extra ? "." + extra : ""), { type: "button", role: "menuitem", html: W.icon(ico) + "<span>" + W.escapeHtml(label) + "</span>" });
      b.addEventListener("click", function () { close(false); fn(); });
      return b;
    }
    function open(btn, f) {
      ensure();
      panel.textContent = "";
      if (f.chat_id) {
        var a = el("a.dropdown-item", { role: "menuitem", href: "/inbox?chat=" + encodeURIComponent(f.chat_id), html: W.icon("send") + "<span>Buka chat</span>" });
        panel.appendChild(a);
        panel.appendChild(item("refresh", "Cek ulang sistem", function () { recheck(f, btn); }));
      }
      panel.appendChild(item("edit", "Ubah", function () { editor(f); }));
      panel.appendChild(item("info", "Lihat rincian", function () { detail(f); }));
      panel.appendChild(el("div.dropdown-sep"));
      if (f.status === "open") panel.appendChild(item("clock", "Tandai diproses", function () { setStatus(f, "progress"); }));
      if (f.status !== "done") panel.appendChild(item("check", "Tandai selesai", function () { setStatus(f, "done"); }));
      else panel.appendChild(item("clock", "Buka kembali", function () { setStatus(f, "open"); }));
      if (W.role === "admin") {
        panel.appendChild(el("div.dropdown-sep"));
        panel.appendChild(item("trash", "Hapus", function () { remove(f); }, "is-danger"));
      }
      panel.hidden = false;
      trigger = btn;
      btn.setAttribute("aria-expanded", "true");
      place(btn);
      var first = qs('[role="menuitem"]', panel); if (first) first.focus();
    }
    function toggle(btn, f) {
      if (isOpen() && trigger === btn) { close(true); return; }
      close(false);
      open(btn, f);
    }
    document.addEventListener("click", function () { close(false); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape" && isOpen()) { e.preventDefault(); close(true); } });
    window.addEventListener("resize", function () { close(false); });
    document.addEventListener("scroll", function () { close(false); }, true);
    return { toggle: toggle, close: close };
  })();

  function row(f) {
    var st = STATUS[f.status] || [f.status, "badge-outline"];
    var dots = el("button.btn-icon.btn-icon-sm", { type: "button", "aria-label": "Aksi", "aria-haspopup": "menu", "aria-expanded": "false", "data-tip": "Aksi", html: W.icon("dots") });
    dots.addEventListener("click", function (e) { e.stopPropagation(); rowMenu.toggle(dots, f); });
    var actions = el("td.actions", null, [dots]);

    var tr = el("tr", { "data-id": f.id, tabindex: "0", role: "button" }, [
      el("td", null, [
        el("div.trunc", { text: W.fmtDateTime(f.updated_at || f.created_at) }),
        el("div.cell-sub.trunc", { text: (f.source === "manual" ? "Manual" : f.source === "escalation" ? "Eskalasi" : "AI") + (f.category ? " · " + (CATEGORY[f.category] || f.category) : "") })
      ]),
      el("td", null, [
        el("div.cell-main.trunc", { text: dash(f.customer_name), title: f.customer_name || "" }),
        el("div.cell-sub.mono.trunc", { text: (f.customer_id ? f.customer_id : "ID —") + (f.phone ? " · " + f.phone : ""), title: ((f.customer_id || "") + " " + (f.phone || "")).trim() })
      ]),
      el("td", null, [
        el("div.trunc", { text: dash(f.address), title: f.address || "" }),
        el("div.cell-sub.trunc", { text: f.area ? "Area " + f.area : "—", title: f.area || "" })
      ]),
      el("td", null, [connCell(f)]),
      el("td", null, [
        el("div.trunc", { text: dash(f.issue), title: f.issue || "" }),
        el("div.cell-sub.trunc", { text: f.priority ? "Prioritas " + f.priority : "—" })
      ]),
      el("td", null, [el("div.trunc", { text: dash(f.system_check), title: f.system_check || "" })]),
      el("td", null, [el("div.trunc", { text: dash(f.suggestion), title: f.suggestion || "" })]),
      el("td", null, [el("div", null, [badge(st[0], st[1])]), el("div.cell-sub.trunc", { text: f.note || "—", title: f.note || "" })]),
      actions
    ]);
    tr.addEventListener("click", function () { detail(f); });
    tr.addEventListener("keydown", function (e) { if (e.key === "Enter") detail(f); });
    return tr;
  }

  /* ---------------------------------------------- table, pager, filters */

  var host = qs("[data-followups]");
  var footHost = qs("[data-followups-foot]");
  var COLUMNS = ["Waktu", "Pelanggan", "Alamat / Area", "Koneksi", "Kendala", "Hasil pengecekan", "Saran", "Status", ["Aksi", "right"]];

  var sizeSel = el("select.select", { "aria-label": "Baris per halaman" });
  [10, 25, 50, 100].forEach(function (n) { sizeSel.appendChild(el("option", { value: String(n), text: String(n) })); });
  sizeSel.value = String(S.perPage);
  var countEl = el("p.tv-count", { role: "status", "aria-live": "polite" });
  var navEl = el("nav.tv-nav.fu-pager", { "aria-label": "Halaman" });
  var foot = el("div.tv-foot", null, [
    el("div.tv-size", null, [el("span.tv-size-label", { text: "Baris per halaman" }), sizeSel]),
    countEl, navEl
  ]);
  footHost.appendChild(foot);

  function pages() { return Math.max(1, Math.ceil(S.total / S.perPage)); }

  function pageBtn(label, target, opts) {
    opts = opts || {};
    var b = el("button.btn.btn-sm" + (opts.current ? ".btn-primary" : ""), {
      type: "button", text: label, "aria-label": opts.aria || ("Halaman " + (target + 1)),
      "aria-current": opts.current ? "page" : null, disabled: opts.disabled ? true : null
    });
    if (!opts.disabled && !opts.current) b.addEventListener("click", function () { S.page = target; load(); });
    return b;
  }

  /* Numbered pager: first, previous, a window of five numbers around the
     current page with ellipses, next, last. */
  function paintFoot() {
    var n = pages();
    var from = S.total ? S.page * S.perPage + 1 : 0;
    var to = Math.min(S.total, (S.page + 1) * S.perPage);
    countEl.textContent = S.total
      ? from + "\u2013" + to + " dari " + W.fmtNum(S.total) + " \u00b7 Halaman " + (S.page + 1) + " dari " + n
      : "0 dari 0";
    navEl.textContent = "";
    navEl.appendChild(pageBtn("\u00ab", 0, { disabled: S.page <= 0, aria: "Halaman pertama" }));
    navEl.appendChild(pageBtn("\u2039", S.page - 1, { disabled: S.page <= 0, aria: "Halaman sebelumnya" }));
    var lo = Math.max(0, S.page - 2), hi = Math.min(n - 1, lo + 4);
    lo = Math.max(0, hi - 4);
    if (lo > 0) navEl.appendChild(el("span.fu-ellipsis", { text: "\u2026" }));
    for (var i = lo; i <= hi; i++) navEl.appendChild(pageBtn(String(i + 1), i, { current: i === S.page }));
    if (hi < n - 1) navEl.appendChild(el("span.fu-ellipsis", { text: "\u2026" }));
    navEl.appendChild(pageBtn("\u203a", S.page + 1, { disabled: S.page + 1 >= n, aria: "Halaman berikutnya" }));
    navEl.appendChild(pageBtn("\u00bb", n - 1, { disabled: S.page + 1 >= n, aria: "Halaman terakhir" }));
    foot.hidden = S.total === 0 && !hasFilter();
  }

  function hasFilter() {
    var f = S.filter;
    return !!(f.q || f.category || f.priority || f.conn || f.from || f.to || f.status !== "active");
  }

  function params() {
    var p = new URLSearchParams();
    Object.keys(S.filter).forEach(function (k) { if (S.filter[k]) p.set(k, S.filter[k]); });
    return p;
  }

  function summaryText() {
    var f = S.filter, bits = [];
    var statusWord = { active: "terbuka & diproses", open: "terbuka", progress: "diproses", done: "selesai", all: "semua status" };
    bits.push(statusWord[f.status] || f.status);
    if (f.category) bits.push(CATEGORY[f.category] || f.category);
    if (f.priority) bits.push("prioritas " + f.priority);
    if (f.conn) bits.push(f.conn === "none" ? "belum dicek" : f.conn);
    if (f.from || f.to) bits.push((f.from || "awal") + " s.d. " + (f.to || "sekarang"));
    if (f.q) bits.push("\u201c" + f.q + "\u201d");
    return "Filter: " + bits.join(" \u00b7 ") + ". Ekspor PDF memakai filter yang sama.";
  }

  function render() {
    host.textContent = "";
    if (!S.rows.length) {
      host.appendChild(hasFilter()
        ? W.emptyState("Tidak ada hasil", "Tidak ada tindak lanjut yang cocok dengan filter ini.",
            el("button.btn.btn-sm", { type: "button", text: "Bersihkan filter", onclick: resetFilters }))
        : W.emptyState("Belum ada tindak lanjut", "Daftar ini terisi otomatis saat AI menangani keluhan pelanggan, atau tambahkan secara manual."));
    } else {
      host.appendChild(el("table.table", null, [
        el("thead", null, [el("tr", null, COLUMNS.map(function (c) {
          var h = Array.isArray(c) ? c : [c, null];
          return el("th", { text: h[0], "class": h[1] || null });
        }))]),
        el("tbody", null, S.rows.map(row))
      ]));
    }
    qs("[data-count]").textContent = W.fmtNum(S.total);
    qs("[data-filter-summary]").textContent = summaryText();
    var exp = qs("[data-export-pdf]");
    var p = params();
    exp.href = "/api/followups/export.pdf" + (p.toString() ? "?" + p.toString() : "");
    paintFoot();
  }

  var loading = 0;
  function load() {
    var seq = ++loading;
    var p = params();
    p.set("limit", String(S.perPage));
    p.set("offset", String(S.page * S.perPage));
    return W.api("GET", "/api/followups?" + p.toString()).then(function (res) {
      if (seq !== loading) return;
      S.rows = (res && res.items) || [];
      S.total = (res && res.total) || 0;
      if (!S.rows.length && S.page > 0 && S.total > 0) { S.page = pages() - 1; return load(); }
      render();
    }).catch(function (e) {
      if (seq !== loading) return;
      host.textContent = "";
      host.appendChild(W.errorState(e.message, load));
    });
  }

  /* Any change goes back to the server: with paging and filters applied
     there, the client cannot know where a changed row now belongs. */
  function replace() { return load(); }

  function setStatus(f, status) {
    W.api("POST", "/api/followups/" + f.id + "/status", { status: status }).then(function (res) {
      replace(res);
      W.toast(status === "done" ? "Ditandai selesai." : "Status diperbarui.", "success");
    }).catch(function (e) { W.toast(e.message, "error"); });
  }

  function recheck(f, btn) {
    var undo = W.busy(btn, "");
    W.api("POST", "/api/followups/" + f.id + "/recheck", {}).then(function (res) {
      replace(res);
      W.toast("Pengecekan sistem diperbarui.", "success");
    }).catch(function (e) { W.toast(e.message, "error"); }).then(undo);
  }

  function remove(f) {
    W.confirmDialog("Hapus tindak lanjut?", "Baris untuk " + (f.customer_name || f.phone || "pelanggan ini") + " akan dihapus permanen.", { danger: true, ok: "Hapus" })
      .then(function (yes) {
        if (!yes) return;
        return W.api("DELETE", "/api/followups/" + f.id).then(function () {
          W.toast("Dihapus.", "success");
          return load();
        });
      }).catch(function (e) { if (e) W.toast(e.message, "error"); });
  }

  function infoRow(k, v) { return el("div.info-row", null, [el("dt", { text: k }), el("dd", { text: dash(v) })]); }

  function detail(f) {
    var body = el("div.stack");
    var info = el("dl.info-list");
    [["Pelanggan", f.customer_name], ["ID pelanggan", f.customer_id], ["WhatsApp", f.phone], ["Alamat", f.address], ["Area", f.area],
     ["Status koneksi", f.conn_status === "online" ? "Online" : f.conn_status === "offline" ? "Offline" : "Belum dicek"],
     ["IP", f.ip], ["Redaman", f.signal], ["Koneksi terakhir", f.last_seen],
     ["Dicek", f.checked_at ? W.fmtDateTime(f.checked_at) : ""],
     ["Kategori", CATEGORY[f.category] || f.category], ["Jenis gangguan", KIND[f.kind] || f.kind], ["Prioritas", f.priority],
     ["Status", (STATUS[f.status] || [f.status])[0] + (f.resolved_at ? " · " + W.fmtDateTime(f.resolved_at) + (f.resolved_by ? " oleh " + f.resolved_by : "") : (f.status_since ? " · sejak " + W.fmtDateTime(f.status_since) + (f.status === "open" ? " (otomatis selesai 2x24 jam)" : " (otomatis selesai 1x24 jam)") : ""))],
     ["Sumber", f.source], ["Dibuat", W.fmtDateTime(f.created_at)]].forEach(function (p) { info.appendChild(infoRow(p[0], p[1])); });
    body.appendChild(info);
    body.appendChild(el("div.field", null, [el("span.label", { text: "Kendala" }), el("p", { text: dash(f.issue) })]));
    body.appendChild(el("div.field", null, [el("span.label", { text: "Penyebab" }), el("p", { text: dash(f.cause) })]));
    body.appendChild(el("div.field", null, [el("span.label", { text: "Hasil pengecekan sistem" }), el("p", { text: dash(f.system_check) })]));
    body.appendChild(el("div.field", null, [el("span.label", { text: "Saran perbaikan" }), el("p", { text: dash(f.suggestion) })]));
    if (f.note) body.appendChild(el("div.field", null, [el("span.label", { text: "Catatan" }), el("p", { text: f.note })]));
    var foot = [el("button.btn", { type: "button", text: "Tutup", "data-modal-dismiss": true })];
    if (f.chat_id) foot.push(el("a.btn", { href: "/inbox?chat=" + encodeURIComponent(f.chat_id), text: "Buka chat" }));
    var editBtn = el("button.btn.btn-primary", { type: "button", text: "Ubah" });
    editBtn.addEventListener("click", function () { W.modal.close(); editor(f); });
    foot.push(editBtn);
    W.modal.open({ title: "Tindak lanjut #" + f.id, size: "wide", body: body, footer: foot });
  }

  function field(label, input, hint) {
    return el("div.field", null, [el("label", { text: label }), input, hint ? el("p.field-hint", { text: hint }) : null]);
  }
  function selectOf(opts, value) {
    var s = el("select.select", null, opts.map(function (o) { return el("option", { value: o[0], text: o[1] }); }));
    s.value = value || opts[0][0];
    return s;
  }

  function editor(f) {
    f = f || {};
    var isEdit = !!f.id;
    var in_ = {
      customer_name: el("input.input", { type: "text", value: f.customer_name || "", placeholder: "Nama pelanggan" }),
      customer_id: el("input.input.mono", { type: "text", value: f.customer_id || "", placeholder: "PLG-0001" }),
      phone: el("input.input.mono", { type: "text", value: f.phone || "", placeholder: "628xxxxxxxxxx", inputmode: "tel" }),
      address: el("input.input", { type: "text", value: f.address || "", placeholder: "Alamat pemasangan" }),
      area: el("input.input", { type: "text", value: f.area || "", placeholder: "Area / POP / ODP" }),
      ip: el("input.input.mono", { type: "text", value: f.ip || "", placeholder: "10.0.0.1" }),
      conn_status: selectOf([["", "Belum dicek"], ["online", "Online"], ["offline", "Offline"]], f.conn_status),
      last_seen: el("input.input", { type: "text", value: f.last_seen || "", placeholder: "Koneksi terakhir" }),
      signal: el("input.input.mono", { type: "text", value: f.signal || "", placeholder: "-24.0 dBm" }),
      category: selectOf([["gangguan", "Gangguan"], ["tagihan", "Tagihan"], ["permintaan", "Permintaan"], ["lainnya", "Lainnya"]], f.category || "gangguan"),
      kind: selectOf([["", "Belum diklasifikasi"], ["putus_total", "Putus total / LOS"], ["redaman", "Redaman tinggi"], ["pppoe", "Sesi PPPoE tidak naik"], ["lambat", "Lambat / tidak stabil"], ["perangkat", "Perangkat (modem/ONT)"], ["kabel", "Kabel / drop core"], ["listrik", "Listrik padam"], ["isolir", "Isolir / tagihan"], ["lainnya", "Lainnya"]], f.kind || ""),
      cause: el("input.input", { type: "text", value: f.cause || "", placeholder: "Penyebab (akar masalah)" }),
      priority: selectOf([["sedang", "Sedang"], ["tinggi", "Tinggi"], ["rendah", "Rendah"]], f.priority || "sedang"),
      status: selectOf([["open", "Terbuka"], ["progress", "Diproses"], ["done", "Selesai"]], f.status || "open"),
      issue: el("textarea.input", { rows: 3, placeholder: "Rekap kendala pelanggan" }),
      system_check: el("textarea.input", { rows: 3, placeholder: "Hasil pengecekan sistem" }),
      suggestion: el("textarea.input", { rows: 3, placeholder: "Saran perbaikan" }),
      note: el("textarea.input", { rows: 2, placeholder: "Catatan operator" })
    };
    in_.issue.value = f.issue || ""; in_.system_check.value = f.system_check || "";
    in_.suggestion.value = f.suggestion || ""; in_.note.value = f.note || "";

    var body = el("div.stack", null, [
      el("div.form-grid", null, [field("Nama pelanggan", in_.customer_name), field("ID pelanggan", in_.customer_id)]),
      el("div.form-grid", null, [field("Nomor WhatsApp", in_.phone), field("Area", in_.area)]),
      field("Alamat", in_.address),
      el("div.form-grid", null, [field("Status koneksi", in_.conn_status), field("IP", in_.ip)]),
      el("div.form-grid", null, [field("Koneksi terakhir", in_.last_seen), field("Redaman", in_.signal)]),
      el("div.form-grid", null, [field("Kategori", in_.category), field("Prioritas", in_.priority)]),
      el("div.form-grid", null, [field("Jenis gangguan", in_.kind), field("Penyebab", in_.cause)]),
      field("Kendala", in_.issue),
      field("Hasil pengecekan sistem", in_.system_check),
      field("Saran perbaikan", in_.suggestion),
      el("div.form-grid", null, [field("Status", in_.status), field("Catatan", in_.note)])
    ]);
    var save = el("button.btn.btn-primary", { type: "button", text: isEdit ? "Simpan" : "Tambah" });
    save.addEventListener("click", function () {
      var payload = {};
      Object.keys(in_).forEach(function (k) { payload[k] = in_[k].value; });
      if (!payload.issue.trim()) { W.toast("Kendala wajib diisi.", "warn"); in_.issue.focus(); return; }
      var undo = W.busy(save, "Menyimpan");
      var req = isEdit ? W.api("PATCH", "/api/followups/" + f.id, payload) : W.api("POST", "/api/followups", payload);
      req.then(function (res) {
        W.modal.close();
        replace(res);
        W.toast(isEdit ? "Tindak lanjut disimpan." : "Tindak lanjut ditambahkan.", "success");
      }).catch(function (e) { W.toast(e.message, "error"); }).then(undo);
    });
    W.modal.open({
      title: isEdit ? "Ubah tindak lanjut #" + f.id : "Tindak lanjut manual",
      size: "wide", body: body,
      footer: [el("button.btn", { type: "button", text: "Batal", "data-modal-dismiss": true }), save]
    });
  }

  var form = qs("[data-filters]");
  function readFilters() {
    var f = S.filter;
    f.q = form.elements.q.value.trim();
    f.status = form.elements.status.value || "active";
    f.category = form.elements.category.value;
    f.priority = form.elements.priority.value;
    f.conn = form.elements.conn.value;
    f.from = form.elements.from.value;
    f.to = form.elements.to.value;
    if (f.from && f.to && f.to < f.from) { var t = f.from; f.from = f.to; f.to = t; form.elements.from.value = f.from; form.elements.to.value = f.to; }
    S.page = 0;
    load();
  }
  function resetFilters() {
    form.reset();
    form.elements.status.value = "active";
    readFilters();
  }
  form.addEventListener("submit", function (e) { e.preventDefault(); readFilters(); });
  form.elements.q.addEventListener("input", W.debounce(readFilters, 300));
  ["status", "category", "priority", "conn", "from", "to"].forEach(function (k) {
    form.elements[k].addEventListener("change", readFilters);
  });
  qs("[data-filter-reset]").addEventListener("click", resetFilters);
  sizeSel.addEventListener("change", function () {
    var first = S.page * S.perPage;
    S.perPage = Number(sizeSel.value) || 25;
    S.page = Math.floor(first / S.perPage);
    load();
  });
  qs("[data-reload]").addEventListener("click", function (e) {
    var undo = W.busy(e.currentTarget, "Memuat");
    load().then(undo);
  });
  qs("[data-new-followup]").addEventListener("click", function () { editor(null); });

  W.onEvent("followup", W.debounce(function () { load(); }, 1500));

  load();
})();

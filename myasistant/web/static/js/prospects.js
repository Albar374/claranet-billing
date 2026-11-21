/* MyAsistant — Prospek Pelanggan: sales leads the bot picked up from chats. */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "prospects") return;
  var W = window.WA, el = W.el, qs = W.qs;

  var S = { rows: [], total: 0, page: 0, perPage: 25, filter: { q: "", status: "active", from: "", to: "" } };
  var STATUS = { baru: ["Baru", "badge-warning"], dihubungi: ["Dihubungi", "badge-info"], survey: ["Survey", "badge-violet"], terpasang: ["Terpasang", "badge-success"], batal: ["Batal", "badge-outline"] };
  var ORDER = ["baru", "dihubungi", "survey", "terpasang", "batal"];
  function badge(t, c) { return el("span.badge." + (c || "badge-outline"), { text: t }); }
  function dash(v) { return v && String(v).trim() ? String(v) : "—"; }

  var host = qs("[data-prospects]"), footHost = qs("[data-prospects-foot]");
  var sizeSel = el("select.select", { "aria-label": "Baris per halaman" });
  [10, 25, 50, 100].forEach(function (n) { sizeSel.appendChild(el("option", { value: String(n), text: String(n) })); });
  sizeSel.value = String(S.perPage);
  var countEl = el("p.tv-count", { role: "status", "aria-live": "polite" });
  var navEl = el("nav.tv-nav.fu-pager", { "aria-label": "Halaman" });
  footHost.appendChild(el("div.tv-foot", null, [el("div.tv-size", null, [el("span.tv-size-label", { text: "Baris per halaman" }), sizeSel]), countEl, navEl]));
  function pages() { return Math.max(1, Math.ceil(S.total / S.perPage)); }
  function pageBtn(label, target, opts) {
    opts = opts || {};
    var b = el("button.btn.btn-sm" + (opts.current ? ".btn-primary" : ""), { type: "button", text: label, "aria-label": opts.aria || ("Halaman " + (target + 1)), "aria-current": opts.current ? "page" : null, disabled: opts.disabled ? true : null });
    if (!opts.disabled && !opts.current) b.addEventListener("click", function () { S.page = target; load(); });
    return b;
  }
  function paintFoot() {
    var n = pages(), from = S.total ? S.page * S.perPage + 1 : 0, to = Math.min(S.total, (S.page + 1) * S.perPage);
    countEl.textContent = S.total ? from + "–" + to + " dari " + W.fmtNum(S.total) + " · Halaman " + (S.page + 1) + " dari " + n : "0 dari 0";
    navEl.textContent = "";
    navEl.appendChild(pageBtn("«", 0, { disabled: S.page <= 0, aria: "Halaman pertama" }));
    navEl.appendChild(pageBtn("‹", S.page - 1, { disabled: S.page <= 0, aria: "Halaman sebelumnya" }));
    var lo = Math.max(0, S.page - 2), hi = Math.min(n - 1, lo + 4); lo = Math.max(0, hi - 4);
    for (var i = lo; i <= hi; i++) navEl.appendChild(pageBtn(String(i + 1), i, { current: i === S.page }));
    navEl.appendChild(pageBtn("›", S.page + 1, { disabled: S.page + 1 >= n, aria: "Halaman berikutnya" }));
    navEl.appendChild(pageBtn("»", n - 1, { disabled: S.page + 1 >= n, aria: "Halaman terakhir" }));
  }

  var rowMenu = (function () {
    var panel = null, trigger = null;
    function ensure() {
      if (panel) return panel;
      panel = el("div.dropdown.msg-menu", { role: "menu", hidden: true, "aria-label": "Aksi calon pelanggan" });
      panel.addEventListener("click", function (e) { e.stopPropagation(); });
      panel.addEventListener("keydown", function (e) { if (e.key === "Escape") { e.preventDefault(); close(true); } else if (e.key === "Tab") close(false); });
      document.body.appendChild(panel);
      return panel;
    }
    function isOpen() { return !!(panel && !panel.hidden); }
    function close(refocus) { if (!isOpen()) return; panel.hidden = true; panel.textContent = ""; var t = trigger; trigger = null; if (t) { t.setAttribute("aria-expanded", "false"); if (refocus && document.contains(t)) t.focus(); } }
    function place(btn) {
      var r = btn.getBoundingClientRect(); panel.style.left = "0px"; panel.style.top = "0px";
      var w = panel.offsetWidth, h = panel.offsetHeight;
      var left = Math.min(Math.max(8, r.right - w), window.innerWidth - w - 8), top = r.bottom + 6;
      if (top + h > window.innerHeight - 8) top = Math.max(8, r.top - h - 6);
      panel.style.left = Math.round(left) + "px"; panel.style.top = Math.round(top) + "px";
    }
    function item(ico, label, fn, extra) {
      var b = el("button.dropdown-item" + (extra ? "." + extra : ""), { type: "button", role: "menuitem", html: W.icon(ico) + "<span>" + W.escapeHtml(label) + "</span>" });
      b.addEventListener("click", function () { close(false); fn(); });
      return b;
    }
    function open(btn, p) {
      ensure(); panel.textContent = "";
      if (p.chat_id) panel.appendChild(el("a.dropdown-item", { role: "menuitem", href: "/inbox?chat=" + encodeURIComponent(p.chat_id), html: W.icon("send") + "<span>Buka chat</span>" }));
      panel.appendChild(item("edit", "Ubah", function () { editor(p); }));
      panel.appendChild(item("info", "Lihat rincian", function () { detail(p); }));
      panel.appendChild(el("div.dropdown-sep"));
      ORDER.forEach(function (st) { if (st !== p.status) panel.appendChild(item(st === "terpasang" ? "check" : st === "batal" ? "x" : "clock", "Tandai " + STATUS[st][0].toLowerCase(), function () { setStatus(p, st); })); });
      if (W.role === "admin") { panel.appendChild(el("div.dropdown-sep")); panel.appendChild(item("trash", "Hapus", function () { remove(p); }, "is-danger")); }
      panel.hidden = false; trigger = btn; btn.setAttribute("aria-expanded", "true"); place(btn);
      var first = qs('[role="menuitem"]', panel); if (first) first.focus();
    }
    document.addEventListener("click", function () { close(false); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape" && isOpen()) { e.preventDefault(); close(true); } });
    window.addEventListener("resize", function () { close(false); });
    document.addEventListener("scroll", function () { close(false); }, true);
    return { toggle: function (btn, p) { if (isOpen() && trigger === btn) { close(true); return; } close(false); open(btn, p); } };
  })();

  function row(p) {
    var st = STATUS[p.status] || [p.status, "badge-outline"];
    var dots = el("button.btn-icon.btn-icon-sm", { type: "button", "aria-label": "Aksi", "aria-haspopup": "menu", "aria-expanded": "false", html: W.icon("dots") });
    dots.addEventListener("click", function (e) { e.stopPropagation(); rowMenu.toggle(dots, p); });
    var tr = el("tr", { tabindex: "0", role: "button" }, [
      el("td", null, [el("div.trunc", { text: W.fmtDateTime(p.last_message_at || p.created_at) }), el("div.cell-sub.trunc", { text: (p.source === "manual" ? "Manual" : "Dari chat") + (p.hits > 1 ? " · " + p.hits + "× chat" : "") })]),
      el("td", null, [el("div.cell-main.trunc", { text: dash(p.name) }), el("div.cell-sub.mono.trunc", { text: dash(p.phone) })]),
      el("td", null, [el("div.trunc", { text: dash(p.address), title: p.address || "" }), el("div.cell-sub.trunc", { text: p.area ? "Area " + p.area : "—" })]),
      el("td", null, [el("div.trunc", { text: dash(p.package) })]),
      el("td", null, [el("div.trunc", { text: dash(p.summary), title: p.summary || "" }), el("div.cell-sub.trunc", { text: p.notes || "—", title: p.notes || "" })]),
      el("td", null, [badge(st[0], st[1])]),
      el("td.actions", null, [dots])
    ]);
    tr.addEventListener("click", function () { detail(p); });
    tr.addEventListener("keydown", function (e) { if (e.key === "Enter") detail(p); });
    return tr;
  }

  function render() {
    host.textContent = "";
    if (!S.rows.length) host.appendChild(W.emptyState("Belum ada calon pelanggan", "Daftar ini terisi saat ada yang chat menanyakan pemasangan baru, atau tambahkan secara manual."));
    else host.appendChild(el("table.table", null, [
      el("thead", null, [el("tr", null, ["Waktu", "Calon pelanggan", "Alamat / Area", "Paket diminati", "Kebutuhan & catatan", "Status", ["Aksi", "right"]].map(function (c) { var h = Array.isArray(c) ? c : [c, null]; return el("th", { text: h[0], "class": h[1] || null }); }))]),
      el("tbody", null, S.rows.map(row))
    ]));
    qs("[data-count]").textContent = W.fmtNum(S.total);
    var f = S.filter, bits = [];
    bits.push({ active: "belum selesai", all: "semua status" }[f.status] || (STATUS[f.status] || [f.status])[0].toLowerCase());
    if (f.from || f.to) bits.push((f.from || "awal") + " s.d. " + (f.to || "sekarang"));
    if (f.q) bits.push("“" + f.q + "”");
    qs("[data-filter-summary]").textContent = "Filter: " + bits.join(" · ");
    paintFoot();
  }

  var loading = 0;
  function load() {
    var seq = ++loading, p = new URLSearchParams();
    Object.keys(S.filter).forEach(function (k) { if (S.filter[k]) p.set(k, S.filter[k]); });
    p.set("limit", String(S.perPage)); p.set("offset", String(S.page * S.perPage));
    return W.api("GET", "/api/prospects?" + p.toString()).then(function (res) {
      if (seq !== loading) return;
      S.rows = (res && res.items) || []; S.total = (res && res.total) || 0;
      if (!S.rows.length && S.page > 0 && S.total > 0) { S.page = pages() - 1; return load(); }
      render();
    }).catch(function (e) { if (seq !== loading) return; host.textContent = ""; host.appendChild(W.errorState(e.message, load)); });
  }

  function setStatus(p, status) {
    W.api("POST", "/api/prospects/" + p.id + "/status", { status: status }).then(function () { W.toast("Status diperbarui.", "success"); return load(); }).catch(function (e) { W.toast(e.message, "error"); });
  }
  function remove(p) {
    W.confirmDialog("Hapus calon pelanggan?", (p.name || p.phone) + " akan dihapus permanen.", { danger: true, ok: "Hapus" })
      .then(function (yes) { if (!yes) return; return W.api("DELETE", "/api/prospects/" + p.id).then(function () { W.toast("Dihapus.", "success"); return load(); }); })
      .catch(function (e) { if (e) W.toast(e.message, "error"); });
  }
  function field(label, input, hint) { return el("div.field", null, [el("label", { text: label }), input, hint ? el("p.field-hint", { text: hint }) : null]); }
  function selectOf(opts, value) { var s = el("select.select", null, opts.map(function (o) { return el("option", { value: o[0], text: o[1] }); })); s.value = value || opts[0][0]; return s; }

  function detail(p) {
    var body = el("div.stack");
    var dl = el("dl.info-list");
    [["Nama", p.name], ["WhatsApp", p.phone], ["Alamat", p.address], ["Area", p.area], ["Paket diminati", p.package], ["Status", (STATUS[p.status] || [p.status])[0]],
     ["Sumber", p.source === "manual" ? "Manual" : "Dari chat"], ["Chat terakhir", p.last_message_at ? W.fmtDateTime(p.last_message_at) : "—"], ["Dibuat", W.fmtDateTime(p.created_at)]]
      .forEach(function (x) { dl.appendChild(el("div.info-row", null, [el("dt", { text: x[0] }), el("dd", { text: dash(x[1]) })])); });
    body.appendChild(dl);
    body.appendChild(el("div.field", null, [el("span.label", { text: "Kebutuhan (dari chat)" }), el("p", { text: dash(p.summary) })]));
    body.appendChild(el("div.field", null, [el("span.label", { text: "Catatan sales" }), el("p", { text: dash(p.notes) })]));
    var foot = [el("button.btn", { type: "button", text: "Tutup", "data-modal-dismiss": true })];
    if (p.chat_id) foot.push(el("a.btn", { href: "/inbox?chat=" + encodeURIComponent(p.chat_id), text: "Buka chat" }));
    var edit = el("button.btn.btn-primary", { type: "button", text: "Ubah" }); edit.addEventListener("click", function () { W.modal.close(); editor(p); }); foot.push(edit);
    W.modal.open({ title: "Calon pelanggan #" + p.id, size: "wide", body: body, footer: foot });
  }

  function editor(p) {
    p = p || {}; var isEdit = !!p.id;
    var in_ = {
      name: el("input.input", { type: "text", value: p.name || "", placeholder: "Nama" }),
      phone: el("input.input.mono", { type: "text", value: p.phone || "", placeholder: "08xxxxxxxxxx", inputmode: "tel" }),
      address: el("input.input", { type: "text", value: p.address || "", placeholder: "Alamat pemasangan" }),
      area: el("input.input", { type: "text", value: p.area || "", placeholder: "Area / zona" }),
      package: el("input.input", { type: "text", value: p.package || "", placeholder: "Paket yang diminati" }),
      status: selectOf(ORDER.map(function (s) { return [s, STATUS[s][0]]; }), p.status || "baru"),
      summary: el("textarea.input", { rows: 2, placeholder: "Kebutuhan dari chat" }),
      notes: el("textarea.input", { rows: 3, placeholder: "Catatan sales (hasil telepon, jadwal survey, dsb.)" })
    };
    in_.summary.value = p.summary || ""; in_.notes.value = p.notes || "";
    var body = el("div.stack", null, [
      el("div.form-grid", null, [field("Nama", in_.name), field("Nomor WhatsApp", in_.phone)]),
      field("Alamat", in_.address),
      el("div.form-grid", null, [field("Area", in_.area), field("Paket diminati", in_.package)]),
      field("Kebutuhan", in_.summary), field("Catatan sales", in_.notes), field("Status", in_.status)
    ]);
    var save = el("button.btn.btn-primary", { type: "button", text: isEdit ? "Simpan" : "Tambah" });
    save.addEventListener("click", function () {
      var payload = {}; Object.keys(in_).forEach(function (k) { payload[k] = in_[k].value; });
      if (!payload.name.trim() && !payload.phone.trim()) { W.toast("Isi minimal nama atau nomor.", "warn"); in_.name.focus(); return; }
      var undo = W.busy(save, "Menyimpan");
      (isEdit ? W.api("PATCH", "/api/prospects/" + p.id, payload) : W.api("POST", "/api/prospects", payload))
        .then(function () { W.modal.close(); W.toast(isEdit ? "Disimpan." : "Ditambahkan.", "success"); return load(); })
        .catch(function (e) { W.toast(e.message, "error"); }).then(undo);
    });
    W.modal.open({ title: isEdit ? "Ubah calon pelanggan" : "Calon pelanggan manual", size: "wide", body: body, footer: [el("button.btn", { type: "button", text: "Batal", "data-modal-dismiss": true }), save] });
  }

  var form = qs("[data-filters]");
  function readFilters() {
    var f = S.filter; f.q = form.elements.q.value.trim(); f.status = form.elements.status.value || "active"; f.from = form.elements.from.value; f.to = form.elements.to.value; S.page = 0; load();
  }
  form.addEventListener("submit", function (e) { e.preventDefault(); readFilters(); });
  form.elements.q.addEventListener("input", W.debounce(readFilters, 300));
  ["status", "from", "to"].forEach(function (k) { form.elements[k].addEventListener("change", readFilters); });
  qs("[data-filter-reset]").addEventListener("click", function () { form.reset(); form.elements.status.value = "active"; readFilters(); });
  sizeSel.addEventListener("change", function () { var first = S.page * S.perPage; S.perPage = Number(sizeSel.value) || 25; S.page = Math.floor(first / S.perPage); load(); });
  qs("[data-reload]").addEventListener("click", function (e) { var undo = W.busy(e.currentTarget, "Memuat"); load().then(undo); });
  qs("[data-new-prospect]").addEventListener("click", function () { editor(null); });
  W.onEvent("prospect", W.debounce(function () { load(); }, 1500));
  load();
})();

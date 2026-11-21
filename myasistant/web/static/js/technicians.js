/* MyAsistant — Petugas: the internal numbers the bot treats as staff. */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "technicians") return;
  var W = window.WA, el = W.el, qs = W.qs;
  var S = { rows: [] };
  var admin = W.role === "admin";

  /* Peran dibaca dari halaman, yang mengambilnya dari Go. Satu daftar, satu
     sumber: peran yang ditambah di Go langsung muncul di sini tanpa menyentuh
     berkas ini. */
  var ROLES = (function () {
    try {
      var n = document.getElementById("staffRoles");
      var v = n ? JSON.parse(n.textContent || "[]") : [];
      return Array.isArray(v) && v.length ? v : [{ role: "teknisi", label: "Teknisi" }];
    } catch (e) { return [{ role: "teknisi", label: "Teknisi" }]; }
  })();

  function roleLabel(role) {
    for (var i = 0; i < ROLES.length; i++) if (ROLES[i].role === role) return ROLES[i].label;
    return role || "Teknisi";
  }
  /* Warna lencana peran: yang paling luas haknya paling mencolok, supaya
     daftar panjang bisa dibaca sekilas tanpa membandingkan teks. */
  function roleBadge(role) {
    var cls = "badge-outline";
    if (role === "admin") cls = "badge-warning";
    else if (role === "helpdesk") cls = "badge-info";
    else if (role === "sales") cls = "badge-success";
    return el("span.badge." + cls, { text: roleLabel(role) });
  }

  function iconBtn(ico, label, fn, extra) {
    var b = el("button.btn-icon.btn-icon-sm" + (extra ? "." + extra : ""), { type: "button", "aria-label": label, "data-tip": label, html: W.icon(ico) });
    b.addEventListener("click", function (e) { e.stopPropagation(); fn(b); });
    return b;
  }

  function row(t) {
    var actions = el("td.actions");
    if (admin) {
      actions.appendChild(iconBtn("edit", "Ubah", function () { editor(t); }));
      actions.appendChild(iconBtn(t.enabled ? "x" : "check", t.enabled ? "Nonaktifkan" : "Aktifkan", function () { toggle(t); }));
      actions.appendChild(iconBtn("trash", "Hapus", function () { remove(t); }, "btn-icon-danger"));
    }
    return el("tr", null, [
      el("td", null, [el("div.row", null, [
        el("span.avatar.avatar-sm", { text: W.initials(t.name), "aria-hidden": "true" }),
        el("div", null, [el("div.cell-main", { text: t.name }), el("div.cell-sub", { text: t.notes || "—", title: t.notes || "" })])
      ])]),
      el("td.mono", { text: t.phone }),
      el("td", null, [roleBadge(t.role || "teknisi")]),
      el("td", { text: t.area || "—" }),
      el("td", null, [t.enabled ? el("span.badge.badge-success", { text: "Aktif" }) : el("span.badge.badge-outline", { text: "Nonaktif" })]),
      el("td", null, [el("div", { text: W.fmtDate(t.created_at) }), el("div.cell-sub", { text: t.created_by ? "oleh " + t.created_by : "" })]),
      actions
    ]);
  }
  function text(t) { return [t.name, t.phone, t.role, roleLabel(t.role), t.area, t.notes, t.enabled ? "Aktif" : "Nonaktif", t.created_by]; }

  var view = W.tableView({
    host: qs("[data-technicians]"), label: "petugas",
    columns: ["Petugas", "Nomor WhatsApp", "Peran", "Area", "Status", "Ditambahkan", ["Aksi", "right"]],
    row: row, text: text,
    empty: { title: "Belum ada petugas", text: "Tambahkan nomor staf internal supaya bot menjawab mereka sebagai rekan kerja." },
    onRender: function (info) { qs("[data-count]").textContent = W.fmtNum(info.matched); }
  });

  function load() {
    return W.api("GET", "/api/technicians").then(function (rows) {
      S.rows = Array.isArray(rows) ? rows : [];
      view.setItems(S.rows);
    }).catch(function (e) { var h = qs("[data-technicians]"); h.textContent = ""; h.appendChild(W.errorState(e.message, load)); });
  }

  function field(label, input, hint) {
    return el("div.field", null, [el("label", { text: label }), input, hint ? el("p.field-hint", { text: hint }) : null]);
  }

  function editor(t) {
    t = t || {};
    var isEdit = !!t.id;
    var name = el("input.input", { type: "text", value: t.name || "", placeholder: "Nama teknisi" });
    var phone = el("input.input.mono", { type: "text", value: t.phone || "", placeholder: "08xxxxxxxxxx", inputmode: "tel" });
    var role = el("select.select");
    ROLES.forEach(function (r) {
      role.appendChild(el("option", { value: r.role, text: r.label, selected: (t.role || "teknisi") === r.role }));
    });
    var area = el("input.input", { type: "text", value: t.area || "", placeholder: "Area tugas (opsional)" });
    var notes = el("textarea.input", { rows: 2, placeholder: "Catatan (opsional)" }); notes.value = t.notes || "";
    var enabled = el("input", { type: "checkbox" }); enabled.checked = t.enabled !== false;
    var body = el("div.stack", null, [
      el("div.form-grid", null, [field("Nama", name), field("Nomor WhatsApp", phone, "Disimpan dalam format 62xxxxxxxxxx.")]),
      field("Peran", role, "Peran menentukan data apa yang boleh dibaca nomor ini. Lihat tabelnya di bawah daftar."),
      field("Area tugas", area),
      field("Catatan", notes),
      el("div.field", null, [el("label.switch", null, [enabled, el("span.switch-track"), el("span.switch-label", { text: "Aktif (dikenali bot)" })])])
    ]);
    var save = el("button.btn.btn-primary", { type: "button", text: isEdit ? "Simpan" : "Tambah" });
    save.addEventListener("click", function () {
      var payload = { name: name.value, phone: phone.value, role: role.value, area: area.value, notes: notes.value, enabled: enabled.checked };
      if (!payload.name.trim()) { W.toast("Nama wajib diisi.", "warn"); name.focus(); return; }
      if (!payload.phone.trim()) { W.toast("Nomor wajib diisi.", "warn"); phone.focus(); return; }
      var undo = W.busy(save, "Menyimpan");
      (isEdit ? W.api("PATCH", "/api/technicians/" + t.id, payload) : W.api("POST", "/api/technicians", payload))
        .then(function () { W.modal.close(); W.toast(isEdit ? "Petugas disimpan." : "Petugas ditambahkan.", "success"); return load(); })
        .catch(function (e) { W.toast(e.message, "error"); }).then(undo);
    });
    W.modal.open({ title: isEdit ? "Ubah petugas" : "Tambah petugas", body: body,
      footer: [el("button.btn", { type: "button", text: "Batal", "data-modal-dismiss": true }), save] });
  }

  function toggle(t) {
    W.api("PATCH", "/api/technicians/" + t.id, { enabled: !t.enabled })
      .then(function () { W.toast(t.enabled ? "Petugas dinonaktifkan." : "Petugas diaktifkan.", "success"); return load(); })
      .catch(function (e) { W.toast(e.message, "error"); });
  }

  function remove(t) {
    W.confirmDialog("Hapus petugas?", t.name + " (" + t.phone + ") tidak lagi dikenali bot sebagai petugas internal.", { danger: true, ok: "Hapus" })
      .then(function (yes) { if (!yes) return; return W.api("DELETE", "/api/technicians/" + t.id).then(function () { W.toast("Dihapus.", "success"); return load(); }); })
      .catch(function (e) { if (e) W.toast(e.message, "error"); });
  }

  qs("[data-reload]").addEventListener("click", function (e) { var undo = W.busy(e.currentTarget, "Memuat"); load().then(undo); });
  var add = qs("[data-new-technician]");
  if (add) add.addEventListener("click", function () { editor(null); });
  load();
})();

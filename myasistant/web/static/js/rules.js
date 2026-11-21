/* MyAsistant — keyword rules: table, inline priority editing, modal editor with live tester. */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "rules") return;
  var W = window.WA, el = W.el, qs = W.qs, qsa = W.qsa;

  var S = { rules: [], devices: [], deviceID: "" };
  var MATCH = { contains: "Mengandung", exact: "Sama persis", prefix: "Diawali", regex: "Regex" };
  var SCOPE = { all: "Semua chat", private: "Chat pribadi", group: "Chat grup" };

  /* ------------------------------------------------------------ matching */

  function matches(rule, text) {
    var pattern = rule.pattern || "", body = String(text || "");
    if (!pattern) return false;
    var a = body.toLowerCase(), b = pattern.toLowerCase();
    switch (rule.match_type) {
      case "exact": return a.trim() === b.trim();
      case "prefix": return a.trim().indexOf(b.trim()) === 0;
      case "regex":
        try { return new RegExp(pattern, "i").test(body); } catch (e) { return null; }
      default: return a.indexOf(b) >= 0;
    }
  }

  /* --------------------------------------------------------------- table */

  function deviceName(id) {
    if (!id) return "Semua perangkat";
    var d = S.devices.find(function (x) { return x.id === id; });
    return (d && d.name) || id;
  }

  /* Only the rows on screen are built, so the inline priority input and the
     enable switch below are wired ten at a time. */
  function ruleRow(r) {
    var prio = el("input.input.input-prio.num", { type: "number", value: String(r.priority || 0), min: "0", max: "9999", "aria-label": "Prioritas " + (r.name || "") });
    prio.addEventListener("change", function () {
      var v = Number(prio.value) || 0;
      W.api("PATCH", "/api/rules/" + r.id, { priority: v })
        .then(function () { r.priority = v; W.toast("Prioritas diperbarui.", "success"); render(); })
        .catch(function (e) { prio.value = String(r.priority || 0); W.toast(e.message, "error"); });
    });

    var sw = el("input", { type: "checkbox", checked: r.enabled ? true : null, "aria-label": "Aktifkan " + (r.name || "") });
    sw.addEventListener("change", function () {
      W.api("PATCH", "/api/rules/" + r.id, { enabled: sw.checked })
        .then(function () { r.enabled = sw.checked; })
        .catch(function (e) { sw.checked = !sw.checked; W.toast(e.message, "error"); });
    });

    return el("tr", null, [
      el("td", null, [el("div.cell-main", { text: r.name || "(tanpa nama)" }),
        el("div.cell-sub", { text: deviceName(r.device_id) })]),
      el("td", null, [el("span.badge.badge-outline", { text: MATCH[r.match_type] || r.match_type || "\u2014" }),
        el("div.cell-sub.mono.truncate", { text: r.pattern || "", title: r.pattern || "" })]),
      el("td.cell-reply", null, [el("div.clamp-2", { text: r.reply || "" }),
        r.stop_ai ? el("span.badge.badge-warning", { text: "Hentikan AI" }) : null]),
      el("td", { text: SCOPE[r.scope] || r.scope || "\u2014" }),
      el("td", null, [prio]),
      el("td.right.num", { text: W.fmtNum(r.hit_count || 0) }),
      el("td", null, [el("label.switch", null, [sw, el("span.switch-track")])]),
      el("td.actions", null, [
        iconBtn("edit", "Ubah", function () { editor(r); }),
        iconBtn("trash", "Hapus", function () { remove(r); }, "is-danger")
      ])
    ]);
  }

  /* Everything the row shows: name and device, the match type and its
     pattern, the reply, the scope, the priority and the hit count. */
  function ruleText(r) {
    return [
      r.name, deviceName(r.device_id),
      MATCH[r.match_type] || r.match_type, r.pattern, r.reply,
      SCOPE[r.scope] || r.scope,
      r.stop_ai ? "Hentikan AI" : "",
      String(r.priority || 0), W.fmtNum(r.hit_count || 0)
    ];
  }

  var view = W.tableView({
    host: qs("[data-rules]"),
    label: "aturan",
    columns: ["Nama", "Pencocokan", "Balasan", "Cakupan", "Prioritas", ["Terpakai", "right"], "Aktif", ["Aksi", "right"]],
    row: ruleRow,
    text: ruleText,
    empty: {
      title: "Belum ada aturan",
      text: "Tambahkan balasan kata kunci untuk pertanyaan yang sering muncul.",
      // rebuilt per draw, so it cannot be a node that was already consumed
      action: function () { return mkBtn("Aturan baru", "plus", "btn-primary", function () { editor(null); }); }
    },
    onRender: function (info) { qs("[data-count]").textContent = W.fmtNum(info.matched); }
  });

  /* The device dropdown narrows the array; the table's own box narrows it
     again. Composition, not competition — neither one clears the other. */
  function render() {
    var rows = S.rules
      .filter(function (r) { return !S.deviceID || r.device_id === S.deviceID || !r.device_id; })
      .sort(function (a, b) { return (a.priority || 0) - (b.priority || 0); });
    view.setItems(rows);
  }

  function iconBtn(ico, label, fn, extra) {
    var b = el("button.btn-icon.btn-icon-sm" + (extra ? "." + extra : ""), {
      type: "button", "aria-label": label, "data-tip": label, html: W.icon(ico)
    });
    b.addEventListener("click", function () { fn(b); });
    return b;
  }
  function mkBtn(label, ico, cls, fn) {
    var b = el("button.btn.btn-sm" + (cls ? "." + cls : ""), { type: "button", html: W.icon(ico) + "<span>" + W.escapeHtml(label) + "</span>" });
    b.addEventListener("click", function () { fn(b); });
    return b;
  }

  /* -------------------------------------------------------------- editor */

  function editor(r) {
    r = r || {};
    var isEdit = !!r.id;
    var name = el("input.input", { type: "text", value: r.name || "", placeholder: "Jam operasional", autofocus: true });

    var dev = el("select.select", { "data-search": "" }, [el("option", { value: "", text: "Semua perangkat" })]);
    S.devices.forEach(function (d) { dev.appendChild(el("option", { value: d.id, text: d.name || d.id })); });
    dev.value = r.device_id || "";

    var match = el("select.select", null, Object.keys(MATCH).map(function (k) {
      return el("option", { value: k, text: MATCH[k] });
    }));
    match.value = r.match_type || "contains";

    var scope = el("select.select", null, Object.keys(SCOPE).map(function (k) {
      return el("option", { value: k, text: SCOPE[k] });
    }));
    scope.value = r.scope || "all";

    var pattern = el("input.input.mono", { type: "text", value: r.pattern || "", placeholder: "jam buka" });
    var reply = el("textarea.textarea", { rows: "5", text: r.reply || "", placeholder: "Kami buka setiap hari pukul 09.00–21.00 WIB." });
    var priority = el("input.input", { type: "number", min: "0", max: "9999", value: String(r.priority || 100) });
    var stopAI = el("input", { type: "checkbox", checked: r.stop_ai ? true : null });
    var enabled = el("input", { type: "checkbox", checked: r.enabled === false ? null : true });

    /* live tester */
    var sample = el("input.input", { type: "text", placeholder: "Ketik contoh pesan masuk…" });
    var verdict = el("p.tester-verdict.dim", { text: "Masukkan contoh pesan untuk mengujinya." });
    function test() {
      var v = sample.value;
      if (!v) { verdict.className = "tester-verdict dim"; verdict.textContent = "Masukkan contoh pesan untuk mengujinya."; return; }
      var res = matches({ match_type: match.value, pattern: pattern.value }, v);
      if (res === null) { verdict.className = "tester-verdict is-warn"; verdict.textContent = "Pola regex tidak valid."; return; }
      verdict.className = "tester-verdict " + (res ? "is-ok" : "is-no");
      verdict.textContent = res ? "Cocok — aturan ini akan dipakai." : "Tidak cocok.";
    }
    [sample, pattern].forEach(function (n) { n.addEventListener("input", test); });
    match.addEventListener("change", test);

    var body = el("div.stack", null, [
      el("div.form-grid", null, [
        el("div.field", null, [el("label", { text: "Nama aturan" }), name]),
        el("div.field", null, [el("label", { text: "Perangkat" }), dev])
      ]),
      el("div.form-grid", null, [
        el("div.field", null, [el("label", { text: "Jenis pencocokan" }), match]),
        el("div.field", null, [el("label", { text: "Cakupan" }), scope]),
        el("div.field", null, [el("label", { text: "Prioritas" }), priority,
          el("p.field-hint", { text: "Angka kecil diperiksa lebih dulu." })])
      ]),
      el("div.field", null, [el("label", { text: "Pola" }), pattern,
        el("p.field-hint", { text: "Untuk regex gunakan sintaks RE2, pencocokan tidak membedakan huruf besar/kecil." })]),
      el("div.field", null, [el("label", { text: "Balasan" }), reply]),
      el("div.field.tester", null, [
        el("span.label", { text: "Uji coba cepat" }), sample, verdict
      ]),
      el("div.stack-sm", null, [
        el("label.switch", null, [stopAI, el("span.switch-track"), el("span.switch-label", { text: "Hentikan AI setelah aturan ini cocok" })]),
        el("label.switch", null, [enabled, el("span.switch-track"), el("span.switch-label", { text: "Aturan aktif" })])
      ])
    ]);

    var save = el("button.btn.btn-primary", { type: "button", text: isEdit ? "Simpan perubahan" : "Buat aturan" });
    save.addEventListener("click", function () {
      if (!name.value.trim()) { W.toast("Nama aturan wajib diisi.", "warn"); name.focus(); return; }
      if (!pattern.value.trim()) { W.toast("Pola tidak boleh kosong.", "warn"); pattern.focus(); return; }
      if (!reply.value.trim()) { W.toast("Balasan tidak boleh kosong.", "warn"); reply.focus(); return; }
      if (match.value === "regex") {
        try { new RegExp(pattern.value); }
        catch (e) { W.toast("Pola regex tidak valid.", "error"); pattern.focus(); return; }
      }
      var payload = {
        device_id: dev.value, name: name.value.trim(), match_type: match.value,
        pattern: pattern.value, reply: reply.value, scope: scope.value,
        priority: Number(priority.value) || 0, stop_ai: stopAI.checked, enabled: enabled.checked
      };
      var undo = W.busy(save, "Menyimpan");
      W.api(isEdit ? "PATCH" : "POST", isEdit ? "/api/rules/" + r.id : "/api/rules", payload)
        .then(function () { W.modal.close(); W.toast(isEdit ? "Aturan diperbarui." : "Aturan dibuat.", "success"); return load(); })
        .catch(function (e) { W.toast(e.message, "error"); }).then(undo);
    });

    W.modal.open({
      title: isEdit ? "Ubah aturan" : "Aturan balasan baru", size: "wide", body: body,
      footer: [el("button.btn", { type: "button", "data-modal-dismiss": true, text: "Batal" }), save]
    });
  }

  function remove(r) {
    W.confirmDialog("Hapus aturan?", '"' + (r.name || "") + '" akan dihapus permanen.').then(function (ok) {
      if (!ok) return;
      W.api("DELETE", "/api/rules/" + r.id)
        .then(function () { W.toast("Aturan dihapus.", "success"); return load(); })
        .catch(function (e) { W.toast(e.message, "error"); });
    });
  }

  /* ---------------------------------------------------------------- boot */

  function load() {
    return Promise.all([
      W.api("GET", "/api/devices").catch(function () { return []; }),
      W.api("GET", "/api/rules" + (S.deviceID ? "?device_id=" + encodeURIComponent(S.deviceID) : ""))
    ]).then(function (res) {
      S.devices = res[0] || []; S.rules = res[1] || [];
      var sel = qs("[data-filter-device]");
      if (sel.options.length <= 1) {
        S.devices.forEach(function (d) { sel.appendChild(el("option", { value: d.id, text: d.name || d.id })); });
        sel.value = S.deviceID;
      }
      render();
    }).catch(function (err) {
      var host = qs("[data-rules]"); host.textContent = "";
      host.appendChild(W.errorState(err.message, load));
      W.toast(err.message, "error");
    });
  }

  qs("[data-filter-device]").addEventListener("change", function (e) {
    S.deviceID = e.target.value;
    view.resetPage();   // a different device is a different list; page 7 of the old one is meaningless
    load();
  });
  qs("[data-new-rule]").addEventListener("click", function () { editor(null); });
  qs("[data-reload]").addEventListener("click", function (e) { var u = W.busy(e.currentTarget, "Memuat"); load().then(u); });
  load();
})();

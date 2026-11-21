/* MyAsistant — Maintenance Area: declared repairs, their audience, and the close broadcast. */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "maintenance") return;
  var W = window.WA, el = W.el, qs = W.qs;

  var S = { rows: [], status: "active" };
  var DEFAULT_CLOSE = (function () {
    var node = document.getElementById("mt-default-close");
    if (!node) return "";
    try { return JSON.parse(node.textContent); } catch (e) { return node.textContent || ""; }
  })();

  function badge(text, cls) { return el("span.badge." + (cls || "badge-outline"), { text: text }); }

  var KIND_LABEL = { zona: "Zona", odp: "ODP", olt: "OLT", "": "Kata kunci" };
  /* "zona:Cibinong" -> {kind:"zona", name:"Cibinong"}; bare text is a keyword. */
  function parseRef(ref) {
    var m = /^(zona|odp|olt)\s*:\s*(.+)$/i.exec(String(ref || "").trim());
    return m ? { kind: m[1].toLowerCase(), name: m[2].trim() } : { kind: "", name: String(ref || "").trim() };
  }
  function makeRef(kind, name) { return kind ? kind + ":" + name : name; }
  function areaChip(ref, onRemove) {
    var r = parseRef(ref);
    var chip = el("span.badge." + (r.kind ? "badge-info" : "badge-outline"), { title: KIND_LABEL[r.kind] || "" }, [
      r.kind ? el("small", { text: KIND_LABEL[r.kind] + " " }) : null,
      document.createTextNode(r.name)
    ]);
    if (onRemove) {
      var x = el("button.chip-x", { type: "button", "aria-label": "Hapus " + r.name, text: "\u00d7" });
      x.addEventListener("click", function (e) { e.stopPropagation(); onRemove(ref); });
      chip.appendChild(x);
    }
    return chip;
  }

  var areaCache = null;
  function loadAreas() {
    if (areaCache) return Promise.resolve(areaCache);
    return W.api("GET", "/api/maintenances/areas").then(function (res) {
      areaCache = { source: (res && res.source) || "local", areas: (res && res.areas) || [] };
      return areaCache;
    }).catch(function () { areaCache = { source: "none", areas: [] }; return areaCache; });
  }

  function schedule(m) {
    if (!m.time_known || (!m.starts_at && !m.ends_at)) return "Waktu belum dapat disampaikan";
    if (m.starts_at && m.ends_at) return W.fmtDateTime(m.starts_at) + " – " + W.fmtDateTime(m.ends_at);
    if (m.ends_at) return "Perkiraan selesai " + W.fmtDateTime(m.ends_at);
    return "Mulai " + W.fmtDateTime(m.starts_at);
  }

  function iconBtn(ico, label, fn, extra) {
    var b = el("button.btn-icon.btn-icon-sm" + (extra ? "." + extra : ""), {
      type: "button", "aria-label": label, "data-tip": label, html: W.icon(ico)
    });
    b.addEventListener("click", function (e) { e.stopPropagation(); fn(b); });
    return b;
  }

  function row(m) {
    var areas = el("div.mt-areas", null, (m.areas || []).map(function (a) { return areaChip(a); }));
    var actions = el("td.actions");
    actions.appendChild(iconBtn("group", "Pelanggan terdampak", function () { audience(m); }));
    if (m.status === "active") {
      actions.appendChild(iconBtn("edit", "Ubah", function () { editor(m); }));
      actions.appendChild(iconBtn("check", "Tutup & kabari pelanggan", function () { closeDialog(m); }));
    } else {
      actions.appendChild(iconBtn("refresh", "Buka kembali", function () { reopen(m); }));
    }
    if (W.role === "admin") actions.appendChild(iconBtn("trash", "Hapus", function () { remove(m); }, "btn-icon-danger"));
    var tr = el("tr", { "data-id": m.id }, [
      el("td", null, [
        el("div.cell-main", { text: m.title, title: m.title }),
        m.description ? el("div.cell-sub.wrap2", { text: m.description, title: m.description }) : null,
        el("div.tiny.dim", { text: "Dibuat " + W.fmtDateTime(m.created_at) + (m.created_by ? " oleh " + m.created_by : "") })
      ]),
      el("td", null, [areas]),
      el("td", null, [
        el("div.cell-sub", { text: schedule(m) }),
        m.notice ? el("div.tiny.dim.wrap2", { text: "Catatan: " + m.notice, title: m.notice }) : null
      ]),
      el("td", null, [
        el("div", { text: W.fmtNum(m.hits || 0) + " pelanggan" }),
        m.status === "closed" ? el("div.cell-sub", { text: W.fmtNum(m.notified || 0) + " dikabari" }) : null
      ]),
      el("td", null, [
        m.status === "active" ? badge("Berjalan", "badge-warning") : badge("Ditutup", "badge-success"),
        m.closed_at ? el("div.tiny.dim", { text: W.fmtDateTime(m.closed_at) + (m.closed_by ? " oleh " + m.closed_by : "") }) : null
      ]),
      actions
    ]);
    return tr;
  }

  function text(m) {
    return [m.title, m.description, (m.areas || []).join(" "), schedule(m), m.notice, m.status === "active" ? "Berjalan" : "Ditutup", m.created_by, m.closed_by];
  }

  var view = W.tableView({
    host: qs("[data-maintenances]"),
    label: "maintenance",
    columns: ["Maintenance", "Area", "Jadwal", "Terdampak", "Status", ["Aksi", "right"]],
    row: row, text: text,
    empty: { title: "Belum ada maintenance", text: "Tambahkan saat ada perbaikan massal, supaya bot bisa memberi tahu pelanggan di area itu." },
    onRender: function (info) { qs("[data-count]").textContent = W.fmtNum(info.matched); }
  });

  function load() {
    return W.api("GET", "/api/maintenances?status=" + encodeURIComponent(S.status)).then(function (rows) {
      S.rows = Array.isArray(rows) ? rows : [];
      view.setItems(S.rows);
    }).catch(function (e) {
      var host = qs("[data-maintenances]");
      host.textContent = "";
      host.appendChild(W.errorState(e.message, load));
    });
  }

  function field(label, input, hint) {
    return el("div.field", null, [el("label", { text: label }), input, hint ? el("p.field-hint", { text: hint }) : null]);
  }
  function toLocalInput(v) {
    if (!v) return "";
    var d = new Date(v);
    if (isNaN(d.getTime())) return "";
    var p = function (n) { return (n < 10 ? "0" : "") + n; };
    return d.getFullYear() + "-" + p(d.getMonth() + 1) + "-" + p(d.getDate()) + "T" + p(d.getHours()) + ":" + p(d.getMinutes());
  }

  function editor(m) {
    m = m || {};
    var isEdit = !!m.id;
    var title = el("input.input", { type: "text", value: m.title || "", placeholder: "Perbaikan kabel backbone Cibinong" });
    /* Area picker: billing's zones/ODPs/OLTs as a searchable checklist, plus a
       free keyword box for address matching. Selection lives in `selected`. */
    var selected = (m.areas || []).filter(function (r) { return parseRef(r).kind; });
    var kwInit = (m.areas || []).filter(function (r) { return !parseRef(r).kind; }).join(", ");
    var chips = el("div.mt-areas.mt-selected");
    var pickList = el("div.mt-picklist");
    var pickQ = el("input.input", { type: "search", placeholder: "Klik untuk memilih zona, ODP, atau OLT\u2026", autocomplete: "off", role: "combobox", "aria-expanded": "false", "aria-haspopup": "listbox" });
    var sourceNote = el("p.field-hint", { text: "Memuat daftar area dari billing\u2026" });
    var kw = el("input.input", { type: "text", value: kwInit, placeholder: "Kata kunci alamat, pisahkan koma (opsional), mis. Jl. Melati" });
    function paintChips() {
      chips.textContent = "";
      if (!selected.length) { chips.appendChild(el("span.dim.small", { text: "Belum ada area dipilih" })); return; }
      selected.forEach(function (ref) {
        chips.appendChild(areaChip(ref, function (r) { selected = selected.filter(function (x) { return x !== r; }); paintChips(); paintList(); }));
      });
    }
    function paintList() {
      var all = (areaCache && areaCache.areas) || [];
      var q = pickQ.value.trim().toLowerCase();
      pickList.textContent = "";
      var shown = all.filter(function (a) {
        return !q || (a.name + " " + (a.zone || "") + " " + (KIND_LABEL[a.kind] || "")).toLowerCase().indexOf(q) >= 0;
      }).slice(0, 80);
      if (!shown.length) { pickList.appendChild(el("p.dim.small", { text: all.length ? "Tidak ada area yang cocok." : "Daftar area kosong." })); return; }
      ["zona", "odp", "olt", ""].forEach(function (kind) {
        var group = shown.filter(function (a) { return (a.kind || "") === kind; });
        if (!group.length) return;
        pickList.appendChild(el("p.mt-pick-head", { text: KIND_LABEL[kind] }));
        group.forEach(function (a) {
          var ref = makeRef(a.kind || "", a.name);
          var on = selected.indexOf(ref) >= 0;
          var cb = el("input", { type: "checkbox", checked: on ? true : null });
          cb.addEventListener("change", function () {
            if (cb.checked) { if (selected.indexOf(ref) < 0) selected.push(ref); }
            else selected = selected.filter(function (x) { return x !== ref; });
            paintChips();
          });
          pickList.appendChild(el("label.mt-pick", null, [cb,
            el("span.mt-pick-name", { text: a.name }),
            el("span.tiny.dim", { text: (a.zone ? a.zone + " \u00b7 " : "") + W.fmtNum(a.customers || 0) + " pelanggan" + (a.company ? " \u00b7 " + a.company.toUpperCase() : "") })]));
        });
      });
    }
    pickQ.addEventListener("input", W.debounce(function () { openList(); paintList(); }, 120));
    /* The list behaves like a dropdown: it appears when the search field is
       clicked or focused, stays while the operator ticks areas inside it, and
       closes on a click elsewhere or on Esc. */
    var picker = el("div.mt-picker", null, [pickQ, pickList]);
    pickList.hidden = true;
    function openList() { if (pickList.hidden) { pickList.hidden = false; pickQ.setAttribute("aria-expanded", "true"); paintList(); } }
    function closeList() { pickList.hidden = true; pickQ.setAttribute("aria-expanded", "false"); }
    pickQ.addEventListener("focus", openList);
    pickQ.addEventListener("click", openList);
    pickQ.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && !pickList.hidden) { e.preventDefault(); e.stopPropagation(); closeList(); }
      else if (e.key === "ArrowDown") { openList(); var first = qs("input", pickList); if (first) { e.preventDefault(); first.focus(); } }
    });
    pickList.addEventListener("keydown", function (e) {
      if (e.key === "Escape") { e.preventDefault(); e.stopPropagation(); closeList(); pickQ.focus(); }
    });
    document.addEventListener("pointerdown", function onOutside(e) {
      if (!document.body.contains(picker)) { document.removeEventListener("pointerdown", onOutside); return; }
      if (!picker.contains(e.target)) closeList();
    });
    loadAreas().then(function (c) {
      sourceNote.textContent = c.source === "billing"
        ? "Daftar zona, ODP, dan OLT diambil langsung dari billing. Pelanggan dicocokkan persis dengan zona/ODP/OLT miliknya."
        : c.source === "local"
          ? "Billing belum menyediakan daftar area; yang ditampilkan adalah nama yang pernah terlihat pada pelanggan terverifikasi. Perbarui billing untuk daftar lengkap."
          : "Daftar area tidak bisa dimuat. Pakai kata kunci alamat di bawah.";
      if (!pickList.hidden) paintList();
    });
    paintChips();
    var areas = el("div.stack-sm", null, [chips, picker, sourceNote]);
    var desc = el("textarea.input", { rows: 2, placeholder: "Penyebab atau pekerjaan yang dilakukan (disampaikan ke pelanggan)" });
    desc.value = m.description || "";
    var timeKnown = el("input", { type: "checkbox" });
    timeKnown.checked = m.time_known !== false;
    var starts = el("input.input", { type: "datetime-local", value: toLocalInput(m.starts_at) });
    var ends = el("input.input", { type: "datetime-local", value: toLocalInput(m.ends_at) });
    var notice = el("input.input", { type: "text", value: m.notice || "", placeholder: "Misal: teknisi sudah di lokasi" });
    var timeRow = el("div.form-grid", null, [field("Mulai", starts), field("Perkiraan selesai", ends)]);
    function syncTime() { timeRow.hidden = !timeKnown.checked; }
    timeKnown.addEventListener("change", syncTime); syncTime();

    var body = el("div.stack", null, [
      field("Judul", title),
      field("Area terdampak", areas, "Pisahkan dengan koma. Dicocokkan sebagai kata kunci (minimal 3 huruf) terhadap alamat, area, ODP, dan POP pelanggan. Contoh: “Cibinong” akan mengenai semua alamat yang memuat kata itu."),
      field("Keterangan", desc),
      el("div.field", null, [el("label.switch", null, [timeKnown, el("span.switch-track"), el("span.switch-label", { text: "Waktu pengerjaan dapat disampaikan ke pelanggan" })]),
        el("p.field-hint", { text: "Bila dimatikan, bot menyampaikan bahwa perkiraan waktu selesai belum dapat disampaikan." })]),
      timeRow,
      field("Catatan tambahan untuk pelanggan", notice)
    ]);
    var save = el("button.btn.btn-primary", { type: "button", text: isEdit ? "Simpan" : "Aktifkan" });
    save.addEventListener("click", function () {
      var refs = selected.slice();
      kw.value.split(/[,;\n]/).forEach(function (k) { k = k.trim(); if (k && refs.indexOf(k) < 0) refs.push(k); });
      var payload = {
        title: title.value, areas: refs, description: desc.value,
        time_known: timeKnown.checked, starts_at: timeKnown.checked ? starts.value : "", ends_at: timeKnown.checked ? ends.value : "",
        notice: notice.value
      };
      if (!payload.title.trim()) { W.toast("Judul wajib diisi.", "warn"); title.focus(); return; }
      if (!payload.areas.length) { W.toast("Pilih minimal satu area atau isi kata kunci.", "warn"); pickQ.focus(); return; }
      var undo = W.busy(save, "Menyimpan");
      var req = isEdit ? W.api("PATCH", "/api/maintenances/" + m.id, payload) : W.api("POST", "/api/maintenances", payload);
      req.then(function () {
        W.modal.close();
        W.toast(isEdit ? "Maintenance disimpan." : "Maintenance diaktifkan. Bot mulai memberi tahu pelanggan di area ini.", "success");
        return load();
      }).catch(function (e) { W.toast(e.message, "error"); }).then(undo);
    });
    W.modal.open({
      title: isEdit ? "Ubah maintenance" : "Maintenance baru", size: "wide", body: body,
      footer: [el("button.btn", { type: "button", text: "Batal", "data-modal-dismiss": true }), save]
    });
  }

  function audience(m) {
    var body = el("div", null, [el("p.dim.small", { text: "Memuat…" })]);
    W.modal.open({ title: "Pelanggan terdampak · " + m.title, size: "wide", body: body,
      footer: [el("button.btn", { type: "button", text: "Tutup", "data-modal-dismiss": true })] });
    W.api("GET", "/api/maintenances/" + m.id + "/hits").then(function (rows) {
      body.textContent = "";
      if (!rows || !rows.length) {
        body.appendChild(W.emptyState("Belum ada pelanggan terdampak", "Daftar terisi saat pelanggan di area ini mengirim keluhan."));
        return;
      }
      body.appendChild(el("div.table-wrap", null, [el("table.table", null, [
        el("thead", null, [el("tr", null, ["Pelanggan", "Area cocok", "Keluhan", "Terakhir", "Dikabari", ""].map(function (h) { return el("th", { text: h }); }))]),
        el("tbody", null, rows.map(function (h) {
          var open = el("a.btn-icon.btn-icon-sm", { href: "/inbox?chat=" + encodeURIComponent(h.chat_id), "aria-label": "Buka chat", "data-tip": "Buka chat", html: W.icon("send") });
          return el("tr", null, [
            el("td", null, [el("div.cell-main", { text: h.customer_name || h.phone || h.chat_jid }),
              el("div.cell-sub.mono", { text: (h.customer_id ? h.customer_id + " · " : "") + (h.phone || "") })]),
            el("td", null, [badge(h.area || "—")]),
            el("td", null, [el("div", { text: W.fmtNum(h.hits || 1) + "×" })]),
            el("td", null, [el("div", { text: W.fmtDateTime(h.last_at) })]),
            el("td", null, [h.notified_at ? badge("Terkirim " + W.shortTime(h.notified_at), "badge-success")
              : h.notify_error ? el("span.badge.badge-danger", { text: "Gagal", title: h.notify_error }) : badge("Belum")]),
            el("td.actions", null, [open])
          ]);
        }))
      ])]));
    }).catch(function (e) { body.textContent = ""; body.appendChild(W.errorState(e.message)); });
  }

  function closeDialog(m) {
    var msg = el("textarea.input", { rows: 5 });
    msg.value = m.close_message || DEFAULT_CLOSE;
    var preview = el("p.small.dim");
    function paint() {
      var sample = String(msg.value).replace(/\{\{(nama|name)\}\}/g, "Budi").replace(/\{\{area\}\}/g, parseRef((m.areas || [])[0]).name || "area").replace(/\{\{(judul|title)\}\}/g, m.title || "");
      preview.textContent = "Contoh: " + sample;
    }
    msg.addEventListener("input", paint); paint();
    var body = el("div.stack", null, [
      el("p", { text: "Menutup maintenance ini akan mengirim pesan di bawah ke " + W.fmtNum(m.hits || 0) + " pelanggan yang tercatat mengeluh di area " + (m.areas || []).map(function (r) { return parseRef(r).name; }).join(", ") + ". Pelanggan lain tidak dikirimi." }),
      field("Pesan ke pelanggan", msg, "Placeholder: {{nama}}, {{area}}, {{judul}}. Pesan dikirim berjeda 2 detik."),
      preview
    ]);
    var ok = el("button.btn.btn-primary", { type: "button", text: "Tutup & kirim" });
    ok.addEventListener("click", function () {
      var undo = W.busy(ok, "Menutup");
      W.api("POST", "/api/maintenances/" + m.id + "/close", { message: msg.value }).then(function (res) {
        W.modal.close();
        var n = (res && res.queued) || 0;
        W.toast(n ? "Maintenance ditutup. " + W.fmtNum(n) + " pelanggan sedang dikabari." : "Maintenance ditutup. Tidak ada pelanggan yang perlu dikabari.", "success");
        return load();
      }).catch(function (e) { W.toast(e.message, "error"); }).then(undo);
    });
    W.modal.open({ title: "Tutup maintenance · " + m.title, size: "wide", body: body,
      footer: [el("button.btn", { type: "button", text: "Batal", "data-modal-dismiss": true }), ok] });
  }

  function reopen(m) {
    W.confirmDialog("Buka kembali maintenance?", "Bot akan kembali memberi tahu pelanggan di area ini bahwa perbaikan masih berlangsung.", { ok: "Buka kembali" })
      .then(function (yes) {
        if (!yes) return;
        return W.api("POST", "/api/maintenances/" + m.id + "/reopen", {}).then(function () { W.toast("Maintenance dibuka kembali.", "success"); return load(); });
      }).catch(function (e) { if (e) W.toast(e.message, "error"); });
  }

  function remove(m) {
    W.confirmDialog("Hapus maintenance?", "“" + m.title + "” beserta daftar pelanggan terdampaknya akan dihapus permanen.", { danger: true, ok: "Hapus" })
      .then(function (yes) {
        if (!yes) return;
        return W.api("DELETE", "/api/maintenances/" + m.id).then(function () { W.toast("Dihapus.", "success"); return load(); });
      }).catch(function (e) { if (e) W.toast(e.message, "error"); });
  }

  qs("[data-filter-status]").addEventListener("change", function (e) { S.status = e.target.value; load(); });
  qs("[data-reload]").addEventListener("click", function (e) { var undo = W.busy(e.currentTarget, "Memuat"); load().then(undo); });
  qs("[data-new-maintenance]").addEventListener("click", function () { editor(null); });
  W.onEvent("maintenance", W.debounce(function () { load(); }, 1500));

  load();
})();

/* MyAsistant — AI personas: cards, editor modal, prompt tester. */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "agents") return;
  var W = window.WA, el = W.el, qs = W.qs, qsa = W.qsa;

  /* Katalog tugas berkala dibaca dari halaman, yang mengambilnya dari Go.
     Satu sumber: tugas yang ditambahkan di Go langsung muncul di sini tanpa
     menyentuh berkas ini. Kosong kalau halamannya belum mengirimkannya, dan
     editor tetap bekerja tanpa bagian tugas. */
  var TUGAS = (function () {
    try {
      var n = document.getElementById("agentTasks");
      var v = n ? JSON.parse(n.textContent || "[]") : [];
      return Array.isArray(v) ? v : [];
    } catch (e) { return []; }
  })();

  var grid = qs("[data-agent-grid]");
  var S = { agents: [], models: null };
  var VARS = ["{{name}}", "{{chat}}", "{{time}}", "{{date}}"];

  /* --------------------------------------------------------------- cards */

  function card(a) {
    var node = el("article.card.agent-card", { "data-agent": a.id });

    var sw = el("input", { type: "checkbox", checked: a.enabled ? true : null, "aria-label": "Aktifkan agen " + (a.name || "") });
    sw.addEventListener("change", function () {
      W.api("PATCH", "/api/agents/" + a.id, { enabled: sw.checked })
        .then(function () { a.enabled = sw.checked; W.toast(sw.checked ? "Agen diaktifkan." : "Agen dinonaktifkan.", "success"); })
        .catch(function (e) { sw.checked = !sw.checked; W.toast(e.message, "error"); });
    });

    node.appendChild(el("div.row-between", null, [
      el("div.row", null, [
        el("span.avatar.avatar-lg", { html: W.icon("sparkles", "ico-lg"), "aria-hidden": "true" }),
        el("div.truncate", null, [
          el("strong.truncate", { text: a.name || "Agen" }),
          el("div.tiny.dim.mono.truncate", { text: a.model || "model default" })
        ])
      ]),
      el("div.row", null, [
        a.is_default ? el("span.badge.badge-accent", { text: "Default" }) : null,
        el("label.switch", null, [sw, el("span.switch-track")])
      ])
    ]));

    node.appendChild(el("div.agent-meta", null, [
      meta("Temperatur", String(a.temperature !== undefined ? a.temperature : "—")),
      meta("Token maks", W.fmtNum(a.max_tokens || 0)),
      meta("Riwayat", W.fmtNum(a.history_limit || 0) + " pesan"),
      meta("Jeda balas", W.fmtNum(a.reply_delay_ms || 0) + " ms")
    ]));

    node.appendChild(el("div.prompt-preview.clamp-3", { text: a.system_prompt || "Belum ada system prompt." }));

    var actions = el("div.btn-group");
    actions.appendChild(mkBtn("Ubah", "edit", "", function () { editor(a); }));
    actions.appendChild(mkBtn("Tes agen", "play", "btn-violet", function () { tester(a); }));
    if (!a.is_default) {
      actions.appendChild(mkBtn("Jadikan default", "check", "", function (b) {
        var undo = W.busy(b);
        W.api("PATCH", "/api/agents/" + a.id, { is_default: true })
          .then(function () { W.toast("Agen default diperbarui.", "success"); return load(); })
          .catch(function (e) { W.toast(e.message, "error"); }).then(undo);
      }));
      actions.appendChild(mkBtn("Hapus", "trash", "btn-danger-ghost", function () {
        W.confirmDialog("Hapus agen " + (a.name || "") + "?", "Perangkat yang memakai agen ini akan kembali ke agen default.")
          .then(function (ok) {
            if (!ok) return;
            W.api("DELETE", "/api/agents/" + a.id)
              .then(function () { W.toast("Agen dihapus.", "success"); return load(); })
              .catch(function (e) { W.toast(e.message, "error"); });
          });
      }));
    }
    node.appendChild(actions);
    return node;
  }

  function meta(k, v) { return el("div", null, [el("span", { text: k }), el("b", { text: v })]); }

  function mkBtn(label, ico, cls, fn) {
    var b = el("button.btn.btn-sm" + (cls ? "." + cls : ""), { type: "button", html: W.icon(ico) + "<span>" + W.escapeHtml(label) + "</span>" });
    b.addEventListener("click", function () { fn(b); });
    return b;
  }

  function render() {
    grid.textContent = "";
    if (!S.agents.length) {
      grid.appendChild(W.emptyState("Belum ada agen AI", "Buat persona pertama agar bot tahu cara menjawab pelanggan.",
        mkBtn("Agen baru", "plus", "btn-primary", function () { editor(null); })));
      return;
    }
    S.agents.forEach(function (a) { grid.appendChild(card(a)); });
  }

  /* -------------------------------------------------------------- models */

  function modelField(current) {
    var sel = el("select.select", { "aria-label": "Model AI", "data-search": "" });
    var free = el("input.input", { type: "text", value: current || "", placeholder: "nama-model/kustom", hidden: true, "aria-label": "Nama model kustom" });
    var toggle = el("button.btn.btn-sm.btn-ghost", { type: "button", text: "Ketik manual" });
    sel.appendChild(el("option", { value: "", text: "Gunakan model default pengaturan" }));

    function fill(list) {
      list.forEach(function (m) {
        sel.appendChild(el("option", { value: m.id, text: (m.name || m.id) + (m.context_length ? " · " + W.fmtNum(m.context_length) + " token" : "") }));
      });
      if (current && !list.some(function (m) { return m.id === current; })) {
        sel.appendChild(el("option", { value: current, text: current + " (kustom)" }));
      }
      sel.value = current || "";
    }

    if (S.models) fill(S.models);
    else {
      sel.appendChild(el("option", { value: "__loading", text: "Memuat daftar model…" }));
      W.api("GET", "/api/ai/models").then(function (rows) {
        S.models = rows || [];
        qsa("option[value='__loading']", sel).forEach(function (o) { o.remove(); });
        fill(S.models);
      }).catch(function () {
        qsa("option[value='__loading']", sel).forEach(function (o) { o.remove(); });
        fill([]);
        toggle.click();
      });
    }

    toggle.addEventListener("click", function () {
      var on = free.hidden;
      free.hidden = !on; sel.hidden = on;
      toggle.textContent = on ? "Pilih dari daftar" : "Ketik manual";
      if (on) { free.value = sel.value; free.focus(); }
    });

    return {
      node: el("div.field", null, [
        el("div.row-between", null, [el("span.label", { text: "Model" }), toggle]),
        sel, free,
        el("p.field-hint", { text: "Daftar diambil dari 9Router. Kosongkan untuk mengikuti pengaturan global." })
      ]),
      value: function () { return free.hidden ? (sel.value === "__loading" ? "" : sel.value) : free.value.trim(); }
    };
  }

  /* -------------------------------------------------------------- editor */

  function editor(a) {
    a = a || {};
    var isEdit = !!a.id;
    var name = el("input.input", { type: "text", value: a.name || "", placeholder: "Customer Service", autofocus: true });
    var model = modelField(a.model);
    var prompt = el("textarea.textarea.prompt-input", { rows: "10", text: a.system_prompt || "", placeholder: "Kamu adalah asisten layanan pelanggan yang ramah…" });
    var counter = el("p.counter", { text: "0 karakter" });
    function count() { counter.textContent = W.fmtNum(prompt.value.length) + " karakter"; }
    prompt.addEventListener("input", count); count();

    var hints = el("div.var-hints", null, VARS.map(function (v) {
      var b = el("button", { type: "button", text: v, "data-tip": "Sisipkan " + v });
      b.addEventListener("click", function () {
        var p = prompt.selectionStart || prompt.value.length;
        prompt.value = prompt.value.slice(0, p) + v + prompt.value.slice(prompt.selectionEnd || p);
        prompt.focus(); prompt.setSelectionRange(p + v.length, p + v.length); count();
      });
      return b;
    }));

    var temp = el("input.range", { type: "range", min: "0", max: "2", step: "0.1", value: String(a.temperature !== undefined ? a.temperature : 0.7) });
    var tempOut = el("output.num.small", { text: temp.value });
    temp.addEventListener("input", function () { tempOut.textContent = temp.value; });

    var maxTokens = el("input.input", { type: "number", min: "64", max: "32000", value: String(a.max_tokens || 800) });
    var history = el("input.input", { type: "number", min: "0", max: "100", value: String(a.history_limit || 10) });
    var delay = el("input.input", { type: "number", min: "0", max: "60000", step: "100", value: String(a.reply_delay_ms || 800) });
    var typing = el("input", { type: "checkbox", checked: a.typing_preview === false ? null : true });
    var isDefault = el("input", { type: "checkbox", checked: a.is_default ? true : null });
    var enabled = el("input", { type: "checkbox", checked: a.enabled === false ? null : true });

    // Tugas berkala. Daftarnya dari katalog Go, jadi tidak ada kunci yang
    // bisa diketik dan tidak ada tugas yang muncul di sini tanpa ada kodenya.
    var dipegang = Array.isArray(a.tasks) ? a.tasks : [];
    var kotakTugas = TUGAS.map(function (t) {
      var cb = el("input", { type: "checkbox", checked: dipegang.indexOf(t.key) >= 0 ? true : null });
      cb.dataset.key = t.key;
      return el("label.switch.astack-tugas", null, [
        cb, el("span.switch-track"),
        el("span", null, [
          el("span.switch-label", { text: t.label }),
          el("span.field-hint", { text: t.desc })
        ])
      ]);
    });
    var tugasField = TUGAS.length
      ? el("div.field", null, [el("label", { text: "Tugas berkala" })].concat(kotakTugas))
      : null;

    var body = el("div.stack", null, [
      el("div.form-grid", null, [
        el("div.field", null, [el("label", { text: "Nama agen" }), name]),
        model.node
      ]),
      el("div.field", null, [
        el("label", { text: "System prompt" }), prompt, hints, counter,
        el("p.field-hint", { text: "Variabel di atas diganti otomatis saat bot membalas." })
      ]),
      el("div.form-grid", null, [
        el("div.field", null, [el("div.row-between", null, [el("span.label", { text: "Temperatur" }), tempOut]), temp,
          el("p.field-hint", { text: "0 = konsisten, 2 = sangat kreatif." })]),
        el("div.field", null, [el("label", { text: "Token maksimum" }), maxTokens]),
        el("div.field", null, [el("label", { text: "Batas riwayat (pesan)" }), history]),
        el("div.field", null, [el("label", { text: "Jeda balas (ms)" }), delay])
      ]),
      el("div.stack-sm", null, [
        el("label.switch", null, [typing, el("span.switch-track"), el("span.switch-label", { text: "Tampilkan indikator mengetik" })]),
        el("label.switch", null, [isDefault, el("span.switch-track"), el("span.switch-label", { text: "Jadikan agen default" })]),
        el("label.switch", null, [enabled, el("span.switch-track"), el("span.switch-label", { text: "Agen aktif" })])
      ]),
      tugasField
    ]);

    var save = el("button.btn.btn-primary", { type: "button", text: isEdit ? "Simpan perubahan" : "Buat agen" });
    save.addEventListener("click", function () {
      if (!name.value.trim()) { W.toast("Nama agen wajib diisi.", "warn"); name.focus(); return; }
      if (!prompt.value.trim()) { W.toast("System prompt tidak boleh kosong.", "warn"); prompt.focus(); return; }
      var payload = {
        name: name.value.trim(), model: model.value(), system_prompt: prompt.value,
        temperature: Number(temp.value), max_tokens: Number(maxTokens.value) || 800,
        history_limit: Number(history.value) || 0, reply_delay_ms: Number(delay.value) || 0,
        typing_preview: typing.checked, is_default: isDefault.checked, enabled: enabled.checked,
        tasks: kotakTugas.map(function (l) { return l.querySelector("input"); })
          .filter(function (cb) { return cb.checked; })
          .map(function (cb) { return cb.dataset.key; })
      };
      var undo = W.busy(save, "Menyimpan");
      W.api(isEdit ? "PATCH" : "POST", isEdit ? "/api/agents/" + a.id : "/api/agents", payload)
        .then(function () { W.modal.close(); W.toast(isEdit ? "Agen diperbarui." : "Agen dibuat.", "success"); return load(); })
        .catch(function (e) { W.toast(e.message, "error"); }).then(undo);
    });

    W.modal.open({
      title: isEdit ? "Ubah agen" : "Agen AI baru", size: "wide", body: body,
      footer: [el("button.btn", { type: "button", "data-modal-dismiss": true, text: "Batal" }), save]
    });
  }

  /* -------------------------------------------------------------- tester */

  function tester(a) {
    var input = el("textarea.textarea", { rows: "3", placeholder: "Halo, apakah toko buka hari ini?", autofocus: true });
    var out = el("div.test-output.dim", { text: "Hasil balasan akan muncul di sini." });
    var meta = el("p.tiny.dim");
    var run = el("button.btn.btn-violet", { type: "button", html: W.icon("sparkles") + "<span>Jalankan tes</span>" });

    run.addEventListener("click", function () {
      var text = input.value.trim();
      if (!text) { input.focus(); return; }
      var undo = W.busy(run, "Menjalankan");
      out.classList.add("dim"); out.textContent = "Menunggu jawaban AI…";
      meta.textContent = "";
      W.api("POST", "/api/settings/ai-test", { prompt: text, agent_id: a.id }).then(function (res) {
        out.classList.remove("dim");
        out.textContent = (res && res.reply) || "(tidak ada balasan)";
        meta.textContent = res && res.latency_ms ? "Latensi " + W.fmtNum(res.latency_ms) + " ms" : "";
      }).catch(function (e) {
        out.classList.remove("dim");
        out.textContent = e.message;
        W.toast(e.message, "error");
      }).then(undo);
    });

    W.modal.open({
      title: "Tes agen · " + (a.name || ""),
      body: el("div.stack", null, [
        el("div.field", null, [el("label", { text: "Pesan percobaan" }), input]),
        run,
        el("div.field", null, [el("span.label", { text: "Balasan" }), out, meta])
      ]),
      footer: [el("button.btn", { type: "button", "data-modal-dismiss": true, text: "Tutup" })]
    });
  }

  /* ---------------------------------------------------------------- boot */

  function load() {
    return W.api("GET", "/api/agents").then(function (rows) {
      S.agents = rows || [];
      render();
    }).catch(function (err) {
      grid.textContent = "";
      grid.appendChild(W.errorState(err.message, load));
      W.toast(err.message, "error");
    });
  }

  qs("[data-new-agent]").addEventListener("click", function () { editor(null); });
  qs("[data-reload]").addEventListener("click", function (e) { var u = W.busy(e.currentTarget, "Memuat"); load().then(u); });
  load();
})();

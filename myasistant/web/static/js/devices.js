/* MyAsistant — devices: cards, auto-reply switches, pairing modal (QR + phone code). */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "devices") return;
  var W = window.WA, el = W.el, qs = W.qs, qsa = W.qsa;

  var grid = qs("[data-device-grid]");
  var S = { devices: [], agents: [], settings: {}, pairing: null };

  var LABEL = { connected: "Terhubung", connecting: "Menghubungkan…", qr: "Menunggu pemindaian",
    disconnected: "Terputus", logged_out: "Keluar dari WhatsApp", app: "Kanal aplikasi pelanggan" };
  var TONE = { connected: "dot-success dot-live", connecting: "dot-warning", qr: "dot-warning",
    disconnected: "dot-idle", logged_out: "dot-danger", app: "dot-success" };

  /* ------------------------------------------------------------- render  */

  function switchRow(label, hint, checked, onChange) {
    var input = el("input", { type: "checkbox", checked: checked ? true : null });
    input.addEventListener("change", function () { onChange(input.checked, input); });
    return el("label.switch.switch-row", null, [
      input, el("span.switch-track"),
      el("span.grow", null, [el("span.switch-label", { text: label }), hint ? el("span.tiny.dim", { text: hint }) : null])
    ]);
  }

  function deviceCard(d) {
    var online = d.connected || d.status === "connected";
    var card = el("article.card.device-card" + (online ? ".is-online" : ""), { "data-device": d.id });

    card.appendChild(el("div.device-top", null, [
      el("span.device-ico", { html: W.icon("device", "ico-lg") }),
      el("div.grow", null, [
        el("div.row", null, [
          el("strong", { text: d.name || "Perangkat" }),
          el("span.dot", { "class": "dot " + (TONE[d.status] || "dot-idle") })
        ]),
        el("div.tiny.dim", { text: LABEL[d.status] || d.status || "—" }),
        el("div.tiny.mono.dim.truncate", { text: d.jid || "belum terhubung", title: d.jid || "" }),
        d.push_name ? el("div.tiny.dim", { text: "Nama tampilan: " + d.push_name }) : null
      ]),
      online ? el("span.badge.badge-success", { text: "Online" }) : el("span.badge", { text: "Offline" })
    ]));

    var body = el("div.device-body");

    var nameField = el("input.input", { type: "text", value: d.name || "", "aria-label": "Nama perangkat" });
    nameField.addEventListener("change", function () {
      patch(d, { name: nameField.value.trim() || d.name }, "Nama perangkat diperbarui.");
    });
    body.appendChild(el("div.field", null, [el("label", { text: "Nama perangkat" }), nameField]));

    body.appendChild(switchRow("Balasan otomatis", "Induk dari semua balasan bot", d.auto_reply, function (v) {
      patch(d, { auto_reply: v }, v ? "Balasan otomatis aktif." : "Balasan otomatis dimatikan.");
    }));
    body.appendChild(switchRow("Balas chat pribadi", null, d.reply_private, function (v) {
      patch(d, { reply_private: v }, "Pengaturan disimpan.");
    }));
    body.appendChild(switchRow("Balas chat grup", null, d.reply_groups, function (v) {
      patch(d, { reply_groups: v }, "Pengaturan disimpan.");
    }));

    var sel = el("select.select", { "aria-label": "Agen AI untuk perangkat ini", "data-search": "" });
    sel.appendChild(el("option", { value: "", text: "Gunakan agen default" }));
    S.agents.forEach(function (a) {
      sel.appendChild(el("option", { value: String(a.id), text: a.name + (a.is_default ? " (default)" : "") }));
    });
    sel.value = d.agent_id ? String(d.agent_id) : "";
    sel.addEventListener("change", function () {
      patch(d, { agent_id: sel.value ? Number(sel.value) : null }, "Agen diperbarui.");
    });
    body.appendChild(el("div.field", null, [el("label", { text: "Agen AI" }), sel]));

    body.appendChild(supervisorField(d));

    var actions = el("div.btn-group");
    if (!online) {
      actions.appendChild(btn("Hubungkan", "qr", "btn-primary", function (b) { startPairing(d, b); }));
    } else {
      actions.appendChild(btn("Putuskan", "power", "", function (b) { act(d, "disconnect", b, "Perangkat diputuskan."); }));
    }
    actions.appendChild(btn("Sinkronkan", "refresh", "", function (b) { sync(d, b); }));
    actions.appendChild(btn("Keluar", "logout", "", function (b) {
      W.confirmDialog("Keluar dari WhatsApp?", "Sesi perangkat ini akan dihapus dan Anda perlu memindai QR lagi.")
        .then(function (ok) { if (ok) act(d, "logout", b, "Perangkat keluar dari WhatsApp."); });
    }));
    actions.appendChild(btn("Set ulang", "refresh", "", function (b) {
      W.confirmDialog("Set ulang perangkat " + (d.name || "") + "?",
        "Pairing WhatsApp dilepas dan perangkat perlu dipindai ulang. Riwayat chat, pesan terjadwal, dan laporan grup tetap tersimpan.")
        .then(function (ok) { if (ok) act(d, "reset", b, "Perangkat disetel ulang. Pindai QR untuk memasangkan lagi."); });
    }));
    if (W.role === "admin") actions.appendChild(btn("Hapus", "trash", "btn-danger-ghost", function () { deleteDialog(d); }));
    body.appendChild(actions);

    card.appendChild(body);
    return card;
  }

  /* Per-device supervisor numbers. Empty means the device falls back to the
     global list in Pengaturan > Bot > Supervisor, so the hint always names
     who would be paged either way -- a blank box that silently means
     "somebody else's numbers" is how an owner mis-routes an escalation. */
  function supervisorField(d) {
    var globals = String(S.settings["supervisor.numbers"] || "").split(",")
      .map(function (n) { return n.trim(); }).filter(Boolean);
    var input = el("input.input", {
      type: "text", value: d.supervisor_numbers || "",
      placeholder: globals.length ? globals.join(", ") : "08123456789, 08987654321",
      "aria-label": "Nomor supervisor untuk perangkat ini"
    });
    var hint = el("p.field-hint");
    function paint() {
      var own = String(input.value || "").split(",").map(function (n) { return n.trim(); }).filter(Boolean);
      if (own.length) {
        hint.textContent = "Eskalasi dan laporan dari perangkat ini hanya dikirim ke " +
          own.length + " nomor di atas. Daftar umum tidak dipakai untuk perangkat ini.";
        return;
      }
      hint.textContent = globals.length
        ? "Kosong: memakai daftar umum (" + globals.join(", ") + ")."
        : "Kosong: memakai daftar umum, yang saat ini belum diisi. Belum ada yang akan dikabari.";
    }
    paint();
    input.addEventListener("change", function () {
      patch(d, { supervisor_numbers: input.value.trim() },
        input.value.trim() ? "Nomor supervisor perangkat disimpan." : "Perangkat ini kembali memakai daftar umum.");
      paint();
    });
    var rows = [el("label", { text: "Nomor supervisor perangkat ini" }), input, hint];
    // Only an admin may send it, which is what the endpoint enforces too.
    if (W.role === "admin") {
      rows.push(btn("Tes kirim", "send", "btn-sm", function (b) { supervisorTest(d, b); }));
    }
    return el("div.field", null, rows);
  }

  /* Proves the numbers this device would actually page, which for a device
     with its own list is the only way to check them before an escalation
     depends on it. Writes no escalation row and takes no chat over. */
  function supervisorTest(d, b) {
    var undo = W.busy(b, "Mengirim");
    W.api("POST", "/api/settings/supervisor-test?device_id=" + encodeURIComponent(d.id))
      .then(function (res) {
        if (res && res.ok) {
          W.toast("Terkirim ke " + ((res.numbers || []).join(", ") || "0 nomor") + ".", "success");
        } else {
          W.toast((res && res.error) || "Tes gagal.", "error");
        }
      })
      .catch(function (e) { W.toast(e.message, "error"); })
      .then(undo);
  }

  function btn(label, ico, cls, fn) {
    var b = el("button.btn.btn-sm" + (cls ? "." + cls.split(" ").join(".") : ""), {
      type: "button", html: W.icon(ico) + "<span>" + W.escapeHtml(label) + "</span>"
    });
    b.addEventListener("click", function () { fn(b); });
    return b;
  }

  function render() {
    grid.textContent = "";
    if (!S.devices.length) {
      grid.appendChild(W.emptyState("Belum ada perangkat",
        "Tambahkan perangkat lalu pindai kode QR dari WhatsApp di ponsel Anda.",
        btn("Tambah perangkat", "plus", "btn-primary", addDevice)));
      return;
    }
    S.devices.forEach(function (d) { grid.appendChild(deviceCard(d)); });
  }

  /* -------------------------------------------------------------- data   */

  function load() {
    return Promise.all([
      W.api("GET", "/api/devices"),
      W.api("GET", "/api/agents").catch(function () { return []; }),
      W.api("GET", "/api/settings").catch(function () { return {}; })
    ]).then(function (res) {
      S.devices = res[0] || [];
      S.agents = res[1] || [];
      // The settings payload wraps the map; either shape is accepted so the
      // card still renders if that endpoint is reshaped.
      var st = res[2] || {};
      S.settings = st.settings || st || {};
      render();
    }).catch(function (err) {
      grid.textContent = "";
      grid.appendChild(W.errorState(err.message, load));
      W.toast(err.message, "error");
    });
  }

  function patch(d, body, okMsg) {
    W.api("PATCH", "/api/devices/" + encodeURIComponent(d.id), body).then(function (res) {
      Object.assign(d, res || body);
      if (okMsg) W.toast(okMsg, "success");
    }).catch(function (e) { W.toast(e.message, "error"); load(); });
  }

  /* Deleting a device never deletes its scheduled messages or group reports:
     the dialog asks where they should go. Chat history is kept unless asked. */
  function deleteDialog(d) {
    var others = S.devices.filter(function (x) { return x.id !== d.id; });
    var sel = el("select.select");
    others.forEach(function (x) { sel.appendChild(el("option", { value: x.id, text: x.name || x.id })); });
    var purge = el("input", { type: "checkbox" });
    var body = el("div.stack", null, [
      el("p", { text: "Perangkat " + (d.name || "") + " akan dihapus permanen beserta pairing WhatsApp-nya." }),
      others.length
        ? el("div.field", null, [el("label", { text: "Pindahkan pesan terjadwal dan laporan grup ke" }), sel,
            el("p.field-hint", { text: "Semua jadwal dan laporan grup milik perangkat ini akan dikirim lewat perangkat tujuan. Tidak ada yang dihapus." })])
        : el("p.field-hint", { text: "Tidak ada perangkat lain. Pesan terjadwal dan laporan grup tetap disimpan tanpa perangkat pengirim; pilih perangkat baru di halaman Pesan Terjadwal setelah menambah perangkat." }),
      el("div.field", null, [el("label.switch", null, [purge, el("span.switch-track"), el("span.switch-label", { text: "Hapus juga riwayat chat dan pesan perangkat ini" })]),
        el("p.field-hint", { text: "Default: riwayat chat tetap tersimpan dan tetap bisa dibaca di Inbox." })])
    ]);
    var ok = el("button.btn.btn-danger", { type: "button", text: "Hapus perangkat" });
    ok.addEventListener("click", function () {
      var undo = W.busy(ok, "Menghapus");
      var q = new URLSearchParams();
      if (others.length) q.set("move_to", sel.value);
      if (purge.checked) q.set("purge_chats", "1");
      W.api("DELETE", "/api/devices/" + encodeURIComponent(d.id) + "?" + q.toString())
        .then(function (res) {
          W.modal.close();
          var n = (res && res.schedules) || 0, j = (res && res.report_jobs) || 0;
          W.toast("Perangkat dihapus. " + W.fmtNum(n) + " jadwal dan " + W.fmtNum(j) + " laporan grup " + (res && res.moved_to ? "dipindahkan." : "tetap tersimpan."), "success");
          return load();
        })
        .catch(function (e) { W.toast(e.message, "error"); })
        .then(undo);
    });
    W.modal.open({ title: "Hapus perangkat", body: body,
      footer: [el("button.btn", { type: "button", text: "Batal", "data-modal-dismiss": true }), ok] });
  }

  function act(d, path, b, okMsg) {
    var undo = W.busy(b);
    W.api("POST", "/api/devices/" + encodeURIComponent(d.id) + "/" + path)
      .then(function () { W.toast(okMsg, "success"); return load(); })
      .catch(function (e) { W.toast(e.message, "error"); })
      .then(undo);
  }

  function sync(d, b) {
    var undo = W.busy(b, "Sinkron");
    W.api("POST", "/api/devices/" + encodeURIComponent(d.id) + "/sync").then(function (res) {
      W.toast("Sinkronisasi selesai: " + W.fmtNum(res && res.groups) + " grup, " + W.fmtNum(res && res.contacts) + " kontak.", "success");
    }).catch(function (e) { W.toast(e.message, "error"); }).then(undo);
  }

  function addDevice() {
    var input = el("input.input", { type: "text", placeholder: "Contoh: Sales 1", autofocus: true, maxlength: "60" });
    var save = el("button.btn.btn-primary", { type: "button", text: "Tambah" });
    save.addEventListener("click", function () {
      var name = input.value.trim();
      if (!name) { input.setAttribute("aria-invalid", "true"); input.focus(); return; }
      var undo = W.busy(save, "Menyimpan");
      W.api("POST", "/api/devices", { name: name }).then(function (d) {
        W.modal.close();
        W.toast("Perangkat ditambahkan.", "success");
        return load().then(function () { if (d && d.id) startPairing(d, null); });
      }).catch(function (e) { W.toast(e.message, "error"); }).then(undo);
    });
    input.addEventListener("keydown", function (e) { if (e.key === "Enter") save.click(); });
    W.modal.open({
      title: "Tambah perangkat", size: "narrow",
      body: el("div.field", null, [
        el("label", { "for": "newDeviceName", text: "Nama perangkat" }), input,
        el("p.field-hint", { text: "Nama ini hanya tampil di dashboard, bukan di WhatsApp." })
      ]),
      footer: [el("button.btn", { type: "button", "data-modal-dismiss": true, text: "Batal" }), save]
    });
    input.id = "newDeviceName";
  }

  /* ------------------------------------------------------------ pairing  */

  function startPairing(d, b) {
    var undo = b ? W.busy(b) : function () { };
    W.api("POST", "/api/devices/" + encodeURIComponent(d.id) + "/connect")
      .then(function () { openPairModal(d); })
      .catch(function (e) { W.toast(e.message, "error"); })
      .then(undo);
  }

  function openPairModal(d) {
    var frame = el("div.qr-frame", null, [el("div.skeleton.sk-qr")]);
    var count = el("p.countdown", { text: "Menunggu kode QR…" });
    var hint = el("ol.pair-steps", null, [
      el("li", { text: "Buka WhatsApp di ponsel Anda." }),
      el("li", { text: "Ketuk Menu → Perangkat tertaut → Tautkan perangkat." }),
      el("li", { text: "Arahkan kamera ke kode QR di layar ini." })
    ]);

    var phone = el("input.input", { type: "tel", placeholder: "6281234567890", inputmode: "numeric", "aria-label": "Nomor WhatsApp" });
    var codeBox = el("div.pair-code", { text: "— — — —", hidden: true });
    var pairBtn = el("button.btn", { type: "button", html: W.icon("device") + "<span>Minta kode</span>" });
    pairBtn.addEventListener("click", function () {
      var num = phone.value.replace(/[^0-9]/g, "");
      if (num.length < 8) { phone.setAttribute("aria-invalid", "true"); phone.focus(); W.toast("Masukkan nomor WhatsApp yang valid.", "warn"); return; }
      var undo = W.busy(pairBtn, "Meminta");
      W.api("POST", "/api/devices/" + encodeURIComponent(d.id) + "/pair", { phone: num }).then(function (res) {
        codeBox.textContent = (res && res.code) || "—";
        codeBox.hidden = false;
        W.toast("Masukkan kode ini di WhatsApp ponsel Anda.", "info");
      }).catch(function (e) { W.toast(e.message, "error"); }).then(undo);
    });

    var body = el("div.stack", null, [
      el("div.pair-grid", null, [
        el("div.stack-sm", null, [frame, count]),
        el("div.stack-sm", null, [
          el("strong.small", { text: "Pindai kode QR" }), hint,
          el("hr"),
          el("strong.small", { text: "Atau tautkan dengan nomor telepon" }),
          el("div.row", null, [phone, pairBtn]),
          codeBox,
          el("p.tiny.dim", { text: "Gunakan format internasional tanpa tanda plus, misalnya 6281234567890." })
        ])
      ])
    ]);

    var handle = W.modal.open({
      title: "Hubungkan " + (d.name || "perangkat"), size: "wide", body: body,
      footer: [el("button.btn", { type: "button", "data-modal-dismiss": true, text: "Tutup" })],
      onClose: stopPairing
    });

    S.pairing = { deviceID: d.id, frame: frame, count: count, left: 0, timer: null, poll: null };
    paintQR(null);
    pollQR();
    S.pairing.poll = setInterval(pollQR, 4000);
    S.pairing.timer = setInterval(function () {
      if (!S.pairing) return;
      S.pairing.left = Math.max(0, S.pairing.left - 1);
      if (S.pairing.left > 0) S.pairing.count.textContent = "Kode diperbarui dalam " + S.pairing.left + " detik";
    }, 1000);
    return handle;
  }

  function stopPairing() {
    if (!S.pairing) return;
    clearInterval(S.pairing.poll);
    clearInterval(S.pairing.timer);
    S.pairing = null;
  }

  function paintQR(image) {
    if (!S.pairing) return;
    S.pairing.frame.textContent = "";
    if (image) {
      S.pairing.frame.appendChild(el("img", { src: image, alt: "Kode QR untuk menautkan perangkat", width: "260", height: "260" }));
      S.pairing.left = 20;
      S.pairing.count.textContent = "Kode diperbarui dalam 20 detik";
    } else {
      S.pairing.frame.appendChild(el("div.skeleton.sk-qr"));
      S.pairing.count.textContent = "Menunggu kode QR…";
    }
  }

  function pollQR() {
    if (!S.pairing) return;
    W.api("GET", "/api/devices/" + encodeURIComponent(S.pairing.deviceID) + "/qr").then(function (res) {
      if (!S.pairing) return;
      if (res && res.image) paintQR(res.image);
      else if (res && res.status === "connected") finishPairing();
    }).catch(function (err) {
      if (!S.pairing) return;
      if (err.status === 404) { S.pairing.count.textContent = "Kode QR belum tersedia…"; return; }
      S.pairing.count.textContent = err.message;
    });
  }

  function finishPairing() {
    W.toast("Perangkat berhasil terhubung.", "success");
    stopPairing();
    W.modal.close();
    load();
  }

  /* ----------------------------------------------------------- realtime  */

  W.onEvent("qr", function (p) {
    if (!p || !S.pairing || String(p.device_id) !== String(S.pairing.deviceID)) return;
    if (p.image) paintQR(p.image);
  });

  W.onEvent("device", function (d) {
    if (!d || !d.id) return;
    var i = S.devices.findIndex(function (x) { return x.id === d.id; });
    if (i >= 0) S.devices[i] = Object.assign({}, S.devices[i], d); else S.devices.push(d);
    render();
    if (S.pairing && String(d.id) === String(S.pairing.deviceID) && (d.status === "connected" || d.connected)) finishPairing();
  });

  qsa("[data-reload]").forEach(function (b) { b.addEventListener("click", function () { var u = W.busy(b, "Memuat"); load().then(u); }); });
  qsa("[data-add-device]").forEach(function (b) { b.addEventListener("click", addDevice); });

  load();
})();

/* MyAsistant — settings: AI provider, bot behaviour, gateway keys, appearance. */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "settings") return;
  var W = window.WA, el = W.el, qs = W.qs, qsa = W.qsa;

  var S = { settings: {}, ai: {}, billing: {}, app: {}, cacti: {}, keys: [], devices: [],
    escalations: null, escalationsErr: null, escFilter: "terbuka" };

  function val(key, def) {
    var v = S.settings[key];
    return v === undefined || v === null || v === "" ? def : v;
  }
  function isTrue(v, def) {
    if (v === undefined || v === null || v === "") return def;
    return v === true || v === "true" || v === "1" || v === 1;
  }

  /* -------------------------------------------------------------- tabs   */

  qsa("[data-tab]").forEach(function (t) {
    t.addEventListener("click", function () {
      qsa("[data-tab]").forEach(function (x) { x.setAttribute("aria-selected", x === t ? "true" : "false"); });
      qsa("[data-panel]").forEach(function (p) { p.hidden = p.dataset.panel !== t.dataset.tab; });
      try { history.replaceState(null, "", "#" + t.dataset.tab); } catch (e) { /* noop */ }
    });
  });
  (function initTab() {
    var want = (location.hash || "").replace("#", "");
    var t = want && qs('[data-tab="' + want + '"]');
    if (t) t.click();
  })();

  /* ---------------------------------------------------- info resource    */

  function fmtBytes(n) {
    n = Number(n) || 0;
    var u = ["B", "KB", "MB", "GB", "TB"], i = 0;
    while (n >= 1024 && i < u.length - 1) { n /= 1024; i++; }
    return (i === 0 ? n : n.toFixed(1)) + " " + u[i];
  }
  function fmtUptime(s) {
    s = Math.floor(Number(s) || 0);
    var d = Math.floor(s / 86400); s -= d * 86400;
    var h = Math.floor(s / 3600); s -= h * 3600;
    var m = Math.floor(s / 60);
    var out = [];
    if (d) out.push(d + " hari");
    if (h) out.push(h + " jam");
    if (!d) out.push(m + " mnt");
    return out.join(" ") || "0 mnt";
  }
  function setRes(key, value, sub) {
    var v = qs('[data-res="' + key + '"]'); if (v) v.textContent = value;
    if (sub != null) { var se = qs('[data-res-sub="' + key + '"]'); if (se) se.textContent = sub; }
  }
  var resLoaded = false;
  function fillResource() {
    var note = qs("[data-res-note]");
    W.api("GET", "/api/resource").then(function (d) {
      d = d || {};
      if (note) { note.hidden = !!d.available; note.textContent = d.available ? "" : (d.note || "Info resource tidak tersedia."); }
      if (d.available) {
        setRes("cpu", (d.cpu_percent != null ? d.cpu_percent : "—") + "%");
        setRes("mem", (d.mem_percent != null ? d.mem_percent : "—") + "%", fmtBytes(d.mem_used) + " / " + fmtBytes(d.mem_total));
        setRes("disk", (d.disk_percent != null ? d.disk_percent : "—") + "%", fmtBytes(d.disk_used) + " / " + fmtBytes(d.disk_total));
        setRes("uptime", fmtUptime(d.uptime_seconds));
        setRes("load", [d.load_1, d.load_5, d.load_15].join(" / "));
      } else {
        ["cpu", "mem", "disk", "uptime", "load"].forEach(function (k) { setRes(k, "—"); });
      }
      // Process-level values work on every platform.
      setRes("goroutines", W.fmtNum ? W.fmtNum(d.goroutines) : (d.goroutines || "—"), "heap Go " + fmtBytes(d.go_heap_bytes));
      setRes("host", d.hostname || "—", (d.num_cpu || "?") + " CPU");
      var stamp = qs("[data-res-stamp]");
      if (stamp) { try { stamp.textContent = "diperbarui " + new Date().toLocaleTimeString(); } catch (e) { stamp.textContent = "diperbarui"; } }
    }).catch(function (e) {
      if (note) { note.hidden = false; note.textContent = (e && e.message) || "Gagal memuat info resource."; }
    });
  }
  (function wireResource() {
    var tab = qs('[data-tab="resource"]');
    if (tab) tab.addEventListener("click", function () { if (!resLoaded) { resLoaded = true; fillResource(); } });
    var refresh = qs("[data-res-refresh]");
    if (refresh) refresh.addEventListener("click", function () { resLoaded = true; fillResource(); });
    // Opened directly via #resource on load: the panel is already visible.
    if (tab && tab.getAttribute("aria-selected") === "true") { resLoaded = true; fillResource(); }
  })();

  /* -------------------------------------------------------------- fill   */

  function fill() {
    var f = qs('[data-form="ai"]');
    f.elements["ai.base_url"].value = val("ai.base_url", (S.ai && S.ai.base_url) || "https://api.9router.com/v1");
    f.elements["ai.model"].value = val("ai.model", (S.ai && S.ai.model) || "");
    f.elements["ai.max_tokens"].value = val("ai.max_tokens", "800");
    f.elements["ai.history_limit"].value = val("ai.history_limit", "10");
    f.elements["ai.temperature"].value = val("ai.temperature", "0.7");
    f.elements["ai.system_prompt"].value = val("ai.system_prompt", "");
    f.elements["ai.enabled"].checked = isTrue(S.settings["ai.enabled"], true);
    f.elements["ai.vision"].checked = isTrue(S.settings["ai.vision"], true);
    f.elements["ai.memory"].checked = isTrue(S.settings["ai.memory"], true);
    f.elements["ai.memory_every"].value = val("ai.memory_every", "20");
    qs("[data-temp-out]").textContent = f.elements["ai.temperature"].value;

    var keySet = S.ai.api_key_set === true || isTrue(S.settings["ai.api_key_set"], false);
    var keyInput = f.elements["ai.api_key"];
    keyInput.value = "";
    keyInput.placeholder = keySet ? "api_key_set — kosongkan jika tidak diubah" : "sk-…";
    qs("[data-key-hint]").textContent = keySet
      ? "Kunci sudah tersimpan. Isi hanya jika ingin menggantinya."
      : "Belum ada kunci tersimpan. AI tidak akan berjalan tanpa kunci.";

    var ready = S.ai.ready === true;
    var badge = qs("[data-ai-state]");
    badge.textContent = ready ? "AI siap" : "AI belum dikonfigurasi";
    badge.className = "badge " + (ready ? "badge-success" : "badge-warning");

    var b = qs('[data-form="bot"]');
    b.elements["bot.scope"].value = val("bot.scope", "");
    b.elements["bot.takeover_minutes"].value = val("bot.takeover_minutes", "30");
    b.elements["bot.reply_delay_ms"].value = val("bot.reply_delay_ms", "800");
    b.elements["bot.debounce_ms"].value = val("bot.debounce_ms", "5000");
    b.elements["bot.history_window_minutes"].value = val("bot.history_window_minutes", "2");
    b.elements["bot.group_trigger"].value = val("bot.group_trigger", "");
    b.elements["bot.ignore_from_me"].checked = isTrue(S.settings["bot.ignore_from_me"], true);

    fillBilling();
    fillSupervisor();
    fillOwner();
    fillModem();
    fillCacti();
    fillGoogle();

    var u = qs('[data-form="ui"]');
    u.elements["app.brand"].value = val("app.brand", document.title.split("·").pop().trim());
    u.elements["app.base_url"].value = val("app.base_url", (S.app && S.app.base_url) || "");
    var stored = null;
    try { stored = localStorage.getItem("theme"); } catch (e) { /* noop */ }
    var pick = stored === "dark" || stored === "light" ? stored : "auto";
    qsa('input[name="theme"]', u).forEach(function (r) { r.checked = r.value === pick; });
  }

  // The allow list MyAsistant enforces locally, in the order a customer meets
  // them. A name billing does not offer yet is shown as missing rather than
  // hidden, because that is exactly what an operator needs to see.
  var BILLING_TOOLS = [
    ["get_customer", "Identitas, paket, dan status layanan pelanggan yang sedang chat."],
    ["tagihan_saya", "Tunggakan dan rincian tagihan yang belum lunas."],
    ["link_pembayaran", "Link pembayaran online untuk tagihan pelanggan sendiri."],
    ["riwayat_pembayaran", "Tagihan yang sudah lunas beserta tanggal bayarnya."],
    ["tiket_saya", "Status tiket gangguan milik pelanggan."],
    ["status_koneksi_saya", "Sesi PPPoE di RADIUS dan kondisi ONU milik pelanggan."],
    ["list_packages", "Daftar paket layanan beserta harganya."],
    ["kontrak_saya", "Kontrak digital pelanggan: status, link tanda tangan atau PDF (bila fitur Kontrak aktif)."],
    ["link_pendaftaran", "Calon pelanggan: link formulir pendaftaran + paket (bila fitur Pendaftaran Online aktif)."],
    ["status_pendaftaran", "Calon pelanggan: tahap pendaftaran atas nomor pengirim + link lacak."],
    ["verifikasi_pelanggan", "Milik MyAsistant: membuktikan nomor tak terdaftar milik pelanggan."]
  ];

  // Built in MyAsistant, so it is available whenever billing answers at all.
  var LOCAL_TOOLS = { verifikasi_pelanggan: true };

  function fillBilling() {
    var f = qs('[data-form="billing"]');
    var b = S.billing || {};
    f.elements["billing.base_url"].value = val("billing.base_url", b.base_url || "");
    f.elements["billing.timeout"].value = val("billing.timeout", "30");
    f.elements["billing.enabled"].checked = isTrue(S.settings["billing.enabled"], false);
    var keySet = isTrue(S.settings["billing.service_key_set"], false);
    var keyInput = f.elements["billing.service_key"];
    keyInput.value = "";
    keyInput.placeholder = keySet ? "tersimpan — kosongkan jika tidak diubah" : "kunci layanan";
    qs("[data-billing-key-hint]").textContent = keySet
      ? "Kunci sudah tersimpan. Isi hanya jika ingin menggantinya."
      : "Belum ada kunci tersimpan. Billing tidak akan berjalan tanpa kunci.";
    var badge = qs("[data-billing-state]");
    var n = Number(b.tools) || 0;
    badge.textContent = b.ready ? "Billing siap" + (n ? " · " + W.fmtNum(n) + " alat" : "") : "Billing belum dikonfigurasi";
    badge.className = "badge " + (b.ready ? "badge-success" : "badge-warning");
  }

  function renderBillingTools() {
    var host = qs("[data-billing-tools]");
    var offered = ((S.billing || {}).tool_names) || [];
    var tested = offered.length > 0;
    host.textContent = "";
    BILLING_TOOLS.forEach(function (t) {
      var row = [el("code.inline", { text: t[0] }), el("span.dim", { text: t[1] })];
      if (tested) {
        var have = LOCAL_TOOLS[t[0]] || offered.indexOf(t[0]) >= 0;
        row.push(el("span.badge." + (have ? "badge-success" : "badge-warning"), {
          text: have ? "tersedia" : "belum ada di billing"
        }));
      }
      host.appendChild(el("div.list-row.tool-row", null, row));
    });
  }

  /* -------------------------------------------------------- supervisor */

  /* -------------------------------------------------------- bot modem */
  var MODEM_KEYS = ["modem.wifi_self_service", "modem.wifi_cooldown_minutes"];
  function fillModem() {
    var f = qs('[data-form="modem"]');
    if (!f) return;
    f.elements["modem.wifi_self_service"].checked = isTrue(S.settings["modem.wifi_self_service"], false);
    f.elements["modem.wifi_cooldown_minutes"].value = val("modem.wifi_cooldown_minutes", "60");
  }
  var modemForm = qs('[data-form="modem"]');
  if (modemForm) modemForm.addEventListener("submit", function (e) {
    e.preventDefault();
    save(e.currentTarget, collect(e.currentTarget, MODEM_KEYS), "Pengaturan bot modem disimpan.");
  });

  var SUPERVISOR_KEYS = ["supervisor.enabled", "supervisor.numbers",
    "supervisor.window_minutes", "supervisor.max_per_hour", "supervisor.allow_ai_request",
    "supervisor.fleet_tools", "supervisor.buat_tiket", "supervisor.kirim_pesan",
    "supervisor.digest_enabled", "supervisor.digest_times",
    "supervisor.digest_window_hours"];

  // Counts the numbers the way the server will after normalisation, so the
  // badge cannot claim a supervisor is on duty when the field holds commas.
  function supervisorCount() {
    return String(val("supervisor.numbers", "")).split(",").filter(function (n) {
      return n.trim() !== "";
    }).length;
  }

  function fillSupervisor() {
    var f = qs('[data-form="supervisor"]');
    if (!f) return;
    f.elements["supervisor.numbers"].value = val("supervisor.numbers", "");
    f.elements["supervisor.window_minutes"].value = val("supervisor.window_minutes", "60");
    f.elements["supervisor.max_per_hour"].value = val("supervisor.max_per_hour", "10");
    f.elements["supervisor.enabled"].checked = isTrue(S.settings["supervisor.enabled"], false);
    f.elements["supervisor.allow_ai_request"].checked = isTrue(S.settings["supervisor.allow_ai_request"], true);
    f.elements["supervisor.fleet_tools"].checked = isTrue(S.settings["supervisor.fleet_tools"], false);
    f.elements["supervisor.buat_tiket"].checked = isTrue(S.settings["supervisor.buat_tiket"], false);
    f.elements["supervisor.kirim_pesan"].checked = isTrue(S.settings["supervisor.kirim_pesan"], false);
    f.elements["supervisor.digest_enabled"].checked = isTrue(S.settings["supervisor.digest_enabled"], false);
    f.elements["supervisor.digest_times"].value = val("supervisor.digest_times", "17:00");
    f.elements["supervisor.digest_window_hours"].value = val("supervisor.digest_window_hours", "24");
    fillDigestState();

    var on = isTrue(S.settings["supervisor.enabled"], false);
    var n = supervisorCount();
    var badge = qs("[data-supervisor-state]");
    var ok = on && n > 0;
    badge.textContent = !on ? "Eskalasi nonaktif"
      : n === 0 ? "Belum ada nomor supervisor"
      : "Siap \u00b7 " + W.fmtNum(n) + " nomor";
    badge.className = "badge " + (ok ? "badge-success" : "badge-warning");
  }

  qs('[data-form="supervisor"]').addEventListener("submit", function (e) {
    e.preventDefault();
    var f = e.currentTarget;
    save(f, collect(f, SUPERVISOR_KEYS), "Pengaturan supervisor disimpan.");
  });

  // The digest badge answers the one question the card otherwise cannot:
  // is the periodic report armed, and when did the last one go out.
  function fillDigestState() {
    var badge = qs("[data-digest-state]");
    if (!badge) return;
    var on = isTrue(S.settings["supervisor.digest_enabled"], false);
    var times = String(val("supervisor.digest_times", "")).split(",").map(function (t) { return t.trim(); })
      .filter(function (t) { return t !== ""; });
    var n = supervisorCount();
    var last = String(val("supervisor.digest_last_run", "")).trim();
    var text, ok = false;
    if (!on) text = "Laporan berkala nonaktif";
    else if (n === 0) text = "Belum ada nomor supervisor";
    else if (!times.length) text = "Belum ada jam kirim";
    else {
      ok = true;
      text = "Aktif \u00b7 " + times.join(", ");
      if (last) {
        var d = new Date(last);
        if (!isNaN(d.getTime())) text += " \u00b7 terakhir " + W.fmtDateTime(d);
      }
    }
    badge.textContent = text;
    badge.className = "badge " + (ok ? "badge-success" : "badge-outline");
  }

  qs("[data-send-digest]").addEventListener("click", function (e) {
    var btn = e.currentTarget;
    var out = qs("[data-digest-output]");
    var undo = W.busy(btn, "Mengirim");
    out.classList.add("dim");
    out.textContent = "Menyusun dan mengirim laporan\u2026";
    W.api("POST", "/api/settings/supervisor-digest", {}).then(function (res) {
      out.classList.remove("dim");
      out.textContent = "";
      var sent = (res && Number(res.sent)) || 0;
      out.appendChild(el("div", { text: "Terkirim ke " + W.fmtNum(sent) + " nomor \u00b7 " +
        W.fmtNum((res && res.chats) || 0) + " pelanggan, " + W.fmtNum((res && res.incoming) || 0) + " pesan masuk" +
        (res && res.latency_ms ? " \u00b7 " + W.fmtNum(res.latency_ms) + " ms" : "") + "." }));
      ((res && res.numbers) || []).forEach(function (num) {
        out.appendChild(el("div.tiny.dim", { text: String(num) }));
      });
      if (res && res.text) out.appendChild(el("pre.tiny", { text: String(res.text) }));
      W.toast("Laporan terkirim.", "success");
    }).catch(function (err) {
      out.classList.remove("dim");
      out.textContent = err.message;
      W.toast(err.message, "error");
    }).then(undo);
  });

  /* ------------------------------------------------------------- owner */

  var OWNER_KEYS = ["owner.enabled", "owner.numbers", "owner.digest_enabled", "owner.digest_times"];

  function ownerCount() {
    return String(val("owner.numbers", "")).split(",").filter(function (n) {
      return n.trim() !== "";
    }).length;
  }

  function fillOwner() {
    var f = qs('[data-form="owner"]');
    if (!f) return;
    f.elements["owner.enabled"].checked = isTrue(S.settings["owner.enabled"], false);
    f.elements["owner.numbers"].value = val("owner.numbers", "");
    // Bawaan hidup: ringkasan harian ikut menyala begitu mode owner dinyalakan.
    f.elements["owner.digest_enabled"].checked = isTrue(S.settings["owner.digest_enabled"], true);
    f.elements["owner.digest_times"].value = val("owner.digest_times", "07:00");

    var badge = qs("[data-owner-state]");
    if (!badge) return;
    var on = isTrue(S.settings["owner.enabled"], false);
    var digest = isTrue(S.settings["owner.digest_enabled"], true);
    var n = ownerCount();
    var last = String(val("owner.digest_last_run", "")).trim();
    var text, ok = false;
    if (!on) text = "Mode owner nonaktif";
    else if (n === 0) text = "Belum ada nomor owner";
    else {
      ok = true;
      text = W.fmtNum(n) + " nomor · " + (digest ? "ringkasan " + val("owner.digest_times", "07:00") : "ringkasan harian mati");
      if (digest && last) {
        var d = new Date(last);
        if (!isNaN(d.getTime())) text += " · terakhir " + W.fmtDateTime(d);
      }
    }
    badge.textContent = text;
    badge.className = "badge " + (ok ? "badge-success" : "badge-outline");
  }

  var ownerForm = qs('[data-form="owner"]');
  if (ownerForm) ownerForm.addEventListener("submit", function (e) {
    e.preventDefault();
    var f = e.currentTarget;
    save(f, collect(f, OWNER_KEYS), "Pengaturan owner disimpan.");
  });

  var ownerDigestBtn = qs("[data-send-owner-digest]");
  if (ownerDigestBtn) ownerDigestBtn.addEventListener("click", function (e) {
    var btn = e.currentTarget;
    var out = qs("[data-owner-output]");
    var undo = W.busy(btn, "Mengirim");
    out.classList.add("dim");
    out.textContent = "Mengambil data dari billing dan mengirim ringkasan…";
    W.api("POST", "/api/settings/owner-digest", {}).then(function (res) {
      out.classList.remove("dim");
      out.textContent = "";
      var sent = (res && Number(res.sent)) || 0;
      out.appendChild(el("div", { text: "Terkirim ke " + W.fmtNum(sent) + " nomor" +
        (res && res.latency_ms ? " · " + W.fmtNum(res.latency_ms) + " ms" : "") + "." }));
      ((res && res.numbers) || []).forEach(function (num) {
        out.appendChild(el("div.tiny.dim", { text: String(num) }));
      });
      if (res && res.text) out.appendChild(el("pre.tiny", { text: String(res.text) }));
      W.toast("Ringkasan owner terkirim.", "success");
    }).catch(function (err) {
      out.classList.remove("dim");
      out.textContent = err.message;
      W.toast(err.message, "error");
    }).then(undo);
  });

  // The likeliest misconfiguration is a number that simply never rings. Without
  // this button the feature fails in silence, so the test send is part of the
  // card rather than a diagnostic hidden somewhere else.
  qs("[data-test-supervisor]").addEventListener("click", function (e) {
    var btn = e.currentTarget;
    var out = qs("[data-supervisor-output]");
    var undo = W.busy(btn, "Mengirim");
    out.classList.add("dim");
    out.textContent = "Mengirim pesan percobaan\u2026";
    W.api("POST", "/api/settings/supervisor-test", {}).then(function (res) {
      out.classList.remove("dim");
      out.textContent = "";
      var sent = (res && Number(res.sent)) || 0;
      var failed = (res && res.failed) || [];
      var lines = [el("div", { text: "Terkirim ke " + W.fmtNum(sent) + " nomor" +
        (res && res.latency_ms ? " \u00b7 " + W.fmtNum(res.latency_ms) + " ms" : "") + "." })];
      ((res && res.numbers) || []).forEach(function (num) {
        lines.push(el("div.tiny.dim", { text: String(num) }));
      });
      failed.forEach(function (f) {
        lines.push(el("div.tiny", { text: String(f && f.number || "?") + ": " + String(f && f.error || "gagal") }));
      });
      lines.forEach(function (node) { out.appendChild(node); });
      if (failed.length) W.toast(W.fmtNum(failed.length) + " nomor gagal dihubungi.", "warn");
      else W.toast("Pesan percobaan terkirim.", "success");
      return loadEscalations();
    }).catch(function (err) {
      out.classList.remove("dim");
      out.textContent = err.message;
      W.toast(err.message, "error");
    }).then(undo);
  });

  /* ------------------------------------------------------- escalations  */

  function escalationReason(row) {
    var r = (row && (row.reason || row.note)) || "";
    return String(r).trim() || "Tanpa alasan";
  }

  // Everything here reaches the DOM as text: the chat name and the reason both
  // start life in a customer's message.
  function renderEscalations() {
    var host = qs("[data-escalations]");
    if (!host) return;
    host.textContent = "";

    if (S.escalations === null) {
      // The endpoint may not exist yet; an empty-looking card beats an error.
      host.appendChild(el("div.list-row", null, [
        el("span.dim", { text: S.escalationsErr || "Memuat riwayat eskalasi\u2026" })
      ]));
      return;
    }
    if (!S.escalations.length) {
      host.appendChild(el("div.list-row", null, [
        el("span.dim", { text: "Belum ada eskalasi. Daftar ini terisi saat bot memanggil supervisor." })
      ]));
      return;
    }
    S.escalations.forEach(function (row) {
      var when = row.created_at || row.at || row.time;
      var name = (row.chat_name || row.name || row.chat_jid || row.jid || "Tanpa nama");
      var okSend = row.delivered === true || row.delivered === "true";
      var open = !row.resolved_at;
      var cells = [
        el("code.inline", { text: when ? W.relTime(when) : "\u2014", title: when ? W.fmtDateTime(when) : "" }),
        el("span", { text: String(name) }),
        el("span.dim", { text: escalationReason(row) }),
        el("span.badge." + (okSend ? "badge-success" : "badge-warning"), {
          text: okSend ? "terkirim" : "gagal kirim",
          title: !okSend && row.error ? String(row.error) : null
        })
      ];
      // The status an operator acts on, and — once it is closed — who closed
      // it and what they said, because that is the part a recap quotes.
      if (open) {
        cells.push(el("span.badge.badge-warning", { text: "terbuka" }));
        cells.push(el("button.btn.btn-sm", {
          type: "button", text: "Tandai selesai",
          onclick: function () { resolveEscalation(row); }
        }));
      } else {
        cells.push(el("span.badge.badge-success", {
          text: "selesai",
          title: (row.resolved_by ? "oleh " + row.resolved_by : "") +
            (row.resolution ? " \u2014 " + row.resolution : "")
        }));
      }
      host.appendChild(el("div.list-row.tool-row", null, cells));
    });
  }

  function resolveEscalation(row) {
    W.confirmDialog("Tandai masalah ini selesai?",
      "Chat " + (row.chat_name || "pelanggan") + " dikembalikan ke bot, dan masalahnya hilang dari daftar terbuka.",
      { danger: false, confirmText: "Selesai" }).then(function (ok) {
        if (!ok) return;
        W.api("POST", "/api/escalations/" + row.id + "/resolve", { note: "" })
          .then(function () { W.toast("Masalah ditandai selesai.", "success"); return loadEscalations(); })
          .catch(function (e) { W.toast(e.message, "error"); });
      });
  }

  function loadEscalations() {
    var q = "/api/escalations?limit=10";
    if (S.escFilter) q += "&status=" + encodeURIComponent(S.escFilter);
    return W.api("GET", q).then(function (rows) {
      S.escalations = Array.isArray(rows) ? rows : (rows && rows.items) || [];
      S.escalationsErr = null;
    }).catch(function () {
      // Quiet on purpose: the engine that writes these rows may not be
      // deployed yet, and that is not an error the operator must act on.
      S.escalations = null;
      S.escalationsErr = "Riwayat eskalasi belum tersedia.";
    }).then(renderEscalations);
  }

  qsa("[data-esc-filter]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      S.escFilter = btn.dataset.escFilter || "";
      qsa("[data-esc-filter]").forEach(function (b) {
        b.setAttribute("aria-pressed", b === btn ? "true" : "false");
      });
      loadEscalations();
    });
  });

  qs('[data-form="billing"]').addEventListener("submit", function (e) {
    e.preventDefault();
    var f = e.currentTarget;
    var payload = collect(f, ["billing.base_url", "billing.timeout", "billing.enabled"]);
    var key = f.elements["billing.service_key"].value.trim();
    if (key) payload["billing.service_key"] = key;
    save(f, payload, "Pengaturan billing disimpan.");
  });

  qs("[data-test-billing]").addEventListener("click", function (e) {
    var btn = e.currentTarget;
    var out = qs("[data-billing-output]");
    var undo = W.busy(btn, "Menguji");
    out.classList.add("dim");
    out.textContent = "Menghubungi billing…";
    W.api("POST", "/api/settings/billing-test", {}).then(function (res) {
      var n = (res && res.tools) || 0;
      out.classList.remove("dim");
      out.textContent = "Terhubung · " + W.fmtNum((res && res.latency_ms) || 0) + " ms · " + W.fmtNum(n) + " alat terbaca.";
      S.billing.tools = n;
      S.billing.tool_names = (res && res.tool_names) || [];
      fillBilling();
      renderBillingTools();
      W.toast("Koneksi billing berhasil.", "success");
    }).catch(function (err) {
      out.classList.remove("dim");
      out.textContent = err.message;
      W.toast(err.message, "error");
    }).then(undo);
  });

  /* ------------------------------------------------------------- cacti  */

  /* Cacti serves graphs as plain images behind whatever login the instance
     uses. The three keys here are what the graph scheduler needs; the password
     is a secret and follows the same never-returned rule as the AI and billing
     keys, so the field always starts empty and an empty field means "keep". */

  var CACTI_KEYS = ["cacti.base_url", "cacti.auth", "cacti.username"];

  var CACTI_AUTH_HINT = {
    none: "Grafik diambil tanpa login. Pilih ini hanya jika Cacti memang terbuka.",
    basic: "Kredensial dikirim sebagai HTTP Basic pada setiap permintaan gambar.",
    session: "MyAsistant login ke Cacti lebih dulu, lalu memakai cookie sesinya."
  };

  function cactiAuth() {
    var f = qs('[data-form="cacti"]');
    return (f && f.elements["cacti.auth"].value) || "none";
  }

  /* Username and password only exist for basic and session. They are toggled
     with the hidden attribute so the [hidden] rule stays the one thing that
     decides visibility. */
  function syncCactiAuth() {
    var mode = cactiAuth();
    var needs = mode === "basic" || mode === "session";
    qsa("[data-cacti-cred]").forEach(function (node) { node.hidden = !needs; });
    qs("[data-cacti-auth-hint]").textContent = CACTI_AUTH_HINT[mode] || CACTI_AUTH_HINT.none;
  }

  function fillCacti() {
    var f = qs('[data-form="cacti"]');
    if (!f) return;
    var mode = String(val("cacti.auth", "none"));
    if (!CACTI_AUTH_HINT[mode]) mode = "none";
    f.elements["cacti.auth"].value = mode;
    f.elements["cacti.base_url"].value = val("cacti.base_url", "");
    f.elements["cacti.username"].value = val("cacti.username", "");

    var set = isTrue(S.settings["cacti.password_set"], false);
    var pw = f.elements["cacti.password"];
    pw.value = "";
    pw.placeholder = set ? "tersimpan — kosongkan jika tidak diubah" : "kata sandi";
    qs("[data-cacti-password-hint]").textContent = set
      ? "Kata sandi sudah tersimpan. Isi hanya jika ingin menggantinya."
      : "Kata sandi tidak pernah ditampilkan kembali setelah disimpan.";

    syncCactiAuth();
    syncCactiTestHint();

    /* The base address outranks the credentials in the badge: without it every
       schedule that names only a graph id has nothing to build an address
       from, and they all fail at once rather than one at a time. */
    var base = String(val("cacti.base_url", "")).trim();
    var user = String(val("cacti.username", "")).trim();
    var authOK = mode === "none" || (user !== "" && set);
    var badge = qs("[data-cacti-state]");
    badge.textContent = !base ? "Alamat server belum diisi"
      : mode === "none" ? "Tanpa autentikasi"
      : !user ? "Nama pengguna belum diisi"
      : !set ? "Kata sandi belum diisi"
      : (mode === "basic" ? "Basic siap" : "Sesi siap");
    badge.className = "badge " + (base && authOK ? "badge-success" : "badge-warning");
  }

  qs("#cactiAuth").addEventListener("change", syncCactiAuth);

  qs('[data-form="cacti"]').addEventListener("submit", function (e) {
    e.preventDefault();
    var f = e.currentTarget;
    var payload = collect(f, CACTI_KEYS);
    var pw = f.elements["cacti.password"].value;
    if (pw) payload["cacti.password"] = pw;
    save(f, payload, "Pengaturan Cacti disimpan.");
  });

  /* ------------------------------------------------------------- google */

  var GOOGLE_KEYS = ["google.calendar_id", "google.sheet_id", "google.sheet_tab",
    "google.calendar_enabled", "google.sheets_enabled"];

  function fillGoogle() {
    var f = qs('[data-form="google"]');
    if (!f) return;
    f.elements["google.calendar_id"].value = val("google.calendar_id", "");
    f.elements["google.sheet_id"].value = val("google.sheet_id", "");
    f.elements["google.sheet_tab"].value = val("google.sheet_tab", "Log");
    f.elements["google.calendar_enabled"].checked = isTrue(S.settings["google.calendar_enabled"], false);
    f.elements["google.sheets_enabled"].checked = isTrue(S.settings["google.sheets_enabled"], false);
    /* Kredensial tidak pernah dikirim balik server; yang ada hanya penanda
       "sudah terisi", jadi kotaknya selalu kosong dan placeholder-nya yang
       mengatakan statusnya. */
    var ada = S.settings["google.credentials_set"] === true;
    f.elements["google.credentials"].placeholder = ada
      ? "Kredensial tersimpan. Isi hanya kalau ingin menggantinya."
      : '{"type":"service_account", …}';
    syncGoogleBadge();
  }

  function syncGoogleBadge() {
    var badge = qs("[data-google-state]");
    if (!badge) return;
    var ada = S.settings["google.credentials_set"] === true;
    var kal = isTrue(S.settings["google.calendar_enabled"], false);
    var sh = isTrue(S.settings["google.sheets_enabled"], false);
    var aktif = [];
    if (kal) aktif.push("Kalender");
    if (sh) aktif.push("Sheets");
    badge.textContent = !ada ? "Belum disiapkan"
      : (aktif.length ? aktif.join(" + ") + " aktif" : "Kredensial siap, belum diaktifkan");
    badge.className = "badge " + (ada && aktif.length ? "badge-success" : "badge-warning");
  }

  qs('[data-form="google"]').addEventListener("submit", function (e) {
    e.preventDefault();
    var f = e.currentTarget;
    var payload = collect(f, GOOGLE_KEYS);
    /* Kotak kosong berarti "pertahankan yang tersimpan", bukan "hapus". */
    var creds = f.elements["google.credentials"].value.trim();
    if (creds) payload["google.credentials"] = creds;
    save(f, payload, "Pengaturan Google disimpan.");
  });

  qs("[data-google-test]").addEventListener("click", function (e) {
    var btn = e.currentTarget;
    var out = qs("[data-google-test-out]");
    var email = qs("[data-google-email]");
    out.textContent = "Menghubungi Google…";
    btn.disabled = true;
    W.api("POST", "/api/settings/google-test", {}).then(function (r) {
      var bagian = [];
      if (r.calendar) bagian.push("Kalender: " + r.calendar);
      if (r.calendar_error) bagian.push("Kalender gagal — " + r.calendar_error);
      if (r.sheet) bagian.push("Sheet: " + r.sheet + (r.sheet_tabs && r.sheet_tabs.length ? " (tab: " + r.sheet_tabs.join(", ") + ")" : ""));
      if (r.sheet_error) bagian.push("Sheet gagal — " + r.sheet_error);
      if (r.error) bagian.push(r.error);
      out.textContent = bagian.join(" · ") || (r.ok ? "Sambungan berhasil." : "Gagal.");
      if (r.email) {
        email.hidden = false;
        email.textContent = "Alamat yang harus diberi akses: " + r.email;
      }
      W.toast(r.ok ? "Sambungan Google berhasil." : "Sambungan Google belum lengkap.", r.ok ? "success" : "error");
    }).catch(function (err) {
      out.textContent = err.message;
      W.toast(err.message, "error");
    }).finally(function () { btn.disabled = false; });
  });

  /** ukuran berkas dalam satuan yang bisa dibaca; "" kalau tidak diketahui */
  function fmtBytes(n) {
    var v = Number(n);
    if (!isFinite(v) || v <= 0) return "";
    if (v < 1024) return v + " B";
    var units = ["kB", "MB", "GB", "TB"], i = -1;
    do { v /= 1024; i++; } while (v >= 1024 && i < units.length - 1);
    var r = v >= 10 ? Math.round(v) : Math.round(v * 10) / 10;
    return r.toLocaleString("id-ID") + " " + units[i];
  }

  /** "image/png" -> "PNG"; apa pun yang tidak dikenali jadi "gambar" */
  function mimeLabel(mime) {
    var sub = String(mime || "").toLowerCase().split(";")[0].split("/").pop();
    sub = sub.split("+")[0].replace(/^x-/, "").trim();
    return sub ? sub.toUpperCase() : "gambar";
  }

  /* The failure an operator actually hits is a missing login: Cacti answers
     HTTP 200 with its login page, so the server has to look inside the body to
     tell an image from a sign-in form. Its message is the whole diagnosis and
     goes into the output box verbatim — .test-output wraps (white-space:
     pre-wrap) and has no height cap, so nothing is cut off. */
  /* The test takes whichever the operator has to hand: a bare graph id once
     the server address is configured, or still a whole URL. A bare id is
     resolved here as well as sent raw — the resolved address is what the box
     shows, and a handler that only understands `url` keeps working unchanged. */

  var CACTI_TEST_RANGE = W.cacti.DEFAULT_RANGE;

  /** {id, url, err} for whatever is in the test box right now */
  function cactiTestTarget() {
    var raw = qs("[data-cacti-test-url]").value.trim();
    if (!raw) return { id: "", url: "", err: "Isi ID grafik atau URL grafik yang ingin diuji." };
    if (/^\d+$/.test(raw)) {
      var base = qs('[data-form="cacti"]').elements["cacti.base_url"].value.trim();
      if (!base) return { id: raw, url: "", err: "Isi alamat server Cacti lebih dulu, atau tempel URL grafik lengkap." };
      var built = W.cacti.url(base, raw, CACTI_TEST_RANGE);
      if (!built) return { id: raw, url: "", err: "Alamat server Cacti harus diawali http:// atau https://." };
      return { id: raw, url: built, err: "" };
    }
    if (!/^https?:\/\//i.test(raw)) {
      return { id: "", url: "", err: "Isi ID grafik berupa angka, atau URL lengkap yang diawali http:// atau https://." };
    }
    return { id: "", url: raw, err: "" };
  }

  /* Shows the address a bare id resolves to, right under the box, so a wrong
     server address is caught before the test rather than blamed on Cacti. */
  function syncCactiTestHint() {
    var hint = qs("[data-cacti-test-hint]");
    if (!hint) return;
    var t = cactiTestTarget();
    if (t.id && t.url) { hint.textContent = "Akan mengambil: " + t.url; return; }
    hint.textContent = t.id && t.err ? t.err
      : "Isi ID grafik saja kalau alamat server sudah diisi di atas; URL lengkap tetap diterima.";
  }

  qs("[data-cacti-test-url]").addEventListener("input", syncCactiTestHint);
  qs("#cactiBaseUrl").addEventListener("input", syncCactiTestHint);

  qs("[data-test-cacti]").addEventListener("click", function (e) {
    var btn = e.currentTarget;
    var out = qs("[data-cacti-output]");
    var target = cactiTestTarget();
    if (target.err) {
      W.toast(target.err, "warn");
      qs("[data-cacti-test-url]").focus();
      return;
    }
    var undo = W.busy(btn, "Mengambil");
    out.classList.add("dim");
    out.textContent = "Mengambil " + target.url + " …";
    W.api("POST", "/api/settings/cacti-test", {
      url: target.url, graph_id: target.id,
      graph_range: target.id ? CACTI_TEST_RANGE : 0
    }).then(function (res) {
      res = res || {};
      var parts = ["Grafik terbaca", mimeLabel(res.mime)];
      var size = fmtBytes(res.bytes);
      if (size) parts.push(size);
      if (res.latency_ms !== undefined && res.latency_ms !== null) {
        parts.push(W.fmtNum(res.latency_ms) + " ms");
      }
      out.classList.remove("dim");
      out.textContent = parts.join(" \u00b7 ") + ".";
      W.toast("Grafik Cacti berhasil diambil.", "success");
    }).catch(function (err) {
      out.classList.remove("dim");
      out.textContent = err.message;
      W.toast(err.message, "error");
    }).then(undo);
  });

  qs("#aiTemp").addEventListener("input", function (e) { qs("[data-temp-out]").textContent = e.target.value; });

  qsa("[data-reveal]").forEach(function (b) {
    b.addEventListener("click", function () {
      var input = document.getElementById(b.dataset.reveal);
      var show = input.type === "password";
      input.type = show ? "text" : "password";
      b.setAttribute("aria-pressed", show ? "true" : "false");
      var what = b.dataset.revealName || (b.dataset.reveal === "billingKey" ? "kunci layanan" : "API key");
      b.setAttribute("aria-label", (show ? "Sembunyikan " : "Tampilkan ") + what);
    });
  });

  qs("[data-load-models]").addEventListener("click", function (e) {
    var undo = W.busy(e.currentTarget, "Memuat");
    W.api("GET", "/api/ai/models").then(function (rows) {
      var dl = qs("#aiModelList");
      dl.textContent = "";
      (rows || []).forEach(function (m) { dl.appendChild(el("option", { value: m.id, label: m.name || m.id })); });
      W.toast(W.fmtNum((rows || []).length) + " model dimuat.", "success");
    }).catch(function (err) { W.toast(err.message, "error"); }).then(undo);
  });

  /* -------------------------------------------------------------- save   */

  function collect(form, keys) {
    var out = {};
    keys.forEach(function (k) {
      var n = form.elements[k];
      if (!n) return;
      if (n.type === "checkbox") out[k] = n.checked ? "true" : "false";
      else out[k] = String(n.value).trim();
    });
    return out;
  }

  function save(form, payload, okMsg) {
    var btn = qs('button[type="submit"]', form);
    var undo = W.busy(btn, "Menyimpan");
    return W.api("PUT", "/api/settings", payload)
      .then(function () { W.toast(okMsg, "success"); return load(); })
      .catch(function (e) { W.toast(e.message, "error"); })
      .then(undo);
  }

  qs('[data-form="ai"]').addEventListener("submit", function (e) {
    e.preventDefault();
    var f = e.currentTarget;
    var payload = collect(f, ["ai.base_url", "ai.model", "ai.max_tokens", "ai.history_limit",
      "ai.temperature", "ai.system_prompt", "ai.enabled", "ai.vision", "ai.memory", "ai.memory_every"]);
    var key = f.elements["ai.api_key"].value.trim();
    if (key) payload["ai.api_key"] = key;
    save(f, payload, "Pengaturan AI disimpan.");
  });

  qs('[data-form="bot"]').addEventListener("submit", function (e) {
    e.preventDefault();
    var f = e.currentTarget;
    save(f, collect(f, ["bot.scope", "bot.takeover_minutes", "bot.reply_delay_ms", "bot.debounce_ms", "bot.history_window_minutes", "bot.group_trigger", "bot.ignore_from_me"]),
      "Pengaturan bot disimpan.");
  });

  qs('[data-form="ui"]').addEventListener("submit", function (e) {
    e.preventDefault();
    var f = e.currentTarget;
    var pick = (qs('input[name="theme"]:checked', f) || {}).value || "auto";
    if (pick === "auto") {
      try { localStorage.removeItem("theme"); } catch (err) { /* noop */ }
      document.documentElement.removeAttribute("data-theme");
    } else {
      W.theme.set(pick);
    }
    save(f, collect(f, ["app.brand", "app.base_url"]), "Tampilan disimpan.");
  });

  qsa('input[name="theme"]').forEach(function (r) {
    r.addEventListener("change", function () {
      if (r.value === "auto") {
        try { localStorage.removeItem("theme"); } catch (e) { /* noop */ }
        document.documentElement.removeAttribute("data-theme");
      } else W.theme.set(r.value);
    });
  });

  /* ----------------------------------------------------------- ai test   */

  qs("[data-test-ai]").addEventListener("click", function (e) {
    var btn = e.currentTarget;
    var out = qs("[data-test-output]");
    var prompt = qs("[data-test-prompt]").value.trim() || "halo";
    var undo = W.busy(btn, "Menguji");
    out.classList.add("dim");
    out.textContent = "Menghubungi penyedia AI…";
    W.api("POST", "/api/settings/ai-test", { prompt: prompt }).then(function (res) {
      out.classList.remove("dim");
      out.textContent = (res && res.reply) || "(tidak ada balasan)";
      W.toast("Koneksi berhasil" + (res && res.latency_ms ? " · " + W.fmtNum(res.latency_ms) + " ms" : "") + ".", "success");
    }).catch(function (err) {
      out.classList.remove("dim");
      out.textContent = err.message;
      W.toast(err.message, "error");
    }).then(undo);
  });

  /* ------------------------------------------------------------- keys    */

  function keyRow(k) {
    var del = el("button.btn-icon.btn-icon-sm.is-danger", {
      type: "button", "aria-label": "Hapus kunci", "data-tip": "Hapus", html: W.icon("trash")
    });
    del.addEventListener("click", function () {
      W.confirmDialog("Hapus kunci API?", "Integrasi yang memakai kunci ini akan langsung berhenti bekerja.")
        .then(function (ok) {
          if (!ok) return;
          W.api("DELETE", "/api/keys/" + k.id)
            .then(function () { W.toast("Kunci dihapus.", "success"); return load(); })
            .catch(function (err) { W.toast(err.message, "error"); });
        });
    });
    return el("tr", null, [
      el("td", null, [el("div.cell-main", { text: k.name || "(tanpa nama)" }),
        el("div.cell-sub", { text: "Dibuat " + W.fmtDate(k.created_at) })]),
      el("td.mono.small", { text: maskKey(k.key) }),
      el("td", { text: keyDevice(k) }),
      el("td", null, [k.enabled === false
        ? el("span.badge.badge-danger", { text: "Nonaktif" })
        : el("span.badge.badge-success", { text: "Aktif" })]),
      el("td", { text: k.last_used_at ? W.relTime(k.last_used_at) : "Belum dipakai" }),
      el("td.actions", null, [del])
    ]);
  }

  function keyDevice(k) {
    var dev = S.devices.find(function (d) { return d.id === k.device_id; });
    return dev ? dev.name : (k.device_id ? k.device_id : "Perangkat otomatis");
  }

  /* The key itself is only ever on screen masked, so that is what the filter
     searches — searching the secret would mean holding it here in full. */
  function keyText(k) {
    return [
      k.name, "Dibuat " + W.fmtDate(k.created_at), maskKey(k.key), keyDevice(k),
      k.enabled === false ? "Nonaktif" : "Aktif",
      k.last_used_at ? W.relTime(k.last_used_at) : "Belum dipakai"
    ];
  }

  var keysView = W.tableView({
    host: qs("[data-keys]"),
    label: "kunci API",
    columns: ["Nama", "Kunci", "Perangkat", "Status", "Terakhir dipakai", ["Aksi", "right"]],
    row: keyRow,
    text: keyText,
    empty: {
      title: "Belum ada kunci API",
      text: "Buat kunci agar sistem lain bisa mengirim pesan lewat gateway."
    }
  });

  function renderKeys() { keysView.setItems(S.keys); }

  function maskKey(k) {
    if (!k) return "••••••••";
    if (k.length <= 10) return k.slice(0, 3) + "••••";
    return k.slice(0, 6) + "••••••" + k.slice(-4);
  }

  function newKey() {
    var name = el("input.input", { type: "text", placeholder: "n8n produksi", autofocus: true, maxlength: "60" });
    var dev = el("select.select", { "data-search": "" }, [el("option", { value: "", text: "Pilih otomatis saat mengirim" })]);
    S.devices.forEach(function (d) { dev.appendChild(el("option", { value: d.id, text: d.name || d.id })); });

    var save = el("button.btn.btn-primary", { type: "button", text: "Buat kunci" });
    save.addEventListener("click", function () {
      if (!name.value.trim()) { W.toast("Nama kunci wajib diisi.", "warn"); name.focus(); return; }
      var undo = W.busy(save, "Membuat");
      W.api("POST", "/api/keys", { name: name.value.trim(), device_id: dev.value })
        .then(function (k) { W.modal.close(); showKeyOnce(k); return load(); })
        .catch(function (e) { W.toast(e.message, "error"); }).then(undo);
    });

    W.modal.open({
      title: "Kunci API baru", size: "narrow",
      body: el("div.stack", null, [
        el("div.field", null, [el("label", { text: "Nama kunci" }), name]),
        el("div.field", null, [el("label", { text: "Perangkat terikat" }), dev,
          el("p.field-hint", { text: "Kosongkan agar gateway memakai perangkat pertama yang terhubung." })])
      ]),
      footer: [el("button.btn", { type: "button", "data-modal-dismiss": true, text: "Batal" }), save]
    });
  }

  function showKeyOnce(k) {
    var key = (k && k.key) || "";
    var box = el("div.key-reveal", { text: key });
    var copy = el("button.btn.btn-primary", { type: "button", html: W.icon("copy") + "<span>Salin kunci</span>" });
    copy.addEventListener("click", function () { W.copyText(key); });
    W.modal.open({
      title: "Simpan kunci ini sekarang", size: "narrow",
      body: el("div.stack", null, [
        el("div.alert.alert-warning", { html: W.icon("warning") + "<span>Kunci hanya ditampilkan satu kali. Setelah dialog ditutup, kunci tidak bisa dilihat lagi.</span>" }),
        box
      ]),
      footer: [el("button.btn", { type: "button", "data-modal-dismiss": true, text: "Sudah disimpan" }), copy]
    });
  }

  function curlExample() {
    var origin = location.origin;
    return "curl -X POST " + origin + "/api/v1/send \\\n" +
      '  -H "X-API-Key: KUNCI_ANDA" \\\n' +
      '  -H "Content-Type: application/json" \\\n' +
      "  -d '" + JSON.stringify({ to: "628123456789", message: "Halo dari MyAsistant" }) + "'";
  }

  qs("[data-new-key]").addEventListener("click", newKey);
  qs("[data-copy-curl]").addEventListener("click", function () { W.copyText(qs("[data-curl]").textContent); });

  /* -------------------------------------------------------------- boot   */

  function load() {
    return Promise.all([
      W.api("GET", "/api/settings"),
      W.api("GET", "/api/keys").catch(function () { return []; }),
      W.api("GET", "/api/devices").catch(function () { return []; })
    ]).then(function (res) {
      var s = res[0] || {};
      S.settings = s.settings || {};
      S.ai = s.ai || {};
      S.billing = s.billing || {};
      S.app = s.app || {};
      S.keys = res[1] || [];
      S.devices = res[2] || [];
      fill();
      renderKeys();
    }).catch(function (err) { W.toast(err.message, "error"); });
  }

  renderBillingTools();
  renderEscalations();
  qs("[data-curl]").textContent = curlExample();
  load();
  loadEscalations();
})();

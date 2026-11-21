/* MyAsistant — schedules: scheduled messages + scheduled group reports. */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "schedules") return;
  var W = window.WA, el = W.el, qs = W.qs, qsa = W.qsa;

  var S = { devices: [], schedules: [], jobs: [], targets: {} };

  var STATUS = {
    active: ["badge-success", "Aktif"], paused: ["badge-warning", "Dijeda"],
    done: ["badge-outline", "Selesai"], failed: ["badge-danger", "Gagal"]
  };
  var PRESETS = [
    ["0 9 * * *", "Setiap hari 09:00"],
    ["0 * * * *", "Setiap jam"],
    ["0 8 * * 1", "Setiap Senin 08:00"],
    ["0 17 * * 1-5", "Hari kerja 17:00"],
    ["0 20 28-31 * *", "Akhir bulan 20:00"]
  ];
  var DAYS = ["Minggu", "Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu"];
  var DELIVER = { dashboard: "Dashboard", whatsapp: "WhatsApp", both: "Dashboard + WhatsApp" };

  /* ---------------------------------------------------------- cron text  */

  function describeCron(expr) {
    var f = String(expr || "").trim().split(/\s+/);
    if (f.length !== 5) return "Format cron harus 5 bagian: menit jam tanggal bulan hari.";
    var mi = f[0], hr = f[1], dom = f[2], mon = f[3], dow = f[4];
    var when;
    if (mi === "*" && hr === "*") when = "setiap menit";
    else if (hr === "*" && /^\d+$/.test(mi)) when = "setiap jam pada menit ke-" + mi;
    else if (/^\*\/(\d+)$/.test(mi) && hr === "*") when = "setiap " + mi.split("/")[1] + " menit";
    else if (/^\d+$/.test(mi) && /^\d+$/.test(hr)) when = "pukul " + pad(hr) + ":" + pad(mi);
    else if (/^\d+$/.test(mi) && /^\*\/(\d+)$/.test(hr)) when = "setiap " + hr.split("/")[1] + " jam pada menit ke-" + mi;
    else when = "pukul " + hr + ":" + mi;

    var scope = "setiap hari";
    if (dow !== "*") scope = dowText(dow);
    else if (dom !== "*") scope = "tanggal " + dom;
    if (mon !== "*") scope += " di bulan " + mon;
    return cap(scope + ", " + when + ".");
  }
  function dowText(v) {
    if (/^\d+$/.test(v)) return "setiap hari " + (DAYS[Number(v) % 7] || v);
    if (/^\d+-\d+$/.test(v)) {
      var p = v.split("-");
      return "setiap " + (DAYS[Number(p[0]) % 7] || p[0]) + " sampai " + (DAYS[Number(p[1]) % 7] || p[1]);
    }
    if (v.indexOf(",") > 0) {
      return "setiap " + v.split(",").map(function (x) { return DAYS[Number(x) % 7] || x; }).join(", ");
    }
    return "hari " + v;
  }
  function pad(v) { return String(v).length < 2 ? "0" + v : String(v); }
  function cap(s) { return s.charAt(0).toUpperCase() + s.slice(1); }

  /* ------------------------------------------------------- cron builder  */

  /* Most schedules are just "setiap hari pukul 09:00". Asking an operator to
     write `0 9 * * *` by hand to get that is the wrong default: it is easy to
     fumble the field order and nothing warns you until the run fires at the
     wrong time. cronBuilder turns the common shapes into a frequency picker
     plus a jam:menit field, and keeps the raw expression only for the cases
     the picker cannot express. */

  var DOW_SHORT = ["Min", "Sen", "Sel", "Rab", "Kam", "Jum", "Sab"];

  function isNumPart(x) { return /^\d+$/.test(x); }

  /* parseCron maps an existing expression back onto the builder's controls so
     editing a schedule shows the same jam:menit it was saved with. Anything
     the picker cannot represent (a specific date, a step, an odd day range)
     falls back to "manual" with the expression untouched, so no edit ever
     silently rewrites a cron the operator deliberately typed. */
  function parseCron(expr) {
    var raw = String(expr || "").trim();
    var def = { freq: raw ? "manual" : "daily", hour: 9, minute: 0, days: [1], raw: raw || "0 9 * * *" };
    var f = raw.split(/\s+/);
    if (f.length !== 5) return def;
    var mi = f[0], hr = f[1], dom = f[2], mon = f[3], dow = f[4];
    if (dom !== "*" || mon !== "*") return def;
    if (hr === "*") {
      if (isNumPart(mi) && dow === "*") return { freq: "hourly", hour: 9, minute: Number(mi), days: [1], raw: raw };
      return def;
    }
    if (!isNumPart(hr) || !isNumPart(mi)) return def;
    var base = { hour: Number(hr), minute: Number(mi), days: [1], raw: raw };
    if (dow === "*") { base.freq = "daily"; return base; }
    if (dow === "1-5") { base.freq = "weekdays"; return base; }
    if (/^\d+(,\d+)*$/.test(dow)) {
      base.freq = "weekly";
      base.days = dow.split(",").map(function (n) { return Number(n) % 7; });
      return base;
    }
    return def;
  }

  /* cronBuilder returns { node, value } where value() is a 5-part cron string.
     It is used by both the message modal and the report modal, so the two
     pickers behave identically. */
  function cronBuilder(initial) {
    var p = parseCron(initial);

    var freq = el("select.select", { "aria-label": "Seberapa sering dikirim" }, [
      el("option", { value: "daily", text: "Setiap hari" }),
      el("option", { value: "weekdays", text: "Hari kerja (Senin–Jumat)" }),
      el("option", { value: "weekly", text: "Hari tertentu" }),
      el("option", { value: "hourly", text: "Setiap jam" }),
      el("option", { value: "manual", text: "Lanjutan (tulis cron sendiri)" })
    ]);
    freq.value = p.freq;

    var time = el("input.input", {
      type: "time", value: pad(p.hour) + ":" + pad(p.minute), "aria-label": "Jam dan menit pengiriman"
    });
    var timeBox = el("div.field", null, [
      el("label", { text: "Jam pengiriman" }), time,
      el("p.field-hint", { text: "Pilih jam dan menitnya langsung — misalnya 09:00 atau 17:30." })
    ]);

    var minute = el("input.input", { type: "number", min: "0", max: "59", value: String(p.minute), "aria-label": "Menit" });
    var minuteBox = el("div.field", null, [
      el("label", { text: "Menit ke-" }), minute,
      el("p.field-hint", { text: "Dikirim setiap jam pada menit ini, misalnya menit ke-0 berarti tiap jam tepat." })
    ]);

    var dayChecks = DOW_SHORT.map(function (nm, idx) {
      var c = el("input", { type: "checkbox", value: String(idx), checked: p.days.indexOf(idx) >= 0 ? true : null });
      return { idx: idx, input: c, node: el("label.check", null, [c, el("span", { text: nm })]) };
    });
    var daysBox = el("div.field", null, [
      el("label", { text: "Pada hari" }),
      el("div.row.wrap", null, dayChecks.map(function (d) { return d.node; })),
      el("p.field-hint", { text: "Pilih satu hari atau lebih. Pengiriman memakai jam yang sama di atas." })
    ]);

    var manual = el("input.input.mono", {
      type: "text", value: p.raw || "0 9 * * *", placeholder: "0 9 * * *", "aria-label": "Ekspresi cron"
    });
    var presets = el("div.chips", null, PRESETS.map(function (ps) {
      var b = el("button.chip", { type: "button", text: ps[1] });
      b.addEventListener("click", function () { manual.value = ps[0]; sync(); });
      return b;
    }));
    var manualBox = el("div.field", null, [
      el("label", { text: "Ekspresi cron (5 bagian: menit jam tanggal bulan hari)" }), manual, presets
    ]);

    var preview = el("p.field-hint");

    function build() {
      if (freq.value === "manual") return String(manual.value || "").trim();
      if (freq.value === "hourly") return (Number(minute.value) || 0) + " * * * *";
      var t = String(time.value || "09:00").split(":");
      var hr = Number(t[0]) || 0, mi = Number(t[1]) || 0;
      if (freq.value === "weekdays") return mi + " " + hr + " * * 1-5";
      if (freq.value === "weekly") {
        var ds = dayChecks.filter(function (d) { return d.input.checked; }).map(function (d) { return d.idx; });
        if (!ds.length) ds = [1];
        return mi + " " + hr + " * * " + ds.join(",");
      }
      return mi + " " + hr + " * * *";
    }

    function sync() {
      var f = freq.value;
      timeBox.hidden = f === "hourly" || f === "manual";
      minuteBox.hidden = f !== "hourly";
      daysBox.hidden = f !== "weekly";
      manualBox.hidden = f !== "manual";
      preview.textContent = describeCron(build());
    }

    freq.addEventListener("change", sync);
    time.addEventListener("input", sync);
    minute.addEventListener("input", sync);
    manual.addEventListener("input", sync);
    dayChecks.forEach(function (d) { d.input.addEventListener("change", sync); });
    sync();

    return {
      node: el("div.stack", null, [
        el("div.form-grid", null, [
          el("div.field", null, [el("label", { text: "Seberapa sering" }), freq]),
          timeBox
        ]),
        minuteBox, daysBox, manualBox, preview
      ]),
      value: build
    };
  }

  /* ------------------------------------------------------------ tables   */

  function deviceName(id) {
    var d = S.devices.find(function (x) { return x.id === id; });
    return (d && d.name) || id || "—";
  }

  /* The Cacti server address is configured once in Pengaturan › Cacti and
     rides in on the page, so a graph schedule only names the two things that
     actually differ: the graph id and the window. */
  function cactiBase() {
    var host = qs("[data-cacti-base]");
    return host ? String(host.dataset.cactiBase || "").trim() : "";
  }

  /* The Jenis column is pinned to a fixed width (td.col-kind in app.css)
     because a full URL used to stretch it and knock every other column out of
     alignment. An id-and-range schedule therefore reads as "ID 2570 · 24 jam"
     and the address it resolves to goes in the tooltip, not in the cell. */
  function graphLabel(s) {
    var id = String(s.graph_id || "").trim();
    if (!id) return String(s.source_url || "");
    var win = W.cacti.rangeLabel(Number(s.graph_range) || W.cacti.DEFAULT_RANGE);
    return "ID " + id + (win ? " \u00b7 " + win : "");
  }

  /* A report schedule's own two facts: the window it covers and the problem
     filter. Spelled out in the row because "Laporan PDF" alone does not say
     whether tomorrow's file will cover yesterday or the whole month. */
  var REPORT_DAYS = [[0, "Hari ini"], [1, "Kemarin"], [3, "3 hari"], [7, "7 hari"], [14, "14 hari"], [30, "30 hari"]];
  var REPORT_STATUS = [["", "Semua status"], ["active", "Terbuka & diproses"],
    ["open", "Terbuka"], ["progress", "Diproses"], ["done", "Selesai"]];

  function reportDaysLabel(n) {
    n = Number(n) || 0;
    for (var i = 0; i < REPORT_DAYS.length; i++) {
      if (REPORT_DAYS[i][0] === n) return REPORT_DAYS[i][1];
    }
    return n + " hari";
  }

  function reportStatusLabel(v) {
    v = String(v || "");
    for (var i = 0; i < REPORT_STATUS.length; i++) {
      if (REPORT_STATUS[i][0] === v) return REPORT_STATUS[i][1];
    }
    return v;
  }

  function reportLabel(s) {
    return reportDaysLabel(s.report_days) + " \u00b7 " + reportStatusLabel(s.report_status);
  }

  function graphCell(s) {
    var id = String(s.graph_id || "").trim();
    if (id) {
      var secs = Number(s.graph_range) || W.cacti.DEFAULT_RANGE;
      var label = graphLabel(s);
      return el("div.cell-sub.truncate", { text: label, title: W.cacti.url(cactiBase(), id, secs) || label });
    }
    // The pre-id schedules still show their URL, truncated as before.
    if (s.source_url) return el("div.cell-sub.mono.truncate", { text: s.source_url, title: s.source_url });
    return null;
  }

  /* --- Pesan Terjadwal ------------------------------------------------ */

  /* The destinations of a schedule, whichever of the two shapes the row uses.
     An empty targets array is a row written before several destinations were
     possible (or by the gateway's /schedule endpoint) and means "one target,
     the one in target_jid" — exactly what the server says it means, so the
     page never has to care which era a schedule comes from. */
  function targetList(s) {
    var out = [];
    (Array.isArray(s.targets) ? s.targets : []).forEach(function (t) {
      if (!t) return;
      var jid = String(t.jid || "").trim();
      if (!jid) return;
      out.push({ jid: jid, name: String(t.name || "").trim() || jid });
    });
    if (!out.length && s.target_jid) {
      out.push({ jid: s.target_jid, name: String(s.target_name || "").trim() || s.target_jid });
    }
    return out;
  }

  /* The Target column is pinned to a fixed width (td.col-target in app.css)
     because one long value used to stretch it and knock every other column
     out of alignment. Twenty destinations therefore read as the first name
     over "+19 tujuan lain", and the full list lives in the cell's tooltip. */
  function targetCell(s) {
    var list = targetList(s);
    if (!list.length) return el("td.col-target", null, [el("div.truncate", { text: "—" })]);
    var tip = list.map(function (t) {
      return t.name === t.jid ? t.jid : t.name + " · " + t.jid;
    }).join("\n");
    return el("td.col-target", { title: tip }, [
      el("div.truncate", { text: list[0].name }),
      list.length > 1
        ? el("div.cell-sub.truncate", { text: "+" + W.fmtNum(list.length - 1) + " tujuan lain" })
        : el("div.cell-sub.mono.truncate", { text: list[0].jid })
    ]);
  }

  function scheduleRow(s) {
    var st = STATUS[s.status] || ["badge-outline", s.status || "\u2014"];
    var actions = el("td.actions", null, [
      iconBtn("play", "Jalankan sekarang", function (b) { runSchedule(s, b); }),
      iconBtn("edit", "Ubah", function () { scheduleModal(s); }),
      iconBtn("trash", "Hapus", function () { removeSchedule(s); }, "is-danger")
    ]);
    var graph = s.kind === "graph";
    var report = s.kind === "report";
    return el("tr", null, [
      el("td.col-name", null, [el("div.cell-main", { text: s.name || "(tanpa nama)" }),
        el("div.cell-sub.clamp-2", { text: s.message || "" })]),
      // The kind decides what actually lands in the group, so it gets its own
      // column rather than hiding inside the name cell.
      el("td.col-kind", null, [
        el("span.badge", { "class": "badge " + (graph || report ? "badge-violet" : "badge-outline"),
          text: graph ? "Grafik" : report ? "Laporan PDF" : "Teks" }),
        graph ? graphCell(s) : report ? el("div.cell-sub.truncate", { text: reportLabel(s), title: reportLabel(s) }) : null
      ]),
      el("td", { text: deviceName(s.device_id) }),
      targetCell(s),
      el("td", null, [s.mode === "cron"
        ? el("div", null, [el("span.badge.badge-violet", { text: "Berulang" }), el("div.cell-sub.mono", { text: s.cron_expr || "" })])
        : el("span.badge.badge-outline", { text: "Sekali" })]),
      el("td", null, [el("div", { text: s.next_run_at ? W.fmtDateTime(s.next_run_at) : "\u2014" }),
        el("div.cell-sub", { text: s.next_run_at ? W.relTime(s.next_run_at) : "" })]),
      el("td", null, [el("span.badge", { "class": "badge " + st[0], text: st[1] }),
        s.last_error ? el("div.cell-sub", { text: s.last_error, title: s.last_error }) : null]),
      el("td.right.num", { text: W.fmtNum(s.run_count || 0) }),
      actions
    ]);
  }

  /* Matches what the row shows, column by column — including the "ID 2570 ·
     24 jam" label of a graph schedule, but not the full address behind it:
     that lives in the tooltip precisely because it is too long to read here. */
  function scheduleText(s) {
    var st = STATUS[s.status] || ["", s.status];
    var list = targetList(s);
    return [
      s.name, s.message,
      s.kind === "graph" ? "Grafik " + graphLabel(s)
        : s.kind === "report" ? "Laporan PDF " + reportLabel(s) : "Teks",
      deviceName(s.device_id),
      /* Every destination is searchable, not only the one on screen: the
         names behind "+19 tujuan lain" are visible in the tooltip, and a
         filter that could not find them would be lying about the row. */
      list.map(function (t) { return t.name; }).join(" "),
      list.map(function (t) { return t.jid; }).join(" "),
      s.mode === "cron" ? "Berulang " + (s.cron_expr || "") : "Sekali",
      s.next_run_at ? W.fmtDateTime(s.next_run_at) + " " + W.relTime(s.next_run_at) : "",
      st[1], s.last_error, W.fmtNum(s.run_count || 0)
    ];
  }

  var schedulesView = W.tableView({
    host: qs("[data-schedules]"),
    label: "pesan terjadwal",
    columns: ["Nama", "Jenis", "Perangkat", "Target", "Mode", "Jalan berikutnya", "Status",
      ["Terkirim", "right"], ["Aksi", "right"]],
    row: scheduleRow,
    text: scheduleText,
    empty: { title: "Belum ada pesan terjadwal", text: "Buat jadwal untuk mengirim pengumuman otomatis." },
    onRender: function (info) { qs("[data-count-schedules]").textContent = W.fmtNum(info.matched); }
  });

  function renderSchedules() { schedulesView.setItems(S.schedules); }

  /* --- Laporan Terjadwal ----------------------------------------------- */

  function jobRow(j) {
    var sw = el("input", { type: "checkbox", checked: j.enabled ? true : null, "aria-label": "Aktifkan " + (j.name || "") });
    sw.addEventListener("change", function () {
      W.api("PATCH", "/api/report-jobs/" + j.id, { enabled: sw.checked })
        .then(function () { j.enabled = sw.checked; W.toast("Pengaturan disimpan.", "success"); })
        .catch(function (e) { sw.checked = !sw.checked; W.toast(e.message, "error"); });
    });
    return el("tr", null, [
      el("td", null, [el("div.cell-main", { text: j.name || "(tanpa nama)" }),
        el("div.cell-sub", { text: deviceName(j.device_id) })]),
      el("td", null, [el("div.truncate", { text: j.chat_name || j.chat_jid || "\u2014" }),
        el("div.cell-sub.mono.truncate", { text: j.chat_jid || "" })]),
      el("td", null, [el("div.mono.small", { text: j.cron_expr || "\u2014" }),
        el("div.cell-sub", { text: describeCron(j.cron_expr) })]),
      el("td", { text: W.fmtNum(j.window_hours || 24) + " jam" }),
      el("td", { text: DELIVER[j.deliver_mode] || j.deliver_mode || "\u2014" }),
      el("td", null, [el("div", { text: j.next_run_at ? W.fmtDateTime(j.next_run_at) : "\u2014" }),
        el("div.cell-sub", { text: j.last_run_at ? "Terakhir " + W.relTime(j.last_run_at) : "Belum pernah" })]),
      el("td", null, [el("label.switch", null, [sw, el("span.switch-track")])]),
      el("td.actions", null, [
        iconBtn("play", "Jalankan sekarang", function (b) { runJob(j, b); }),
        iconBtn("edit", "Ubah", function () { jobModal(j); }),
        iconBtn("trash", "Hapus", function () { removeJob(j); }, "is-danger")
      ])
    ]);
  }

  /* The plain-language cron line is on screen under the expression, so it is
     searchable too: "senin" finds `0 8 * * 1`. */
  function jobText(j) {
    return [
      j.name, deviceName(j.device_id), j.chat_name, j.chat_jid,
      j.cron_expr, describeCron(j.cron_expr),
      W.fmtNum(j.window_hours || 24) + " jam",
      DELIVER[j.deliver_mode] || j.deliver_mode,
      j.next_run_at ? W.fmtDateTime(j.next_run_at) : "",
      j.last_run_at ? "Terakhir " + W.relTime(j.last_run_at) : "Belum pernah"
    ];
  }

  var jobsView = W.tableView({
    host: qs("[data-jobs]"),
    label: "laporan terjadwal",
    columns: ["Nama", "Grup target", "Jadwal", "Rentang", "Kirim ke", "Berikutnya", "Aktif", ["Aksi", "right"]],
    row: jobRow,
    text: jobText,
    empty: {
      title: "Belum ada laporan terjadwal",
      text: "Jadwalkan ringkasan grup harian agar tim selalu dapat kabar terbaru."
    },
    onRender: function (info) { qs("[data-count-jobs]").textContent = W.fmtNum(info.matched); }
  });

  function renderJobs() { jobsView.setItems(S.jobs); }

  function iconBtn(ico, label, fn, extra) {
    var b = el("button.btn-icon.btn-icon-sm" + (extra ? "." + extra : ""), {
      type: "button", "aria-label": label, "data-tip": label, html: W.icon(ico)
    });
    b.addEventListener("click", function () { fn(b); });
    return b;
  }

  /* ------------------------------------------------------------ actions  */

  function runSchedule(s, b) {
    var undo = W.busy(b);
    W.api("POST", "/api/schedules/" + s.id + "/run")
      // The run is detached server-side, so this only confirms it started; the
      // schedule event that follows reports the outcome and refreshes the row.
      .then(function () { W.toast("Jadwal mulai dijalankan.", "success"); return load(); })
      .catch(function (e) { W.toast(e.message, "error"); }).then(undo);
  }
  function removeSchedule(s) {
    W.confirmDialog("Hapus jadwal?", '"' + (s.name || "") + '" akan dihapus permanen.').then(function (ok) {
      if (!ok) return;
      W.api("DELETE", "/api/schedules/" + s.id)
        .then(function () { W.toast("Jadwal dihapus.", "success"); return load(); })
        .catch(function (e) { W.toast(e.message, "error"); });
    });
  }
  function runJob(j, b) {
    var undo = W.busy(b);
    W.api("POST", "/api/report-jobs/" + j.id + "/run").then(function (rep) {
      W.toast("Laporan dibuat.", "success");
      if (rep && rep.id) location.href = "/reports/" + rep.id;
    }).catch(function (e) { W.toast(e.message, "error"); }).then(undo);
  }
  function removeJob(j) {
    W.confirmDialog("Hapus laporan terjadwal?", '"' + (j.name || "") + '" tidak akan dijalankan lagi.').then(function (ok) {
      if (!ok) return;
      W.api("DELETE", "/api/report-jobs/" + j.id)
        .then(function () { W.toast("Dihapus.", "success"); return load(); })
        .catch(function (e) { W.toast(e.message, "error"); });
    });
  }

  /* ------------------------------------------------------- target picker */

  /* Both pickers choose from the same synced list, so the fetch-and-fill half
     is shared and only what happens to a choice differs. The list is cached
     per device in S.targets, so switching device back and forth is free. */

  function fillOptions(sel, list, placeholder, keep) {
    sel.textContent = "";
    sel.appendChild(el("option", { value: "", text: placeholder }));
    var groups = list.filter(function (x) { return x.kind === "group"; });
    var contacts = list.filter(function (x) { return x.kind === "contact"; });
    if (groups.length) {
      var og = el("optgroup", { label: "Grup" });
      groups.forEach(function (g) { og.appendChild(el("option", { value: g.jid, text: g.name + (g.participants ? " (" + g.participants + ")" : "") })); });
      sel.appendChild(og);
    }
    if (contacts.length) {
      var oc = el("optgroup", { label: "Kontak" });
      contacts.forEach(function (c) { oc.appendChild(el("option", { value: c.jid, text: c.name || c.phone || c.jid })); });
      sel.appendChild(oc);
    }
    /* A schedule saved against a group that has since been left — or that was
       typed by hand — is still editable: its entry is appended so the select
       can hold it, even though the sync no longer knows about it. */
    if (keep && keep.jid && !list.some(function (x) { return x.jid === keep.jid; })) {
      sel.appendChild(el("option", { value: keep.jid, text: keep.name || keep.jid }));
    }
  }

  function loadOptions(deviceSel, sel, done) {
    var id = deviceSel.value;
    if (!id) { done([]); return; }
    if (S.targets[id]) { done(S.targets[id]); return; }
    sel.textContent = ""; sel.appendChild(el("option", { text: "Memuat…" }));
    Promise.all([
      W.api("GET", "/api/devices/" + encodeURIComponent(id) + "/groups").catch(function () { return []; }),
      W.api("GET", "/api/devices/" + encodeURIComponent(id) + "/contacts").catch(function () { return []; })
    ]).then(function (res) {
      var list = (res[0] || []).map(function (g) { return { kind: "group", jid: g.jid, name: g.name || g.jid, participants: g.participants }; })
        .concat((res[1] || []).map(function (c) { return { kind: "contact", jid: c.jid, name: c.name || c.phone || c.jid, phone: c.phone }; }));
      S.targets[id] = list;
      done(list);
      if (!list.length) W.toast("Belum ada grup/kontak tersinkron. Jalankan Sinkronkan di halaman Perangkat.", "warn");
    });
  }

  /* The clean name of a synced entry. The option label carries the participant
     count in brackets, which is useful while choosing and wrong to store — a
     group really called "Ops (24)" would otherwise be indistinguishable from
     one that merely has 24 members today. */
  function syncedName(deviceSel, jid) {
    var cache = S.targets[deviceSel.value] || [];
    for (var i = 0; i < cache.length; i++) if (cache[i].jid === jid) return cache[i].name;
    return "";
  }

  /* --- single target (Laporan Terjadwal) ------------------------------- */

  function targetPicker(deviceSel, opts) {
    opts = opts || {};
    var sel = el("select.select", { "aria-label": "Target penerima", "data-search": "" });
    var manual = el("input.input", { type: "text", placeholder: "628123456789 atau 1203…@g.us", hidden: true, "aria-label": "JID atau nomor tujuan" });
    var toggle = el("button.btn.btn-sm.btn-ghost", { type: "button", text: "Isi manual" });
    var state = { jid: opts.jid || "", name: opts.name || "" };

    function fill(list) {
      fillOptions(sel, list, "— pilih target —", state);
      sel.value = state.jid || "";
    }
    function reload() { loadOptions(deviceSel, sel, fill); }

    sel.addEventListener("change", function () {
      state.jid = sel.value;
      state.name = sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].text : "";
    });
    manual.addEventListener("input", function () { state.jid = manual.value.trim(); state.name = state.jid; });
    toggle.addEventListener("click", function () {
      var on = manual.hidden;
      manual.hidden = !on; sel.hidden = on;
      toggle.textContent = on ? "Pilih dari daftar" : "Isi manual";
      if (on) { manual.value = state.jid; manual.focus(); } else reload();
    });
    deviceSel.addEventListener("change", function () { state.jid = ""; reload(); });
    if (opts.groupsOnly) sel.setAttribute("data-groups-only", "true");
    reload();

    return {
      node: el("div.field", null, [
        el("div.row-between", null, [el("span.label", { text: opts.label || "Target" }), toggle]),
        sel, manual,
        el("p.field-hint", { text: "Daftar diambil dari sinkronisasi perangkat." })
      ]),
      value: function () { return state; }
    };
  }

  /* --- several targets (Pesan Terjadwal) -------------------------------- */

  /* Mirrors store.MaxScheduleTargets. The server rejects anything above it;
     stopping here as well means the operator finds out on the 51st click
     rather than after filling in the whole form and pressing Simpan. */
  var MAX_TARGETS = 50;

  /* The operator is choosing a list, not "a main one plus extras". Nothing
     here marks the first chip, nothing reorders, and the chips are in the
     order they were added. That targets[0] is mirrored into target_jid for
     every reader written before this existed is the API's business. */
  function targetsPicker(deviceSel, opts) {
    opts = opts || {};
    var chosen = (opts.targets || []).map(function (t) {
      return { jid: String(t.jid || "").trim(), name: String(t.name || "").trim() };
    }).filter(function (t) { return !!t.jid; });

    var sel = el("select.select", { "aria-label": "Tambah tujuan", "data-search": "" });
    var manual = el("input.input", {
      type: "text", placeholder: "628123456789 atau 1203…@g.us", hidden: true,
      "aria-label": "JID atau nomor tujuan"
    });
    var addManual = el("button.btn.btn-sm", { type: "button", text: "Tambah", hidden: true });
    var toggle = el("button.btn.btn-sm.btn-ghost", { type: "button", text: "Isi manual" });
    /* role=status so a chip added or removed is announced; the chips
       themselves are plain list items with a remove button each. */
    var count = el("p.field-hint", { role: "status", "aria-live": "polite" });
    var list = el("ul.target-chips", { "aria-label": "Tujuan terpilih" });

    function draw() {
      list.textContent = "";
      chosen.forEach(function (t, i) {
        /* A bare glyph rather than W.icon(): el()'s `html` is innerHTML, and
           nothing in this cell needs it. The accessible name carries the
           target, so the glyph is hidden from the reading order. */
        var x = el("button.target-chip-x", {
          type: "button", "aria-label": "Hapus " + (t.name || t.jid) + " dari daftar tujuan",
          "data-tip": "Hapus"
        }, [el("span", { "aria-hidden": "true", text: "×" })]);
        x.addEventListener("click", function () { chosen.splice(i, 1); draw(); });
        list.appendChild(el("li.target-chip", {
          title: t.name && t.name !== t.jid ? t.name + " · " + t.jid : t.jid
        }, [el("span.target-chip-name", { text: t.name || t.jid }), x]));
      });
      list.hidden = !chosen.length;
      count.textContent = chosen.length
        ? W.fmtNum(chosen.length) + " tujuan dipilih" +
          (chosen.length >= MAX_TARGETS ? " · sudah mencapai batas " + MAX_TARGETS : "")
        : "Belum ada tujuan. Pilih dari daftar di atas untuk menambahkan.";
    }

    function add(jid, name) {
      jid = String(jid || "").trim();
      if (!jid) return false;
      if (chosen.some(function (t) { return t.jid === jid; })) {
        // The server collapses duplicates anyway; saying so here keeps the
        // click from looking like it did nothing.
        W.toast("Tujuan itu sudah ada di daftar.", "warn");
        return false;
      }
      if (chosen.length >= MAX_TARGETS) {
        W.toast("Maksimal " + MAX_TARGETS + " tujuan per jadwal.", "warn");
        return false;
      }
      chosen.push({ jid: jid, name: String(name || "").trim() || jid });
      draw();
      return true;
    }

    function fill(options) {
      fillOptions(sel, options, "— tambah tujuan —", null);
      sel.value = "";
    }
    function reload() { loadOptions(deviceSel, sel, fill); }

    /* Picking adds straight away and resets the select: one choice is one
       target, and the chip that appears is the confirmation. */
    sel.addEventListener("change", function () {
      var jid = sel.value;
      if (!jid) return;
      var opt = sel.options[sel.selectedIndex];
      add(jid, syncedName(deviceSel, jid) || (opt ? opt.text : ""));
      sel.value = "";
      if (W.select) W.select.refresh(sel);
    });

    function addTyped() {
      if (add(manual.value, manual.value)) manual.value = "";
      manual.focus();
    }
    addManual.addEventListener("click", addTyped);
    manual.addEventListener("keydown", function (e) {
      // Enter inside a modal would otherwise do nothing at all here.
      if (e.key === "Enter") { e.preventDefault(); addTyped(); }
    });
    toggle.addEventListener("click", function () {
      var on = manual.hidden;
      manual.hidden = !on; addManual.hidden = !on; sel.hidden = on;
      toggle.textContent = on ? "Pilih dari daftar" : "Isi manual";
      if (on) manual.focus(); else reload();
    });
    /* Another device means another account: the JIDs already chosen belong to
       a contact list this device has never seen, so keeping them would queue
       a run that silently fails. */
    deviceSel.addEventListener("change", function () {
      if (chosen.length) {
        chosen = [];
        draw();
        W.toast("Daftar tujuan dikosongkan karena perangkat berganti.", "warn");
      }
      reload();
    });
    reload();
    draw();

    return {
      node: el("div.field", null, [
        el("div.row-between", null, [
          el("span.label", { text: opts.label || "Tujuan penerima" }), toggle
        ]),
        el("div.target-add", null, [sel, manual, addManual]),
        list, count,
        el("p.field-hint", { text: "Daftar diambil dari sinkronisasi perangkat. Pesan dikirim ke setiap tujuan satu per satu." })
      ]),
      value: function () { return chosen.slice(); }
    };
  }

  function deviceSelect(current) {
    var sel = el("select.select", { "aria-label": "Perangkat pengirim", "data-search": "" });
    S.devices.forEach(function (d) { sel.appendChild(el("option", { value: d.id, text: d.name || d.id })); });
    if (!S.devices.length) sel.appendChild(el("option", { value: "", text: "Belum ada perangkat" }));
    if (current) sel.value = current;
    return sel;
  }

  /* -------------------------------------------------------- modal: msg   */

  function localInput(v) {
    var d = v ? new Date(v) : new Date(Date.now() + 3600000);
    if (isNaN(d.getTime())) d = new Date();
    return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate()) +
      "T" + pad(d.getHours()) + ":" + pad(d.getMinutes());
  }

  function scheduleModal(s) {
    s = s || {};
    var isEdit = !!s.id;
    var name = el("input.input", { type: "text", value: s.name || "", placeholder: "Pengumuman harian", autofocus: true });
    var dev = deviceSelect(s.device_id);
    var picker = targetsPicker(dev, { targets: targetList(s), label: "Tujuan penerima" });
    var msg = el("textarea.textarea", { rows: "5", placeholder: "Isi pesan yang akan dikirim…", text: s.message || "" });

    /* Text or Cacti graph. The graph kind adds a source URL and turns the
       message box into the image caption; everything else — target, mode,
       status — behaves identically, so only those two things move. */
    var kindText = el("input", { type: "radio", name: "schedKind", value: "text",
      checked: s.kind !== "graph" && s.kind !== "report" ? true : null });
    var kindGraph = el("input", { type: "radio", name: "schedKind", value: "graph", checked: s.kind === "graph" ? true : null });
    var kindReport = el("input", { type: "radio", name: "schedKind", value: "report", checked: s.kind === "report" ? true : null });
    /* Only the graph id and the time window ever differ between graph
       schedules; the server address is configured once in Pengaturan › Cacti.
       Schedules made before that still carry a whole pasted URL, so those keep
       it — shown read-only, converted only when the operator asks, never
       silently dropped and never retyped. */
    var base = cactiBase();
    var legacyURL = s.kind === "graph" && !String(s.graph_id || "").trim()
      ? String(s.source_url || "").trim() : "";
    var useLegacy = !!legacyURL;

    var graphId = el("input.input.mono", {
      type: "text", inputmode: "numeric", value: s.graph_id || "", placeholder: "2570",
      "aria-label": "ID grafik"
    });
    var graphRange = el("select.select", { "aria-label": "Rentang waktu grafik" },
      W.cacti.RANGES.map(function (r) { return el("option", { value: String(r[0]), text: r[1] }); }));
    /* A window saved through the API need not be one of the five offered. It
       still has to appear, or re-saving an untouched schedule would quietly
       rewrite its range to the default. */
    var storedRange = Number(s.graph_range) || 0;
    if (storedRange > 0 && !W.cacti.RANGES.some(function (r) { return r[0] === storedRange; })) {
      graphRange.appendChild(el("option", { value: String(storedRange), text: W.cacti.rangeLabel(storedRange) }));
    }
    graphRange.value = String(storedRange || W.cacti.DEFAULT_RANGE);

    var graphPreview = el("p.field-hint.wrap-any");
    var idBox = el("div.form-grid", null, [
      el("div.field", null, [
        el("label", { text: "ID grafik" }), graphId,
        el("p.field-hint", { text: "Buka grafiknya di Cacti, lalu baca angka id= (atau local_graph_id=) " +
          "pada alamat di bilah browser — angkanya sama. Isi angkanya saja, bukan alamatnya." })
      ]),
      el("div.field", null, [
        el("label", { text: "Rentang waktu" }), graphRange,
        el("p.field-hint", { text: "Dihitung mundur dari saat jadwal berjalan, jadi gambarnya selalu terbaru." })
      ])
    ]);

    var legacyField = el("input.input.mono", {
      type: "text", value: legacyURL, readonly: true, "aria-label": "URL grafik jadwal lama"
    });
    var convert = el("button.btn.btn-sm", { type: "button", text: "Ubah ke ID grafik" });
    convert.addEventListener("click", function () {
      var got = W.cacti.fromURL(legacyURL);
      if (got.id) graphId.value = got.id;
      if (got.range > 0) {
        var has = qsa("option", graphRange).some(function (o) { return o.value === String(got.range); });
        if (!has) graphRange.appendChild(el("option", { value: String(got.range), text: W.cacti.rangeLabel(got.range) }));
        graphRange.value = String(got.range);
        if (W.select) W.select.refresh(graphRange);
      }
      useLegacy = false;
      syncGraph();
      if (!got.id) {
        W.toast("ID grafik tidak terbaca dari URL lama — isi manual.", "warn");
        graphId.focus();
      }
    });
    var legacyBox = el("div.field", null, [
      el("label", { text: "URL grafik (jadwal lama)" }), legacyField,
      el("div.row.wrap", null, [convert]),
      el("p.field-hint", { text: "Jadwal ini dibuat sebelum ada ID grafik dan tetap berjalan apa adanya. " +
        "Ubah ke ID grafik agar alamat servernya ikut Pengaturan › Cacti kalau Cacti suatu saat pindah." })
    ]);

    var graphBox = el("div.stack", null, [legacyBox, idBox, graphPreview]);

    /* The resolved address is spelled out before saving: a wrong base URL is
       otherwise invisible until the first run quietly delivers nothing. */
    function syncGraph() {
      graphBox.hidden = !kindGraph.checked;
      legacyBox.hidden = !useLegacy;
      idBox.hidden = useLegacy;
      graphPreview.hidden = useLegacy;
      if (!kindGraph.checked || useLegacy) return;
      var id = graphId.value.trim();
      if (!base) {
        graphPreview.textContent = "Alamat server Cacti belum diisi. Buka Pengaturan › Cacti lebih dulu, " +
          "jadwal ini belum punya alamat untuk mengambil gambarnya.";
        return;
      }
      if (!/^\d+$/.test(id)) {
        graphPreview.textContent = "Akan mengambil dari " + base + " setelah ID grafik diisi.";
        return;
      }
      graphPreview.textContent = "Akan mengambil: " +
        W.cacti.url(base, id, Number(graphRange.value) || W.cacti.DEFAULT_RANGE);
    }
    graphId.addEventListener("input", syncGraph);
    graphRange.addEventListener("change", syncGraph);
    /* The report kind needs exactly two things the other kinds do not: how far
       back the PDF reaches, and which problems it lists. Everything else —
       destinations, mode, status — behaves identically. */
    var reportDays = el("select.select", { "aria-label": "Rentang laporan" },
      REPORT_DAYS.map(function (r) { return el("option", { value: String(r[0]), text: r[1] }); }));
    var storedDays = Number(s.report_days) || 0;
    if (!REPORT_DAYS.some(function (r) { return r[0] === storedDays; })) {
      reportDays.appendChild(el("option", { value: String(storedDays), text: reportDaysLabel(storedDays) }));
    }
    reportDays.value = String(storedDays);
    var reportStatus = el("select.select", { "aria-label": "Status kendala" },
      REPORT_STATUS.map(function (r) { return el("option", { value: r[0], text: r[1] }); }));
    reportStatus.value = String(s.report_status || "");
    var reportPreview = el("p.field-hint");
    var reportBox = el("div.stack", null, [
      el("div.form-grid", null, [
        el("div.field", null, [
          el("label", { text: "Rentang laporan" }), reportDays,
          el("p.field-hint", { text: "Dihitung penuh per hari sampai tengah malam terakhir, " +
            "jadi jadwal pagi melaporkan hari sebelumnya secara utuh. \"Hari ini\" berarti sejak tengah malam sampai jam kirim." })
        ]),
        el("div.field", null, [
          el("label", { text: "Status kendala" }), reportStatus,
          el("p.field-hint", { text: "Menyaring daftar kendala di dalam PDF. Angka ringkasannya tetap seluruh periode." })
        ])
      ]),
      reportPreview
    ]);
    function syncReport() {
      reportBox.hidden = !kindReport.checked;
      if (!kindReport.checked) return;
      reportPreview.textContent = "Akan mengirim PDF \"Laporan Chat\" (" +
        reportDaysLabel(reportDays.value) + ", " + reportStatusLabel(reportStatus.value) +
        ") sebagai dokumen ke setiap tujuan. Isinya sama dengan halaman Laporan Chat di dashboard.";
    }
    reportDays.addEventListener("change", syncReport);
    reportStatus.addEventListener("change", syncReport);

    var msgLabel = el("label", { text: "Pesan" });
    var msgHint = el("p.field-hint");
    var kindBox = el("fieldset.field", null, [
      el("legend.label", { text: "Jenis kiriman" }),
      el("div.row.wrap", null, [
        el("label.check", null, [kindText, el("span", { text: "Pesan teks" })]),
        el("label.check", null, [kindGraph, el("span", { text: "Grafik Cacti" })]),
        el("label.check", null, [kindReport, el("span", { text: "Laporan chat (PDF)" })])
      ])
    ]);

    var PLACEHOLDERS = "Placeholder {{date}}, {{time}} dan {{name}} diganti otomatis saat dikirim.";
    function syncKind() {
      var graph = kindGraph.checked, report = kindReport.checked;
      syncGraph();
      syncReport();
      msgLabel.textContent = graph || report ? "Caption" : "Pesan";
      msg.placeholder = graph ? "Teks pendamping gambar grafik…"
        : report ? "Teks pendamping berkas laporan…" : "Isi pesan yang akan dikirim…";
      msgHint.textContent = (graph
        ? "Caption dikirim bersama gambar grafik, boleh dikosongkan. "
        : report
          ? "Caption dikirim bersama berkas PDF, boleh dikosongkan. "
          : "Pesan dikirim apa adanya, tanpa pemrosesan AI. ") + PLACEHOLDERS;
    }
    kindText.addEventListener("change", syncKind);
    kindGraph.addEventListener("change", syncKind);
    kindReport.addEventListener("change", syncKind);

    var modeOnce = el("input", { type: "radio", name: "schedMode", value: "once", checked: s.mode !== "cron" ? true : null });
    var modeCron = el("input", { type: "radio", name: "schedMode", value: "cron", checked: s.mode === "cron" ? true : null });
    var runAt = el("input.input", { type: "datetime-local", value: localInput(s.run_at) });
    var cronBuild = cronBuilder(s.cron_expr || "0 9 * * *");

    var onceBox = el("div.field", null, [el("label", { text: "Waktu kirim" }), runAt]);
    var cronBox = el("div.field", null, [el("label", { text: "Jadwal berulang" }), cronBuild.node]);
    function sync() { var once = modeOnce.checked; onceBox.hidden = !once; cronBox.hidden = once; }
    modeOnce.addEventListener("change", sync); modeCron.addEventListener("change", sync);

    var status = el("select.select", null, [
      el("option", { value: "active", text: "Aktif" }),
      el("option", { value: "paused", text: "Dijeda" })
    ]);
    status.value = s.status === "paused" ? "paused" : "active";

    var body = el("div.stack", null, [
      el("div.form-grid", null, [
        el("div.field", null, [el("label", { text: "Nama jadwal" }), name]),
        el("div.field", null, [el("label", { text: "Perangkat" }), dev])
      ]),
      picker.node,
      kindBox, graphBox, reportBox,
      el("div.field", null, [msgLabel, msg, msgHint]),
      el("fieldset.field", null, [
        el("legend.label", { text: "Mode pengiriman" }),
        el("div.row.wrap", null, [
          el("label.check", null, [modeOnce, el("span", { text: "Sekali jalan" })]),
          el("label.check", null, [modeCron, el("span", { text: "Berulang (cron)" })])
        ])
      ]),
      onceBox, cronBox,
      el("div.field", null, [el("label", { text: "Status" }), status])
    ]);
    sync();
    syncKind();

    var save = el("button.btn.btn-primary", { type: "button", text: isEdit ? "Simpan perubahan" : "Buat jadwal" });
    save.addEventListener("click", function () {
      var targets = picker.value();
      if (!name.value.trim()) { W.toast("Nama jadwal wajib diisi.", "warn"); name.focus(); return; }
      if (!targets.length) { W.toast("Pilih minimal satu tujuan penerima.", "warn"); return; }
      var kind = kindGraph.checked ? "graph" : kindReport.checked ? "report" : "text";
      var gid = graphId.value.trim();
      var grange = Number(graphRange.value) || W.cacti.DEFAULT_RANGE;
      /* A text schedule with no text would send an empty bubble, so it is
         required. A graph carries its own content and the caption is genuinely
         optional — the server has always allowed an empty one, and demanding
         it here made a captionless graph schedule impossible to re-save. */
      if (kind === "text" && !msg.value.trim()) {
        W.toast("Isi pesan tidak boleh kosong.", "warn");
        msg.focus(); return;
      }
      // A legacy schedule keeps its URL untouched; everything else needs an id.
      if (kind === "graph" && !useLegacy && !/^\d+$/.test(gid)) {
        W.toast(gid ? "ID grafik harus berupa angka saja, misalnya 2570."
          : "ID grafik wajib diisi untuk jadwal grafik.", "warn");
        graphId.focus(); return;
      }
      var mode = modeOnce.checked ? "once" : "cron";
      var cronExpr = cronBuild.value();
      if (mode === "cron" && cronExpr.split(/\s+/).length !== 5) {
        W.toast("Jadwal berulang belum lengkap — periksa frekuensi dan jamnya.", "warn"); return;
      }
      var payload = {
        device_id: dev.value, name: name.value.trim(),
        /* targets is the whole list; target_jid/target_name ride along as the
           first of it so a server that has not been updated yet still stores
           a working schedule rather than one with no destination. The server
           recomputes the pair from targets anyway. */
        targets: targets,
        target_jid: targets[0].jid, target_name: targets[0].name || targets[0].jid,
        message: msg.value, mode: mode,
        run_at: mode === "once" ? new Date(runAt.value).toISOString() : null,
        cron_expr: mode === "cron" ? cronExpr : "",
        status: status.value,
        kind: kind,
        source_url: kind === "graph" && useLegacy ? legacyURL : "",
        graph_id: kind === "graph" && !useLegacy ? gid : "",
        graph_range: kind === "graph" && !useLegacy ? grange : 0,
        report_days: kind === "report" ? Number(reportDays.value) || 0 : 0,
        report_status: kind === "report" ? reportStatus.value : ""
      };
      var undo = W.busy(save, "Menyimpan");
      W.api(isEdit ? "PATCH" : "POST", isEdit ? "/api/schedules/" + s.id : "/api/schedules", payload)
        .then(function () { W.modal.close(); W.toast(isEdit ? "Jadwal diperbarui." : "Jadwal dibuat.", "success"); return load(); })
        .catch(function (e) { W.toast(e.message, "error"); }).then(undo);
    });

    W.modal.open({
      title: isEdit ? "Ubah pesan terjadwal" : "Pesan terjadwal baru", size: "wide", body: body,
      footer: [el("button.btn", { type: "button", "data-modal-dismiss": true, text: "Batal" }), save]
    });
  }

  /* -------------------------------------------------------- modal: job   */

  function jobModal(j) {
    j = j || {};
    var isEdit = !!j.id;
    var name = el("input.input", { type: "text", value: j.name || "", placeholder: "Laporan harian tim ops", autofocus: true });
    var dev = deviceSelect(j.device_id);
    var picker = targetPicker(dev, { jid: j.chat_jid, name: j.chat_name, label: "Grup target", groupsOnly: true });
    var cronBuild = cronBuilder(j.cron_expr || "0 17 * * *");
    var hours = el("input.input", { type: "number", min: "1", max: "720", value: String(j.window_hours || 24) });
    var prompt = el("textarea.textarea", { rows: "4", placeholder: "Contoh: soroti keputusan rapat dan tugas yang belum selesai.", text: j.prompt || "" });
    var deliver = el("select.select", null, [
      el("option", { value: "dashboard", text: "Dashboard saja" }),
      el("option", { value: "whatsapp", text: "Kirim ke WhatsApp" }),
      el("option", { value: "both", text: "Dashboard + WhatsApp" })
    ]);
    deliver.value = j.deliver_mode || "dashboard";
    var deliverJid = el("input.input", { type: "text", value: j.deliver_jid || "", placeholder: "628123456789 atau 1203…@g.us" });
    var deliverBox = el("div.field", null, [el("label", { text: "Tujuan pengiriman" }), deliverJid,
      el("p.field-hint", { text: "Kosongkan untuk mengirim kembali ke grup yang sama." })]);
    function syncDeliver() { deliverBox.hidden = deliver.value === "dashboard"; }
    deliver.addEventListener("change", syncDeliver); syncDeliver();

    var enabled = el("input", { type: "checkbox", checked: j.enabled === false ? null : true });

    var body = el("div.stack", null, [
      el("div.form-grid", null, [
        el("div.field", null, [el("label", { text: "Nama laporan" }), name]),
        el("div.field", null, [el("label", { text: "Perangkat" }), dev])
      ]),
      picker.node,
      el("div.field", null, [el("label", { text: "Jadwal pembuatan laporan" }), cronBuild.node]),
      el("div.field", null, [el("label", { text: "Rentang jam yang diringkas" }), hours,
        el("p.field-hint", { text: "Berapa jam ke belakang dari waktu laporan dibuat." })]),
      el("div.field", null, [el("label", { text: "Prompt tambahan" }), prompt]),
      el("div.form-grid", null, [
        el("div.field", null, [el("label", { text: "Kirim ke" }), deliver]),
        deliverBox
      ]),
      el("label.switch", null, [enabled, el("span.switch-track"), el("span.switch-label", { text: "Aktifkan laporan ini" })])
    ]);

    var save = el("button.btn.btn-primary", { type: "button", text: isEdit ? "Simpan perubahan" : "Buat laporan terjadwal" });
    save.addEventListener("click", function () {
      var t = picker.value();
      if (!name.value.trim()) { W.toast("Nama laporan wajib diisi.", "warn"); name.focus(); return; }
      if (!t.jid) { W.toast("Pilih grup target terlebih dahulu.", "warn"); return; }
      var cronExpr = cronBuild.value();
      if (cronExpr.split(/\s+/).length !== 5) { W.toast("Jadwal belum lengkap — periksa frekuensi dan jamnya.", "warn"); return; }
      var payload = {
        device_id: dev.value, name: name.value.trim(), chat_jid: t.jid, chat_name: t.name || t.jid,
        cron_expr: cronExpr, window_hours: Number(hours.value) || 24,
        prompt: prompt.value, deliver_mode: deliver.value,
        deliver_jid: deliver.value === "dashboard" ? "" : deliverJid.value.trim(),
        enabled: enabled.checked
      };
      var undo = W.busy(save, "Menyimpan");
      W.api(isEdit ? "PATCH" : "POST", isEdit ? "/api/report-jobs/" + j.id : "/api/report-jobs", payload)
        .then(function () { W.modal.close(); W.toast(isEdit ? "Laporan diperbarui." : "Laporan terjadwal dibuat.", "success"); return load(); })
        .catch(function (e) { W.toast(e.message, "error"); }).then(undo);
    });

    W.modal.open({
      title: isEdit ? "Ubah laporan terjadwal" : "Laporan terjadwal baru", size: "wide", body: body,
      footer: [el("button.btn", { type: "button", "data-modal-dismiss": true, text: "Batal" }), save]
    });
  }

  /* --------------------------------------------------------------- boot  */

  function load() {
    return Promise.all([
      W.api("GET", "/api/devices").catch(function () { return []; }),
      W.api("GET", "/api/schedules"),
      W.api("GET", "/api/report-jobs")
    ]).then(function (res) {
      S.devices = res[0] || []; S.schedules = res[1] || []; S.jobs = res[2] || [];
      renderSchedules(); renderJobs();
    }).catch(function (err) {
      W.toast(err.message, "error");
      var h = qs("[data-schedules]"); h.textContent = ""; h.appendChild(W.errorState(err.message, load));
    });
  }

  qsa("[data-tab]").forEach(function (t) {
    t.addEventListener("click", function () {
      qsa("[data-tab]").forEach(function (x) { x.setAttribute("aria-selected", x === t ? "true" : "false"); });
      qsa("[data-panel]").forEach(function (p) { p.hidden = p.dataset.panel !== t.dataset.tab; });
    });
  });
  qs("[data-new-schedule]").addEventListener("click", function () { scheduleModal(null); });
  qs("[data-new-job]").addEventListener("click", function () { jobModal(null); });
  qs("[data-reload]").addEventListener("click", function (e) { var u = W.busy(e.currentTarget, "Memuat"); load().then(u); });

  W.onEvent("schedule", function (p) {
    if (p && p.error) W.toast("Jadwal " + (p.name || p.id) + " gagal: " + p.error, "error");
    load();
  });

  load();
})();

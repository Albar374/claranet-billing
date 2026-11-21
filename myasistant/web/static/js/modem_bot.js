/* MyAsistant — Bot modem: profiles, run a check, read the result, history. */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "modem_bot") return;
  var W = window.WA, el = W.el, qs = W.qs;
  var admin = W.role === "admin";
  var S = { profiles: [], checks: [], status: null };

  function dash(v) { return v && String(v).trim() ? String(v) : "—"; }
  function badge(t, c) { return el("span.badge." + (c || "badge-outline"), { text: t }); }

  /* ---- status banner ---- */
  W.api("GET", "/api/modem/status").then(function (st) {
    S.status = st;
    var b = qs("[data-bot-mode]");
    if (st.browser) { b.textContent = "Mode browser siap"; b.className = "badge badge-success"; }
    else {
      b.textContent = "Mode HTTP saja"; b.className = "badge badge-warning";
      var w = qs("[data-bot-warning]");
      qs("[data-bot-warning-text]").textContent = "Google Chrome belum terpasang di server, jadi bot hanya bisa masuk ke modem dengan form login biasa. Login modem yang memakai JavaScript (ZTE, Huawei, Fiberhome) butuh Chrome. Pasang: sudo apt-get install -y ./google-chrome-stable_current_amd64.deb lalu restart layanan.";
      w.hidden = false;
      var sel = qs("#mbMode"); sel.value = "http";
    }
    if (!st.ai) W.toast("AI belum dikonfigurasi: hasil tetap tersimpan sebagai teks halaman tanpa ringkasan.", "warn");
  }).catch(function () {});

  /* ---- profiles ---- */
  function iconBtn(ico, label, fn, extra) {
    var b = el("button.btn-icon.btn-icon-sm" + (extra ? "." + extra : ""), { type: "button", "aria-label": label, "data-tip": label, html: W.icon(ico) });
    b.addEventListener("click", function (e) { e.stopPropagation(); fn(b); });
    return b;
  }
  var profileView = W.tableView({
    host: qs("[data-profiles]"), label: "profil modem",
    columns: ["Profil", "Login", "Alamat & halaman", "Catatan", ["Aksi", "right"]],
    row: function (p) {
      var actions = el("td.actions");
      if (admin) {
        actions.appendChild(iconBtn("edit", "Ubah", function () { profileEditor(p); }));
        actions.appendChild(iconBtn("trash", "Hapus", function () { removeProfile(p); }, "btn-icon-danger"));
      }
      return el("tr", null, [
        el("td", null, [el("div.cell-main", { text: p.name + (p.is_default ? " (default)" : "") }), el("div.cell-sub", { text: p.vendor || "—" })]),
        el("td", null, [el("div.mono.small", { text: p.username || "—" }), el("div.cell-sub.mono", { text: admin ? (p.password ? "••••••" : "(tanpa sandi)") : "tersembunyi" })]),
        el("td", null, [el("div.cell-sub.mono", { text: p.scheme + "://IP" + (p.port && p.port !== 80 && p.port !== 443 ? ":" + p.port : "") + p.login_path }),
          el("div.cell-sub.trunc", { text: (p.status_paths || []).length ? "Status: " + p.status_paths.join(", ") : "Hanya halaman setelah login", title: (p.status_paths || []).join(", ") })]),
        el("td", null, [el("div.cell-sub.trunc", { text: p.notes || p.hint || "—", title: (p.notes || "") + " " + (p.hint || "") })]),
        actions
      ]);
    },
    text: function (p) { return [p.name, p.vendor, p.username, p.login_path, (p.status_paths || []).join(" "), p.notes, p.hint]; },
    empty: { title: "Belum ada profil modem", text: "Tambahkan contoh modem (merek/model) beserta username dan password-nya." },
    onRender: function (info) { qs("[data-profile-count]").textContent = W.fmtNum(info.matched); }
  });

  function loadProfiles() {
    return W.api("GET", "/api/modem/profiles").then(function (rows) {
      S.profiles = Array.isArray(rows) ? rows : [];
      profileView.setItems(S.profiles);
      [qs("#mbProfile"), qs("#mwProfile")].forEach(function (sel) {
        if (!sel) return;
        sel.textContent = "";
        if (!S.profiles.length) sel.appendChild(el("option", { value: "", text: "Belum ada profil" }));
        /* Only the read form offers detection: changing WiFi writes to the
           modem, and trying several logins to work out which box it is before
           writing is not something to do by accident. */
        else if (sel.id === "mbProfile") {
          sel.appendChild(el("option", { value: "0", text: "Deteksi otomatis (coba profil yang cocok)" }));
        }
        S.profiles.forEach(function (p) { sel.appendChild(el("option", { value: String(p.id), text: p.name + (p.is_default ? " (default)" : "") + (sel.id === "mwProfile" && !p.wifi_path ? " \u2014 tanpa halaman WiFi" : "") })); });
      });
    }).catch(function (e) { W.toast(e.message, "error"); });
  }

  function field(label, input, hint) { return el("div.field", null, [el("label", { text: label }), input, hint ? el("p.field-hint", { text: hint }) : null]); }

  function profileEditor(p) {
    p = p || {}; var isEdit = !!p.id;
    var in_ = {
      name: el("input.input", { type: "text", value: p.name || "", placeholder: "ZTE F609, Huawei HG8245H, Fiberhome HG6243C…" }),
      vendor: el("input.input", { type: "text", value: p.vendor || "", placeholder: "Merek" }),
      username: el("input.input.mono", { type: "text", value: p.username || "", placeholder: "admin" }),
      password: el("input.input.mono", { type: "password", value: "", placeholder: isEdit ? "(biarkan kosong bila tidak diubah)" : "password", autocomplete: "new-password" }),
      scheme: (function () { var s = el("select.select", null, [el("option", { value: "http", text: "http" }), el("option", { value: "https", text: "https" })]); s.value = p.scheme || "http"; return s; })(),
      port: el("input.input", { type: "number", value: String(p.port || 80), min: "1", max: "65535" }),
      login_path: el("input.input.mono", { type: "text", value: p.login_path || "/", placeholder: "/" }),
      user_selector: el("input.input.mono", { type: "text", value: p.user_selector || "", placeholder: "#Frm_Username (opsional)" }),
      pass_selector: el("input.input.mono", { type: "text", value: p.pass_selector || "", placeholder: "#Frm_Password (opsional)" }),
      submit_selector: el("input.input.mono", { type: "text", value: p.submit_selector || "", placeholder: "#LoginId (opsional)" }),
      status_paths_text: el("input.input.mono", { type: "text", value: (p.status_paths || []).join(", "), placeholder: "/status.html, /getpage.gch?pid=1002 (opsional, pisahkan koma)" }),
      network_path: el("input.input.mono", { type: "text", value: p.network_path || "", placeholder: "/net_wan.html (halaman menu Network)" }),
      wifi_path: el("input.input.mono", { type: "text", value: p.wifi_path || "", placeholder: "/wlan_basic.html (halaman pengaturan WiFi)" }),
      wifi_ssid_selector: el("input.input.mono", { type: "text", value: p.wifi_ssid_selector || "", placeholder: "#ESSID (opsional)" }),
      wifi_pass_selector: el("input.input.mono", { type: "text", value: p.wifi_pass_selector || "", placeholder: "#KeyPassphrase (opsional)" }),
      wifi_save_selector: el("input.input.mono", { type: "text", value: p.wifi_save_selector || "", placeholder: "#Btn_apply (opsional)" }),
      hint: el("textarea.input", { rows: 2, placeholder: "Petunjuk untuk AI membaca halaman modem ini, mis. \"redaman ada di baris Rx Optical Power\"" }),
      notes: el("textarea.input", { rows: 2, placeholder: "Catatan operator" }),
      is_default: el("input", { type: "checkbox" })
    };
    in_.hint.value = p.hint || ""; in_.notes.value = p.notes || ""; in_.is_default.checked = !!p.is_default;
    var body = el("div.stack", null, [
      el("div.form-grid", null, [field("Nama / model", in_.name), field("Merek", in_.vendor)]),
      el("div.form-grid", null, [field("Username", in_.username), field("Password", in_.password)]),
      el("div.form-grid", null, [field("Skema", in_.scheme), field("Port", in_.port), field("Path login", in_.login_path)]),
      el("details", null, [el("summary.small", { text: "Pengaturan lanjutan (selector form dan halaman status)" }),
        el("div.stack.mt", null, [
          el("div.form-grid", null, [field("Selector username", in_.user_selector), field("Selector password", in_.pass_selector), field("Selector tombol login", in_.submit_selector)]),
          field("Halaman status setelah login", in_.status_paths_text, "Dibuka berurutan setelah login dan ikut dibaca. Kosongkan bila halaman utama sudah memuat status."),
          field("Path menu Network", in_.network_path, "Dibuka lebih dulu saat membaca konfigurasi, mis. /net_wan.html. " +
            "Isi kalau menu Network modem ini dibuka lewat JavaScript sehingga tidak ketemu sendiri oleh bot."),
          field("Petunjuk untuk AI", in_.hint)
        ])]),
      el("details", null, [el("summary.small", { text: "Pengaturan WiFi (untuk fitur ubah nama/password)" }),
        el("div.stack.mt", null, [
          field("Path halaman WiFi", in_.wifi_path, "Wajib untuk mengubah WiFi. Halaman pengaturan WLAN pada modem ini, mis. /wlan_basic.html."),
          el("div.form-grid", null, [field("Selector nama WiFi", in_.wifi_ssid_selector), field("Selector password", in_.wifi_pass_selector), field("Selector tombol simpan", in_.wifi_save_selector)]),
          el("p.field-hint", { text: "Selector boleh kosong: bot mencari kolom yang namanya mengandung ssid / psk / key dan tombol Apply / Save / Simpan." })
        ])]),
      field("Catatan", in_.notes),
      el("div.field", null, [el("label.switch", null, [in_.is_default, el("span.switch-track"), el("span.switch-label", { text: "Jadikan profil default" })])])
    ]);
    var save = el("button.btn.btn-primary", { type: "button", text: isEdit ? "Simpan" : "Tambah" });
    save.addEventListener("click", function () {
      var payload = {};
      Object.keys(in_).forEach(function (k) { payload[k] = k === "is_default" ? in_[k].checked : k === "port" ? Number(in_[k].value) || 80 : in_[k].value; });
      if (!payload.name.trim()) { W.toast("Nama profil wajib diisi.", "warn"); in_.name.focus(); return; }
      var undo = W.busy(save, "Menyimpan");
      (isEdit ? W.api("PATCH", "/api/modem/profiles/" + p.id, payload) : W.api("POST", "/api/modem/profiles", payload))
        .then(function () { W.modal.close(); W.toast(isEdit ? "Profil disimpan." : "Profil ditambahkan.", "success"); return loadProfiles(); })
        .catch(function (e) { W.toast(e.message, "error"); }).then(undo);
    });
    W.modal.open({ title: isEdit ? "Ubah profil modem" : "Profil modem baru", size: "wide", body: body, footer: [el("button.btn", { type: "button", text: "Batal", "data-modal-dismiss": true }), save] });
  }
  function removeProfile(p) {
    W.confirmDialog("Hapus profil?", p.name + " akan dihapus. Riwayat pengecekan tetap tersimpan.", { danger: true, ok: "Hapus" })
      .then(function (yes) { if (!yes) return; return W.api("DELETE", "/api/modem/profiles/" + p.id).then(function () { W.toast("Dihapus.", "success"); return loadProfiles(); }); })
      .catch(function (e) { if (e) W.toast(e.message, "error"); });
  }
  var addBtn = qs("[data-new-profile]"); if (addBtn) addBtn.addEventListener("click", function () { profileEditor(null); });

  /* ---- result rendering ---- */
  var METRIC_LABEL = { ssid_before: "Nama WiFi sebelumnya", ssid_after: "Nama WiFi sekarang", merek_model: "Merek / model", status_wan: "Status WAN", wan_ip: "IP WAN", pon_status: "Status PON", onu_state: "Status ONU", gateway: "Gateway", dns: "DNS", rx_power: "Redaman (RX)", tx_power: "TX power", uptime: "Uptime", jumlah_perangkat: "Perangkat terhubung", ssid: "SSID", saran: "Saran" };
  function metricsList(m) {
    var dl = el("dl.info-list");
    var any = false;
    Object.keys(METRIC_LABEL).forEach(function (k) {
      var v = m && m[k]; if (v === undefined || v === null || String(v).trim() === "") return;
      any = true; dl.appendChild(el("div.info-row", null, [el("dt", { text: METRIC_LABEL[k] }), el("dd", { text: String(v) })]));
    });
    return any ? dl : el("p.dim.small", { text: "Tidak ada data terstruktur yang bisa dibaca." });
  }
  /* ---- configuration result ---- */
  function secret(v) {
    if (!v) return el("span.dim", { text: "—" });
    var shown = false;
    var txt = el("code.mono", { text: "••••••••" });
    var btn = el("button.btn-icon.btn-icon-sm", { type: "button", "aria-label": "Tampilkan", "data-tip": "Tampilkan / sembunyikan", html: W.icon("eye") });
    btn.addEventListener("click", function () { shown = !shown; txt.textContent = shown ? v : "••••••••"; btn.innerHTML = W.icon(shown ? "eye_off" : "eye"); });
    var copy = el("button.btn-icon.btn-icon-sm", { type: "button", "aria-label": "Salin", "data-tip": "Salin", html: W.icon("copy") });
    copy.addEventListener("click", function () { W.copyText(v); W.toast("Disalin.", "success"); });
    return el("span.row.gap-xs", null, [txt, btn, copy]);
  }
  function kv(dt, dd) { return el("div.info-row", null, [el("dt", { text: dt }), typeof dd === "string" ? el("dd", { text: dd || "—" }) : el("dd", null, [dd])]); }
  function srcTag(cfg, key) {
    var s = cfg.sumber && cfg.sumber[key];
    return s === "ai" ? el("span.badge.badge-outline.tiny", { text: "dibaca AI", title: "Nilai ini hasil pembacaan AI dari teks halaman, bukan dari isian form" }) : null;
  }
  function renderConfig(host, cfg, c) {
    cfg = cfg || {};
    var grid = el("div.grid.grid-2.mb-cfg");
    var wan = el("dl.info-list", null, [
      kv("Mode WAN", cfg.wan_mode), kv("Status WAN", cfg.wan_status), kv("IP WAN", cfg.wan_ip),
      kv("Username PPPoE", el("span.row.gap-xs", null, [el("code.mono", { text: cfg.pppoe_user || "—" }), srcTag(cfg, "pppoe_user")])),
      kv("Password PPPoE", secret(cfg.pppoe_pass))
    ]);
    var optic = el("dl.info-list", null, [kv("Status PON", cfg.pon_status), kv("Status ONU", cfg.onu_state), kv("Redaman di modem (RX)", cfg.rx_power), kv("TX power", cfg.tx_power)]);
    var dev = el("dl.info-list", null, [kv("Model", cfg.model), kv("Firmware", cfg.firmware), kv("Serial", cfg.serial), kv("Uptime", cfg.uptime), kv("IP LAN", cfg.lan_ip), kv("Gateway", cfg.gateway), kv("DNS", cfg.dns), kv("Rentang DHCP", cfg.dhcp_range), kv("MTU", cfg.mtu)]);
    grid.appendChild(el("div.card.card-flat", null, [el("h4", { text: "Internet (WAN / PPPoE)" }), wan]));
    grid.appendChild(el("div.card.card-flat", null, [el("h4", { text: "Optik" }), optic]));
    grid.appendChild(el("div.card.card-flat", null, [el("h4", { text: "Perangkat" }), dev]));
    var wifi = el("div.card.card-flat");
    wifi.appendChild(el("h4", { text: "WiFi" + (cfg.sumber && cfg.sumber.wifi === "ai" ? " (dibaca AI)" : "") }));
    if (cfg.wifi && cfg.wifi.length) {
      cfg.wifi.forEach(function (w) {
        wifi.appendChild(el("dl.info-list.mb-wifi", null, [
          kv("Band", w.band || "—"), kv("SSID", w.ssid), kv("Password", secret(w.password)),
          kv("Keamanan", w.security), kv("Channel", w.channel), kv("Aktif", w.enabled), kv("Disembunyikan", w.hidden)
        ]));
      });
    } else wifi.appendChild(el("p.dim.small", { text: "Pengaturan WiFi tidak terbaca. Isi “Path halaman WiFi” pada profil modem agar halamannya pasti dibuka." }));
    grid.appendChild(wifi);
    host.appendChild(grid);
    var cl = el("div.card.card-flat");
    cl.appendChild(el("h4", { text: "Perangkat terhubung (" + ((cfg.clients || []).length) + ")" + (cfg.sumber && cfg.sumber.clients === "ai" ? " · dibaca AI" : "") }));
    if (cfg.clients && cfg.clients.length) {
      var tb = el("table.table.table-compact", null, [el("thead", null, [el("tr", null, [el("th", { text: "Nama" }), el("th", { text: "MAC" }), el("th", { text: "IP" }), el("th", { text: "Antarmuka" })])])]);
      var tbody = el("tbody");
      cfg.clients.forEach(function (h) { tbody.appendChild(el("tr", null, [el("td", { text: h.name || "—" }), el("td.mono", { text: h.mac || "—" }), el("td.mono", { text: h.ip || "—" }), el("td", { text: h.iface || "—" })])); });
      tb.appendChild(tbody); cl.appendChild(el("div.table-wrap", null, [tb]));
    } else cl.appendChild(el("p.dim.small", { text: "Tidak ada daftar perangkat terhubung yang terbaca." }));
    host.appendChild(cl);
  }
  function renderShots(host, c, m) {
    var shots = (m && m.shots) || [];
    if (!shots.length) return;
    var pages = (m && m.pages) || [];
    var gal = el("div.mb-gallery");
    shots.forEach(function (_, i) {
      var pg = null; for (var k = 0; k < pages.length; k++) if (pages[k].shot === i) pg = pages[k];
      var a = el("a.mb-thumb", { href: "/api/modem/checks/" + c.id + "/shots/" + i, target: "_blank", rel: "noopener", title: pg ? (pg.title || pg.url) : "" }, [
        el("img", { src: "/api/modem/checks/" + c.id + "/shots/" + i, alt: pg ? (pg.title || pg.url) : "Halaman modem", loading: "lazy" }),
        el("span.tiny.trunc", { text: pg ? (pg.title || pg.url.replace(/^https?:\/\/[^/]+/, "")) : "Halaman " + (i + 1) })
      ]);
      gal.appendChild(a);
    });
    host.appendChild(el("details", { open: true }, [el("summary.small", { text: "Tangkapan layar halaman modem (" + shots.length + ")" }), gal]));
  }

  /* Which profiles were tried, and why each was next. Without this a failed
     detection reads as plain "login gagal" and the operator cannot tell
     whether the brand actually on the wall was ever attempted. */
  function renderAttempts(host, attempts) {
    if (!attempts || !attempts.length) return;
    var rows = attempts.filter(function (a) { return a.tried; });
    if (!rows.length) return;
    host.appendChild(el("p.small.dim", { text: "Profil yang dicoba:" }));
    var box = el("div.stack-sm");
    rows.forEach(function (a) {
      var tail = a.logged_in ? " \u2014 cocok" : (a.error ? " \u2014 " + a.error : " \u2014 tidak cocok");
      box.appendChild(el("div.small", { text: a.profile_name + " (" + (a.reason || "") + ")" + tail }));
    });
    host.appendChild(box);
  }

  function renderResult(host, c, extraNote, pages, attempts) {
    host.textContent = "";
    var m = {}; try { m = typeof c.metrics === "string" ? JSON.parse(c.metrics) : (c.metrics || {}); } catch (e) { m = {}; }
    host.appendChild(el("div.row.wrap", null, [
      c.kind === "wifi" ? (c.ok ? badge("WiFi diubah", "badge-success") : badge("WiFi gagal diubah", "badge-danger")) : c.kind === "config" ? (c.ok ? badge("Konfigurasi terbaca", "badge-success") : badge("Konfigurasi gagal dibaca", "badge-danger")) : c.ok ? badge("Login berhasil", "badge-success") : badge(c.logged_in ? "Terbaca" : "Login gagal", "badge-danger"),
      badge(c.mode === "browser" ? "Browser" : "HTTP"),
      el("span.tiny.dim", { text: c.target + " · " + c.profile_name + " · " + W.fmtNum(c.duration_ms) + " ms" })
    ]));
    if (c.error) host.appendChild(el("p.small", { text: "Catatan: " + c.error }));
    else if (extraNote) host.appendChild(el("p.small.dim", { text: extraNote }));
    if (c.summary) host.appendChild(el("p", { text: c.summary }));
    renderAttempts(host, attempts);
    if (c.kind === "config") {
      if (c.ok) renderConfig(host, m.config, c);
      renderShots(host, c, m);
      if (m.pages && m.pages.length) {
        host.appendChild(el("details", null, [el("summary.small", { text: "Halaman yang dibuka (" + m.pages.length + (m.skipped ? ", " + m.skipped + " tautan dilewati" : "") + ")" }),
          el("ul.tiny.mono.mb-pages", null, m.pages.map(function (pg) { return el("li", { text: (pg.title ? pg.title + " — " : "") + pg.url }); }))]));
      }
      var ptext = c.page_text || "";
      if (ptext) host.appendChild(el("details", null, [el("summary.small", { text: "Teks halaman modem" }), el("pre.tiny.mb-text", { text: ptext })]));
      return;
    }
    host.appendChild(metricsList(m));
    if (c.screenshot) {
      var img = el("img.mb-shot", { src: "/api/modem/checks/" + c.id + "/screenshot", alt: "Tangkapan layar modem", loading: "lazy" });
      var a = el("a", { href: "/api/modem/checks/" + c.id + "/screenshot", target: "_blank", rel: "noopener" }, [img]);
      host.appendChild(a);
    }
    var text = c.page_text || (pages ? pages.map(function (pg) { return (pg.path ? "=== " + pg.path + " ===\n" : "") + pg.text; }).join("\n") : "");
    if (text) {
      var det = el("details", null, [el("summary.small", { text: "Teks halaman modem" }), el("pre.tiny.mb-text", { text: text })]);
      host.appendChild(det);
    }
  }

  /* ---- run ---- */
  qs("[data-check-form]").addEventListener("submit", function (e) {
    e.preventDefault();
    var f = e.currentTarget;
    var payload = { target: f.elements.target.value.trim(), profile_id: Number(f.elements.profile_id.value) || 0, customer_ref: f.elements.customer_ref.value.trim(), mode: f.elements.mode.value };
    if (!payload.target) { W.toast("Isi IP atau alamat modem.", "warn"); f.elements.target.focus(); return; }
    if (!payload.profile_id) { W.toast("Tambahkan profil modem dulu.", "warn"); return; }
    var btn = qs("[data-run]"); var undo = W.busy(btn, "Memeriksa");
    var host = qs("[data-result]"); host.textContent = ""; host.appendChild(el("p.dim.small", { text: "Masuk ke modem " + payload.target + "… ini bisa memakan waktu sampai satu menit." }));
    qs("[data-result-sub]").textContent = "Sedang berjalan";
    W.api("POST", "/api/modem/check", payload).then(function (res) {
      var c = res.check;
      qs("[data-result-sub]").textContent = W.fmtDateTime(c.created_at);
      renderResult(host, c, res.note, res.pages);
      W.toast(c.ok ? "Pengecekan selesai." : "Pengecekan selesai, login tidak berhasil.", c.ok ? "success" : "warn");
      return loadChecks();
    }).catch(function (e) { host.textContent = ""; host.appendChild(W.errorState(e.message)); W.toast(e.message, "error"); }).then(undo);
  });

  qs("[data-run-config]").addEventListener("click", function () {
    var f = qs("[data-check-form]");
    var payload = { target: f.elements.target.value.trim(), profile_id: Number(f.elements.profile_id.value) || 0, customer_ref: f.elements.customer_ref.value.trim() };
    if (!payload.target) { W.toast("Isi IP atau alamat modem.", "warn"); f.elements.target.focus(); return; }
    if (!S.profiles.length) { W.toast("Tambahkan profil modem dulu.", "warn"); return; }
    if (S.status && !S.status.browser) { W.toast("Cek konfigurasi butuh Google Chrome di server.", "warn"); return; }
    var btn = qs("[data-run-config]"); var undo = W.busy(btn, "Menelusuri modem");
    var host = qs("[data-result]"); host.textContent = ""; host.appendChild(el("p.dim.small", {
      text: (payload.profile_id ? "Masuk ke modem " : "Mencari profil yang cocok untuk modem ") + payload.target +
        " dan menelusuri menunya\u2026 sampai dua menit."
    }));
    qs("[data-result-sub]").textContent = "Sedang berjalan";
    W.api("POST", "/api/modem/inspect", payload).then(function (res) {
      var c = res.check;
      qs("[data-result-sub]").textContent = W.fmtDateTime(c.created_at);
      renderResult(host, c, res.note, null, res.attempts);
      W.toast(c.ok ? "Konfigurasi modem terbaca." : "Login ke modem tidak berhasil.", c.ok ? "success" : "warn");
      return loadChecks();
    }).catch(function (e) { host.textContent = ""; host.appendChild(W.errorState(e.message)); W.toast(e.message, "error"); }).then(undo);
  });

  /* ---- wifi change ---- */
  var wifiForm = qs("[data-wifi-form]");
  if (wifiForm) wifiForm.addEventListener("submit", function (e) {
    e.preventDefault();
    var f = e.currentTarget;
    var payload = { target: f.elements.target.value.trim(), profile_id: Number(f.elements.profile_id.value) || 0, customer_ref: f.elements.customer_ref.value.trim(), ssid: f.elements.ssid.value.trim(), password: f.elements.password.value.trim() };
    if (!payload.target) { W.toast("Isi IP modem.", "warn"); return; }
    if (!payload.ssid && !payload.password) { W.toast("Isi nama WiFi baru atau password baru.", "warn"); return; }
    if (payload.password && (payload.password.length < 8 || payload.password.length > 63)) { W.toast("Password WiFi 8–63 karakter.", "warn"); return; }
    W.confirmDialog("Terapkan ke modem " + payload.target + "?", (payload.ssid ? "Nama WiFi menjadi \u201c" + payload.ssid + "\u201d. " : "") + (payload.password ? "Password WiFi diganti. " : "") + "Semua perangkat pelanggan akan terputus dan harus menyambung ulang.", { ok: "Terapkan" })
      .then(function (yes) {
        if (!yes) return;
        var btn = qs("[data-run-wifi]"); var undo = W.busy(btn, "Menerapkan");
        var host = qs("[data-wifi-result]"); host.textContent = ""; host.appendChild(el("p.dim.small", { text: "Masuk ke modem dan mengubah WiFi\u2026 sampai dua menit." }));
        W.api("POST", "/api/modem/wifi", payload).then(function (res) {
          host.textContent = "";
          renderResult(host, res.check, res.error || res.note, null);
          W.toast(res.check.ok ? "WiFi berhasil diubah." : "Perubahan WiFi gagal.", res.check.ok ? "success" : "warn");
          return loadChecks();
        }).catch(function (e2) { host.textContent = ""; host.appendChild(W.errorState(e2.message)); W.toast(e2.message, "error"); }).then(undo);
      });
  });

  /* ---- history ---- */
  var checkView = W.tableView({
    host: qs("[data-checks]"), label: "pengecekan",
    columns: ["Waktu", "Modem", "Profil", "Hasil", "Ringkasan", "Oleh"],
    row: function (c) {
      var tr = el("tr", { tabindex: "0", role: "button" }, [
        el("td", { text: W.fmtDateTime(c.created_at) }),
        el("td", null, [el("div.mono", { text: c.target }), el("div.cell-sub", { text: c.customer_ref || "—" })]),
        el("td", null, [el("div", { text: c.profile_name }), el("div.cell-sub", { text: (c.kind === "wifi" ? "Ubah WiFi \u00b7 " : c.kind === "config" ? "Konfigurasi \u00b7 " : "") + (c.mode === "browser" ? "Browser" : "HTTP") })]),
        el("td", null, [c.ok ? badge("Berhasil", "badge-success") : badge("Gagal", "badge-danger"), el("div.cell-sub.trunc", { text: c.error || "", title: c.error || "" })]),
        el("td", null, [el("div.cell-sub.trunc", { text: c.summary || "—", title: c.summary || "" })]),
        el("td", { text: c.created_by || "—" })
      ]);
      tr.addEventListener("click", function () { openCheck(c.id); });
      tr.addEventListener("keydown", function (e) { if (e.key === "Enter") openCheck(c.id); });
      return tr;
    },
    text: function (c) { return [c.target, c.customer_ref, c.profile_name, c.summary, c.error, c.created_by, c.ok ? "Berhasil" : "Gagal"]; },
    empty: { title: "Belum ada pengecekan", text: "Riwayat terisi setiap kali bot masuk ke sebuah modem." },
    onRender: function (info) { qs("[data-count]").textContent = W.fmtNum(info.matched); }
  });
  function loadChecks() {
    return W.api("GET", "/api/modem/checks").then(function (rows) { S.checks = Array.isArray(rows) ? rows : []; checkView.setItems(S.checks); }).catch(function (e) { W.toast(e.message, "error"); });
  }
  function openCheck(id) {
    W.api("GET", "/api/modem/checks/" + id).then(function (c) {
      var body = el("div.stack");
      renderResult(body, c, null, null);
      W.modal.open({ title: "Pengecekan #" + c.id + " · " + c.target, size: "wide", body: body, footer: [el("button.btn", { type: "button", text: "Tutup", "data-modal-dismiss": true })] });
    }).catch(function (e) { W.toast(e.message, "error"); });
  }

  loadProfiles(); loadChecks();
})();

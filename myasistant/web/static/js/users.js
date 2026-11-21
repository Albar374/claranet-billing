/* MyAsistant — dashboard users: table + create/edit modals (admin only). */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "users") return;
  var W = window.WA, el = W.el, qs = W.qs;

  var ROLES = [["admin", "Admin"], ["operator", "Operator"], ["viewer", "Viewer"]];
  var ROLE_BADGE = { admin: "badge-accent", operator: "badge-info", viewer: "badge-outline" };
  var S = { users: [] };

  /* One row builder, handed to the shared paged table; it is called only for
     the ten rows on screen, so the per-row listeners below cost nothing for
     the rest of the list. */
  function userRow(u) {
    var isSelf = u.username === W.user;
    var actions = el("td.actions");
    actions.appendChild(iconBtn("edit", "Ubah", function () { editor(u); }));
    if (!isSelf) actions.appendChild(iconBtn("trash", "Hapus", function () { remove(u); }, "is-danger"));

    return el("tr", null, [
      el("td", null, [el("div.row", null, [
        el("span.avatar.avatar-sm", { text: W.initials(u.display_name || u.username), "aria-hidden": "true" }),
        el("div", null, [
          el("div.cell-main", { text: (u.display_name || u.username) + (isSelf ? " (Anda)" : "") }),
          el("div.cell-sub", { text: "Bergabung " + W.fmtDate(u.created_at) })
        ])
      ])]),
      el("td.mono.small", { text: u.username || "\u2014" }),
      el("td.truncate", { text: u.email || "\u2014" }),
      el("td", null, [el("span.badge", { "class": "badge " + (ROLE_BADGE[u.role] || "badge-outline"), text: u.role || "\u2014" })]),
      el("td", null, [u.is_active
        ? el("span.badge.badge-success", { text: "Aktif" })
        : el("span.badge.badge-danger", { text: "Nonaktif" })]),
      el("td", null, [el("div", { text: u.last_login_at ? W.relTime(u.last_login_at) : "Belum pernah" }),
        u.last_login_at ? el("div.cell-sub", { text: W.fmtDateTime(u.last_login_at) }) : null]),
      actions
    ]);
  }

  /* The filter matches exactly what the row puts on screen: both lines of the
     name cell, the username, the email, the role and status words, and the
     last-login text. */
  function userText(u) {
    return [
      u.display_name, u.username, u.email, u.role,
      "Bergabung " + W.fmtDate(u.created_at),
      u.is_active ? "Aktif" : "Nonaktif",
      u.last_login_at ? W.relTime(u.last_login_at) + " " + W.fmtDateTime(u.last_login_at) : "Belum pernah"
    ];
  }

  var view = W.tableView({
    host: qs("[data-users]"),
    label: "pengguna",
    columns: ["Nama", "Username", "Email", "Peran", "Status", "Login terakhir", ["Aksi", "right"]],
    row: userRow,
    text: userText,
    empty: { title: "Belum ada pengguna", text: "Tambahkan akun untuk tim operator Anda." },
    onRender: function (info) { qs("[data-count]").textContent = W.fmtNum(info.matched); }
  });

  function render() { view.setItems(S.users); }

  function iconBtn(ico, label, fn, extra) {
    var b = el("button.btn-icon.btn-icon-sm" + (extra ? "." + extra : ""), {
      type: "button", "aria-label": label, "data-tip": label, html: W.icon(ico)
    });
    b.addEventListener("click", function () { fn(b); });
    return b;
  }

  function editor(u) {
    u = u || {};
    var isEdit = !!u.id;
    var isSelf = isEdit && u.username === W.user;

    var display = el("input.input", { type: "text", value: u.display_name || "", placeholder: "Budi Santoso", autofocus: true });
    var username = el("input.input", { type: "text", value: u.username || "", placeholder: "budi", spellcheck: "false", autocomplete: "off" });
    if (isEdit) username.disabled = true;
    var email = el("input.input", { type: "email", value: u.email || "", placeholder: "budi@contoh.id", autocomplete: "off" });
    var pw = el("input.input", { type: "password", placeholder: isEdit ? "Kosongkan jika tidak diubah" : "Minimal 8 karakter", autocomplete: "new-password" });
    var role = el("select.select", null, ROLES.map(function (r) { return el("option", { value: r[0], text: r[1] }); }));
    role.value = u.role || "operator";
    if (isSelf) role.disabled = true;
    var active = el("input", { type: "checkbox", checked: u.is_active === false ? null : true });
    if (isSelf) active.disabled = true;

    var body = el("div.stack", null, [
      el("div.form-grid", null, [
        el("div.field", null, [el("label", { text: "Nama tampilan" }), display]),
        el("div.field", null, [el("label", { text: "Username" }), username,
          isEdit ? el("p.field-hint", { text: "Username tidak dapat diubah." }) : null])
      ]),
      el("div.form-grid", null, [
        el("div.field", null, [el("label", { text: "Email" }), email]),
        el("div.field", null, [el("label", { text: isEdit ? "Kata sandi baru" : "Kata sandi" }), pw])
      ]),
      el("div.form-grid", null, [
        el("div.field", null, [el("label", { text: "Peran" }), role,
          isSelf ? el("p.field-hint", { text: "Anda tidak dapat mengubah peran sendiri." }) : null]),
        el("div.field", null, [el("span.label", { text: "Status" }),
          el("label.switch", null, [active, el("span.switch-track"), el("span.switch-label", { text: "Akun aktif" })])])
      ])
    ]);

    var save = el("button.btn.btn-primary", { type: "button", text: isEdit ? "Simpan perubahan" : "Buat pengguna" });
    save.addEventListener("click", function () {
      if (!display.value.trim()) { W.toast("Nama tampilan wajib diisi.", "warn"); display.focus(); return; }
      if (!isEdit && !/^[a-zA-Z0-9._-]{3,32}$/.test(username.value.trim())) {
        W.toast("Username 3–32 karakter, hanya huruf, angka, titik, garis bawah, atau strip.", "warn"); username.focus(); return;
      }
      if (email.value && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email.value.trim())) {
        W.toast("Format email tidak valid.", "warn"); email.focus(); return;
      }
      if ((!isEdit || pw.value) && pw.value.length < 8) {
        W.toast("Kata sandi minimal 8 karakter.", "warn"); pw.focus(); return;
      }
      var payload = {
        display_name: display.value.trim(), email: email.value.trim(),
        role: role.value, is_active: active.checked
      };
      if (!isEdit) payload.username = username.value.trim();
      if (pw.value) payload.password = pw.value;

      var undo = W.busy(save, "Menyimpan");
      W.api(isEdit ? "PATCH" : "POST", isEdit ? "/api/users/" + u.id : "/api/users", payload)
        .then(function () { W.modal.close(); W.toast(isEdit ? "Pengguna diperbarui." : "Pengguna dibuat.", "success"); return load(); })
        .catch(function (e) { W.toast(e.message, "error"); }).then(undo);
    });

    W.modal.open({
      title: isEdit ? "Ubah pengguna" : "Pengguna baru", body: body,
      footer: [el("button.btn", { type: "button", "data-modal-dismiss": true, text: "Batal" }), save]
    });
  }

  function remove(u) {
    W.confirmDialog("Hapus pengguna " + (u.display_name || u.username) + "?",
      "Akun ini akan kehilangan akses ke dashboard secara permanen.").then(function (ok) {
        if (!ok) return;
        W.api("DELETE", "/api/users/" + u.id)
          .then(function () { W.toast("Pengguna dihapus.", "success"); return load(); })
          .catch(function (e) { W.toast(e.message, "error"); });
      });
  }

  function load() {
    return W.api("GET", "/api/users").then(function (rows) {
      S.users = rows || [];
      render();
    }).catch(function (err) {
      var host = qs("[data-users]"); host.textContent = "";
      host.appendChild(W.errorState(err.message, load));
      W.toast(err.message, "error");
    });
  }

  qs("[data-new-user]").addEventListener("click", function () { editor(null); });
  qs("[data-reload]").addEventListener("click", function (e) { var u = W.busy(e.currentTarget, "Memuat"); load().then(u); });
  load();
})();

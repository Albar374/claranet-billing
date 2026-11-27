/* MyAsistant — inbox: chat list, conversation thread, composer, live updates. */
(function () {
  "use strict";
  if (!window.WA || document.body.dataset.page !== "inbox") return;
  var W = window.WA, el = W.el, qs = W.qs, qsa = W.qsa;

  var root = qs("[data-inbox]");
  var listEl = qs("[data-chat-list]");
  var threadEl = qs("[data-thread]");
  var headEl = qs("[data-conv-head]");
  var composerEl = qs("[data-composer]");
  var inputEl = qs("[data-composer-input]");
  var infoPane = qs("[data-info-pane]");

  /* The device filter is remembered per browser, so an operator who works one
     number all day does not re-pick it on every visit. It is a convenience and
     never load-bearing: storage can be empty or throw in a private window, and
     the inbox must open on "Semua perangkat" when it does. A remembered device
     that no longer exists is dropped on boot rather than filtering the list to
     nothing with no way to tell why. */
  var DEVICE_KEY = "inbox.device";

  function rememberedDevice() {
    try { return localStorage.getItem(DEVICE_KEY) || ""; } catch (e) { return ""; }
  }

  function rememberDevice(id) {
    try {
      if (id) localStorage.setItem(DEVICE_KEY, id);
      else localStorage.removeItem(DEVICE_KEY);
    } catch (e) { /* private window, or site data blocked: not worth a toast */ }
  }

  var S = {
    chats: [], devices: [], filter: "all", q: "", deviceID: rememberedDevice(),
    chat: null, device: null, msgs: [], oldest: 0, hasMore: true,
    loading: false, sending: false, typingTimer: null, stickBottom: true,
    file: null, fileURL: null,
    /* digits -> saved contact name, for the people tagged in this chat */
    mentions: {}
  };

  var TICK_SENT = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 13 4 4L19 7"/></svg>';
  var TICK_DOUBLE = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m2 13 4 4L16 7"/><path d="m9 13 3 3L22 6"/></svg>';
  var STATUS_LABEL = { pending: "Menunggu", sent: "Terkirim", delivered: "Diterima", read: "Dibaca", failed: "Gagal" };
  var MODE_LABEL = { auto: "AI aktif", manual: "Diambil alih", off: "AI mati" };
  var MEDIA_LABEL = { image: "Gambar", document: "Dokumen", audio: "Audio", video: "Video", sticker: "Stiker" };
  /* Batas aman di sisi peramban. WhatsApp sendiri menolak berkas yang lebih
     besar, jadi lebih baik berhenti di sini daripada menunggu unggahan panjang
     yang pasti ditolak. Server tetap pemegang keputusan akhir. */
  var MAX_UPLOAD = (function () {
    // The server renders its own ceiling into the page, so the two can never
    // drift apart; the constant is only the fallback for an older template.
    var host = document.querySelector("[data-inbox]");
    var n = host && parseInt(host.getAttribute("data-max-upload"), 10);
    return n > 0 ? n : 32 * 1024 * 1024;
  })();

  /* --------------------------------------------------------- koordinat    */

  /**
   * parseCoords membaca lintang/bujur dari teks yang ditempel operator.
   * Bentuk yang dikenali, diperiksa berurutan:
   *   1. "…!3d-6.200000!4d106.816666"      titik presisi pada tautan Google Maps
   *   2. "…/@-6.200000,106.816666,17z"     titik tengah peta pada tautan Google Maps
   *   3. "…?q=-6.2,106.8" (juga query, ll, sll, center, daddr, destination)
   *   4. "-6.2, 106.8" atau "-6.2 106.8"   ketikan manual
   * Mengembalikan {lat, lon} angka, atau null kalau tidak cocok atau di luar
   * rentang -90..90 / -180..180. Fungsi murni: tidak menyentuh DOM.
   */
  function parseCoords(text) {
    var s = String(text === null || text === undefined ? "" : text).trim();
    if (!s) return null;
    var N = "(-?\\d{1,3}(?:[.,]\\d+)?)";
    var pats = [
      new RegExp("!3d" + N + "!4d" + N),
      new RegExp("@" + N + "\\s*,\\s*" + N),
      new RegExp("[?&](?:q|query|ll|sll|center|daddr|destination)=" + N + "\\s*,\\s*" + N, "i"),
      new RegExp("^" + N + "\\s*[,;\\s]\\s*" + N + "$")
    ];
    for (var i = 0; i < pats.length; i++) {
      var m = s.match(pats[i]);
      if (!m) continue;
      var lat = Number(String(m[1]).replace(",", "."));
      var lon = Number(String(m[2]).replace(",", "."));
      if (!isFinite(lat) || !isFinite(lon)) continue;
      if (lat < -90 || lat > 90 || lon < -180 || lon > 180) continue;
      return { lat: lat, lon: lon };
    }
    return null;
  }

  function fmtCoord(v) { return Number(v).toFixed(6); }
  function mapsURL(lat, lon) { return "https://www.google.com/maps?q=" + fmtCoord(lat) + "," + fmtCoord(lon); }

  /* --------------------------------------------------------- meta pesan  */

  /**
   * metaOf membaca kolom `meta` sebuah pesan. Satu-satunya pengurai meta di
   * berkas ini: lokasi, penanda teruskan, dan berkas lampiran semuanya lewat
   * sini. Kolomnya TEXT di basis data, jadi server boleh mengirimkannya sebagai
   * objek JSON (apa adanya) atau sebagai string JSON; keduanya diterima.
   * Nilai yang rusak atau bukan objek menghasilkan {} supaya pemanggil cukup
   * membaca propertinya tanpa penjagaan tambahan.
   */
  function metaOf(m) {
    var raw = m && m.meta;
    if (!raw) return {};
    if (typeof raw === "string") {
      try { raw = JSON.parse(raw); } catch (e) { return {}; }
    }
    if (!raw || typeof raw !== "object" || Array.isArray(raw)) return {};
    return raw;
  }

  /** lokasi dari meta pesan, atau null kalau pesan ini bukan lokasi */
  function locationOf(m) {
    var meta = metaOf(m);
    if (meta.lat === undefined || meta.lat === null || meta.lon === undefined || meta.lon === null) return null;
    var lat = Number(meta.lat), lon = Number(meta.lon);
    if (!isFinite(lat) || !isFinite(lon)) return null;
    if (lat < -90 || lat > 90 || lon < -180 || lon > 180) return null;
    return {
      lat: lat, lon: lon,
      name: meta.name ? String(meta.name) : "",
      address: meta.address ? String(meta.address) : "",
      live: !!meta.live,
      accuracy: Number(meta.accuracy) > 0 ? Math.round(Number(meta.accuracy)) : 0
    };
  }

  /* ikon lokal: app.js hanya mengenal sebagian nama, jadi bentuknya disimpan
     di sini sebagai string tetap (tidak pernah berisi data dari server). */
  var SVG_PATH = {
    map: '<path d="M9 4 3 6.2V20l6-2.2 6 2.2 6-2.2V4l-6 2.2z"/><path d="M9 4v13.8M15 6.2V20"/>',
    forward: '<path d="m15 5 6 6-6 6"/><path d="M21 11H9a6 6 0 0 0-6 6v2"/>',
    external: '<path d="M14 4h6v6"/><path d="M20 4 11 13"/><path d="M19 14v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h5"/>',
    dots: '<circle cx="12" cy="5" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="12" cy="19" r="1.4"/>',
    copy: '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
    edit: '<path d="M11 4H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h13a2 2 0 0 0 2-2v-6"/><path d="M18.5 2.5a2.12 2.12 0 0 1 3 3L12 15l-4 1 1-4z"/>',
    crosshair: '<circle cx="12" cy="12" r="7"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/>',
    file: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
    image: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.5"/><path d="m21 15-5-5-8 8"/>',
    audio: '<path d="M11 5 6 9H3v6h3l5 4z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/>',
    video: '<rect x="2" y="5" width="14" height="14" rx="2"/><path d="m22 8-6 4 6 4z"/>',
    play: '<path d="M8 5.5v13l11-6.5z" fill="currentColor" stroke="none"/>',
    expand: '<path d="M15 3h6v6"/><path d="m21 3-7 7"/><path d="M9 21H3v-6"/><path d="m3 21 7-7"/>',
    download: '<path d="M12 3v12"/><path d="m7 11 5 5 5-5"/><path d="M4 20h16"/>',
    alert: '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4M12 17h.01"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'
  };
  function iconNode(name, cls) {
    var host = document.createElement("span");
    host.innerHTML = '<svg class="ico' + (cls ? " " + cls : "") + '" viewBox="0 0 24 24" fill="none" ' +
      'stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" ' +
      'aria-hidden="true">' + (SVG_PATH[name] || "") + "</svg>";
    return host.firstChild;
  }

  /* --------------------------------------------------------- lampiran     */

  /**
   * fileInfo mengambil keterangan berkas dari meta pesan. Setiap bagiannya
   * boleh hilang: `meta.file` sendiri, `name`, `mime`, maupun `size`. Nama
   * berkas datang dari ponsel pelanggan, jadi diperlakukan sebagai teks biasa
   * (selalu masuk DOM lewat textContent/atribut, tidak pernah lewat innerHTML)
   * dan dipangkas kalau panjangnya tidak masuk akal.
   */
  function fileInfo(m) {
    var f = metaOf(m).file;
    if (!f || typeof f !== "object" || Array.isArray(f)) f = {};
    var name = f.name === null || f.name === undefined ? "" : String(f.name);
    name = name.replace(/[\r\n\t]+/g, " ").replace(/^.*[\\/]/, "").trim().slice(0, 300);
    var mime = f.mime === null || f.mime === undefined ? "" : String(f.mime).trim().slice(0, 120);
    var size = Number(f.size);
    if (!isFinite(size) || size < 0) size = 0;
    var attempts = Number(f.attempts);
    if (!isFinite(attempts) || attempts < 0) attempts = 0;
    return {
      name: name, mime: mime, size: Math.round(size),
      state: fileState(f), attempts: Math.round(attempts)
    };
  }

  /**
   * fileState menormalkan keadaan lampiran yang belum ada berkasnya.
   *
   * Server menulis `meta.file.state`, tetapi baris lama cuma punya dua
   * penanda lama (`too_large`, `failed`) dan baris yang lebih tua lagi tidak
   * punya apa-apa. Ketiga bentuk itu harus tetap terbaca, jadi penanda lama
   * dipakai sebagai cadangan dan bentuk yang tidak dikenal dianggap kosong.
   */
  var FILE_STATES = { pending: 1, retrying: 1, too_large: 1, failed: 1, gone: 1, unsaved: 1 };
  function fileState(f) {
    var raw = f.state;
    var s = raw === undefined || raw === null ? "" : String(raw).trim().toLowerCase();
    if (Object.prototype.hasOwnProperty.call(FILE_STATES, s)) return s;
    if (f.too_large === true) return "too_large";
    if (f.failed === true) return "failed";
    return "";
  }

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

  /** label jenis singkat: "PDF", "XLSX", "JPEG", … atau "" */
  function typeLabel(info, kind) {
    var mime = (info.mime || "").toLowerCase();
    var sub = mime.indexOf("/") >= 0 ? mime.split("/")[1] : "";
    sub = sub.split(";")[0].replace(/^x-/, "").replace(/^vnd\..*[.-]/, "");
    var ext = (info.name.indexOf(".") > 0 ? info.name.split(".").pop() : "").toLowerCase();
    var pick = (ext && ext.length <= 5 ? ext : "") || sub;
    if (!pick) return MEDIA_LABEL[kind] || "";
    return pick.slice(0, 8).toUpperCase();
  }

  function hasMedia(m) { return !!(m && (m.media_type || metaOf(m).file)); }
  /** berkasnya benar-benar tersimpan dan bisa diambil? */
  function mediaStored(m) {
    if (!m) return false;
    if (m.media_url) return true;
    if (m.has_media === true) return true;
    return !!(m.media_path && String(m.media_path).trim());
  }
  function mediaURL(m) {
    if (m && typeof m.media_url === "string" && m.media_url) return m.media_url;
    return "/api/messages/" + encodeURIComponent(m && m.id) + "/media";
  }
  /** gambar kalau jenisnya gambar/stiker, atau mime-nya image/* */
  function isImageMsg(m, info) {
    var t = (m.media_type || "").toLowerCase();
    if (t === "image" || t === "sticker") return true;
    if (t) return false;
    return (info.mime || "").toLowerCase().indexOf("image/") === 0;
  }
  /** video kalau jenisnya video, atau dokumen yang mime-nya video/* (kiriman
      operator lewat tombol lampiran berangkat sebagai dokumen) */
  function isVideoMsg(m, info) {
    var t = (m.media_type || "").toLowerCase();
    if (t === "video") return true;
    if (t && t !== "document") return false;
    return (info.mime || "").toLowerCase().indexOf("video/") === 0;
  }
  /** gambar pratinjau (poster) yang ikut dikirim WhatsApp bersama video */
  function thumbURL(m) {
    var f = metaOf(m).file;
    if (!f || typeof f !== "object" || !f.thumb || !String(f.thumb).trim()) return "";
    return "/api/messages/" + encodeURIComponent(m && m.id) + "/media/thumb";
  }

  /**
   * missingRow menggambar lampiran yang berkasnya tidak ada di server.
   *
   * Penyebabnya berbeda-beda dan operator butuh tahu yang mana: menunggu
   * sebentar, menunggu percobaan ulang, atau justru meminta pelanggan
   * mengirim ulang karena berkasnya memang sudah hilang. Dua keadaan yang
   * masih mungkin berubah sendiri (sedang diunduh, akan dicoba lagi) tampil
   * netral dengan ikon jam; sisanya tetap kuning seperti sebelumnya.
   */
  function missingRow(m, info) {
    var kind = (m.media_type || "").toLowerCase();
    var title = info.name || MEDIA_LABEL[kind] || "Lampiran";
    var sub, waiting = false;
    switch (info.state) {
      case "pending":
        sub = "Sedang diunduh dari WhatsApp…"; waiting = true; break;
      case "retrying":
        sub = "Unduhan gagal, dicoba lagi otomatis" +
          (info.attempts > 0 ? " (percobaan ke-" + info.attempts + ")" : "") + ".";
        waiting = true; break;
      case "too_large":
        var sz = fmtBytes(info.size);
        sub = "Terlalu besar" + (sz ? " (" + sz + ")" : "") + " — tidak diunduh ke server."; break;
      case "failed":
        sub = "Gagal diunduh setelah beberapa percobaan. Minta pengirim mengirim ulang."; break;
      case "gone":
        sub = "Tidak tersedia lagi — berkas sudah dihapus dari server WhatsApp."; break;
      case "unsaved":
        sub = "Terkirim ke WhatsApp, tetapi salinannya gagal disimpan di server."; break;
      default:
        sub = "Tidak tersedia — berkas tidak tersimpan di server.";
    }
    var row = el("div.media-file." + (waiting ? "is-waiting" : "is-gone"), { title: title }, [
      iconNode(waiting ? "clock" : "alert"),
      el("div.media-file-body", null, [
        el("span.media-file-name", { text: title }),
        el("span.media-file-sub", { text: sub })
      ])
    ]);
    // Video yang tidak diunduh (terlalu besar, gagal) tetap punya gambar
    // pratinjaunya: WhatsApp mengirim bingkai diam itu bersama pesannya.
    // Ditampilkan supaya operator tahu video apa yang dimaksud sebelum
    // meminta pelanggan mengirim ulang.
    var poster = isVideoMsg(m, info) ? thumbURL(m) : "";
    if (!poster) return row;
    var wrap = el("div.media-video-missing");
    var img = el("img", { src: poster, alt: "", loading: "lazy", decoding: "async" });
    img.addEventListener("error", function () { if (img.parentNode) img.parentNode.removeChild(img); });
    wrap.appendChild(img);
    wrap.appendChild(row);
    return wrap;
  }

  function fileRow(m, info) {
    var kind = (m.media_type || "").toLowerCase();
    var name = info.name || (MEDIA_LABEL[kind] || "Lampiran");
    var bits = [];
    // Tanpa nama berkas, baris judul sudah memuat jenisnya ("Dokumen"), jadi
    // label jenis di baris kedua cuma mengulang.
    var tl = info.name ? typeLabel(info, kind) : "";
    if (tl) bits.push(tl);
    var sz = fmtBytes(info.size); if (sz) bits.push(sz);
    var iconName = kind === "audio" ? "audio" : kind === "video" ? "video" : kind === "image" || kind === "sticker" ? "image" : "file";
    return el("a.media-file", {
      href: mediaURL(m), download: info.name || "", target: "_blank",
      rel: "noopener noreferrer", title: name
    }, [
      iconNode(iconName),
      el("div.media-file-body", null, [
        el("span.media-file-name", { text: name }),
        el("span.media-file-sub", { text: bits.length ? bits.join(" · ") : "Unduh berkas" })
      ]),
      iconNode("download", "ico-sm")
    ]);
  }

  /** pratinjau besar; memakai dialog yang sudah ada di setiap halaman */
  function openImageView(m, info) {
    var url = mediaURL(m);
    var body = el("div.media-view", null, [
      el("img", { src: url, alt: info.name || "Gambar lampiran" })
    ]);
    if (m.body) body.appendChild(bodyInto(el("p"), m.body));
    W.modal.open({
      title: info.name || MEDIA_LABEL[(m.media_type || "").toLowerCase()] || "Lampiran",
      size: "wide",
      body: body,
      footer: [
        el("button.btn", { type: "button", text: "Tutup", "data-modal-dismiss": true }),
        el("a.btn.btn-primary", {
          href: url, download: info.name || "", target: "_blank", rel: "noopener noreferrer"
        }, [iconNode("download"), el("span", { text: "Unduh" })])
      ]
    });
  }

  function imageNode(m, info) {
    var kind = (m.media_type || "").toLowerCase();
    var btn = el("button.media-img", {
      type: "button",
      "aria-label": "Perbesar gambar" + (info.name ? " " + info.name : "")
    });
    if (kind === "sticker") btn.classList.add("is-sticker");
    var img = el("img", {
      src: mediaURL(m), loading: "lazy", decoding: "async",
      alt: info.name || m.body || "Gambar lampiran"
    });
    // Kalau bytesnya tidak bisa diambil (dihapus, kedaluwarsa, salah izin),
    // gambar rusak diganti baris keterangan — bukan ikon pecah.
    img.addEventListener("error", function () {
      if (btn.parentNode) btn.parentNode.replaceChild(missingRow(m, info), btn);
    });
    // Gambar baru diketahui ukurannya setelah dimuat. Kalau operator sedang
    // berada di dasar percakapan, geser lagi ke dasar supaya pesan terakhir
    // tidak terdorong keluar layar oleh gambar yang baru mekar.
    img.addEventListener("load", function () { if (S.stickBottom) scrollBottom(false); });
    btn.appendChild(img);
    btn.addEventListener("click", function (e) {
      e.preventDefault(); e.stopPropagation();
      openImageView(m, info);
    });
    return btn;
  }

  function audioNode(m, info) {
    var wrap = el("div.media-audio");
    var player = el("audio", { controls: true, preload: "none", src: mediaURL(m) });
    player.addEventListener("error", function () {
      if (wrap.parentNode) wrap.parentNode.replaceChild(fileRow(m, info), wrap);
    });
    wrap.appendChild(player);
    var bits = [];
    if (info.name) bits.push(info.name);
    var sz = fmtBytes(info.size); if (sz) bits.push(sz);
    if (bits.length) wrap.appendChild(el("span.media-file-sub", { text: bits.join(" · "), title: bits.join(" · ") }));
    return wrap;
  }

  /** pemutar besar di dialog; video di gelembung dijeda dulu supaya tidak
      ada dua suara yang berjalan bersamaan */
  function openVideoView(m, info, inlinePlayer) {
    var url = mediaURL(m);
    if (inlinePlayer && !inlinePlayer.paused) { try { inlinePlayer.pause(); } catch (e) { /* abaikan */ } }
    var player = el("video", {
      controls: true, autoplay: true, playsinline: true, preload: "auto", src: url
    });
    var poster = thumbURL(m);
    if (poster) player.setAttribute("poster", poster);
    var body = el("div.media-view", null, [player]);
    if (m.body) body.appendChild(bodyInto(el("p"), m.body));
    W.modal.open({
      title: info.name || MEDIA_LABEL.video,
      size: "wide",
      body: body,
      footer: [
        el("button.btn", { type: "button", text: "Tutup", "data-modal-dismiss": true }),
        el("a.btn.btn-primary", {
          href: url, download: info.name || "", target: "_blank", rel: "noopener noreferrer"
        }, [iconNode("download"), el("span", { text: "Unduh" })])
      ]
    });
  }

  /**
   * videoNode menggambar video yang bisa langsung diputar di gelembung.
   *
   * Posternya adalah bingkai diam kiriman WhatsApp kalau ada; kalau tidak,
   * browser diminta memuat metadata supaya bingkai pertama yang tampil, bukan
   * kotak hitam. Bytes video sendiri baru diambil saat tombol putar ditekan,
   * jadi membuka percakapan berisi sepuluh video tidak mengunduh sepuluh
   * berkas. Tombol perbesar membuka pemutar yang sama di dialog lebar.
   */
  function videoNode(m, info) {
    var wrap = el("div.media-video");
    var poster = thumbURL(m);
    var player = el("video", {
      controls: true, playsinline: true,
      preload: poster ? "none" : "metadata",
      src: mediaURL(m),
      "aria-label": info.name || m.body || "Video lampiran"
    });
    if (poster) player.setAttribute("poster", poster);
    // Kalau browser tidak bisa memutarnya (codec asing, berkas hilang), beri
    // baris unduhan: berkasnya tetap bisa diambil dan diputar di luar.
    player.addEventListener("error", function () {
      if (wrap.parentNode) wrap.parentNode.replaceChild(fileRow(m, info), wrap);
    });
    player.addEventListener("loadedmetadata", function () { if (S.stickBottom) scrollBottom(false); });
    wrap.appendChild(player);
    var expand = el("button.media-video-expand", {
      type: "button", title: "Perbesar", "aria-label": "Perbesar video" + (info.name ? " " + info.name : "")
    }, [iconNode("expand")]);
    expand.addEventListener("click", function (e) {
      e.preventDefault(); e.stopPropagation();
      openVideoView(m, info, player);
    });
    wrap.appendChild(expand);
    var bits = [];
    if (info.name) bits.push(info.name);
    var sz = fmtBytes(info.size); if (sz) bits.push(sz);
    if (bits.length) wrap.appendChild(el("span.media-file-sub", { text: bits.join(" · "), title: bits.join(" · ") }));
    return wrap;
  }

  /** simpul lampiran untuk satu pesan, atau null kalau pesan ini tanpa media */
  function mediaNode(m) {
    if (!hasMedia(m)) return null;
    var info = fileInfo(m);
    if (!mediaStored(m)) return missingRow(m, info);
    if (isImageMsg(m, info)) return imageNode(m, info);
    if (isVideoMsg(m, info)) return videoNode(m, info);
    if ((m.media_type || "").toLowerCase() === "audio") return audioNode(m, info);
    return fileRow(m, info);
  }

  /* --------------------------------------------------------- aturan edit  */

  var EDIT_WINDOW_MS = 15 * 60 * 1000;
  var MAX_TEXT = 4096;
  var MAX_TARGETS = 20;

  function msgTime(m) {
    var t = Date.parse((m && (m.timestamp || m.created_at)) || "");
    return isNaN(t) ? 0 : t;
  }
  /** dihitung saat menu dibuka, bukan saat gelembung digambar */
  function canEdit(m) {
    if (!m || !m.from_me || m.media_type) return false;
    var t = msgTime(m);
    return t > 0 && (Date.now() - t) < EDIT_WINDOW_MS;
  }
  function findMsg(id) {
    for (var i = 0; i < S.msgs.length; i++) if (S.msgs[i].id === id) return S.msgs[i];
    return null;
  }
  /* A message's text with the tagged people named.
  
     WhatsApp writes a mention into the body as the address — "@628111222333" —
     so a group chat full of tags reads as a wall of digits. The dashboard
     resolves what it can: a number this device has a *saved* contact name for
     becomes "@Budi Santoso", everything else becomes "@+628111222333", which
     is at least a number an operator can dial.
  
     It returns DOM nodes rather than HTML. The text is a customer's, so
     building a string with markup in it would be one careless template away
     from an injection; a text node cannot be anything but text. */
  function mentionName(digits) {
    var saved = S.mentions && S.mentions[digits];
    if (saved) return "@" + saved;
    /* Not saved. A @lid mention is not a telephone number however much it
       looks like one, and those ids run longer than any real number — so the
       "+" is only added to something that could actually be dialled. */
    return digits.length >= 8 && digits.length <= 15 ? "@+" + digits : "@" + digits;
  }

  function textWithMentions(body) {
    var out = [];
    var re = /@(\d{6,20})/g;
    var last = 0, m;
    while ((m = re.exec(body)) !== null) {
      if (m.index > last) out.push(document.createTextNode(body.slice(last, m.index)));
      var digits = m[1];
      var saved = S.mentions && S.mentions[digits];
      out.push(el("span.mention", {
        text: mentionName(digits),
        title: saved ? saved + " · " + digits : "Nomor ini belum tersimpan di kontak"
      }));
      last = m.index + m[0].length;
    }
    if (!out.length) return null;             // nothing tagged: plain text wins
    if (last < body.length) out.push(document.createTextNode(body.slice(last)));
    return out;
  }

  /* Put a message body into an element, naming anyone tagged in it. */
  function bodyInto(node, body) {
    var parts = textWithMentions(String(body || ""));
    if (!parts) { node.textContent = body; return node; }
    parts.forEach(function (p) { node.appendChild(p); });
    return node;
  }

  /* The phone number of a private chat, or "" when the address does not carry
     one.
     
     Only an @s.whatsapp.net user part is a telephone number. A @lid address is
     WhatsApp's hidden identity: its digits look exactly like a number and are
     not one, so prefixing them with "+" would print a phone number that does
     not exist. Those chats keep showing whatever name we do have. */
  function phoneOf(c) {
    if (!c || c.is_group) return "";
    var jid = String(c.jid || "");
    var at = jid.indexOf("@");
    if (at < 1 || jid.slice(at + 1) !== "s.whatsapp.net") return "";
    var digits = jid.slice(0, at).split(":")[0];
    return /^[0-9]{8,15}$/.test(digits) ? "+" + digits : "";
  }

  /* What the chat is called on screen.
  
     Registered: the name on the billing account, because that is what the
     operator knows the customer by. Not registered: the number itself. A
     WhatsApp push name is whatever the person typed into their own phone —
     "ayah", "~Budi", an emoji — so it identifies nobody and cannot be dialled,
     searched in billing, or read out loud. It still rides along, small, as
     aliasOf below. */
  function displayName(c) {
    if (!c) return "";
    if (c.customer_name) return c.customer_name;
    return phoneOf(c) || c.name || c.jid || "";
  }

  /* The WhatsApp push name, when it is not already the title. */
  function aliasOf(c) {
    if (!c || c.is_group || c.customer_name) return "";
    var name = String(c.name || "").trim();
    if (!name || name === displayName(c)) return "";
    return name;
  }
  function chatNameByID(id) {
    for (var i = 0; i < S.chats.length; i++) if (S.chats[i].id === id) return displayName(S.chats[i]);
    return "Chat #" + id;
  }

  /* --------------------------------------------------------- chat list    */

  function chatSort(a, b) {
    if (!!a.pinned !== !!b.pinned) return a.pinned ? -1 : 1;
    var ta = a.last_message_at ? Date.parse(a.last_message_at) : 0;
    var tb = b.last_message_at ? Date.parse(b.last_message_at) : 0;
    return tb - ta;
  }

  function chatNode(c) {
    var node = el("button.chat-item", {
      type: "button", "data-chat-id": c.id,
      "aria-current": S.chat && S.chat.id === c.id ? "true" : null
    });
    if (S.chat && S.chat.id === c.id) node.classList.add("is-active");

    var tags = el("div.chat-item-tags");
    if (c.pinned) tags.appendChild(el("span.badge.badge-outline", { html: W.icon("pin") + "<span>Disematkan</span>" }));
    if (c.channel === "app") tags.appendChild(el("span.badge.badge-outline", { text: "Aplikasi", title: "Chat dari aplikasi pelanggan (lewat billing)" }));
    if (c.ai_mode === "manual") tags.appendChild(el("span.badge.badge-warning", { text: "Manual" }));
    else if (c.ai_mode === "off") tags.appendChild(el("span.badge", { text: "AI mati" }));
    else tags.appendChild(el("span.badge.badge-violet", { html: W.icon("sparkles") + "<span>AI</span>" }));
    if (c.archived) tags.appendChild(el("span.badge", { text: "Arsip" }));

    node.appendChild(el("span.avatar" + (c.is_group ? ".avatar-group" : ""), { text: W.initials(displayName(c)), "aria-hidden": "true" }));
    var nameEl = el("span.chat-item-name", { text: displayName(c) });
    if (c.customer_name) {
      nameEl.title = "Nama di billing" + (c.customer_id ? " (ID " + c.customer_id + ")" : "") + (c.name && c.name !== c.customer_name ? " · WhatsApp: " + c.name : "");
      nameEl.classList.add("is-billing");
    } else {
      nameEl.title = "Nomor ini belum terdaftar sebagai pelanggan" + (c.name ? " · WhatsApp: " + c.name : "");
    }
    var alias = aliasOf(c);
    node.appendChild(el("span.chat-item-body", null, [
      el("span.chat-item-top", null, [
        nameEl,
        alias ? el("span.chat-item-alias", { text: alias, title: "Nama WhatsApp: " + alias }) : null,
        el("span.chat-item-time", { text: W.shortTime(c.last_message_at) })
      ]),
      el("span.chat-item-preview", { text: c.last_preview || "Belum ada pesan" }),
      tags
    ]));
    if (c.unread > 0) node.appendChild(el("span.unread-pill", { text: c.unread > 99 ? "99+" : String(c.unread) }));
    node.addEventListener("click", function () { openChat(c.id); });
    return node;
  }

  function renderChats() {
    listEl.textContent = "";
    var rows = S.chats.slice().sort(chatSort);
    if (!rows.length) {
      listEl.appendChild(W.emptyState("Tidak ada percakapan", S.q ? "Tidak ada hasil untuk pencarian ini." : "Percakapan akan muncul setelah perangkat menerima pesan."));
      return;
    }
    rows.forEach(function (c) { listEl.appendChild(chatNode(c)); });
  }

  function loadChats(keepSelection) {
    S.loading = true;
    W.skeletonRows(listEl, 6, "sk-row");
    var p = new URLSearchParams();
    p.set("kind", S.filter);
    p.set("archived", "0");
    p.set("limit", "100");
    if (S.q) p.set("q", S.q);
    if (S.deviceID) p.set("device_id", S.deviceID);
    return W.api("GET", "/api/chats?" + p.toString()).then(function (rows) {
      S.chats = rows || [];
      renderChats();
      // The inbox opens on its placeholder, not on whichever chat was last
      // or newest: an operator landing here should choose, not be dropped
      // into a conversation. Only an explicit ?chat= in the URL opens one.
      if (!keepSelection && !S.chat) {
        var pre = Number(new URLSearchParams(location.search).get("chat"));
        if (pre > 0) openChat(pre);
      }
    }).catch(function (err) {
      listEl.textContent = "";
      listEl.appendChild(W.errorState(err.message, function () { loadChats(true); }));
      W.toast(err.message, "error");
    }).then(function () { S.loading = false; });
  }

  function upsertChat(c) {
    if (!c || !c.id) return;
    var i = S.chats.findIndex(function (x) { return x.id === c.id; });
    if (i >= 0) S.chats[i] = c; else S.chats.unshift(c);
    renderChats();
  }

  /* --------------------------------------------------------- thread       */

  function sourceTag(m) {
    if (m.source === "ai") return '<span class="src-tag ai">' + W.icon("sparkles") + "AI</span>";
    if (m.source === "scheduled") return '<span class="src-tag sched">' + W.icon("clock") + "Terjadwal</span>";
    if (m.source === "rule") return '<span class="src-tag rule">Aturan</span>';
    if (m.source === "api") return '<span class="src-tag api">API</span>';
    if (m.source === "phone") return '<span class="src-tag phone" title="Dibalas manusia langsung dari aplikasi WhatsApp di ponsel">' + W.icon("user") + "Dibalas manual</span>";
    if (m.source === "manual") return '<span class="src-tag manual" title="Dibalas manusia dari dashboard">' + W.icon("user") + "Manual</span>";
    return "";
  }

  function tick(m) {
    if (!m.from_me) return null;
    var st = m.status || "sent";
    var node = el("span", { "data-tip": STATUS_LABEL[st] || st, "aria-label": "Status: " + (STATUS_LABEL[st] || st) });
    node.innerHTML = st === "read" || st === "delivered" ? TICK_DOUBLE : TICK_SENT;
    if (st === "read") node.classList.add("tick-read");
    if (st === "failed") { node.innerHTML = W.icon("warning"); node.classList.add("tick-failed"); }
    return node;
  }

  function locationCard(loc) {
    var title = loc.live ? "Lokasi langsung" : (loc.name || "Lokasi dibagikan");
    var lines = [el("strong.loc-title", { text: title })];
    if (loc.live && loc.name) lines.push(el("span.loc-name", { text: loc.name }));
    if (loc.address) lines.push(el("span.loc-addr", { text: loc.address }));

    var coords = fmtCoord(loc.lat) + ", " + fmtCoord(loc.lon);
    if (loc.accuracy) coords += " · ±" + loc.accuracy + " m";

    var link = el("a.loc-link", {
      href: mapsURL(loc.lat, loc.lon),
      target: "_blank",
      rel: "noopener noreferrer"
    }, [iconNode("external"), el("span", { text: "Buka di peta" })]);

    return el("div.loc-card", null, [
      el("div.loc-head", null, [iconNode("map"), el("div.loc-head-text", null, lines)]),
      el("div.loc-coords.num", { text: coords }),
      link
    ]);
  }

  function forwardRow(meta) {
    var label = meta.forward_from ? "Diteruskan dari " + meta.forward_from : "Diteruskan";
    return el("div.bubble-fwd", null, [iconNode("forward"), el("span", { text: label })]);
  }

  function actionsNode(m) {
    var btn = el("button.msg-menu-btn", {
      type: "button",
      "aria-haspopup": "menu",
      "aria-expanded": "false",
      "aria-label": "Aksi pesan"
    });
    btn.appendChild(iconNode("dots"));
    btn.addEventListener("click", function (e) {
      e.preventDefault(); e.stopPropagation();
      msgMenu.toggle(btn, m.id);
    });
    return el("div.msg-actions", null, btn);
  }

  function msgNode(m) {
    var out = !!m.from_me;
    var node = el("div.msg", { "class": "msg " + (out ? "is-out" : "is-in"), "data-source": m.source || (out ? "manual" : "incoming"), "data-id": m.id });
    var bubble = el("div.bubble");
    var meta0 = metaOf(m);
    var loc = locationOf(m);

    if (meta0.forwarded) bubble.appendChild(forwardRow(meta0));
    if (!out && S.chat && S.chat.is_group && m.sender_name) {
      bubble.appendChild(el("div.bubble-sender", { text: m.sender_name }));
    }
    if (loc) {
      bubble.appendChild(locationCard(loc));
    } else {
      var att = mediaNode(m);
      if (att) bubble.appendChild(att);
      // Teks pesan merangkap keterangan (caption) lampiran, jadi selalu di bawah.
      if (m.body) bubble.appendChild(bodyInto(el("div.bubble-text"), m.body));
      else if (!att) bubble.appendChild(el("div.bubble-text.dim", { text: "(pesan kosong)" }));
    }

    var meta = el("div.bubble-meta");
    var tag = sourceTag(m);
    if (tag) meta.insertAdjacentHTML("beforeend", tag);
    if (m.edited_at) {
      meta.appendChild(el("span.bubble-edited", {
        text: "disunting", title: "Disunting " + W.fmtDateTime(m.edited_at)
      }));
    }
    meta.appendChild(el("span", { text: W.fmtTime(m.timestamp || m.created_at), title: W.fmtDateTime(m.timestamp || m.created_at) }));
    var t = tick(m); if (t) meta.appendChild(t);
    bubble.appendChild(meta);

    node.appendChild(bubble);
    node.appendChild(actionsNode(m));
    return node;
  }

  /** ganti gelembung yang sudah ada di tempat; true kalau pesannya ketemu */
  function replaceMessage(upd) {
    if (!upd || !upd.id) return false;
    var i = -1;
    for (var k = 0; k < S.msgs.length; k++) if (S.msgs[k].id === upd.id) { i = k; break; }
    if (i < 0) return false;
    S.msgs[i] = upd;
    var old = qs('.msg[data-id="' + upd.id + '"]', threadEl);
    if (old && old.parentNode) old.parentNode.replaceChild(msgNode(upd), old);
    return true;
  }

  function atBottom() {
    return threadEl.scrollHeight - threadEl.scrollTop - threadEl.clientHeight < 80;
  }
  function scrollBottom(smooth) {
    S.stickBottom = true;
    threadEl.scrollTo({ top: threadEl.scrollHeight, behavior: smooth ? "smooth" : "auto" });
  }

  function renderThread() {
    threadEl.textContent = "";
    if (!S.msgs.length) {
      threadEl.appendChild(W.emptyState("Belum ada pesan", "Mulai percakapan dengan mengirim pesan pertama."));
      return;
    }
    var lastDay = null;
    S.msgs.forEach(function (m) {
      var d = new Date(m.timestamp || m.created_at);
      var key = isNaN(d.getTime()) ? "" : d.toDateString();
      if (key && key !== lastDay) {
        lastDay = key;
        threadEl.appendChild(el("div.day-sep", { text: W.dayLabel(d) }));
      }
      threadEl.appendChild(msgNode(m));
    });
  }

  function appendMessage(m) {
    // Pesan dengan id yang sama berarti pembaruan (mis. hasil sunting):
    // gelembungnya diganti di tempat, bukan ditambahkan lagi.
    if (replaceMessage(m)) return;
    var stick = atBottom();
    S.msgs.push(m);
    var empty = qs(".empty", threadEl);
    if (empty) { renderThread(); }
    else {
      var d = new Date(m.timestamp || m.created_at);
      var seps = qsa(".day-sep", threadEl);
      var lastSep = seps.length ? seps[seps.length - 1].textContent : null;
      if (!isNaN(d.getTime()) && W.dayLabel(d) !== lastSep) threadEl.appendChild(el("div.day-sep", { text: W.dayLabel(d) }));
      threadEl.appendChild(msgNode(m));
    }
    if (stick) scrollBottom(true);
    else qs("[data-scroll-bottom]").hidden = false;
  }

  function loadMessages(before) {
    if (!S.chat) return Promise.resolve();
    var p = new URLSearchParams();
    p.set("limit", "60");
    if (before) p.set("before", String(before));
    return W.api("GET", "/api/chats/" + S.chat.id + "/messages?" + p.toString()).then(function (rows) {
      rows = rows || [];
      if (before) {
        if (!rows.length) { S.hasMore = false; return; }
        var keep = threadEl.scrollHeight - threadEl.scrollTop;
        S.msgs = rows.concat(S.msgs);
        S.oldest = rows[0].id;
        if (rows.length < 60) S.hasMore = false;
        renderThread();
        threadEl.scrollTop = threadEl.scrollHeight - keep;
      } else {
        S.msgs = rows;
        S.oldest = rows.length ? rows[0].id : 0;
        S.hasMore = rows.length >= 60;
        renderThread();
        scrollBottom(false);
      }
    });
  }

  /* --------------------------------------------------------- header/info  */

  function paintHeader() {
    var c = S.chat;
    headEl.hidden = !c;
    composerEl.hidden = !c;
    if (!c) return;
    qs("[data-conv-avatar]").textContent = W.initials(displayName(c));
    qs("[data-conv-avatar]").className = "avatar" + (c.is_group ? " avatar-group" : "");
    qs("[data-conv-name]").textContent = displayName(c);
    /* Registered: the billing id, then the push name if it differs. Not
       registered: the push name, small, under the number that is now the
       title — and the raw JID when there is no name either, because an empty
       sub-line reads as a loading bug. */
    var alias = aliasOf(c);
    qs("[data-conv-jid]").textContent = c.customer_name
      ? ((c.customer_id ? "ID " + c.customer_id + " · " : "") + (c.name && c.name !== c.customer_name ? "WhatsApp: " + c.name : (c.jid || "")))
      : (alias ? "WhatsApp: " + alias : (c.jid || ""));
    var kind = qs("[data-conv-kind]");
    kind.hidden = false;
    kind.textContent = c.channel === "app" ? "Aplikasi" : (c.is_group ? "Grup" : "Pribadi");
    kind.className = "badge " + (c.is_group ? "badge-violet" : "badge-outline");
    // A chat handed to a supervisor is one the bot has stopped answering. The
    // reason already appears in the composer note and the info pane; the badge
    // puts it where someone scanning the header will see it.
    var sup = qs("[data-conv-supervisor]");
    // takeover_by survives the takeover window, so the badge also asks that the
    // chat is still off automatic. Otherwise it would keep claiming a handover
    // long after the AI took the conversation back.
    if (sup) sup.hidden = !(c.takeover_by === "supervisor" && (c.ai_mode || "auto") !== "auto");
    var toggle = qs("[data-ai-toggle]");
    toggle.dataset.mode = c.ai_mode || "auto";
    qs("[data-ai-label]").textContent = MODE_LABEL[c.ai_mode] || "AI aktif";
    qs("[data-pin]").classList.toggle("is-on", !!c.pinned);
    qs("[data-archive]").classList.toggle("is-on", !!c.archived);
    qs("[data-composer-note]").textContent = c.ai_mode === "manual"
      ? "Chat sedang diambil alih" + (c.takeover_by ? " oleh " + c.takeover_by : "") + "."
      : "Mengirim pesan akan mengambil alih chat dari AI.";
    paintInfo();
  }

  function row(dt, dd) {
    return el("div.info-row", null, [el("dt", { text: dt }), el("dd", { text: dd })]);
  }

  function paintInfo() {
    var c = S.chat; if (!c) return;
    var list = qs("[data-info-list]");
    list.textContent = "";
    if (c.customer_name) {
      list.appendChild(row("Nama di billing", c.customer_name));
      list.appendChild(row("ID pelanggan", c.customer_id || "—"));
    }
    list.appendChild(row("Nama WhatsApp", c.name || "—"));
    if (!c.customer_name && !c.is_group) {
      list.appendChild(row("Status", "Belum terdaftar sebagai pelanggan"));
    }
    list.appendChild(row("JID", c.jid || "—"));
    list.appendChild(row("Jenis", c.channel === "app" ? "Aplikasi pelanggan" : (c.is_group ? "Grup" : "Pribadi")));
    list.appendChild(row("Perangkat", (S.device && S.device.name) || c.device_id || "—"));
    list.appendChild(row("Mode AI", MODE_LABEL[c.ai_mode] || "—"));
    list.appendChild(row("Belum dibaca", W.fmtNum(c.unread || 0)));
    list.appendChild(row("Pesan terakhir", c.last_message_at ? W.fmtDateTime(c.last_message_at) : "—"));
    list.appendChild(row("Dibuat", c.created_at ? W.fmtDate(c.created_at) : "—"));
    qsa("[data-mode]", infoPane).forEach(function (b) {
      b.classList.toggle("btn-primary", b.dataset.mode === (c.ai_mode || "auto"));
    });
    qs("[data-takeover-note]").textContent = c.ai_mode === "manual"
      ? "Diambil alih" + (c.takeover_by ? " oleh " + c.takeover_by : "") +
        (c.takeover_until ? ", otomatis kembali ke AI " + W.relTime(c.takeover_until) + "." : ".")
      : c.ai_mode === "off" ? "AI tidak akan membalas chat ini." : "AI membalas otomatis sesuai agen perangkat.";
  }

  function openChat(id) {
    if (!id) return;
    if (!S.sending) clearFile();
    // The force-close offer belongs to one chat, not to the room.
    markFinishForce(qs("[data-finish]"), false);
    root.classList.add("show-conv");
    threadEl.textContent = "";
    W.skeletonRows(threadEl, 5, "sk-row");
    W.api("GET", "/api/chats/" + id).then(function (res) {
      S.chat = (res && res.chat) || res;
      S.device = res && res.device;
      S.msgs = []; S.hasMore = true;
      paintHeader();
      renderChats();
      history.replaceState(null, "", "/inbox?chat=" + S.chat.id);
      // A ?chat= link -- the one in an escalation message -- can point at a
      // chat on a device the remembered filter hides. The open conversation
      // wins: the filter follows it, so the chat an operator was sent to is
      // also visible in the list beside it. Opening a chat from the list
      // itself is a no-op here, since it already belongs to the filtered
      // device.
      var dev = S.chat && S.chat.device_id;
      if (S.deviceID && dev && dev !== S.deviceID) {
        S.deviceID = dev;
        rememberDevice(dev);
        var sel = qs("[data-device-filter]");
        if (sel) {
          sel.value = dev;
          if (W.select) W.select.refresh(sel);
        }
        loadChats(true);
      }
      return loadMessages(null);
    }).then(function () {
      if (S.chat && S.chat.unread > 0) markRead(true);
      loadMemory();
      loadMentions();
    }).catch(function (err) {
      threadEl.textContent = "";
      threadEl.appendChild(W.errorState(err.message, function () { openChat(id); }));
      W.toast(err.message, "error");
    });
  }

  /* --------------------------------------------------------- actions      */

  function patchChat(body, okMsg) {
    if (!S.chat) return;
    return W.api("PATCH", "/api/chats/" + S.chat.id, body).then(function (c) {
      S.chat = c || S.chat;
      upsertChat(S.chat);
      paintHeader();
      if (okMsg) W.toast(okMsg, "success");
    }).catch(function (e) { W.toast(e.message, "error"); });
  }

  function markRead(silent) {
    if (!S.chat) return;
    W.api("POST", "/api/chats/" + S.chat.id + "/read").then(function () {
      S.chat.unread = 0;
      upsertChat(S.chat);
      if (!silent) W.toast("Ditandai sudah dibaca.", "success");
    }).catch(function (e) { if (!silent) W.toast(e.message, "error"); });
  }

  function setMode(mode) {
    if (!S.chat) return;
    var body = { mode: mode };
    if (mode === "manual") body.minutes = 30;
    W.api("POST", "/api/chats/" + S.chat.id + "/mode", body).then(function (c) {
      S.chat = c || S.chat;
      upsertChat(S.chat);
      paintHeader();
      W.toast("Mode AI: " + (MODE_LABEL[mode] || mode) + ".", "success");
    }).catch(function (e) { W.toast(e.message, "error"); });
  }

  /* ------------------------------------------------------ kirim lampiran */

  var fileInput = qs("[data-file-input]");
  var attachWrap = qs("[data-attach-preview]");
  var attachThumb = qs("[data-attach-thumb]");
  var attachName = qs("[data-attach-name]");
  var attachSub = qs("[data-attach-sub]");
  var attachClear = qs("[data-attach-clear]");
  var attachBtn = qs("[data-attach]");
  var uploadBar = qs("[data-upload-bar]");
  var uploadFill = qs("[data-upload-fill]");
  var basePlaceholder = inputEl.getAttribute("placeholder") || "";

  function setProgress(pct) {
    if (!uploadBar || !uploadFill) return;
    if (pct === null || pct === undefined || pct < 0) {
      uploadBar.hidden = true;
      uploadFill.style.width = "0%";
      uploadBar.removeAttribute("aria-valuenow");
      return;
    }
    var v = Math.max(0, Math.min(100, Math.round(pct)));
    uploadBar.hidden = false;
    uploadFill.style.width = v + "%";
    uploadBar.setAttribute("aria-valuenow", String(v));
  }

  function clearFile() {
    if (S.fileURL) { try { URL.revokeObjectURL(S.fileURL); } catch (e) { /* noop */ } S.fileURL = null; }
    S.file = null;
    if (fileInput) fileInput.value = "";
    if (attachWrap) attachWrap.hidden = true;
    if (attachThumb) attachThumb.textContent = "";
    inputEl.setAttribute("placeholder", basePlaceholder || "");
    setProgress(-1);
  }

  function paintAttach() {
    var f = S.file;
    if (!f || !attachWrap) return;
    attachWrap.hidden = false;
    var isImg = (f.type || "").indexOf("image/") === 0;
    if (attachThumb) {
      attachThumb.textContent = "";
      if (isImg && window.URL && URL.createObjectURL) {
        S.fileURL = URL.createObjectURL(f);
        attachThumb.appendChild(el("img", { src: S.fileURL, alt: "" }));
      } else {
        attachThumb.appendChild(iconNode(isImg ? "image" : "file"));
      }
    }
    var info = { name: String(f.name || "lampiran"), mime: String(f.type || ""), size: Number(f.size) || 0 };
    if (attachName) { attachName.textContent = info.name; attachName.title = info.name; }
    if (attachSub) {
      var bits = [];
      var tl = typeLabel(info, isImg ? "image" : "document"); if (tl) bits.push(tl);
      var sz = fmtBytes(info.size); if (sz) bits.push(sz);
      bits.push("keterangan opsional di kotak pesan");
      attachSub.textContent = bits.join(" · ");
    }
    inputEl.setAttribute("placeholder", "Tulis keterangan untuk lampiran (opsional)…");
  }

  function pickFile(f) {
    clearFile();
    if (!f) return;
    if (f.size > MAX_UPLOAD) {
      W.toast("Berkas terlalu besar (" + fmtBytes(f.size) + "). Batas aman " + fmtBytes(MAX_UPLOAD) + ".", "error");
      return;
    }
    if (f.size === 0) { W.toast("Berkas itu kosong.", "warn"); return; }
    S.file = f;
    paintAttach();
    inputEl.focus();
  }

  /**
   * uploadMedia mengirim berkas sebagai multipart/form-data lewat
   * XMLHttpRequest, bukan W.api(): hanya XHR yang melaporkan kemajuan unggahan,
   * dan foto lewat jaringan lambat butuh itu. Penanganan galat dan 401 dibuat
   * sama persis dengan W.api supaya pesannya seragam.
   */
  function uploadMedia(chatID, file, caption, onProgress) {
    return new Promise(function (resolve, reject) {
      var fd = new FormData();
      fd.append("file", file, file.name || "lampiran");
      if (caption) fd.append("caption", caption);

      var xhr = new XMLHttpRequest();
      xhr.open("POST", "/api/chats/" + encodeURIComponent(chatID) + "/media", true);
      xhr.withCredentials = true;
      // Content-Type sengaja tidak diisi: peramban yang menuliskan boundary.
      xhr.setRequestHeader("X-Requested-With", "fetch");
      xhr.setRequestHeader("Accept", "application/json");
      if (xhr.upload && onProgress) {
        xhr.upload.addEventListener("progress", function (ev) {
          if (!ev.lengthComputable || !ev.total) return;
          onProgress(Math.min(99, ev.loaded / ev.total * 100));
        });
        xhr.upload.addEventListener("load", function () { onProgress(100); });
      }
      xhr.addEventListener("error", function () { reject(new Error("Tidak dapat menghubungi server. Periksa koneksi Anda.")); });
      xhr.addEventListener("timeout", function () { reject(new Error("Waktu unggah habis. Coba lagi.")); });
      xhr.addEventListener("abort", function () { reject(new Error("Unggahan dibatalkan.")); });
      xhr.addEventListener("load", function () {
        if (xhr.status === 401) {
          location.href = "/login?next=" + encodeURIComponent(location.pathname + location.search);
          reject(new Error("Sesi berakhir, silakan masuk lagi."));
          return;
        }
        var raw = xhr.responseText || "";
        var data = null;
        try { data = raw ? JSON.parse(raw) : null; } catch (e) { data = null; }
        if (xhr.status >= 200 && xhr.status < 300) { resolve(data); return; }
        var msg = (data && data.error) || (raw ? String(raw).slice(0, 180) : "") ||
          ("Permintaan gagal (" + xhr.status + ")");
        reject(new Error(msg));
      });
      xhr.send(fd);
    });
  }

  function sendMedia() {
    if (!S.chat || S.sending || !S.file) return;
    var file = S.file;
    var caption = inputEl.value.trim();
    S.sending = true;
    var btn = qs("[data-send]");
    var undo = W.busy(btn, "Mengirim");
    if (attachClear) attachClear.disabled = true;
    if (attachBtn) attachBtn.disabled = true;
    setProgress(0);

    uploadMedia(S.chat.id, file, caption, setProgress).then(function (m) {
      inputEl.value = ""; grow();
      clearFile();
      if (m && m.id) appendMessage(m);
      if (S.chat) { S.chat.ai_mode = "manual"; paintHeader(); }
      W.toast("Lampiran terkirim.", "success");
    }).catch(function (e) {
      setProgress(-1);
      W.toast(e.message || "Lampiran gagal dikirim.", "error");
    }).then(function () {
      undo();
      S.sending = false;
      if (attachClear) attachClear.disabled = false;
      if (attachBtn) attachBtn.disabled = false;
      inputEl.focus();
    });
  }

  function send() {
    if (!S.chat || S.sending) return;
    if (S.file) { sendMedia(); return; }
    var text = inputEl.value.trim();
    if (!text) { inputEl.focus(); return; }
    S.sending = true;
    var btn = qs("[data-send]");
    var undo = W.busy(btn, "Mengirim");
    W.api("POST", "/api/chats/" + S.chat.id + "/messages", { text: text }).then(function (m) {
      inputEl.value = ""; grow();
      if (m && m.id) appendMessage(m);
      S.chat.ai_mode = "manual";
      paintHeader();
    }).catch(function (e) { W.toast(e.message, "error"); })
      .then(function () { undo(); S.sending = false; inputEl.focus(); });
  }

  function suggest() {
    if (!S.chat) return;
    var btn = qs("[data-suggest]");
    var undo = W.busy(btn);
    W.api("POST", "/api/chats/" + S.chat.id + "/suggest", { hint: inputEl.value.trim() }).then(function (res) {
      var draft = (res && res.text) || "";
      if (!draft) { W.toast("AI tidak memberikan saran.", "warn"); return; }
      inputEl.value = draft; grow(); inputEl.focus();
      inputEl.setSelectionRange(draft.length, draft.length);
      W.toast("Saran AI dimuat — periksa sebelum mengirim.", "info");
    }).catch(function (e) { W.toast(e.message, "error"); }).then(undo);
  }

  /* ----------------------------------------------------- ingatan AI       */

  /* The assistant writes its own memory in the background. This panel is the
     only place a human can read it, correct it, or take it away -- which is
     the whole reason it exists: a note nobody can see is a note nobody can
     fix, and this one is read back to a customer. */

  var memSection = qs("[data-memory-section]");

  function memoryChip(f) {
    var text = f.key + ": " + f.value;
    return el("li.target-chip", { title: text + " (" + (f.source === "operator" ? "catatan operator" : "ditulis AI") + ")" }, [
      el("span.target-chip-name", { text: text }),
      el("button.target-chip-x", {
        type: "button", "aria-label": "Hapus catatan " + f.key,
        onclick: function () { deleteFact(f.key); }
      }, "\u00d7")
    ]);
  }

  function paintMemory(d) {
    if (!memSection) return;
    var meta = qs("[data-memory-meta]"), sum = qs("[data-memory-summary]");
    var facts = qs("[data-memory-facts]"), sel = qs("[data-memory-key]");
    meta.textContent = d.updated_at
      ? "diperbarui " + d.updated_at + (d.turns ? " · " + W.fmtNum(d.turns) + " pesan" : "")
      : "belum pernah dirangkum";
    sum.textContent = d.summary || "Belum ada ringkasan.";
    sum.classList.toggle("dim", !d.summary);
    facts.textContent = "";
    (d.facts || []).forEach(function (f) { facts.appendChild(memoryChip(f)); });

    // The key list comes from the server so the form can only offer the keys
    // the summariser itself writes; a second vocabulary here would drift.
    var keep = sel.value;
    sel.textContent = "";
    (d.keys || []).forEach(function (k) {
      sel.appendChild(el("option", { value: k.key, text: k.key, title: k.what }));
    });
    if (keep) sel.value = keep;
    hintForKey(d);
    memSection.dataset.keys = JSON.stringify(d.keys || []);
    qs("[data-memory-refresh]").disabled = !d.enabled;
    if (!d.enabled) qs("[data-memory-hint]").textContent = "Ingatan dimatikan di Pengaturan — catatan lama masih bisa dikoreksi atau dihapus.";
  }

  function hintForKey(d) {
    var keys = d && d.keys;
    if (!keys) { try { keys = JSON.parse(memSection.dataset.keys || "[]"); } catch (e) { keys = []; } }
    var want = qs("[data-memory-key]").value;
    var hint = "";
    keys.forEach(function (k) { if (k.key === want) hint = k.what; });
    if (d && d.enabled === false) return;
    qs("[data-memory-hint]").textContent = hint;
  }

  /* Who is tagged in this conversation. Fetched once per chat because the
     answer covers the whole chat, so scrolling back needs no second call. A
     failure is silent: unresolved mentions still render as numbers, which is
     exactly what they did before. */
  function loadMentions() {
    if (!S.chat) return;
    var id = S.chat.id;
    W.api("GET", "/api/chats/" + id + "/mentions").then(function (res) {
      if (!S.chat || S.chat.id !== id) return;   // operator moved on
      S.mentions = (res && res.mentions) || {};
      if (!Object.keys(S.mentions).length) return;
      /* The thread is already drawn, so naming the tags means drawing it
         again — and renderThread rebuilds the container, which would throw the
         reader back to the top. Only the labels change, so the old offset is
         still the right one. */
      var wasBottom = atBottom(), keepTop = threadEl.scrollTop;
      renderThread();
      if (wasBottom) scrollBottom(false);
      else threadEl.scrollTop = keepTop;
    }).catch(function () { S.mentions = {}; });
  }

  /* "Selesaikan": close the follow-up, close the hand-over, give the chat back
     to the bot, clear the unread badge. Four things operators were doing one
     at a time in four places, each easy to forget. */
  /* The button is "Selesaikan", but a chat that is still being checked is not
     finished — so the server may answer "diproses" instead of closing anything.
     That is not an error and it is not a half-success: the follow-up moves to
     sedang diproses, nothing is closed, and the operator is told what is still
     missing. Clicking again then offers to close it anyway, because a check
     that never comes back must not trap the conversation. */
  function finishChat(btn) {
    if (!S.chat) return;
    var c = S.chat;
    var force = btn.getAttribute("data-finish-force") === "1";
    var ask = force
      ? W.confirmDialog("Tutup walau pengecekan belum selesai?",
          "Pengecekan chat ini belum ada hasilnya. Menutup sekarang berarti tindak lanjut ditutup tanpa hasil pengecekan, " +
          "eskalasi yang masih terbuka ikut ditutup, dan chat dikembalikan ke bot. Isi chat tidak dihapus dan tidak diarsipkan.",
          { danger: true, confirmText: "Tutup saja" })
      : W.confirmDialog("Selesaikan chat ini?",
          "Tindak lanjut dan eskalasi yang masih terbuka ditutup, chat dikembalikan ke bot, dan tanda belum dibaca dibersihkan. " +
          "Kalau pengecekannya belum ada hasil, chat tidak ditutup — hanya ditandai sedang diproses. " +
          "Isi chat tidak dihapus dan tidak diarsipkan.",
          { danger: false, confirmText: "Selesaikan" });
    ask.then(function (ok) {
      if (!ok) return;
      var undo = W.busy(btn, force ? "Menutup" : "Menyelesaikan");
      var pending = false;
      return W.api("POST", "/api/chats/" + c.id + "/finish", force ? { force: true } : {})
        .then(function (res) {
          pending = res.mode === "progress";
          if (pending) {
            W.toast("Chat belum ditutup — " + (res.reason || "pengecekan belum selesai") +
              ". Tindak lanjut ditandai sedang diproses.", "info");
          } else {
            var did = [];
            if (res.followup) did.push("tindak lanjut ditutup");
            if (res.escalation) did.push("eskalasi ditutup");
            if (res.released) did.push("dikembalikan ke bot");
            W.toast(did.length ? "Selesai: " + did.join(", ") + "." : "Chat ditandai selesai.", "success");
          }
          if (res.chat) { S.chat = res.chat; upsertChat(S.chat); paintHeader(); }
          return loadChats(true);
        })
        .catch(function (e) { W.toast(e.message, "error"); })
        // After the busy state, never before: W.busy restores the label it
        // saved, which would undo the relabelling.
        .then(undo)
        .then(function () { markFinishForce(btn, pending); });
    });
  }

  /* Carries the "still checking" answer on the button itself, so the second
     click is the one that may close it. Reset whenever a chat is opened. */
  function markFinishForce(btn, on) {
    if (!btn) return;
    btn.setAttribute("data-finish-force", on ? "1" : "0");
    var lab = qs("span", btn);
    if (lab) lab.textContent = on ? "Tutup saja" : "Selesaikan";
    btn.title = on
      ? "Pengecekan belum selesai — tekan untuk menutup chat ini juga"
      : "Tutup tindak lanjut & eskalasi, kembalikan chat ke bot";
  }

  function loadMemory() {
    if (!memSection) return;
    var c = S.chat;
    // Nothing is remembered about a group, so there is nothing to show.
    memSection.hidden = !c || !!c.is_group;
    if (memSection.hidden) return;
    W.api("GET", "/api/chats/" + c.id + "/memory")
      .then(paintMemory)
      .catch(function (e) {
        qs("[data-memory-summary]").textContent = e.message;
        qs("[data-memory-meta]").textContent = "";
      });
  }

  function saveFact() {
    if (!S.chat) return;
    var key = qs("[data-memory-key]").value;
    var input = qs("[data-memory-value]");
    var value = input.value.trim();
    if (!key) return;
    var undo = W.busy(qs("[data-memory-save]"), "Menyimpan");
    W.api("POST", "/api/chats/" + S.chat.id + "/memory/facts", { key: key, value: value })
      .then(function (d) {
        input.value = "";
        paintMemory(d);
        W.toast(value ? "Catatan disimpan." : "Catatan dihapus.", "success");
      })
      .catch(function (e) { W.toast(e.message, "error"); })
      .then(undo);
  }

  function deleteFact(key) {
    if (!S.chat) return;
    W.api("DELETE", "/api/chats/" + S.chat.id + "/memory/facts/" + encodeURIComponent(key))
      .then(paintMemory)
      .catch(function (e) { W.toast(e.message, "error"); });
  }

  function refreshMemory() {
    if (!S.chat) return;
    var undo = W.busy(qs("[data-memory-refresh]"), "Merangkum");
    W.api("POST", "/api/chats/" + S.chat.id + "/memory/refresh")
      .then(function (d) { paintMemory(d); W.toast("Ingatan diperbarui.", "success"); })
      .catch(function (e) { W.toast(e.message, "error"); })
      .then(undo);
  }

  function forgetMemory() {
    if (!S.chat) return;
    W.confirmDialog("Lupakan ingatan percakapan ini?",
      "Ringkasan dan semua catatan dihapus. Isi chat tidak dihapus.",
      { confirmText: "Lupakan" }).then(function (ok) {
        if (!ok) return;
        W.api("DELETE", "/api/chats/" + S.chat.id + "/memory")
          .then(function (d) { paintMemory(d); W.toast("Ingatan dihapus.", "success"); })
          .catch(function (e) { W.toast(e.message, "error"); });
      });
  }

  function makeReport() {
    if (!S.chat) return;
    var btn = qs("[data-make-report]");
    var undo = W.busy(btn, "Menyusun");
    W.api("POST", "/api/chats/" + S.chat.id + "/report", {
      hours: Number(qs("[data-report-hours]").value) || 24,
      prompt: qs("[data-report-prompt]").value.trim()
    }).then(function (rep) {
      W.toast("Laporan dibuat.", "success");
      if (rep && rep.id) location.href = "/reports/" + rep.id;
    }).catch(function (e) { W.toast(e.message, "error"); }).then(undo);
  }

  /* --------------------------------------------------------- menu aksi    */

  /* Satu panel dipakai ulang untuk semua gelembung. Panel ditempel ke <body>
     dengan position:fixed supaya tidak terpotong oleh thread yang menggulir. */
  var msgMenu = (function () {
    var panel = null, trigger = null;

    function ensure() {
      if (panel) return panel;
      panel = el("div.dropdown.msg-menu", { role: "menu", hidden: true, "aria-label": "Aksi pesan" });
      panel.addEventListener("click", function (e) { e.stopPropagation(); });
      panel.addEventListener("keydown", function (e) {
        var items = qsa('[role="menuitem"]', panel);
        var i = items.indexOf(document.activeElement);
        if (e.key === "Escape") { e.preventDefault(); close(true); }
        else if (e.key === "Tab") { close(false); }
        else if (e.key === "ArrowDown") { e.preventDefault(); if (items.length) items[(i + 1 + items.length) % items.length].focus(); }
        else if (e.key === "ArrowUp") { e.preventDefault(); if (items.length) items[(i - 1 + items.length) % items.length].focus(); }
        else if (e.key === "Home") { e.preventDefault(); if (items.length) items[0].focus(); }
        else if (e.key === "End") { e.preventDefault(); if (items.length) items[items.length - 1].focus(); }
      });
      document.body.appendChild(panel);
      return panel;
    }

    function isOpen() { return !!(panel && !panel.hidden); }

    function close(refocus) {
      if (!isOpen()) return;
      panel.hidden = true;
      panel.textContent = "";
      var t = trigger;
      trigger = null;
      if (t) {
        t.setAttribute("aria-expanded", "false");
        if (refocus && document.contains(t)) t.focus();
      }
    }

    function place(btn) {
      var r = btn.getBoundingClientRect();
      panel.style.left = "0px";
      panel.style.top = "0px";
      var w = panel.offsetWidth, h = panel.offsetHeight;
      var left = Math.min(Math.max(8, r.left + r.width / 2 - w / 2), window.innerWidth - w - 8);
      var top = r.bottom + 6;
      if (top + h > window.innerHeight - 8) top = Math.max(8, r.top - h - 6);
      panel.style.left = Math.round(left) + "px";
      panel.style.top = Math.round(top) + "px";
    }

    function item(label, iconName, onPick, danger) {
      var b = el("button.dropdown-item" + (danger ? ".is-danger" : ""), {
        type: "button", role: "menuitem"
      }, [iconNode(iconName), el("span", { text: label })]);
      b.addEventListener("click", function () { close(false); onPick(); });
      return b;
    }

    function open(btn, id) {
      ensure();
      var m = findMsg(id);
      if (!m) { W.toast("Pesan tidak ditemukan lagi.", "warn"); return; }
      panel.textContent = "";

      var loc = locationOf(m);
      var copyable = m.body || (loc ? fmtCoord(loc.lat) + ", " + fmtCoord(loc.lon) : "");
      if (copyable) panel.appendChild(item("Salin teks", "copy", function () { W.copyText(copyable); }));
      if (hasMedia(m) && mediaStored(m)) {
        panel.appendChild(item("Unduh lampiran", "download", function () {
          var info = fileInfo(m);
          var a = el("a", { href: mediaURL(m), download: info.name || "", target: "_blank", rel: "noopener noreferrer" });
          document.body.appendChild(a); a.click(); a.remove();
        }));
      }
      panel.appendChild(item("Teruskan", "forward", function () { openForwardDialog(m); }));
      if (canEdit(m)) panel.appendChild(item("Edit", "edit", function () { openEditDialog(m); }));

      trigger = btn;
      btn.setAttribute("aria-expanded", "true");
      panel.hidden = false;
      place(btn);
      var first = qs('[role="menuitem"]', panel);
      if (first) first.focus();
    }

    function toggle(btn, id) {
      if (isOpen() && trigger === btn) { close(true); return; }
      close(false);
      open(btn, id);
    }

    document.addEventListener("click", function () { close(false); });
    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && isOpen()) { e.preventDefault(); close(true); }
    });
    window.addEventListener("resize", function () { close(false); });
    if (threadEl) threadEl.addEventListener("scroll", function () { close(false); });

    return { toggle: toggle, close: close };
  })();

  /* --------------------------------------------------------- kirim lokasi */

  /** navigator.geolocation dengan batas waktu sendiri, selalu selesai */
  function currentPosition(timeoutMs) {
    var limit = timeoutMs || 12000;
    return new Promise(function (resolve, reject) {
      if (!navigator.geolocation) {
        reject(new Error("Peramban ini tidak mendukung lokasi otomatis. Isi koordinat secara manual."));
        return;
      }
      var settled = false;
      var timer = setTimeout(function () {
        if (settled) return;
        settled = true;
        reject(new Error("Waktu habis saat mengambil lokasi. Isi koordinat secara manual."));
      }, limit);
      navigator.geolocation.getCurrentPosition(function (pos) {
        if (settled) return;
        settled = true; clearTimeout(timer);
        resolve({
          lat: pos.coords.latitude,
          lon: pos.coords.longitude,
          accuracy: pos.coords.accuracy ? Math.round(pos.coords.accuracy) : 0
        });
      }, function (err) {
        if (settled) return;
        settled = true; clearTimeout(timer);
        var msg = "Lokasi perangkat tidak bisa dibaca. Isi koordinat secara manual.";
        if (err && err.code === 1) msg = "Izin lokasi ditolak. Isi lintang dan bujur secara manual, atau tempel tautan Google Maps.";
        else if (err && err.code === 3) msg = "Waktu habis saat mengambil lokasi. Isi koordinat secara manual.";
        reject(new Error(msg));
      }, { enableHighAccuracy: true, timeout: limit, maximumAge: 60000 });
    });
  }

  function openLocationDialog() {
    if (!S.chat) { W.toast("Pilih percakapan dulu.", "warn"); return; }

    var pasteIn = el("input.input", {
      type: "text", id: "locPaste", autocomplete: "off",
      placeholder: "https://maps.google.com/… atau -6.200000, 106.816666"
    });
    var latIn = el("input.input", { type: "text", id: "locLat", inputmode: "decimal", autocomplete: "off", placeholder: "-6.200000" });
    var lonIn = el("input.input", { type: "text", id: "locLon", inputmode: "decimal", autocomplete: "off", placeholder: "106.816666" });
    var nameIn = el("input.input", { type: "text", id: "locName", autocomplete: "off", placeholder: "Kantor Pusat" });
    var addrIn = el("input.input", { type: "text", id: "locAddr", autocomplete: "off", placeholder: "Jl. Jenderal Sudirman No. 1" });
    var geoBtn = el("button.btn.btn-sm", { type: "button" }, [iconNode("crosshair"), el("span", { text: "Pakai lokasi saya" })]);
    var preview = el("div.loc-preview");
    var sendBtn = el("button.btn.btn-primary", { type: "button", text: "Kirim lokasi" });
    var accuracy = 0;

    function coords() {
      var la = latIn.value.trim().replace(",", "."), lo = lonIn.value.trim().replace(",", ".");
      if (!la || !lo) return null;
      return parseCoords(la + ", " + lo);
    }
    function paint() {
      preview.textContent = "";
      var c = coords();
      if (!c) {
        preview.appendChild(el("span.dim", { text: "Belum ada koordinat yang sah. Lintang -90..90, bujur -180..180." }));
        sendBtn.disabled = true;
        return;
      }
      sendBtn.disabled = false;
      preview.appendChild(el("span.num", { text: fmtCoord(c.lat) + ", " + fmtCoord(c.lon) }));
      preview.appendChild(el("a.loc-link", {
        href: mapsURL(c.lat, c.lon), target: "_blank", rel: "noopener noreferrer"
      }, [iconNode("external"), el("span", { text: "Pratinjau di peta" })]));
    }
    function setCoords(c) {
      latIn.value = fmtCoord(c.lat);
      lonIn.value = fmtCoord(c.lon);
      paint();
    }

    pasteIn.addEventListener("input", function () {
      var c = parseCoords(pasteIn.value);
      if (c) { accuracy = 0; setCoords(c); }
    });
    pasteIn.addEventListener("paste", function () {
      setTimeout(function () {
        var c = parseCoords(pasteIn.value);
        if (c) { accuracy = 0; setCoords(c); W.toast("Koordinat diambil dari tautan.", "success"); }
        else if (pasteIn.value.trim()) W.toast("Tautan itu tidak memuat koordinat. Isi manual di bawah.", "warn");
      }, 0);
    });
    latIn.addEventListener("input", function () { accuracy = 0; paint(); });
    lonIn.addEventListener("input", function () { accuracy = 0; paint(); });

    geoBtn.addEventListener("click", function () {
      var undo = W.busy(geoBtn, "Mencari lokasi");
      currentPosition(12000).then(function (p) {
        accuracy = p.accuracy || 0;
        setCoords(p);
        W.toast("Lokasi perangkat terbaca.", "success");
      }).catch(function (e) {
        W.toast(e.message, "warn");
        latIn.focus();
      }).then(function () { undo(); });
    });

    var body = el("div.stack", null, [
      el("div.field", null, [
        el("label", { "for": "locPaste", text: "Tempel tautan Google Maps" }),
        pasteIn,
        el("p.field-hint", { text: "Koordinat diurai otomatis dari tautan peta, atau tulis langsung “-6.2, 106.8”." })
      ]),
      el("div.form-grid", null, [
        el("div.field", null, [el("label", { "for": "locLat", text: "Lintang (latitude)" }), latIn]),
        el("div.field", null, [el("label", { "for": "locLon", text: "Bujur (longitude)" }), lonIn])
      ]),
      el("div.row", null, [geoBtn]),
      el("div.form-grid", null, [
        el("div.field", null, [el("label", { "for": "locName", text: "Nama tempat (opsional)" }), nameIn]),
        el("div.field", null, [el("label", { "for": "locAddr", text: "Alamat (opsional)" }), addrIn])
      ]),
      el("div.field", null, [el("span.label", { text: "Pratinjau" }), preview])
    ]);

    sendBtn.addEventListener("click", function () {
      var c = coords();
      if (!c) { W.toast("Koordinat belum sah.", "error"); latIn.focus(); return; }
      var undo = W.busy(sendBtn, "Mengirim");
      W.api("POST", "/api/chats/" + S.chat.id + "/location", {
        lat: c.lat, lon: c.lon,
        name: nameIn.value.trim(),
        address: addrIn.value.trim()
      }).then(function (m) {
        W.modal.close();
        if (m && m.id) appendMessage(m);
        if (S.chat) { S.chat.ai_mode = "manual"; paintHeader(); }
        W.toast("Lokasi terkirim.", "success");
      }).catch(function (e) {
        W.toast(e.message, "error");
      }).then(function () { undo(); });
    });

    W.modal.open({
      title: "Kirim lokasi",
      body: body,
      footer: [el("button.btn", { type: "button", text: "Batal", "data-modal-dismiss": true }), sendBtn]
    });
    paint();
  }

  /* --------------------------------------------------------- teruskan     */

  function openForwardDialog(m) {
    var selected = [];
    var searchIn = el("input.input", { type: "search", id: "fwdSearch", autocomplete: "off", placeholder: "Cari nama atau nomor…" });
    var listBox = el("div.fwd-list", { role: "group", "aria-label": "Pilih chat tujuan" });
    var countNote = el("p.field-hint", { text: "Belum ada tujuan dipilih. Maksimal " + MAX_TARGETS + " chat." });
    var sendBtn = el("button.btn.btn-primary", { type: "button", text: "Kirim ke 0 chat", disabled: true });
    var rows = [];

    function syncButton() {
      sendBtn.textContent = "Kirim ke " + selected.length + " chat";
      sendBtn.disabled = selected.length === 0;
      countNote.textContent = selected.length
        ? selected.length + " dari maksimal " + MAX_TARGETS + " tujuan dipilih."
        : "Belum ada tujuan dipilih. Maksimal " + MAX_TARGETS + " chat.";
    }

    function rowFor(c) {
      var box = el("input", { type: "checkbox", value: String(c.id) });
      box.addEventListener("change", function () {
        if (box.checked) {
          if (selected.length >= MAX_TARGETS) {
            box.checked = false;
            W.toast("Maksimal " + MAX_TARGETS + " tujuan sekali teruskan.", "warn");
            return;
          }
          selected.push(c.id);
        } else {
          selected = selected.filter(function (x) { return x !== c.id; });
        }
        syncButton();
      });
      var label = el("label.fwd-item", null, [
        box,
        el("span.avatar.avatar-sm" + (c.is_group ? ".avatar-group" : ""), { text: W.initials(displayName(c)), "aria-hidden": "true" }),
        el("span.grow", null, [
          el("strong", { text: displayName(c) }),
          el("small", {
            text: (c.is_group ? "Grup" : "Pribadi") +
              (aliasOf(c) ? " \u00b7 WhatsApp: " + aliasOf(c) : "") + " \u00b7 " + (c.jid || "")
          })
        ])
      ]);
      // Baris disaring dengan atribut `hidden` pada pembungkus polos ini,
      // supaya tidak ada aturan CSS `display` yang perlu dilawan.
      return el("div.fwd-row", null, label);
    }

    function filter() {
      var q = searchIn.value.trim().toLowerCase();
      var shown = 0;
      rows.forEach(function (r) {
        var hit = !q || r.key.indexOf(q) >= 0;
        r.node.hidden = !hit;
        if (hit) shown++;
      });
      var empty = qs(".fwd-empty", listBox);
      if (empty) empty.hidden = shown > 0;
    }

    var body = el("div.stack", null, [
      el("p.muted.small", { text: "Teruskan pesan ini ke percakapan lain. Media belum bisa diteruskan." }),
      el("div.field", null, [el("label", { "for": "fwdSearch", text: "Cari chat tujuan" }), searchIn]),
      listBox,
      countNote
    ]);

    sendBtn.addEventListener("click", function () {
      if (!selected.length) return;
      var undo = W.busy(sendBtn, "Meneruskan");
      W.api("POST", "/api/chats/" + (m.chat_id || (S.chat && S.chat.id)) + "/forward", {
        message_id: m.id, targets: selected.slice()
      }).then(function (res) {
        var sent = (res && Number(res.sent)) || 0;
        var failed = (res && res.failed) || [];
        W.modal.close();
        if (sent > 0) W.toast("Pesan diteruskan ke " + sent + " chat.", failed.length ? "warn" : "success");
        if (failed.length) {
          var lines = failed.map(function (f) {
            return chatNameByID(f.chat_id) + " (" + (f.error || "gagal") + ")";
          });
          W.toast("Gagal ke " + failed.length + " chat: " + lines.join("; "), "error");
        }
        if (!sent && !failed.length) W.toast("Tidak ada pesan yang terkirim.", "warn");
        ((res && res.messages) || []).forEach(function (nm) {
          if (nm && S.chat && nm.chat_id === S.chat.id) appendMessage(nm);
        });
        loadChats(true);
      }).catch(function (e) {
        W.toast(e.message, "error");
      }).then(function () { undo(); });
    });

    W.modal.open({
      title: "Teruskan pesan",
      body: body,
      footer: [el("button.btn", { type: "button", text: "Batal", "data-modal-dismiss": true }), sendBtn]
    });

    W.skeletonRows(listBox, 5, "sk-row");
    W.api("GET", "/api/chats?limit=200&archived=0").then(function (all) {
      listBox.textContent = "";
      rows = [];
      (all || []).forEach(function (c) {
        var node = rowFor(c);
        listBox.appendChild(node);
        rows.push({
          node: node,
          key: [c.name, c.customer_name, c.customer_id, displayName(c), c.jid].join(" ").toLowerCase()
        });
      });
      listBox.appendChild(el("p.fwd-empty.muted.small", { text: "Tidak ada chat yang cocok.", hidden: true }));
      if (!rows.length) {
        listBox.textContent = "";
        listBox.appendChild(el("p.muted.small", { text: "Belum ada percakapan lain." }));
      }
      searchIn.addEventListener("input", W.debounce(filter, 160));
    }).catch(function (e) {
      listBox.textContent = "";
      listBox.appendChild(W.errorState(e.message));
    });
  }

  /* --------------------------------------------------------- edit pesan   */

  function openEditDialog(m) {
    var ta = el("textarea.textarea", { rows: 5, id: "editBody", autofocus: true, maxlength: String(MAX_TEXT) });
    ta.value = m.body || "";
    var counter = el("p.counter");
    var saveBtn = el("button.btn.btn-primary", { type: "button", text: "Simpan perubahan" });

    function paint() {
      counter.textContent = ta.value.length + " / " + MAX_TEXT + " karakter";
      saveBtn.disabled = !ta.value.trim().length;
    }
    ta.addEventListener("input", paint);

    var body = el("div.stack", null, [
      el("p.muted.small", { text: "WhatsApp hanya mengizinkan sunting sampai 15 menit setelah pesan terkirim." }),
      el("div.field", null, [el("label", { "for": "editBody", text: "Isi pesan" }), ta, counter])
    ]);

    saveBtn.addEventListener("click", function () {
      var text = ta.value.trim();
      if (!text) { W.toast("Teks pesan tidak boleh kosong.", "error"); ta.focus(); return; }
      if (!canEdit(findMsg(m.id) || m)) {
        W.toast("Pesan ini sudah lewat batas 15 menit.", "error");
        return;
      }
      var undo = W.busy(saveBtn, "Menyimpan");
      W.api("PATCH", "/api/messages/" + m.id, { text: text }).then(function (upd) {
        W.modal.close();
        if (upd && upd.id) {
          if (!replaceMessage(upd)) appendMessage(upd);
        } else {
          var cur = findMsg(m.id);
          if (cur) {
            cur.body = text;
            cur.edited_at = new Date().toISOString();
            replaceMessage(cur);
          }
        }
        W.toast("Pesan diperbarui.", "success");
      }).catch(function (e) {
        W.toast(e.message, "error");
      }).then(function () { undo(); });
    });

    W.modal.open({
      title: "Edit pesan",
      body: body,
      footer: [el("button.btn", { type: "button", text: "Batal", "data-modal-dismiss": true }), saveBtn],
      onMount: function () { paint(); }
    });
  }

  /* --------------------------------------------------------- composer     */

  function grow() {
    inputEl.style.setProperty("--ta-h", "auto");
    inputEl.style.setProperty("--ta-h", Math.min(inputEl.scrollHeight, 168) + "px");
    var c = qs("[data-composer-count]");
    c.textContent = inputEl.value.length ? inputEl.value.length + " karakter" : "";
  }

  inputEl.addEventListener("input", grow);
  inputEl.addEventListener("keydown", function (e) {
    if (e.key === "Enter" && !e.shiftKey) { e.preventDefault(); send(); }
  });
  qs("[data-send]").addEventListener("click", send);
  if (attachBtn && fileInput) {
    attachBtn.addEventListener("click", function () { fileInput.click(); });
    fileInput.addEventListener("change", function () {
      pickFile(fileInput.files && fileInput.files[0]);
    });
  }
  if (attachClear) attachClear.addEventListener("click", function () { clearFile(); inputEl.focus(); });
  qs("[data-suggest]").addEventListener("click", suggest);
  qs("[data-send-location]").addEventListener("click", openLocationDialog);
  qs("[data-make-report]").addEventListener("click", makeReport);
  if (memSection) {
    qs("[data-memory-save]").addEventListener("click", saveFact);
    qs("[data-memory-refresh]").addEventListener("click", refreshMemory);
    qs("[data-memory-forget]").addEventListener("click", forgetMemory);
    qs("[data-memory-key]").addEventListener("change", function () { hintForKey(null); });
    qs("[data-memory-value]").addEventListener("keydown", function (e) {
      if (e.key === "Enter") { e.preventDefault(); saveFact(); }
    });
  }
  qs("[data-finish]").addEventListener("click", function (e) { finishChat(e.currentTarget); });
  qs("[data-mark-read]").addEventListener("click", function () { markRead(false); });
  qs("[data-pin]").addEventListener("click", function () { patchChat({ pinned: !S.chat.pinned, archived: !!S.chat.archived }, S.chat.pinned ? "Sematan dilepas." : "Chat disematkan."); });
  qs("[data-archive]").addEventListener("click", function () {
    W.confirmDialog(S.chat.archived ? "Keluarkan dari arsip?" : "Arsipkan percakapan?",
      S.chat.archived ? "Chat akan kembali muncul di daftar utama." : "Chat disembunyikan dari daftar utama, tapi pesan tetap tersimpan.",
      { danger: false, confirmText: "Ya" }).then(function (ok) {
        if (ok) patchChat({ pinned: !!S.chat.pinned, archived: !S.chat.archived }, "Arsip diperbarui.").then(function () { loadChats(true); });
      });
  });
  qs("[data-ai-toggle]").addEventListener("click", function () {
    setMode(S.chat && S.chat.ai_mode === "auto" ? "manual" : "auto");
  });
  qsa("[data-mode]", infoPane).forEach(function (b) {
    b.addEventListener("click", function () { setMode(b.dataset.mode); });
  });

  /* --------------------------------------------------------- chrome       */

  function toggleInfo(on) {
    var show = on === undefined ? infoPane.hidden : on;
    infoPane.hidden = !show;
    root.classList.toggle("show-info", show);
    qs("[data-info-toggle]").setAttribute("aria-expanded", show ? "true" : "false");
  }
  qs("[data-info-toggle]").addEventListener("click", function () { toggleInfo(); });
  qs("[data-info-close]").addEventListener("click", function () { toggleInfo(false); });
  qs("[data-back]").addEventListener("click", function () { root.classList.remove("show-conv"); });

  /* closeChat returns to the inbox home: no conversation selected, the list
     on the left as it was, the right pane back to its placeholder. It is
     what Esc does, and it undoes everything openChat set up — including the
     URL, so a reload lands on the list and not on the chat just left. */
  function closeChat() {
    if (!S.chat) return;
    msgMenu.close(false);
    if (!S.sending) clearFile();
    S.chat = null; S.device = null; S.msgs = []; S.hasMore = true;
    paintHeader();
    toggleInfo(false);
    threadEl.textContent = "";
    threadEl.appendChild(W.emptyState("Pilih percakapan",
      "Pilih salah satu chat di sebelah kiri untuk membaca riwayat dan membalas pesan."));
    qs("[data-scroll-bottom]").hidden = true;
    root.classList.remove("show-conv");
    history.replaceState(null, "", "/inbox");
    renderChats();
    var search = qs("#chatSearch");
    if (search) search.focus();
  }

  /* Esc leaves the room. Dialogs and the row menu already take Esc for
     themselves and mark the event handled, so this only fires when nothing
     else wanted the key; a pending attachment is cleared first, so one press
     drops the file and the next one leaves. */
  document.addEventListener("keydown", function (e) {
    if (e.key !== "Escape" || e.defaultPrevented || W.modal.isOpen() || !S.chat) return;
    if (S.file && !S.sending) { e.preventDefault(); clearFile(); return; }
    e.preventDefault();
    closeChat();
  });
  qs("[data-scroll-bottom]").addEventListener("click", function () { scrollBottom(true); });
  qs("[data-reload-chats]").addEventListener("click", function () { loadChats(true); });

  qsa("[data-filter]").forEach(function (chip) {
    chip.addEventListener("click", function () {
      qsa("[data-filter]").forEach(function (c) { c.setAttribute("aria-pressed", "false"); });
      chip.setAttribute("aria-pressed", "true");
      S.filter = chip.dataset.filter;
      loadChats(true);
    });
  });
  qs("#chatSearch").addEventListener("input", W.debounce(function (e) {
    S.q = e.target.value.trim(); loadChats(true);
  }, 300));
  qs("[data-device-filter]").addEventListener("change", function (e) {
    S.deviceID = e.target.value;
    rememberDevice(S.deviceID);
    loadChats(true);
  });

  threadEl.addEventListener("scroll", function () {
    S.stickBottom = atBottom();
    qs("[data-scroll-bottom]").hidden = atBottom();
    if (threadEl.scrollTop < 60 && S.hasMore && S.oldest && !S.loadingOlder) {
      S.loadingOlder = true;
      loadMessages(S.oldest).catch(function (e) { W.toast(e.message, "error"); })
        .then(function () { S.loadingOlder = false; });
    }
  });

  /* --------------------------------------------------------- realtime     */

  W.onEvent("message", function (m) {
    if (!m) return;
    if (S.chat && m.chat_id === S.chat.id) {
      appendMessage(m);
      if (!m.from_me && document.visibilityState === "visible") markRead(true);
    }
    var c = S.chats.find(function (x) { return x.id === m.chat_id; });
    if (c) {
      c.last_preview = m.body || (m.media_type ? (MEDIA_LABEL[m.media_type] || "Lampiran") : "") || c.last_preview;
      c.last_message_at = m.timestamp || m.created_at;
      if (!m.from_me && (!S.chat || S.chat.id !== m.chat_id)) c.unread = (c.unread || 0) + 1;
      renderChats();
    } else {
      loadChats(true);
    }
  });

  W.onEvent("chat", function (c) {
    if (!c || !c.id) return;
    upsertChat(c);
    if (S.chat && c.id === S.chat.id) { S.chat = c; paintHeader(); }
  });

  W.onEvent("typing", function (p) {
    if (!p || !S.chat || p.chat_id !== S.chat.id) return;
    var existing = qs(".typing", threadEl);
    if (!p.on) { if (existing) existing.remove(); return; }
    if (!existing) {
      var stick = atBottom();
      var node = el("div.typing", { "aria-label": "Sedang mengetik" }, [el("i"), el("i"), el("i")]);
      threadEl.appendChild(node);
      if (stick) scrollBottom(true);
    }
    clearTimeout(S.typingTimer);
    S.typingTimer = setTimeout(function () {
      var n = qs(".typing", threadEl); if (n) n.remove();
    }, 12000);
  });

  /* --------------------------------------------------------- boot         */

  W.api("GET", "/api/devices").then(function (rows) {
    S.devices = rows || [];
    var sel = qs("[data-device-filter]");
    S.devices.forEach(function (d) { sel.appendChild(el("option", { value: d.id, text: d.name || d.id })); });
    if (!S.deviceID) return;
    // The remembered device is only shown once its option exists, and only if
    // the device is still there. A device deleted since the last visit would
    // otherwise leave the select on "Semua perangkat" while the list stayed
    // filtered to an id nothing matches -- an empty inbox with no visible
    // reason, and no control showing why.
    var alive = S.devices.some(function (d) { return d.id === S.deviceID; });
    if (alive) {
      sel.value = S.deviceID;
      // Assigning .value fires no change event, and this select is replaced by
      // the searchable combobox, so its label is told to catch up.
      if (W.select) W.select.refresh(sel);
      return;
    }
    S.deviceID = "";
    rememberDevice("");
    loadChats(true);
  }).catch(function () { /* the filter is optional */ });

  // The remembered device is read synchronously above, so the very first
  // request is already filtered: no flash of every chat in the fleet, and no
  // second round trip to correct it.
  loadChats(false);
  grow();
})();

/**
 * CctvPlayer — pemutar live kamera CCTV untuk halaman billing.
 *
 * Port dari UI React mesin CCTV (src/lib/realtimePlayer.ts, CameraLiveView.tsx,
 * AiDetectionOverlay.tsx, lib/eventHub.ts). Mesin diakses same-origin lewat
 * window.CCTV.api (default "/cctv-engine/api") dengan token SSO billing.
 *
 * API:
 *   const h = CctvPlayer.mount(el, camera, {
 *     quality: "main" | "sub",            // profil aliran (grid besar → "sub")
 *     mode: "auto" | "webrtc" | "mse" | "hls" | "ll" | "mjpeg" | "snapshot",
 *     muted: true,
 *     onStatus: (status, info) => {},     // idle|loading|playing|reconnecting|error|paused|disabled
 *     onLatency: (detik) => {},
 *     ai: true,                           // overlay kotak deteksi AI bila kamera mendukung
 *     lazy: true,                         // jeda otomatis saat tidak terlihat / tab disembunyikan
 *     autoReconnect: true,
 *     overlay: true,                      // panel status bawaan (loading/error/nonaktif)
 *     showLatency: false,
 *     controls: false,                    // kontrol <video> bawaan
 *     snapshotInterval: 5000,             // ms, untuk mode "snapshot"
 *     fit: "cover" | "contain",
 *   });
 *   h.destroy(); h.setQuality("main"); h.setMode("hls"); h.setMuted(false);
 *   h.snapshot({ download: true }) → Promise<dataURL|null>;
 *   h.pause(); h.resume(); h.reload(); h.update(camera); h.getState();
 *
 * Utilitas: CctvPlayer.api(method, path, body), CctvPlayer.url(path, params),
 *   CctvPlayer.ptz(cameraId, action), CctvPlayer.subscribe(cameraId, fn),
 *   CctvPlayer.MODES, CctvPlayer.realtimeSupported(), CctvPlayer.viewerId().
 */
(function () {
  "use strict";

  if (window.CctvPlayer && window.CctvPlayer.__v) return;

  var HLS_CDN = "https://cdn.jsdelivr.net/npm/hls.js@1.5.18/dist/hls.min.js";

  /* Konstanta realtime (lihat realtimePlayer.ts untuk alasan masing-masing). */
  var MAX_DRIFT_SECONDS = 1.5;
  var KEEP_BEHIND_SECONDS = 8;
  var FIRST_FRAME_TIMEOUT_MS = 40000;
  var SOKET_TIMEOUT_MS = 8000;
  var PING_MS = 5000;
  var STALL_CHECKS = 5; // x 4 detik tanpa kemajuan gambar → sambung ulang
  var RTC_TIMEOUT_MS = 6000;   // WebRTC harus memutar gambar dalam ~6 detik, bila tidak → fallback
  var RTC_GATHER_MS = 2000;    // tunggu kandidat ICE maksimal ~2 detik sebelum mengirim offer

  var MODES = [
    { id: "auto", label: "Otomatis" },
    { id: "webrtc", label: "WebRTC" },
    { id: "mse", label: "Realtime (MSE)" },
    { id: "hls", label: "HLS Stabil" },
    { id: "ll", label: "HLS Low Latency" },
    { id: "mjpeg", label: "MJPEG" },
    { id: "snapshot", label: "Snapshot (hemat)" },
  ];
  var MODE_LABEL = {};
  MODES.forEach(function (m) { MODE_LABEL[m.id] = m.label; });

  /* ───────────────────────── Konfigurasi & token ───────────────────────── */

  function cfg() { return window.CCTV || {}; }

  function apiBase() {
    var c = cfg();
    if (c.api) return String(c.api).replace(/\/+$/, "");
    return (c.base ? String(c.base).replace(/\/+$/, "") : "/cctv-engine") + "/api";
  }

  /** Prefix proxy go2rtc (window.CCTV.rtc, mis. "/cctv-rtc") atau null bila WebRTC dimatikan. */
  function rtcBase() {
    var r = cfg().rtc;
    return r ? String(r).replace(/\/+$/, "") : null;
  }
  function rtcSupported() {
    return typeof window.RTCPeerConnection === "function" && typeof window.MediaStream === "function" && !!rtcBase();
  }
  /** Kamera yang gagal WebRTC selama sesi halaman ini (id → true) → langsung mode lama. */
  var rtcFailed = {};
  function rtcAvailable(camera) {
    return !!(camera && camera.rtc && camera.rtc.main && rtcSupported() && !rtcFailed[camera.id]);
  }

  function getToken() {
    try {
      var A = window.CctvApi;
      if (A) {
        if (typeof A.token === "function") { var t = A.token(); if (t) return t; }
        else if (typeof A.token === "string" && A.token) return A.token;
      }
    } catch (e) { /* abaikan */ }
    return cfg().token || "";
  }

  var refreshing = null;
  var lastRefresh = 0;
  /** Minta token SSO baru (lewat CctvApi bila ada). Dibatasi 1x per 30 detik. */
  function refreshToken(force) {
    if (refreshing) return refreshing;
    if (!force && Date.now() - lastRefresh < 30000) return Promise.resolve(false);
    lastRefresh = Date.now();
    var p;
    if (window.CctvApi && typeof window.CctvApi.refreshToken === "function") {
      p = Promise.resolve().then(function () { return window.CctvApi.refreshToken(); });
    } else {
      p = fetch("/cctv/token", { credentials: "same-origin", headers: { Accept: "application/json" } })
        .then(function (r) { return r.ok ? r.json() : null; });
    }
    refreshing = p.then(function (r) {
      var t = typeof r === "string" ? r : (r && r.token);
      if (t && window.CCTV) window.CCTV.token = t;
      return !!(t || getToken());
    }).catch(function () { return false; }).then(function (ok) { refreshing = null; return ok; });
    return refreshing;
  }

  function viewerId() {
    try { if (window.CctvApi && typeof window.CctvApi.viewerId === "function") { var v = window.CctvApi.viewerId(); if (v) return v; } } catch (e) { /* */ }
    var key = "cctv-viewer-id";
    var id = null;
    try { id = localStorage.getItem(key); } catch (e) { /* privat */ }
    if (!id) {
      id = "v_" + Date.now().toString(36) + "_" + Math.random().toString(36).slice(2, 10);
      try { localStorage.setItem(key, id); } catch (e) { /* privat */ }
    }
    return id;
  }
  var VID = viewerId();

  /** URL mesin + ?token= + vid (untuk <video>/<img>/hls.js/EventSource/WebSocket). */
  function url(path, params) {
    var q = new URLSearchParams();
    if (params) Object.keys(params).forEach(function (k) {
      if (params[k] !== undefined && params[k] !== null && params[k] !== "") q.set(k, params[k]);
    });
    var t = getToken();
    if (t) q.set("token", t);
    if (!q.has("vid")) q.set("vid", VID);
    return apiBase() + path + (path.indexOf("?") >= 0 ? "&" : "?") + q.toString();
  }

  /** Panggilan REST JSON ke mesin. 401 → refresh token lalu ulang sekali. */
  function api(method, path, body, extra) {
    extra = extra || {};
    // Pakai CctvApi (C2) bila ada — senyap (tanpa toast), status online ikut terlacak.
    if (window.CctvApi && typeof window.CctvApi.request === "function" && !extra.keepalive) {
      return window.CctvApi.request(method || "GET", path, body, { silent: true, signal: extra.signal });
    }
    var doFetch = function () {
      var headers = { Accept: "application/json" };
      var t = getToken();
      if (t) headers.Authorization = "Bearer " + t;
      if (body !== undefined && body !== null) headers["Content-Type"] = "application/json";
      return fetch(apiBase() + path, {
        method: method || "GET",
        headers: headers,
        body: body !== undefined && body !== null ? JSON.stringify(body) : undefined,
        credentials: "same-origin",
        keepalive: !!extra.keepalive,
        signal: extra.signal,
      });
    };
    return doFetch().then(function (res) {
      if (res.status === 401 && !extra.noRetry) {
        return refreshToken(true).then(function (ok) { return ok ? doFetch() : res; });
      }
      return res;
    }).then(function (res) {
      return res.text().then(function (text) {
        var data = null;
        try { data = text ? JSON.parse(text) : null; } catch (e) { data = null; }
        if (!res.ok) {
          var msg = (data && (data.error || data.message)) || ("HTTP " + res.status);
          if (res.status === 502 || res.status === 503) msg = "Server CCTV tidak terhubung (" + res.status + ")";
          var err = new Error(msg);
          err.status = res.status;
          err.data = data;
          throw err;
        }
        return data;
      });
    });
  }

  function enc(id) { return encodeURIComponent(id); }

  var streamApi = {
    start: function (id, output) { return api("POST", "/streams/" + enc(id) + "/start?vid=" + enc(VID), { output: output }); },
    ping: function (id) { return api("POST", "/streams/" + enc(id) + "/ping?vid=" + enc(VID), {}); },
    leave: function (id) { return api("POST", "/streams/" + enc(id) + "/leave?vid=" + enc(VID), {}, { keepalive: true, noRetry: true }); },
    fallback: function (id) { return api("POST", "/streams/" + enc(id) + "/fallback", {}); },
    status: function () { return api("GET", "/streams/status"); },
  };

  /** Alasan error stream dari mesin (/streams/status) bila ada. */
  var statusCache = { at: 0, p: null };
  function streamReason(id) {
    if (!statusCache.p || Date.now() - statusCache.at > 4000) {
      statusCache.at = Date.now();
      statusCache.p = streamApi.status().catch(function () { return []; });
    }
    return statusCache.p.then(function (items) {
      if (!Array.isArray(items)) return null;
      for (var i = 0; i < items.length; i++) {
        var it = items[i];
        if (it && it.id === id && it.error && it.error.message) return it.error.message;
      }
      return null;
    });
  }

  function ptz(cameraId, action, extra) {
    var body = Object.assign({ action: action }, extra || {});
    return api("POST", "/cameras/" + enc(cameraId) + "/ptz", body);
  }

  /* ───────────────────────── hls.js loader ───────────────────────── */

  var hlsLoading = null;
  function loadHls() {
    if (window.Hls) return Promise.resolve(window.Hls);
    if (hlsLoading) return hlsLoading;
    hlsLoading = new Promise(function (resolve, reject) {
      var s = document.createElement("script");
      s.src = HLS_CDN;
      s.async = true;
      s.onload = function () { window.Hls ? resolve(window.Hls) : reject(new Error("hls.js gagal dimuat")); };
      s.onerror = function () { hlsLoading = null; reject(new Error("hls.js gagal dimuat dari CDN")); };
      document.head.appendChild(s);
    });
    return hlsLoading;
  }

  /* ───────────────────────── Hub SSE peristiwa (AI) ─────────────────────────
     Satu EventSource untuk semua kamera di layar (lihat lib/eventHub.ts):
     batas 6 koneksi HTTP per host tanpa HTTP/2 membuat SSE per kamera
     menghabiskan slot video. */

  var hub = { subs: new Map(), es: null, key: "", timer: null, retry: null };

  function hubRebuild() {
    hub.timer = null;
    var ids = Array.from(hub.subs.keys()).sort();
    var key = ids.join(",");
    if (key === hub.key && hub.es && hub.es.readyState !== 2) return;
    if (hub.es) { try { hub.es.close(); } catch (e) { /* */ } }
    hub.es = null;
    hub.key = key;
    if (!ids.length || typeof EventSource === "undefined") return;
    var es = new EventSource(url("/streams/events", { ids: key }));
    hub.es = es;
    es.onmessage = function (evt) {
      var data = null;
      try { data = JSON.parse(evt.data); } catch (e) { return; }
      var set = data && data.cameraId ? hub.subs.get(data.cameraId) : null;
      if (!set) return;
      set.forEach(function (fn) { try { fn(data); } catch (e) { /* */ } });
    };
    es.onerror = function () {
      // CLOSED (mis. 401 token kedaluwarsa) → bangun ulang dengan token baru.
      if (es.readyState === 2 && hub.es === es && !hub.retry) {
        hub.retry = setTimeout(function () {
          hub.retry = null;
          refreshToken().then(function () { hub.key = ""; hubSchedule(); });
        }, 10000);
      }
    };
  }
  function hubSchedule() {
    if (hub.timer) return;
    hub.timer = setTimeout(hubRebuild, 250);
  }
  /** Berlangganan peristiwa (ai-motion, motion, face, count) satu kamera. */
  function subscribe(cameraId, fn) {
    var set = hub.subs.get(cameraId);
    if (!set) { set = new Set(); hub.subs.set(cameraId, set); }
    set.add(fn);
    hubSchedule();
    return function () {
      var s = hub.subs.get(cameraId);
      if (!s) return;
      s.delete(fn);
      if (!s.size) hub.subs.delete(cameraId);
      hubSchedule();
    };
  }

  /* ───────────────────────── Realtime fMP4 (MSE) ───────────────────────── */

  function realtimeSupported() {
    return typeof window.MediaSource !== "undefined" && typeof window.MediaSource.isTypeSupported === "function";
  }

  function readAvcCodec(init) {
    for (var i = 0; i + 8 < init.length; i += 1) {
      if (init[i] === 0x61 && init[i + 1] === 0x76 && init[i + 2] === 0x63 && init[i + 3] === 0x43) {
        var hex = function (n) { return ("0" + n.toString(16)).slice(-2); };
        return "avc1." + hex(init[i + 5]) + hex(init[i + 6]) + hex(init[i + 7]);
      }
    }
    return null;
  }
  function boxLength(buf, at) {
    if (at + 8 > buf.length) return 0;
    var view = new DataView(buf.buffer, buf.byteOffset + at, 8);
    var size = view.getUint32(0);
    return size >= 8 && at + size <= buf.length ? size : 0;
  }
  function boxType(buf, at) {
    return String.fromCharCode(buf[at + 4], buf[at + 5], buf[at + 6], buf[at + 7]);
  }
  function socketUrl(httpUrl) {
    var u = new URL(httpUrl, window.location.href);
    u.protocol = u.protocol === "https:" ? "wss:" : "ws:";
    u.pathname = u.pathname.replace(/\/live\.mp4$/, "/live.ws");
    return u.toString();
  }

  /**
   * Sumber potongan biner: WebSocket dulu (tidak memakan kuota 6 koneksi HTTP),
   * HTTP chunked sebagai cadangan. onChunk(Uint8Array), onEnd(err|null).
   * Mengembalikan fungsi batal.
   */
  function openChunkSource(httpUrl, onChunk, onEnd) {
    var cancelled = false;
    var ws = null;
    var ctrl = typeof AbortController !== "undefined" ? new AbortController() : null;
    var ended = false;
    var end = function (err) { if (ended || cancelled) return; ended = true; onEnd(err || null); };

    var viaHttp = function () {
      if (cancelled) return;
      fetch(httpUrl, { signal: ctrl ? ctrl.signal : undefined, credentials: "same-origin" }).then(function (res) {
        if (!res.ok || !res.body) {
          return res.text().then(function (t) {
            var msg = "Realtime ditolak (HTTP " + res.status + ")";
            try { var j = JSON.parse(t); if (j && j.error) msg = j.error; } catch (e) { /* */ }
            var e2 = new Error(msg); e2.status = res.status; throw e2;
          });
        }
        var reader = res.body.getReader();
        var loop = function () {
          return reader.read().then(function (r) {
            if (cancelled) return;
            if (r.done) { end(new Error("Aliran realtime terputus dari server")); return; }
            if (r.value && r.value.length) onChunk(r.value);
            return loop();
          });
        };
        return loop();
      }).catch(function (err) {
        if (cancelled || (err && err.name === "AbortError")) return;
        end(err);
      });
    };

    if (typeof WebSocket === "undefined") { viaHttp(); }
    else {
      var opened = false;
      try { ws = new WebSocket(socketUrl(httpUrl)); } catch (e) { ws = null; }
      if (!ws) viaHttp();
      else {
        ws.binaryType = "arraybuffer";
        var timer = setTimeout(function () {
          if (!opened && !cancelled) { try { ws.close(); } catch (e) { /* */ } ws = null; viaHttp(); }
        }, SOKET_TIMEOUT_MS);
        ws.onopen = function () { opened = true; clearTimeout(timer); };
        ws.onmessage = function (e) { if (!cancelled) onChunk(new Uint8Array(e.data)); };
        ws.onerror = function () {
          if (!opened) { clearTimeout(timer); var w = ws; ws = null; try { w && w.close(); } catch (e) { /* */ } viaHttp(); }
        };
        ws.onclose = function () {
          if (!opened) { if (ws) { clearTimeout(timer); ws = null; viaHttp(); } return; }
          end(new Error("Aliran realtime terputus dari server"));
        };
      }
    }
    return function cancel() {
      cancelled = true;
      if (ws) { try { ws.onclose = null; ws.close(); } catch (e) { /* */ } ws = null; }
      if (ctrl) { try { ctrl.abort(); } catch (e) { /* */ } }
    };
  }

  /** Port attachRealtimeStream(): satu antrean append+remove untuk SourceBuffer. */
  function attachRealtime(video, httpUrl, cb) {
    var stopped = false, mediaSource = null, sourceBuffer = null, objectUrl = null;
    var driftTimer = null, firstTimer = null, cancelSrc = null;
    var queue = [], busy = false;
    var carry = new Uint8Array(0), initSent = false;

    function fail(err) {
      if (stopped) return;
      stop();
      cb.onError && cb.onError(err instanceof Error ? err : new Error(String(err)));
    }
    function pump() {
      if (!sourceBuffer || busy || stopped || sourceBuffer.updating) return;
      var next = queue.shift();
      if (!next) return;
      busy = true;
      try {
        if (next.kind === "remove") sourceBuffer.remove(next.start, next.end);
        else sourceBuffer.appendBuffer(next.data.slice().buffer);
      } catch (err) {
        busy = false;
        if (next.kind === "append" && err && err.name === "QuotaExceededError") {
          queue.unshift(next);
          enqueueTrim(true);
          pump();
          return;
        }
        fail(err);
      }
    }
    function enqueueTrim(aggressive) {
      if (!sourceBuffer || !mediaSource || mediaSource.readyState !== "open") return;
      var b = sourceBuffer.buffered;
      if (!b.length) return;
      var start = b.start(0);
      var keepFrom = video.currentTime - (aggressive ? 1 : KEEP_BEHIND_SECONDS);
      if (keepFrom <= start + 1) return;
      for (var i = 0; i < queue.length; i++) if (queue[i].kind === "remove") return;
      var op = { kind: "remove", start: start, end: keepFrom };
      if (aggressive) queue.unshift(op); else queue.push(op);
    }
    function keepUp() {
      if (!sourceBuffer || stopped) return;
      var b = sourceBuffer.buffered;
      if (!b.length) return;
      var edge = b.end(b.length - 1);
      var drift = edge - video.currentTime;
      cb.onLatency && cb.onLatency(Math.max(0, drift));
      if (drift > MAX_DRIFT_SECONDS) video.currentTime = edge - 0.3;
      enqueueTrim(false);
      pump();
    }
    function onChunk(value) {
      if (stopped) return;
      var merged = new Uint8Array(carry.length + value.length);
      merged.set(carry, 0);
      merged.set(value, carry.length);
      carry = merged;
      var offset = 0;
      for (;;) {
        var size = boxLength(carry, offset);
        if (!size) break;
        var type = boxType(carry, offset);
        var box = carry.subarray(offset, offset + size);
        offset += size;
        if (!initSent && type === "moov") {
          var init = carry.subarray(0, offset);
          var codec = readAvcCodec(init);
          var mime = 'video/mp4; codecs="' + (codec || "avc1.42E01E") + '"';
          if (!window.MediaSource.isTypeSupported(mime)) { fail(new Error("Peramban tidak mendukung codec " + (codec || "?"))); return; }
          try {
            sourceBuffer = mediaSource.addSourceBuffer(mime);
            sourceBuffer.mode = "segments";
          } catch (e) { fail(e); return; }
          sourceBuffer.addEventListener("updateend", function () { busy = false; pump(); });
          sourceBuffer.addEventListener("error", function () { fail(new Error("SourceBuffer gagal")); });
          queue.push({ kind: "append", data: new Uint8Array(init) });
          initSent = true;
          if (firstTimer) { clearTimeout(firstTimer); firstTimer = null; }
          pump();
          cb.onReady && cb.onReady();
          driftTimer = setInterval(keepUp, 1000);
          continue;
        }
        if (initSent && (type === "moof" || type === "mdat")) {
          queue.push({ kind: "append", data: new Uint8Array(box) });
          pump();
        }
      }
      carry = offset ? carry.slice(offset) : carry;
    }
    function stop() {
      if (stopped) return;
      stopped = true;
      if (cancelSrc) cancelSrc();
      if (driftTimer) clearInterval(driftTimer);
      if (firstTimer) clearTimeout(firstTimer);
      queue.length = 0;
      try { if (mediaSource && mediaSource.readyState === "open") mediaSource.endOfStream(); } catch (e) { /* */ }
      if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
      sourceBuffer = null;
      mediaSource = null;
    }

    try {
      mediaSource = new window.MediaSource();
      objectUrl = URL.createObjectURL(mediaSource);
      video.src = objectUrl;
    } catch (e) {
      setTimeout(function () { fail(e); }, 0);
      return { stop: stop };
    }
    mediaSource.addEventListener("sourceopen", function () {
      if (stopped) return;
      firstTimer = setTimeout(function () {
        if (!stopped && !sourceBuffer) fail(new Error("Aliran realtime tidak mengirim gambar"));
      }, FIRST_FRAME_TIMEOUT_MS);
      cancelSrc = openChunkSource(httpUrl, onChunk, function (err) { fail(err || new Error("Aliran realtime terputus dari server")); });
    }, { once: true });
    return { stop: stop };
  }

  /* ───────────────────────── Snapshot dari MJPEG ─────────────────────────
     Mode "snapshot": ambil SATU frame JPEG dari video.mjpg lalu putus,
     ulangi tiap N detik. Hemat bandwidth untuk grid besar / koneksi lambat. */

  function grabJpeg(srcUrl, signal) {
    return fetch(srcUrl, { credentials: "same-origin", signal: signal }).then(function (res) {
      if (!res.ok || !res.body) {
        return res.text().then(function (t) {
          var msg = "Snapshot ditolak (HTTP " + res.status + ")";
          try { var j = JSON.parse(t); if (j && j.error) msg = j.error; } catch (e) { /* */ }
          var e2 = new Error(msg); e2.status = res.status; throw e2;
        });
      }
      var reader = res.body.getReader();
      var buf = new Uint8Array(0);
      var start = -1;
      var loop = function () {
        return reader.read().then(function (r) {
          if (r.done) throw new Error("Aliran MJPEG berakhir sebelum gambar utuh");
          var m = new Uint8Array(buf.length + r.value.length);
          m.set(buf, 0); m.set(r.value, buf.length); buf = m;
          if (start < 0) {
            for (var i = 0; i + 1 < buf.length; i++) if (buf[i] === 0xFF && buf[i + 1] === 0xD8) { start = i; break; }
          }
          if (start >= 0) {
            for (var j = start + 2; j + 1 < buf.length; j++) {
              if (buf[j] === 0xFF && buf[j + 1] === 0xD9) {
                try { reader.cancel(); } catch (e) { /* */ }
                return new Blob([buf.slice(start, j + 2)], { type: "image/jpeg" });
              }
            }
          }
          if (buf.length > 8 * 1024 * 1024) throw new Error("Frame MJPEG terlalu besar");
          return loop();
        });
      };
      return loop();
    });
  }

  /* ───────────────────────── Pesan error ramah ───────────────────────── */

  function hlsErrorMessage(details, type) {
    if (details === "bufferAppendError") return "Peramban gagal mendekode video (codec tidak didukung). Coba mode transcode di pengaturan kamera.";
    if (/manifest/i.test(details || "")) return "Playlist stream tidak tersedia. Kamera mungkin offline atau sedang menyambung.";
    if (/frag/i.test(details || "")) return "Segmen video gagal dimuat. Koneksi ke kamera terganggu.";
    if (type === "mediaError") return "Terjadi kesalahan media saat memutar video.";
    return "Stream terputus. Periksa koneksi kamera.";
  }
  function friendly(err) {
    var msg = err && err.message ? err.message : String(err || "Stream gagal");
    if (err && err.status === 401) return "Sesi CCTV kedaluwarsa. Muat ulang halaman.";
    if (err && err.status === 403) return "Akun Anda tidak diizinkan melihat kamera ini.";
    if (/Failed to fetch|NetworkError|Load failed/i.test(msg)) return "Server CCTV tidak dapat dihubungi.";
    return msg;
  }

  /* ───────────────────────── Gaya bawaan ───────────────────────── */

  function injectStyle() {
    if (document.getElementById("cctvp-style")) return;
    var css = [
      ".cctvp{position:absolute;inset:0;background:#000;overflow:hidden;color:#fff;font-size:12px;}",
      ".cctvp video,.cctvp img.cctvp-img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;background:#000;}",
      ".cctvp.fit-contain video,.cctvp.fit-contain img.cctvp-img{object-fit:contain;}",
      ".cctvp canvas.cctvp-ai{position:absolute;inset:0;width:100%;height:100%;pointer-events:none;z-index:15;}",
      ".cctvp-panel{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:12px;background:#000;z-index:20;}",
      ".cctvp-panel.loading{background:rgba(0,0,0,.85);z-index:10;color:rgba(255,255,255,.75);}",
      ".cctvp-panel .t{font-weight:600;margin-top:6px;}",
      ".cctvp-panel .d{color:rgba(255,255,255,.65);font-size:11px;margin-top:4px;max-width:28rem;line-height:1.35;}",
      ".cctvp-panel .r{margin-top:8px;font-size:11px;padding:4px 10px;border-radius:6px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);color:#fff;cursor:pointer;}",
      ".cctvp-panel .r:hover{background:rgba(255,255,255,.22);}",
      ".cctvp-panel i.ic{font-size:20px;}",
      ".cctvp-lat{position:absolute;left:8px;top:8px;z-index:30;display:flex;align-items:center;gap:6px;padding:2px 8px;border-radius:4px;background:rgba(0,0,0,.72);font:10px ui-monospace,monospace;color:rgba(255,255,255,.9);border:1px solid rgba(255,255,255,.1);pointer-events:none;}",
      ".cctvp-lat b{width:6px;height:6px;border-radius:9999px;display:inline-block;}",
      ".cctvp.small .cctvp-panel .d{display:none;}",
    ].join("\n");
    var s = document.createElement("style");
    s.id = "cctvp-style";
    s.textContent = css;
    document.head.appendChild(s);
  }

  function isRtsp(camera) { return camera && (camera.sourceType === "RTSP" || camera.sourceType === "RTSP+ONVIF"); }
  var AI_MODES = ["human", "pet", "object", "vehicle"];
  function aiCapable(camera) {
    if (!camera || !camera.enabled) return false;
    var smartOn = camera.enableSmartDetection !== undefined && camera.enableSmartDetection !== null
      ? !!camera.enableSmartDetection
      : !!(camera.enableRecording || camera.enableNotifications);
    var modes = Array.isArray(camera.detectionModes) ? camera.detectionModes : ["human"];
    return smartOn && modes.some(function (m) { return AI_MODES.indexOf(m) >= 0; });
  }

  /* ───────────────────────── mount() ───────────────────────── */

  function mount(el, camera, options) {
    injectStyle();
    var opts = Object.assign({
      quality: "main", mode: "auto", muted: true, onStatus: null, onLatency: null,
      ai: true, lazy: true, autoReconnect: true, overlay: true, showLatency: false,
      controls: false, snapshotInterval: 5000, fit: "cover",
    }, options || {});
    opts.quality = opts.quality === "sub" ? "sub" : "main";

    if (el && getComputedStyle(el).position === "static") el.style.position = "relative";
    var root = document.createElement("div");
    root.className = "cctvp" + (opts.fit === "contain" ? " fit-contain" : "");
    el.appendChild(root);

    var video = document.createElement("video");
    video.muted = !!opts.muted;
    video.playsInline = true;
    video.autoplay = true;
    video.setAttribute("playsinline", "");
    video.setAttribute("muted", "");
    if (opts.controls) video.controls = true;
    var img = document.createElement("img");
    img.className = "cctvp-img";
    img.alt = "Live " + (camera && camera.name ? camera.name : "");
    img.style.display = "none";
    var canvas = document.createElement("canvas");
    canvas.className = "cctvp-ai";
    canvas.style.display = "none";
    var panel = document.createElement("div");
    panel.className = "cctvp-panel loading";
    panel.style.display = "none";
    var latBadge = document.createElement("div");
    latBadge.className = "cctvp-lat";
    latBadge.style.display = "none";
    root.appendChild(video); root.appendChild(img); root.appendChild(canvas);
    root.appendChild(latBadge); root.appendChild(panel);

    var st = {
      camera: camera, gen: 0, status: "idle", message: "", mode: null, latency: null,
      running: false, paused: false, pauseReason: null, destroyed: false,
      cleanup: [], retryTimer: null, retryCount: 0, countdownTimer: null,
      mseFails: 0, visible: true, tabHidden: !!document.hidden, hideTimer: null,
      pingTimer: null, aiUnsub: null, aiRaf: 0, aiHist: [], aiKey: "",
    };

    function setSmall() {
      var w = root.clientWidth;
      root.classList.toggle("small", w > 0 && w < 260);
    }

    function emit(status, message) {
      st.status = status;
      st.message = message || "";
      renderPanel();
      if (typeof opts.onStatus === "function") {
        try { opts.onStatus(status, { message: st.message, mode: st.mode, modeLabel: MODE_LABEL[st.mode] || st.mode, quality: opts.quality, latency: st.latency, camera: st.camera }); } catch (e) { /* */ }
      }
    }

    function renderPanel() {
      setSmall();
      if (!opts.overlay) { panel.style.display = "none"; return; }
      var s = st.status;
      var html = "";
      panel.className = "cctvp-panel";
      if (s === "loading") {
        panel.className = "cctvp-panel loading";
        html = '<i class="fas fa-circle-notch fa-spin ic"></i><div class="t">Membuka stream' + (st.mode ? " (" + esc(MODE_LABEL[st.mode] || st.mode) + ")" : "") + "…</div>";
      } else if (s === "reconnecting" || s === "error") {
        html = '<i class="fas fa-triangle-exclamation ic" style="color:#f59e0b"></i><div class="t">' + (s === "reconnecting" ? "Stream terputus" : "Stream gagal") + '</div><div class="d">' + esc(st.message) + "</div>" +
          '<div class="d cctvp-cd"></div><button type="button" class="r" data-act="retry"><i class="fas fa-rotate-right"></i> Coba lagi</button>';
      } else if (s === "disabled") {
        html = '<i class="fas fa-power-off ic" style="color:rgba(255,255,255,.5)"></i><div class="t">Kamera nonaktif</div><div class="d">Aktifkan kamera di menu Kamera &amp; Grup untuk memutar stream.</div>';
      } else if (s === "paused" && st.pauseReason === "manual") {
        html = '<i class="fas fa-pause ic" style="color:rgba(255,255,255,.6)"></i><div class="t">Dijeda</div>';
      } else if (s === "paused") {
        html = '<i class="fas fa-eye-slash ic" style="color:rgba(255,255,255,.45)"></i><div class="d">Dijeda untuk menghemat bandwidth</div>';
      }
      if (!html) { panel.style.display = "none"; panel.innerHTML = ""; return; }
      panel.innerHTML = html;
      panel.style.display = "flex";
      var btn = panel.querySelector('[data-act="retry"]');
      if (btn) btn.addEventListener("click", function (e) { e.stopPropagation(); reload(); });
      btn && btn.addEventListener("dblclick", function (e) { e.stopPropagation(); });
    }

    function setLatency(sec) {
      st.latency = sec;
      if (typeof opts.onLatency === "function") { try { opts.onLatency(sec); } catch (e) { /* */ } }
      if (opts.showLatency && st.status === "playing" && st.mode === "webrtc") {
        // WebRTC: label mode + perkiraan buffer jitter (getStats) bila tersedia.
        latBadge.innerHTML = '<b style="background:#10b981"></b><span>WebRTC' + (sec !== null && sec !== undefined ? " · ~" + Math.round(sec * 1000) + " ms" : "") + "</span>";
        latBadge.style.display = "flex";
      } else if (opts.showLatency && sec !== null && st.status === "playing") {
        var color = sec < 4 ? "#10b981" : sec < 8 ? "#f59e0b" : "#ef4444";
        latBadge.innerHTML = '<b style="background:' + color + '"></b><span>Lat: ' + Math.round(sec * 1000) + " ms</span>";
        latBadge.style.display = "flex";
      } else latBadge.style.display = "none";
    }

    /** Urutan otomatis lama (tanpa WebRTC) — juga tujuan fallback saat WebRTC gagal. */
    function legacyMode() {
      var c = st.camera || {};
      if (c.streamType === "MJPEG") return "mjpeg";
      if (isRtsp(c) && realtimeSupported() && st.mseFails < 2) return "mse";
      return c.streamType === "HLS Low Latency" ? "ll" : "hls";
    }

    function resolveMode() {
      var c = st.camera || {};
      var m = opts.mode || "auto";
      if (m === "auto") {
        if (rtcAvailable(c)) return "webrtc";
        return legacyMode();
      }
      if (m === "webrtc" && !rtcAvailable(c)) return legacyMode();
      if (m === "mse" && (!realtimeSupported() || !isRtsp(c))) return "hls";
      return m;
    }

    function clearMedia() {
      while (st.cleanup.length) { try { st.cleanup.pop()(); } catch (e) { /* */ } }
      try { video.pause(); } catch (e) { /* */ }
      try { if (video.srcObject) video.srcObject = null; } catch (e) { /* */ }
      video.removeAttribute("src");
      try { video.load(); } catch (e) { /* */ }
      video.onloadeddata = null; video.onerror = null;
      img.onload = null; img.onerror = null;
      img.removeAttribute("src");
      img.style.display = "none";
      video.style.display = "";
    }

    function stopTimers() {
      if (st.retryTimer) { clearTimeout(st.retryTimer); st.retryTimer = null; }
      if (st.countdownTimer) { clearInterval(st.countdownTimer); st.countdownTimer = null; }
      if (st.pingTimer) { clearInterval(st.pingTimer); st.pingTimer = null; }
    }

    function applyVolume() {
      video.muted = !!opts.muted;
      if (!opts.muted) video.volume = 1;
    }

    function playVideo() { applyVolume(); var p = video.play(); if (p && p.catch) p.catch(function () { /* autoplay ditolak */ }); }

    /** Watchdog: gambar tidak maju → anggap putus. */
    function watchStall(g) {
      var last = -1, same = 0;
      var t = setInterval(function () {
        if (g !== st.gen || st.status !== "playing" || document.hidden) { same = 0; return; }
        if (video.paused && video.readyState >= 2) { playVideo(); }
        var ct = video.currentTime;
        if (ct === last) same++; else same = 0;
        last = ct;
        if (same >= STALL_CHECKS) { same = 0; failed(g, new Error("Gambar berhenti mengalir dari kamera")); }
      }, 4000);
      st.cleanup.push(function () { clearInterval(t); });
    }

    function failed(g, err, reasonPromise) {
      if (g !== st.gen || st.destroyed) return;
      var base = friendly(err);
      var done = function (msg) {
        if (g !== st.gen || st.destroyed) return;
        clearMedia();
        stopTimers();
        st.running = false;
        if (err && err.status === 403) { emit("error", msg); return; }
        if (!opts.autoReconnect) { emit("error", msg); return; }
        scheduleRetry(msg);
      };
      (reasonPromise || streamReason(st.camera.id)).then(function (r) { done(r || base); }, function () { done(base); });
    }

    function scheduleRetry(msg) {
      st.retryCount++;
      var delay = Math.min(30000, 3000 * Math.pow(2, Math.min(st.retryCount - 1, 4)));
      var until = Date.now() + delay;
      emit("reconnecting", msg);
      var updateCd = function () {
        var cd = panel.querySelector(".cctvp-cd");
        if (cd) cd.textContent = "Menyambung ulang dalam " + Math.max(0, Math.ceil((until - Date.now()) / 1000)) + " detik…";
      };
      updateCd();
      st.countdownTimer = setInterval(updateCd, 1000);
      st.retryTimer = setTimeout(function () {
        st.retryTimer = null;
        if (st.countdownTimer) { clearInterval(st.countdownTimer); st.countdownTimer = null; }
        var go = function () { if (!st.destroyed && !st.paused) start(); };
        if (st.retryCount >= 2) refreshToken().then(go, go); else go();
      }, delay);
    }

    function onPlaying(g) {
      if (g !== st.gen) return;
      st.retryCount = 0;
      emit("playing");
      if (st.mode === "webrtc") setLatency(st.latency);
      startAi();
    }

    /* ---- HLS ---- */
    function runHls(g, ll) {
      var c = st.camera;
      var output = ll ? "HLS Low Latency" : (c.streamType && c.streamType !== "MJPEG" ? c.streamType : "HLS Stable");
      streamApi.start(c.id, output).then(function () {
        if (g !== st.gen) return null;
        return loadHls().catch(function (e) { return null; });
      }).then(function (Hls) {
        if (g !== st.gen) return;
        var params = { output: output };
        if (opts.quality === "sub") params.profile = "sub";
        var src = url("/streams/" + enc(c.id) + "/index.m3u8", params);
        var isSafari = /^((?!chrome|android).)*safari/i.test(navigator.userAgent);
        var useNative = (isSafari || !(Hls && Hls.isSupported())) && video.canPlayType("application/vnd.apple.mpegurl");
        if (useNative) {
          video.src = src;
          var nativeRetry = 0;
          video.onloadeddata = function () { onPlaying(g); };
          video.onerror = function () {
            if (g !== st.gen) return;
            if (video.error && video.error.code === 4 && nativeRetry < 4) {
              nativeRetry++;
              setTimeout(function () { if (g === st.gen) { video.src = src; video.load(); } }, 3000);
              return;
            }
            failed(g, new Error(video.error && video.error.code === 4 ? hlsErrorMessage("fragLoadError") : "Stream gagal dimuat di peramban"));
          };
          var lt = setInterval(function () {
            if (video.seekable && video.seekable.length) {
              var lat = video.seekable.end(video.seekable.length - 1) - video.currentTime;
              if (lat >= 0 && lat < 60) setLatency(lat);
            }
          }, 1000);
          st.cleanup.push(function () { clearInterval(lt); });
          playVideo();
          watchStall(g);
          return;
        }
        if (!Hls || !Hls.isSupported()) { failed(g, new Error("Peramban tidak mendukung HLS"), Promise.resolve(null)); return; }
        var hls = new Hls({
          lowLatencyMode: ll,
          backBufferLength: ll ? 10 : 30,
          liveSyncDuration: ll ? 3 : 6,
          liveMaxLatencyDuration: ll ? 10 : 20,
          maxLiveSyncPlaybackRate: ll ? 1.5 : 1.2,
          maxBufferLength: ll ? 8 : 30,
          maxMaxBufferLength: ll ? 12 : 60,
          manifestLoadingMaxRetry: 8,
          manifestLoadingRetryDelay: 300,
          levelLoadingMaxRetry: 8,
          levelLoadingRetryDelay: 500,
          fragLoadingMaxRetry: 8,
          fragLoadingRetryDelay: 500,
          startFragPrefetch: true,
        });
        var mediaRecovery = 0;
        st.cleanup.push(function () { try { hls.destroy(); } catch (e) { /* */ } });
        hls.loadSource(src);
        hls.attachMedia(video);
        hls.on(Hls.Events.MANIFEST_PARSED, function () { if (g === st.gen) playVideo(); });
        video.onloadeddata = function () { onPlaying(g); };
        hls.on(Hls.Events.ERROR, function (_e, data) {
          if (!data || !data.fatal || g !== st.gen) return;
          if (data.type === "mediaError" && mediaRecovery < 1) { mediaRecovery++; hls.recoverMediaError(); return; }
          if (data.type === "mediaError" && cfg().can && cfg().can.edit_cameras) {
            // Sama seperti UI asli: minta mesin beralih ke transcode untuk kamera ini.
            streamApi.fallback(c.id).catch(function () { /* */ });
          }
          var httpCode = data.response && data.response.code;
          var e2 = new Error(hlsErrorMessage(data.details, data.type));
          if (httpCode === 401 || httpCode === 403) e2.status = httpCode;
          failed(g, e2);
        });
        var lt2 = setInterval(function () {
          var lat = hls.latency;
          if (typeof lat === "number" && isFinite(lat) && lat > 0) setLatency(lat);
          else if (hls.liveSyncPosition) { var d = hls.liveSyncPosition - video.currentTime; if (d >= 0) setLatency(d); }
        }, 1000);
        st.cleanup.push(function () { clearInterval(lt2); });
        watchStall(g);
      }).catch(function (err) { failed(g, err); });
    }

    /* ---- MSE realtime ---- */
    function runMse(g) {
      var c = st.camera;
      var params = {};
      if (opts.quality === "sub") params.profile = "sub"; else params.profile = "main";
      var handle = attachRealtime(video, url("/streams/" + enc(c.id) + "/live.mp4", params), {
        onReady: function () { if (g !== st.gen) return; st.mseFails = 0; playVideo(); },
        onLatency: function (s) { if (g === st.gen) setLatency(s); },
        onError: function () {
          if (g !== st.gen) return;
          // Jalur cepat gagal → langsung HLS (tanpa menunggu), seperti UI asli.
          st.mseFails++;
          clearMedia();
          st.mode = c.streamType === "HLS Low Latency" ? "ll" : "hls";
          emit("loading");
          runHls(g, st.mode === "ll");
        },
      });
      st.cleanup.push(function () { handle.stop(); });
      video.onloadeddata = function () { onPlaying(g); };
      watchStall(g);
    }

    /* ---- WebRTC (go2rtc) ----
       Sinyal HTTP (docs/cctv-webrtc-contract.md §5):
         POST {CCTV.rtc}/api/webrtc?src=<rtc.main|rtc.sub>&token=<token>
         Content-Type: application/sdp, body = SDP offer → 200/201 body = SDP answer
       (jawaban JSON {type, sdp} juga diterima). Gagal sebelum gambar tampil →
       kamera ditandai gagal untuk sesi halaman lalu jatuh ke mode lama. */
    function runWebrtc(g) {
      var c = st.camera;
      var name = opts.quality === "sub" && c.rtc.sub ? c.rtc.sub : c.rtc.main;
      var pc = null, ctrl = null, timer = null, statsTimer = null, playing = false, done = false;

      function close() {
        done = true;
        if (timer) { clearTimeout(timer); timer = null; }
        if (statsTimer) { clearInterval(statsTimer); statsTimer = null; }
        if (ctrl) { try { ctrl.abort(); } catch (e) { /* */ } ctrl = null; }
        if (pc) {
          pc.ontrack = null; pc.oniceconnectionstatechange = null; pc.onconnectionstatechange = null;
          try { pc.close(); } catch (e) { /* */ }
          pc = null;
        }
      }
      st.cleanup.push(close);

      /** Gagal sebelum tampil → tandai kamera & pindah ke mode lama (pada generasi yang sama). */
      function fallback(err) {
        if (g !== st.gen || st.destroyed) return;
        if (window.console && console.info) console.info("[CctvPlayer] WebRTC gagal untuk " + c.id + ", beralih ke mode lama:", err && err.message ? err.message : err);
        rtcFailed[c.id] = true;
        clearMedia(); // menjalankan close() + watchdog
        st.mode = legacyMode();
        emit("loading");
        startPing(g);
        runMode(g, st.mode);
      }
      function lost(err) {
        if (done || g !== st.gen) return;
        if (!playing) { fallback(err); return; }
        failed(g, err, Promise.resolve(null)); // putus setelah tampil → sambung ulang normal
      }

      try {
        // Tanpa STUN publik bawaan: go2rtc punya IP publik & mengenali alamat klien dari pemeriksaan ICE.
        var ice = Array.isArray(cfg().rtcIceServers) ? cfg().rtcIceServers : [];
        pc = new RTCPeerConnection({ iceServers: ice, bundlePolicy: "max-bundle" });
        pc.addTransceiver("video", { direction: "recvonly" });
        pc.addTransceiver("audio", { direction: "recvonly" });
      } catch (e) { fallback(e); return; }

      var stream = new MediaStream();
      pc.ontrack = function (ev) {
        if (done || g !== st.gen) return;
        var tr = ev.track;
        if (tr && stream.getTracks().indexOf(tr) < 0) stream.addTrack(tr);
        if (video.srcObject !== stream) video.srcObject = stream;
        playVideo();
      };
      pc.oniceconnectionstatechange = function () {
        if (!pc) return;
        var s = pc.iceConnectionState;
        if (s === "failed" || s === "closed") lost(new Error("Koneksi WebRTC gagal (ICE " + s + ")"));
      };
      pc.onconnectionstatechange = function () {
        if (pc && pc.connectionState === "failed") lost(new Error("Koneksi WebRTC gagal"));
      };

      video.onloadeddata = function () {
        if (done || g !== st.gen || playing) return;
        playing = true;
        if (timer) { clearTimeout(timer); timer = null; }
        onPlaying(g);
      };
      /** Batas waktu per tahap: sinyal (gathering + POST) lalu gambar pertama setelah answer. */
      var arm = function (ms, msg) {
        if (timer) clearTimeout(timer);
        timer = setTimeout(function () { timer = null; if (!playing) lost(new Error(msg)); }, ms);
      };
      arm(RTC_GATHER_MS + RTC_TIMEOUT_MS, "Sinyal WebRTC tidak dijawab server");

      var waitGather = function () {
        return new Promise(function (resolve) {
          if (!pc || pc.iceGatheringState === "complete") { resolve(); return; }
          var peer = pc;
          var h = function () {
            if (peer.iceGatheringState === "complete") { clearTimeout(t); peer.removeEventListener("icegatheringstatechange", h); resolve(); }
          };
          var t = setTimeout(function () { peer.removeEventListener("icegatheringstatechange", h); resolve(); }, RTC_GATHER_MS);
          peer.addEventListener("icegatheringstatechange", h);
        });
      };
      var post = function (sdp, retried) {
        if (done || g !== st.gen) return Promise.reject(new Error("dibatalkan"));
        ctrl = typeof AbortController !== "undefined" ? new AbortController() : null;
        // Token lewat header (bukan query) agar tidak tercatat di access log.
        var u = rtcBase() + "/api/webrtc?src=" + enc(name);
        return fetch(u, {
          method: "POST",
          headers: { "Content-Type": "application/sdp", Accept: "application/sdp, application/json", Authorization: "Bearer " + getToken() },
          body: sdp,
          credentials: "same-origin",
          signal: ctrl ? ctrl.signal : undefined,
        }).then(function (res) {
          if (res.status === 401 && !retried) {
            return refreshToken(true).then(function (ok) {
              if (!ok) { var e1 = new Error("Sesi CCTV kedaluwarsa"); e1.status = 401; throw e1; }
              return post(sdp, true);
            });
          }
          return res.text().then(function (text) {
            if (!res.ok) {
              var msg = "Sinyal WebRTC ditolak (HTTP " + res.status + ")";
              try { var j = JSON.parse(text); if (j && (j.error || j.message)) msg = j.error || j.message; } catch (e) { /* */ }
              var e2 = new Error(msg); e2.status = res.status; throw e2;
            }
            var answer = String(text || "").trim();
            if (answer.charAt(0) === "{") {
              try { var a = JSON.parse(answer); answer = a && a.sdp ? String(a.sdp) : ""; } catch (e) { answer = ""; }
            }
            if (answer.indexOf("v=") !== 0) throw new Error("Jawaban SDP WebRTC tidak valid");
            return answer;
          });
        });
      };

      pc.createOffer().then(function (offer) {
        if (done || !pc) throw new Error("dibatalkan");
        return pc.setLocalDescription(offer);
      }).then(waitGather).then(function () {
        if (done || !pc) throw new Error("dibatalkan");
        return post(pc.localDescription.sdp, false);
      }).then(function (answer) {
        if (done || !pc) return;
        return pc.setRemoteDescription({ type: "answer", sdp: answer });
      }).then(function () {
        if (done || !pc) return;
        if (!playing) arm(RTC_TIMEOUT_MS, "WebRTC tidak menampilkan gambar dalam " + (RTC_TIMEOUT_MS / 1000) + " detik");
        // Perkiraan latensi: jitterBufferDelay / jitterBufferEmittedCount (detik) dari inbound-rtp video.
        statsTimer = setInterval(function () {
          if (!pc || g !== st.gen || !playing || typeof pc.getStats !== "function") return;
          pc.getStats().then(function (rep) {
            var lat = null;
            rep.forEach(function (r) {
              if (r.type === "inbound-rtp" && (r.kind === "video" || r.mediaType === "video") && r.jitterBufferEmittedCount > 0) {
                lat = r.jitterBufferDelay / r.jitterBufferEmittedCount;
              }
            });
            if (g === st.gen && !done) setLatency(lat !== null && isFinite(lat) ? lat : null);
          }).catch(function () { /* */ });
        }, 1000);
      }).catch(function (err) {
        if (done || g !== st.gen || (err && err.name === "AbortError")) return;
        lost(err);
      });
      watchStall(g);
    }

    /* ---- MJPEG ---- */
    function runMjpeg(g) {
      var c = st.camera;
      var pre = c.streamType === "MJPEG" ? streamApi.start(c.id, "MJPEG") : Promise.resolve();
      pre.then(function () {
        if (g !== st.gen) return;
        video.style.display = "none";
        img.style.display = "";
        img.onerror = function () { failed(g, new Error("Gambar MJPEG gagal dimuat dari server")); };
        img.src = url("/streams/" + enc(c.id) + "/video.mjpg", { r: Date.now() });
        var waited = 0;
        var t = setInterval(function () {
          if (g !== st.gen) { clearInterval(t); return; }
          if (img.naturalWidth > 0) { clearInterval(t); setLatency(0.12); onPlaying(g); return; }
          waited += 500;
          if (waited >= 30000) { clearInterval(t); failed(g, new Error("Kamera tidak mengirim frame MJPEG")); }
        }, 500);
        st.cleanup.push(function () { clearInterval(t); img.src = "data:,"; });
      }).catch(function (err) { failed(g, err); });
    }

    /* ---- Snapshot berkala ---- */
    function runSnapshot(g) {
      var c = st.camera;
      video.style.display = "none";
      img.style.display = "";
      var ctrl = null, timer = null, lastUrl = null, first = true;
      var tick = function () {
        if (g !== st.gen) return;
        ctrl = typeof AbortController !== "undefined" ? new AbortController() : null;
        grabJpeg(url("/streams/" + enc(c.id) + "/video.mjpg", { r: Date.now() }), ctrl ? ctrl.signal : undefined).then(function (blob) {
          if (g !== st.gen) return;
          var u = URL.createObjectURL(blob);
          img.onload = function () { if (lastUrl && lastUrl !== u) URL.revokeObjectURL(lastUrl); lastUrl = u; };
          img.src = u;
          if (first) { first = false; onPlaying(g); }
          timer = setTimeout(tick, Math.max(1000, opts.snapshotInterval));
        }).catch(function (err) {
          if (g !== st.gen || (err && err.name === "AbortError")) return;
          failed(g, err);
        });
      };
      tick();
      st.cleanup.push(function () {
        if (timer) clearTimeout(timer);
        if (ctrl) { try { ctrl.abort(); } catch (e) { /* */ } }
        if (lastUrl) { URL.revokeObjectURL(lastUrl); lastUrl = null; }
      });
    }

    function start() {
      if (st.destroyed) return;
      st.gen++;
      var g = st.gen;
      clearMedia();
      stopTimers();
      stopAi();
      setLatency(null);
      var c = st.camera;
      if (!c || !c.id) { emit("error", "Data kamera tidak valid"); return; }
      if (!c.enabled) { st.running = false; st.mode = null; emit("disabled"); return; }
      if (st.paused) { emit("paused"); return; }
      st.running = true;
      st.mode = resolveMode();
      emit("loading");
      // WebRTC tidak memakai ffmpeg mesin (go2rtc langsung ke kamera) → tanpa detak penonton.
      if (st.mode !== "webrtc") startPing(g);
      runMode(g, st.mode);
    }

    /** Detak penonton: mesin menghentikan ffmpeg bila tidak ada yang menonton. */
    function startPing(g) {
      if (st.pingTimer) return;
      var id = st.camera && st.camera.id;
      st.pingTimer = setInterval(function () {
        if (g === st.gen && !document.hidden) streamApi.ping(id).catch(function () { /* */ });
      }, PING_MS);
    }

    function runMode(g, mode) {
      if (mode === "webrtc") runWebrtc(g);
      else if (mode === "mse") runMse(g);
      else if (mode === "mjpeg") runMjpeg(g);
      else if (mode === "snapshot") runSnapshot(g);
      else runHls(g, mode === "ll");
    }

    function halt(leave) {
      st.gen++;
      clearMedia();
      stopTimers();
      stopAi();
      setLatency(null);
      var wasRunning = st.running;
      st.running = false;
      if (leave && wasRunning && st.camera && st.camera.id) streamApi.leave(st.camera.id).catch(function () { /* */ });
    }

    /* ---- Overlay AI ---- */
    function startAi() {
      stopAi();
      if (!opts.ai || !aiCapable(st.camera)) return;
      canvas.style.display = "";
      st.aiHist = [];
      st.aiKey = "";
      st.aiUnsub = subscribe(st.camera.id, function (data) {
        if (!data || data.type !== "ai-motion") return;
        var at = typeof data.frameAt === "number" && data.frameAt > 0 ? data.frameAt : Date.now();
        st.aiHist.push({ at: at, predictions: Array.isArray(data.predictions) ? data.predictions : [] });
        var batas = Date.now() - 15000;
        while (st.aiHist.length > 48 || (st.aiHist.length > 1 && st.aiHist[0].at < batas)) st.aiHist.shift();
      });
      var draw = function () {
        st.aiRaf = requestAnimationFrame(draw);
        if (document.hidden) return;
        drawAi();
      };
      st.aiRaf = requestAnimationFrame(draw);
    }
    function stopAi() {
      if (st.aiUnsub) { st.aiUnsub(); st.aiUnsub = null; }
      if (st.aiRaf) { cancelAnimationFrame(st.aiRaf); st.aiRaf = 0; }
      st.aiHist = [];
      st.aiKey = "";
      var ctx = canvas.getContext && canvas.getContext("2d");
      if (ctx) ctx.clearRect(0, 0, canvas.width, canvas.height);
      canvas.style.display = "none";
    }
    function drawAi() {
      var w = canvas.clientWidth, h = canvas.clientHeight;
      if (!w || !h) return;
      var target = Date.now() - Math.max(0, (st.latency || 0) * 1000);
      var hist = st.aiHist, chosen = null;
      for (var i = hist.length - 1; i >= 0; i--) if (hist[i].at <= target + 200) { chosen = hist[i]; break; }
      if (!chosen && hist.length) chosen = hist[0];
      if (chosen && target - chosen.at > 3000) chosen = null;
      var boxes = chosen ? chosen.predictions : [];
      var key = (chosen ? chosen.at : 0) + "|" + w + "x" + h + "|" + boxes.length;
      if (key === st.aiKey) return;
      st.aiKey = key;
      if (canvas.width !== w || canvas.height !== h) { canvas.width = w; canvas.height = h; }
      var ctx = canvas.getContext("2d");
      if (!ctx) return;
      ctx.clearRect(0, 0, w, h);
      if (!boxes.length) return;
      var media = st.mode === "mjpeg" || st.mode === "snapshot" ? img : video;
      var mw = media.videoWidth || media.naturalWidth || 0;
      var mh = media.videoHeight || media.naturalHeight || 0;
      var fw = mw > 0 ? mw : (boxes[0].frameWidth || 640);
      var fh = mw > 0 ? mh : (boxes[0].frameHeight || 480);
      var frameFw = boxes[0].frameWidth || fw, frameFh = boxes[0].frameHeight || fh;
      var scale = opts.fit === "contain" ? Math.min(w / fw, h / fh) : Math.max(w / fw, h / fh);
      var ox = (w - fw * scale) / 2, oy = (h - fh * scale) / 2;
      var kx = (fw * scale) / frameFw, ky = (fh * scale) / frameFh;
      var sens = Number(st.camera.aiSensitivity);
      var threshold = (isFinite(sens) && sens > 0 ? sens : 50) / 100;
      var fontPx = Math.max(10, Math.round(w / 60));
      ctx.lineWidth = Math.max(1.5, w / 640);
      ctx.font = "bold " + fontPx + "px sans-serif";
      var PET = ["cat", "dog", "bird", "horse", "sheep", "cow"];
      boxes.forEach(function (box) {
        if (!box || !Array.isArray(box.bbox) || box.bbox.length < 4 || box.score < threshold) return;
        var person = box.class === "person", pet = PET.indexOf(box.class) >= 0;
        var color = person ? "#ef4444" : pet ? "#10b981" : "#3b82f6";
        var bx = ox + box.bbox[0] * kx, by = oy + box.bbox[1] * ky, bw = box.bbox[2] * kx, bh = box.bbox[3] * ky;
        if (bw < 2 || bh < 2) return;
        ctx.strokeStyle = color;
        ctx.fillStyle = person ? "rgba(239,68,68,0.13)" : pet ? "rgba(16,185,129,0.13)" : "rgba(59,130,246,0.13)";
        ctx.strokeRect(bx, by, bw, bh);
        ctx.fillRect(bx, by, bw, bh);
        var label = box.class + " " + Math.round(box.score * 100) + "%";
        var lw = ctx.measureText(label).width + 10, lh = fontPx + 6, ly = Math.max(0, by - lh - 1);
        ctx.fillStyle = color;
        ctx.fillRect(bx, ly, lw, lh);
        ctx.fillStyle = "#fff";
        ctx.fillText(label, bx + 5, ly + lh - 5);
      });
    }

    /* ---- Visibilitas: hemat bandwidth ---- */
    function evaluateVisibility() {
      if (!opts.lazy || st.destroyed) return;
      var shouldRun = st.visible && !st.tabHidden;
      if (st.hideTimer) { clearTimeout(st.hideTimer); st.hideTimer = null; }
      if (shouldRun) {
        if (st.paused && st.pauseReason === "hidden") { st.paused = false; st.pauseReason = null; start(); }
      } else if (!st.paused && st.camera && st.camera.enabled) {
        // Jeda tab tersembunyi lebih longgar supaya ganti tab sebentar tidak memutus stream.
        st.hideTimer = setTimeout(function () {
          st.hideTimer = null;
          if (st.paused || st.destroyed) return;
          st.paused = true; st.pauseReason = "hidden";
          halt(true);
          emit("paused");
        }, st.tabHidden ? 15000 : 2500);
      }
    }
    var io = null;
    if (opts.lazy && typeof IntersectionObserver !== "undefined") {
      st.awaitIo = true;
      io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) { st.visible = en.isIntersecting; });
        if (st.awaitIo) {
          // Mulai pertama ditunda sampai tahu petak terlihat: wall panjang
          // tidak menyalakan puluhan stream sekaligus lalu menjedanya.
          st.awaitIo = false;
          if (st.visible && !st.tabHidden) start();
          else if (st.camera && st.camera.enabled) { st.paused = true; st.pauseReason = "hidden"; emit("paused"); }
          else start();
          return;
        }
        evaluateVisibility();
      }, { threshold: 0.01 });
      io.observe(root);
    }
    var onVis = function () { st.tabHidden = !!document.hidden; evaluateVisibility(); };
    if (opts.lazy) document.addEventListener("visibilitychange", onVis);
    var ro = null;
    if (typeof ResizeObserver !== "undefined") { ro = new ResizeObserver(setSmall); ro.observe(root); }
    var onUnload = function () { if (st.running && st.camera) streamApi.leave(st.camera.id).catch(function () { /* */ }); };
    window.addEventListener("pagehide", onUnload);

    /* ---- Handle publik ---- */
    function reload() { st.retryCount = 0; st.mseFails = 0; if (st.paused && st.pauseReason === "manual") { st.paused = false; st.pauseReason = null; } start(); }
    function destroy() {
      if (st.destroyed) return;
      halt(true);
      st.destroyed = true;
      if (st.hideTimer) clearTimeout(st.hideTimer);
      if (io) io.disconnect();
      if (ro) ro.disconnect();
      if (opts.lazy) document.removeEventListener("visibilitychange", onVis);
      window.removeEventListener("pagehide", onUnload);
      if (root.parentNode) root.parentNode.removeChild(root);
    }
    function snapshot(o) {
      o = o || {};
      return new Promise(function (resolve) {
        var media = img.style.display !== "none" ? img : video;
        var w = media.videoWidth || media.naturalWidth || 0;
        var h = media.videoHeight || media.naturalHeight || 0;
        if (!w || !h) { resolve(null); return; }
        try {
          var cv = document.createElement("canvas");
          cv.width = w; cv.height = h;
          cv.getContext("2d").drawImage(media, 0, 0, w, h);
          var data = cv.toDataURL("image/jpeg", 0.92);
          if (o.download) {
            var a = document.createElement("a");
            var name = (st.camera.name || st.camera.id || "kamera").replace(/[^\w\-]+/g, "_");
            var ts = new Date();
            var pad = function (n) { return ("0" + n).slice(-2); };
            a.href = data;
            a.download = o.filename || ("snapshot_" + name + "_" + ts.getFullYear() + pad(ts.getMonth() + 1) + pad(ts.getDate()) + "_" + pad(ts.getHours()) + pad(ts.getMinutes()) + pad(ts.getSeconds()) + ".jpg");
            document.body.appendChild(a); a.click(); a.remove();
          }
          resolve(data);
        } catch (e) { resolve(null); }
      });
    }

    var handle = {
      el: root,
      video: video,
      destroy: destroy,
      reload: reload,
      snapshot: snapshot,
      setQuality: function (q) {
        q = q === "sub" ? "sub" : "main";
        if (q === opts.quality) return;
        opts.quality = q;
        if (st.running || st.status === "reconnecting" || st.status === "error") reload();
      },
      setMode: function (m) {
        if (!MODE_LABEL[m]) m = "auto";
        if (m === opts.mode) return;
        opts.mode = m;
        st.mseFails = 0;
        if (m === "webrtc" && st.camera) delete rtcFailed[st.camera.id];
        if (st.running || st.status === "reconnecting" || st.status === "error") reload();
      },
      setMuted: function (b) { opts.muted = !!b; applyVolume(); if (!opts.muted) playVideo(); },
      setShowLatency: function (b) { opts.showLatency = !!b; setLatency(st.latency); },
      pause: function () { if (st.paused && st.pauseReason === "manual") return; st.paused = true; st.pauseReason = "manual"; halt(true); emit("paused"); },
      resume: function () { if (!st.paused) return; st.paused = false; st.pauseReason = null; start(); },
      update: function (cam) {
        if (!cam) return;
        var prev = st.camera || {};
        st.camera = cam;
        var restart = prev.id !== cam.id || !!prev.enabled !== !!cam.enabled || prev.streamType !== cam.streamType || prev.sourceType !== cam.sourceType ||
          JSON.stringify(prev.rtc || null) !== JSON.stringify(cam.rtc || null);
        if (restart) { if (prev.id && prev.id !== cam.id) halt(true); reload(); }
        else if (st.status === "playing" && aiCapable(cam) !== !!st.aiUnsub && opts.ai) startAi();
      },
      getState: function () {
        return { status: st.status, message: st.message, mode: st.mode, modeLabel: MODE_LABEL[st.mode] || st.mode, quality: opts.quality, latency: st.latency, muted: opts.muted, paused: st.paused };
      },
      get camera() { return st.camera; },
    };

    if (!st.awaitIo) start();
    return handle;
  }

  function esc(s) {
    return String(s == null ? "" : s).replace(/[&<>"']/g, function (ch) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[ch];
    });
  }

  window.CctvPlayer = {
    __v: 1,
    mount: mount,
    MODES: MODES,
    modeLabel: function (m) { return MODE_LABEL[m] || m; },
    realtimeSupported: realtimeSupported,
    rtcSupported: rtcSupported,
    aiCapable: aiCapable,
    api: api,
    url: url,
    stream: streamApi,
    ptz: ptz,
    subscribe: subscribe,
    refreshToken: refreshToken,
    viewerId: function () { return VID; },
    loadHls: loadHls,
    esc: esc,
  };
})();

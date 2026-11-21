/*
 * CctvApi — klien browser ke mesin CCTV (same-origin via nginx /cctv-engine/api).
 * Butuh window.CCTV dari partial cctv._bootstrap.
 *
 *   CctvApi.get('/cameras')                  → GET  /cctv-engine/api/cameras
 *   CctvApi.post('/streams/ID/start', body, {params:{vid}})
 *   CctvApi.put / .patch / .del(path, body)
 *   CctvApi.url('/streams/ID/index.m3u8', {q:1}) → URL absolut + ?token=&vid=
 *   CctvApi.refreshToken()                   → GET /cctv/token (billing) → {token, exp}
 *   CctvApi.on('token'|'online'|'offline'|'error', fn) / CctvApi.emit(name, data)
 * Path boleh diawali "/api/..." (gaya api.ts asli) — prefix itu dibuang otomatis.
 * Opsi: {silent:true} = tanpa toast; {params:{}} = query string; {raw:true} = kembalikan Response.
 */
(function () {
    'use strict';
    if (window.CctvApi) return;

    var C = window.CCTV = window.CCTV || {};
    C.base = C.base || '/cctv-engine';
    C.api = C.api || (C.base + '/api');
    C.can = C.can || {};

    var listeners = {};
    var refreshing = null;
    var refreshTimer = null;

    function on(name, fn) {
        (listeners[name] = listeners[name] || []).push(fn);
        return function () { off(name, fn); };
    }
    function off(name, fn) {
        listeners[name] = (listeners[name] || []).filter(function (f) { return f !== fn; });
    }
    function emit(name, data) {
        (listeners[name] || []).slice().forEach(function (fn) {
            try { fn(data); } catch (e) { console.error('[CctvApi] listener', name, e); }
        });
        try { window.dispatchEvent(new CustomEvent('cctv:' + name, { detail: data })); } catch (e) { /* abaikan */ }
    }

    function viewerId() {
        var key = 'cctv-lite-viewer-id-v1';
        var id = null;
        try { id = localStorage.getItem(key); } catch (e) { /* abaikan */ }
        if (!id) {
            id = 'v_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 10);
            try { localStorage.setItem(key, id); } catch (e) { /* abaikan */ }
        }
        return id;
    }

    function normPath(path) {
        path = String(path || '');
        if (/^https?:\/\//i.test(path)) return path;
        if (path.charAt(0) !== '/') path = '/' + path;
        if (path.indexOf('/api/') === 0) path = path.slice(4);
        else if (path === '/api') path = '';
        return C.api + path;
    }

    function qs(params) {
        if (!params) return '';
        var parts = [];
        Object.keys(params).forEach(function (k) {
            var v = params[k];
            if (v === undefined || v === null || v === '') return;
            if (Array.isArray(v)) {
                v.forEach(function (x) { parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(x)); });
            } else {
                parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(v));
            }
        });
        return parts.join('&');
    }

    function appendQs(url, params) {
        var q = qs(params);
        if (!q) return url;
        return url + (url.indexOf('?') === -1 ? '?' : '&') + q;
    }

    /** URL absolut (untuk <video>, <img>, hls.js, unduhan) dengan ?token=&vid=. */
    function url(path, params) {
        var p = Object.assign({}, params || {});
        if (C.token && p.token === undefined) p.token = C.token;
        if (p.vid === undefined) p.vid = viewerId();
        return appendQs(normPath(path), p);
    }

    function toast(type, msg) {
        if (typeof window.showToast === 'function') window.showToast(type, msg);
        else if (type === 'error') window.alert(msg);
    }

    function setOnline(state) {
        state = !!state;
        if (C.online === state) return;
        C.online = state;
        var pill = document.getElementById('cctv-engine-pill');
        if (pill) {
            pill.innerHTML = state
                ? '<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-green-50 text-green-700 font-semibold"><span class="w-2 h-2 rounded-full bg-green-500"></span> Server CCTV online</span>'
                : '<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-red-50 text-red-700 font-semibold"><span class="w-2 h-2 rounded-full bg-red-500"></span> Server CCTV offline</span>';
        }
        var banner = document.getElementById('cctv-offline-banner');
        if (banner && state) banner.style.display = 'none';
        emit(state ? 'online' : 'offline', null);
    }

    function scheduleRefresh() {
        if (refreshTimer) clearTimeout(refreshTimer);
        if (!C.exp) return;
        // Perbarui 5 menit sebelum kedaluwarsa (min 30 detik dari sekarang).
        var ms = Math.max(30000, (C.exp * 1000) - Date.now() - 300000);
        refreshTimer = setTimeout(function () { refreshToken().catch(function () {}); }, Math.min(ms, 2147483000));
    }

    /** Minta token SSO baru ke billing (sesi login). */
    function refreshToken() {
        if (refreshing) return refreshing;
        refreshing = fetch(C.tokenUrl || '/cctv/token', {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                if (!res.ok || !data.token) {
                    var err = new Error(data.message || ('Gagal memperbarui token CCTV (HTTP ' + res.status + ').'));
                    err.status = res.status;
                    throw err;
                }
                C.token = data.token;
                C.exp = data.exp || null;
                if (data.role) C.role = data.role;
                if (data.can) C.can = Object.assign({}, C.can, data.can);
                scheduleRefresh();
                emit('token', { token: C.token, exp: C.exp });
                return { token: C.token, exp: C.exp };
            });
        }).finally(function () { refreshing = null; });
        return refreshing;
    }

    function request(method, path, body, opts) {
        opts = opts || {};
        var target = appendQs(normPath(path), opts.params);
        var attempt = function (retried) {
            var headers = Object.assign({ 'Accept': 'application/json' }, opts.headers || {});
            if (C.token) headers['Authorization'] = 'Bearer ' + C.token;
            var init = { method: method, headers: headers, credentials: 'same-origin' };
            if (body !== undefined && body !== null && method !== 'GET' && method !== 'HEAD') {
                if (typeof FormData !== 'undefined' && body instanceof FormData) {
                    init.body = body;
                } else {
                    headers['Content-Type'] = 'application/json';
                    init.body = JSON.stringify(body);
                }
            }
            if (opts.signal) init.signal = opts.signal;

            return fetch(target, init).then(function (res) {
                if (res.status === 401 && !retried) {
                    return refreshToken().then(function () { return attempt(true); });
                }
                // 502/503/504 dari nginx = mesin mati / tidak dapat dijangkau.
                if (res.status === 502 || res.status === 503 || res.status === 504) setOnline(false);
                else setOnline(true);

                if (opts.raw) return res;

                return res.text().then(function (text) {
                    var data;
                    try { data = text ? JSON.parse(text) : undefined; } catch (e) { data = text; }
                    if (!res.ok) {
                        var msg = (data && typeof data === 'object' && (data.error || data.message))
                            || (res.status >= 502 && res.status <= 504 ? 'Server CCTV tidak terhubung.' : ('HTTP ' + res.status));
                        if (typeof msg === 'object') msg = msg.message || JSON.stringify(msg);
                        var err = new Error(msg);
                        err.status = res.status;
                        err.data = data;
                        throw err;
                    }
                    return data;
                });
            }, function (netErr) {
                if (netErr && netErr.name === 'AbortError') throw netErr;
                setOnline(false);
                var err = new Error('Server CCTV tidak terhubung.');
                err.status = 0;
                err.cause = netErr;
                throw err;
            });
        };

        return attempt(false).catch(function (err) {
            if (err && err.name === 'AbortError') throw err;
            emit('error', err);
            if (!opts.silent) toast('error', (err && err.message) || 'Permintaan CCTV gagal.');
            throw err;
        });
    }

    // ── Format bantu (dipakai beberapa halaman CCTV) ──
    var fmt = {
        bytes: function (n) {
            n = Number(n) || 0;
            var u = ['B', 'KB', 'MB', 'GB', 'TB'], i = 0;
            while (n >= 1024 && i < u.length - 1) { n /= 1024; i++; }
            return (i ? n.toFixed(n >= 100 ? 0 : 1) : n) + ' ' + u[i];
        },
        bits: function (bps) {
            bps = Number(bps) || 0;
            var u = ['bps', 'Kbps', 'Mbps', 'Gbps'], i = 0;
            while (bps >= 1000 && i < u.length - 1) { bps /= 1000; i++; }
            return (i ? bps.toFixed(bps >= 100 ? 0 : 1) : Math.round(bps)) + ' ' + u[i];
        },
        dateTime: function (v) {
            if (!v) return '-';
            var d = new Date(typeof v === 'number' && v < 1e12 ? v * 1000 : v);
            if (isNaN(d.getTime())) return String(v);
            return d.toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' });
        },
        ago: function (v) {
            if (!v) return '-';
            var d = new Date(typeof v === 'number' && v < 1e12 ? v * 1000 : v);
            var s = Math.round((Date.now() - d.getTime()) / 1000);
            if (isNaN(s)) return String(v);
            if (s < 60) return s + ' dtk lalu';
            if (s < 3600) return Math.floor(s / 60) + ' mnt lalu';
            if (s < 86400) return Math.floor(s / 3600) + ' jam lalu';
            return Math.floor(s / 86400) + ' hari lalu';
        },
        duration: function (sec) {
            sec = Math.max(0, Math.floor(Number(sec) || 0));
            var d = Math.floor(sec / 86400), h = Math.floor((sec % 86400) / 3600), m = Math.floor((sec % 3600) / 60);
            if (d) return d + 'h ' + h + 'j';
            if (h) return h + 'j ' + m + 'm';
            return m + 'm ' + (sec % 60) + 'd';
        }
    };

    window.CctvApi = {
        config: C,
        request: request,
        get: function (path, params, opts) { return request('GET', path, null, Object.assign({}, opts || {}, { params: Object.assign({}, (opts && opts.params) || {}, params || {}) })); },
        post: function (path, body, opts) { return request('POST', path, body === undefined ? {} : body, opts); },
        put: function (path, body, opts) { return request('PUT', path, body === undefined ? {} : body, opts); },
        patch: function (path, body, opts) { return request('PATCH', path, body === undefined ? {} : body, opts); },
        del: function (path, body, opts) { return request('DELETE', path, body, opts); },
        url: url,
        viewerId: viewerId,
        refreshToken: refreshToken,
        token: function () { return C.token || null; },
        on: on,
        off: off,
        emit: emit,
        toast: toast,
        setOnline: setOnline,
        fmt: fmt
    };

    // Panggil endpoint billing (bukan mesin) dengan CSRF — mis. PUT /cctv/pengaturan.
    window.CctvApi.billing = function (method, path, body) {
        return fetch(path, {
            method: method,
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': C.csrf || (document.querySelector('meta[name="csrf-token"]') || {}).content || ''
            },
            body: body === undefined ? undefined : JSON.stringify(body)
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                if (!res.ok) {
                    var err = new Error(data.message || ('HTTP ' + res.status));
                    err.status = res.status;
                    err.data = data;
                    throw err;
                }
                return data;
            });
        });
    };

    if (!C.token && C.enabled && C.configured) refreshToken().catch(function () {});
    else scheduleRefresh();
})();

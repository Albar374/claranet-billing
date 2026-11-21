/*
 * Playback rekaman CCTV (port pages/Playback.tsx + features/playback/*).
 *
 * Mesin menyimpan rekaman sebagai segmen HLS `record_hls/<id>/seg_<unix>.ts`.
 * - GET  /streams/:id/playback-info?date=&start=&end=  → segmentMappings (blok kontinu: ts, offset, duration)
 * - GET  /streams/:id/playback.m3u8?date=&start=&end=  → playlist VOD (diputar hls.js)
 * - GET  /streams/:id/download?start=&end=              → MP4 potongan
 * - GET  /streams/:id/snapshot-at?time=                 → JPEG dari rekaman
 * - DEL  /streams/:id/recordings/today?date=            → hapus rekaman tanggal itu (butuh izin pengaturan)
 * - GET  /events, /events/snapshot/:id, /events/storage-status
 * Waktu "video.currentTime" dipetakan ke unix lewat segmentMappings (celah rekaman dilompati playlist).
 *
 * Kelas Tailwind sengaja tidak ditulis di file ini (public/js tidak dipindai Tailwind);
 * warna dinamis memakai style inline.
 */
(function () {
    'use strict';

    const HLS_CDN = 'https://cdn.jsdelivr.net/npm/hls.js@1.5.18/dist/hls.min.js';

    /* ───────────── utilitas bersama (juga dipakai events.js) ───────────── */
    const U = window.CctvUtil = window.CctvUtil || {};

    U.pad = U.pad || (n => String(n).padStart(2, '0'));
    U.localDate = U.localDate || function (d) {
        d = d || new Date();
        return d.getFullYear() + '-' + U.pad(d.getMonth() + 1) + '-' + U.pad(d.getDate());
    };
    U.hms = U.hms || function (unix) {
        if (unix == null) return '--:--:--';
        const d = new Date(unix * 1000);
        return U.pad(d.getHours()) + ':' + U.pad(d.getMinutes()) + ':' + U.pad(d.getSeconds());
    };
    U.bytes = U.bytes || function (b) {
        b = Number(b) || 0;
        const u = ['B', 'KB', 'MB', 'GB', 'TB'];
        let i = 0;
        while (b >= 1024 && i < u.length - 1) { b /= 1024; i++; }
        return (i ? b.toFixed(b >= 100 ? 0 : 1) : b) + ' ' + u[i];
    };
    U.toast = U.toast || function (type, msg) {
        if (typeof window.showToast === 'function') window.showToast(type, msg);
        else if (type === 'error') alert(msg);
    };
    /* Jenis event → label, ikon FA6, warna (port badge Events.tsx). */
    U.eventKind = U.eventKind || function (evt) {
        const t = String((evt && evt.type) || '').toLowerCase();
        const c = String((evt && evt.classification) || '').toLowerCase();
        if (t === 'sound') return { key: 'sound', label: 'Suara', icon: 'fa-volume-high', color: '#0891b2' };
        if (t === 'person' || t === 'human' || c === 'human') return { key: 'human', label: 'Orang', icon: 'fa-user', color: '#e11d48' };
        if (['cat', 'dog', 'bird', 'horse', 'sheep', 'cow', 'pet'].includes(t) || c === 'pet') return { key: 'pet', label: 'Hewan', icon: 'fa-paw', color: '#059669' };
        if (['car', 'motorcycle', 'bus', 'truck', 'bicycle', 'vehicle'].includes(t)) return { key: 'vehicle', label: 'Kendaraan', icon: 'fa-car', color: '#2563eb' };
        if (t === 'face') return { key: 'face', label: 'Wajah', icon: 'fa-face-smile', color: '#7c3aed' };
        return { key: 'motion', label: 'Gerakan', icon: 'fa-person-running', color: '#d97706' };
    };
    U.eventUnix = U.eventUnix || (evt => Math.floor(new Date(evt.ts).getTime() / 1000));

    /*
     * Pembungkus API mesin. Memakai CctvApi (client.js C2) bila ada; path selalu
     * relatif terhadap `${CCTV.api}` (mis. "/events").
     */
    U.api = U.api || (function () {
        const cfg = () => window.CCTV || {};
        const base = () => (cfg().api || '/cctv-engine/api').replace(/\/$/, '');
        const qs = params => {
            const p = new URLSearchParams();
            Object.entries(params || {}).forEach(([k, v]) => { if (v !== undefined && v !== null && v !== '') p.set(k, v); });
            const s = p.toString();
            return s ? '?' + s : '';
        };
        async function raw(method, path, body, params) {
            const headers = { Accept: 'application/json' };
            if (cfg().token) headers.Authorization = 'Bearer ' + cfg().token;
            if (body !== undefined) headers['Content-Type'] = 'application/json';
            const res = await fetch(base() + path + qs(params), { method, headers, body: body !== undefined ? JSON.stringify(body) : undefined });
            const text = await res.text();
            let data = null;
            try { data = text ? JSON.parse(text) : null; } catch (e) { data = text; }
            if (!res.ok) {
                const msg = (data && data.error) || (typeof data === 'string' && data) || ('HTTP ' + res.status);
                const err = new Error(msg); err.status = res.status; throw err;
            }
            return data;
        }
        const A = () => window.CctvApi;
        const Q = { silent: true };   // pesan galat ditangani halaman sendiri
        return {
            get(path, params) { return A() ? A().get(path, params, Q) : raw('GET', path, undefined, params); },
            post(path, body) { return A() ? A().post(path, body || {}, Q) : raw('POST', path, body || {}); },
            put(path, body) { return A() ? A().put(path, body || {}, Q) : raw('PUT', path, body || {}); },
            del(path, params) { return A() ? A().del(path, null, { silent: true, params }) : raw('DELETE', path, undefined, params); },
            url(path, params) {
                if (A() && typeof A().url === 'function') return A().url(path, params);
                return base() + path + qs(Object.assign({}, params || {}, { token: cfg().token }));
            },
        };
    })();

    U.loadHls = U.loadHls || function () {
        if (window.Hls) return Promise.resolve(window.Hls);
        if (U._hlsPromise) return U._hlsPromise;
        U._hlsPromise = new Promise((resolve, reject) => {
            const s = document.createElement('script');
            s.src = HLS_CDN;
            s.onload = () => resolve(window.Hls);
            s.onerror = () => { U._hlsPromise = null; reject(new Error('Gagal memuat hls.js')); };
            document.head.appendChild(s);
        });
        return U._hlsPromise;
    };

    /* Pasang playlist HLS ke <video>. Mengembalikan {destroy}. */
    U.attachHls = U.attachHls || async function (video, src, { onReady, onError } = {}) {
        const nativeHls = /^((?!chrome|android).)*safari/i.test(navigator.userAgent) && video.canPlayType('application/vnd.apple.mpegurl');
        if (nativeHls) {
            video.src = src;
            const h = () => onReady && onReady();
            video.addEventListener('loadedmetadata', h, { once: true });
            return { destroy() { video.removeAttribute('src'); video.load(); } };
        }
        const Hls = await U.loadHls();
        if (!Hls || !Hls.isSupported()) { onError && onError('Peramban tidak mendukung HLS'); return { destroy() {} }; }
        const hls = new Hls({ maxBufferLength: 30, manifestLoadingMaxRetry: 6, manifestLoadingRetryDelay: 1000 });
        let mediaRetry = 0;
        hls.loadSource(src);
        hls.attachMedia(video);
        hls.on(Hls.Events.MANIFEST_PARSED, () => onReady && onReady());
        hls.on(Hls.Events.ERROR, (_e, data) => {
            if (!data.fatal) return;
            if (data.type === Hls.ErrorTypes.MEDIA_ERROR && mediaRetry < 3) { mediaRetry++; hls.recoverMediaError(); }
            else if (data.type === Hls.ErrorTypes.NETWORK_ERROR && mediaRetry < 6) { mediaRetry++; hls.startLoad(); }
            else { hls.destroy(); onError && onError('Gagal memuat segmen rekaman'); }
        });
        return { destroy() { try { hls.destroy(); } catch (e) { /* abaikan */ } } };
    };

    const ZOOMS = [
        { key: '24h', label: '24 jam', span: 86400 },
        { key: '6h', label: '6 jam', span: 21600 },
        { key: '1h', label: '1 jam', span: 3600 },
        { key: '15m', label: '15 menit', span: 900 },
    ];

    /* ───────────── komponen Alpine ───────────── */
    window.cctvPlayback = function () {
        return {
            cameras: [],
            cameraId: '',
            date: U.localDate(),
            windowMin: 'none',          // 'none' = sehari penuh; selain itu menit di sekitar windowCenter
            windowCenter: null,
            info: null,
            loading: false,
            error: '',
            events: [],
            eventFilter: 'all',
            storage: null,
            // pemutar
            playing: false,
            muted: true,
            speed: 1,
            speeds: [0.5, 1, 2, 4, 8, 16],
            currentTs: null,
            jumpTime: '',
            poster: '',
            // timeline
            zooms: ZOOMS,
            zoom: '24h',
            viewStart: 0,
            hoverTs: null,
            hoverX: 0,
            // unduh
            dlStart: '',
            dlEnd: '',
            downloading: false,
            snapshotModal: null,
            confirmDelete: false,
            _player: null,
            _pendingSeek: null,
            _loadSeq: 0,

            get can() { return (window.CCTV && window.CCTV.can) || {}; },
            get online() { return !window.CCTV || window.CCTV.online !== false; },
            get camera() { return this.cameras.find(c => c.id === this.cameraId) || null; },
            get dayStart() { return Math.floor(new Date(this.date + 'T00:00:00').getTime() / 1000); },
            get span() { return (ZOOMS.find(z => z.key === this.zoom) || ZOOMS[0]).span; },
            get viewEnd() { return this.viewStart + this.span; },
            get segments() { return (this.info && this.info.segmentMappings) || []; },
            get recordedSeconds() { return this.segments.reduce((a, s) => a + (s.duration || 0), 0); },
            get filteredEvents() {
                return this.events.filter(e => this.eventFilter === 'all' || U.eventKind(e).key === this.eventFilter);
            },
            get sitesCameras() {
                const map = {};
                this.cameras.forEach(c => { (map[c.site || 'Tanpa site'] = map[c.site || 'Tanpa site'] || []).push(c); });
                return Object.keys(map).sort().map(site => ({ site, cameras: map[site] }));
            },

            async init() {
                const q = new URLSearchParams(location.search);
                if (q.get('date')) this.date = q.get('date');
                const seekTs = q.get('ts') ? parseInt(q.get('ts'), 10) : null;
                this.viewStart = this.dayStart;
                try {
                    const cams = await U.api.get('/cameras');
                    this.cameras = (Array.isArray(cams) ? cams : (cams && cams.cameras) || [])
                        .sort((a, b) => String(a.site || '').localeCompare(String(b.site || '')) || String(a.name).localeCompare(String(b.name)));
                } catch (e) {
                    this.error = 'Gagal memuat daftar kamera: ' + e.message;
                }
                this.loadStorage();
                const want = q.get('camera');
                if (want && this.cameras.some(c => c.id === want)) this.cameraId = want;
                else if (this.cameras.length) this.cameraId = this.cameras[0].id;
                if (seekTs) this._pendingSeek = seekTs;
                if (this.cameraId) await this.reload();
                this.$watch('cameraId', () => this.reload());
                this.$watch('date', () => { this.windowCenter = null; this.viewStart = this.dayStart; this.reload(); });
                this.$watch('windowMin', v => {
                    if (v !== 'none' && this.windowCenter == null) this.windowCenter = this.currentTs || (this.info && this.info.firstSegmentUnixTime) || this.dayStart + 43200;
                    this.reload(this.currentTs);
                });
                this.$watch('speed', v => { if (this.$refs.video) this.$refs.video.playbackRate = v; });
                window.addEventListener('beforeunload', () => this.destroyPlayer());
            },

            async loadStorage() {
                try { this.storage = await U.api.get('/events/storage-status'); } catch (e) { this.storage = null; }
            },

            windowRange() {
                if (this.windowMin === 'none' || this.windowCenter == null) return {};
                const half = (parseInt(this.windowMin, 10) * 60) / 2;
                return { start: Math.floor(this.windowCenter - half), end: Math.floor(this.windowCenter + half) };
            },

            async reload(seekTo) {
                if (!this.cameraId) return;
                const seq = ++this._loadSeq;
                this.loading = true;
                this.error = '';
                this.destroyPlayer();
                this.info = null;
                this.currentTs = null;
                this.playing = false;
                this.loadEvents();
                try {
                    const params = Object.assign({ date: this.date }, this.windowRange());
                    const info = await U.api.get('/streams/' + encodeURIComponent(this.cameraId) + '/playback-info', params);
                    if (seq !== this._loadSeq) return;
                    this.info = info;
                    if (!info || !info.hasRecording) { this.loading = false; return; }
                    const target = this._pendingSeek || seekTo || info.firstSegmentUnixTime;
                    this._pendingSeek = null;
                    this.currentTs = target;
                    this.dlStart = U.hms(target).slice(0, 5);
                    this.dlEnd = U.hms(Math.min(target + 300, info.lastSegmentUnixTime || target + 300)).slice(0, 5);
                    this.centerView(target);
                    await this.$nextTick();
                    await this.startPlayer(target);
                } catch (e) {
                    if (seq === this._loadSeq) this.error = 'Gagal memuat rekaman: ' + e.message;
                } finally {
                    if (seq === this._loadSeq) this.loading = false;
                }
            },

            async loadEvents() {
                const camId = this.cameraId, date = this.date;
                try {
                    const all = await U.api.get('/events');
                    if (camId !== this.cameraId || date !== this.date) return;
                    this.events = (Array.isArray(all) ? all : [])
                        .filter(e => e.cameraId === camId && U.localDate(new Date(e.ts)) === date)
                        .sort((a, b) => new Date(b.ts) - new Date(a.ts));
                } catch (e) {
                    this.events = [];
                }
            },

            async startPlayer(seekTs) {
                const video = this.$refs.video;
                if (!video) return;
                const params = Object.assign({ date: this.date }, this.windowRange());
                const src = U.api.url('/streams/' + encodeURIComponent(this.cameraId) + '/playback.m3u8', params);
                video.muted = this.muted;
                this._player = await U.attachHls(video, src, {
                    onReady: () => {
                        video.playbackRate = this.speed;
                        if (seekTs) this.seekVideo(seekTs); else video.play().catch(() => {});
                    },
                    onError: msg => { this.error = msg; },
                });
            },

            destroyPlayer() {
                if (this._player) { this._player.destroy(); this._player = null; }
            },

            /* unix → detik video, lewat blok segmentMappings (port seekToTimestamp). */
            tsToOffset(ts) {
                const m = this.segments;
                if (!m.length) return Math.max(0, ts - ((this.info && this.info.firstSegmentUnixTime) || ts));
                let found = m.find(b => ts >= b.ts && ts < b.ts + b.duration);
                if (!found) {
                    const before = m.filter(b => b.ts <= ts);
                    found = before.length ? before[before.length - 1] : m[0];
                    if (ts > found.ts + found.duration) return found.offset + found.duration - 0.5;
                }
                return found.offset + Math.max(0, ts - found.ts);
            },
            offsetToTs(t) {
                const m = this.segments;
                if (!m.length) return ((this.info && this.info.firstSegmentUnixTime) || 0) + t;
                let b = m.find(x => t >= x.offset && t < x.offset + x.duration);
                if (!b) { const before = m.filter(x => x.offset <= t); b = before.length ? before[before.length - 1] : m[0]; }
                return Math.floor(b.ts + (t - b.offset));
            },
            hasRecordingAt(ts) { return this.segments.some(b => ts >= b.ts && ts < b.ts + b.duration + 1); },

            seekVideo(ts) {
                const video = this.$refs.video;
                if (!video) return;
                video.currentTime = Math.max(0, this.tsToOffset(ts));
                video.play().catch(() => {});
            },

            /* Lompat ke waktu tertentu; di luar jendela → muat ulang dengan pusat baru. */
            seek(ts) {
                if (!this.info || !this.info.hasRecording) return;
                const r = this.windowRange();
                if (r.start !== undefined && (ts < r.start || ts > r.end)) {
                    this.windowCenter = ts;
                    this.reload(ts);
                    return;
                }
                this.currentTs = ts;
                this.poster = '';
                this.seekVideo(ts);
                if (ts < this.viewStart || ts > this.viewEnd) this.centerView(ts);
            },

            onTimeUpdate() {
                const v = this.$refs.video;
                if (!v || !this.info || !this.info.hasRecording) return;
                this.currentTs = this.offsetToTs(v.currentTime);
                if (this.zoom !== '24h' && (this.currentTs > this.viewEnd - this.span * 0.05)) this.centerView(this.currentTs);
            },

            togglePlay() {
                const v = this.$refs.video;
                if (!v) return;
                if (v.paused) v.play().catch(() => {}); else v.pause();
            },
            toggleMute() { this.muted = !this.muted; if (this.$refs.video) this.$refs.video.muted = this.muted; },
            skip(sec) { if (this.currentTs != null) this.seek(this.currentTs + sec); },
            fullscreen() {
                const el = this.$refs.videoWrap;
                if (!el) return;
                if (document.fullscreenElement) document.exitFullscreen(); else (el.requestFullscreen || el.webkitRequestFullscreen || function () {}).call(el);
            },
            doJump() {
                const m = String(this.jumpTime || '').match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/);
                if (!m) { U.toast('warning', 'Format waktu HH:MM atau HH:MM:SS'); return; }
                this.seek(this.dayStart + (+m[1]) * 3600 + (+m[2]) * 60 + (+(m[3] || 0)));
            },
            shiftDate(days) {
                const d = new Date(this.date + 'T00:00:00');
                d.setDate(d.getDate() + days);
                this.date = U.localDate(d);
            },

            /* ── timeline ── */
            centerView(ts) {
                if (this.zoom === '24h') { this.viewStart = this.dayStart; return; }
                let s = Math.floor(ts - this.span / 2);
                s = Math.max(this.dayStart, Math.min(s, this.dayStart + 86400 - this.span));
                this.viewStart = s;
            },
            setZoom(k) { this.zoom = k; this.centerView(this.currentTs || this.dayStart + 43200); },
            pan(dir) {
                if (this.zoom === '24h') return;
                let s = this.viewStart + dir * this.span * 0.5;
                this.viewStart = Math.max(this.dayStart, Math.min(s, this.dayStart + 86400 - this.span));
            },
            pct(ts) { return ((ts - this.viewStart) / this.span) * 100; },
            visibleSegments() {
                return this.segments
                    .filter(b => b.ts + b.duration >= this.viewStart && b.ts <= this.viewEnd)
                    .map(b => {
                        const l = Math.max(0, this.pct(b.ts));
                        const r = Math.min(100, this.pct(b.ts + b.duration));
                        return { key: b.ts, style: 'left:' + l + '%;width:' + Math.max(0.15, r - l) + '%' };
                    });
            },
            visibleMarkers() {
                return this.events
                    .map(e => ({ e, ts: U.eventUnix(e), k: U.eventKind(e) }))
                    .filter(x => x.ts >= this.viewStart && x.ts <= this.viewEnd)
                    .map(x => ({ id: x.e.id, ts: x.ts, title: x.k.label + ' ' + U.hms(x.ts), style: 'left:' + this.pct(x.ts) + '%;background:' + x.k.color }));
            },
            ticks() {
                const steps = { 86400: 7200, 21600: 1800, 3600: 600, 900: 120 };
                const step = steps[this.span] || 3600;
                const out = [];
                const first = Math.ceil(this.viewStart / step) * step;
                for (let t = first; t <= this.viewEnd; t += step) {
                    out.push({ ts: t, label: U.hms(t).slice(0, 5), style: 'left:' + this.pct(t) + '%' });
                }
                return out;
            },
            cursorStyle() { return this.currentTs == null ? 'display:none' : 'left:' + this.pct(this.currentTs) + '%'; },
            tsFromEvent(ev) {
                const rect = this.$refs.timeline.getBoundingClientRect();
                const x = Math.max(0, Math.min(rect.width, ev.clientX - rect.left));
                this.hoverX = x;
                return Math.floor(this.viewStart + (x / rect.width) * this.span);
            },
            onTimelineMove(ev) { this.hoverTs = this.tsFromEvent(ev); },
            onTimelineClick(ev) {
                const ts = this.tsFromEvent(ev);
                if (!this.hasRecordingAt(ts)) {
                    // Klik di celah: lompat ke awal blok berikutnya bila ada.
                    const next = this.segments.find(b => b.ts > ts);
                    if (next) { this.seek(next.ts); return; }
                    U.toast('info', 'Tidak ada rekaman pada ' + U.hms(ts));
                    return;
                }
                this.seek(ts);
            },
            onTimelineWheel(ev) {
                const i = ZOOMS.findIndex(z => z.key === this.zoom);
                const n = ev.deltaY < 0 ? Math.min(ZOOMS.length - 1, i + 1) : Math.max(0, i - 1);
                if (n !== i) { this.zoom = ZOOMS[n].key; this.centerView(this.hoverTs || this.currentTs || this.dayStart + 43200); }
            },

            /* ── event ── */
            playEvent(e) {
                const ts = U.eventUnix(e);
                this.poster = U.api.url('/events/snapshot/' + encodeURIComponent(e.id));
                this.seek(Math.max(this.dayStart, ts - 3));
            },
            eventSnapshot(e) { return U.api.url('/events/snapshot/' + encodeURIComponent(e.id)); },
            eventVideo(e) { return U.api.url('/events/video/' + encodeURIComponent(e.id)); },
            kind(e) { return U.eventKind(e); },
            hms(ts) { return U.hms(ts); },
            eventTime(e) { return U.hms(U.eventUnix(e)); },
            bytes(b) { return U.bytes(b); },
            duration(sec) {
                sec = Math.round(sec || 0);
                const h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60);
                return h ? h + ' j ' + m + ' m' : m + ' m ' + (sec % 60) + ' d';
            },
            async deleteEvent(e) {
                if (!confirm('Hapus event ' + this.kind(e).label + ' pukul ' + this.eventTime(e) + '?')) return;
                try {
                    await U.api.del('/events/' + encodeURIComponent(e.id));
                    this.events = this.events.filter(x => x.id !== e.id);
                    U.toast('success', 'Event dihapus');
                } catch (err) { U.toast('error', 'Gagal menghapus event: ' + err.message); }
            },

            /* ── unduh & snapshot ── */
            parseHm(s) {
                const m = String(s || '').match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/);
                return m ? this.dayStart + (+m[1]) * 3600 + (+m[2]) * 60 + (+(m[3] || 0)) : null;
            },
            useCurrentFor(which) {
                if (this.currentTs == null) return;
                this[which] = U.hms(this.currentTs).slice(0, 5);
            },
            async download() {
                const s = this.parseHm(this.dlStart), e = this.parseHm(this.dlEnd);
                if (s == null || e == null) { U.toast('warning', 'Format waktu HH:MM'); return; }
                if (e <= s) { U.toast('warning', 'Jam selesai harus setelah jam mulai'); return; }
                if (e - s > 3 * 3600) { U.toast('warning', 'Maksimal 3 jam per unduhan'); return; }
                this.downloading = true;
                const url = U.api.url('/streams/' + encodeURIComponent(this.cameraId) + '/download', { start: s, end: e });
                try {
                    // Cek cepat dengan HEAD-less GET? Mesin menggabung MP4 dulu → arahkan langsung, peramban yang mengunduh.
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = 'cctv_' + (this.camera ? this.camera.name : this.cameraId).replace(/[^\w-]+/g, '_') + '_' + this.date + '_' + this.dlStart.replace(':', '') + '-' + this.dlEnd.replace(':', '') + '.mp4';
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                    U.toast('info', 'Mesin sedang menyiapkan potongan video; unduhan dimulai otomatis.');
                } finally {
                    setTimeout(() => { this.downloading = false; }, 2500);
                }
            },
            snapshotAtUrl() {
                if (this.currentTs == null) return '#';
                return U.api.url('/streams/' + encodeURIComponent(this.cameraId) + '/snapshot-at', { time: this.currentTs });
            },
            async deleteDay() {
                this.confirmDelete = false;
                try {
                    const r = await U.api.del('/streams/' + encodeURIComponent(this.cameraId) + '/recordings/today', { date: this.date });
                    U.toast('success', 'Rekaman dihapus (' + ((r && r.deletedCount) || 0) + ' segmen)');
                    this.reload();
                    this.loadStorage();
                } catch (err) { U.toast('error', 'Gagal menghapus rekaman: ' + err.message); }
            },
            storagePct() {
                if (!this.storage || !this.storage.maxBytes) return 0;
                return Math.min(100, Math.round((this.storage.usedBytes / this.storage.maxBytes) * 100));
            },
            diskPct() {
                const s = this.storage;
                if (!s || !s.diskTotal) return 0;
                return Math.min(100, Math.round(((s.diskTotal - s.diskAvailable) / s.diskTotal) * 100));
            },
            recordingModeLabel(m) {
                return ({ continuous: 'Terus-menerus', motion: 'Saat ada gerakan', event: 'Saat ada event', off: 'Mati' })[m] || m || '-';
            },
        };
    };
})();

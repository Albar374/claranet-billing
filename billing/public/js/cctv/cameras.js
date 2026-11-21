/*
 * Halaman Kamera & Grup CCTV (billing).
 * Port dari UI React mesin: pages/Cameras.tsx, CameraFormDialog.tsx, RecorderWizardDialog.tsx,
 * SmartDetectionEditor.tsx, GroupManagerDialog.tsx, CameraCard.tsx (pratinjau), features/cameras & groups.
 *
 * Data diambil browser langsung ke mesin (same-origin /cctv-engine/api) memakai token SSO window.CCTV.token.
 * Markup & kelas Tailwind ada di resources/views/cctv/cameras.blade.php (Tailwind hanya memindai resources/),
 * jadi elemen yang dibuat dari file ini memakai style inline.
 * Kredensial kamera TIDAK pernah ditulis ke console/log.
 */
(function () {
    'use strict';

    const CCTV = () => window.CCTV || {};
    const API = () => (CCTV().api || '/cctv-engine/api').replace(/\/$/, '');

    /* ───────────────────────── util ───────────────────────── */
    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function toast(type, msg) {
        if (typeof window.showToast === 'function') window.showToast(type, esc(msg));
        else if (type === 'error') window.alert(msg);
    }

    function errMsg(e, fallback) {
        return (e && e.message) ? e.message : (fallback || 'Terjadi kesalahan');
    }

    function clone(v) { return v == null ? v : JSON.parse(JSON.stringify(v)); }

    function clamp01(n) { return Math.max(0, Math.min(1, n)); }

    function formatRate(kbps) {
        const bytes = (Number(kbps) || 0) * 1000 / 8;
        if (bytes < 1024) return bytes.toFixed(0) + ' B/s';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB/s';
        return (bytes / 1024 / 1024).toFixed(2) + ' MB/s';
    }

    function formatBytesRate(bps) {
        const b = Number(bps) || 0;
        if (b < 1024) return b.toFixed(0) + ' B/s';
        if (b < 1024 * 1024) return (b / 1024).toFixed(1) + ' KB/s';
        return (b / 1024 / 1024).toFixed(2) + ' MB/s';
    }

    /* ───────────────────────── API mesin ───────────────────────── */
    let refreshing = null;
    async function refreshToken() {
        if (refreshing) return refreshing;
        refreshing = (async () => {
            const before = CCTV().token;
            try {
                if (window.CctvApi && typeof window.CctvApi.refreshToken === 'function') {
                    const r = await window.CctvApi.refreshToken();
                    const t = (r && r.token) || (typeof r === 'string' ? r : null);
                    if (t && window.CCTV) window.CCTV.token = t;
                    return !!(t || (CCTV().token && CCTV().token !== before));
                }
                const url = CCTV().tokenUrl || '/cctv/token';
                const r = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!r.ok) return false;
                const j = await r.json();
                if (j && j.token) {
                    window.CCTV = window.CCTV || {};
                    window.CCTV.token = j.token;
                    return true;
                }
            } catch (e) { /* abaikan */ }
            return false;
        })();
        try { return await refreshing; } finally { refreshing = null; }
    }

    async function api(method, path, body) {
        const doFetch = () => {
            const headers = { Accept: 'application/json' };
            const tok = CCTV().token;
            if (tok) headers.Authorization = 'Bearer ' + tok;
            const opts = { method, headers };
            if (body !== undefined) {
                headers['Content-Type'] = 'application/json';
                opts.body = JSON.stringify(body);
            }
            return fetch(API() + path, opts);
        };
        let res;
        try {
            res = await doFetch();
            if (res.status === 401 && await refreshToken()) res = await doFetch();
        } catch (e) {
            throw new Error('Server CCTV tidak terhubung.');
        }
        if (res.status === 204) return null;
        const text = await res.text();
        let data = null;
        try { data = text ? JSON.parse(text) : null; } catch (e) { data = text; }
        if (!res.ok) {
            let msg = data && typeof data === 'object' ? (data.error || data.message) : null;
            if (!msg) msg = [502, 503, 504].includes(res.status) ? 'Server CCTV tidak terhubung.' : ('Server CCTV membalas HTTP ' + res.status);
            const err = new Error(msg);
            err.status = res.status;
            throw err;
        }
        return data;
    }

    const enc = encodeURIComponent;
    function streamUrl(id, file, extra) {
        const tok = CCTV().token || '';
        return API() + '/streams/' + enc(id) + '/' + file + '?token=' + enc(tok) + (extra ? '&' + extra : '');
    }

    /* ───────────────────────── konstanta form ───────────────────────── */
    const DEFAULT_PORTS = {
        RTSP: { primary: 554 },
        'RTSP+ONVIF': { primary: 554, onvif: 80 },
        MJPEG: { primary: 80 },
        HLS: { primary: 443 },
        SNAPSHOT: { primary: 80 },
    };

    function defaultPath(st) {
        switch (st) {
            case 'MJPEG': return '/mjpg/video.mjpg';
            case 'HLS': return '/live/index.m3u8';
            case 'SNAPSHOT': return '/ISAPI/Streaming/channels/101/picture';
            default: return '/Streaming/Channels/101';
        }
    }

    const SOURCE_SUPPORTS_PTZ = { RTSP: false, 'RTSP+ONVIF': true, MJPEG: false, HLS: false, SNAPSHOT: false };

    const SOURCE_HELP = {
        RTSP: 'Stream H.264/H.265 standar. Tidak mendukung kontrol PTZ.',
        'RTSP+ONVIF': 'RTSP untuk video + ONVIF untuk kontrol kamera. PTZ dapat diaktifkan jika kamera mendukungnya.',
        MJPEG: 'Cocok untuk kamera lama / IP cam ringan. Tidak mendukung PTZ.',
        HLS: 'Sumber HLS yang sudah ter-transcode. Hanya playback, tanpa PTZ.',
        SNAPSHOT: 'Polling snapshot JPEG live (ISAPI). Untuk perekam yang RTSP live-nya tidak bisa didekode. Frame rate lebih rendah, tanpa audio.',
    };

    const PRESETS = [
        { name: 'Performa Ultra (Copy)', desc: 'Sangat hemat CPU. Menggunakan stream H.264 asli tanpa audio. Latency sangat rendah.', streamType: 'HLS Low Latency', rtspTransport: 'tcp', hlsMode: 'copy', audioMode: 'Disable' },
        { name: 'Kompatibilitas (Transcode)', desc: 'Kompatibilitas browser tinggi. Transcode video ke H.264, audio dimatikan.', streamType: 'HLS Stable', rtspTransport: 'tcp', hlsMode: 'transcode', audioMode: 'Disable' },
        { name: 'Stream Penuh + Audio', desc: 'Transcode video ke H.264 dengan audio menyala. Cocok untuk monitoring penuh.', streamType: 'HLS Stable', rtspTransport: 'tcp', hlsMode: 'transcode', audioMode: 'Enable' },
        { name: 'Bandwidth Rendah (MJPEG)', desc: 'Streaming berbasis gambar berurutan. Sangat ringan untuk koneksi lambat.', streamType: 'MJPEG', rtspTransport: 'tcp', hlsMode: 'copy', audioMode: 'Disable' },
    ];

    const DEVICE_HELP = {
        DVR: 'Analog murni — kamera terhubung lewat kabel koaksial.',
        XVR: 'Hibrida — bisa menerima kamera analog maupun IP sekaligus.',
        NVR: 'IP murni — kamera terhubung lewat jaringan.',
    };
    const DEFAULT_CHANNELS = { DVR: 8, XVR: 8, NVR: 16 };
    const RECORDER_HTTP_PORT = 80;

    /* Field runtime yang boleh ditimpa dari /api/stats tanpa menyentuh konfigurasi/kredensial. */
    const RUNTIME_FIELDS = ['status', 'viewerCount', 'activeViewers', 'bandwidthKbps', 'pullBandwidthKbps', 'outBytesPerSec',
        'pullBytesPerSec', 'latencyMs', 'errorHistory', 'lastSeen', 'videoCodec', 'subVideoCodec', 'enabled'];

    function emptyLine() {
        return { enabled: false, x1: 0.1, y1: 0.5, x2: 0.9, y2: 0.5, inDirection: 'positive' };
    }

    function emptyForm(site) {
        return {
            name: '', brand: 'Universal', ip: '', sourceType: 'RTSP+ONVIF',
            rtspPort: 554, onvifPort: 80, httpPort: 80, sourcePath: defaultPath('RTSP+ONVIF'), subPath: '',
            videoCodec: '', username: '', password: '', site: site || '',
            streamType: 'HLS Stable', rtspTransport: 'tcp', hlsMode: 'copy', streamQuality: 'Auto',
            displayAspect: 'auto', cropEdges: { left: 0, right: 0, top: 0, bottom: 0 },
            audioMode: 'Auto', enablePTZ: false, enabled: true,
            enableRecording: false, enableNotifications: false, enableSmartDetection: null,
            motionSensitivity: 50, motionArea: null, excludeAreas: [], detectionModes: ['pixel', 'human', 'pet'],
            detectResolution: '480p', enableSoundDetection: false, recordingMode: 'continuous',
            recordMode: '', recordResolution: 'Auto', aiSensitivity: 50, detectFps: 6, snapshotFps: 5,
            countingLine: emptyLine(),
        };
    }

    function formFromCamera(c) {
        const st = c.sourceType || 'RTSP+ONVIF';
        return {
            name: c.name || '', brand: c.brand || 'Universal', ip: c.ip || '', sourceType: st,
            rtspPort: c.rtspPort ?? (DEFAULT_PORTS[st] ? DEFAULT_PORTS[st].primary : 554),
            onvifPort: c.onvifPort ?? 80,
            httpPort: c.httpPort ?? (DEFAULT_PORTS[st] ? DEFAULT_PORTS[st].primary : 80),
            sourcePath: c.sourcePath ?? defaultPath(st), subPath: c.subPath || '',
            videoCodec: c.videoCodec || '', username: c.username || '', password: c.password || '',
            site: c.site || '', streamType: c.streamType || 'HLS Stable', streamQuality: c.streamQuality || 'Auto',
            displayAspect: c.displayAspect || 'auto',
            cropEdges: Object.assign({ left: 0, right: 0, top: 0, bottom: 0 }, c.cropEdges || {}),
            rtspTransport: c.rtspTransport || 'tcp', hlsMode: c.hlsMode || 'copy', audioMode: c.audioMode || 'Auto',
            enablePTZ: !!c.enablePTZ, enabled: c.enabled !== false,
            enableRecording: !!c.enableRecording, enableNotifications: !!c.enableNotifications,
            enableSmartDetection: typeof c.enableSmartDetection === 'boolean' ? c.enableSmartDetection : null,
            motionSensitivity: c.motionSensitivity ?? 50, motionArea: c.motionArea || null,
            excludeAreas: Array.isArray(c.excludeAreas) ? clone(c.excludeAreas) : [],
            detectionModes: Array.isArray(c.detectionModes) ? c.detectionModes.slice() : ['pixel', 'human', 'pet'],
            detectResolution: c.detectResolution || '480p', enableSoundDetection: !!c.enableSoundDetection,
            recordingMode: c.recordingMode || 'continuous', recordMode: c.recordMode || '',
            recordResolution: c.recordResolution || 'Auto', aiSensitivity: c.aiSensitivity ?? 50,
            detectFps: c.detectFps ?? 6, snapshotFps: c.snapshotFps ?? 5,
            countingLine: Object.assign(emptyLine(), c.countingLine || {}),
        };
    }

    function buildSourceUrl(f, mask) {
        const path = (f.sourcePath || '/').startsWith('/') ? (f.sourcePath || '/') : '/' + f.sourcePath;
        const auth = f.username ? (f.username + ':' + (mask ? '••••••' : enc(f.password || '')) + '@') : '';
        const host = f.ip || '0.0.0.0';
        switch (f.sourceType) {
            case 'MJPEG':
            case 'SNAPSHOT':
                return 'http://' + auth + host + ':' + (f.httpPort || 80) + path;
            case 'HLS': {
                const port = f.httpPort || 443;
                return (port === 443 ? 'https' : 'http') + '://' + auth + host + ':' + port + path;
            }
            default:
                return 'rtsp://' + auth + host + ':' + (f.rtspPort || 554) + path;
        }
    }

    /* Isian kamera untuk satu kanal hasil pindai perekam (RecorderWizardDialog.kameraDariKanal). */
    function kameraDariKanal(ch, r) {
        const dasar = {
            name: r.recorderName + ' - CH' + String(ch.channel).padStart(2, '0'),
            site: r.site, ip: r.ip, brand: r.brand, onvifPort: r.onvifPort,
            username: r.username, password: r.password,
            streamType: 'HLS Stable', rtspTransport: 'tcp', audioMode: 'Auto', enabled: true, enablePTZ: false,
            deviceType: r.deviceType, recorderId: r.recorderId, recorderName: r.recorderName, channel: ch.channel,
        };
        if (ch.sourceType === 'SNAPSHOT') {
            return Object.assign(dasar, {
                sourceType: 'SNAPSHOT', httpPort: RECORDER_HTTP_PORT,
                sourcePath: '/ISAPI/Streaming/channels/' + ch.channel + '01/picture',
                hlsMode: 'transcode', videoCodec: 'mjpeg', snapshotFps: 2,
            });
        }
        return Object.assign(dasar, {
            sourceType: 'RTSP', sourcePath: ch.path, rtspPort: ch.rtspPort || r.rtspPort,
            hlsMode: 'copy', videoCodec: ch.videoCodec || undefined,
        });
    }

    /* ───────────────────────── editor area deteksi & garis hitung ─────────────────────────
       Port SmartDetectionEditor.tsx + garis hitung (core/countingLine.js mesin). Koordinat 0..1. */
    class SmartEditor {
        constructor(hooks) {
            this.h = hooks; // getAreas, setAreas, getLine, setLine, getFilters, onStatus
            this.mode = 'none';
            this.poly = [];
            this.hover = null;
            this.rect = null;
            this.lineDraft = null;
            this.boxes = [];
            this.aiBoxes = [];
            this.frame = { width: 640, height: 480 };
            this.frames = 0;
            this.lastFps = Date.now();
            this.status = { connected: false, activity: 0, motion: false, fps: 0, count: 0, imgLoaded: false };
            this.timers = {};
        }

        attach(canvas, img, cameraId) {
            this.detach();
            this.canvas = canvas;
            this.img = img;
            this.cameraId = cameraId;
            this.status.imgLoaded = false;
            img.onload = () => { this.status.imgLoaded = true; this.emit(); };
            img.onerror = () => { this.status.imgLoaded = false; this.emit(); };
            img.src = streamUrl(cameraId, 'video.mjpg', 't=' + Date.now());

            this.listeners = {
                mousedown: (e) => this.down(e),
                mousemove: (e) => this.move(e),
                mouseup: (e) => this.up(e),
                mouseleave: (e) => this.up(e),
                click: (e) => this.click(e),
            };
            Object.entries(this.listeners).forEach(([k, fn]) => canvas.addEventListener(k, fn));

            try {
                this.es = new EventSource(streamUrl(cameraId, 'events'));
                this.es.onopen = () => { this.status.connected = true; this.emit(); };
                this.es.onerror = () => { this.status.connected = false; this.emit(); };
                this.es.onmessage = (evt) => this.onSse(evt);
            } catch (e) { /* SSE tidak tersedia */ }

            const loop = () => { this.draw(); this.raf = requestAnimationFrame(loop); };
            this.raf = requestAnimationFrame(loop);
            this.statusTimer = setInterval(() => this.emit(), 500);
        }

        detach() {
            if (this.raf) cancelAnimationFrame(this.raf);
            if (this.statusTimer) clearInterval(this.statusTimer);
            Object.values(this.timers).forEach((t) => clearTimeout(t));
            if (this.es) { this.es.close(); this.es = null; }
            if (this.canvas && this.listeners) {
                Object.entries(this.listeners).forEach(([k, fn]) => this.canvas.removeEventListener(k, fn));
            }
            if (this.img) { this.img.onload = null; this.img.onerror = null; this.img.removeAttribute('src'); }
            this.canvas = null; this.img = null; this.raf = null; this.statusTimer = null;
            this.poly = []; this.hover = null; this.rect = null; this.lineDraft = null;
            this.boxes = []; this.aiBoxes = [];
            this.status.connected = false;
        }

        emit() {
            if (this.h.onStatus) this.h.onStatus(Object.assign({}, this.status, { mode: this.mode, points: this.poly.length }));
        }

        setMode(m) {
            this.mode = this.mode === m ? 'none' : m;
            this.poly = []; this.hover = null; this.rect = null; this.lineDraft = null;
            this.emit();
        }

        undo() { this.poly.pop(); this.emit(); }

        finishPolygon() {
            if (this.poly.length < 3) return;
            const areas = this.h.getAreas();
            this.h.setAreas(areas.concat([{ type: 'polygon', points: this.poly.slice(), enabled: true, name: 'Mask Polygon ' + (areas.length + 1) }]));
            this.poly = []; this.hover = null;
            this.emit();
        }

        onSse(evt) {
            let d;
            try { d = JSON.parse(evt.data); } catch (e) { return; }
            if (!d || d.connected) return;
            this.frames++;
            const now = Date.now();
            if (now - this.lastFps >= 1000) {
                this.status.fps = Math.round(this.frames * 1000 / (now - this.lastFps));
                this.frames = 0; this.lastFps = now;
            }
            if (d.type === 'ai-motion') {
                if (Array.isArray(d.predictions)) {
                    if (d.predictions.length) this.aiBoxes = d.predictions;
                    clearTimeout(this.timers.ai);
                    this.timers.ai = setTimeout(() => { this.aiBoxes = []; }, d.predictions.length ? 400 : 150);
                }
                return;
            }
            if (Array.isArray(d.boxes) && d.boxes.length) {
                this.boxes = d.boxes;
                clearTimeout(this.timers.box);
                this.timers.box = setTimeout(() => { this.boxes = []; }, 800);
            }
            if (d.frame) this.frame = d.frame;
            if (d.activity != null) this.status.activity = d.activity;
            if (d.motion != null) this.status.motion = !!d.motion;
        }

        coords(e) {
            const r = this.canvas.getBoundingClientRect();
            return { x: clamp01((e.clientX - r.left) / r.width), y: clamp01((e.clientY - r.top) / r.height) };
        }

        static inPoly(p, pts) {
            let inside = false;
            for (let i = 0, j = pts.length - 1; i < pts.length; j = i++) {
                const xi = pts[i].x, yi = pts[i].y, xj = pts[j].x, yj = pts[j].y;
                if (((yi > p.y) !== (yj > p.y)) && (p.x < (xj - xi) * (p.y - yi) / (yj - yi) + xi)) inside = !inside;
            }
            return inside;
        }

        static hit(zone, p) {
            if (zone.type === 'polygon' && zone.points) return SmartEditor.inPoly(p, zone.points);
            if (zone.x != null && zone.w != null) return p.x >= zone.x && p.x <= zone.x + zone.w && p.y >= zone.y && p.y <= zone.y + zone.h;
            return false;
        }

        down(e) {
            const p = this.coords(e);
            if (this.mode === 'rect') this.rect = { start: p, cur: p };
            if (this.mode === 'line') this.lineDraft = { start: p, cur: p };
        }

        move(e) {
            const p = this.coords(e);
            if (this.mode === 'rect' && this.rect) this.rect.cur = p;
            else if (this.mode === 'line' && this.lineDraft) this.lineDraft.cur = p;
            else if (this.mode === 'polygon') this.hover = p;
            let cursor = 'default';
            if (this.mode !== 'none') cursor = 'crosshair';
            else if ((this.h.getAreas() || []).some((z) => SmartEditor.hit(z, p))) cursor = 'pointer';
            this.canvas.style.cursor = cursor;
        }

        up(e) {
            if (this.mode === 'rect' && this.rect) {
                const p = e.type === 'mouseleave' ? this.rect.cur : this.coords(e);
                const s = this.rect.start;
                this.rect = null;
                const x = Math.min(s.x, p.x), y = Math.min(s.y, p.y);
                const w = Math.abs(s.x - p.x), h = Math.abs(s.y - p.y);
                if (w > 0.02 && h > 0.02) {
                    const areas = this.h.getAreas();
                    this.h.setAreas(areas.concat([{ type: 'rect', x, y, w, h, enabled: true, name: 'Mask Kotak ' + (areas.length + 1) }]));
                    this._skipClick = true;
                }
            }
            if (this.mode === 'line' && this.lineDraft) {
                const p = e.type === 'mouseleave' ? this.lineDraft.cur : this.coords(e);
                const s = this.lineDraft.start;
                this.lineDraft = null;
                if (Math.hypot(p.x - s.x, p.y - s.y) > 0.04) {
                    const cur = this.h.getLine();
                    this.h.setLine(Object.assign({}, cur, { enabled: true, x1: s.x, y1: s.y, x2: p.x, y2: p.y }));
                    this.mode = 'none';
                    this._skipClick = true;
                    this.emit();
                }
            }
        }

        click(e) {
            if (this._skipClick) { this._skipClick = false; return; }
            const p = this.coords(e);
            if (this.mode === 'polygon') {
                if (this.poly.length >= 3) {
                    const f = this.poly[0];
                    if (Math.hypot(p.x - f.x, p.y - f.y) < 0.03) { this.finishPolygon(); return; }
                }
                this.poly.push(p);
                this.emit();
                return;
            }
            if (this.mode === 'none') {
                const areas = this.h.getAreas();
                for (let i = areas.length - 1; i >= 0; i--) {
                    if (SmartEditor.hit(areas[i], p)) {
                        this.h.setAreas(areas.filter((_, k) => k !== i));
                        return;
                    }
                }
            }
        }

        draw() {
            const canvas = this.canvas, img = this.img;
            if (!canvas || !img) return;
            const rect = img.getBoundingClientRect();
            const w = Math.round(rect.width), h = Math.round(rect.height);
            if (!w || !h) return;
            if (canvas.width !== w || canvas.height !== h) { canvas.width = w; canvas.height = h; }
            const ctx = canvas.getContext('2d');
            if (!ctx) return;
            ctx.clearRect(0, 0, w, h);
            const filters = this.h.getFilters();

            // 1. Area eksklusi (merah)
            (this.h.getAreas() || []).forEach((z, idx) => {
                if (z.enabled === false) return;
                ctx.lineWidth = 1.5;
                ctx.strokeStyle = 'rgba(239,68,68,0.95)';
                let lx, ly;
                if (z.type === 'polygon' && z.points && z.points.length > 2) {
                    ctx.fillStyle = 'rgba(239,68,68,0.22)';
                    ctx.beginPath();
                    ctx.moveTo(z.points[0].x * w, z.points[0].y * h);
                    for (let i = 1; i < z.points.length; i++) ctx.lineTo(z.points[i].x * w, z.points[i].y * h);
                    ctx.closePath(); ctx.fill(); ctx.stroke();
                    lx = z.points[0].x * w; ly = z.points[0].y * h;
                } else if (z.x != null && z.w != null) {
                    ctx.fillStyle = 'rgba(239,68,68,0.18)';
                    ctx.fillRect(z.x * w, z.y * h, z.w * w, z.h * h);
                    ctx.strokeRect(z.x * w, z.y * h, z.w * w, z.h * h);
                    lx = z.x * w; ly = z.y * h;
                } else return;
                ctx.fillStyle = '#ff8888';
                ctx.font = 'bold 9px monospace';
                ctx.fillText('MASK ' + (idx + 1), lx + 5, ly + 12);
            });

            // 2. Garis hitung (biru) + panah arah "masuk"
            const line = this.h.getLine();
            if (line && line.enabled) this.drawLine(ctx, w, h, line, false);
            if (this.lineDraft) {
                this.drawLine(ctx, w, h, { x1: this.lineDraft.start.x, y1: this.lineDraft.start.y, x2: this.lineDraft.cur.x, y2: this.lineDraft.cur.y, inDirection: line ? line.inDirection : 'positive' }, true);
            }

            // 3. Polygon yang sedang digambar
            if (this.mode === 'polygon' && this.poly.length) {
                const pts = this.hover ? this.poly.concat([this.hover]) : this.poly;
                ctx.fillStyle = 'rgba(251,191,36,0.12)';
                ctx.strokeStyle = 'rgba(251,191,36,0.95)';
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.moveTo(pts[0].x * w, pts[0].y * h);
                for (let i = 1; i < pts.length; i++) ctx.lineTo(pts[i].x * w, pts[i].y * h);
                if (pts.length >= 3) ctx.closePath();
                ctx.stroke();
                if (pts.length >= 3) ctx.fill();
                ctx.fillStyle = '#fcd34d';
                pts.forEach((p) => { ctx.beginPath(); ctx.arc(p.x * w, p.y * h, 4, 0, Math.PI * 2); ctx.fill(); });
                if (this.poly.length >= 3 && this.hover) {
                    const f = this.poly[0];
                    if (Math.hypot(this.hover.x - f.x, this.hover.y - f.y) < 0.03) {
                        ctx.strokeStyle = '#ffffff'; ctx.lineWidth = 2;
                        ctx.beginPath(); ctx.arc(f.x * w, f.y * h, 7, 0, Math.PI * 2); ctx.stroke();
                    }
                }
            }

            // 4. Kotak yang sedang digambar
            if (this.mode === 'rect' && this.rect) {
                const s = this.rect.start, c = this.rect.cur;
                ctx.strokeStyle = 'rgba(251,191,36,0.9)';
                ctx.fillStyle = 'rgba(251,191,36,0.15)';
                ctx.lineWidth = 1.5;
                ctx.setLineDash([4, 4]);
                const rx = Math.min(s.x, c.x) * w, ry = Math.min(s.y, c.y) * h, rw = Math.abs(s.x - c.x) * w, rh = Math.abs(s.y - c.y) * h;
                ctx.fillRect(rx, ry, rw, rh); ctx.strokeRect(rx, ry, rw, rh);
                ctx.setLineDash([]);
            }

            // 5. Kotak gerak piksel (hijau)
            if (filters.pixel && this.boxes.length) {
                const sx = w / (this.frame.width || 640), sy = h / (this.frame.height || 480);
                ctx.lineWidth = 3;
                ctx.font = 'bold 12px sans-serif';
                this.boxes.forEach((b) => {
                    const bx = b.x * sx, by = b.y * sy;
                    ctx.strokeStyle = 'rgba(16,185,129,0.95)';
                    ctx.fillStyle = 'rgba(16,185,129,0.15)';
                    ctx.strokeRect(bx, by, b.w * sx, b.h * sy);
                    ctx.fillRect(bx, by, b.w * sx, b.h * sy);
                    const lw = ctx.measureText('motion').width + 12;
                    ctx.fillStyle = '#10b981';
                    ctx.fillRect(bx - 1.5, Math.max(0, by - 22), lw, 20);
                    ctx.fillStyle = '#ffffff';
                    ctx.fillText('motion', bx + 4, Math.max(14, by - 6));
                });
            }

            // 6. Kotak AI (orang=merah, hewan=hijau, objek=biru)
            const threshold = (filters.aiSensitivity || 50) / 100;
            let count = 0;
            if (this.aiBoxes.length) {
                ctx.lineWidth = 3;
                ctx.font = 'bold 14px sans-serif';
                const pets = ['cat', 'dog', 'bird', 'horse', 'sheep', 'cow'];
                this.aiBoxes.forEach((b) => {
                    if (!b || !Array.isArray(b.bbox) || b.score < threshold) return;
                    const isPerson = b.class === 'person';
                    const isPet = !isPerson && pets.includes(b.class);
                    const isObj = !isPerson && !isPet;
                    if ((isPerson && !filters.human) || (isPet && !filters.pet) || (isObj && !filters.object)) return;
                    count++;
                    const sx = w / (b.frameWidth || this.frame.width || 640), sy = h / (b.frameHeight || this.frame.height || 480);
                    const bx = b.bbox[0] * sx, by = b.bbox[1] * sy, bw = b.bbox[2] * sx, bh = b.bbox[3] * sy;
                    const color = isPerson ? '#ef4444' : isPet ? '#10b981' : '#3b82f6';
                    ctx.strokeStyle = color;
                    ctx.fillStyle = isPerson ? 'rgba(239,68,68,0.15)' : isPet ? 'rgba(16,185,129,0.15)' : 'rgba(59,130,246,0.15)';
                    ctx.strokeRect(bx, by, bw, bh);
                    ctx.fillRect(bx, by, bw, bh);
                    const label = b.class + ' (' + Math.round(b.score * 100) + '%)';
                    const lw = ctx.measureText(label).width + 16;
                    const ly = Math.max(0, by - 24);
                    ctx.fillStyle = color;
                    ctx.fillRect(bx - 1.5, ly, lw, 22);
                    ctx.fillStyle = '#ffffff';
                    ctx.fillText(label, bx + 5, ly + 16);
                });
            }
            this.status.count = count;
        }

        drawLine(ctx, w, h, l, draft) {
            const ax = l.x1 * w, ay = l.y1 * h, bx = l.x2 * w, by = l.y2 * h;
            ctx.save();
            ctx.lineWidth = 3;
            ctx.strokeStyle = draft ? 'rgba(96,165,250,0.8)' : 'rgba(59,130,246,0.95)';
            if (draft) ctx.setLineDash([6, 4]);
            ctx.beginPath(); ctx.moveTo(ax, ay); ctx.lineTo(bx, by); ctx.stroke();
            ctx.setLineDash([]);
            ctx.fillStyle = '#60a5fa';
            [[ax, ay], [bx, by]].forEach(([x, y]) => { ctx.beginPath(); ctx.arc(x, y, 5, 0, Math.PI * 2); ctx.fill(); });
            // Sisi positif = arah normal (-dy, dx) pada koordinat layar (sama dgn sideOf() mesin).
            const dx = bx - ax, dy = by - ay, len = Math.hypot(dx, dy) || 1;
            let nx = -dy / len, ny = dx / len;
            if (l.inDirection === 'negative') { nx = -nx; ny = -ny; }
            const mx = (ax + bx) / 2, my = (ay + by) / 2, L = 34;
            const tx = mx + nx * L, ty = my + ny * L;
            ctx.strokeStyle = '#22c55e'; ctx.fillStyle = '#22c55e'; ctx.lineWidth = 3;
            ctx.beginPath(); ctx.moveTo(mx - nx * L * 0.3, my - ny * L * 0.3); ctx.lineTo(tx, ty); ctx.stroke();
            const ang = Math.atan2(ty - my, tx - mx);
            ctx.beginPath();
            ctx.moveTo(tx, ty);
            ctx.lineTo(tx - 10 * Math.cos(ang - 0.5), ty - 10 * Math.sin(ang - 0.5));
            ctx.lineTo(tx - 10 * Math.cos(ang + 0.5), ty - 10 * Math.sin(ang + 0.5));
            ctx.closePath(); ctx.fill();
            ctx.font = 'bold 11px sans-serif';
            ctx.fillStyle = '#bbf7d0';
            ctx.fillText('MASUK', tx + 4, ty + 4);
            ctx.fillStyle = '#bfdbfe';
            ctx.fillText('GARIS HITUNG', Math.min(ax, bx) + 4, Math.min(ay, by) - 8 < 10 ? Math.max(ay, by) + 16 : Math.min(ay, by) - 8);
            ctx.restore();
        }
    }

    /* ───────────────────────── komponen Alpine ───────────────────────── */
    window.cctvCamerasPage = function () {
        let previewHandle = null;
        let statsTimer = null;
        let editor = null;
        let ptzStopTimer = null;

        return {
            presets: PRESETS,
            sourceHelp: SOURCE_HELP,
            deviceHelp: DEVICE_HELP,
            canEdit: !!(CCTV().can && CCTV().can.edit_cameras),
            canPtz: !!(CCTV().can && (CCTV().can.ptz ?? CCTV().can.edit_cameras)),
            canSeeIp: (CCTV().role || 'guest') !== 'guest',

            cameras: [],
            groups: [],
            loading: true,
            loadError: '',
            q: '',
            siteFilter: 'all',
            statusFilter: 'all', // all | online | offline | disabled (?status= dari widget dashboard)
            sort: 'site-asc',
            autoRefresh: true,
            previewId: null,
            highlightId: null,
            ptzBusy: false,
            ptzFeedback: '',

            confirm: { open: false, title: '', message: '', confirmText: 'Ya', danger: false, busy: false, run: null },

            // form kamera
            formOpen: false,
            editing: null,
            tab: 'general',
            form: emptyForm(''),
            errors: {},
            showPassword: false,
            saving: false,
            isNewSite: false,
            probing: false,
            probeResult: null,
            detectingPath: false,
            pathDetect: null,
            fixingEncoding: false,
            testingPtz: false,
            ptzResult: null,
            ed: { mode: 'none', points: 0, connected: false, activity: 0, motion: false, fps: 0, count: 0, imgLoaded: false },

            // wizard NVR/DVR
            wiz: null,

            // grup
            grp: { open: false, nama: '', dipilih: [], saving: false, done: 0, total: 0, gridProfile: 'sub', singleProfile: 'main', profileTouched: false },

            /* ── siklus hidup ── */
            init() {
                const params = new URLSearchParams(window.location.search);
                this.q = params.get('q') || '';
                this.siteFilter = params.get('site') || 'all';
                this.statusFilter = ['online', 'offline', 'disabled'].includes(params.get('status')) ? params.get('status') : 'all';
                this.highlightId = params.get('highlight');
                this.wiz = this.blankWizard();
                this.load();
                this.$watch('autoRefresh', () => this.scheduleStats());
                this.$watch('tab', () => this.$nextTick(() => this.syncEditor()));
                this.$watch('formOpen', (v) => { if (!v) this.stopEditor(); });
                window.addEventListener('beforeunload', () => { this.closePreview(); this.stopEditor(); });
                document.addEventListener('visibilitychange', () => this.scheduleStats());
            },

            async load(silent) {
                if (!silent) this.loading = true;
                this.loadError = '';
                try {
                    const [cams, groups] = await Promise.all([
                        api('GET', '/cameras'),
                        api('GET', '/groups').catch(() => []),
                    ]);
                    this.cameras = this.sortList(Array.isArray(cams) ? cams : []);
                    this.groups = Array.isArray(groups) ? groups : [];
                    if (this.highlightId) {
                        this.$nextTick(() => {
                            const el = document.getElementById('cam-' + this.highlightId);
                            if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            setTimeout(() => { this.highlightId = null; }, 3000);
                        });
                    }
                } catch (e) {
                    this.loadError = errMsg(e, 'Gagal memuat kamera');
                } finally {
                    this.loading = false;
                    this.scheduleStats();
                }
            },

            scheduleStats() {
                if (statsTimer) { clearInterval(statsTimer); statsTimer = null; }
                if (!this.autoRefresh || document.hidden || this.loadError) return;
                statsTimer = setInterval(() => this.pullStats(), 3000);
            },

            async pullStats() {
                try {
                    const s = await api('GET', '/stats');
                    const list = s && Array.isArray(s.cameras) ? s.cameras : [];
                    const byId = new Map(list.map((c) => [c.id, c]));
                    this.cameras.forEach((c) => {
                        const n = byId.get(c.id);
                        if (!n) return;
                        RUNTIME_FIELDS.forEach((f) => {
                            if (n[f] !== undefined && JSON.stringify(n[f]) !== JSON.stringify(c[f])) c[f] = n[f];
                        });
                    });
                } catch (e) { /* diam; status mesin ditampilkan banner */ }
            },

            sortList(list) {
                return list.slice().sort((a, b) => String(a.site || '').localeCompare(String(b.site || '')) || String(a.name || '').localeCompare(String(b.name || '')));
            },

            syncQuery() {
                const p = new URLSearchParams(window.location.search);
                if (this.q) p.set('q', this.q); else p.delete('q');
                if (this.siteFilter && this.siteFilter !== 'all') p.set('site', this.siteFilter); else p.delete('site');
                if (this.statusFilter && this.statusFilter !== 'all') p.set('status', this.statusFilter); else p.delete('status');
                const qs = p.toString();
                window.history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : ''));
            },

            get sites() {
                const set = new Set(this.cameras.map((c) => c.site).filter(Boolean));
                this.groups.forEach((g) => g && g.name && set.add(g.name));
                return Array.from(set).sort((a, b) => a.localeCompare(b));
            },

            get filtered() {
                const q = this.q.trim().toLowerCase();
                const list = this.cameras
                    .filter((c) => !q || (c.name + ' ' + c.site + ' ' + c.ip + ' ' + c.brand + ' ' + (c.recorderName || '')).toLowerCase().includes(q))
                    .filter((c) => this.siteFilter === 'all' || c.site === this.siteFilter)
                    .filter((c) => this.matchStatus(c));
                const s = this.sort;
                return list.sort((a, b) => {
                    if (s === 'site-desc') return String(b.site).localeCompare(String(a.site)) || String(b.name).localeCompare(String(a.name));
                    if (s === 'name-asc') return String(a.name).localeCompare(String(b.name));
                    if (s === 'name-desc') return String(b.name).localeCompare(String(a.name));
                    if (s === 'status') return this.statusRank(a) - this.statusRank(b) || String(a.name).localeCompare(String(b.name));
                    return String(a.site).localeCompare(String(b.site)) || String(a.name).localeCompare(String(b.name));
                });
            },

            get summary() {
                const s = { total: this.cameras.length, online: 0, offline: 0, disabled: 0, viewers: 0, bandwidth: 0 };
                this.cameras.forEach((c) => {
                    if (!c.enabled) s.disabled++;
                    else if (c.status === 'online') s.online++;
                    else s.offline++;
                    s.viewers += Number(c.viewerCount) || 0;
                    s.bandwidth += Number(c.pullBandwidthKbps) || 0;
                });
                return s;
            },

            // Sama dgn hitungan dashboard: online = aktif & online, offline = aktif & offline, nonaktif = disabled.
            matchStatus(c) {
                const f = this.statusFilter;
                if (f === 'online') return c.enabled && c.status === 'online';
                if (f === 'offline') return c.enabled && c.status === 'offline';
                if (f === 'disabled') return !c.enabled;
                return true;
            },

            statusRank(c) { return !c.enabled ? 3 : c.status === 'offline' ? 0 : c.status === 'starting' ? 1 : 2; },
            statusLabel(c) { return !c.enabled ? 'nonaktif' : c.status === 'online' ? 'online' : c.status === 'starting' ? 'memulai' : 'offline'; },
            statusDot(c) { return !c.enabled || c.status === 'offline' ? 'bg-red-500' : c.status === 'starting' ? 'bg-amber-500' : 'bg-green-500'; },
            lastError(c) { const h = c.errorHistory || []; return h.length ? (h[h.length - 1].message || '') : ''; },
            rate(kbps) { return formatRate(kbps); },
            outRate(c) { return c.outBytesPerSec !== undefined ? formatBytesRate(c.outBytesPerSec) : formatRate(c.bandwidthKbps); },
            pullRate(c) { return c.pullBytesPerSec !== undefined ? formatBytesRate(c.pullBytesPerSec) : formatRate(c.pullBandwidthKbps); },
            codecLabel(v) { v = String(v || '').toLowerCase(); return v === 'hevc' || v === 'h265' ? 'H.265' : v === 'h264' ? 'H.264' : (v ? v.toUpperCase() : '-'); },
            isHevcCodec(v) { return ['hevc', 'h265'].includes(String(v || '').toLowerCase()); },
            fmtTime(iso) { if (!iso) return '-'; const d = new Date(iso); return isNaN(d) ? '-' : d.toLocaleString('id-ID'); },

            replaceCamera(cam) {
                if (!cam || !cam.id) return;
                const i = this.cameras.findIndex((c) => c.id === cam.id);
                if (i === -1) { this.cameras = this.sortList(this.cameras.concat([cam])); return; }
                const old = this.cameras[i];
                const merged = Object.assign({}, old, cam);
                if (cam.password === undefined && old.password !== undefined) merged.password = old.password;
                this.cameras.splice(i, 1, merged);
            },

            /* ── konfirmasi ── */
            ask(opts) {
                this.confirm = Object.assign({ open: true, title: '', message: '', confirmText: 'Ya', danger: false, busy: false, run: null }, opts);
            },
            async runConfirm() {
                if (!this.confirm.run) { this.confirm.open = false; return; }
                this.confirm.busy = true;
                try { await this.confirm.run(); this.confirm.open = false; }
                catch (e) { toast('error', errMsg(e)); }
                finally { this.confirm.busy = false; }
            },

            /* ── aksi baris ── */
            async probeOne(c) {
                try {
                    const r = await api('POST', '/cameras/' + enc(c.id) + '/probe?deep=0');
                    if (r && r.camera) this.replaceCamera(r.camera);
                    const p = r && r.probe;
                    if (p && p.ok) toast('success', c.name + ': terhubung');
                    else toast('error', c.name + ': ' + ((p && p.error) || 'tidak bisa dihubungi'));
                } catch (e) { toast('error', errMsg(e, 'Probe gagal')); }
            },

            async probeAll() {
                this.probingAll = true;
                try {
                    const hasil = (await api('POST', '/cameras/probe-all?deep=0')) || [];
                    hasil.filter(Boolean).forEach((h) => h.camera && this.replaceCamera(h.camera));
                    const gagal = hasil.filter((h) => !(h && h.probe && h.probe.ok));
                    if (!gagal.length) toast('success', 'Cek koneksi selesai — ' + hasil.length + '/' + hasil.length + ' terhubung');
                    else toast('error', (hasil.length - gagal.length) + '/' + hasil.length + ' terhubung; gagal: '
                        + gagal.slice(0, 3).map((h) => h && h.camera ? h.camera.name : '?').join(', ') + (gagal.length > 3 ? ' +' + (gagal.length - 3) : ''));
                } catch (e) { toast('error', errMsg(e, 'Probe gagal')); }
                finally { this.probingAll = false; }
            },
            probingAll: false,

            async toggleEnabled(c, v) {
                const prev = c.enabled;
                c.enabled = v;
                try {
                    const cam = await api('PUT', '/cameras/' + enc(c.id), { enabled: v });
                    this.replaceCamera(cam);
                    toast('success', c.name + (v ? ' diaktifkan' : ' dinonaktifkan'));
                    if (!v && this.previewId === c.id) this.closePreview();
                } catch (e) {
                    c.enabled = prev;
                    toast('error', errMsg(e, 'Gagal memperbarui status'));
                }
            },

            askRestart(c) {
                this.ask({
                    title: 'Restart stream?', message: 'Stream "' + c.name + '" akan di-restart. Penonton akan tersambung ulang otomatis.',
                    confirmText: 'Restart',
                    run: async () => {
                        await api('POST', '/cameras/' + enc(c.id) + '/restart', { output: c.streamType });
                        toast('success', 'Stream di-restart');
                        if (this.previewId === c.id) { const id = c.id; this.closePreview(); setTimeout(() => this.togglePreview(this.cameras.find((x) => x.id === id)), 800); }
                    },
                });
            },

            askDelete(c) {
                this.ask({
                    title: 'Hapus kamera?', message: 'Apakah Anda yakin ingin menghapus kamera "' + c.name + '"? Tindakan ini tidak dapat dibatalkan.',
                    confirmText: 'Hapus', danger: true,
                    run: async () => {
                        if (this.previewId === c.id) this.closePreview();
                        await api('DELETE', '/cameras/' + enc(c.id));
                        this.cameras = this.cameras.filter((x) => x.id !== c.id);
                        toast('success', 'Kamera dihapus');
                    },
                });
            },

            /* ── pratinjau (CctvPlayer dari C3, fallback MJPEG) ── */
            togglePreview(c) {
                if (!c) return;
                if (this.previewId === c.id) { this.closePreview(); return; }
                this.closePreview();
                this.previewId = c.id;
                this.$nextTick(() => {
                    const els = Array.from(document.querySelectorAll('[data-cctv-preview="' + CSS.escape(c.id) + '"]'));
                    const el = els.find((x) => x.offsetParent !== null) || els[0];
                    if (!el) return;
                    previewHandle = this.mountPreview(el, c);
                });
            },

            closePreview() {
                if (previewHandle) { try { previewHandle.destroy && previewHandle.destroy(); } catch (e) { /* abaikan */ } }
                previewHandle = null;
                document.querySelectorAll('[data-cctv-preview]').forEach((el) => { el.innerHTML = ''; });
                this.previewId = null;
            },

            mountPreview(el, cam) {
                el.innerHTML = '';
                if (!cam.enabled) {
                    el.innerHTML = '<div style="display:flex;height:100%;align-items:center;justify-content:center;color:#94a3b8;font-size:12px">Kamera nonaktif</div>';
                    return null;
                }
                if (window.CctvPlayer && typeof window.CctvPlayer.mount === 'function') {
                    try {
                        return window.CctvPlayer.mount(el, cam, { quality: 'main', mode: 'auto', fit: 'contain', muted: true, overlay: true, ai: true, autoReconnect: true });
                    } catch (e) { console.warn('CctvPlayer.mount gagal, pakai MJPEG', e && e.message); }
                }
                const img = document.createElement('img');
                img.alt = cam.name;
                img.style.cssText = 'width:100%;height:100%;object-fit:contain;background:#000;display:block';
                // MJPEG live; bila gagal, jatuh ke snapshot.jpg yang disegarkan tiap 3 detik.
                let snapTimer = null;
                img.onerror = () => {
                    if (snapTimer) return;
                    const tick = () => { img.src = streamUrl(cam.id, 'snapshot.jpg', 't=' + Date.now()); };
                    img.onerror = null;
                    tick();
                    snapTimer = setInterval(tick, 3000);
                };
                img.src = streamUrl(cam.id, 'video.mjpg', 't=' + Date.now());
                el.appendChild(img);
                return { destroy() { if (snapTimer) clearInterval(snapTimer); img.onerror = null; img.removeAttribute('src'); img.remove(); } };
            },

            async ptz(c, action) {
                if (!this.canPtz) return;
                if (ptzStopTimer) { clearTimeout(ptzStopTimer); ptzStopTimer = null; }
                this.ptzFeedback = 'mengirim';
                try {
                    const r = await api('POST', '/cameras/' + enc(c.id) + '/ptz', { action });
                    this.ptzFeedback = r && r.warning ? ('peringatan: ' + (r.warning.message || r.warning.code)) : 'ok';
                } catch (e) {
                    this.ptzFeedback = 'gagal';
                    toast('error', errMsg(e, 'PTZ gagal'));
                }
                setTimeout(() => { this.ptzFeedback = ''; }, 2500);
            },
            ptzHold(c, action) {
                this.ptz(c, action);
                if (['home', 'stop'].includes(action)) return;
                if (ptzStopTimer) clearTimeout(ptzStopTimer);
                ptzStopTimer = setTimeout(() => this.ptzRelease(c), 8000); // pengaman bila mouseup hilang
                this._ptzActive = c.id;
            },
            ptzRelease(c) {
                if (!this._ptzActive) return;
                this._ptzActive = null;
                if (ptzStopTimer) { clearTimeout(ptzStopTimer); ptzStopTimer = null; }
                api('POST', '/cameras/' + enc(c.id) + '/ptz', { action: 'stop' }).catch(() => undefined);
            },

            /* ── form kamera ── */
            openCreate() {
                this.editing = null;
                this.form = emptyForm(this.siteFilter !== 'all' ? this.siteFilter : '');
                this.resetFormState();
                this.formOpen = true;
            },

            openEdit(c) {
                this.editing = c;
                this.form = formFromCamera(c);
                this.resetFormState();
                this.formOpen = true;
            },

            resetFormState() {
                this.tab = 'general';
                this.errors = {};
                this.showPassword = false;
                this.isNewSite = !this.sites.length;
                this.probeResult = null;
                this.pathDetect = null;
                this.ptzResult = null;
                this.saving = false;
            },

            closeForm() {
                if (this.saving) return;
                this.formOpen = false;
            },

            get isRtspFamily() { return this.form.sourceType === 'RTSP' || this.form.sourceType === 'RTSP+ONVIF'; },
            get ptzSupported() { return !!SOURCE_SUPPORTS_PTZ[this.form.sourceType]; },
            get isHevc() { return this.isHevcCodec(this.form.videoCodec); },
            get smartOn() {
                const f = this.form;
                return f.enableSmartDetection ?? (f.enableRecording || f.enableNotifications);
            },
            get activePreset() {
                const f = this.form;
                const i = PRESETS.findIndex((p) => p.streamType === f.streamType && p.rtspTransport === f.rtspTransport && p.hlsMode === f.hlsMode && p.audioMode === f.audioMode);
                return i === -1 ? 'custom' : String(i);
            },
            get sourceUrlPreview() { return buildSourceUrl(this.form, !this.showPassword); },
            get onvifUrlPreview() { return 'http://' + (this.form.ip || '0.0.0.0') + ':' + (this.form.onvifPort || 80) + '/onvif/device_service'; },
            get restreamUrl() {
                const base = window.location.origin + API() + '/streams/' + (this.editing ? this.editing.id : 'preview');
                return this.form.streamType === 'MJPEG' ? base + '/video.mjpg' : base + '/index.m3u8?output=' + enc(this.form.streamType);
            },

            applyPreset(v) {
                if (v === 'custom') return;
                const p = PRESETS[Number(v)];
                if (!p) return;
                Object.assign(this.form, { streamType: p.streamType, rtspTransport: p.rtspTransport, hlsMode: p.hlsMode, audioMode: p.audioMode });
            },

            changeSource(v) {
                const f = this.form;
                f.sourceType = v;
                if (DEFAULT_PORTS[v] && DEFAULT_PORTS[v].primary === 554) f.rtspPort = 554;
                f.httpPort = v === 'HLS' ? 443 : 80;
                f.sourcePath = defaultPath(v);
                if (!SOURCE_SUPPORTS_PTZ[v]) f.enablePTZ = false;
            },

            hasMode(m) { return (this.form.detectionModes || []).includes(m); },
            setModeFlag(m, on) {
                const s = new Set(this.form.detectionModes || []);
                if (on) s.add(m); else s.delete(m);
                this.form.detectionModes = Array.from(s);
            },
            get motionSensLabel() {
                const v = Number(this.form.motionSensitivity) || 0;
                return v > 85 ? 'Ekstrem' : v > 70 ? 'Sangat tinggi' : v > 50 ? 'Tinggi' : v > 30 ? 'Sedang' : 'Rendah';
            },

            transientPayload() {
                const f = this.form;
                return {
                    name: f.name || 'Test Probe', brand: f.brand, ip: f.ip, sourceType: f.sourceType,
                    rtspPort: Number(f.rtspPort), onvifPort: Number(f.onvifPort), httpPort: Number(f.httpPort),
                    sourcePath: f.sourcePath, username: f.username, password: f.password,
                    channel: this.editing ? this.editing.channel : undefined, site: f.site || 'Test',
                    streamType: f.streamType, streamQuality: f.streamQuality, rtspTransport: f.rtspTransport,
                    hlsMode: f.hlsMode, audioMode: f.audioMode, enablePTZ: f.enablePTZ, enabled: true,
                };
            },

            async runDetectPath() {
                if (!this.form.ip.trim()) { toast('error', 'Isi IP / host kamera terlebih dahulu'); return; }
                this.detectingPath = true;
                this.pathDetect = null;
                try {
                    const f = this.form;
                    const res = await api('POST', '/cameras/detect-stream', {
                        ip: f.ip, brand: f.brand, sourceType: f.sourceType, rtspPort: Number(f.rtspPort), onvifPort: Number(f.onvifPort),
                        httpPort: Number(f.httpPort), rtspTransport: f.rtspTransport, username: f.username, password: f.password,
                        channel: this.editing ? this.editing.channel : undefined, sourcePath: f.sourcePath,
                    });
                    res.candidates = Array.isArray(res.candidates) ? res.candidates : [];
                    this.pathDetect = res;
                    if (res.ok && res.candidates.length) {
                        this.applyCandidate(res.candidates[0]);
                        toast('success', res.candidates.length > 1 ? res.candidates.length + ' stream ditemukan — yang terbesar dipakai' : 'Stream path ditemukan');
                    } else {
                        const e = res.errors || {};
                        toast('error', e.auth || e.tcp || e.onvif || 'Stream path tidak ditemukan');
                    }
                } catch (e) {
                    this.pathDetect = { ok: false, method: 'none', candidates: [], tried: 0, durationMs: 0, errors: { tcp: errMsg(e) } };
                    toast('error', errMsg(e, 'Deteksi gagal'));
                } finally {
                    this.detectingPath = false;
                }
            },

            applyCandidate(c) {
                this.form.sourcePath = c.path;
                if (c.rtspPort) this.form.rtspPort = c.rtspPort;
                if (c.httpPort) this.form.httpPort = c.httpPort;
                if (c.videoCodec) this.form.videoCodec = c.videoCodec;
                delete this.errors.sourcePath;
            },

            candidateDetail(c) {
                return [c.profileName, c.width && c.height ? c.width + '×' + c.height : null, c.videoCodec ? String(c.videoCodec).toUpperCase() : null,
                    c.fps ? c.fps + 'fps' : null, c.audioCodec ? 'audio ' + c.audioCodec : null].filter(Boolean).join(' · ') || 'tanpa detail';
            },

            async runDetectCodec() {
                if (!this.form.ip.trim()) { toast('error', 'Isi IP / host kamera terlebih dahulu'); return; }
                this.probing = true;
                this.probeResult = null;
                try {
                    const res = await api('POST', '/cameras/probe-test', this.transientPayload());
                    const probe = res && res.probe;
                    if (probe && probe.ok) {
                        const streams = (probe.info && probe.info.streams) || [];
                        const v = streams.find((s) => s.codec_type === 'video');
                        const a = streams.find((s) => s.codec_type === 'audio');
                        const vc = (v && v.codec_name) || 'unknown';
                        const ac = (a && a.codec_name) || 'none';
                        if (vc !== 'unknown') this.form.videoCodec = vc;
                        let idx = 1, msg;
                        if (vc === 'h264') {
                            if (ac === 'aac') { idx = 2; msg = "Kamera mengirimkan video H.264 dan audio AAC secara native. Rekomendasi: preset 'Stream Penuh + Audio' (HLS Mode bisa diubah ke 'Copy' agar hemat CPU)."; }
                            else if (ac === 'none') { idx = 0; msg = "Kamera memakai video H.264 standar tanpa audio. Rekomendasi: preset 'Performa Ultra (Copy)' untuk performa terbaik dan hemat CPU."; }
                            else { idx = 1; msg = "Kamera memakai video H.264, tetapi audio '" + ac + "' tidak didukung langsung browser. Rekomendasi: preset 'Kompatibilitas (Transcode)' atau matikan audio."; }
                        } else if (vc === 'hevc' || vc === 'h265') {
                            if (ac === 'none') { idx = 1; msg = "Kamera memakai video H.265 (HEVC) yang tidak didukung sebagian besar browser. Rekomendasi: preset 'Kompatibilitas (Transcode)'."; }
                            else { idx = 2; msg = "Kamera memakai video H.265 (HEVC) dan audio '" + ac + "'. Rekomendasi: preset 'Kompatibilitas (Transcode)' atau 'Stream Penuh + Audio'."; }
                        } else {
                            msg = "Codec video '" + vc + "' tidak dikenal. Rekomendasi: preset 'Kompatibilitas (Transcode)'.";
                        }
                        this.probeResult = { success: true, message: msg, videoCodec: vc, audioCodec: ac, recommendedIndex: idx };
                        toast('success', 'Deteksi codec berhasil');
                    } else {
                        this.probeResult = { success: false, message: 'Probe gagal. Error: ' + ((probe && probe.error) || 'tidak diketahui') };
                        toast('error', 'Probe gagal');
                    }
                } catch (e) {
                    this.probeResult = { success: false, message: errMsg(e, 'Permintaan probe gagal') };
                    toast('error', 'Permintaan probe gagal');
                } finally {
                    this.probing = false;
                }
            },

            applyRecommendation() {
                const r = this.probeResult;
                if (!r || r.recommendedIndex === undefined) return;
                this.applyPreset(String(r.recommendedIndex));
                toast('success', 'Preset "' + PRESETS[r.recommendedIndex].name + '" diterapkan');
            },

            async fixEncoding() {
                if (!this.editing) return;
                this.fixingEncoding = true;
                try {
                    const r = await api('POST', '/cameras/' + enc(this.editing.id) + '/fix-encoding');
                    this.form.videoCodec = 'h264';
                    if (r && r.camera) this.replaceCamera(r.camera);
                    toast('success', r && r.changed ? ('Kanal ' + r.channel + ' diubah ke H.264') : 'Perangkat sudah memakai H.264');
                } catch (e) { toast('error', errMsg(e, 'Gagal mengubah encoding')); }
                finally { this.fixingEncoding = false; }
            },

            async testPtz() {
                if (!this.editing) return;
                this.testingPtz = true;
                this.ptzResult = null;
                try {
                    this.ptzResult = await api('POST', '/cameras/' + enc(this.editing.id) + '/ptz/test');
                    toast('success', 'ONVIF terhubung (' + ((this.ptzResult && this.ptzResult.mode) || 'standard') + ')');
                } catch (e) { toast('error', errMsg(e, 'Tes PTZ gagal')); }
                finally { this.testingPtz = false; }
            },

            async copy(text, label) {
                try { await navigator.clipboard.writeText(text); toast('success', label + ' disalin'); }
                catch (e) { toast('error', 'Gagal menyalin'); }
            },

            async submit() {
                const f = this.form, e = {};
                if (!f.name.trim()) e.name = 'Nama kamera wajib diisi';
                if (!f.ip.trim()) e.ip = 'IP / host wajib diisi';
                if (!String(f.site || '').trim()) e.site = 'Site / grup wajib diisi';
                if (!String(f.sourcePath || '').trim()) e.sourcePath = 'Stream path wajib diisi';
                if (this.isRtspFamily && (!f.rtspPort || f.rtspPort < 1)) e.rtspPort = 'Port RTSP tidak valid';
                if (f.sourceType === 'RTSP+ONVIF' && (!f.onvifPort || f.onvifPort < 1)) e.onvifPort = 'Port ONVIF tidak valid';
                if (!this.isRtspFamily && (!f.httpPort || f.httpPort < 1)) e.httpPort = 'Port HTTP tidak valid';
                this.errors = e;
                if (Object.keys(e).length) {
                    this.tab = (e.name || e.ip || e.site || e.sourcePath || e.rtspPort || e.onvifPort || e.httpPort) ? 'general' : this.tab;
                    return;
                }
                const payload = {
                    name: f.name.trim(), brand: f.brand, ip: f.ip.trim(), sourceType: f.sourceType,
                    rtspPort: Number(f.rtspPort), onvifPort: Number(f.onvifPort), httpPort: Number(f.httpPort),
                    sourcePath: f.sourcePath.startsWith('/') ? f.sourcePath : '/' + f.sourcePath,
                    subPath: String(f.subPath || '').trim(),
                    videoCodec: f.videoCodec || undefined, username: f.username, site: String(f.site).trim(),
                    streamType: f.streamType, streamQuality: f.streamQuality, displayAspect: f.displayAspect,
                    cropEdges: {
                        left: Number(f.cropEdges.left) || 0, right: Number(f.cropEdges.right) || 0,
                        top: Number(f.cropEdges.top) || 0, bottom: Number(f.cropEdges.bottom) || 0,
                    },
                    rtspTransport: f.rtspTransport, hlsMode: f.hlsMode, audioMode: f.audioMode,
                    enablePTZ: !!f.enablePTZ, enabled: !!f.enabled,
                    enableRecording: !!f.enableRecording, enableNotifications: !!f.enableNotifications,
                    enableSmartDetection: !!this.smartOn,
                    motionSensitivity: Number(f.motionSensitivity), motionArea: f.motionArea,
                    excludeAreas: f.excludeAreas || [], detectionModes: f.detectionModes || [],
                    detectResolution: f.detectResolution, detectFps: Number(f.detectFps) || 6,
                    aiSensitivity: Number(f.aiSensitivity), enableSoundDetection: !!f.enableSoundDetection,
                    recordingMode: f.recordingMode || 'continuous', recordMode: f.recordMode, recordResolution: f.recordResolution,
                    countingLine: {
                        enabled: !!f.countingLine.enabled, x1: Number(f.countingLine.x1), y1: Number(f.countingLine.y1),
                        x2: Number(f.countingLine.x2), y2: Number(f.countingLine.y2), inDirection: f.countingLine.inDirection,
                    },
                };
                if (f.sourceType === 'SNAPSHOT') payload.snapshotFps = Math.max(1, Math.min(10, Number(f.snapshotFps) || 5));
                if (f.password) payload.password = f.password;

                this.saving = true;
                try {
                    if (this.editing) {
                        const cam = await api('PUT', '/cameras/' + enc(this.editing.id), payload);
                        this.replaceCamera(cam);
                        toast('success', 'Kamera diperbarui');
                    } else {
                        const cam = await api('POST', '/cameras', payload);
                        this.replaceCamera(cam);
                        toast('success', 'Kamera ditambahkan');
                    }
                    this.saving = false;
                    this.formOpen = false;
                    this.load(true);
                } catch (err) {
                    toast('error', errMsg(err, 'Gagal menyimpan kamera'));
                } finally {
                    this.saving = false;
                }
            },

            /* ── editor deteksi ── */
            get editorAvailable() { return !!(this.editing && this.editing.id && this.editing.enabled); },

            syncEditor() {
                const want = this.formOpen && this.tab === 'smart' && this.smartOn && this.editorAvailable;
                if (!want) { this.stopEditor(); return; }
                const canvas = this.$refs.edCanvas, img = this.$refs.edImg;
                if (!canvas || !img) return;
                if (editor && editor.canvas === canvas && editor.cameraId === this.editing.id) return;
                if (!editor) {
                    editor = new SmartEditor({
                        getAreas: () => this.form.excludeAreas || [],
                        setAreas: (a) => { this.form.excludeAreas = a; },
                        getLine: () => this.form.countingLine,
                        setLine: (l) => { this.form.countingLine = l; },
                        getFilters: () => ({
                            human: this.hasMode('human'), pet: this.hasMode('pet'), object: this.hasMode('object'),
                            pixel: this.hasMode('pixel'), aiSensitivity: Number(this.form.aiSensitivity) || 50,
                        }),
                        onStatus: (s) => { this.ed = s; },
                    });
                }
                editor.attach(canvas, img, this.editing.id);
            },

            stopEditor() {
                if (editor) editor.detach();
                this.ed = { mode: 'none', points: 0, connected: false, activity: 0, motion: false, fps: 0, count: 0, imgLoaded: false };
            },

            edMode(m) { if (editor) editor.setMode(m); },
            edUndo() { if (editor) editor.undo(); },
            edFinish() { if (editor) editor.finishPolygon(); },
            removeArea(i) { this.form.excludeAreas = (this.form.excludeAreas || []).filter((_, k) => k !== i); },
            flipLine() { this.form.countingLine.inDirection = this.form.countingLine.inDirection === 'positive' ? 'negative' : 'positive'; },
            resetLine() { this.form.countingLine = Object.assign(emptyLine(), { enabled: this.form.countingLine.enabled }); },

            /* ── wizard NVR/DVR ── */
            blankWizard() {
                return {
                    open: false, showPassword: false, scanning: false, scanMode: 'umum', scan: null, selected: [],
                    creating: false, done: 0, total: 0,
                    form: { name: '', site: '', deviceType: 'DVR', brand: 'Universal', ip: '', rtspPort: 554, onvifPort: 80, username: 'admin', password: '', channelCount: 8 },
                };
            },
            openWizard() {
                this.wiz = this.blankWizard();
                if (this.siteFilter !== 'all') this.wiz.form.site = this.siteFilter;
                this.wiz.open = true;
            },
            closeWizard() {
                if (this.wiz.scanning || this.wiz.creating) return;
                this.wiz.open = false;
            },
            wizSetDevice(dt) {
                if (this.wiz.scanning || this.wiz.creating) return;
                this.wiz.form.deviceType = dt;
                this.wiz.form.channelCount = DEFAULT_CHANNELS[dt];
                this.wiz.scan = null; this.wiz.selected = [];
            },
            get wizRegistered() {
                const ip = this.wiz.form.ip.trim();
                const map = {};
                if (!ip) return map;
                this.cameras.forEach((c) => { if (c.ip === ip && Number(c.channel) > 0) map[Number(c.channel)] = c.name; });
                return map;
            },
            get wizSelectable() {
                const reg = this.wizRegistered;
                return ((this.wiz.scan && this.wiz.scan.channels) || []).filter((c) => !reg[c.channel]);
            },
            get wizLive() { return ((this.wiz.scan && this.wiz.scan.channels) || []).filter((c) => c.ok); },
            get wizDead() { return ((this.wiz.scan && this.wiz.scan.channels) || []).filter((c) => !c.ok); },
            wizChecked(ch) { return this.wiz.selected.includes(ch); },
            wizToggle(ch) {
                if (this.wizRegistered[ch] || this.wiz.creating) return;
                const i = this.wiz.selected.indexOf(ch);
                if (i === -1) this.wiz.selected.push(ch); else this.wiz.selected.splice(i, 1);
            },
            wizToggleAll() {
                const all = this.wizSelectable.map((c) => c.channel);
                this.wiz.selected = this.wiz.selected.length === all.length ? [] : all;
            },
            channelDetail(c) {
                return [c.width && c.height ? c.width + '×' + c.height : null, c.videoCodec ? String(c.videoCodec).toUpperCase() : null,
                    c.fps ? c.fps + 'fps' : null, c.audioCodec ? 'audio ' + c.audioCodec : null].filter(Boolean).join(' · ');
            },

            async wizScan(mode) {
                const w = this.wiz, f = w.form;
                if (!f.ip.trim()) { toast('error', 'IP perekam wajib diisi'); return; }
                w.scanning = true; w.scanMode = mode; w.scan = null; w.selected = [];
                try {
                    const body = {
                        ip: f.ip.trim(), deviceType: f.deviceType, brand: mode === 'hikvision' ? 'Hikvision' : f.brand,
                        rtspPort: Number(f.rtspPort), onvifPort: Number(f.onvifPort), username: f.username, password: f.password,
                        channelCount: Number(f.channelCount), httpPort: RECORDER_HTTP_PORT,
                    };
                    if (mode === 'hikvision') { body.method = 'hikvision'; body.sdkPort = 8000; }
                    const r = await api('POST', '/cameras/detect-channels', body);
                    r.channels = Array.isArray(r.channels) ? r.channels : [];
                    w.scan = r;
                    if (r.rtspPortDetected && r.rtspPortDetected !== Number(f.rtspPort)) {
                        f.rtspPort = r.rtspPortDetected;
                        toast('info', 'Port RTSP terdeteksi otomatis: ' + r.rtspPortDetected);
                    }
                    const reg = this.wizRegistered;
                    w.selected = r.channels.filter((c) => c.ok && !c.likelyEmpty && !reg[c.channel]).map((c) => c.channel);
                    const live = r.channels.filter((c) => c.ok).length;
                    if (live > 0) {
                        toast('success', live + ' kanal aktif ditemukan');
                        if (r.method === 'snapshot') toast('info', 'RTSP perekam ini tidak bisa didekode; kamera akan memakai snapshot ISAPI (±2 fps).');
                    } else {
                        const er = r.errors || {};
                        toast('error', er.hikvision || er.tcp || er.probe || 'Tidak ada kanal yang ditemukan');
                    }
                } catch (e) { toast('error', errMsg(e, 'Pemindaian gagal')); }
                finally { w.scanning = false; }
            },

            async wizCreate() {
                const w = this.wiz, f = w.form;
                if (!w.scan || !w.selected.length) return;
                if (!f.site.trim()) { toast('error', 'Site / grup wajib diisi'); return; }
                const picked = w.scan.channels.filter((c) => w.selected.includes(c.channel));
                const recorderId = 'rec_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 7);
                const recorderName = f.name.trim() || (f.deviceType + ' ' + f.ip.trim());
                w.creating = true; w.done = 0; w.total = picked.length;
                let created = 0;
                const failed = [];
                for (const ch of picked) {
                    const payload = kameraDariKanal(ch, {
                        site: f.site.trim(), ip: f.ip.trim(), brand: f.brand, deviceType: f.deviceType,
                        rtspPort: Number(f.rtspPort), onvifPort: Number(f.onvifPort), username: f.username, password: f.password,
                        recorderId, recorderName,
                    });
                    try {
                        // eslint-disable-next-line no-await-in-loop
                        const cam = await api('POST', '/cameras', payload);
                        this.replaceCamera(cam);
                        created++;
                    } catch (e) { failed.push('CH' + ch.channel + ': ' + errMsg(e, 'gagal')); }
                    w.done++;
                }
                w.creating = false;
                if (created) toast('success', created + ' kamera dari "' + recorderName + '" ditambahkan');
                if (failed.length) toast('error', failed.length + ' kanal gagal: ' + failed.slice(0, 3).join('; '));
                this.load(true);
                if (!failed.length) w.open = false;
            },

            /* ── grup ── */
            openGroups() {
                this.grp = { open: true, nama: '', dipilih: [], saving: false, done: 0, total: 0, gridProfile: 'sub', singleProfile: 'main', profileTouched: false };
                api('GET', '/groups').then((g) => { this.groups = Array.isArray(g) ? g : []; }).catch((e) => toast('error', errMsg(e)));
            },
            get grpExisting() { const n = this.grp.nama.trim(); return this.groups.find((g) => g.name === n) || null; },
            get perRecorder() {
                const map = new Map();
                this.cameras.forEach((c) => {
                    const key = c.recorderId || ('ip:' + c.ip);
                    const label = c.recorderName || c.ip || 'Tanpa nama';
                    if (!map.has(key)) map.set(key, { key, label, cameras: [] });
                    map.get(key).cameras.push(c);
                });
                return Array.from(map.values()).sort((a, b) => a.label.localeCompare(b.label));
            },
            grpPick(g) {
                this.grp.nama = g.name;
                this.grp.dipilih = this.cameras.filter((c) => c.site === g.name).map((c) => c.id);
                this.grp.gridProfile = g.gridProfile || 'sub';
                this.grp.singleProfile = g.singleProfile || 'main';
                this.grp.profileTouched = false;
            },
            grpChecked(id) { return this.grp.dipilih.includes(id); },
            grpToggle(id) {
                if (this.grp.saving) return;
                const i = this.grp.dipilih.indexOf(id);
                if (i === -1) this.grp.dipilih.push(id); else this.grp.dipilih.splice(i, 1);
            },
            grpAllChecked(list) { return list.length > 0 && list.every((c) => this.grp.dipilih.includes(c.id)); },
            grpToggleAll(list) {
                const all = this.grpAllChecked(list);
                list.forEach((c) => {
                    const i = this.grp.dipilih.indexOf(c.id);
                    if (all && i !== -1) this.grp.dipilih.splice(i, 1);
                    if (!all && i === -1) this.grp.dipilih.push(c.id);
                });
            },
            async grpSave() {
                const nama = this.grp.nama.trim();
                if (!nama) { toast('error', 'Nama grup wajib diisi'); return; }
                const pindah = this.cameras.filter((c) => this.grp.dipilih.includes(c.id) && c.site !== nama);
                this.grp.saving = true; this.grp.done = 0; this.grp.total = pindah.length;
                try {
                    // Grup dibuat lebih dulu supaya kamera yang dipindah langsung memakai setelan profilnya.
                    const body = (!this.grpExisting || this.grp.profileTouched)
                        ? { gridProfile: this.grp.gridProfile, singleProfile: this.grp.singleProfile } : {};
                    await api('PUT', '/groups/' + enc(nama), body);
                    let gagal = 0;
                    for (const c of pindah) {
                        try {
                            // eslint-disable-next-line no-await-in-loop
                            const cam = await api('PUT', '/cameras/' + enc(c.id), { site: nama });
                            this.replaceCamera(cam);
                        } catch (e) { gagal++; }
                        this.grp.done++;
                    }
                    if (gagal) toast('error', gagal + ' kamera gagal dipindahkan');
                    else toast('success', 'Grup "' + nama + '" disimpan · ' + pindah.length + ' kamera dipindahkan');
                    await this.load(true);
                    if (!gagal) this.grp.open = false;
                } catch (e) { toast('error', errMsg(e, 'Grup gagal disimpan')); }
                finally { this.grp.saving = false; }
            },
            async grpDelete(g) {
                try {
                    await api('DELETE', '/groups/' + enc(g.name));
                    toast('success', 'Grup "' + g.name + '" dihapus');
                    if (this.grp.nama.trim() === g.name) this.grp.nama = '';
                    this.groups = this.groups.filter((x) => x.name !== g.name);
                } catch (e) { toast('error', errMsg(e, 'Grup gagal dihapus')); }
            },
        };
    };
})();

/*
 * Event & Analitik CCTV (port pages/Events.tsx, BandwidthChart.tsx, analytics & faces).
 *
 * Endpoint mesin (relatif ke CCTV.api):
 *   GET  /events                     daftar event (difilter akses grup oleh mesin)
 *   GET  /events/snapshot/:id        JPEG     GET /events/video/:id  MP4 klip
 *   DEL  /events/:id   POST /events/clear     (butuh izin pengaturan)
 *   POST /events/trigger {cameraId,type}      simulasi (butuh izin ubah kamera)
 *   GET  /analytics   GET /analytics/:id/history   POST /analytics/:id/reset
 *   GET  /stats/traffic/history?range=1m|1h|24h
 *   GET  /faces/status  GET /faces  POST /faces/analyze {image}  POST /faces {name,note,descriptors}
 *   POST /faces/:id/samples {descriptor}  DEL /faces/:id
 *
 * Utilitas bersama (CctvUtil) didefinisikan di playback.js; file ini memuat salinan minimal
 * bila halaman tidak memuat playback.js. Kelas Tailwind hanya ditulis di blade.
 */
(function () {
    'use strict';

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
    U.toast = U.toast || function (type, msg) {
        if (typeof window.showToast === 'function') window.showToast(type, msg);
        else if (type === 'error') alert(msg);
    };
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
    U.api = U.api || (function () {
        const A = () => window.CctvApi;
        const Q = { silent: true };
        const need = () => { if (!A()) throw new Error('client.js CCTV belum dimuat'); return A(); };
        return {
            get: (p, params) => need().get(p, params, Q),
            post: (p, b) => need().post(p, b || {}, Q),
            put: (p, b) => need().put(p, b || {}, Q),
            del: (p, params) => need().del(p, null, { silent: true, params }),
            url: (p, params) => need().url(p, params),
        };
    })();

    const PAGE = 12;
    const VEHICLE_LABEL = { car: 'Mobil', motorcycle: 'Motor', bus: 'Bus', truck: 'Truk', bicycle: 'Sepeda' };

    // Instans Chart.js disimpan di luar state Alpine (proxy reaktif merusak Chart.js).
    const charts = {};
    function destroyChart(key) { if (charts[key]) { charts[key].destroy(); delete charts[key]; } }
    function isDark() { return document.documentElement.classList.contains('dark'); }
    function chartColors() {
        return isDark() ? { grid: 'rgba(255,255,255,.08)', text: '#9ca3af' } : { grid: 'rgba(0,0,0,.06)', text: '#6b7280' };
    }
    function bytesPerSec(r, f) {
        const b = r[f + 'BytesPerSec'];
        if (typeof b === 'number') return b;
        return ((r[f + 'Kbps'] || 0) * 1000) / 8;
    }
    function fmtRate(bps) {
        const bits = (Number(bps) || 0) * 8;
        if (bits >= 1e9) return (bits / 1e9).toFixed(2) + ' Gbps';
        if (bits >= 1e6) return (bits / 1e6).toFixed(2) + ' Mbps';
        if (bits >= 1e3) return (bits / 1e3).toFixed(1) + ' Kbps';
        return Math.round(bits) + ' bps';
    }

    /* Perkecil foto sebelum dikirim (mesin menerima JSON maks 10 MB). */
    function fileToJpegDataUrl(file, max = 1280) {
        return new Promise((resolve, reject) => {
            const fr = new FileReader();
            fr.onerror = () => reject(new Error('Gagal membaca berkas'));
            fr.onload = () => {
                const img = new Image();
                img.onerror = () => reject(new Error('Berkas bukan gambar yang sah'));
                img.onload = () => {
                    const scale = Math.min(1, max / Math.max(img.width, img.height));
                    const c = document.createElement('canvas');
                    c.width = Math.round(img.width * scale);
                    c.height = Math.round(img.height * scale);
                    c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
                    resolve({ dataUrl: c.toDataURL('image/jpeg', 0.9), width: c.width, height: c.height });
                };
                img.src = fr.result;
            };
            fr.readAsDataURL(file);
        });
    }

    window.cctvEvents = function () {
        return {
            tab: 'events',
            cameras: [],
            // ── event
            events: [],
            loading: true,
            fCamera: 'all',
            fType: 'all',
            fDate: '',
            page: 1,
            detail: null,
            clipError: false,
            confirmClear: false,
            simCamera: '',
            simulating: false,
            // ── analitik
            analytics: [],
            anCamera: '',
            anHistory: {},
            anLoading: false,
            // ── lalu lintas
            trRange: '1h',
            trSummary: { current: 0, peak: 0, avg: 0, pull: 0, out: 0, viewers: 0 },
            // ── wajah
            faceStatus: null,
            people: [],
            faceForm: null,   // {mode:'new'|'sample', personId, name, note, preview, faces:[], pick, busy}
            _timer: null,

            get can() { return (window.CCTV && window.CCTV.can) || {}; },
            get playbackUrlBase() { return (window.CCTV_PLAYBACK_URL || '/cctv/playback'); },
            get filtered() {
                return this.events.filter(e =>
                    (this.fCamera === 'all' || e.cameraId === this.fCamera) &&
                    (this.fType === 'all' || this.kind(e).key === this.fType) &&
                    (!this.fDate || U.localDate(new Date(e.ts)) === this.fDate));
            },
            get pages() { return Math.max(1, Math.ceil(this.filtered.length / PAGE)); },
            get paged() { const s = (this.page - 1) * PAGE; return this.filtered.slice(s, s + PAGE); },
            get stats() {
                const today = U.localDate();
                const t = this.events.filter(e => U.localDate(new Date(e.ts)) === today);
                const by = k => t.filter(e => this.kind(e).key === k).length;
                return { today: t.length, human: by('human'), vehicle: by('vehicle'), motion: by('motion') + by('pet'), sound: by('sound'), ongoing: this.events.filter(e => e.isOngoing).length };
            },
            get anRows() {
                const names = {};
                this.cameras.forEach(c => { names[c.id] = c; });
                return this.analytics.map(a => Object.assign({}, a, { camera: names[a.cameraId] || { name: a.cameraId, site: '' } }));
            },
            get anSelected() { return this.anRows.find(r => r.cameraId === this.anCamera) || null; },

            async init() {
                const q = new URLSearchParams(location.search);
                if (['events', 'analytics', 'traffic', 'faces'].includes(q.get('tab'))) this.tab = q.get('tab');
                if (q.get('camera')) this.fCamera = q.get('camera');
                try {
                    const cams = await U.api.get('/cameras');
                    this.cameras = (Array.isArray(cams) ? cams : []).sort((a, b) => String(a.name).localeCompare(String(b.name)));
                } catch (e) { this.cameras = []; }
                this.simCamera = this.cameras.length ? this.cameras[0].id : '';
                await this.fetchEvents();
                this.$watch('fCamera', () => { this.page = 1; });
                this.$watch('fType', () => { this.page = 1; });
                this.$watch('fDate', () => { this.page = 1; });
                this.$watch('tab', v => this.onTab(v));
                this.$watch('trRange', () => this.loadTraffic());
                this.$watch('anCamera', () => this.loadHistory());
                this.onTab(this.tab);
                this._timer = setInterval(() => this.tick(), 5000);
                window.addEventListener('beforeunload', () => clearInterval(this._timer));
            },

            tick() {
                if (document.hidden) return;
                if (this.tab === 'events') this.fetchEvents(true);
                else if (this.tab === 'analytics') this.loadAnalytics(true);
                else if (this.tab === 'traffic') this.loadTraffic(true);
            },

            onTab(v) {
                try { history.replaceState(null, '', location.pathname + '?tab=' + v); } catch (e) { /* abaikan */ }
                if (v === 'analytics') this.loadAnalytics();
                if (v === 'traffic') this.$nextTick(() => this.loadTraffic());
                if (v === 'faces') this.loadFaces();
            },

            /* ── event ── */
            async fetchEvents(quiet) {
                if (!quiet) this.loading = true;
                try {
                    const data = await U.api.get('/events');
                    this.events = (Array.isArray(data) ? data : []).sort((a, b) => new Date(b.ts) - new Date(a.ts));
                    if (this.page > this.pages) this.page = this.pages;
                } catch (e) {
                    if (!quiet) U.toast('error', 'Gagal memuat daftar event: ' + e.message);
                } finally { this.loading = false; }
            },
            kind(e) { return U.eventKind(e); },
            snap(e) { return U.api.url('/events/snapshot/' + encodeURIComponent(e.id)); },
            clip(e) { return U.api.url('/events/video/' + encodeURIComponent(e.id)); },
            when(e) {
                const d = new Date(e.ts);
                return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) + ' ' + U.hms(Math.floor(d.getTime() / 1000));
            },
            scorePct(e) { const s = Number(e.score) || 0; return Math.round(s > 1 ? s : s * 100); },
            cameraName(id) { const c = this.cameras.find(x => x.id === id); return c ? c.name : id; },
            openDetail(e) { this.detail = e; this.clipError = false; },
            playbackLink(e) {
                const d = new Date(e.ts);
                return this.playbackUrlBase + '?camera=' + encodeURIComponent(e.cameraId) + '&date=' + U.localDate(d) + '&ts=' + (Math.floor(d.getTime() / 1000) - 3);
            },
            async remove(e) {
                if (!confirm('Hapus event ini?')) return;
                try {
                    await U.api.del('/events/' + encodeURIComponent(e.id));
                    this.events = this.events.filter(x => x.id !== e.id);
                    if (this.detail && this.detail.id === e.id) this.detail = null;
                    U.toast('success', 'Event dihapus');
                } catch (err) { U.toast('error', 'Gagal menghapus event: ' + err.message); }
            },
            async clearAll() {
                this.confirmClear = false;
                try {
                    await U.api.post('/events/clear');
                    this.events = [];
                    U.toast('success', 'Semua event dibersihkan');
                } catch (err) { U.toast('error', 'Gagal membersihkan event: ' + err.message); }
            },
            async simulate(type) {
                if (!this.simCamera) { U.toast('warning', 'Pilih kamera terlebih dahulu'); return; }
                this.simulating = true;
                try {
                    const r = await U.api.post('/events/trigger', { cameraId: this.simCamera, type });
                    if (r && r.id) this.events = [r].concat(this.events.filter(x => x.id !== r.id));
                    U.toast('success', 'Event simulasi dibuat');
                } catch (err) { U.toast('error', 'Gagal simulasi event: ' + err.message); }
                finally { this.simulating = false; }
            },

            /* ── analitik garis hitung ── */
            async loadAnalytics(quiet) {
                if (!quiet) this.anLoading = true;
                try {
                    const data = await U.api.get('/analytics');
                    this.analytics = Array.isArray(data) ? data : [];
                    if (!this.anCamera && this.analytics.length) this.anCamera = this.analytics[0].cameraId;
                    else if (!quiet && this.anCamera) this.loadHistory();
                } catch (e) {
                    if (!quiet) U.toast('error', 'Gagal memuat analitik: ' + e.message);
                } finally { this.anLoading = false; }
            },
            total(c, cat) { const b = (c && c.counters && c.counters[cat]) || { in: 0, out: 0 }; return { in: b.in || 0, out: b.out || 0 }; },
            vehicleTypes(c) {
                const v = (c && c.counters && c.counters.vehicleByType) || {};
                return Object.keys(v).map(k => ({ key: k, label: VEHICLE_LABEL[k] || k, in: v[k].in || 0, out: v[k].out || 0 }));
            },
            liveCount(c, k) { return (c && c.live && c.live[k]) || 0; },
            ago(iso) {
                if (!iso) return 'belum ada data';
                const s = Math.round((Date.now() - new Date(iso).getTime()) / 1000);
                if (s < 60) return s + ' dtk lalu';
                if (s < 3600) return Math.floor(s / 60) + ' mnt lalu';
                return Math.floor(s / 3600) + ' jam lalu';
            },
            async loadHistory() {
                if (!this.anCamera) return;
                try {
                    this.anHistory = (await U.api.get('/analytics/' + encodeURIComponent(this.anCamera) + '/history')) || {};
                } catch (e) { this.anHistory = {}; }
                this.$nextTick(() => this.drawHistory());
            },
            drawHistory() {
                const el = this.$refs.historyChart;
                destroyChart('history');
                if (!el || !window.Chart) return;
                const days = Object.keys(this.anHistory).sort().slice(-14);
                const v = (d, cat, dir) => ((this.anHistory[d] || {})[cat] || {})[dir] || 0;
                const cc = chartColors();
                charts.history = new window.Chart(el, {
                    type: 'bar',
                    data: {
                        labels: days.map(d => d.slice(5).split('-').reverse().join('/')),
                        datasets: [
                            { label: 'Orang masuk', data: days.map(d => v(d, 'human', 'in')), backgroundColor: '#e11d48', stack: 'h' },
                            { label: 'Orang keluar', data: days.map(d => v(d, 'human', 'out')), backgroundColor: '#fda4af', stack: 'h' },
                            { label: 'Kendaraan masuk', data: days.map(d => v(d, 'vehicle', 'in')), backgroundColor: '#1d4ed8', stack: 'v' },
                            { label: 'Kendaraan keluar', data: days.map(d => v(d, 'vehicle', 'out')), backgroundColor: '#93c5fd', stack: 'v' },
                        ],
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false, animation: false,
                        plugins: { legend: { labels: { color: cc.text, boxWidth: 12 } } },
                        scales: {
                            x: { stacked: true, grid: { color: cc.grid }, ticks: { color: cc.text } },
                            y: { stacked: true, beginAtZero: true, grid: { color: cc.grid }, ticks: { color: cc.text, precision: 0 } },
                        },
                    },
                });
            },
            async resetCounts() {
                if (!this.anCamera || !confirm('Nolkan cacah hari ini untuk kamera ini?')) return;
                try {
                    const r = await U.api.post('/analytics/' + encodeURIComponent(this.anCamera) + '/reset');
                    this.analytics = this.analytics.map(a => a.cameraId === this.anCamera ? r : a);
                    U.toast('success', 'Cacah direset');
                    this.loadHistory();
                } catch (e) { U.toast('error', 'Gagal reset: ' + e.message); }
            },

            /* ── lalu lintas / bandwidth ── */
            async loadTraffic(quiet) {
                try {
                    const data = await U.api.get('/stats/traffic/history', { range: this.trRange });
                    this.drawTraffic((data && data.points) || []);
                } catch (e) {
                    if (!quiet) U.toast('error', 'Gagal memuat riwayat lalu lintas: ' + e.message);
                }
            },
            drawTraffic(points) {
                const pts = points.map(r => {
                    const api = bytesPerSec(r, 'api'), web = bytesPerSec(r, 'web'), pull = bytesPerSec(r, 'cctvPull'), out = bytesPerSec(r, 'cctvOut');
                    return { t: r.ts || Date.now(), api, web, pull, out, total: typeof r.totalBytesPerSec === 'number' ? r.totalBytesPerSec : api + web + pull + out, viewers: r.viewers || 0 };
                });
                const cur = pts[pts.length - 1] || { total: 0, pull: 0, out: 0, viewers: 0 };
                this.trSummary = {
                    current: cur.total, pull: cur.pull, out: cur.out, viewers: cur.viewers,
                    peak: pts.reduce((m, p) => Math.max(m, p.total), 0),
                    avg: pts.length ? pts.reduce((a, p) => a + p.total, 0) / pts.length : 0,
                };
                const el = this.$refs.trafficChart;
                if (!el || !window.Chart) return;
                const sec = this.trRange === '1m';
                const labels = pts.map(p => { const d = new Date(p.t); return U.pad(d.getHours()) + ':' + U.pad(d.getMinutes()) + (sec ? ':' + U.pad(d.getSeconds()) : ''); });
                const mbps = arr => arr.map(v => +((v * 8) / 1e6).toFixed(3));
                const sets = [
                    ['Total', pts.map(p => p.total), '#1d4ed8'],
                    ['Tarik kamera', pts.map(p => p.pull), '#059669'],
                    ['Keluar ke penonton', pts.map(p => p.out), '#d97706'],
                    ['API', pts.map(p => p.api), '#7c3aed'],
                    ['Web', pts.map(p => p.web), '#6b7280'],
                ];
                if (charts.traffic) {
                    charts.traffic.data.labels = labels;
                    sets.forEach((s, i) => { charts.traffic.data.datasets[i].data = mbps(s[1]); });
                    charts.traffic.update('none');
                    return;
                }
                const cc = chartColors();
                charts.traffic = new window.Chart(el, {
                    type: 'line',
                    data: {
                        labels,
                        datasets: sets.map(([label, data, color], i) => ({
                            label, data: mbps(data), borderColor: color, backgroundColor: color + '22',
                            fill: i === 0, borderWidth: i === 0 ? 2 : 1.5, pointRadius: 0, tension: 0.3,
                        })),
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false, animation: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { labels: { color: cc.text, boxWidth: 12 } },
                            tooltip: { callbacks: { label: c => c.dataset.label + ': ' + c.parsed.y.toFixed(2) + ' Mbps' } },
                        },
                        scales: {
                            x: { grid: { color: cc.grid }, ticks: { color: cc.text, maxTicksLimit: 10 } },
                            y: { beginAtZero: true, grid: { color: cc.grid }, ticks: { color: cc.text, callback: v => v + ' Mbps' } },
                        },
                    },
                });
            },
            setRange(r) { destroyChart('traffic'); this.trRange = r; },
            rate(b) { return fmtRate(b); },

            /* ── wajah ── */
            async loadFaces() {
                try { this.faceStatus = await U.api.get('/faces/status'); } catch (e) { this.faceStatus = { available: false, reason: e.message }; }
                try { this.people = (await U.api.get('/faces')) || []; } catch (e) { this.people = []; }
            },
            openFace(person) {
                this.faceForm = person
                    ? { mode: 'sample', personId: person.id, name: person.name, note: person.note || '', preview: '', image: '', faces: [], pick: 0, busy: false, w: 1, h: 1 }
                    : { mode: 'new', personId: null, name: '', note: '', preview: '', image: '', faces: [], pick: 0, busy: false, w: 1, h: 1 };
            },
            async onFaceFile(ev) {
                const f = ev.target.files && ev.target.files[0];
                if (!f || !this.faceForm) return;
                this.faceForm.busy = true;
                this.faceForm.faces = [];
                try {
                    const img = await fileToJpegDataUrl(f);
                    Object.assign(this.faceForm, { preview: img.dataUrl, image: img.dataUrl, w: img.width, h: img.height });
                    const r = await U.api.post('/faces/analyze', { image: img.dataUrl });
                    this.faceForm.faces = (r && r.faces) || [];
                    this.faceForm.pick = 0;
                    if (!this.faceForm.faces.length) U.toast('warning', 'Wajah tidak ditemukan pada foto. Gunakan foto wajah yang jelas dan menghadap kamera.');
                    else if (this.faceForm.faces.length > 1) U.toast('info', 'Terdeteksi ' + this.faceForm.faces.length + ' wajah — pilih wajah yang benar.');
                } catch (e) {
                    U.toast('error', 'Gagal menganalisis foto: ' + e.message);
                } finally { if (this.faceForm) this.faceForm.busy = false; }
            },
            /* Kotak wajah dalam persen (box mesin bisa {x,y,width,height} atau [x,y,w,h]). */
            boxStyle(face) {
                const b = face && face.box;
                if (!b || !this.faceForm) return 'display:none';
                const [x, y, w, h] = Array.isArray(b) ? b : [b.x ?? b.left ?? 0, b.y ?? b.top ?? 0, b.width ?? b.w ?? 0, b.height ?? b.h ?? 0];
                const W = this.faceForm.w || 1, H = this.faceForm.h || 1;
                const rel = x <= 1 && y <= 1 && w <= 1 && h <= 1;   // koordinat ternormalisasi
                const px = v => (rel ? v * 100 : null);
                return 'left:' + (rel ? px(x) : (x / W) * 100) + '%;top:' + (rel ? px(y) : (y / H) * 100) + '%;width:' + (rel ? px(w) : (w / W) * 100) + '%;height:' + (rel ? px(h) : (h / H) * 100) + '%';
            },
            async saveFace() {
                const f = this.faceForm;
                if (!f) return;
                const face = f.faces[f.pick];
                if (!face || !face.descriptor) { U.toast('warning', 'Unggah foto berisi wajah terlebih dahulu'); return; }
                if (f.mode === 'new' && !String(f.name).trim()) { U.toast('warning', 'Nama wajib diisi'); return; }
                f.busy = true;
                try {
                    if (f.mode === 'new') await U.api.post('/faces', { name: f.name.trim(), note: f.note, descriptors: [face.descriptor] });
                    else await U.api.post('/faces/' + encodeURIComponent(f.personId) + '/samples', { descriptor: face.descriptor });
                    U.toast('success', f.mode === 'new' ? 'Wajah terdaftar' : 'Contoh wajah ditambahkan');
                    this.faceForm = null;
                    this.loadFaces();
                } catch (e) {
                    U.toast('error', 'Gagal menyimpan: ' + e.message);
                    f.busy = false;
                }
            },
            async removePerson(p) {
                if (!confirm('Hapus data wajah "' + p.name + '"?')) return;
                try {
                    await U.api.del('/faces/' + encodeURIComponent(p.id));
                    this.people = this.people.filter(x => x.id !== p.id);
                    U.toast('success', 'Data wajah dihapus');
                } catch (e) { U.toast('error', 'Gagal menghapus: ' + e.message); }
            },
            dateText(iso) { return iso ? new Date(iso).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) : '-'; },
        };
    };
})();

require('dotenv').config();
const express    = require('express');
const cors       = require('cors');
const qrcode     = require('qrcode');
const qrTerminal = require('qrcode-terminal');
const rateLimit  = require('express-rate-limit');
const pino       = require('pino');
const fs         = require('fs');
const path       = require('path');
const {
    default: makeWASocket,
    DisconnectReason,
    useMultiFileAuthState,
    fetchLatestBaileysVersion,
    downloadMediaMessage,
} = require('@whiskeysockets/baileys');

const app          = express();
const PORT         = process.env.PORT    || 3001;
// Default disamakan dengan Laravel config('services.wa_gateway.key')
// API_KEY WAJIB diset di .env (tanpa default — kunci lama tertulis di repo).
const API_KEY      = (process.env.API_KEY || '').trim();
if (!API_KEY || API_KEY === 'billing-wa-secret-2024') {
    console.error('[wa-gateway] API_KEY belum diset / masih memakai kunci default lama. Isi API_KEY acak di wa-gateway/.env');
    process.exit(1);
}
// Tampilkan kunci tersamar saja (log & dashboard) — jangan pernah cetak utuh.
const maskKey = (k) => (k.length > 8 ? k.slice(0, 4) + '…' + k.slice(-4) : '****');
const SESSION_ROOT = process.env.SESSION_PATH || path.join(__dirname, 'sessions');
const META_FILE    = path.join(__dirname, 'sessions.json');
// URL webhook Laravel utk pesan masuk (chat ticketing / CS Online).
// Default diturunkan dari LARAVEL_URL. INBOUND_WEBHOOK_URL kosong ('') dianggap
// TIDAK diset (fallback ke LARAVEL_URL) — cegah footgun `??` yg biarkan '' mematikan inbound.
const INBOUND_URL  = (process.env.INBOUND_WEBHOOK_URL || '').trim()
    || (process.env.LARAVEL_URL ? process.env.LARAVEL_URL.replace(/\/$/, '') + '/webhook/wa-inbound' : '');

// ── Middleware ───────────────────────────────────────────────────────────────
app.use(cors());
app.use(express.json({ limit: '25mb' })); // muat base64 gambar (kirim/terima media)
const limiter = rateLimit({ windowMs: 60_000, max: 200, message: { error: 'Too many requests' } });
app.use(limiter);

function auth(req, res, next) {
    const key = req.headers['x-api-key'] || req.query.api_key || req.body?.api_key;
    if (key !== API_KEY) return res.status(401).json({ status: false, msg: 'Invalid API key' });
    next();
}

// ── Session Store ─────────────────────────────────────────────────────────────
// sessions[id] = { id, name, sock, status, qr, phone, createdAt }
const sessions = {};

function sessionList() {
    return Object.values(sessions).map(s => ({
        id        : s.id,
        name      : s.name,
        status    : s.status,
        phone     : s.phone ?? null,
        qr_ready  : !!s.qr,
        created_at: s.createdAt,
    }));
}

function saveMeta() {
    const meta = Object.values(sessions).map(s => ({ id: s.id, name: s.name, createdAt: s.createdAt }));
    fs.writeFileSync(META_FILE, JSON.stringify(meta, null, 2));
}

function normalizePhone(phone) {
    let p = String(phone).replace(/\D/g, '');
    if (p.startsWith('0')) p = '62' + p.slice(1);
    if (!p.startsWith('62')) p = '62' + p;
    return p + '@s.whatsapp.net';
}

// Tujuan bisa nomor HP (dinormalisasi) atau JID grup (…@g.us, dipakai apa adanya).
function isGroupJid(v) {
    return /^[0-9]+(-[0-9]+)?@g\.us$/.test(String(v || '').trim());
}
function toJid(target) {
    const t = String(target || '').trim();
    return isGroupJid(t) ? t : normalizePhone(t);
}

// ── Pemilihan sesi pengirim ────────────────────────────────────────────────────
// Sesi milik reseller (portal mitra, scan QR sendiri) berawalan "reseller-".
function isResellerSession(id) {
    return typeof id === 'string' && id.startsWith('reseller-');
}

// Pilih sesi untuk kirim/ambil grup. Aturan:
// - session_id diminta & connected → pakai sesi itu.
// - session_id reseller-* diminta tapi tidak connected → null (503), TANPA fallback
//   (jangan sampai pesan mitra terkirim dari nomor ISP / mitra lain).
// - selain itu fallback ke sesi pertama yang connected, tapi TIDAK PERNAH sesi reseller-*.
function pickSession(requestedId) {
    if (requestedId && sessions[requestedId]?.status === 'connected') return sessions[requestedId];
    if (isResellerSession(requestedId)) return null;
    return Object.values(sessions).find(s => s?.status === 'connected' && !isResellerSession(s.id)) || null;
}

// ── Forward pesan masuk ke Laravel (chat ticketing) ────────────────────────────
// Dipasang di setiap sock (createSession & restartSession). Hanya teks; skip grup,
// status, dan pesan keluar sendiri. Butuh Node >= 18 (global fetch).
function attachInbound(sock, id) {
    if (!INBOUND_URL) return;
    // Pesan masuk ke nomor reseller bukan untuk CS ISP → jangan diteruskan ke webhook Laravel.
    if (isResellerSession(id)) return;
    sock.ev.on('messages.upsert', async ({ messages, type }) => {
        if (type !== 'notify') return;
        for (const m of messages) {
            if (!m.message || m.key.fromMe) continue;
            const remote = m.key.remoteJid || '';
            if (remote.endsWith('@g.us') || remote === 'status@broadcast' || remote.endsWith('@newsletter')) continue;
            // WhatsApp privacy: remoteJid bisa berupa @lid (bukan nomor asli).
            // Nomor telepon sebenarnya ada di key.senderPn → utamakan itu.
            const pn  = m.key.senderPn || (remote.endsWith('@s.whatsapp.net') ? remote : '');
            const num = String(pn).split('@')[0].split(':')[0];
            if (!/^\d{7,15}$/.test(num)) continue; // bukan nomor telepon valid (lid/aneh) → skip

            // Deteksi gambar → download & kirim base64. Selain gambar: ambil teks saja.
            const img  = m.message.imageMessage;
            const text = m.message.conversation
                      ?? m.message.extendedTextMessage?.text
                      ?? img?.caption
                      ?? '';
            let media = null;
            if (img) {
                try {
                    const buf = await downloadMediaMessage(m, 'buffer', {}, { logger: pino({ level: 'silent' }), reuploadRequest: sock.updateMediaMessage });
                    media = { data: buf.toString('base64'), mime: img.mimetype || 'image/jpeg' };
                } catch (e) { console.error('[Inbound] download gambar gagal:', e.message); }
            }
            if (!text && !media) continue; // bukan teks & bukan gambar (audio/dll) → skip

            try {
                const resp = await fetch(INBOUND_URL, {
                    method : 'POST',
                    headers: { 'Content-Type': 'application/json', 'x-api-key': API_KEY },
                    body   : JSON.stringify({
                        session_id: id,
                        from      : num,
                        push_name : m.pushName || '',
                        message   : text,
                        type      : media ? 'image' : 'text',
                        media     : media,   // { data(base64), mime } | null
                        wa_id     : m.key.id,
                        timestamp : m.messageTimestamp || 0,
                    }),
                });
                // Surface kegagalan non-2xx (mis. URL/port salah, 302 login, 403) supaya
                // "pesan masuk tak muncul di app" mudah didiagnosa dari gateway.log.
                if (!resp.ok) {
                    console.error(`[Inbound] webhook HTTP ${resp.status} ke ${INBOUND_URL} (dari ${num}). Pastikan INBOUND_WEBHOOK_URL benar & app reachable.`);
                } else {
                    console.log(`[Inbound] diteruskan ke app (${num})`);
                }
            } catch (e) {
                console.error(`[Inbound] gagal kirim ke ${INBOUND_URL}: ${e.message}. Cek INBOUND_WEBHOOK_URL di wa-gateway/.env.`);
            }
        }
    });
}

// ── Buat / Start satu sesi ────────────────────────────────────────────────────
async function createSession(id, name) {
    if (sessions[id]) return sessions[id];

    const session = {
        id, name,
        sock      : null,
        status    : 'initializing',
        qr        : null,
        phone     : null,
        createdAt : new Date().toISOString(),
    };
    sessions[id] = session;
    saveMeta();

    const authDir = path.join(SESSION_ROOT, id);
    fs.mkdirSync(authDir, { recursive: true });

    const { state: authState, saveCreds } = await useMultiFileAuthState(authDir);
    const { version } = await fetchLatestBaileysVersion();

    const sock = makeWASocket({
        version,
        auth    : authState,
        logger  : pino({ level: 'silent' }),
        browser : ['ISP Billing', 'Chrome', '1.0.0'],
        markOnlineOnConnect: false,
        printQRInTerminal  : false,
    });

    session.sock = sock;
    sock.ev.on('creds.update', saveCreds);
    attachInbound(sock, id);

    sock.ev.on('connection.update', async (update) => {
        const { connection, lastDisconnect, qr } = update;

        if (qr) {
            session.status = 'qr';
            session.qr     = await qrcode.toDataURL(qr);
            qrTerminal.generate(qr, { small: true });
            console.log(`[${id}] QR siap — scan via /sessions/${id}/qr`);
        }

        if (connection === 'close') {
            const code         = lastDisconnect?.error?.output?.statusCode;
            const shouldReconn = code !== DisconnectReason.loggedOut;
            session.status = shouldReconn ? 'disconnected' : 'auth_failure';
            session.qr     = null;
            session.phone  = null;
            console.log(`[${id}] Terputus (${code}). ${shouldReconn ? 'Reconnect 5s...' : 'Logout.'}`);
            if (shouldReconn && sessions[id]) {
                setTimeout(() => restartSession(id), 5000);
            }
        }

        if (connection === 'open') {
            session.status     = 'connected';
            session.qr         = null;
            session.phone      = sock.user?.id?.split(':')[0] ?? null;
            session.connectedAt = new Date().toISOString();
            console.log(`[${id}] Terhubung sebagai ${session.phone}`);
        }
    });

    return session;
}

async function restartSession(id) {
    if (!sessions[id]) return;
    const { name } = sessions[id];
    try { await sessions[id].sock?.end?.(); } catch {}
    sessions[id].sock   = null;
    sessions[id].status = 'initializing';
    sessions[id].qr     = null;
    // Re-init with existing auth
    const authDir = path.join(SESSION_ROOT, id);
    const { state: authState, saveCreds } = await useMultiFileAuthState(authDir);
    const { version } = await fetchLatestBaileysVersion();
    const sock = makeWASocket({
        version, auth: authState,
        logger : pino({ level: 'silent' }),
        browser: ['ISP Billing', 'Chrome', '1.0.0'],
        markOnlineOnConnect: false,
        printQRInTerminal  : false,
    });
    sessions[id].sock = sock;
    sock.ev.on('creds.update', saveCreds);
    attachInbound(sock, id);
    sock.ev.on('connection.update', async (update) => {
        const { connection, lastDisconnect, qr } = update;
        if (qr) {
            sessions[id].status = 'qr';
            sessions[id].qr     = await qrcode.toDataURL(qr);
            qrTerminal.generate(qr, { small: true });
        }
        if (connection === 'close') {
            const code = lastDisconnect?.error?.output?.statusCode;
            sessions[id].status = code !== DisconnectReason.loggedOut ? 'disconnected' : 'auth_failure';
            sessions[id].qr = null; sessions[id].phone = null;
            if (code !== DisconnectReason.loggedOut && sessions[id]) setTimeout(() => restartSession(id), 5000);
        }
        if (connection === 'open') {
            sessions[id].status = 'connected';
            sessions[id].qr     = null;
            sessions[id].phone  = sock.user?.id?.split(':')[0] ?? null;
            console.log(`[${id}] Reconnected sebagai ${sessions[id].phone}`);
        }
    });
}

async function destroySession(id) {
    if (!sessions[id]) return;
    try { await sessions[id].sock?.logout?.(); } catch {}
    try { await sessions[id].sock?.end?.();    } catch {}
    delete sessions[id];
    saveMeta();
    // Hapus auth files
    const authDir = path.join(SESSION_ROOT, id);
    if (fs.existsSync(authDir)) fs.rmSync(authDir, { recursive: true, force: true });
}

// ── Load saved sessions on startup ───────────────────────────────────────────
async function loadSavedSessions() {
    if (!fs.existsSync(META_FILE)) return;
    try {
        const saved = JSON.parse(fs.readFileSync(META_FILE, 'utf8'));
        for (const s of saved) {
            console.log(`[Boot] Memuat sesi: ${s.id} (${s.name})`);
            await createSession(s.id, s.name);
        }
    } catch (e) { console.error('[Boot] Gagal load sessions:', e.message); }
}

// ── Routes ────────────────────────────────────────────────────────────────────

// Status no-auth (untuk auto-detect billing)
app.get('/status', (req, res) => {
    res.json({ status: 'ok', sessions: sessionList() });
});

// Config no-auth localhost only (untuk auto-detect API key)
app.get('/config', (req, res) => {
    const ip = req.ip || req.connection.remoteAddress || '';
    const isLocal = ['127.0.0.1','::1','::ffff:127.0.0.1'].includes(ip);
    if (!isLocal) return res.status(403).json({ status: false, msg: 'Forbidden' });
    res.json({ status: true, api_key: API_KEY, port: PORT });
});

// GET /sessions — list semua sesi
app.get('/sessions', auth, (req, res) => {
    res.json({ status: true, sessions: sessionList() });
});

// POST /sessions — buat sesi baru
app.post('/sessions', auth, async (req, res) => {
    const { session_id, name } = req.body;
    if (!session_id || !/^[a-zA-Z0-9_-]+$/.test(session_id))
        return res.status(400).json({ status: false, msg: 'session_id wajib diisi, hanya huruf/angka/strip.' });
    if (sessions[session_id])
        return res.status(409).json({ status: false, msg: 'Sesi sudah ada.' });
    const s = await createSession(session_id, name || session_id);
    res.json({ status: true, msg: 'Sesi dibuat.', session: { id: s.id, name: s.name, status: s.status } });
});

// DELETE /sessions/:id
app.delete('/sessions/:id', auth, async (req, res) => {
    if (!sessions[req.params.id]) return res.status(404).json({ status: false, msg: 'Sesi tidak ditemukan.' });
    await destroySession(req.params.id);
    res.json({ status: true, msg: 'Sesi dihapus.' });
});

// GET /sessions/:id/qr
app.get('/sessions/:id/qr', auth, (req, res) => {
    const s = sessions[req.params.id];
    if (!s) return res.status(404).json({ status: false, msg: 'Sesi tidak ditemukan.' });
    if (s.status === 'connected') return res.json({ status: false, msg: 'Sudah terhubung, tidak butuh QR.' });
    if (!s.qr) return res.json({ status: false, msg: 'QR belum siap, tunggu sebentar...' });
    res.json({ status: true, qr: s.qr });
});

// POST /sessions/:id/logout
app.post('/sessions/:id/logout', auth, async (req, res) => {
    const s = sessions[req.params.id];
    if (!s) return res.status(404).json({ status: false, msg: 'Sesi tidak ditemukan.' });
    try {
        await s.sock?.logout?.();
        s.status = 'disconnected'; s.phone = null; s.qr = null;
        res.json({ status: true, msg: 'Logout berhasil.' });
    } catch (e) { res.status(500).json({ status: false, msg: e.message }); }
});

// POST /sessions/:id/reconnect
app.post('/sessions/:id/reconnect', auth, async (req, res) => {
    if (!sessions[req.params.id]) return res.status(404).json({ status: false, msg: 'Sesi tidak ditemukan.' });
    await restartSession(req.params.id);
    res.json({ status: true, msg: 'Reconnect dimulai.' });
});

// POST /send-message (kompatibel dengan billing WhatsappService pgtwa)
app.post('/send-message', auth, async (req, res) => {
    // Terima: phone atau number (pgtwa kirim 'number')
    const phone     = req.body.phone || req.body.number;
    const message   = req.body.message;
    // Terima: session_id atau sender (pgtwa kirim 'sender' = sender_number)
    const sessionId = req.body.session_id || req.body.sender;

    if (!phone || !message) return res.status(400).json({ status: false, msg: 'phone/number dan message wajib diisi.' });

    // Cari sesi: prioritaskan session_id yang diminta, lalu sesi pertama yang connected
    // (non-reseller). Sesi reseller-* yang tak connected → 503 tanpa fallback.
    const activeSess = pickSession(sessionId);

    if (!activeSess) return res.status(503).json({ status: false, msg: 'Tidak ada sesi WhatsApp yang terhubung.' });

    const jid = toJid(phone);
    try {
        await activeSess.sock.sendMessage(jid, { text: message });
        console.log(`[Send] Terkirim ke ${jid} via sesi ${activeSess.id}`);
        res.json({ status: true, msg: 'Pesan terkirim.', success: true });
    } catch (e) {
        console.error(`[Send] Gagal ke ${jid}:`, e.message);
        res.status(500).json({ status: false, msg: e.message });
    }
});

// POST /api/send (alias — same handler). Body boleh sertakan session_id/sender
// untuk memilih sesi tertentu (fallback: sesi pertama yang connected, bukan reseller-*).
app.post('/api/send', auth, async (req, res) => {
    const phone   = req.body.phone || req.body.number;
    const message = req.body.message;
    const sessionId = req.body.session_id || req.body.sender;
    if (!phone || !message) return res.status(400).json({ success: false, error: 'phone and message are required' });
    const activeSess = pickSession(sessionId);
    if (!activeSess) return res.status(503).json({ success: false, error: 'WhatsApp not connected' });
    const jid = toJid(phone);
    try {
        await activeSess.sock.sendMessage(jid, { text: message });
        res.json({ success: true, phone: jid, session_id: activeSess.id });
    } catch (e) {
        res.status(500).json({ success: false, error: e.message });
    }
});

// POST /api/send-media — kirim gambar. Body: { phone, image(base64), caption?, session_id? }
app.post('/api/send-media', auth, async (req, res) => {
    const phone   = req.body.phone || req.body.number;
    const image   = req.body.image;   // base64 tanpa prefix data:
    const caption = req.body.caption || '';
    const sessionId = req.body.session_id || req.body.sender;
    if (!phone || !image) return res.status(400).json({ success: false, error: 'phone and image are required' });
    const activeSess = pickSession(sessionId);
    if (!activeSess) return res.status(503).json({ success: false, error: 'WhatsApp not connected' });
    const jid = toJid(phone);
    try {
        const buf = Buffer.from(image, 'base64');
        const sent = await activeSess.sock.sendMessage(jid, { image: buf, caption });
        res.json({ success: true, phone: jid, wa_id: sent?.key?.id ?? null });
    } catch (e) {
        console.error(`[SendMedia] Gagal ke ${jid}:`, e.message);
        res.status(500).json({ success: false, error: e.message });
    }
});

// POST /api/contacts — simpan nomor sebagai kontak di akun WA pengirim (Mode Aman Broadcast).
// Body: { session_id?, contacts:[{phone,name}] }. Best-effort: hanya bila versi Baileys
// menyediakan sock.addOrEditContact (app-state "contact action"); bila tidak →
// { success:true, saved:0, supported:false } (admin pakai unduhan .vcf sebagai cadangan).
app.post('/api/contacts', auth, async (req, res) => {
    const sessionId = req.body.session_id || req.body.sender;
    const list = Array.isArray(req.body.contacts) ? req.body.contacts.slice(0, 200) : [];
    const activeSess = pickSession(sessionId);
    if (!activeSess) return res.status(503).json({ success: false, error: 'WhatsApp not connected' });
    const sock = activeSess.sock;
    if (!sock || typeof sock.addOrEditContact !== 'function') {
        return res.json({ success: true, saved: 0, failed: 0, supported: false, session_id: activeSess.id });
    }
    let saved = 0, failed = 0;
    for (const c of list) {
        const phone = String(c?.phone || '').replace(/\D/g, '');
        const name  = String(c?.name || '').trim() || phone;
        if (!/^\d{7,15}$/.test(phone)) { failed++; continue; }
        try {
            await sock.addOrEditContact(toJid(phone), {
                fullName : name,
                firstName: name.split(' ')[0],
                saveOnPrimaryAddressbook: true,
            });
            saved++;
        } catch (e) {
            failed++;
            console.error(`[Contacts] gagal simpan ${phone}:`, e.message);
        }
    }
    res.json({ success: true, saved, failed, supported: true, session_id: activeSess.id });
});

// GET /api/groups — daftar grup yang diikuti nomor sesi. Query: session_id? (fallback:
// sesi pertama yang connected). Return: { success, session_id, groups:[{id,name,participants}] }
app.get('/api/groups', auth, async (req, res) => {
    const sessionId = req.query.session_id || req.query.sender;
    const activeSess = pickSession(sessionId);
    if (!activeSess) return res.status(503).json({ success: false, error: 'WhatsApp not connected' });
    try {
        const all = await activeSess.sock.groupFetchAllParticipating();
        const groups = Object.values(all || {}).map(g => ({
            id: g.id,
            name: g.subject || g.id,
            participants: Array.isArray(g.participants) ? g.participants.length : (g.size || 0),
        })).sort((a, b) => String(a.name).localeCompare(String(b.name)));
        res.json({ success: true, session_id: activeSess.id, groups });
    } catch (e) {
        console.error(`[Groups] Gagal ambil grup sesi ${activeSess.id}:`, e.message);
        res.status(500).json({ success: false, error: e.message });
    }
});

// ── Legacy single-session API (backward compat untuk Laravel admin & reseller) ──
// Laravel WhatsappController & ResellerPortalController memanggil endpoint legacy
// /api/status, /api/qr, /api/logout, /api/restart yang mengasumsikan single-session.
// Endpoint di bawah ini auto-bridge ke sesi "default" agar kedua portal tetap berfungsi
// tanpa perlu refactor Laravel. Sesi "default" auto-created saat /api/qr atau /api/status
// dipanggil pertama kali.
const DEFAULT_SESSION_ID = 'default';

async function ensureDefaultSession() {
    if (!sessions[DEFAULT_SESSION_ID]) {
        console.log(`[Legacy API] Auto-create sesi "${DEFAULT_SESSION_ID}"`);
        await createSession(DEFAULT_SESSION_ID, 'Default Session');
    }
    return sessions[DEFAULT_SESSION_ID];
}

// GET /api/status — return status sesi default
app.get('/api/status', auth, async (req, res) => {
    const s = await ensureDefaultSession();
    // Laravel mengharapkan field "status" dengan nilai: connected/ready/qr/qr_code/disconnected/initializing/error
    res.json({
        status: s.status,
        phone: s.phone ?? null,
        connected: s.status === 'connected',
    });
});

// GET /api/qr — return QR sesi default
// Format: ?format=image → PNG mentah; default → JSON { qr: "data:image/png;base64,..." }
app.get('/api/qr', auth, async (req, res) => {
    const s = await ensureDefaultSession();
    const wantImage = req.query.format === 'image';

    if (s.status === 'connected') {
        if (wantImage) return res.status(404).send('Already connected');
        return res.json({ status: false, msg: 'Sudah terhubung, tidak butuh QR.', connected: true });
    }
    if (!s.qr) {
        if (wantImage) return res.status(503).send('QR not ready');
        return res.json({ status: false, msg: 'QR belum siap, tunggu sebentar...', qr: null });
    }
    if (wantImage) {
        // s.qr berformat "data:image/png;base64,..." — decode jadi PNG mentah
        const b64 = s.qr.replace(/^data:image\/\w+;base64,/, '');
        const buf = Buffer.from(b64, 'base64');
        res.set('Content-Type', 'image/png');
        res.set('Cache-Control', 'no-store, no-cache, must-revalidate');
        return res.send(buf);
    }
    res.json({ status: true, qr: s.qr });
});

// POST /api/logout — logout sesi default
app.post('/api/logout', auth, async (req, res) => {
    const s = sessions[DEFAULT_SESSION_ID];
    if (!s) return res.json({ status: true, msg: 'Tidak ada sesi default.' });
    try {
        await s.sock?.logout?.();
        s.status = 'disconnected'; s.phone = null; s.qr = null;
        res.json({ status: true, msg: 'Logout berhasil.' });
    } catch (e) {
        res.status(500).json({ status: false, msg: e.message });
    }
});

// POST /api/restart — restart sesi default
app.post('/api/restart', auth, async (req, res) => {
    if (!sessions[DEFAULT_SESSION_ID]) {
        await ensureDefaultSession();
        return res.json({ status: true, msg: 'Sesi default dibuat.' });
    }
    await restartSession(DEFAULT_SESSION_ID);
    res.json({ status: true, msg: 'Restart dimulai.' });
});

// Dashboard HTML — wajib API key (bisa ?api_key= dari browser). Dulu terbuka & menampilkan API key.
app.get('/', auth, (req, res) => {
    const rows = sessionList().map(s => `
        <tr>
            <td style="padding:10px 12px;font-weight:600">${s.id}</td>
            <td style="padding:10px 12px">${s.name}</td>
            <td style="padding:10px 12px">${s.phone ?? '-'}</td>
            <td style="padding:10px 12px">
                <span style="padding:3px 10px;border-radius:20px;font-size:12px;font-weight:600;
                    background:${s.status==='connected'?'#dcfce7':s.status==='qr'?'#fef9c3':'#fee2e2'};
                    color:${s.status==='connected'?'#16a34a':s.status==='qr'?'#ca8a04':'#dc2626'}">
                    ${s.status}</span>
            </td>
            <td style="padding:10px 12px">
                ${s.qr_ready ? `<a href="/sessions/${s.id}/qr-page?api_key=${encodeURIComponent(API_KEY)}" style="color:#2563eb;text-decoration:none;font-size:12px">📷 Scan QR</a>` : ''}
            </td>
        </tr>`).join('');

    res.send(`<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">
<meta http-equiv="refresh" content="10">
<title>WA Gateway</title>
<style>body{font-family:system-ui,sans-serif;padding:32px;background:#f8fafc}
table{width:100%;border-collapse:collapse;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 1px 4px #0001}
th{background:#f1f5f9;padding:10px 12px;text-align:left;font-size:13px;color:#64748b}
tr:hover{background:#f8fafc}h2{margin-bottom:16px}code{background:#f1f5f9;padding:2px 6px;border-radius:4px;font-size:12px}</style>
</head><body>
<h2>WA Gateway — Multi Device (Baileys)</h2>
<p style="color:#64748b;margin-bottom:16px">API Key: <code>${maskKey(API_KEY)}</code> &nbsp;|&nbsp; Port: ${PORT} &nbsp;|&nbsp; Sesi aktif: ${sessionList().filter(s=>s.status==='connected').length}</p>
<table><thead><tr><th>ID</th><th>Nama</th><th>Nomor</th><th>Status</th><th>QR</th></tr></thead>
<tbody>${rows || '<tr><td colspan="5" style="padding:20px;text-align:center;color:#94a3b8">Belum ada sesi.</td></tr>'}</tbody>
</table></body></html>`);
});

// QR Page per sesi — wajib API key (QR pairing = akses penuh ke akun WA).
app.get('/sessions/:id/qr-page', auth, (req, res) => {
    const s = sessions[req.params.id];
    if (!s) return res.status(404).send('Sesi tidak ditemukan.');
    res.send(`<!DOCTYPE html><html><head><meta charset="UTF-8"><meta http-equiv="refresh" content="8">
<title>QR - ${s.id}</title></head><body style="font-family:sans-serif;text-align:center;padding:40px;background:#f8fafc">
<h2>Scan QR — ${s.name}</h2>
${s.qr ? `<img src="${s.qr}" style="max-width:260px;border:2px solid #e2e8f0;border-radius:12px;padding:12px;background:#fff">
<p style="margin-top:12px;color:#64748b">Buka WhatsApp → Menu → Perangkat Tertaut → Tautkan Perangkat</p>` :
`<p style="color:${s.status==='connected'?'#16a34a':'#dc2626'}">${s.status==='connected'?'✅ Sudah terhubung':'⏳ QR belum siap, tunggu...'}</p>`}
</body></html>`);
});

// ── Start ─────────────────────────────────────────────────────────────────────
fs.mkdirSync(SESSION_ROOT, { recursive: true });

loadSavedSessions().then(() => {
    app.listen(PORT, () => {
        console.log(`[SERVER] WA Gateway (Baileys) running at http://localhost:${PORT}`);
        console.log(`[SERVER] API Key: ${maskKey(API_KEY)}`);
        console.log(`[SERVER] Inbound (pesan masuk) diteruskan ke: ${INBOUND_URL || '(NONAKTIF — set INBOUND_WEBHOOK_URL di .env)'}`);
    });
});

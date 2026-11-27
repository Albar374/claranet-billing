@extends('layouts.app')
@section('title', 'WhatsApp Gateway')
@section('breadcrumb')
<span class="text-gray-400"><i class="fab fa-whatsapp mr-1"></i> WhatsApp</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">WhatsApp Gateway</h1>
            <p class="text-gray-500 text-sm mt-1">Gateway Node.js lokal + kelola pengiriman pesan</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('whatsapp.logs') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-list"></i> Log Pesan
            </a>
            <a href="{{ route('whatsapp.templates') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-file-alt"></i> Template
            </a>
            <a href="{{ route('whatsapp.create') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                <i class="fas fa-plus"></i> Tambah Gateway
            </a>
        </div>
    </div>

    {{-- ═══ MODE AMAN BROADCAST ══════════════════════════════════════════════ --}}
    @include('whatsapp.partials.safe-mode-card')

    {{-- ═══ PERANGKAT WA LOKAL ═══════════════════════════════════════════════ --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden" id="wa-devices-panel">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 bg-green-100 rounded-xl flex items-center justify-center">
                    <i class="fab fa-whatsapp text-green-600"></i>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-800 text-sm">Perangkat WA Lokal</h3>
                    {{-- Server status line --}}
                    <div class="flex items-center gap-2 mt-0.5 flex-wrap">
                        <div id="server-status-line" class="flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-gray-300 animate-pulse" id="srv-dot"></span>
                            <span class="text-xs text-gray-400" id="srv-label">Mendeteksi server...</span>
                        </div>
                        <button onclick="toggleManualUrl()" id="btn-manual-url"
                            class="hidden text-xs text-blue-500 hover:underline">Atur manual</button>
                    </div>
                    {{-- Form manual URL (hidden by default) --}}
                    <div id="manual-url-form" class="hidden mt-2 flex gap-2 flex-wrap items-center">
                        <input type="url" id="manual-url-input" placeholder="http://ip-vps:3001"
                            value="{{ setting('wa_gateway_url','') }}"
                            class="border border-gray-200 rounded-lg px-2 py-1 text-xs w-48 focus:outline-none focus:ring-1 focus:ring-blue-400">
                        <input type="text" id="manual-key-input" placeholder="API Key"
                            value="{{ setting('wa_gateway_key','') }}"
                            class="border border-gray-200 rounded-lg px-2 py-1 text-xs w-40 focus:outline-none focus:ring-1 focus:ring-blue-400">
                        <button onclick="saveManualUrl()"
                            class="text-xs px-2 py-1 bg-blue-600 text-white rounded-lg hover:bg-blue-700">Simpan</button>
                    </div>
                </div>
            </div>
            <button onclick="openAddDevice()"
                class="inline-flex items-center gap-2 px-3 py-2 bg-green-600 text-white text-xs font-semibold rounded-lg hover:bg-green-700 transition-colors">
                <i class="fas fa-plus"></i> Tambah Perangkat
            </button>
        </div>

        {{-- Device list --}}
        <div id="device-list" class="divide-y divide-gray-50">
            <div class="px-6 py-8 text-center text-gray-400 text-sm" id="device-loading">
                <i class="fas fa-spinner fa-spin mr-2"></i> Memuat perangkat...
            </div>
        </div>
    </div>

    {{-- Modal tambah perangkat --}}
    <div id="modal-add-device" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm mx-4 p-6">
            <h3 class="font-bold text-gray-800 mb-4">Tambah Perangkat WhatsApp</h3>
            <div class="space-y-3">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">ID Perangkat</label>
                    <input type="text" id="input-session-id" placeholder="contoh: hp-admin" maxlength="40"
                        class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                    <p class="text-xs text-gray-400 mt-1">Hanya huruf, angka, strip. Tidak bisa diubah.</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nama Perangkat</label>
                    <input type="text" id="input-device-name" placeholder="contoh: HP Admin 1" maxlength="80"
                        class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                </div>
                <p class="text-xs text-red-500 hidden" id="add-device-error"></p>
            </div>
            <div class="flex gap-2 mt-5">
                <button onclick="closeAddDevice()" class="flex-1 px-4 py-2 border border-gray-200 text-gray-600 text-sm rounded-lg hover:bg-gray-50">Batal</button>
                <button onclick="submitAddDevice()" id="btn-add-device"
                    class="flex-1 px-4 py-2 bg-green-600 text-white text-sm font-semibold rounded-lg hover:bg-green-700">Tambah</button>
            </div>
        </div>
    </div>

    {{-- Modal QR --}}
    <div id="modal-qr" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm mx-4 p-6 text-center">
            <h3 class="font-bold text-gray-800 mb-1" id="qr-modal-title">Scan QR Code</h3>
            <p class="text-xs text-gray-400 mb-4">Buka WhatsApp → Menu → Perangkat Tertaut → Tautkan Perangkat</p>
            <div id="qr-img-wrap" class="flex justify-center mb-4">
                <div class="w-56 h-56 bg-gray-100 rounded-xl flex items-center justify-center" id="qr-placeholder">
                    <i class="fas fa-spinner fa-spin text-gray-400 text-2xl"></i>
                </div>
            </div>
            <p class="text-xs text-gray-400 mb-4" id="qr-hint">Menunggu QR...</p>
            <button onclick="closeQr()" class="px-6 py-2 border border-gray-200 text-gray-600 text-sm rounded-lg hover:bg-gray-50">Tutup</button>
        </div>
    </div>

    <script>
    // ── Device management JS ──────────────────────────────────────────────────
    let qrPollTimer = null;
    let devPollTimer = null;

    function detectServer() {
        const dot    = document.getElementById('srv-dot');
        const label  = document.getElementById('srv-label');
        const btnM   = document.getElementById('btn-manual-url');
        dot.className   = 'w-2 h-2 rounded-full bg-gray-300 animate-pulse';
        label.className = 'text-xs text-gray-400';
        label.textContent = 'Mendeteksi...';

        fetch('{{ route("whatsapp.wa-server-detect") }}')
            .then(r => r.json())
            .then(d => {
                if (d.online && d.key_ok) {
                    dot.className   = 'w-2 h-2 rounded-full bg-green-500 animate-pulse';
                    label.className = 'text-xs text-green-600 font-medium';
                    label.textContent = 'Online — ' + d.url;
                    btnM.classList.add('hidden');
                } else if (d.online) {
                    dot.className   = 'w-2 h-2 rounded-full bg-yellow-400 animate-pulse';
                    label.className = 'text-xs text-yellow-600 font-medium';
                    label.textContent = 'Server ditemukan, API key tidak cocok (' + d.url + ')';
                    btnM.classList.remove('hidden');
                } else {
                    dot.className   = 'w-2 h-2 rounded-full bg-red-400';
                    label.className = 'text-xs text-red-500';
                    label.textContent = 'Offline';
                    btnM.classList.remove('hidden');
                }
            })
            .catch(() => {
                dot.className   = 'w-2 h-2 rounded-full bg-gray-300';
                label.textContent = 'Tidak dapat mendeteksi';
                btnM.classList.remove('hidden');
            });
    }

    function toggleManualUrl() {
        document.getElementById('manual-url-form').classList.toggle('hidden');
    }

    function saveManualUrl() {
        const url = document.getElementById('manual-url-input').value.trim();
        const key = document.getElementById('manual-key-input').value.trim();
        if (!url || !key) { alert('URL dan API Key wajib diisi.'); return; }
        fetch('{{ route("whatsapp.wa-server-save") }}', {
            method : 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            body   : JSON.stringify({ url, key }),
        })
        .then(r => r.json())
        .then(d => {
            if (d.status) {
                document.getElementById('manual-url-form').classList.add('hidden');
                detectServer();
            } else {
                alert(d.msg || 'Gagal menyimpan.');
            }
        });
    }

    function loadDevices() {
        fetch('{{ route("whatsapp.wa-devices") }}')
            .then(r => r.json())
            .then(data => {
                const list = document.getElementById('device-list');
                const sessions = data.sessions ?? [];
                if (!sessions.length) {
                    list.innerHTML = `<div class="px-6 py-8 text-center text-gray-400 text-sm">
                        <i class="fab fa-whatsapp text-3xl mb-2 block text-gray-300"></i>
                        Belum ada perangkat. Klik <b>Tambah Perangkat</b> untuk mulai.
                    </div>`;
                    return;
                }
                list.innerHTML = sessions.map(s => deviceRow(s)).join('');
            })
            .catch(() => {
                document.getElementById('device-list').innerHTML = `<div class="px-6 py-6 text-center text-red-400 text-sm">
                    <i class="fas fa-exclamation-triangle mr-1"></i> Gateway offline. Pastikan server wa-gateway berjalan.
                </div>`;
            });
    }

    function deviceRow(s) {
        const statusMap = {
            connected    : ['bg-green-100 text-green-700', 'Terhubung'],
            qr           : ['bg-yellow-100 text-yellow-700', 'Menunggu Scan QR'],
            initializing : ['bg-blue-100 text-blue-700', 'Menginisialisasi'],
            authenticated: ['bg-blue-100 text-blue-700', 'Autentikasi'],
            disconnected : ['bg-red-100 text-red-700', 'Terputus'],
            error        : ['bg-red-100 text-red-700', 'Error'],
        };
        const [cls, label] = statusMap[s.status] ?? ['bg-gray-100 text-gray-600', s.status];
        const phone = s.phone ? `<span class="text-xs text-gray-400">${s.phone}</span>` : '';
        return `
        <div class="flex items-center justify-between px-6 py-3 hover:bg-gray-50">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 bg-green-50 rounded-lg flex items-center justify-center">
                    <i class="fab fa-whatsapp text-green-500 text-sm"></i>
                </div>
                <div>
                    <div class="text-sm font-medium text-gray-800">${s.name}</div>
                    <div class="flex items-center gap-2 mt-0.5">${phone}<span class="text-xs text-gray-300">#${s.id}</span></div>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-xs font-semibold px-2.5 py-1 rounded-full ${cls}">${label}</span>
                ${s.qr_ready ? `<button onclick="showQr('${s.id}','${s.name}')" class="text-xs px-3 py-1.5 bg-yellow-500 text-white rounded-lg hover:bg-yellow-600 font-medium">Scan QR</button>` : ''}
                ${s.status === 'connected' ? `<button onclick="logoutDevice('${s.id}')" class="text-xs px-3 py-1.5 bg-orange-100 text-orange-700 rounded-lg hover:bg-orange-200 font-medium">Logout</button>` : ''}
                ${s.status === 'disconnected' || s.status === 'error' ? `<button onclick="reconnectDevice('${s.id}')" class="text-xs px-3 py-1.5 bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200 font-medium">Reconnect</button>` : ''}
                <button onclick="deleteDevice('${s.id}','${s.name}')" class="text-xs px-3 py-1.5 bg-red-100 text-red-600 rounded-lg hover:bg-red-200 font-medium">Hapus</button>
            </div>
        </div>`;
    }

    function openAddDevice() {
        document.getElementById('modal-add-device').classList.remove('hidden');
        document.getElementById('input-session-id').focus();
    }

    function closeAddDevice() {
        document.getElementById('modal-add-device').classList.add('hidden');
        document.getElementById('add-device-error').classList.add('hidden');
    }

    function submitAddDevice() {
        const sessionId = document.getElementById('input-session-id').value.trim();
        const name      = document.getElementById('input-device-name').value.trim();
        const errEl     = document.getElementById('add-device-error');
        const btn       = document.getElementById('btn-add-device');

        if (!sessionId || !name) { errEl.textContent = 'ID dan Nama wajib diisi.'; errEl.classList.remove('hidden'); return; }
        if (!/^[a-zA-Z0-9_-]+$/.test(sessionId)) { errEl.textContent = 'ID hanya boleh huruf, angka, strip.'; errEl.classList.remove('hidden'); return; }

        btn.disabled = true; btn.textContent = 'Memproses...';
        fetch('{{ route("whatsapp.wa-devices.create") }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            body: JSON.stringify({ session_id: sessionId, name }),
        })
        .then(r => r.json())
        .then(d => {
            if (d.status) { closeAddDevice(); loadDevices(); }
            else { errEl.textContent = d.msg ?? 'Gagal.'; errEl.classList.remove('hidden'); }
        })
        .catch(() => { errEl.textContent = 'Gagal terhubung ke gateway.'; errEl.classList.remove('hidden'); })
        .finally(() => { btn.disabled = false; btn.textContent = 'Tambah'; });
    }

    function deleteDevice(id, name) {
        if (!confirm(`Hapus perangkat "${name}"? Sesi akan dihapus permanen.`)) return;
        // Pakai POST + method spoofing (_method=DELETE) — lebih andal daripada HTTP
        // DELETE murni yang sering DIBLOKIR proxy/WAF sebagian hosting (itu sebabnya
        // tombol Hapus tak bekerja padahal GET/POST lain jalan). Route DELETE tetap match.
        const fd = new FormData();
        fd.append('_method', 'DELETE');
        fd.append('_token', '{{ csrf_token() }}');
        fetch(`{{ url('whatsapp/wa-devices') }}/${id}`, { method: 'POST', body: fd })
            .then(r => r.ok ? r.json() : Promise.reject(new Error('HTTP ' + r.status)))
            .then(d => {
                if (d && d.status === false) alert('Gagal: ' + (d.msg || 'tidak diketahui'));
                loadDevices();
            })
            .catch(e => { alert('Gagal menghapus: ' + e.message); loadDevices(); });
    }

    function logoutDevice(id) {
        if (!confirm('Logout perangkat ini dari WhatsApp?')) return;
        fetch(`{{ url('whatsapp/wa-devices') }}/${id}/logout`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        }).then(() => loadDevices());
    }

    function reconnectDevice(id) {
        fetch(`{{ url('whatsapp/wa-devices') }}/${id}/reconnect`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        }).then(() => { setTimeout(loadDevices, 2000); });
    }

    // Scan ulang dari daftar "Gateway Terdaftar" saat gateway offline.
    // DULU cuma reconnect → kalau sesi hilang di server (mis. server restart) QR tak
    // pernah muncul. Sekarang (RE)CREATE sesi via endpoint yang SAMA dengan tambah
    // gateway baru (idempotent) supaya QR pasti digenerate, lalu buka modal QR.
    function rescanDevice(id, name) {
        if (!id) { alert('Sesi gateway tidak dikenali. Buka panel perangkat di atas.'); return; }
        showQr(id, name);   // buka modal QR (loading) segera
        fetch('{{ route("whatsapp.wa-devices.create") }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            body: JSON.stringify({ session_id: String(id), name: name || String(id) }),
        }).then(r => r.json()).catch(() => ({})).finally(() => {
            // poll QR setelah sesi siap (showQr sudah polling; retrigger biar cepat)
            setTimeout(() => { if (_qrSessionId === id) pollQr(id); }, 700);
        });
    }

    let _qrSessionId = null;
    function showQr(id, name) {
        _qrSessionId = id;
        document.getElementById('qr-modal-title').textContent = 'Scan QR — ' + name;
        document.getElementById('modal-qr').classList.remove('hidden');
        pollQr(id);
    }

    function pollQr(id) {
        clearInterval(qrPollTimer);
        fetchQr(id);
        qrPollTimer = setInterval(() => fetchQr(id), 8000);
    }

    function fetchQr(id) {
        fetch(`{{ url('whatsapp/wa-devices') }}/${id}/qr`)
            .then(r => r.json())
            .then(d => {
                const wrap = document.getElementById('qr-img-wrap');
                const hint = document.getElementById('qr-hint');
                if (d.status && d.qr) {
                    wrap.innerHTML = `<img src="${d.qr}" class="w-56 h-56 rounded-xl border-2 border-yellow-400"/>`;
                    hint.textContent = 'Scan QR di atas dengan WhatsApp Anda';
                } else if (d.msg?.includes('Sudah terhubung')) {
                    clearInterval(qrPollTimer);
                    wrap.innerHTML = `<div class="w-56 h-56 bg-green-50 rounded-xl flex flex-col items-center justify-center gap-3">
                        <i class="fas fa-check-circle text-green-500 text-4xl"></i>
                        <span class="text-green-600 font-semibold">Terhubung!</span></div>`;
                    hint.textContent = 'Perangkat berhasil terhubung';
                    setTimeout(() => {
                        fetch(`{{ url('whatsapp/wa-devices') }}/${_qrSessionId}/sync`, {
                            method : 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                            body   : JSON.stringify({ phone: d.phone ?? null }),
                        }).finally(() => { location.reload(); });
                    }, 2000);
                } else {
                    hint.textContent = 'Menunggu QR... ' + (d.msg ?? '');
                }
            });
    }

    function closeQr() {
        clearInterval(qrPollTimer);
        _qrSessionId = null;
        document.getElementById('modal-qr').classList.add('hidden');
        document.getElementById('qr-img-wrap').innerHTML = `<div class="w-56 h-56 bg-gray-100 rounded-xl flex items-center justify-center"><i class="fas fa-spinner fa-spin text-gray-400 text-2xl"></i></div>`;
    }

    // Deteksi server lokal saat load
    detectServer();

    // Auto-reload device list setiap 10 detik
    loadDevices();
    devPollTimer = setInterval(loadDevices, 10000);
    </script>

    @php
        $waStatus  = is_array($localStatus) ? ($localStatus['status'] ?? 'offline') : 'offline';
        $waPhone   = is_array($localStatus) ? ($localStatus['phone'] ?? null) : null;
        $isReady   = $waStatus === 'ready';
        $isOffline = in_array($waStatus, ['offline', 'error', '']);
        $isLoading = in_array($waStatus, ['initializing', 'loading', 'authenticated']);
        $isQR      = $waStatus === 'qr';
        $statusLabel = match($waStatus) {
            'ready'         => 'Terhubung',
            'qr'            => 'Menunggu Scan QR',
            'authenticated' => 'Autentikasi...',
            'initializing'  => 'Inisialisasi...',
            'loading'       => 'Loading...',
            'disconnected'  => 'Terputus',
            'auth_failure'  => 'Auth Gagal',
            default         => ucfirst($waStatus),
        };
    @endphp

    {{-- local gateway panel hidden --}}
    <div class="hidden">
        <div class="flex items-center justify-between flex-wrap gap-3 mb-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl flex items-center justify-center {{ $isReady ? 'bg-green-100' : ($isOffline ? 'bg-red-100' : ($isLoading ? 'bg-blue-100' : 'bg-yellow-100')) }}">
                    <i class="{{ $isLoading ? 'fas fa-spinner fa-spin' : 'fab fa-whatsapp' }} text-lg {{ $isReady ? 'text-green-600' : ($isOffline ? 'text-red-600' : ($isLoading ? 'text-blue-500' : 'text-yellow-600')) }}"></i>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-800">Gateway Lokal (Node.js)</h3>
                    <p class="text-xs text-gray-500">http://localhost:3001 &mdash; whatsapp-web.js</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                {{-- Status badge --}}
                @if($isReady)
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-green-100 text-green-700 text-xs font-semibold rounded-full">
                    <span class="w-2 h-2 bg-green-500 rounded-full animate-pulse"></span> Terhubung
                </span>
                @elseif($isQR)
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-yellow-100 text-yellow-700 text-xs font-semibold rounded-full">
                    <span class="w-2 h-2 bg-yellow-500 rounded-full animate-pulse"></span> Menunggu Scan QR
                </span>
                @elseif($isOffline)
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-100 text-red-700 text-xs font-semibold rounded-full">
                    <span class="w-2 h-2 bg-red-500 rounded-full"></span> Server Offline
                </span>
                @elseif($isLoading)
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-100 text-blue-700 text-xs font-semibold rounded-full">
                    <i class="fas fa-spinner fa-spin text-xs"></i> {{ $statusLabel }}
                </span>
                @elseif($waStatus === 'auth_failure' || $waStatus === 'disconnected')
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-100 text-red-700 text-xs font-semibold rounded-full">
                    <span class="w-2 h-2 bg-red-500 rounded-full"></span> {{ $statusLabel }}
                </span>
                @else
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-xs font-semibold rounded-full">
                    <span class="w-2 h-2 bg-gray-400 rounded-full animate-pulse"></span> {{ $statusLabel }}
                </span>
                @endif

                {{-- Actions --}}
                @if(!$isOffline || $isLoading)
                <form method="POST" action="{{ route('whatsapp.local-setup') }}" class="inline">
                    @csrf <input type="hidden" name="action" value="register">
                    <button type="submit" class="text-xs px-3 py-1.5 bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100 transition-colors" title="Daftarkan sebagai gateway default">
                        <i class="fas fa-plug mr-1"></i> Jadikan Default
                    </button>
                </form>
                @if($isReady)
                <form method="POST" action="{{ route('whatsapp.local-setup') }}" class="inline" onsubmit="return confirm('Logout dari WhatsApp?')">
                    @csrf <input type="hidden" name="action" value="logout">
                    <button type="submit" class="text-xs px-3 py-1.5 bg-red-50 text-red-700 rounded-lg hover:bg-red-100 transition-colors">
                        <i class="fas fa-sign-out-alt mr-1"></i> Logout WA
                    </button>
                </form>
                @endif
                <form method="POST" action="{{ route('whatsapp.local-setup') }}" class="inline">
                    @csrf <input type="hidden" name="action" value="restart">
                    <button type="submit" class="text-xs px-3 py-1.5 bg-gray-50 text-gray-700 rounded-lg hover:bg-gray-100 transition-colors">
                        <i class="fas fa-redo mr-1"></i> Restart
                    </button>
                </form>
                @endif

                {{-- Open Dashboard --}}
                <a href="http://localhost:3001" target="_blank" class="text-xs px-3 py-1.5 bg-gray-800 text-white rounded-lg hover:bg-gray-700 transition-colors">
                    <i class="fas fa-external-link-alt mr-1"></i> Dashboard
                </a>
            </div>
        </div>

        @if($isLoading)
        {{-- Initializing --}}
        <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 flex items-center gap-3">
            <i class="fas fa-spinner fa-spin text-blue-500 text-xl"></i>
            <div>
                <p class="text-sm font-medium text-blue-700">{{ $statusLabel }} — Gateway sedang memulai</p>
                <p class="text-xs text-blue-500 mt-0.5">Halaman akan otomatis refresh saat QR siap. Harap tunggu ~30 detik...</p>
            </div>
        </div>

        @elseif($waStatus === 'auth_failure' || $waStatus === 'disconnected')
        {{-- Auth failure / disconnected --}}
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 flex items-center gap-3">
            <i class="fas fa-exclamation-triangle text-red-500 text-xl"></i>
            <div>
                <p class="text-sm font-medium text-red-700">{{ $statusLabel }} — WhatsApp terputus</p>
                <p class="text-xs text-red-500 mt-0.5">Klik tombol Restart untuk menghubungkan ulang.</p>
            </div>
        </div>

        @elseif($isOffline)
        {{-- Offline - show setup instructions --}}
        <div class="bg-red-50 border border-red-200 rounded-xl p-4">
            <p class="text-sm font-medium text-red-700 mb-2"><i class="fas fa-exclamation-circle mr-1"></i> Server Gateway tidak berjalan</p>
            <p class="text-xs text-gray-600 mb-3">Jalankan Node.js gateway dengan perintah berikut di terminal:</p>
            <div class="bg-gray-900 rounded-lg p-3 font-mono text-xs text-green-400 space-y-1">
                <div><span class="text-gray-500">$</span> cd {{ str_replace('\\', '/', base_path()) }}/wa-gateway</div>
                <div><span class="text-gray-500">$</span> node server.js</div>
            </div>
            <p class="text-xs text-gray-500 mt-2">Setelah berjalan, refresh halaman ini dan scan QR Code yang muncul.</p>
        </div>

        @elseif($isQR)
        {{-- Show QR inline --}}
        <div class="flex flex-col md:flex-row items-center gap-6 bg-yellow-50 border border-yellow-200 rounded-xl p-5">
            <div class="flex-shrink-0 text-center">
                <div class="bg-white rounded-2xl p-3 shadow-md inline-block relative" style="width:220px;height:220px">
                    @if(!$qrDataUrl)
                    <div id="qr-placeholder" class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-gray-400 rounded-2xl bg-white">
                        <i class="fas fa-spinner fa-spin text-3xl text-yellow-400"></i>
                        <p class="text-xs">Memuat QR...</p>
                    </div>
                    @endif
                    <img id="qr-image"
                         alt="QR Code WhatsApp"
                         class="w-full h-full object-contain rounded-xl"
                         @if($qrDataUrl) src="{{ $qrDataUrl }}" @else style="display:none" @endif>
                </div>
                <p class="text-xs text-yellow-700 mt-2 font-medium" id="qr-timer">Memuat QR code...</p>
            </div>
            <div class="flex-1">
                <h4 class="font-semibold text-yellow-800 text-lg mb-3"><i class="fas fa-qrcode mr-1.5"></i> Scan QR Code dengan WhatsApp</h4>
                <ol class="text-sm text-gray-700 space-y-2 list-decimal list-inside">
                    <li>Buka <strong>WhatsApp</strong> di HP Anda</li>
                    <li>Ketuk <strong>Menu (⋮)</strong> atau <strong>Pengaturan ⚙️</strong></li>
                    <li>Pilih <strong>Perangkat Tertaut</strong></li>
                    <li>Ketuk <strong>Tautkan Perangkat</strong></li>
                    <li>Arahkan kamera ke QR di sebelah kiri</li>
                </ol>
                <div class="mt-4 p-3 bg-yellow-100 rounded-xl">
                    <p class="text-xs text-yellow-800"><i class="fas fa-info-circle mr-1"></i> Halaman akan otomatis update saat WhatsApp berhasil terhubung.</p>
                </div>
            </div>
        </div>

        @elseif($isReady)
        {{-- Connected info --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <div class="bg-green-50 rounded-xl p-3 text-center">
                <i class="fas fa-phone text-green-500 mb-1"></i>
                <p class="text-xs text-gray-500">Nomor Aktif</p>
                <p class="text-sm font-bold text-gray-800">+{{ $waPhone }}</p>
            </div>
            <div class="bg-blue-50 rounded-xl p-3 text-center">
                <p class="text-xs text-gray-500 mb-1">Terkirim (gateway)</p>
                <p class="text-lg font-bold text-blue-700">{{ $localStatus['messagesSent'] ?? 0 }}</p>
            </div>
            <div class="bg-red-50 rounded-xl p-3 text-center">
                <p class="text-xs text-gray-500 mb-1">Gagal (gateway)</p>
                <p class="text-lg font-bold text-red-700">{{ $localStatus['messagesFailed'] ?? 0 }}</p>
            </div>
            <div class="bg-gray-50 rounded-xl p-3 text-center">
                <p class="text-xs text-gray-500 mb-1">Terhubung</p>
                <p class="text-xs font-medium text-gray-700">{{ $localStatus['connectedAt'] ? \Carbon\Carbon::parse($localStatus['connectedAt'])->diffForHumans() : '-' }}</p>
            </div>
        </div>
        @endif
    </div>
    {{-- ── END LOCAL GATEWAY PANEL ──────────────────────────────────────── --}}

    <!-- Stats -->
    <div class="grid grid-cols-3 gap-4">
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Terkirim</p>
                    <p class="text-3xl font-bold text-green-600">{{ number_format($stats['sent']) }}</p>
                </div>
                <div class="w-11 h-11 bg-green-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-check-double text-green-600"></i>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Gagal</p>
                    <p class="text-3xl font-bold text-red-600">{{ number_format($stats['failed']) }}</p>
                </div>
                <div class="w-11 h-11 bg-red-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-times-circle text-red-600"></i>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Hari Ini</p>
                    <p class="text-3xl font-bold text-gray-800">{{ number_format($stats['today']) }}</p>
                </div>
                <div class="w-11 h-11 bg-blue-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-paper-plane text-blue-600"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

        <!-- Third-party Gateways -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-4 border-b border-gray-100">
                <h3 class="font-semibold text-gray-800">Gateway Terdaftar</h3>
            </div>
            <div class="divide-y divide-gray-50">
                @php
                    $visibleGateways = $gateways->filter(fn($gw) => $gw->provider !== 'qiscus');
                    // Sesi live dari gateway server (getLocalGatewayStatus) untuk menentukan
                    // gateway mana yang ONLINE/OFFLINE. Cocokkan by id/phone/name sesi.
                    $waSessions = collect($localStatus['sessions'] ?? []);
                    $matchSession = function ($gw) use ($waSessions) {
                        $sn   = trim((string) ($gw->sender_number ?? ''));
                        $ph   = trim((string) ($gw->extra['phone'] ?? ''));
                        $name = trim((string) ($gw->name ?? ''));
                        return $waSessions->first(function ($s) use ($sn, $ph, $name) {
                            $sid = (string) ($s['id'] ?? '');
                            $sph = (string) ($s['phone'] ?? '');
                            $snm = (string) ($s['name'] ?? '');
                            return ($sn !== '' && ($sid === $sn || $sph === $sn))
                                || ($ph !== '' && ($sph === $ph || $sid === $ph))
                                || ($name !== '' && strcasecmp($snm, $name) === 0);
                        });
                    };
                    $sessLabels = [
                        'connected' => 'Online', 'qr' => 'Menunggu Scan', 'initializing' => 'Memulai',
                        'authenticated' => 'Autentikasi', 'disconnected' => 'Terputus', 'error' => 'Error',
                    ];
                @endphp
                @forelse($visibleGateways as $gw)
                @php
                    $sess       = $gw->provider === 'qiscus' ? null : $matchSession($gw);
                    $sessStatus = $sess['status'] ?? null;
                    $isOnline   = $sessStatus === 'connected';
                    // Session id utk scan ulang: id sesi live, atau sender_number (pgtwa) sbg fallback.
                    $sessId     = $sess['id'] ?? ($gw->sender_number ?? '');
                    // Gateway self-hosted (local/pgtwa) bisa di-scan ulang; qiscus/WABA tidak.
                    $canRescan  = in_array($gw->provider, ['local', 'pgtwa'], true) && $sessId !== '';
                @endphp
                <div class="flex items-center justify-between px-5 py-4">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 {{ $gw->provider === 'local' ? 'bg-green-100' : 'bg-gray-100' }} rounded-xl flex items-center justify-center">
                            <i class="fab fa-whatsapp {{ $gw->provider === 'local' ? 'text-green-600' : 'text-gray-500' }}"></i>
                        </div>
                        <div>
                            <div class="text-sm font-medium text-gray-800">{{ $gw->name }}</div>
                            @php
                                $displayNumber = $gw->provider === 'pgtwa'
                                    ? ($gw->extra['phone'] ?? $gw->sender_number)
                                    : $gw->sender_number;
                            @endphp
                            <div class="text-xs text-gray-500">{{ $gw->provider }}{{ $displayNumber ? ' | '.$displayNumber : '' }}</div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        {{-- Status live sesi WhatsApp (online/offline) --}}
                        @if($gw->provider !== 'qiscus')
                            @if($isOnline)
                            <span class="inline-flex items-center gap-1 text-xs px-2 py-1 bg-green-100 text-green-700 rounded-full font-medium">
                                <span class="w-1.5 h-1.5 rounded-full bg-green-500"></span> Online
                            </span>
                            @else
                            <span class="inline-flex items-center gap-1 text-xs px-2 py-1 bg-red-100 text-red-600 rounded-full font-medium" title="{{ $sessStatus ? 'Status: '.($sessLabels[$sessStatus] ?? $sessStatus) : 'Tidak ada sesi aktif di gateway' }}">
                                <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span> Offline{{ $sessStatus && $sessStatus !== 'disconnected' ? ' · '.($sessLabels[$sessStatus] ?? $sessStatus) : '' }}
                            </span>
                            {{-- Tombol scan ulang muncul saat offline (agar jelas gateway error & bisa dihubungkan lagi) --}}
                            @if($canRescan)
                            <button type="button" onclick="rescanDevice(@js((string) $sessId), @js($gw->name))"
                                    class="inline-flex items-center gap-1 text-xs px-2.5 py-1 bg-yellow-500 text-white rounded-lg hover:bg-yellow-600 font-medium">
                                <i class="fas fa-qrcode text-[10px]"></i> Scan Ulang
                            </button>
                            @endif
                            @endif
                        @endif
                        @if($gw->is_default)
                        <span class="text-xs px-2 py-1 bg-blue-100 text-blue-700 rounded-full">Default</span>
                        @endif
                        @if($gw->is_active)
                        <span class="badge-active">Aktif</span>
                        @else
                        <span class="badge-suspended">Nonaktif</span>
                        @endif
                        @if($gw->provider !== 'local')
                        <a href="{{ route('whatsapp.edit', $gw) }}" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50">
                            <i class="fas fa-edit text-sm"></i>
                        </a>
                        {{-- Hapus lewat FORM (native submit → CSRF andal + redirect + pesan flash).
                             Controller destroy() juga menghapus sesi di server gateway utk pgtwa
                             (mis. sesi yang sedang menunggu scan QR). --}}
                        <form method="POST" action="{{ route('whatsapp.destroy', $gw) }}" onsubmit="return confirm('Hapus gateway &quot;{{ addslashes($gw->name) }}&quot;? Sesi di server juga akan dihapus.')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50" title="Hapus gateway">
                                <i class="fas fa-trash text-sm"></i>
                            </button>
                        </form>
                        @endif
                    </div>
                </div>
                @empty
                <div class="px-5 py-8 text-center">
                    <i class="fab fa-whatsapp text-gray-300 text-3xl mb-2 block"></i>
                    <p class="text-sm text-gray-500">Belum ada gateway</p>
                </div>
                @endforelse
            </div>
        </div>

        <!-- Send Message & Broadcast -->
        <div class="space-y-4">
            <!-- Send Single -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5" x-data="{open:false}">
                <button @click="open=!open" class="w-full flex items-center justify-between">
                    <h3 class="font-semibold text-gray-800"><i class="fas fa-paper-plane mr-2 text-blue-500"></i> Kirim Pesan</h3>
                    <i class="fas fa-chevron-down text-gray-400 text-sm transition-transform" :class="open ? 'rotate-180' : ''"></i>
                </button>
                <div x-show="open" x-transition class="mt-4">
                    <form method="POST" action="{{ route('whatsapp.send') }}" class="space-y-3">
                        @csrf
                        <input type="text" name="phone" placeholder="Nomor WA (628xxx atau 08xxx)" required
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                        <textarea name="message" rows="3" placeholder="Isi pesan..." required
                                  class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500 resize-none"></textarea>
                        <button type="submit" class="w-full py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                            <i class="fas fa-paper-plane mr-1.5"></i> Kirim
                        </button>
                    </form>
                </div>
            </div>

            <!-- Broadcast -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5" x-data="{open:false}">
                <button @click="open=!open" class="w-full flex items-center justify-between">
                    <h3 class="font-semibold text-gray-800"><i class="fas fa-bullhorn mr-2 text-orange-500"></i> Broadcast</h3>
                    <i class="fas fa-chevron-down text-gray-400 text-sm transition-transform" :class="open ? 'rotate-180' : ''"></i>
                </button>
                <div x-show="open" x-transition class="mt-4">
                    <form method="POST" action="{{ route('whatsapp.broadcast') }}" class="space-y-3" onsubmit="return confirm('Kirim broadcast ke semua target?')">
                        @csrf
                        <select name="target" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 bg-white">
                            <option value="active">Pelanggan Aktif</option>
                            <option value="suspended">Pelanggan Suspended</option>
                            <option value="all">Semua Pelanggan</option>
                        </select>
                        <textarea name="message" rows="4" placeholder="Isi pesan broadcast..." required
                                  class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 resize-none"></textarea>
                        @if(\App\Support\Features\WaSafe\WaSafe::enabled())
                        <p class="text-xs text-green-700"><i class="fas fa-shield-alt mr-1"></i> Mode Aman aktif — broadcast masuk antrian &amp; dikirim bertahap. Dukung <code>{nama}</code> dan teks acak <code>{Halo|Hai}</code>.</p>
                        @endif
                        <button type="submit" class="w-full py-2.5 bg-orange-500 text-white text-sm font-medium rounded-xl hover:bg-orange-600 transition-colors">
                            <i class="fas fa-bullhorn mr-1.5"></i> Kirim Broadcast
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Pengaturan Notifikasi --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                <i class="fas fa-bell text-green-500"></i> Pengaturan Notifikasi
            </h3>
        </div>
        <form method="POST" action="{{ route('whatsapp.save-settings') }}" class="p-5 space-y-4">
            @csrf
            @if(session('success'))
            <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">
                <i class="fas fa-check-circle mr-2"></i>{{ session('success') }}
            </div>
            @endif

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <label class="flex items-start gap-3 p-3 border border-gray-200 rounded-xl hover:bg-gray-50 cursor-pointer transition-colors">
                    <input type="hidden" name="whatsapp_enabled" value="0">
                    <input type="checkbox" name="whatsapp_enabled" value="1"
                           {{ ($waSettings['whatsapp_enabled']->value ?? '0') == '1' ? 'checked' : '' }}
                           class="mt-0.5 w-4 h-4 text-green-600 rounded border-gray-300 focus:ring-green-500">
                    <div>
                        <p class="text-sm font-medium text-gray-800">WhatsApp Aktif</p>
                        <p class="text-xs text-gray-500 mt-0.5">Aktifkan pengiriman pesan WhatsApp</p>
                    </div>
                </label>

                <label class="flex items-start gap-3 p-3 border border-gray-200 rounded-xl hover:bg-gray-50 cursor-pointer transition-colors">
                    <input type="hidden" name="whatsapp_send_invoice" value="0">
                    <input type="checkbox" name="whatsapp_send_invoice" value="1"
                           {{ ($waSettings['whatsapp_send_invoice']->value ?? '0') == '1' ? 'checked' : '' }}
                           class="mt-0.5 w-4 h-4 text-green-600 rounded border-gray-300 focus:ring-green-500">
                    <div>
                        <p class="text-sm font-medium text-gray-800">Kirim Invoice</p>
                        <p class="text-xs text-gray-500 mt-0.5">Otomatis kirim invoice ke pelanggan</p>
                    </div>
                </label>

                <label class="flex items-start gap-3 p-3 border border-gray-200 rounded-xl hover:bg-gray-50 cursor-pointer transition-colors">
                    <input type="hidden" name="whatsapp_send_reminder" value="0">
                    <input type="checkbox" name="whatsapp_send_reminder" value="1"
                           {{ ($waSettings['whatsapp_send_reminder']->value ?? '0') == '1' ? 'checked' : '' }}
                           class="mt-0.5 w-4 h-4 text-green-600 rounded border-gray-300 focus:ring-green-500">
                    <div>
                        <p class="text-sm font-medium text-gray-800">Kirim Pengingat</p>
                        <p class="text-xs text-gray-500 mt-0.5">Pengingat jatuh tempo tagihan</p>
                    </div>
                </label>

                <div class="p-3 border border-gray-200 rounded-xl">
                    <label class="text-sm font-medium text-gray-800 block mb-1.5">Hari Pengingat Sebelum Jatuh Tempo</label>
                    <input type="number" name="whatsapp_reminder_days" min="0" max="30"
                           value="{{ $waSettings['whatsapp_reminder_days']->value ?? '3' }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                    <p class="text-xs text-gray-500 mt-1">Isi 0 untuk kirim di hari H</p>
                </div>

                <div class="p-3 border border-gray-200 rounded-xl sm:col-span-2">
                    <label class="text-sm font-medium text-gray-800 block mb-1.5">
                        <i class="fas fa-stopwatch text-green-500 mr-1"></i> Jeda Kirim WA per Invoice (detik)
                    </label>
                    <div class="flex items-center gap-3">
                        <input type="number" name="wa_send_interval" min="0" max="60" step="0.5"
                               value="{{ $waSettings['wa_send_interval']->value ?? '2' }}"
                               class="w-32 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                        <span class="text-sm text-gray-500">detik antar pengiriman</span>
                    </div>
                    <p class="text-xs text-gray-500 mt-1">Jeda waktu antara setiap pengiriman WA invoice. Nilai 0 = tanpa jeda. Disarankan 1–5 detik agar tidak diblokir gateway.</p>
                </div>
            </div>

            <div class="flex justify-end pt-1">
                <button type="submit"
                        class="inline-flex items-center gap-2 px-5 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                    <i class="fas fa-save"></i> Simpan Pengaturan
                </button>
            </div>
        </form>
    </div>

    {{-- Konfigurasi Saluran Notifikasi --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center gap-2">
            <i class="fas fa-sitemap text-purple-500"></i>
            <h3 class="font-semibold text-gray-800">Saluran Notifikasi</h3>
            <span class="text-xs text-gray-400 ml-1">— tentukan gateway WhatsApp untuk setiap jenis notifikasi</span>
        </div>
        <form method="POST" action="{{ route('whatsapp.save-channels') }}">
            @csrf
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="border-b border-gray-100 bg-gray-50">
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Jenis Notifikasi</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Gateway WhatsApp</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Template</th>
                            <th class="px-5 py-3 text-center text-xs font-semibold text-gray-500 uppercase w-24">Aktif</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @foreach($channels as $ch)
                        <tr class="hover:bg-gray-50">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-2">
                                    @php
                                        $icon = match($ch->notification_type) {
                                            'invoice'                  => 'fa-receipt text-blue-500',
                                            'payment_reminder'         => 'fa-clock text-amber-500',
                                            'payment_confirm'          => 'fa-money-bill-wave text-green-500',
                                            'suspension'               => 'fa-ban text-red-500',
                                            'ticket_install'           => 'fa-screwdriver-wrench text-yellow-500',
                                            'ticket_complaint'         => 'fa-ticket text-orange-500',
                                            'otp_login'                => 'fa-key text-purple-500',
                                            'ticket_complaint_customer'=> 'fa-user-tag text-orange-400',
                                            'ticket_install_customer'  => 'fa-user-cog text-yellow-400',
                                            'customer_active'          => 'fa-user-check text-green-500',
                                            'customer_inactive'        => 'fa-user-slash text-gray-500',
                                            default                    => 'fa-bell text-gray-400',
                                        };
                                    @endphp
                                    <i class="fas {{ $icon }} w-4 text-center"></i>
                                    <span class="text-sm font-medium text-gray-800">{{ $ch->label }}</span>
                                </div>
                            </td>
                            <td class="px-5 py-3">
                                <select name="channels[{{ $ch->id }}][gateway_id]"
                                    class="ch-gateway-select w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-400 bg-white">
                                    <option value="" data-provider="">— Gunakan Default —</option>
                                    @foreach($gateways as $gw)
                                    <option value="{{ $gw->id }}" data-provider="{{ $gw->provider }}" {{ $ch->whatsapp_gateway_id == $gw->id ? 'selected' : '' }}>
                                        {{ $gw->name }}
                                        @if($gw->is_default) (Default) @endif
                                        @if(!$gw->is_active) [Nonaktif] @endif
                                    </option>
                                    @endforeach
                                </select>
                            </td>
                            @php
                                $selectedGw = $gateways->firstWhere('id', $ch->whatsapp_gateway_id);
                                $isQiscus   = $selectedGw && $selectedGw->provider === 'qiscus';
                            @endphp
                            <td class="px-5 py-3 ch-template-cell" style="{{ $isQiscus ? 'display:none' : '' }}">
                                <select name="channels[{{ $ch->id }}][qiscus_template_name]"
                                    {{ $isQiscus ? 'disabled' : '' }}
                                    class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-400 bg-white">
                                    <option value="">— Pilih Template —</option>
                                    @foreach($templates as $tpl)
                                    <option value="{{ $tpl->type }}"
                                        {{ ($ch->qiscus_template_name === $tpl->type) ? 'selected' : '' }}
                                        class="{{ $tpl->is_active ? '' : 'text-gray-400' }}">
                                        {{ $tpl->name }}
                                        @if(!$tpl->is_active) [Nonaktif] @endif
                                    </option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="px-5 py-3 ch-template-cell-qiscus" style="{{ $isQiscus ? '' : 'display:none' }}">
                                <span class="text-xs text-gray-400 italic">Diatur dari halaman Qiscus</span>
                            </td>
                            <td class="px-5 py-3 text-center">
                                <input type="hidden" name="channels[{{ $ch->id }}][is_active]" value="0">
                                <input type="checkbox" name="channels[{{ $ch->id }}][is_active]" value="1"
                                    {{ $ch->is_active ? 'checked' : '' }}
                                    class="w-4 h-4 text-purple-600 rounded border-gray-300 focus:ring-purple-400">
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-4 border-t border-gray-100">
                <button type="submit"
                    style="background:#7c3aed;color:#fff;display:inline-flex;align-items:center;gap:8px;padding:8px 20px;border-radius:12px;font-size:14px;font-weight:600;border:none;cursor:pointer">
                    <i class="fas fa-save"></i> Simpan Konfigurasi Notifikasi
                </button>
                <p class="text-xs text-gray-400 mt-2">Jika gateway tidak dipilih, sistem akan menggunakan gateway default.</p>
            </div>
        </form>
    </div>

    <!-- Recent Logs -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between gap-3 flex-wrap">
            <h3 class="font-semibold text-gray-800">Log Terbaru</h3>
            <div class="flex items-center gap-2 flex-1 justify-end flex-wrap">
                <form method="GET" action="{{ route('whatsapp.index') }}#log-section" class="flex items-center gap-2">
                    <div class="relative">
                        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs pointer-events-none"></i>
                        <input type="text" name="log_search" value="{{ request('log_search') }}"
                               placeholder="Cari nama / nomor / pesan..."
                               class="pl-8 pr-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 w-56">
                    </div>
                    <button type="submit" class="px-3 py-2 bg-blue-600 text-white text-sm rounded-xl hover:bg-blue-700 transition-colors">Cari</button>
                    @if(request('log_search'))
                    <a href="{{ route('whatsapp.index') }}#log-section" class="px-3 py-2 bg-gray-100 text-gray-600 text-sm rounded-xl hover:bg-gray-200 transition-colors">Reset</a>
                    @endif
                </form>
                <a href="{{ route('whatsapp.logs') }}" class="text-sm text-blue-600 hover:underline whitespace-nowrap">Lihat Semua</a>
            </div>
        </div>
        <div id="log-section" class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50">
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Waktu</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Ke</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">No. Pengirim</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Via</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Template</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Pesan</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-5 py-3 text-center text-xs font-semibold text-gray-500 uppercase w-20">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($logs as $log)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3 text-xs text-gray-500 whitespace-nowrap">{{ $log->created_at->format('d M Y H:i') }}</td>
                        <td class="px-5 py-3">
                            <div class="text-sm font-medium text-gray-700">{{ $log->resolved_customer_name ?? $log->customer->name ?? '—' }}</div>
                            <div class="text-xs text-gray-400 font-mono">{{ $log->phone }}</div>
                        </td>
                        <td class="px-5 py-3 text-xs text-gray-600 font-mono whitespace-nowrap">{{ \App\Http\Controllers\WhatsappController::senderNumber($log) }}</td>
                        <td class="px-5 py-3">
                            @php $prov = \App\Http\Controllers\WhatsappController::providerLabel($log); @endphp
                            @if($prov === 'Qiscus')
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-purple-100 text-purple-700"><i class="fas fa-cloud text-[9px]"></i> Qiscus</span>
                            @elseif($prov === 'Lokal')
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-emerald-100 text-emerald-700"><i class="fas fa-server text-[9px]"></i> Lokal</span>
                            @else
                            <span class="text-xs text-gray-400">{{ $prov }}</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-xs text-gray-600">{{ \App\Http\Controllers\WhatsappController::templateName($log) }}</td>
                        <td class="px-5 py-3 text-sm text-gray-600 max-w-xs">
                            <span class="truncate block max-w-xs" title="{{ $log->message }}">{{ Str::limit($log->message, 60) }}</span>
                        </td>
                        <td class="px-5 py-3">
                            @if($log->status === 'sent')
                            <span class="badge-paid">Terkirim</span>
                            @elseif($log->status === 'pending')
                            <span class="badge-pending">Pending</span>
                            @else
                            <span class="badge-unpaid">Gagal</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-center">
                            <button type="button" data-id="{{ $log->id }}" onclick="openLogDetail(this.dataset.id)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 text-xs bg-gray-50 text-gray-600 border border-gray-200 rounded-lg hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition-colors">
                                <i class="fas fa-eye text-[10px]"></i> Detail
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-5 py-10 text-center text-sm text-gray-400">
                        <i class="fab fa-whatsapp text-gray-300 text-3xl mb-2 block"></i>
                        {{ request('log_search') ? 'Tidak ada hasil untuk "'.request('log_search').'"' : 'Belum ada log' }}
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $logs->links() }}</div>
        @endif
    </div>

</div>

{{-- Modal Detail Log --}}
<div id="modal-log-detail" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <i class="fab fa-whatsapp text-green-500"></i> Detail Log Pesan
            </h3>
            <button onclick="document.getElementById('modal-log-detail').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="px-6 py-5 space-y-3 text-sm">
            <div class="flex justify-between gap-2">
                <span class="text-gray-500 shrink-0">Waktu</span>
                <span id="ld-time" class="text-gray-800 font-medium text-right"></span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-gray-500 shrink-0">Via</span>
                <span id="ld-provider" class="text-gray-800 font-medium text-right"></span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-gray-500 shrink-0">Pengirim</span>
                <span id="ld-sender" class="text-gray-800 font-medium text-right"></span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-gray-500 shrink-0">No. Pengirim</span>
                <span id="ld-sender-number" class="text-gray-800 font-mono text-right"></span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-gray-500 shrink-0">Penerima</span>
                <span id="ld-name" class="text-gray-800 font-medium text-right"></span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-gray-500 shrink-0">Nomor Penerima</span>
                <span id="ld-phone" class="text-gray-800 font-mono text-right"></span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-gray-500 shrink-0">Template</span>
                <span id="ld-template" class="text-gray-800 font-medium text-right"></span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-gray-500 shrink-0">Status</span>
                <span id="ld-status"></span>
            </div>
            <div>
                <p class="text-gray-500 mb-1.5">Pesan</p>
                <div id="ld-message" class="bg-gray-50 border border-gray-100 rounded-xl px-4 py-3 text-gray-700 text-sm whitespace-pre-wrap max-h-48 overflow-y-auto"></div>
            </div>
            <div id="ld-response-wrap" class="hidden">
                <p class="text-gray-500 mb-1.5">Response Gateway</p>
                <div id="ld-response" class="bg-red-50 border border-red-100 rounded-xl px-4 py-3 text-red-600 text-xs font-mono whitespace-pre-wrap max-h-28 overflow-y-auto"></div>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-100 flex justify-end">
            <button onclick="document.getElementById('modal-log-detail').classList.add('hidden')"
                    class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Tutup</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function renderLogDetail(d) {
    const statusMap = {
        sent:      '<span class="badge-paid">Terkirim</span>',
        delivered: '<span class="badge-paid">Terkirim</span>',
        pending:   '<span class="badge-pending">Pending</span>',
        failed:    '<span class="badge-unpaid">Gagal</span>',
    };
    document.getElementById('ld-time').textContent          = d.time || '—';
    document.getElementById('ld-provider').textContent      = d.provider || '—';
    document.getElementById('ld-sender').textContent        = d.sender || '—';
    document.getElementById('ld-sender-number').textContent = d.sender_number || '—';
    document.getElementById('ld-name').textContent          = d.name || '—';
    document.getElementById('ld-phone').textContent         = d.phone || '—';
    document.getElementById('ld-template').textContent      = d.template || '—';
    document.getElementById('ld-status').innerHTML          = statusMap[d.status] ?? (d.status || '—');
    document.getElementById('ld-message').textContent       = d.message || '';
    const respWrap = document.getElementById('ld-response-wrap');
    if (d.response) {
        document.getElementById('ld-response').textContent = d.response;
        respWrap.classList.remove('hidden');
    } else {
        respWrap.classList.add('hidden');
    }
    document.getElementById('modal-log-detail').classList.remove('hidden');
}

// Ambil detail via endpoint by id (robust — tak embed JSON di atribut).
function openLogDetail(id) {
    const url = '{{ url('whatsapp/logs') }}/' + id + '/detail';
    document.getElementById('ld-message').textContent = 'Memuat…';
    document.getElementById('modal-log-detail').classList.remove('hidden');
    fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
        .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
        .then(renderLogDetail)
        .catch(() => { document.getElementById('ld-message').textContent = 'Gagal memuat detail log.'; });
}

@if(!$isReady)
(function() {
    const statusUrl = '{{ route("whatsapp.local-status") }}';
    const qrUrl     = '{{ route("whatsapp.qr-image") }}';
    const qrImageEl = document.getElementById('qr-image');
    const qrHolder  = document.getElementById('qr-placeholder');
    const qrTimerEl = document.getElementById('qr-timer');

    // Load QR via fetch (includes session cookie) then create blob URL
    function loadQR() {
        if (!qrImageEl) return;
        fetch(qrUrl + '?t=' + Date.now(), {credentials: 'same-origin'})
            .then(function(r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.blob();
            })
            .then(function(blob) {
                if (!blob.type.startsWith('image/')) throw new Error('Not an image');
                const objUrl = URL.createObjectURL(blob);
                // Revoke old blob URL to avoid memory leak
                if (qrImageEl._blobUrl) URL.revokeObjectURL(qrImageEl._blobUrl);
                qrImageEl._blobUrl = objUrl;
                qrImageEl.src = objUrl;
                qrImageEl.style.display = 'block';
                if (qrHolder) qrHolder.style.display = 'none';
            })
            .catch(function() {
                if (qrTimerEl) qrTimerEl.textContent = 'Gagal memuat QR — coba ulang...';
                setTimeout(loadQR, 5000);
            });
    }

    @if($isQR)
    // Initial QR load (skip if already embedded server-side)
    @if(!$qrDataUrl)
    loadQR();
    @else
    if (qrTimerEl) qrTimerEl.textContent = 'QR refresh dalam 20 detik';
    @endif

    // Countdown timer and auto-refresh every 20s
    let countdown = 20;
    setInterval(function() {
        countdown--;
        if (qrTimerEl) {
            qrTimerEl.textContent = 'QR refresh dalam ' + countdown + ' detik';
        }
        if (countdown <= 0) {
            countdown = 20;
            loadQR();
        }
    }, 1000);
    @endif

    // Poll status every 5s — reload page when connected
    setInterval(function() {
        fetch(statusUrl, {credentials: 'same-origin'})
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.status === 'ready') {
                    location.reload();
                }
            })
            .catch(function() {});
    }, 5000);
})();
@endif

// Saluran Notifikasi: sembunyikan & disable kolom Template jika gateway Qiscus dipilih
document.querySelectorAll('.ch-gateway-select').forEach(function(sel) {
    sel.addEventListener('change', function() {
        var row      = sel.closest('tr');
        var provider = sel.options[sel.selectedIndex].dataset.provider || '';
        var isQiscus = provider === 'qiscus';
        var tplCell  = row.querySelector('.ch-template-cell');
        var qCell    = row.querySelector('.ch-template-cell-qiscus');
        var tplSel   = tplCell ? tplCell.querySelector('select') : null;
        if (tplCell) tplCell.style.display = isQiscus ? 'none' : '';
        if (qCell)   qCell.style.display   = isQiscus ? '' : 'none';
        if (tplSel)  tplSel.disabled       = isQiscus;
    });
});
</script>
@endpush

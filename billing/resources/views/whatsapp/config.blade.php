@extends('layouts.app')

@section('title', 'Integrasi WhatsApp Business')

@section('content')
<div class="max-w-5xl mx-auto px-4 py-6 space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold">Integrasi WhatsApp Business (WABA)</h1>
            <p class="text-sm text-gray-500 mt-1">Konfigurasi WhatsApp Business Cloud API dari Meta untuk terima & kirim pesan.</p>
        </div>
        <div>
            @if($cfg['enabled'])
                <span class="px-3 py-1.5 rounded-full text-xs font-semibold bg-green-100 text-green-700 dark:bg-green-900 dark:text-green-200">● AKTIF</span>
            @else
                <span class="px-3 py-1.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200">○ NONAKTIF</span>
            @endif
        </div>
    </div>

    @if(session('success'))
        <div class="bg-green-50 dark:bg-green-900/40 border border-green-200 dark:border-green-700 text-green-800 dark:text-green-200 px-4 py-3 rounded">
            {{ session('success') }}
        </div>
    @endif

    {{-- Webhook info card --}}
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6 border border-gray-200 dark:border-gray-700">
        <h2 class="text-lg font-semibold mb-4 flex items-center gap-2">
            <svg class="w-5 h-5 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
            Webhook Configuration
        </h2>
        <p class="text-sm text-gray-500 mb-4">Daftarkan URL & verify token berikut ke <strong>Meta Developer Dashboard → WhatsApp → Configuration → Webhook</strong>.</p>

        <div class="space-y-3">
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Callback URL</label>
                <div class="flex">
                    <input type="text" readonly value="{{ $cfg['webhook_url'] }}" class="flex-1 rounded-l px-3 py-2 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-600 text-sm font-mono" id="cb-url">
                    <button type="button" onclick="copyVal('cb-url')" class="px-3 bg-blue-500 hover:bg-blue-600 text-white text-sm rounded-r">Salin</button>
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Verify Token (auto-generated)</label>
                <div class="flex">
                    <input type="text" readonly value="{{ $cfg['verify_token'] ?: '(akan dibuat saat simpan pertama)' }}" class="flex-1 rounded-l px-3 py-2 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-600 text-sm font-mono" id="vt">
                    <button type="button" onclick="copyVal('vt')" class="px-3 bg-blue-500 hover:bg-blue-600 text-white text-sm rounded-r">Salin</button>
                </div>
                <p class="text-xs text-gray-400 mt-1">Subscribe events: <strong>messages</strong> dan <strong>message_status</strong>.</p>
            </div>
            <div class="text-xs text-gray-500">
                Health check: <a href="{{ $cfg['webhook_url_health'] }}" target="_blank" class="text-blue-500 underline">{{ $cfg['webhook_url_health'] }}</a>
                @if($cfg['last_received_at'])
                    <span class="ml-3 text-green-500">● Webhook terakhir diterima: {{ \Carbon\Carbon::parse($cfg['last_received_at'])->diffForHumans() }}</span>
                @else
                    <span class="ml-3 text-gray-400">○ Belum ada webhook diterima</span>
                @endif
            </div>
        </div>
    </div>

    {{-- Konfigurasi form --}}
    <form method="POST" action="{{ route('waba.config.update') }}" class="bg-white dark:bg-gray-800 rounded-lg shadow p-6 border border-gray-200 dark:border-gray-700">
        @csrf
        <h2 class="text-lg font-semibold mb-4">Credentials dari Meta</h2>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="md:col-span-2">
                <label class="flex items-center cursor-pointer">
                    <input type="hidden" name="enabled" value="0">
                    <input type="checkbox" name="enabled" value="1" {{ $cfg['enabled'] ? 'checked' : '' }} class="w-4 h-4 mr-2">
                    <span class="text-sm font-medium">Aktifkan integrasi WhatsApp Business API</span>
                </label>
            </div>

            <div>
                <label class="block text-sm font-medium mb-1">Phone Number ID <span class="text-red-500">*</span></label>
                <input type="text" name="phone_number_id" value="{{ $cfg['phone_number_id'] }}"
                       placeholder="mis. 123456789012345"
                       class="w-full rounded px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm">
                <p class="text-xs text-gray-400 mt-1">Dari WhatsApp → API Setup → Phone numbers</p>
            </div>

            <div>
                <label class="block text-sm font-medium mb-1">WhatsApp Business Account ID</label>
                <input type="text" name="business_account_id" value="{{ $cfg['business_account_id'] }}"
                       placeholder="mis. 987654321098765"
                       class="w-full rounded px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm">
                <p class="text-xs text-gray-400 mt-1">Opsional. Dari WhatsApp → API Setup.</p>
            </div>

            <div>
                <label class="block text-sm font-medium mb-1">Permanent Access Token <span class="text-red-500">*</span></label>
                <input type="password" name="access_token"
                       placeholder="{{ $cfg['access_token_set'] ? '••• tersimpan (kosongkan = tidak ubah)' : 'EAAxxxxxxxxxx' }}"
                       class="w-full rounded px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm">
                <p class="text-xs text-gray-400 mt-1">Generate Permanent Token dari Meta Business → System Users.</p>
            </div>

            <div>
                <label class="block text-sm font-medium mb-1">App Secret</label>
                <input type="password" name="app_secret"
                       placeholder="{{ $cfg['app_secret_set'] ? '••• tersimpan (kosongkan = tidak ubah)' : 'Dari App Dashboard → Settings → Basic' }}"
                       class="w-full rounded px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm">
                <p class="text-xs text-gray-400 mt-1">Untuk verifikasi signature webhook. Kosongkan untuk skip verifikasi (tidak rekomendasi).</p>
            </div>

            <div>
                <label class="block text-sm font-medium mb-1">API Version</label>
                <input type="text" name="api_version" value="{{ $cfg['api_version'] }}"
                       class="w-full rounded px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm">
                <p class="text-xs text-gray-400 mt-1">Default: v18.0</p>
            </div>
        </div>

        <div class="mt-6 flex justify-end gap-2">
            <button type="submit" class="px-4 py-2 bg-green-500 hover:bg-green-600 text-white rounded text-sm">Simpan</button>
        </div>
    </form>

    {{-- Test send --}}
    @if($cfg['enabled'])
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6 border border-gray-200 dark:border-gray-700">
        <h2 class="text-lg font-semibold mb-4">Test Kirim Pesan</h2>
        <p class="text-sm text-gray-500 mb-4">Kirim pesan test ke nomor WhatsApp untuk verifikasi koneksi.</p>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium mb-1">Nomor Tujuan</label>
                <input type="text" id="test-to" placeholder="628123456789"
                       class="w-full rounded px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Pesan Test</label>
                <input type="text" id="test-msg" value="Test koneksi WhatsApp Business dari billing."
                       class="w-full rounded px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm">
            </div>
        </div>
        <div class="mt-4 flex items-center gap-3">
            <button type="button" onclick="testSend()" class="px-4 py-2 bg-blue-500 hover:bg-blue-600 text-white rounded text-sm">Kirim Test</button>
            <span id="test-result" class="text-sm"></span>
        </div>
    </div>
    @endif

    {{-- Setup guide --}}
    <details class="bg-blue-50 dark:bg-blue-900/30 rounded-lg p-4 border border-blue-200 dark:border-blue-700">
        <summary class="cursor-pointer font-semibold text-blue-800 dark:text-blue-200">Panduan Setup di Meta Developer Dashboard</summary>
        <ol class="list-decimal list-inside text-sm mt-3 space-y-2 text-blue-900 dark:text-blue-100">
            <li>Buka <a href="https://developers.facebook.com/apps/" target="_blank" class="underline">developers.facebook.com/apps</a> → Create App → pilih <strong>Business</strong>.</li>
            <li>Tambahkan produk <strong>WhatsApp</strong> ke App.</li>
            <li>Di WhatsApp → API Setup, copy <strong>Phone number ID</strong> & <strong>WhatsApp Business Account ID</strong> ke form di atas.</li>
            <li>Generate <strong>Permanent Access Token</strong>: buka Meta Business → Settings → System Users → Add Token → assign permission <code>whatsapp_business_messaging</code> + <code>whatsapp_business_management</code>.</li>
            <li>Di App Settings → Basic, copy <strong>App Secret</strong>.</li>
            <li>Simpan konfigurasi di atas dulu (akan generate Verify Token).</li>
            <li>Kembali ke WhatsApp → Configuration → Webhook, klik <strong>Edit</strong>:
                <ul class="list-disc list-inside ml-4 mt-1">
                    <li>Callback URL: salin dari form di atas</li>
                    <li>Verify Token: salin dari form di atas</li>
                </ul>
            </li>
            <li>Klik <strong>Verify and Save</strong>. Kalau berhasil → subscribe events: <code>messages</code> & <code>message_status</code>.</li>
            <li>Test kirim pesan menggunakan form "Test Kirim Pesan" di atas.</li>
        </ol>
    </details>

</div>

<script>
function copyVal(id) {
    const el = document.getElementById(id);
    el.select();
    document.execCommand('copy');
    el.classList.add('ring-2', 'ring-green-400');
    setTimeout(() => el.classList.remove('ring-2', 'ring-green-400'), 800);
}

function testSend() {
    const to = document.getElementById('test-to').value.trim();
    const msg = document.getElementById('test-msg').value.trim();
    const result = document.getElementById('test-result');

    if (!to || !msg) { result.textContent = 'Isi nomor & pesan dulu.'; result.className = 'text-sm text-red-500'; return; }
    result.textContent = 'Mengirim...'; result.className = 'text-sm text-gray-500';

    fetch("{{ route('waba.config.test') }}", {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json'
        },
        body: JSON.stringify({ to, message: msg }),
    })
    .then(r => r.json().then(d => ({ ok: r.ok, d })))
    .then(({ ok, d }) => {
        if (ok && d.success) {
            result.textContent = '✓ ' + d.message + (d.wa_message_id ? ' (ID: ' + d.wa_message_id + ')' : '');
            result.className = 'text-sm text-green-600';
        } else {
            result.textContent = '✗ ' + (d.message || 'Gagal');
            result.className = 'text-sm text-red-500';
        }
    })
    .catch(e => { result.textContent = '✗ ' + e.message; result.className = 'text-sm text-red-500'; });
}
</script>
@endsection

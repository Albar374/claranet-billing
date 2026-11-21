@extends('layouts.app')
@section('title', 'WhatsApp Business (Meta)')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-gear mr-1"></i> Pengaturan</span>
<i class="fas fa-chevron-right text-xs mx-1 text-gray-400"></i>
<span class="text-gray-400">Integrasi</span>
<i class="fas fa-chevron-right text-xs mx-1 text-gray-400"></i>
<span class="text-gray-600">WhatsApp Business</span>
@endsection

@section('content')
<div class="max-w-3xl space-y-5">

    @if(session('success'))
    <div class="flex items-center gap-3 px-4 py-3 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-green-50 grid place-items-center">
                <i class="fab fa-whatsapp text-green-500 text-lg"></i>
            </div>
            <div>
                <h2 class="font-bold text-gray-800">WhatsApp Business Cloud API</h2>
                <p class="text-xs text-gray-500">Integrasi resmi Meta — Graph API</p>
            </div>
        </div>

        <form method="POST" action="{{ route('wa-business.update') }}" class="p-6 space-y-5">
            @csrf

            <label class="flex items-center gap-3 cursor-pointer">
                <input type="hidden" name="wa_meta_enabled" value="0">
                <input type="checkbox" name="wa_meta_enabled" value="1" {{ $enabled ? 'checked' : '' }}
                       class="w-5 h-5 text-green-600 rounded border-gray-300 focus:ring-green-500">
                <span class="text-sm font-medium text-gray-700">Aktifkan WhatsApp Business</span>
            </label>

            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Phone Number ID <span class="text-red-500">*</span></label>
                <input type="text" name="wa_meta_phone_id" value="{{ old('wa_meta_phone_id', $phoneId) }}" required
                       placeholder="contoh: 1234567890123456"
                       class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-green-500">
                <p class="text-xs text-gray-400 mt-1">Dari Meta Business Manager → WhatsApp → API Setup. Numeric ID.</p>
                @error('wa_meta_phone_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">WhatsApp Business Account ID (WABA)</label>
                <input type="text" name="wa_meta_waba_id" value="{{ old('wa_meta_waba_id', $wabaId) }}"
                       placeholder="contoh: 0987654321098765"
                       class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-green-500">
                <p class="text-xs text-gray-400 mt-1">Opsional, untuk mengelola template ke depan.</p>
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Access Token (System User Token)</label>
                <textarea name="wa_meta_token" rows="3" autocomplete="off"
                          placeholder="{{ $hasToken ? '•••••••• (tersimpan — kosongkan jika tidak diubah)' : 'EAAxxxxxxxxxx...' }}"
                          class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-green-500"></textarea>
                <p class="text-xs text-gray-400 mt-1">Sebaiknya pakai <strong>System User Token long-lived</strong>. Temporary token (24 jam) hanya untuk uji coba awal.</p>
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Graph API Version</label>
                <input type="text" name="wa_meta_version" value="{{ old('wa_meta_version', $version) }}"
                       placeholder="v22.0"
                       class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-green-500">
                <p class="text-xs text-gray-400 mt-1">Default: <code>v22.0</code>. Ubah hanya jika perlu.</p>
            </div>

            <div id="wa-test-result" class="hidden text-sm px-4 py-2.5 rounded-lg"></div>

            <div class="flex flex-wrap items-center gap-3 pt-2">
                <button type="submit" class="px-5 py-2.5 bg-green-600 text-white text-sm font-semibold rounded-xl hover:bg-green-700">
                    <i class="fas fa-save mr-1.5"></i> Simpan
                </button>
                <button type="button" onclick="waTest()" id="wa-test-btn"
                        class="px-5 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                    <i class="fas fa-plug mr-1.5"></i> Tes Koneksi
                </button>
            </div>
        </form>
    </div>

    {{-- Send Test Message --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-6 py-3 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-paper-plane mr-1.5 text-green-500"></i> Kirim Pesan Tes</h3>
        </div>
        <div class="p-6 space-y-3">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Nomor Tujuan</label>
                <input type="text" id="wa-test-to" placeholder="628xxxxxxxxx atau 08xxxxxxxxx"
                       class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-green-500">
                <p class="text-xs text-gray-400 mt-1">
                    <i class="fas fa-info-circle"></i> Nomor yg menerima HARUS sudah pernah mengirim pesan ke nomor bisnismu dalam 24 jam terakhir, ATAU pakai template approved.
                </p>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Pesan</label>
                <textarea id="wa-test-message" rows="2" placeholder="Kosongkan untuk pakai pesan default"
                          class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500"></textarea>
            </div>
            <button type="button" onclick="waSendTest()" id="wa-send-btn"
                    class="px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700">
                <i class="fas fa-paper-plane mr-1.5"></i> Kirim Pesan Tes
            </button>
            <div id="wa-send-result" class="hidden text-sm px-4 py-2.5 rounded-lg"></div>
        </div>
    </div>

    <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 text-xs text-blue-900 space-y-1.5">
        <p class="font-semibold mb-1"><i class="fas fa-circle-info mr-1"></i> Tentang WhatsApp Business Cloud API</p>
        <p>• Integrasi resmi langsung ke Meta (tanpa middleware). Free untuk service conversation dalam batasan tier.</p>
        <p>• Pesan teks bebas (free-form) hanya bisa dikirim dalam <strong>jendela 24 jam</strong> setelah customer kirim pesan ke nomor bisnis. Di luar itu wajib pakai <strong>template</strong> yang sudah di-approve.</p>
        <p>• Buat token & ambil Phone Number ID di <a href="https://business.facebook.com" target="_blank" class="underline">business.facebook.com</a> → WhatsApp → API Setup.</p>
        <p>• Doc: <a href="https://developers.facebook.com/docs/whatsapp/cloud-api" target="_blank" class="underline">developers.facebook.com/docs/whatsapp/cloud-api</a></p>
    </div>
</div>

@push('scripts')
<script>
const WA_TEST_URL = '{{ route('wa-business.test') }}';
const WA_SEND_URL = '{{ route('wa-business.send-test') }}';
const CSRF        = '{{ csrf_token() }}';

async function waTest() {
    const btn = document.getElementById('wa-test-btn');
    const box = document.getElementById('wa-test-result');
    btn.disabled = true; btn.innerHTML = '<i class="fas fa-circle-notch fa-spin mr-1.5"></i> Menguji…';
    box.className = 'text-sm px-4 py-2.5 rounded-lg bg-gray-50 text-gray-500'; box.classList.remove('hidden');
    box.textContent = 'Menghubungi Meta…';
    try {
        const res = await fetch(WA_TEST_URL, {
            method:'POST',
            headers:{'Content-Type':'application/json','X-CSRF-TOKEN':CSRF,'Accept':'application/json'},
            credentials:'same-origin',
            body: JSON.stringify({
                wa_meta_phone_id: document.querySelector('[name=wa_meta_phone_id]').value,
                wa_meta_token:    document.querySelector('[name=wa_meta_token]').value,
            }),
        });
        const d = await res.json();
        box.className = 'text-sm px-4 py-2.5 rounded-lg ' + (d.ok ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-600 border border-red-200');
        box.innerHTML = (d.ok ? '<i class="fas fa-check-circle mr-1"></i> ' : '<i class="fas fa-triangle-exclamation mr-1"></i> ') + d.message;
    } catch (e) {
        box.className = 'text-sm px-4 py-2.5 rounded-lg bg-red-50 text-red-600 border border-red-200';
        box.innerHTML = '<i class="fas fa-triangle-exclamation mr-1"></i> Error: ' + e.message;
    } finally {
        btn.disabled = false; btn.innerHTML = '<i class="fas fa-plug mr-1.5"></i> Tes Koneksi';
    }
}

async function waSendTest() {
    const to  = document.getElementById('wa-test-to').value.trim();
    const msg = document.getElementById('wa-test-message').value.trim();
    const btn = document.getElementById('wa-send-btn');
    const box = document.getElementById('wa-send-result');
    if (!to) { alert('Isi nomor tujuan dulu'); return; }
    btn.disabled = true; btn.innerHTML = '<i class="fas fa-circle-notch fa-spin mr-1.5"></i> Mengirim…';
    box.className = 'text-sm px-4 py-2.5 rounded-lg bg-gray-50 text-gray-500'; box.classList.remove('hidden');
    box.textContent = 'Mengirim ke ' + to + '…';
    try {
        const res = await fetch(WA_SEND_URL, {
            method:'POST',
            headers:{'Content-Type':'application/json','X-CSRF-TOKEN':CSRF,'Accept':'application/json'},
            credentials:'same-origin',
            body: JSON.stringify({ to, message: msg }),
        });
        const d = await res.json();
        box.className = 'text-sm px-4 py-2.5 rounded-lg ' + (d.ok ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-600 border border-red-200');
        box.innerHTML = (d.ok ? '<i class="fas fa-check-circle mr-1"></i> ' : '<i class="fas fa-triangle-exclamation mr-1"></i> ') + d.message;
    } catch (e) {
        box.className = 'text-sm px-4 py-2.5 rounded-lg bg-red-50 text-red-600 border border-red-200';
        box.innerHTML = '<i class="fas fa-triangle-exclamation mr-1"></i> Error: ' + e.message;
    } finally {
        btn.disabled = false; btn.innerHTML = '<i class="fas fa-paper-plane mr-1.5"></i> Kirim Pesan Tes';
    }
}
</script>
@endpush
@endsection

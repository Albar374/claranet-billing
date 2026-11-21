@extends('layouts.app')
@section('title', 'Pengaturan AI Assistant')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-gear mr-1"></i> Pengaturan</span>
<i class="fas fa-chevron-right text-xs mx-1 text-gray-400"></i>
<span class="text-gray-600">AI Assistant</span>
@endsection

@section('content')
<div class="max-w-2xl space-y-5">

    @if(session('success'))
    <div class="flex items-center gap-3 px-4 py-3 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-blue-50 grid place-items-center">
                <i class="fas fa-robot text-blue-500"></i>
            </div>
            <div>
                <h2 class="font-bold text-gray-800">AI Assistant</h2>
                <p class="text-xs text-gray-500">Backend via 9Router (proxy OpenAI-compatible)</p>
            </div>
        </div>

        <form method="POST" action="{{ route('ai-settings.update') }}" class="p-6 space-y-5">
            @csrf

            {{-- Aktif/nonaktif --}}
            <label class="flex items-center gap-3 cursor-pointer">
                <input type="hidden" name="ai_enabled" value="0">
                <input type="checkbox" name="ai_enabled" value="1" {{ $enabled ? 'checked' : '' }}
                       class="w-5 h-5 text-blue-600 rounded border-gray-300 focus:ring-blue-500">
                <span class="text-sm font-medium text-gray-700">Aktifkan AI Assistant</span>
            </label>

            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Server / Base URL <span class="text-red-500">*</span></label>
                <input type="text" name="ai_base_url" value="{{ old('ai_base_url', $baseUrl) }}" required
                       placeholder="http://localhost:20128/v1"
                       class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                <p class="text-xs text-gray-400 mt-1">Alamat 9Router. Default port 20128. Sertakan <code>/v1</code> di akhir.</p>
                @error('ai_base_url')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">API Key</label>
                <input type="password" name="ai_api_key" autocomplete="new-password"
                       placeholder="{{ $hasApiKey ? '•••••••• (tersimpan — kosongkan jika tidak diubah)' : 'Masukkan API key dari dashboard 9Router' }}"
                       class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                <p class="text-xs text-gray-400 mt-1">Bearer token dari dashboard 9Router. Kosongkan untuk mempertahankan key lama.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Model Default <span class="text-red-500">*</span></label>
                    <input type="text" name="ai_model" id="ai_model" value="{{ old('ai_model', $model) }}" required
                           placeholder="cc/claude-sonnet-4.5"
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p class="text-xs text-gray-400 mt-1">Model dipakai default. Klik "Tes Koneksi" untuk lihat daftar.</p>
                    @error('ai_model')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Timeout (detik)</label>
                    <input type="number" name="ai_timeout" value="{{ old('ai_timeout', $timeout) }}" min="10" max="600"
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @error('ai_timeout')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
            </div>

            {{-- Daftar model TAMBAHAN yang dapat dipilih user di modal chat --}}
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Model Lain yang Dapat Dipilih User</label>
                <textarea name="ai_models" id="ai_models" rows="4"
                          placeholder="Satu model per baris atau dipisah koma. Contoh:&#10;cc/claude-haiku-4.5&#10;cc/claude-opus-4-7&#10;ag/gemini-3-flash"
                          class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('ai_models', $modelsRaw) }}</textarea>
                <p class="text-xs text-gray-400 mt-1">Daftar model yang muncul di dropdown chat. Model default otomatis disertakan.</p>
                @error('ai_models')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            {{-- Daftar model hasil tes --}}
            <div id="ai-models-box" class="hidden p-3 bg-gray-50 border border-gray-200 rounded-lg">
                <p class="text-xs font-semibold text-gray-500 mb-2">Model tersedia di 9Router (klik <i class="fas fa-arrow-right text-[10px]"></i> Tambah ke pilihan, atau <i class="fas fa-star text-[10px]"></i> set sebagai Default):</p>
                <div id="ai-models-list" class="flex flex-wrap gap-1.5"></div>
            </div>

            <div id="ai-test-result" class="hidden text-sm px-4 py-2.5 rounded-lg"></div>

            <div class="flex items-center gap-3 pt-2">
                <button type="submit" class="px-5 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700">
                    <i class="fas fa-save mr-1.5"></i> Simpan
                </button>
                <button type="button" onclick="aiTestConn()" id="ai-test-btn"
                        class="px-5 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                    <i class="fas fa-plug mr-1.5"></i> Tes Koneksi
                </button>
                <a href="{{ route('ai-assistant.index') }}"
                   class="ml-auto text-sm text-blue-600 hover:underline">
                    <i class="fas fa-arrow-right mr-1"></i> Buka AI Assistant
                </a>
            </div>
        </form>
    </div>

    <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 text-xs text-blue-900">
        <p class="font-semibold mb-1"><i class="fas fa-circle-info mr-1"></i> Tentang 9Router</p>
        <p>9Router adalah proxy AI (OpenAI-compatible) yang merutekan ke banyak provider. Jalankan dengan Docker
        <code>docker run -d -p 20128:20128 decolua/9router</code> lalu ambil API key dari dashboard-nya.
        AI Assistant punya akses <strong>baca-saja</strong> ke data aplikasi (tidak bisa mengubah data).</p>
    </div>
</div>

@push('scripts')
<script>
const AI_TEST_URL = '{{ route('ai-settings.test') }}';
const AI_CSRF     = '{{ csrf_token() }}';

async function aiTestConn() {
    const btn = document.getElementById('ai-test-btn');
    const box = document.getElementById('ai-test-result');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-circle-notch fa-spin mr-1.5"></i> Menguji…';
    box.className = 'text-sm px-4 py-2.5 rounded-lg bg-gray-50 text-gray-500';
    box.classList.remove('hidden');
    box.textContent = 'Menghubungi 9Router…';

    try {
        const res = await fetch(AI_TEST_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': AI_CSRF, 'Accept': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({
                ai_base_url: document.querySelector('[name=ai_base_url]').value,
                ai_api_key:  document.querySelector('[name=ai_api_key]').value,
            }),
        });
        const data = await res.json();
        box.className = 'text-sm px-4 py-2.5 rounded-lg ' + (data.ok ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-600 border border-red-200');
        box.innerHTML = (data.ok ? '<i class="fas fa-check-circle mr-1"></i> ' : '<i class="fas fa-triangle-exclamation mr-1"></i> ') + data.message;

        const modelsBox = document.getElementById('ai-models-box');
        const list = document.getElementById('ai-models-list');
        if (data.ok && data.models && data.models.length) {
            list.innerHTML = '';
            data.models.forEach(m => {
                const row = document.createElement('div');
                row.className = 'inline-flex items-center bg-white border border-gray-200 rounded-lg overflow-hidden';
                row.innerHTML =
                    '<span class="px-2 py-1 text-xs font-mono text-gray-700">' + m + '</span>'
                  + '<button type="button" title="Set sebagai default" data-act="default" class="px-1.5 py-1 text-amber-500 hover:bg-amber-50 border-l border-gray-200"><i class="fas fa-star text-[10px]"></i></button>'
                  + '<button type="button" title="Tambah ke daftar pilihan" data-act="add" class="px-1.5 py-1 text-blue-600 hover:bg-blue-50 border-l border-gray-200"><i class="fas fa-plus text-[10px]"></i></button>';
                row.querySelector('[data-act=default]').addEventListener('click', () => {
                    document.getElementById('ai_model').value = m;
                });
                row.querySelector('[data-act=add]').addEventListener('click', () => {
                    const ta = document.getElementById('ai_models');
                    const existing = ta.value.split(/[\r\n,]+/).map(s=>s.trim()).filter(Boolean);
                    if (!existing.includes(m)) {
                        ta.value = (ta.value.trim() ? ta.value.trimEnd() + '\n' : '') + m;
                    }
                });
                list.appendChild(row);
            });
            modelsBox.classList.remove('hidden');
        } else {
            modelsBox.classList.add('hidden');
        }
    } catch (e) {
        box.className = 'text-sm px-4 py-2.5 rounded-lg bg-red-50 text-red-600 border border-red-200';
        box.innerHTML = '<i class="fas fa-triangle-exclamation mr-1"></i> Gagal: ' + e.message;
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-plug mr-1.5"></i> Tes Koneksi';
    }
}
</script>
@endpush
@endsection

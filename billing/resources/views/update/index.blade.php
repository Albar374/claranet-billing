@extends('layouts.app')
@section('title', 'Update Aplikasi')

@section('content')
<div class="max-w-2xl mx-auto space-y-5">

    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Info Aplikasi</h1>
            <p class="text-sm text-gray-500 mt-1">Perbarui aplikasi langsung dari repositori GitHub yang terhubung</p>
        </div>
        <a href="{{ route('update.flowchart') }}"
           style="background-color:#4f46e5;color:#fff;"
           class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold rounded-xl hover:opacity-90 transition-opacity shadow-sm">
            <i class="fas fa-diagram-project"></i> Flowchart Sistem
        </a>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-800 rounded-lg px-4 py-3 text-sm flex items-start gap-2">
        <i class="fas fa-check-circle mt-0.5 flex-shrink-0"></i><span>{{ session('success') }}</span>
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-800 rounded-lg px-4 py-3 text-sm flex items-start gap-2">
        <i class="fas fa-circle-xmark mt-0.5 flex-shrink-0"></i><span>{{ session('error') }}</span>
    </div>
    @endif

    @if(!($licenseStatus['valid'] ?? false))
    <div class="bg-red-50 border-2 border-red-200 text-red-800 rounded-xl px-4 py-4 text-sm flex items-start gap-3">
        <i class="fas fa-ban mt-0.5 text-red-500 flex-shrink-0"></i>
        <div>
            <div class="font-semibold">Lisensi aplikasi tidak aktif</div>
            <div class="mt-1">{{ $licenseStatus['message'] ?? 'Token GitHub lisensi tidak valid atau sudah kedaluwarsa.' }}</div>
            <div class="mt-2 text-xs text-red-700">
                Selama lisensi belum valid, modul aplikasi lain dikunci dan hanya halaman ini yang dapat digunakan untuk memperbarui token lisensi.
            </div>
        </div>
    </div>
    @elseif(($licenseStatus['status'] ?? '') === 'grace')
    <div class="bg-yellow-50 border border-yellow-200 text-yellow-800 rounded-xl px-4 py-4 text-sm flex items-start gap-3">
        <i class="fas fa-triangle-exclamation mt-0.5 text-yellow-500 flex-shrink-0"></i>
        <div>
            <div class="font-semibold">Verifikasi lisensi sedang memakai cache</div>
            <div class="mt-1">{{ $licenseStatus['message'] }}</div>
        </div>
    </div>
    @endif

    {{-- Cek Versi --}}
    <div class="bg-white rounded-xl border border-gray-200 p-5 space-y-4">
        <h2 class="font-semibold text-gray-800 text-sm uppercase tracking-wide text-gray-500">Pembaruan GitHub</h2>

        <div class="grid grid-cols-2 gap-3">
            <div class="bg-gray-50 rounded-lg p-4 text-center">
                <p class="text-xs text-gray-500 mb-1">Versi Terpasang</p>
                <p class="text-2xl font-bold text-gray-900">v{{ $currentVersion }}</p>
            </div>
            <div class="bg-gray-50 rounded-lg p-4 text-center">
                <p class="text-xs text-gray-500 mb-1">Versi Terbaru</p>
                <p class="text-2xl font-bold text-gray-400" id="latest-version">—</p>
            </div>
        </div>

        {{-- Status hasil cek --}}
        <div id="check-result" class="hidden space-y-3">
            <div id="status-error" class="hidden bg-red-50 border border-red-200 rounded-lg px-4 py-3 text-sm text-red-800 flex items-start gap-2">
                <i class="fas fa-circle-xmark mt-0.5 flex-shrink-0"></i>
                <span id="error-msg"></span>
            </div>
            <div id="status-uptodate" class="hidden bg-green-50 border border-green-200 rounded-lg px-4 py-3 text-sm text-green-800 flex items-center gap-2">
                <i class="fas fa-check-circle"></i> Aplikasi sudah menggunakan versi terbaru.
            </div>
            <div id="status-hasupdate" class="hidden bg-yellow-50 border border-yellow-200 rounded-lg px-4 py-3 text-sm text-yellow-800 flex items-center gap-2">
                <i class="fas fa-arrow-up-from-bracket"></i>
                <span>Tersedia pembaruan ke versi <strong id="new-version-label"></strong>
                    <span id="published-label" class="text-xs font-normal ml-1 text-yellow-600"></span>
                </span>
            </div>

            {{-- Changelog --}}
            <div id="changelog-section" class="hidden">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Changelog</p>
                <div id="changelog-body" class="bg-gray-50 border border-gray-200 rounded-lg p-3 text-sm text-gray-700 whitespace-pre-wrap max-h-40 overflow-y-auto font-mono text-xs"></div>
            </div>

            {{-- Tombol update --}}
            <div id="update-btn-wrap" class="hidden">
                <button type="button" onclick="startUpdate()"
                        id="update-btn"
                        class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium py-2.5 px-4 rounded-lg text-sm flex items-center justify-center gap-2">
                    <i class="fas fa-cloud-arrow-down"></i>
                    Update dari GitHub ke Versi <span id="btn-version" class="ml-1"></span>
                </button>
            </div>
        </div>

        {{-- Progress Panel --}}
        <div id="progress-panel" class="hidden space-y-3">
            <div class="flex items-center justify-between text-sm">
                <span class="font-medium text-gray-700" id="progress-label">Memulai update...</span>
                <span class="font-bold text-blue-600" id="progress-pct">0%</span>
            </div>
            <div class="w-full bg-gray-100 rounded-full h-4 overflow-hidden">
                <div id="progress-bar"
                     class="h-4 rounded-full transition-all duration-500 ease-out bg-blue-600"
                     style="width: 0%"></div>
            </div>
            <p class="text-xs text-gray-400 flex items-center gap-1.5">
                <i class="fas fa-circle-info"></i>
                Jangan tutup halaman ini selama proses update berjalan.
            </p>
        </div>

        {{-- Result setelah update --}}
        <div id="update-result" class="hidden"></div>

        <button onclick="checkUpdate()" id="check-btn"
                class="w-full border border-gray-300 hover:bg-gray-50 text-gray-700 font-medium py-2.5 px-4 rounded-lg text-sm flex items-center justify-center transition-colors">
            <i class="fas fa-rotate mr-2"></i> Cek Pembaruan
        </button>
    </div>

    {{-- Pengembang --}}
    <div class="bg-white rounded-xl border border-gray-200 p-5">
        <h2 class="font-semibold text-sm uppercase tracking-wide text-gray-500 mb-4">Pengembang</h2>
        <div class="flex items-center gap-4">
            <img src="https://github.com/rglprnm.png"
                 alt="Ragil Purnomo"
                 class="w-14 h-14 rounded-full border-2 border-gray-200 flex-shrink-0">
            <div class="min-w-0">
                <p class="font-semibold text-gray-800">Ragil Purnomo</p>
                <p class="text-xs text-gray-500 mt-0.5">Developer &amp; Maintainer</p>
                <a href="https://github.com/rglprnm" target="_blank"
                   class="inline-flex items-center gap-1.5 mt-2 text-xs font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 px-2.5 py-1 rounded-lg transition-colors">
                    <i class="fab fa-github"></i> rglprnm
                </a>
            </div>
        </div>
    </div>

    {{-- Repository --}}
    <div class="bg-white rounded-xl border border-gray-200 p-5">
        <h2 class="font-semibold text-sm uppercase tracking-wide text-gray-500 mb-4">Sumber Update</h2>
        <form method="POST" action="{{ route('update.settings') }}" class="space-y-4">
            @csrf
            <div>
                <label for="update_github_repo" class="block text-sm font-medium text-gray-700 mb-1">Repository GitHub</label>
                <input
                    type="text"
                    id="update_github_repo"
                    name="update_github_repo"
                    value="{{ old('update_github_repo', $repoInput) }}"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm font-mono focus:border-blue-500 focus:ring-blue-500"
                    placeholder="https://github.com/rglprnm/billgate.git atau owner/repo">
                @error('update_github_repo')
                <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="license_github_repo" class="block text-sm font-medium text-gray-700 mb-1">Repository Lisensi <span class="text-gray-400 font-normal">(opsional)</span></label>
                <input
                    type="text"
                    id="license_github_repo"
                    name="license_github_repo"
                    value="{{ old('license_github_repo', \App\Models\Setting::get('license_github_repo', '')) }}"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm font-mono focus:border-blue-500 focus:ring-blue-500"
                    placeholder="Kosongkan = sama dengan Repository GitHub">
                <p class="text-xs text-gray-500 mt-1">Repo yang dicek token untuk validasi lisensi. Isi bila repo update privat milik akun lain (update lewat deploy key).</p>
                @error('license_github_repo')
                <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="update_github_token" class="block text-sm font-medium text-gray-700 mb-1">GitHub Token</label>
                {{-- Token rahasia: nilainya tidak pernah dirender ke halaman (tidak bisa dilihat/dicopy).
                     Disimpan terenkripsi. Kosongkan kolom = token lama tetap dipakai. --}}
                @if($hasToken)
                <div class="mb-2 flex items-center gap-2 rounded-lg bg-green-50 border border-green-200 px-3 py-2 text-xs text-green-800">
                    <i class="fas fa-lock"></i>
                    <span>Token tersimpan terenkripsi (berakhiran <span class="font-mono">{{ $tokenInput }}</span>). Isi kolom di bawah hanya bila ingin mengganti.</span>
                </div>
                @endif
                <input
                    type="password"
                    id="update_github_token"
                    name="update_github_token"
                    value=""
                    autocomplete="new-password"
                    spellcheck="false"
                    data-lpignore="true" data-1p-ignore
                    oncopy="return false" oncut="return false"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm font-mono focus:border-blue-500 focus:ring-blue-500"
                    placeholder="{{ $hasToken ? 'Kosongkan untuk tetap memakai token tersimpan' : 'Kosongkan jika repo publik tanpa token' }}">
                @error('update_github_token')
                <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center justify-between gap-3 rounded-lg bg-blue-50 border border-blue-100 px-3 py-3">
                <p class="text-xs text-blue-800">
                    Perubahan di sini langsung dipakai oleh fitur cek update dan update aplikasi.
                </p>
                <button
                    type="submit"
                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">
                    <i class="fas fa-save"></i>
                    Simpan Pengaturan
                </button>
            </div>
        </form>

        @if(!$hasToken)
        <div class="mt-3 bg-yellow-50 border border-yellow-200 rounded-lg px-3 py-2.5 text-xs text-yellow-800 flex items-start gap-2">
            <i class="fas fa-triangle-exclamation mt-0.5 flex-shrink-0"></i>
            <span>Repo publik tetap bisa dicek tanpa token. Tambahkan <code class="bg-yellow-100 px-1 rounded font-mono">UPDATE_GITHUB_TOKEN=ghp_xxxxx</code> di file <strong>.env</strong> jika nanti repo dibuat private atau untuk menghindari batas rate limit GitHub.</span>
        </div>
        @endif
    </div>

</div>

<script>
const CSRF         = '{{ csrf_token() }}';
const CHECK_URL    = '{{ route("update.check") }}';
const APPLY_URL    = '{{ route("update.apply") }}';
const PROGRESS_URL = '{{ route("update.progress") }}';

function el(id) { return document.getElementById(id); }

function showError(msg) {
    el('check-result').classList.remove('hidden');
    el('status-error').classList.remove('hidden');
    el('status-uptodate').classList.add('hidden');
    el('status-hasupdate').classList.add('hidden');
    el('update-btn-wrap').classList.add('hidden');
    el('error-msg').textContent = msg;
    el('latest-version').textContent = '—';
}

async function checkUpdate() {
    const btn = el('check-btn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-rotate fa-spin mr-2"></i> Memeriksa...';
    el('check-result').classList.add('hidden');
    el('update-result').classList.add('hidden');

    try {
        const res = await fetch(CHECK_URL);
        if (!res.ok) { showError('Server error: HTTP ' + res.status); return; }
        const data = await res.json();

        if (data.error) { showError(data.error); return; }

        el('check-result').classList.remove('hidden');
        el('status-error').classList.add('hidden');
        el('latest-version').textContent = 'v' + (data.latest ?? '—');

        if (data.has_update) {
            el('status-uptodate').classList.add('hidden');
            el('status-hasupdate').classList.remove('hidden');
            el('new-version-label').textContent = data.latest;
            el('btn-version').textContent        = data.latest;
            el('update-btn-wrap').classList.remove('hidden');

            if (data.published) {
                const d = new Date(data.published);
                el('published-label').textContent = '(' + d.toLocaleDateString('id-ID', {day:'2-digit',month:'short',year:'numeric'}) + ')';
            }
            if (data.changelog) {
                el('changelog-section').classList.remove('hidden');
                el('changelog-body').textContent = data.changelog;
            }
        } else {
            el('status-uptodate').classList.remove('hidden');
            el('status-hasupdate').classList.add('hidden');
            el('update-btn-wrap').classList.add('hidden');
        }
    } catch (e) {
        showError('Gagal menghubungi server: ' + e.message);
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-rotate mr-2"></i> Cek Pembaruan';
    }
}

// ── Progress polling ──────────────────────────────────────────────────────────
let pollTimer = null;
// asyncMode = true saat update dijalankan updater host (Docker): proses berlanjut
// di latar belakang & container app/web bisa di-recreate, jadi penyelesaian
// ditentukan oleh polling progress (status 'done'/'error'), bukan respons POST.
let asyncMode = false;

function setProgress(pct, label) {
    el('progress-bar').style.width = pct + '%';
    el('progress-pct').textContent  = pct + '%';
    el('progress-label').textContent = label;

    const bar = el('progress-bar');
    bar.classList.remove('bg-blue-600', 'bg-green-500', 'bg-red-500');
    if (pct === 100) {
        bar.classList.add('bg-green-500');
        el('progress-pct').className = 'font-bold text-green-600';
    } else if (pct === 0 && label !== 'Memulai update...') {
        bar.classList.add('bg-red-500');
        el('progress-pct').className = 'font-bold text-red-600';
    } else {
        bar.classList.add('bg-blue-600');
        el('progress-pct').className = 'font-bold text-blue-600';
    }
}

function startPoll() {
    pollTimer = setInterval(async () => {
        try {
            const res  = await fetch(PROGRESS_URL);
            const data = await res.json();
            setProgress(data.percent ?? 0, data.message ?? '');
            if (data.status === 'done' || data.status === 'error') {
                clearInterval(pollTimer);
                pollTimer = null;
                // Mode host: respons POST sudah lama selesai; hasil akhir dari sini.
                if (asyncMode) {
                    if (data.status === 'done') {
                        el('update-result').innerHTML = `
                            <div class="bg-green-50 border border-green-200 rounded-lg px-4 py-3 text-sm text-green-800 flex items-start gap-2">
                                <i class="fas fa-check-circle mt-0.5 flex-shrink-0"></i>
                                <span>${data.message} <strong>Halaman akan dimuat ulang dalam 5 detik...</strong></span>
                            </div>`;
                        el('update-result').classList.remove('hidden');
                        setTimeout(() => location.reload(), 5000);
                    } else {
                        el('update-result').innerHTML = `
                            <div class="bg-red-50 border border-red-200 rounded-lg px-4 py-3 text-sm text-red-800 flex items-start gap-2">
                                <i class="fas fa-circle-xmark mt-0.5 flex-shrink-0"></i>
                                <span>${data.message}</span>
                            </div>`;
                        el('update-result').classList.remove('hidden');
                        el('check-btn').classList.remove('hidden');
                    }
                }
            }
        } catch (_) {
            // Saat rebuild, container app/web bisa sejenak tak merespons — abaikan,
            // polling berikutnya akan menyambung lagi.
        }
    }, 600);
}

function startUpdate() {
    confirmDialog('Proses update akan mengganti file aplikasi. Lanjutkan?', async function() {

    el('check-result').classList.add('hidden');
    el('check-btn').classList.add('hidden');
    el('update-result').classList.add('hidden');
    el('progress-panel').classList.remove('hidden');
    setProgress(5, 'Memulai update...');

    startPoll();

    try {
        const res = await fetch(APPLY_URL, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': CSRF,
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
        });

        const data = await res.json();

        // Mode host (Docker): update diproses di latar belakang oleh updater host.
        // Jangan hentikan polling / reload sekarang — progress.json yang menuntaskan.
        if (data.async) {
            asyncMode = true;
            if (!pollTimer) startPoll();
            el('update-result').innerHTML = `
                <div class="bg-blue-50 border border-blue-200 rounded-lg px-4 py-3 text-sm text-blue-800 flex items-start gap-2">
                    <i class="fas fa-circle-info mt-0.5 flex-shrink-0"></i>
                    <span>${data.message}</span>
                </div>`;
            el('update-result').classList.remove('hidden');
            return;
        }

        clearInterval(pollTimer);

        if (data.success) {
            setProgress(100, data.message);
            el('update-result').innerHTML = `
                <div class="bg-green-50 border border-green-200 rounded-lg px-4 py-3 text-sm text-green-800 flex items-start gap-2">
                    <i class="fas fa-check-circle mt-0.5 flex-shrink-0"></i>
                    <span>${data.message} <strong>Halaman akan dimuat ulang dalam 3 detik...</strong></span>
                </div>`;
            el('update-result').classList.remove('hidden');
            setTimeout(() => location.reload(), 3000);
        } else {
            setProgress(0, 'Update gagal');
            el('update-result').innerHTML = `
                <div class="bg-red-50 border border-red-200 rounded-lg px-4 py-3 text-sm text-red-800 flex items-start gap-2">
                    <i class="fas fa-circle-xmark mt-0.5 flex-shrink-0"></i>
                    <span>${data.message}</span>
                </div>`;
            el('update-result').classList.remove('hidden');
            el('check-btn').classList.remove('hidden');
        }
    } catch (e) {
        clearInterval(pollTimer);
        setProgress(0, 'Gagal terhubung ke server');
        el('update-result').innerHTML = `
            <div class="bg-red-50 border border-red-200 rounded-lg px-4 py-3 text-sm text-red-800 flex items-start gap-2">
                <i class="fas fa-circle-xmark mt-0.5 flex-shrink-0"></i>
                <span>Gagal terhubung ke server: ${e.message}</span>
            </div>`;
        el('update-result').classList.remove('hidden');
        el('check-btn').classList.remove('hidden');
    }
    }); // end confirmDialog
}
</script>
@endsection

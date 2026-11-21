@extends('layouts.app')
@section('title', 'RADIUS — Koneksi Server')
@section('breadcrumb')
<span class="text-gray-600">RADIUS</span>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Koneksi Server</span>
@endsection

@section('content')
<div class="space-y-5 max-w-4xl">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">RADIUS — Koneksi Server</h1>
        <p class="text-gray-500 text-sm mt-1">Hubungkan aplikasi ke server daloRADIUS / FreeRADIUS (database RADIUS) untuk autentikasi PPPoE.</p>
    </div>

    @include('radius._nav')

    {{-- Status ringkas --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        @php
            $st = $status ?? ['ok' => false, 'counts' => []];
            $cards = [
                ['label' => 'Status',      'val' => $st['ok'] ? 'Terhubung' : 'Tak terhubung', 'icon' => $st['ok'] ? 'fa-circle-check' : 'fa-circle-xmark', 'color' => $st['ok'] ? 'emerald' : 'red'],
                ['label' => 'User (secret)','val' => $st['counts']['radcheck'] ?? '–',   'icon' => 'fa-user-lock',      'color' => 'blue'],
                ['label' => 'Profile',     'val' => isset($st['counts']['radgroupreply']) ? $st['counts']['radgroupreply'] : '–', 'icon' => 'fa-sliders', 'color' => 'violet'],
                ['label' => 'Sesi Online', 'val' => $st['counts']['online'] ?? '–',      'icon' => 'fa-circle-nodes',   'color' => 'amber'],
            ];
        @endphp
        @foreach($cards as $c)
        <div class="bg-white border border-gray-100 rounded-xl p-4 shadow-sm">
            <div class="flex items-center gap-2 text-{{ $c['color'] }}-500 text-sm"><i class="fas {{ $c['icon'] }}"></i> {{ $c['label'] }}</div>
            <div class="text-xl font-bold text-gray-800 mt-1">{{ $c['val'] }}</div>
        </div>
        @endforeach
    </div>

    {{-- Form konfigurasi --}}
    <form method="POST" action="{{ route('radius.config') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 space-y-5">
        @csrf

        <div class="flex items-start gap-3 p-3 bg-blue-50 border border-blue-200 rounded-xl">
            <input type="checkbox" name="radius_enabled" id="radius_enabled" value="1" class="mt-0.5 w-4 h-4 text-blue-600 rounded" {{ ($config['enabled'] ?? false) ? 'checked' : '' }}>
            <label for="radius_enabled" class="text-sm text-gray-700 flex-1">
                <span class="font-semibold">Aktifkan Integrasi RADIUS</span>
                <span class="block text-[11px] text-gray-500 mt-0.5">Saat aktif, menu Profile/Secret/NAS/Pool membaca &amp; menulis ke database server RADIUS di bawah.</span>
            </label>
        </div>

        <div class="flex items-start gap-3 p-3 bg-emerald-50 border border-emerald-200 rounded-xl">
            <input type="checkbox" name="radius_global_mode" id="radius_global_mode" value="1" class="mt-0.5 w-4 h-4 text-emerald-600 rounded" {{ setting('radius_global_mode', '0') === '1' ? 'checked' : '' }}>
            <label for="radius_global_mode" class="text-sm text-gray-700 flex-1">
                <span class="font-semibold">Mode RADIUS Global (otomatis — tanpa pilih MikroTik)</span>
                <span class="block text-[11px] text-gray-500 mt-0.5">Saat aktif, form tambah/edit pelanggan TIDAK perlu memilih MikroTik — pelanggan baru otomatis auth ke RADIUS pusat. Pelanggan lama yang sudah terkait MikroTik tetap dipertahankan. Aktifkan hanya bila semua NAS sudah pakai RADIUS.</span>
            </label>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Host / IP Server <span class="text-red-500">*</span></label>
                <input type="text" name="radius_db_host" value="{{ old('radius_db_host', $config['host']) }}" required placeholder="mis. 192.168.88.10"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Port <span class="text-red-500">*</span></label>
                <input type="number" name="radius_db_port" value="{{ old('radius_db_port', $config['port']) }}" required placeholder="3306"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Database <span class="text-red-500">*</span></label>
                <input type="text" name="radius_db_name" value="{{ old('radius_db_name', $config['database']) }}" required placeholder="radius"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">User Database <span class="text-red-500">*</span></label>
                <input type="text" name="radius_db_user" value="{{ old('radius_db_user', $config['username']) }}" required placeholder="radius"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Password Database</label>
                <input type="password" name="radius_db_pass" value="" placeholder="{{ ($config['password'] ?? '') !== '' ? '•••••• (biarkan kosong bila tak diubah)' : 'kosong' }}"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                <p class="text-xs text-gray-400 mt-1">Biarkan kosong jika tidak ingin mengubah password yang tersimpan.</p>
            </div>
        </div>

        <div class="flex items-center justify-between gap-3 flex-wrap">
            <button type="button" onclick="testRadius(this)"
                    class="inline-flex items-center gap-2 px-5 py-2.5 bg-white text-gray-700 text-sm font-semibold rounded-xl border border-gray-200 hover:bg-gray-50">
                <i class="fas fa-plug"></i> Tes Koneksi
            </button>
            <button type="submit" class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700">
                <i class="fas fa-save"></i> Simpan Konfigurasi
            </button>
        </div>
        <div id="radius-test-result" class="text-sm hidden"></div>
    </form>

    {{-- Migrasi data billing → RADIUS --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 space-y-4">
        <div class="flex items-start gap-3">
            <div class="w-10 h-10 rounded-lg bg-indigo-100 text-indigo-600 flex items-center justify-center shrink-0"><i class="fas fa-database"></i></div>
            <div class="flex-1">
                <h2 class="font-bold text-gray-800">Migrasi Data ke RADIUS</h2>
                <p class="text-sm text-gray-500 mt-0.5">Salin semua data PPPoE dari billing (<b>perusahaan A &amp; B</b>) ke server RADIUS: <b>Secret</b> pelanggan (radcheck), <b>Profile</b> (radgroupreply), pemetaan user→profile (radusergroup), dan <b>IP Pool</b> (radippool). Satu arah &amp; idempoten — aman diulang. <b>Tidak mengubah</b> data billing.</p>
            </div>
        </div>
        <ul class="text-xs text-gray-500 list-disc pl-5 space-y-0.5">
            <li>Hanya pelanggan dengan PPPoE username &amp; password (pelanggan IP statis dilewati).</li>
            <li>NAS/router tidak dimigrasi (shared-secret tidak tersimpan di billing) — kelola manual di menu NAS.</li>
            <li>Salinan sekali jalan; perubahan pelanggan setelah migrasi tidak otomatis ikut.</li>
        </ul>
        @if(session('radiusMigrateStats'))
            @php($ms = session('radiusMigrateStats'))
            <div class="text-xs bg-indigo-50 border border-indigo-200 rounded-lg p-3 text-indigo-800">
                Hasil terakhir — Profile: <b>{{ $ms['profiles'] }}</b> · Secret baru: <b>{{ $ms['secrets'] }}</b> (diperbarui: {{ $ms['secrets_updated'] }}) · Map profile: <b>{{ $ms['groups'] }}</b> · IP pool: <b>{{ $ms['pool_ips'] }}</b> · UI daloRADIUS: <b>{{ $ms['userinfo'] ?? 0 }}</b> · dilewati: {{ $ms['skipped'] }}.
            </div>
        @endif
        <form id="radius-migrate-form" method="POST" action="{{ route('radius.migrate') }}">
            @csrf
            <button type="button" onclick="confirmMigrate()"
                    @disabled(!($config['enabled'] ?? false))
                    class="inline-flex items-center gap-2 px-6 py-2.5 bg-indigo-600 text-white text-sm font-semibold rounded-xl hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed">
                <i class="fas fa-arrow-right-arrow-left"></i> Migrasikan Data Sekarang
            </button>
            @unless($config['enabled'] ?? false)
                <span class="text-xs text-amber-600 ml-2">Aktifkan &amp; simpan integrasi RADIUS dulu.</span>
            @endunless
        </form>
    </div>

    <div class="bg-gray-50 border border-gray-100 rounded-xl p-4 text-xs text-gray-500 leading-relaxed">
        <strong class="text-gray-600">Catatan:</strong> Nilai di sini terhubung ke <em>database</em> daloRADIUS (bukan halaman web-nya).
        Pastikan user MySQL memiliki akses ke tabel <code>radcheck</code>, <code>radgroupreply</code>, <code>radusergroup</code>, <code>nas</code>, <code>radippool</code>, dan <code>radacct</code>.
        Di sisi MikroTik, arahkan AAA ke server RADIUS ini (<code>/ppp aaa set use-radius=yes</code>) dan daftarkan router pada menu <strong>NAS / Router</strong>.
    </div>
</div>

@push('scripts')
<script>
function testRadius(btn) {
    const box = document.getElementById('radius-test-result');
    const orig = btn.innerHTML;
    btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menguji…';
    box.classList.remove('hidden');
    box.className = 'text-sm px-4 py-3 rounded-xl bg-gray-50 border border-gray-200 text-gray-600';
    box.textContent = 'Menghubungi server…';
    fetch('{{ route('radius.test') }}', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
    })
    .then(r => r.json())
    .then(d => {
        if (d.ok) {
            box.className = 'text-sm px-4 py-3 rounded-xl bg-green-50 border border-green-200 text-green-700';
            box.innerHTML = '<i class="fas fa-circle-check"></i> ' + d.message + (d.latency_ms != null ? ' (' + d.latency_ms + ' ms)' : '');
        } else {
            box.className = 'text-sm px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-700';
            box.innerHTML = '<i class="fas fa-circle-xmark"></i> ' + d.message;
        }
    })
    .catch(e => {
        box.className = 'text-sm px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-700';
        box.textContent = 'Gagal menguji: ' + e;
    })
    .finally(() => { btn.disabled = false; btn.innerHTML = orig; });
}

function confirmMigrate() {
    confirmDialog(
        'Migrasikan semua data PPPoE (secret, profile, IP pool) dari billing ke server RADIUS? Proses menulis ke database RADIUS dan bisa memakan waktu untuk data besar.',
        function () {
            const btn = document.querySelector('#radius-migrate-form button');
            if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memigrasikan…'; }
            document.getElementById('radius-migrate-form').submit();
        },
        'Ya, Migrasikan'
    );
}
</script>
@endpush
@endsection

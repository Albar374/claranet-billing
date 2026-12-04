@extends('layouts.app')
@section('title', 'Profil Voucher')
@section('breadcrumb')
<a href="{{ route('vouchers.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-wifi mr-1"></i> Voucher Hotspot</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Profil Voucher</span>
@endsection

@section('content')
@php
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $blank = [
        'id' => null, 'name' => '', 'mikrotik_device_id' => '', 'hotspot_profile' => 'default', 'hotspot_server' => '',
        'limit_uptime' => '', 'validity_hours' => '', 'quota_mb' => '', 'price' => '', 'mitra_price' => '',
        'code_length' => 6, 'code_format' => 'num', 'prefix' => '', 'user_mode' => 'voucher', 'login_url' => '',
        'color' => '#2563eb', 'mitra_enabled' => true, 'is_active' => true, 'notes' => '',
    ];
@endphp
<div class="space-y-4" x-data="voucherProfiles(@js($blank))">
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Profil Voucher</h1>
            <p class="text-gray-500 text-sm mt-1">Atur paket voucher: router, user-profile hotspot, durasi, kuota, harga jual & harga mitra, format kode.</p>
        </div>
        @if($canEdit)
        <div class="flex items-center gap-2">
            @if(\Illuminate\Support\Facades\Route::has('settings.import'))
            <a href="{{ route('settings.import') }}#form-imp-voucher-profil" title="Impor / ekspor massal lewat Pengaturan › Import Data"
               class="px-3 py-2 rounded-lg bg-white border border-emerald-300 text-emerald-700 text-sm hover:bg-emerald-50"><i class="fas fa-file-import mr-1"></i> Impor</a>
            @endif
            <button type="button" @click="openForm(null)" class="px-3 py-2 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700"><i class="fas fa-plus mr-1"></i> Profil Baru</button>
        </div>
        @endif
    </div>
    @include('vouchers._tabs')

    @if($errors->any())
    <div class="rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Router / User-profile</th>
                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Durasi / Masa Aktif / Kuota</th>
                    <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Harga</th>
                    <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Harga Mitra</th>
                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Kode</th>
                    <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Voucher</th>
                    <th class="px-4 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($profiles as $p)
                <tr class="hover:bg-gray-50 {{ $p->is_active ? '' : 'opacity-50' }}">
                    <td class="px-4 py-2">
                        <span class="inline-block w-2.5 h-2.5 rounded-full mr-1" style="background: {{ $p->color ?: '#2563eb' }}"></span>
                        <span class="font-medium text-gray-800">{{ $p->name }}</span>
                        @if($p->mitra_enabled)<span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-purple-100 text-purple-700">Mitra</span>@endif
                        @unless($p->is_active)<span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-gray-200 text-gray-600">Nonaktif</span>@endunless
                    </td>
                    <td class="px-4 py-2 text-gray-600">{{ $p->device?->name ?? '—' }} / <code>{{ $p->hotspot_profile }}</code></td>
                    <td class="px-4 py-2 text-gray-600">{{ $p->limit_uptime ?: '∞' }} / {{ $p->validityLabel() ?? '—' }} / {{ $p->quotaLabel() ?? '—' }}</td>
                    <td class="px-4 py-2 text-right">{{ $rp($p->price) }}</td>
                    <td class="px-4 py-2 text-right text-gray-600">{{ $rp($p->mitra_price) }}</td>
                    <td class="px-4 py-2 text-xs text-gray-500">{{ $p->prefix }}{{ str_repeat('x', (int) $p->code_length) }} · {{ \App\Models\HotspotVoucherProfile::CODE_FORMATS[$p->code_format] ?? $p->code_format }}</td>
                    <td class="px-4 py-2 text-center">{{ number_format($p->vouchers_count) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">
                        @if($canEdit)
                        <button type="button" @click="openForm(@js($p->only(array_keys($blank))))" class="text-blue-600 hover:text-blue-800 mr-2"><i class="fas fa-pen"></i></button>
                        <form method="POST" action="{{ route('vouchers.profiles.destroy', $p) }}" class="inline" onsubmit="return confirm('Hapus profil {{ $p->name }}? (bila sudah ada voucher, profil hanya dinonaktifkan)')">
                            @csrf @method('DELETE')
                            <button class="text-red-500 hover:text-red-700"><i class="fas fa-trash"></i></button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">Belum ada profil voucher.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($canEdit)
    <div x-show="show" x-cloak class="fixed inset-0 z-50 flex items-start md:items-center justify-center bg-black/40 p-4 overflow-y-auto" @keydown.escape.window="show = false">
        <form method="POST" :action="f.id ? '{{ url('voucher-hotspot/profil') }}/' + f.id : '{{ route('vouchers.profiles.store') }}'"
              class="bg-white rounded-xl shadow-xl w-full max-w-2xl p-5 space-y-4">
            @csrf
            <template x-if="f.id"><input type="hidden" name="_method" value="PUT"></template>
            <h3 class="text-lg font-semibold text-gray-800" x-text="f.id ? 'Edit Profil Voucher' : 'Profil Voucher Baru'"></h3>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nama profil *</label>
                    <input type="text" name="name" x-model="f.name" required maxlength="100" placeholder="Voucher 1 Hari" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Router MikroTik</label>
                    <div class="flex gap-2">
                        <select name="mikrotik_device_id" x-model="f.mikrotik_device_id" class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            <option value="">— Pilih router —</option>
                            @foreach($devices as $d)<option value="{{ $d->id }}">{{ $d->name }} ({{ $d->host }})</option>@endforeach
                        </select>
                        <button type="button" @click="loadRouter()" :disabled="!f.mikrotik_device_id || loading" class="px-3 py-2 rounded-lg border border-gray-300 text-xs hover:bg-gray-50 disabled:opacity-50" title="Ambil user-profile & server hotspot dari router">
                            <i class="fas" :class="loading ? 'fa-spinner fa-spin' : 'fa-download'"></i>
                        </button>
                    </div>
                    <p class="text-[11px] text-red-500 mt-1" x-show="routerErr" x-text="routerErr"></p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Hotspot user-profile *</label>
                    <input type="text" name="hotspot_profile" x-model="f.hotspot_profile" required maxlength="100" list="vp-hs-profiles" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <datalist id="vp-hs-profiles"><template x-for="r in rprofiles" :key="r.name"><option :value="r.name" x-text="r.rate_limit"></option></template></datalist>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Server hotspot (kosong = all)</label>
                    <input type="text" name="hotspot_server" x-model="f.hotspot_server" maxlength="100" list="vp-hs-servers" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <datalist id="vp-hs-servers"><template x-for="s in rservers" :key="s"><option :value="s"></option></template></datalist>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Limit uptime (durasi pakai)</label>
                    <input type="text" name="limit_uptime" x-model="f.limit_uptime" maxlength="30" placeholder="3h / 1d / 1w" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Masa berlaku sejak login pertama (jam)</label>
                    <input type="number" name="validity_hours" x-model="f.validity_hours" min="1" placeholder="mis. 24" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Kuota (MB, opsional)</label>
                    <input type="number" name="quota_mb" x-model="f.quota_mb" min="1" placeholder="kosong = tanpa batas" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Harga jual *</label>
                        <input type="number" name="price" x-model="f.price" required min="0" step="any" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Harga mitra</label>
                        <input type="number" name="mitra_price" x-model="f.mitra_price" min="0" step="any" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Prefix</label>
                        <input type="text" name="prefix" x-model="f.prefix" maxlength="10" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Panjang</label>
                        <input type="number" name="code_length" x-model="f.code_length" min="4" max="16" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Warna</label>
                        <input type="color" name="color" x-model="f.color" class="w-full h-[38px] border border-gray-300 rounded-lg px-1">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Format kode</label>
                    <select name="code_format" x-model="f.code_format" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        @foreach(\App\Models\HotspotVoucherProfile::CODE_FORMATS as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Mode login</label>
                    <select name="user_mode" x-model="f.user_mode" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        @foreach(\App\Models\HotspotVoucherProfile::USER_MODES as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">URL login hotspot (untuk QR)</label>
                    <input type="text" name="login_url" x-model="f.login_url" maxlength="191" placeholder="http://hotspot.lan/login" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                    <input type="text" name="notes" x-model="f.notes" maxlength="1000" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
            </div>
            <div class="flex items-center gap-4 text-sm">
                <label class="inline-flex items-center gap-2"><input type="hidden" name="mitra_enabled" value="0"><input type="checkbox" name="mitra_enabled" value="1" x-model="f.mitra_enabled"> Bisa dibeli mitra</label>
                <label class="inline-flex items-center gap-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" x-model="f.is_active"> Aktif</label>
            </div>
            <p class="text-xs text-gray-500">Contoh kode: <span class="font-mono" x-text="(f.prefix || '') + 'x'.repeat(+f.code_length || 6)"></span>. Durasi format RouterOS: <code>30m</code>, <code>3h</code>, <code>1d</code>, <code>1w</code>.</p>
            <div class="flex justify-end gap-2">
                <button type="button" @click="show = false" class="px-4 py-2 rounded-lg border border-gray-300 text-sm">Batal</button>
                <button class="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700">Simpan</button>
            </div>
        </form>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
function voucherProfiles(blank) {
    return {
        show: false, f: { ...blank }, loading: false, routerErr: '', rprofiles: [], rservers: [],
        openForm(p) {
            this.f = p ? { ...blank, ...p } : { ...blank };
            ['validity_hours', 'quota_mb', 'mikrotik_device_id'].forEach(k => { if (this.f[k] === null) this.f[k] = ''; });
            this.f.mitra_enabled = !!this.f.mitra_enabled; this.f.is_active = !!this.f.is_active;
            this.routerErr = ''; this.show = true;
        },
        async loadRouter() {
            if (!this.f.mikrotik_device_id) return;
            this.loading = true; this.routerErr = '';
            try {
                const r = await fetch('{{ url('voucher-hotspot/router') }}/' + this.f.mikrotik_device_id + '/profil', { headers: { 'Accept': 'application/json' } });
                const j = await r.json();
                if (!j.ok) { this.routerErr = j.message || 'Gagal membaca router.'; return; }
                this.rprofiles = j.profiles || []; this.rservers = j.servers || [];
                if (!this.rprofiles.length) this.routerErr = 'Router tidak punya user-profile hotspot.';
            } catch (e) { this.routerErr = 'Gagal membaca router.'; }
            finally { this.loading = false; }
        },
    };
}
</script>
@endpush

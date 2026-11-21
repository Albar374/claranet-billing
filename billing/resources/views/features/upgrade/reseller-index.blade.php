@extends('layouts.reseller-portal')
@section('title', 'Ubah Paket & Cuti')
@section('header', 'Ubah Paket & Cuti')

@php
    $rp = fn($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $statusOpts = $tab === 'paket'
        ? ['pending' => 'Menunggu', 'applied' => 'Diterapkan', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan', 'all' => 'Semua']
        : ['pending' => 'Menunggu', 'scheduled' => 'Terjadwal', 'active' => 'Sedang Cuti', 'completed' => 'Selesai', 'rejected' => 'Ditolak', 'all' => 'Semua'];
@endphp

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Ubah Paket & Cuti Berlangganan</h1>
        <p class="text-gray-500 text-sm mt-1">Pengajuan upgrade/downgrade dan cuti dari pelanggan Anda. Upgrade menerbitkan invoice selisih prorata; downgrade memberi kredit.</p>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    <div class="grid grid-cols-3 gap-3">
        <div class="bg-white rounded-xl border border-amber-200 p-4"><p class="text-xs text-amber-500 mb-1">Ubah paket menunggu</p><p class="text-xl font-bold text-amber-700">{{ $stats['paket_pending'] }}</p></div>
        <div class="bg-white rounded-xl border border-amber-200 p-4"><p class="text-xs text-amber-500 mb-1">Cuti menunggu</p><p class="text-xl font-bold text-amber-700">{{ $stats['cuti_pending'] }}</p></div>
        <div class="bg-white rounded-xl border border-purple-200 p-4"><p class="text-xs text-purple-500 mb-1">Sedang cuti</p><p class="text-xl font-bold text-purple-700">{{ $stats['cuti_active'] }}</p></div>
    </div>

    {{-- Ubah paket langsung oleh mitra --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4"
         x-data="{ cust: '', opts: [], loading: false, pkg: '',
                   async load() { this.pkg=''; this.opts=[]; if(!this.cust) return; this.loading=true;
                       try { const r = await fetch('{{ url('reseller/ubah-paket/opsi') }}/' + this.cust, {headers:{'Accept':'application/json'}}); const j = await r.json(); this.opts = j.options || []; } catch(e) {}
                       this.loading=false; },
                   rp(v) { return 'Rp ' + Math.round(Math.abs(v)).toLocaleString('id-ID'); } }">
        <h3 class="text-sm font-bold text-gray-700 mb-3"><i class="fas fa-right-left text-blue-500 mr-1"></i> Ubah Paket Pelanggan (langsung)</h3>
        <form method="POST" action="{{ route('reseller.package-changes.quick') }}" class="grid sm:grid-cols-12 gap-2 items-end"
              onsubmit="return confirm('Terapkan ubah paket sekarang? Profil PPPoE akan diubah & selisih prorata ditagihkan/dikreditkan.')">
            @csrf
            <label class="sm:col-span-5 block">
                <span class="block text-[10px] uppercase tracking-wide text-gray-400 mb-1">Pelanggan aktif</span>
                <select name="customer_id" x-model="cust" @change="load()" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">— Pilih pelanggan —</option>
                    @foreach($customers as $c)<option value="{{ $c->id }}">{{ $c->name }} {{ $c->customer_id ? '(' . $c->customer_id . ')' : '' }}</option>@endforeach
                </select>
            </label>
            <label class="sm:col-span-5 block">
                <span class="block text-[10px] uppercase tracking-wide text-gray-400 mb-1">Paket tujuan</span>
                <select name="package_id" x-model="pkg" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white" :disabled="!opts.length">
                    <option value="" x-text="loading ? 'Memuat…' : '— Pilih paket —'"></option>
                    <template x-for="o in opts" :key="o.id">
                        <option :value="o.id" x-text="o.name + ' — ' + rp(o.price) + (o.prorata > 0 ? ' (tagih ' + rp(o.prorata) + ')' : (o.prorata < 0 ? ' (kredit ' + rp(o.prorata) + ')' : ''))"></option>
                    </template>
                </select>
            </label>
            <div class="sm:col-span-2">
                <button class="w-full px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700" :disabled="!pkg">Terapkan</button>
            </div>
        </form>
    </div>

    <div class="flex gap-2">
        @foreach(['paket' => ['fa-right-left', 'Ubah Paket'], 'cuti' => ['fa-umbrella-beach', 'Cuti Berlangganan']] as $k => [$ic, $lbl])
        <a href="{{ route('reseller.package-changes.index', ['tab' => $k]) }}"
           class="px-4 py-2 rounded-xl text-sm font-medium border {{ $tab === $k ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-600 border-gray-300 hover:border-blue-400' }}">
            <i class="fas {{ $ic }} mr-1"></i> {{ $lbl }}
        </a>
        @endforeach
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <form method="GET" action="{{ route('reseller.package-changes.index') }}" class="p-3 border-b border-gray-200 flex gap-2 flex-wrap items-center">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari nama / ID pelanggan…"
                   class="flex-1 min-w-[200px] border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            <select name="status" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach($statusOpts as $v => $l)<option value="{{ $v }}" @selected($status === $v)>{{ $l }}</option>@endforeach
            </select>
            <button class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm"><i class="fas fa-filter"></i></button>
        </form>

        <div class="divide-y divide-gray-100">
        @forelse($rows as $row)
            <div class="p-4 flex flex-col sm:flex-row sm:items-center gap-3">
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        @if($row->customer)
                        <a href="{{ route('reseller.customers.show', $row->customer) }}" class="font-semibold text-gray-800 hover:text-blue-600">{{ $row->customer->name }}</a>
                        @endif
                        <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-medium {{ $row->statusBadge() }}">{{ $row->statusLabel() }}</span>
                    </div>
                    @if($tab === 'paket')
                    <p class="text-sm text-gray-600 mt-1">
                        <span class="font-medium">{{ $row->directionLabel() }}:</span> {{ $row->fromPackage?->name ?? '-' }} ({{ $rp($row->old_price) }}) → <b>{{ $row->toPackage?->name ?? '-' }}</b> ({{ $rp($row->new_price) }})
                    </p>
                    <p class="text-xs text-gray-500">Prorata {{ $row->remaining_days }}/{{ $row->total_days }} hari:
                        <b>{{ $row->prorata_amount < 0 ? 'kredit ' : '' }}{{ $rp(abs($row->prorata_amount)) }}</b>
                        @if($row->invoice) · invoice {{ $row->invoice->invoice_number }}@endif
                        · diajukan {{ $row->created_at->format('d/m/Y H:i') }}</p>
                    @if($row->customer_note)<p class="text-xs text-gray-500"><i class="fas fa-comment"></i> {{ $row->customer_note }}</p>@endif
                    @if($row->apply_log)<p class="text-[11px] text-gray-400 whitespace-pre-line">{{ $row->apply_log }}</p>@endif
                    @else
                    <p class="text-sm text-gray-600 mt-1">Cuti {{ $row->months }} bulan: {{ $row->start_date->isoFormat('D MMM YYYY') }} – {{ $row->end_date->isoFormat('D MMM YYYY') }}</p>
                    <p class="text-xs text-gray-500">{{ $row->reason ?: 'Tanpa alasan' }} · diajukan {{ $row->created_at->format('d/m/Y H:i') }}</p>
                    @endif
                    @if($row->admin_note)<p class="text-xs text-gray-500">Catatan: {{ $row->admin_note }}</p>@endif
                </div>
                <div class="flex gap-2 shrink-0">
                    @if($row->status === 'pending')
                        <form method="POST" onsubmit="return confirm('Setujui dan terapkan sekarang?')"
                              action="{{ $tab === 'paket' ? route('reseller.package-changes.approve', $row) : route('reseller.package-changes.holds.approve', $row) }}">
                            @csrf
                            <button class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-xs hover:bg-emerald-700"><i class="fas fa-check"></i> Setujui</button>
                        </form>
                        <form method="POST" onsubmit="const n = prompt('Alasan penolakan (opsional):'); if (n === null) return false; this.note.value = n; return true;"
                              action="{{ $tab === 'paket' ? route('reseller.package-changes.reject', $row) : route('reseller.package-changes.holds.reject', $row) }}">
                            @csrf <input type="hidden" name="note">
                            <button class="px-3 py-1.5 rounded-lg bg-red-50 text-red-600 border border-red-200 text-xs"><i class="fas fa-times"></i> Tolak</button>
                        </form>
                    @elseif($tab === 'cuti' && in_array($row->status, ['scheduled', 'active'], true))
                        <form method="POST" action="{{ route('reseller.package-changes.holds.cancel', $row) }}"
                              onsubmit="return confirm('{{ $row->status === 'active' ? 'Akhiri cuti & aktifkan kembali sekarang?' : 'Batalkan cuti terjadwal?' }}')">
                            @csrf
                            <button class="px-3 py-1.5 rounded-lg bg-white border border-gray-300 text-gray-700 text-xs">{{ $row->status === 'active' ? 'Akhiri Cuti' : 'Batalkan' }}</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <div class="p-10 text-center text-gray-400 text-sm">Tidak ada data.</div>
        @endforelse
        </div>
        <div class="p-3">{{ $rows->links() }}</div>
    </div>
</div>
@endsection

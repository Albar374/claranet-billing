@extends('layouts.app')
@section('title', 'Ubah Paket & Cuti')
@section('breadcrumb')
<a href="{{ route('customers.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-users mr-1"></i> Pelanggan</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Ubah Paket & Cuti</span>
@endsection

@php
    $rp = fn($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $statusOpts = $tab === 'paket'
        ? ['pending' => 'Menunggu', 'applied' => 'Diterapkan', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan', 'failed' => 'Gagal', 'all' => 'Semua']
        : ['pending' => 'Menunggu', 'scheduled' => 'Terjadwal', 'active' => 'Sedang Cuti', 'completed' => 'Selesai', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan', 'all' => 'Semua'];
@endphp

@section('content')
<div class="space-y-4" x-data="{ showSettings: false }">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Ubah Paket & Cuti Berlangganan</h1>
            <p class="text-gray-500 text-sm mt-1">Pengajuan upgrade/downgrade paket (dengan prorata) dan cuti berlangganan dari pelanggan.</p>
        </div>
        @if($canEdit)
        <button type="button" @click="showSettings = !showSettings"
                class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50">
            <i class="fas fa-sliders"></i> Pengaturan
        </button>
        @endif
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    @if($canEdit)
    <form x-show="showSettings" x-cloak method="POST" action="{{ route('package-changes.settings') }}"
          class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3">
        @csrf
        <h3 class="text-sm font-bold text-gray-700"><i class="fas fa-sliders text-blue-500 mr-1"></i> Pengaturan</h3>
        <div class="grid sm:grid-cols-2 gap-2 text-sm">
            @foreach(['upgrade_portal_enabled', 'upgrade_auto_approve_upgrade', 'upgrade_auto_approve_downgrade', 'upgrade_allow_downgrade', 'upgrade_downgrade_credit', 'upgrade_hold_enabled'] as $k)
            <label class="flex items-center gap-2">
                <input type="checkbox" name="{{ $k }}" value="1" @checked($settings[$k] === '1') class="rounded border-gray-300 text-blue-600">
                <span>{{ \App\Support\Features\Upgrade\PackageChange::SETTINGS[$k][1] }}</span>
            </label>
            @endforeach
        </div>
        <div class="grid sm:grid-cols-3 gap-3 text-sm">
            @foreach(['upgrade_invoice_due_days', 'upgrade_min_prorata', 'upgrade_hold_max_months'] as $k)
            <label class="block">
                <span class="block text-xs text-gray-500 mb-1">{{ \App\Support\Features\Upgrade\PackageChange::SETTINGS[$k][1] }}</span>
                <input type="number" min="0" name="{{ $k }}" value="{{ $settings[$k] }}" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            </label>
            @endforeach
        </div>
        <p class="text-xs text-gray-400">Persetujuan otomatis hanya berlaku untuk pelanggan ISP. Pengajuan pelanggan mitra selalu diproses oleh mitra di portal reseller.
            Upgrade → invoice selisih prorata; downgrade → kredit ke Saldo pelanggan (bila fitur Saldo aktif) atau diskon invoice bulan depan.</p>
        <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
    </form>
    @endif

    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-amber-200 p-4"><p class="text-xs text-amber-500 mb-1">Ubah paket menunggu</p><p class="text-xl font-bold text-amber-700">{{ $stats['paket_pending'] }}</p></div>
        <div class="bg-white rounded-xl border border-amber-200 p-4"><p class="text-xs text-amber-500 mb-1">Cuti menunggu</p><p class="text-xl font-bold text-amber-700">{{ $stats['cuti_pending'] }}</p></div>
        <div class="bg-white rounded-xl border border-purple-200 p-4"><p class="text-xs text-purple-500 mb-1">Sedang cuti</p><p class="text-xl font-bold text-purple-700">{{ $stats['cuti_active'] }}</p></div>
        <div class="bg-white rounded-xl border border-emerald-200 p-4"><p class="text-xs text-emerald-500 mb-1">Ubah paket bulan ini</p><p class="text-xl font-bold text-emerald-700">{{ $stats['applied_month'] }}</p></div>
    </div>

    <div class="flex gap-2">
        @foreach(['paket' => ['fa-right-left', 'Ubah Paket'], 'cuti' => ['fa-umbrella-beach', 'Cuti Berlangganan']] as $k => [$ic, $lbl])
        <a href="{{ route('package-changes.index', ['tab' => $k, 'owner' => $owner]) }}"
           class="px-4 py-2 rounded-xl text-sm font-medium border {{ $tab === $k ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-600 border-gray-300 hover:border-blue-400' }}">
            <i class="fas {{ $ic }} mr-1"></i> {{ $lbl }}
        </a>
        @endforeach
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <form method="GET" action="{{ route('package-changes.index') }}" class="p-3 border-b border-gray-200 flex gap-2 flex-wrap items-center">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="flex items-center gap-2 flex-1 min-w-[220px]">
                <i class="fas fa-search text-gray-400 text-xs"></i>
                <input type="text" name="q" value="{{ $search }}" placeholder="Cari nama / ID pelanggan…"
                       class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
            </div>
            <select name="status" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach($statusOpts as $v => $l)<option value="{{ $v }}" @selected($status === $v)>{{ $l }}</option>@endforeach
            </select>
            <select name="owner" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                <option value="isp" @selected($owner === 'isp')>Pelanggan ISP</option>
                <option value="mitra" @selected($owner === 'mitra')>Pelanggan Mitra (lihat saja)</option>
                <option value="all" @selected($owner === 'all')>Semua</option>
            </select>
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700"><i class="fas fa-filter"></i> Filter</button>
            @unless(auth()->user()?->hidesNominal())
            <a href="{{ route('package-changes.export', ['tab' => $tab, 'status' => $status, 'owner' => $owner, 'q' => $search]) }}"
               class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-sm hover:bg-emerald-700"><i class="fas fa-file-excel"></i> Ekspor Excel</a>
            @endunless
            <span class="text-xs text-gray-400 ml-auto">{{ $rows->total() }} data</span>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200 text-xs text-gray-500 uppercase">
                    @if($tab === 'paket')
                    <tr>
                        <th class="px-3 py-2 text-left">Pelanggan</th>
                        <th class="px-3 py-2 text-left">Perubahan</th>
                        <th class="px-3 py-2 text-right">Prorata</th>
                        <th class="px-3 py-2 text-left">Status</th>
                        <th class="px-3 py-2 text-left">Diajukan</th>
                        <th class="px-3 py-2 text-right">Aksi</th>
                    </tr>
                    @else
                    <tr>
                        <th class="px-3 py-2 text-left">Pelanggan</th>
                        <th class="px-3 py-2 text-left">Periode Cuti</th>
                        <th class="px-3 py-2 text-left">Alasan</th>
                        <th class="px-3 py-2 text-left">Status</th>
                        <th class="px-3 py-2 text-left">Diajukan</th>
                        <th class="px-3 py-2 text-right">Aksi</th>
                    </tr>
                    @endif
                </thead>
                <tbody class="divide-y divide-gray-100">
                @forelse($rows as $row)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-3 py-2">
                            @if($row->customer)
                            <a href="{{ route($row->customer->reseller_id ? 'customers_reseller.show' : 'customers.show', $row->customer) }}" class="font-medium text-blue-600 hover:underline">{{ $row->customer->name }}</a>
                            @else <span class="text-gray-400">(terhapus)</span> @endif
                            <div class="text-xs text-gray-400">{{ $row->customer?->customer_id }}@if($row->reseller) · Mitra {{ $row->reseller->name }}@endif</div>
                        </td>
                        @if($tab === 'paket')
                        <td class="px-3 py-2">
                            <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $row->direction === 'upgrade' ? 'bg-blue-100 text-blue-700' : 'bg-orange-100 text-orange-700' }}">{{ $row->directionLabel() }}</span>
                            <div class="mt-1">{{ $row->fromPackage?->name ?? '-' }} <span class="text-gray-400">({{ $rp($row->old_price) }})</span></div>
                            <div><i class="fas fa-arrow-down text-[10px] text-gray-400"></i> <b>{{ $row->toPackage?->name ?? '-' }}</b> <span class="text-gray-400">({{ $rp($row->new_price) }})</span></div>
                            @if($row->customer_note)<div class="text-xs text-gray-500 mt-1"><i class="fas fa-comment"></i> {{ $row->customer_note }}</div>@endif
                        </td>
                        <td class="px-3 py-2 text-right whitespace-nowrap">
                            <span class="font-semibold {{ $row->prorata_amount < 0 ? 'text-emerald-600' : 'text-gray-800' }}">{{ $row->prorata_amount < 0 ? '−' : '' }}{{ $rp(abs($row->prorata_amount)) }}</span>
                            <div class="text-[11px] text-gray-400">{{ $row->remaining_days }}/{{ $row->total_days }} hari</div>
                            @if($row->invoice)<a href="{{ route('invoices.manual.show', $row->invoice) }}" class="text-[11px] text-blue-600 hover:underline">{{ $row->invoice->invoice_number }}</a>@endif
                        </td>
                        @else
                        <td class="px-3 py-2 whitespace-nowrap">
                            {{ $row->start_date?->isoFormat('D MMM YYYY') }} – {{ $row->end_date?->isoFormat('D MMM YYYY') }}
                            <div class="text-xs text-gray-400">{{ $row->months }} bulan</div>
                        </td>
                        <td class="px-3 py-2 text-xs text-gray-600 max-w-xs">{{ $row->reason ?: '-' }}</td>
                        @endif
                        <td class="px-3 py-2">
                            <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium {{ $row->statusBadge() }}">{{ $row->statusLabel() }}</span>
                            @if($row->admin_note)<div class="text-[11px] text-gray-500 mt-1">{{ $row->admin_note }}</div>@endif
                            @php $logText = $tab === 'paket' ? $row->apply_log : $row->log; @endphp
                            @if($logText)<details class="text-[11px] text-gray-500 mt-1"><summary class="cursor-pointer">Log</summary><pre class="whitespace-pre-wrap font-sans">{{ $logText }}</pre></details>@endif
                        </td>
                        <td class="px-3 py-2 text-xs text-gray-500 whitespace-nowrap">
                            {{ $row->created_at?->format('d/m/Y H:i') }}
                            @if($row->processor)<div>oleh {{ $row->processor->name }}</div>@endif
                        </td>
                        <td class="px-3 py-2 text-right whitespace-nowrap">
                            @if($canEdit && !$row->reseller_id)
                                @if($row->status === 'pending')
                                    <form method="POST" class="inline" onsubmit="return confirm('Setujui dan terapkan pengajuan ini sekarang?')"
                                          action="{{ $tab === 'paket' ? route('package-changes.approve', $row) : route('package-changes.holds.approve', $row) }}">
                                        @csrf
                                        <button class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white text-xs hover:bg-emerald-700"><i class="fas fa-check"></i> Setujui</button>
                                    </form>
                                    <form method="POST" class="inline" onsubmit="const n = prompt('Alasan penolakan (opsional):'); if (n === null) return false; this.note.value = n; return true;"
                                          action="{{ $tab === 'paket' ? route('package-changes.reject', $row) : route('package-changes.holds.reject', $row) }}">
                                        @csrf <input type="hidden" name="note">
                                        <button class="px-2.5 py-1 rounded-lg bg-red-50 text-red-600 border border-red-200 text-xs hover:bg-red-100"><i class="fas fa-times"></i> Tolak</button>
                                    </form>
                                @elseif($tab === 'cuti' && in_array($row->status, ['scheduled', 'active'], true))
                                    <form method="POST" class="inline" onsubmit="return confirm('{{ $row->status === 'active' ? 'Akhiri cuti & aktifkan kembali layanan sekarang?' : 'Batalkan cuti terjadwal ini?' }}')"
                                          action="{{ route('package-changes.holds.cancel', $row) }}">
                                        @csrf
                                        <button class="px-2.5 py-1 rounded-lg bg-white border border-gray-300 text-gray-700 text-xs hover:bg-gray-50">
                                            <i class="fas {{ $row->status === 'active' ? 'fa-play' : 'fa-ban' }}"></i> {{ $row->status === 'active' ? 'Akhiri Cuti' : 'Batalkan' }}
                                        </button>
                                    </form>
                                @endif
                            @elseif($row->reseller_id && $row->status === 'pending')
                                <span class="text-[11px] text-gray-400">Diproses mitra</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-3 py-10 text-center text-gray-400">Tidak ada data.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $rows->links() }}</div>
    </div>
</div>
@endsection

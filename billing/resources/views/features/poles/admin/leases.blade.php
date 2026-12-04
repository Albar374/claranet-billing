@extends('layouts.app')
@section('title', 'Kontrak Sewa Tiang')
@section('breadcrumb')
<a href="{{ route('poles.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-tower-broadcast mr-1"></i> Sewa Tiang &amp; Izin</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">Sewa Tiang</span>
@endsection

@use('App\Support\Features\Poles\Poles')
@section('content')
@php $inp = 'px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500'; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Kontrak Sewa Tiang</h1>
            <p class="text-gray-500 text-sm mt-1">Tagihan per periode = jumlah tiang × harga per tiang. Catat pembayaran untuk memajukan jatuh tempo.</p>
        </div>
        @if($canManage)
        <div class="flex flex-wrap items-center gap-2">
            @if(\Illuminate\Support\Facades\Route::has('settings.import'))
            <a href="{{ route('settings.import') }}#form-imp-kontrak-sewa-tiang" title="Impor kontrak sewa (Excel) di Pengaturan › Import Data"
               class="inline-flex items-center gap-2 px-4 py-2 border border-gray-200 bg-white text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50"><i class="fas fa-file-import"></i> Impor</a>
            @endif
            <a href="{{ route('poles.leases.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-plus"></i> Kontrak Baru</a>
        </div>
        @endif
    </div>

    @include('features.poles.admin._nav', ['current' => 'leases'])

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="GET" class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-end gap-2">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama kontrak / pemilik / nomor..." class="{{ $inp }} flex-1 min-w-[180px]">
            <select name="status" class="{{ $inp }} bg-white">
                <option value="">Semua</option>
                @foreach(['overdue' => 'Lewat jatuh tempo', 'due_soon' => 'Segera jatuh tempo', 'active' => 'Aktif', 'ended' => 'Berakhir', 'cancelled' => 'Dibatalkan'] as $k => $lbl)
                <option value="{{ $k }}" @selected($status === $k)>{{ $lbl }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter"></i></button>
            @unless(auth()->user()?->hidesNominal())
            <a href="{{ route('poles.leases.export', request()->only(['search', 'status'])) }}" class="px-3 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700" title="Ekspor kontrak + pembayaran sewa sesuai filter"><i class="fas fa-file-excel mr-1"></i> Ekspor Excel</a>
            @endunless
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Kontrak</th>
                        <th class="px-4 py-3 text-left">Pemilik</th>
                        <th class="px-4 py-3 text-center">Tiang</th>
                        <th class="px-4 py-3 text-right">Tagihan / Periode</th>
                        <th class="px-4 py-3 text-right">Total Dibayar</th>
                        <th class="px-4 py-3 text-left">Jatuh Tempo</th>
                        <th class="px-4 py-3 text-left">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($leases as $l)
                    <tr class="hover:bg-gray-50 {{ $l->status === 'active' ? '' : 'opacity-60' }}">
                        <td class="px-4 py-3">
                            <a href="{{ route('poles.leases.show', $l->id) }}" class="font-medium text-blue-600 hover:underline">{{ $l->name }}</a>
                            @if($l->contract_number)<span class="block text-xs text-gray-500">No. {{ $l->contract_number }}</span>@endif
                        </td>
                        <td class="px-4 py-3 text-gray-700">{{ $l->lessorLabel() }}<span class="block text-xs text-gray-500">{{ $l->lessor_name }}</span></td>
                        <td class="px-4 py-3 text-center">{{ $l->billedPoles() }}</td>
                        <td class="px-4 py-3 text-right">{{ Poles::rp($l->periodAmount()) }}<span class="block text-xs text-gray-500">{{ $l->periodLabel() }}</span></td>
                        <td class="px-4 py-3 text-right text-gray-600">{{ Poles::rp($l->paid_total ?? 0) }}</td>
                        <td class="px-4 py-3">
                            {{ $l->next_due_date?->format('d/m/Y') ?? '-' }}
                            @if($l->status === 'active' && $l->next_due_date)
                            @php $dd = $l->daysToDue(); @endphp
                            <span class="block text-xs {{ $dd < 0 ? 'text-red-600 font-semibold' : 'text-gray-500' }}">{{ $dd < 0 ? 'lewat ' . abs($dd) . ' hari' : ($dd === 0 ? 'hari ini' : $dd . ' hari lagi') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">@include('features.poles.admin._state', ['state' => $l->dueState()])</td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400">Belum ada kontrak sewa tiang.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $leases->links() }}</div>
    </div>
</div>
@endsection

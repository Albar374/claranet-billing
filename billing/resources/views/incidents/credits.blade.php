@extends('layouts.app')
@section('title', 'Kredit Kompensasi')
@section('breadcrumb')
<span class="text-gray-400">Tiket</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<a href="{{ route('incidents.index') }}" class="text-gray-400 hover:text-gray-600">Insiden Gangguan</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Kompensasi</span>
@endsection

@php $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'); @endphp

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Kredit Kompensasi</h1>
        <p class="text-gray-500 text-sm mt-1">Kredit "menunggu invoice" dipotong otomatis saat invoice berikutnya pelanggan terbit.</p>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm"><i class="fas fa-check-circle mr-1"></i> {{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm"><i class="fas fa-exclamation-circle mr-1"></i> {{ session('error') }}</div>@endif

    <div class="grid grid-cols-2 gap-3 max-w-xl">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4"><p class="text-xs text-gray-500">Belum terpakai</p><p class="text-xl font-bold text-orange-600 mt-1">{{ $rp($sum['pending']) }}</p></div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4"><p class="text-xs text-gray-500">Sudah terpakai</p><p class="text-xl font-bold text-green-600 mt-1">{{ $rp($sum['applied']) }}</p></div>
    </div>

    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-3 flex flex-wrap items-center gap-2">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari pelanggan…" class="flex-1 min-w-[180px] border border-gray-200 rounded-lg px-3 py-2 text-sm">
        <select name="status" class="border border-gray-200 rounded-lg px-3 py-2 text-sm">
            <option value="">Semua status</option>
            @foreach(\App\Models\CreditNote::STATUS_LABELS as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach
        </select>
        <button class="px-4 py-2 bg-gray-800 text-white text-sm rounded-lg"><i class="fas fa-filter mr-1"></i> Filter</button>
        @unless(auth()->user()?->hidesNominal())
        <a href="{{ route('incidents.credits.export', request()->only(['q', 'status'])) }}"
           class="inline-flex items-center gap-1 px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-lg">
            <i class="fas fa-file-excel"></i> Ekspor Excel
        </a>
        @endunless
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Pelanggan</th><th class="px-4 py-3 text-left">Insiden</th>
                        <th class="px-4 py-3 text-right">Nominal</th><th class="px-4 py-3 text-right">Sisa</th>
                        <th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-left">Invoice</th><th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($credits as $cn)
                    <tr>
                        <td class="px-4 py-2"><p class="font-medium text-gray-800">{{ $cn->customer?->name ?? '-' }}</p><p class="text-xs text-gray-400">{{ $cn->customer?->customer_id }}</p></td>
                        <td class="px-4 py-2 text-xs">
                            @if($cn->incident)<a href="{{ route('incidents.show', $cn->incident) }}" class="text-blue-600 hover:underline">{{ $cn->incident->code }}</a>@else - @endif
                            <p class="text-gray-400">{{ $cn->days }} hari · {{ $cn->method === 'wallet' ? 'saldo' : 'invoice' }}</p>
                        </td>
                        <td class="px-4 py-2 text-right">{{ $rp($cn->amount) }}</td>
                        <td class="px-4 py-2 text-right">{{ $rp($cn->remaining) }}</td>
                        <td class="px-4 py-2">
                            <span class="text-xs font-semibold px-2 py-1 rounded-full {{ ['pending' => 'bg-orange-100 text-orange-700', 'applied' => 'bg-green-100 text-green-700', 'cancelled' => 'bg-gray-100 text-gray-500'][$cn->status] ?? 'bg-gray-100' }}">{{ \App\Models\CreditNote::STATUS_LABELS[$cn->status] ?? $cn->status }}</span>
                        </td>
                        <td class="px-4 py-2 text-xs text-gray-600">{{ $cn->invoice?->invoice_number ?? '-' }}</td>
                        <td class="px-4 py-2 text-right">
                            @if($canEdit && $cn->status === 'pending')
                            <form method="POST" action="{{ route('incidents.credits.destroy', $cn) }}" onsubmit="return confirm('Batalkan kredit ini?')">
                                @csrf @method('DELETE')
                                <button class="text-xs text-red-600 hover:underline">Batalkan</button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Belum ada kredit kompensasi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($credits->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $credits->links() }}</div>@endif
    </div>
</div>
@endsection

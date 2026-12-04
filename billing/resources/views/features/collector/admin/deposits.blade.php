@extends('layouts.app')
@section('title', 'Setoran Kolektor')
@section('breadcrumb')
<a href="{{ route('collector.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-person-walking mr-1"></i> Kolektor Lapangan</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-400">Setoran</span>
@endsection

@use('App\Support\Features\Collector\Collector')
@use('App\Support\Features\Collector\CollectorDeposit')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $tone = ['pending' => 'bg-yellow-100 text-yellow-700', 'approved' => 'bg-green-100 text-green-700', 'rejected' => 'bg-red-100 text-red-700'];
@endphp
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Setoran Kolektor</h1>
        <p class="text-gray-500 text-sm mt-1">Hitung uang yang diserahkan kolektor lalu isi <b>jumlah diterima</b>. Selisih = diterima − tertagih (negatif berarti kurang setor). Menolak setoran mengembalikan tagihannya ke kolektor untuk disetor ulang.</p>
    </div>

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 sm:grid-cols-5 gap-3 items-end">
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select name="status" class="{{ $inp }} bg-white">
                <option value="all" @selected(!array_key_exists($status, CollectorDeposit::STATUSES))>Semua</option>
                @foreach(CollectorDeposit::STATUSES as $k => $l)
                <option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Kolektor</label>
            <select name="user_id" class="{{ $inp }} bg-white">
                <option value="">Semua</option>
                @foreach($users as $u)
                <option value="{{ $u->id }}" @selected((int) request('user_id') === $u->id)>{{ $u->name }}</option>
                @endforeach
            </select>
        </div>
        <div><label class="block text-xs font-medium text-gray-600 mb-1">Dari</label><input type="date" name="from" value="{{ request('from') }}" class="{{ $inp }}"></div>
        <div><label class="block text-xs font-medium text-gray-600 mb-1">Sampai</label><input type="date" name="to" value="{{ request('to') }}" class="{{ $inp }}"></div>
        <div class="flex flex-wrap gap-2">
            <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter mr-1"></i> Tampilkan</button>
            @unless(auth()->user()?->hidesNominal())
            <a href="{{ route('collector.deposits.export', array_filter(['status' => $status, 'user_id' => request('user_id'), 'from' => request('from'), 'to' => request('to')], fn ($v) => $v !== null && $v !== '')) }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700" title="Ekspor setoran + selisih sesuai filter">
                <i class="fas fa-file-excel"></i> Ekspor Excel</a>
            @endunless
        </div>
    </form>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['Tertagih', Collector::rp($totals->expected ?? 0), 'text-gray-800'],
            ['Diserahkan', Collector::rp($totals->declared ?? 0), 'text-gray-800'],
            ['Diterima', Collector::rp($totals->received ?? 0), 'text-green-600'],
            ['Selisih', Collector::rp($totals->variance ?? 0), (float) ($totals->variance ?? 0) < 0 ? 'text-red-600' : 'text-gray-800'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr>
                    <th class="px-4 py-3 text-left">No. / Kolektor</th>
                    <th class="px-4 py-3 text-left">Tanggal</th>
                    <th class="px-4 py-3 text-center">Tagihan</th>
                    <th class="px-4 py-3 text-right">Tertagih</th>
                    <th class="px-4 py-3 text-right">Diserahkan</th>
                    <th class="px-4 py-3 text-right">Diterima / Selisih</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($deposits as $d)
                <tr class="align-top" x-data="{ reject: false }">
                    <td class="px-4 py-3">
                        <a href="{{ route('collector.deposits.show', $d->id) }}" class="font-medium text-blue-600 hover:underline">{{ $d->number }}</a>
                        <p class="text-xs text-gray-500">{{ $d->user?->name ?? '-' }}</p>
                        @if($d->note)<p class="text-xs text-gray-400 italic">"{{ $d->note }}"</p>@endif
                    </td>
                    <td class="px-4 py-3">{{ $d->deposit_date?->format('d/m/Y') }}<p class="text-xs text-gray-400">{{ $d->created_at?->format('d/m H:i') }}</p></td>
                    <td class="px-4 py-3 text-center">{{ $d->collections_count }}</td>
                    <td class="px-4 py-3 text-right">{{ Collector::rp($d->expected_amount) }}</td>
                    <td class="px-4 py-3 text-right">{{ Collector::rp($d->declared_amount) }}
                        @if($d->declaredVariance() != 0.0)<p class="text-xs {{ $d->declaredVariance() < 0 ? 'text-red-600' : 'text-green-600' }}">{{ Collector::rp($d->declaredVariance()) }}</p>@endif
                    </td>
                    <td class="px-4 py-3 text-right">
                        @if($d->status === 'approved')
                            {{ Collector::rp($d->received_amount) }}
                            <p class="text-xs {{ (float) $d->variance < 0 ? 'text-red-600 font-semibold' : ((float) $d->variance > 0 ? 'text-green-600' : 'text-gray-400') }}">{{ (float) $d->variance == 0.0 ? 'sesuai' : Collector::rp($d->variance) }}</p>
                        @else - @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        <span class="px-2 py-0.5 rounded-full text-xs {{ $tone[$d->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $d->statusLabel() }}</span>
                        @if($d->reviewer)<p class="text-xs text-gray-400 mt-0.5">{{ $d->reviewer->name }}</p>@endif
                        @if($d->review_note)<p class="text-xs text-gray-400">{{ $d->review_note }}</p>@endif
                    </td>
                    <td class="px-4 py-3 min-w-[16rem]">
                        @if($canManage && $d->status === 'pending')
                        <form method="POST" action="{{ route('collector.deposits.update', $d->id) }}" class="flex flex-wrap gap-1.5" x-show="!reject"
                              onsubmit="return confirm('Terima setoran dengan jumlah ini?');">
                            @csrf @method('PUT')
                            <input type="number" name="received_amount" value="{{ (int) round((float) $d->declared_amount) }}" min="0" step="1" required class="w-28 px-2 py-1 border border-gray-300 rounded-lg text-sm">
                            <input type="text" name="review_note" maxlength="255" placeholder="Catatan" class="w-28 px-2 py-1 border border-gray-300 rounded-lg text-sm">
                            <button type="submit" class="px-2.5 py-1 bg-green-600 text-white text-xs rounded-lg hover:bg-green-700"><i class="fas fa-check"></i> Terima</button>
                            <button type="button" @click="reject = true" class="px-2.5 py-1 bg-red-50 text-red-700 text-xs rounded-lg hover:bg-red-100">Tolak</button>
                        </form>
                        <form method="POST" action="{{ route('collector.deposits.reject.update', $d->id) }}" class="flex flex-wrap gap-1.5" x-show="reject" x-cloak>
                            @csrf @method('PUT')
                            <input type="text" name="review_note" maxlength="255" required placeholder="Alasan penolakan" class="w-44 px-2 py-1 border border-gray-300 rounded-lg text-sm">
                            <button type="submit" class="px-2.5 py-1 bg-red-600 text-white text-xs rounded-lg hover:bg-red-700">Tolak</button>
                            <button type="button" @click="reject = false" class="px-2.5 py-1 text-gray-500 text-xs">Batal</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="px-4 py-6 text-center text-gray-400">Tidak ada setoran.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div>{{ $deposits->links() }}</div>
</div>
@endsection

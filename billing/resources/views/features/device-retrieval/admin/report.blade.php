@extends('layouts.app')
@section('title', 'Laporan Penarikan Perangkat')
@section('breadcrumb')
<a href="{{ route('device-retrieval.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-truck-ramp-box mr-1"></i> Penarikan Perangkat</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">Laporan</span>
@endsection

@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $rp = fn ($v) => \App\Support\Features\DeviceRetrieval\DeviceRetrieval::rp($v);
    $titles = ['outstanding' => 'Perangkat Belum Kembali', 'lost' => 'Perangkat Hilang', 'refused' => 'Pelanggan Menolak Mengembalikan'];
@endphp
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">{{ $titles[$tab] }}</h1>
        <p class="text-gray-500 text-sm mt-1">
            @if($tab === 'outstanding')
                Perangkat dari tugas tarik yang belum dicatat hasilnya. Umur dihitung sejak tugas dibuat.
            @elseif($tab === 'lost')
                Perangkat yang dinyatakan hilang beserta nilainya. Tagihan dibuat manual lewat Invoice Manual.
            @else
                Perangkat yang tidak diserahkan pelanggan.
            @endif
        </p>
    </div>

    @include('features.device-retrieval.admin._nav', ['current' => $tab])

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['Belum Kembali', number_format($summary['outstanding']), $rp($summary['outstanding_value'])],
            ['Hilang', number_format($summary['lost']), $rp($summary['lost_value'])],
            ['Hilang Perlu Ditagih', number_format($summary['to_charge']), $rp($summary['to_charge_value'])],
            ['Pelanggan Menolak', number_format($summary['refused']), null],
        ] as [$label, $val, $sub])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold text-gray-800">{{ $val }}</p>
            @if($sub)<p class="text-xs text-gray-400">{{ $sub }}</p>@endif
        </div>
        @endforeach
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="GET" class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-end gap-3">
            <input type="hidden" name="tab" value="{{ $tab }}">
            @if($tab === 'outstanding')
            <div>
                <label class="block text-xs text-gray-500 mb-1">Umur</label>
                <select name="aging" class="{{ $inp }}">
                    <option value="">Semua</option>
                    @foreach(array_keys(\App\Support\Features\DeviceRetrieval\DeviceRetrieval::AGING) as $b)
                    <option value="{{ $b }}" @selected($aging === $b)>{{ $b }} hari ({{ $summary['aging'][$b] ?? 0 }})</option>
                    @endforeach
                </select>
            </div>
            @elseif($tab === 'lost')
            <div>
                <label class="block text-xs text-gray-500 mb-1">Status tagih</label>
                <select name="charge" class="{{ $inp }}">
                    <option value="">Semua</option>
                    <option value="open" @selected(request('charge') === 'open')>Perlu ditagih</option>
                </select>
            </div>
            @endif
            <div class="flex-1 min-w-[180px]">
                <label class="block text-xs text-gray-500 mb-1">Cari</label>
                <input type="text" name="search" value="{{ request('search') }}" class="{{ $inp }}" placeholder="Perangkat / SN / pelanggan">
            </div>
            <button class="px-4 py-2 bg-gray-800 text-white text-sm rounded-lg"><i class="fas fa-filter mr-1"></i> Filter</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">Pelanggan</th>
                        <th class="px-4 py-2 text-left">Perangkat</th>
                        <th class="px-4 py-2 text-right">Nilai</th>
                        <th class="px-4 py-2 text-left">Tiket</th>
                        @if($tab === 'outstanding')
                        <th class="px-4 py-2 text-left">Teknisi</th>
                        <th class="px-4 py-2 text-right">Umur</th>
                        <th class="px-4 py-2 text-center">Pengingat WA</th>
                        @else
                        <th class="px-4 py-2 text-left">Dicatat</th>
                        <th class="px-4 py-2 text-left">Catatan</th>
                        @if($tab === 'lost')<th class="px-4 py-2 text-left">Tagih</th>@endif
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($items as $it)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2">
                            <p class="font-medium text-gray-800">{{ $it->customer?->name ?? '-' }}</p>
                            <p class="text-xs text-gray-400">{{ $it->customer?->customer_id }} · {{ $it->customer?->whatsapp }}</p>
                        </td>
                        <td class="px-4 py-2">
                            <p class="text-gray-800">{{ $it->name }}@if($it->qty > 1) × {{ $it->qty }}@endif</p>
                            <p class="text-xs text-gray-400">{{ $it->sn ? 'SN ' . $it->sn : $it->sourceLabel() }}</p>
                        </td>
                        <td class="px-4 py-2 text-right whitespace-nowrap">{{ $rp($it->totalValue()) }}</td>
                        <td class="px-4 py-2">
                            @if($it->ticket)
                            <a href="{{ route('device-retrieval.tasks.show', $it->ticket->id) }}" class="text-blue-600 hover:underline">{{ $it->ticket->ticket_number }}</a>
                            @else - @endif
                        </td>
                        @if($tab === 'outstanding')
                        <td class="px-4 py-2 text-gray-700">{{ $it->ticket?->technician?->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap {{ $it->ageDays() > 60 ? 'text-red-600 font-semibold' : ($it->ageDays() > 30 ? 'text-orange-600' : 'text-gray-700') }}">{{ $it->ageDays() }} hari</td>
                        <td class="px-4 py-2 text-center text-xs text-gray-500">{{ (int) $it->reminder_count }}×@if($it->reminded_at)<br>{{ $it->reminded_at->format('d/m/Y') }}@endif</td>
                        @else
                        <td class="px-4 py-2 text-xs text-gray-500">{{ $it->processed_at?->format('d/m/Y H:i') }}<br>{{ $it->processor?->name }}</td>
                        <td class="px-4 py-2 text-xs text-gray-600">{{ $it->notes ?: '—' }}</td>
                        @if($tab === 'lost')
                        <td class="px-4 py-2 text-xs">
                            @if($it->charged_at)
                            <span class="text-green-700">Sudah ditagih</span>@if($it->charge_note)<br><span class="text-gray-500">{{ $it->charge_note }}</span>@endif
                            @elseif($it->charge_flag)
                            <span class="text-red-600">Perlu ditagih</span>
                            @else
                            <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        @endif
                        @endif
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">Tidak ada data.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $items->links() }}</div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-chart-column text-blue-500 mr-1"></i> Hasil per Bulan (6 bulan)</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">Bulan</th>
                        @foreach(\App\Support\Features\DeviceRetrieval\DeviceRetrieval::OUTCOMES as $label)
                        <th class="px-4 py-2 text-right">{{ $label }}</th>
                        @endforeach
                        <th class="px-4 py-2 text-right">Nilai Hilang</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($monthly as $m)
                    <tr>
                        <td class="px-4 py-2 text-gray-700">{{ $m['label'] }}</td>
                        @foreach(array_keys(\App\Support\Features\DeviceRetrieval\DeviceRetrieval::OUTCOMES) as $o)
                        <td class="px-4 py-2 text-right">{{ number_format($m[$o]) }}</td>
                        @endforeach
                        <td class="px-4 py-2 text-right">{{ $rp($m['lost_value']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

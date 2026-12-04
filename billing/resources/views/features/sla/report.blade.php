@extends('layouts.app')
@section('title', 'Laporan Kepatuhan SLA')
@section('breadcrumb')
<a href="{{ route('sla.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-stopwatch mr-1"></i> SLA Tiket</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-500">Laporan</span>
@endsection

@use('App\Support\Features\Sla\Sla')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $pct = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', '.') . '%';
    $pctCls = fn ($v) => $v === null ? 'text-gray-400' : ($v >= 90 ? 'text-green-600' : ($v >= 75 ? 'text-amber-600' : 'text-red-600'));
@endphp
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Laporan Kepatuhan SLA — {{ $monthLabel }}</h1>
        <p class="text-gray-500 text-sm mt-1">Tiket yang dibuat pada bulan terpilih. Kepatuhan = tepat waktu ÷ tiket yang sudah bisa dinilai (sudah direspons/selesai atau targetnya sudah lewat). Rata-rata waktu dihitung jam kalender sejak tiket dibuat. Pada grup Teknisi, tiket dengan beberapa teknisi dihitung untuk masing-masing teknisi.</p>
    </div>

    @include('features.sla._nav', ['current' => 'report'])

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex flex-wrap gap-3 items-end">
        <div>
            <label class="text-xs text-gray-500">Bulan</label>
            <input type="month" name="month" value="{{ $month }}" class="{{ $inp }}">
        </div>
        <div>
            <label class="text-xs text-gray-500">Kelompokkan per</label>
            <select name="group" class="{{ $inp }}">
                @foreach(Sla::GROUPS as $k => $l)<option value="{{ $k }}" @selected($group === $k)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-filter mr-1"></i>Tampilkan</button>
        <a href="{{ route('sla.report.export', ['month' => $month, 'group' => $group]) }}" class="px-4 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700"><i class="fas fa-file-excel mr-1"></i>Ekspor Excel</a>
    </form>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['Tiket ber-SLA', number_format($total['total']), 'text-gray-800'],
            ['Kepatuhan Respons', $pct($total['resp_pct']), $pctCls($total['resp_pct'])],
            ['Kepatuhan Selesai', $pct($total['res_pct']), $pctCls($total['res_pct'])],
            ['Rata-rata Selesai', Sla::duration($total['res_avg']), 'text-gray-800'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr>
                    <th class="px-4 py-3 text-left">{{ Sla::GROUPS[$group] }}</th>
                    <th class="px-4 py-3 text-right">Tiket</th>
                    <th class="px-4 py-3 text-right">Belum Selesai</th>
                    <th class="px-4 py-3 text-right">Respons Tepat</th>
                    <th class="px-4 py-3 text-right">Kepatuhan Respons</th>
                    <th class="px-4 py-3 text-right">Rata-rata Respons</th>
                    <th class="px-4 py-3 text-right">Selesai Tepat</th>
                    <th class="px-4 py-3 text-right">Kepatuhan Selesai</th>
                    <th class="px-4 py-3 text-right">Rata-rata Selesai</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($rows as $r)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 font-medium text-gray-800">{{ $r['label'] }}</td>
                    <td class="px-4 py-3 text-right">{{ number_format($r['total']) }}</td>
                    <td class="px-4 py-3 text-right">{{ number_format($r['open']) }}</td>
                    <td class="px-4 py-3 text-right">{{ $r['resp_met'] }} / {{ $r['resp_eval'] }}</td>
                    <td class="px-4 py-3 text-right font-semibold {{ $pctCls($r['resp_pct']) }}">{{ $pct($r['resp_pct']) }}</td>
                    <td class="px-4 py-3 text-right">{{ Sla::duration($r['resp_avg']) }}</td>
                    <td class="px-4 py-3 text-right">{{ $r['res_met'] }} / {{ $r['res_eval'] }}</td>
                    <td class="px-4 py-3 text-right font-semibold {{ $pctCls($r['res_pct']) }}">{{ $pct($r['res_pct']) }}</td>
                    <td class="px-4 py-3 text-right">{{ Sla::duration($r['res_avg']) }}</td>
                </tr>
                @empty
                <tr><td colspan="9" class="px-4 py-8 text-center text-gray-400">Belum ada tiket ber-SLA pada bulan ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

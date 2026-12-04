@extends('layouts.staff-portal', ['portal' => 'sales'])
@section('title', 'Target Saya')
@section('header', 'Target Saya')

@section('content')
<div class="space-y-4">
    @if(!$enabled)
    <div class="px-4 py-3 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Target Sales belum diaktifkan oleh admin.
    </div>
    @elseif(!$sales)
    <div class="px-4 py-3 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Akun Anda belum terhubung ke data Sales. Minta admin menghubungkan akun Anda di menu Sales.
    </div>
    @else
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex flex-wrap items-center justify-between gap-2">
        <div>
            <p class="font-semibold text-gray-800">{{ $sales->name }}</p>
            <p class="text-xs text-gray-500">Capaian {{ \App\Support\Features\SalesTarget\SalesPerformance::periodLabel($period) }}</p>
        </div>
        <form method="GET" action="{{ route('salesportal.targets') }}">
            <select name="period" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach($periods as $val => $lbl)
                <option value="{{ $val }}" @selected($val === $period)>{{ $lbl }}</option>
                @endforeach
            </select>
        </form>
    </div>
    @if(!$detail['target'])
    <div class="px-4 py-2.5 bg-blue-50 border border-blue-100 text-blue-700 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Belum ada target untuk bulan ini — capaian tetap ditampilkan.
    </div>
    @endif
    @include('features.sales_target._detail', ['detail' => $detail, 'areas' => \App\Support\Features\SalesTarget\SalesPerformance::areas()])
    @endif
</div>
@endsection

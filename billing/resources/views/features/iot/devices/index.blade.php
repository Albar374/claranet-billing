@extends('layouts.app')
@section('title', 'Daftar Perangkat IoT')
@section('breadcrumb')
<span class="text-gray-400">IoT</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Perangkat</span>
@endsection

@section('content')
@php $V = \App\Support\Features\Iot\IotAdminView::class; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Perangkat IoT</h1>
            <p class="text-gray-500 text-sm mt-1">Semua perangkat dari akun integrasi. Ikat perangkat ke POP/ODC/ODP/kantor agar tampil di dasbor lokasi dan aturan peringatan.</p>
        </div>
        @if($canEdit)
        <a href="{{ route('iot.devices.create') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl"><i class="fas fa-plus"></i> Tambah Perangkat</a>
        @endif
    </div>

    @include('features.iot._tabs')

    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 text-sm">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama / ID perangkat" class="border border-gray-200 rounded-lg px-3 py-2 lg:col-span-2">
        <select name="akun" class="border border-gray-200 rounded-lg px-3 py-2">
            <option value="">Semua akun</option>
            @foreach($accounts as $id => $n)<option value="{{ $id }}" @selected((int) request('akun') === (int) $id)>{{ $n }}</option>@endforeach
        </select>
        <select name="tipe" class="border border-gray-200 rounded-lg px-3 py-2">
            <option value="">Semua tipe</option>
            @foreach(\App\Models\IotDevice::TYPES as $k => $l)<option value="{{ $k }}" @selected(request('tipe') === $k)>{{ $l }}</option>@endforeach
        </select>
        <select name="lokasi" class="border border-gray-200 rounded-lg px-3 py-2">
            <option value="">Semua lokasi</option>
            @foreach(\App\Models\IotDevice::LOCATION_TYPES as $k => $l)<option value="{{ $k }}" @selected(request('lokasi') === $k)>{{ $l }}</option>@endforeach
            <option value="none" @selected(request('lokasi') === 'none')>Tanpa lokasi</option>
        </select>
        <div class="flex gap-2">
            <select name="status" class="border border-gray-200 rounded-lg px-3 py-2 flex-1">
                <option value="">Semua status</option>
                <option value="online" @selected(request('status') === 'online')>Online</option>
                <option value="offline" @selected(request('status') === 'offline')>Offline</option>
                <option value="nonaktif" @selected(request('status') === 'nonaktif')>Nonaktif</option>
            </select>
            <button class="px-3 py-2 bg-gray-800 text-white rounded-lg"><i class="fas fa-filter"></i></button>
        </div>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr>
                    <th class="text-left px-5 py-2">Perangkat</th>
                    <th class="text-left px-3 py-2">Tipe / Akun</th>
                    <th class="text-left px-3 py-2">Lokasi</th>
                    <th class="text-left px-3 py-2">Status</th>
                    <th class="text-left px-3 py-2">Nilai Terakhir</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($devices as $d)
                <tr class="{{ $d->is_active ? '' : 'opacity-60' }}">
                    <td class="px-5 py-3">
                        <a href="{{ route('iot.devices.show', $d->id) }}" class="font-medium text-gray-800 hover:text-blue-600">{{ $d->name }}</a>
                        <div class="text-xs text-gray-400 font-mono">{{ \Illuminate\Support\Str::limit($d->external_id, 40) }}</div>
                    </td>
                    <td class="px-3 py-3 text-gray-600">{{ $d->typeLabel() }}<div class="text-xs text-gray-400">{{ $d->account?->name ?? '-' }}</div></td>
                    <td class="px-3 py-3 text-gray-600">{{ $V::locationText($d, $names) }}</td>
                    <td class="px-3 py-3 whitespace-nowrap">
                        @if(!$d->is_active)
                            <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-600">Nonaktif</span>
                        @elseif($d->online)
                            <span class="px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700">Online</span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-xs bg-red-100 text-red-700">Offline</span>
                        @endif
                        @if(isset($alerting[$d->id]))<span class="px-2 py-0.5 rounded-full text-xs bg-amber-100 text-amber-700"><i class="fas fa-bell"></i></span>@endif
                        <div class="text-xs text-gray-400 mt-0.5">{{ $V::seenText($d) }}</div>
                    </td>
                    <td class="px-3 py-3">
                        <div class="flex flex-wrap gap-1">
                            @foreach(array_slice($V::metricsOf($d), 0, 6) as $m)
                                @if($d->value($m) !== null)@include('features.iot._badge', ['metric' => $m, 'value' => $d->value($m)])@endif
                            @endforeach
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="px-5 py-8 text-center text-gray-400">Tidak ada perangkat.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div>{{ $devices->links() }}</div>
</div>
@endsection

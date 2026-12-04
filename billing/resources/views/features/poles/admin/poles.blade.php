@extends('layouts.app')
@section('title', 'Data Tiang')
@section('breadcrumb')
<a href="{{ route('poles.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-tower-broadcast mr-1"></i> Sewa Tiang &amp; Izin</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">Tiang</span>
@endsection

@use('App\Support\Features\Poles\Poles')
@section('content')
@php $inp = 'px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500'; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Data Tiang</h1>
            <p class="text-gray-500 text-sm mt-1">Registri tiang jaringan: pemilik, titik GPS, foto, tautan ODP/ODC dan zona.</p>
        </div>
        @if($canManage)
        <a href="{{ route('poles.poles.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-plus"></i> Tiang Baru</a>
        @endif
    </div>

    @include('features.poles.admin._nav', ['current' => 'poles'])
    @include('features.poles.admin._flash')

    @if(session('import_errors'))
    <div class="px-4 py-3 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <p class="font-semibold mb-1">Baris yang dilewati:</p>
        <ul class="list-disc pl-5 text-xs space-y-0.5">@foreach((array) session('import_errors') as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    @if($canManage)
    <details class="bg-white rounded-xl shadow-sm border border-gray-100">
        <summary class="px-5 py-3 cursor-pointer text-sm font-semibold text-gray-700"><i class="fas fa-file-csv text-green-600 mr-1"></i> Impor CSV tiang</summary>
        <form method="POST" action="{{ route('poles.import.store') }}" enctype="multipart/form-data" class="px-5 pb-4 space-y-3">
            @csrf
            <p class="text-xs text-gray-500">Kolom: <code>{{ implode(', ', Poles::CSV_COLUMNS) }}</code>. Pemisah koma atau titik koma. <b>owner_type</b>: {{ implode(' / ', array_keys(Poles::OWNER_TYPES)) }}; <b>status</b>: {{ implode(' / ', array_keys(Poles::POLE_STATUSES)) }}; <b>zone</b>: nama atau id zona. Kode yang sudah ada akan diperbarui (kolom kosong tidak menimpa). Maks {{ number_format(Poles::IMPORT_MAX_ROWS) }} baris.</p>
            <div class="flex flex-wrap items-center gap-2">
                <input type="file" name="file" accept=".csv,text/csv,text/plain" required class="text-sm">
                <button type="submit" class="px-3 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700"><i class="fas fa-upload mr-1"></i> Impor</button>
                <a href="{{ route('poles.import.template') }}" class="px-3 py-2 text-sm text-blue-600 hover:underline"><i class="fas fa-download mr-1"></i> Unduh templat</a>
                @if(\Illuminate\Support\Facades\Route::has('settings.import'))
                <a href="{{ route('settings.import') }}#form-imp-tiang-jaringan" class="px-3 py-2 text-sm text-blue-600 hover:underline" title="Impor Excel tiang, kontrak sewa & izin di Pengaturan › Import Data"><i class="fas fa-file-import mr-1"></i> Impor Excel (tiang, kontrak, izin)</a>
                @endif
            </div>
        </form>
    </details>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="GET" class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-end gap-2">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari kode / alamat / pemilik..." class="{{ $inp }} flex-1 min-w-[180px]">
            <select name="owner_type" class="{{ $inp }} bg-white">
                <option value="">Semua pemilik</option>
                @foreach(Poles::OWNER_TYPES as $k => $v)<option value="{{ $k }}" @selected($owner === $k)>{{ $v }}</option>@endforeach
            </select>
            <select name="status" class="{{ $inp }} bg-white">
                <option value="">Semua status</option>
                @foreach(Poles::POLE_STATUSES as $k => $v)<option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>@endforeach
            </select>
            <select name="zone_id" class="{{ $inp }} bg-white">
                <option value="">Semua zona</option>
                @foreach($zones as $id => $name)<option value="{{ $id }}" @selected($zoneId === (int) $id)>{{ $name }}</option>@endforeach
            </select>
            <select name="gps" class="{{ $inp }} bg-white">
                <option value="">GPS: semua</option>
                <option value="none" @selected(request('gps') === 'none')>Belum ada GPS</option>
            </select>
            <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter"></i></button>
            @unless(auth()->user()?->hidesNominal())
            <a href="{{ route('poles.poles.export', request()->only(['search', 'owner_type', 'status', 'zone_id', 'gps'])) }}" class="px-3 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700" title="Ekspor sesuai filter"><i class="fas fa-file-excel mr-1"></i> Ekspor Excel</a>
            @endunless
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Kode</th>
                        <th class="px-4 py-3 text-left">Pemilik</th>
                        <th class="px-4 py-3 text-left">Lokasi</th>
                        <th class="px-4 py-3 text-left">Zona</th>
                        <th class="px-4 py-3 text-center">Sewa / Izin</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($poles as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <a href="{{ route('poles.poles.show', $p->id) }}" class="font-medium text-blue-600 hover:underline">{{ $p->code }}</a>
                            @if($p->photo)<i class="fas fa-camera text-gray-400 text-xs ml-1" title="Ada foto"></i>@endif
                        </td>
                        <td class="px-4 py-3 text-gray-700">{{ $p->ownerLabel() }}@if($p->owner_name)<span class="text-xs text-gray-500 block">{{ $p->owner_name }}</span>@endif</td>
                        <td class="px-4 py-3 text-gray-600">
                            <span class="block truncate max-w-[16rem]">{{ $p->address ?: '-' }}</span>
                            @if($p->hasLocation())
                            <a href="https://www.google.com/maps?q={{ $p->latLng() }}" target="_blank" rel="noopener" class="text-xs text-blue-600 hover:underline"><i class="fas fa-location-dot"></i> {{ $p->latLng() }}</a>
                            @else
                            <span class="text-xs text-yellow-600">Belum ada GPS</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600">{{ $p->zone?->name ?? '-' }}</td>
                        <td class="px-4 py-3 text-center text-gray-600">{{ (int) $p->leases_count }} / {{ (int) $p->permits_count }}</td>
                        <td class="px-4 py-3">
                            @php $tone = ['success' => 'bg-green-100 text-green-700', 'info' => 'bg-blue-100 text-blue-700', 'danger' => 'bg-red-100 text-red-700'][$p->statusTone()] ?? 'bg-gray-100 text-gray-600'; @endphp
                            <span class="text-xs px-2 py-0.5 rounded-full {{ $tone }}">{{ $p->statusLabel() }}</span>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('poles.poles.show', $p->id) }}" class="px-2 py-1 text-xs text-blue-700 hover:bg-blue-50 rounded"><i class="fas {{ $canManage ? 'fa-pen' : 'fa-eye' }}"></i></a>
                            @if($canManage)
                            <form method="POST" action="{{ route('poles.poles.destroy', $p->id) }}" class="inline">
                                @csrf @method('DELETE')
                                <button type="submit" data-confirm="Hapus tiang {{ $p->code }}? Tiang juga dilepas dari kontrak sewa & izin." class="px-2 py-1 text-xs text-red-600 hover:bg-red-50 rounded"><i class="fas fa-trash"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400">Belum ada data tiang.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $poles->links() }}</div>
    </div>
</div>
@endsection

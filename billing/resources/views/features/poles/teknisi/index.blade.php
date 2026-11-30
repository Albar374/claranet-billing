@extends('layouts.staff-portal')
@section('title', 'Data Tiang')
@section('header', 'Data Tiang')

@use('App\Support\Features\Poles\Poles')
@section('content')
@php $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500'; @endphp
<div class="space-y-4">
    <div>
        <h1 class="text-xl font-bold text-gray-800">Data Tiang</h1>
        <p class="text-gray-500 text-sm">Tambah tiang baru dari lapangan (titik GPS + foto) atau perbarui kondisi tiang yang sudah terdaftar.</p>
    </div>

    @if($errors->any())
    <div class="px-4 py-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    <details class="bg-white rounded-xl border border-gray-100 shadow-sm" @if($errors->any() || old('code')) open @endif>
        <summary class="px-4 py-3 cursor-pointer font-semibold text-gray-700 text-sm"><i class="fas fa-plus text-blue-600 mr-1"></i> Tambah Tiang</summary>
        <form method="POST" action="{{ route('teknisi.poles.store') }}" enctype="multipart/form-data" class="px-4 pb-4 space-y-3">
            @csrf
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Kode Tiang *</label>
                    <input type="text" name="code" value="{{ old('code') }}" required maxlength="60" class="{{ $inp }} uppercase">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Pemilik *</label>
                    <select name="owner_type" class="{{ $inp }} bg-white">
                        @foreach(Poles::OWNER_TYPES as $k => $v)<option value="{{ $k }}" @selected(old('owner_type', 'pln') === $k)>{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
                    <select name="status" class="{{ $inp }} bg-white">
                        @foreach(Poles::POLE_STATUSES as $k => $v)<option value="{{ $k }}" @selected(old('status', 'active') === $k)>{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Zona</label>
                    <select name="zone_id" class="{{ $inp }} bg-white">
                        <option value="">—</option>
                        @foreach($zones as $id => $name)<option value="{{ $id }}" @selected((string) old('zone_id') === (string) $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Latitude</label>
                    <input type="text" name="latitude" id="tk-lat" value="{{ old('latitude') }}" class="{{ $inp }}">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Longitude</label>
                    <input type="text" name="longitude" id="tk-lng" value="{{ old('longitude') }}" class="{{ $inp }}">
                </div>
            </div>
            <button type="button" data-gps="tk-lat,tk-lng" class="px-3 py-2 text-sm bg-gray-100 text-gray-700 rounded-lg"><i class="fas fa-location-crosshairs mr-1"></i> Ambil GPS</button>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Nama Pemilik / Unit</label>
                <input type="text" name="owner_name" value="{{ old('owner_name') }}" maxlength="150" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Alamat</label>
                <input type="text" name="address" value="{{ old('address') }}" maxlength="255" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Foto</label>
                <input type="file" name="photo" accept="image/*" capture="environment" class="text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                <textarea name="notes" rows="2" maxlength="2000" class="{{ $inp }}">{{ old('notes') }}</textarea>
            </div>
            <button type="submit" class="w-full px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-floppy-disk mr-1"></i> Simpan Tiang</button>
        </form>
    </details>

    <form method="GET" class="flex gap-2">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari kode / alamat..." class="{{ $inp }}">
        <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg"><i class="fas fa-search"></i></button>
    </form>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm divide-y divide-gray-100">
        @forelse($poles as $p)
        <a href="{{ route('teknisi.poles.edit', $p->id) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
            <div class="min-w-0">
                <p class="font-medium text-gray-800 truncate">{{ $p->code }} <span class="text-xs text-gray-500">· {{ $p->ownerLabel() }}</span></p>
                <p class="text-xs text-gray-500 truncate">{{ $p->address ?: '-' }}{{ $p->zone ? ' · ' . $p->zone->name : '' }}</p>
            </div>
            <div class="text-right shrink-0">
                <span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-700">{{ $p->statusLabel() }}</span>
                @unless($p->hasLocation())<p class="text-xs text-yellow-600 mt-1">Belum GPS</p>@endunless
            </div>
        </a>
        @empty
        <p class="px-4 py-8 text-center text-sm text-gray-400">Belum ada data tiang.</p>
        @endforelse
    </div>
    <div>{{ $poles->links() }}</div>
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('[data-gps]').forEach(btn => btn.addEventListener('click', () => {
    const [latId, lngId] = btn.dataset.gps.split(',');
    if (!navigator.geolocation) return alert('Perangkat tidak mendukung GPS.');
    btn.disabled = true;
    navigator.geolocation.getCurrentPosition(p => {
        document.getElementById(latId).value = p.coords.latitude.toFixed(7);
        document.getElementById(lngId).value = p.coords.longitude.toFixed(7);
        btn.disabled = false;
    }, () => { btn.disabled = false; alert('Lokasi tidak bisa diambil. Aktifkan GPS & izinkan akses lokasi.'); }, { enableHighAccuracy: true, timeout: 20000 });
}));
</script>
@endpush

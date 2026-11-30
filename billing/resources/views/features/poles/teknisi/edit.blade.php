@extends('layouts.staff-portal')
@section('title', 'Tiang ' . $pole->code)
@section('header', 'Tiang ' . $pole->code)

@use('App\Support\Features\Poles\Poles')
@section('content')
@php $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500'; @endphp
<div class="space-y-4">
    <div>
        <a href="{{ route('teknisi.poles.index') }}" class="text-sm text-blue-600"><i class="fas fa-arrow-left mr-1"></i> Data Tiang</a>
        <h1 class="text-xl font-bold text-gray-800 mt-1">{{ $pole->code }}</h1>
        <p class="text-gray-500 text-sm">{{ $pole->ownerLabel() }}{{ $pole->owner_name ? ' · ' . $pole->owner_name : '' }}{{ $pole->zone ? ' · ' . $pole->zone->name : '' }}</p>
    </div>

    @if($errors->any())
    <div class="px-4 py-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    @if($pole->photo)
    <a href="{{ route('teknisi.poles.photo', $pole->id) }}" target="_blank" rel="noopener" class="block">
        <img src="{{ route('teknisi.poles.photo', $pole->id) }}" alt="Foto tiang" class="w-full max-h-64 object-cover rounded-xl border border-gray-200">
    </a>
    @endif

    <form method="POST" action="{{ route('teknisi.poles.update', $pole->id) }}" enctype="multipart/form-data" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 space-y-3">
        @csrf @method('PUT')
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select name="status" class="{{ $inp }} bg-white">
                @foreach(Poles::POLE_STATUSES as $k => $v)<option value="{{ $k }}" @selected(old('status', $pole->status) === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Latitude</label>
                <input type="text" name="latitude" id="tk-lat" value="{{ old('latitude', $pole->latitude) }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Longitude</label>
                <input type="text" name="longitude" id="tk-lng" value="{{ old('longitude', $pole->longitude) }}" class="{{ $inp }}">
            </div>
        </div>
        <div class="flex gap-2">
            <button type="button" id="tk-gps" class="px-3 py-2 text-sm bg-gray-100 text-gray-700 rounded-lg"><i class="fas fa-location-crosshairs mr-1"></i> Ambil GPS</button>
            @if($pole->hasLocation())
            <a href="https://www.google.com/maps?q={{ $pole->latLng() }}" target="_blank" rel="noopener" class="px-3 py-2 text-sm text-blue-600"><i class="fas fa-map"></i> Buka peta</a>
            @endif
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Alamat</label>
            <input type="text" name="address" value="{{ old('address', $pole->address) }}" maxlength="255" class="{{ $inp }}">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Foto Baru</label>
            <input type="file" name="photo" accept="image/*" capture="environment" class="text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
            <textarea name="notes" rows="3" maxlength="2000" class="{{ $inp }}">{{ old('notes', $pole->notes) }}</textarea>
        </div>
        <button type="submit" class="w-full px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-floppy-disk mr-1"></i> Simpan Perubahan</button>
    </form>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('tk-gps')?.addEventListener('click', function () {
    const btn = this;
    if (!navigator.geolocation) return alert('Perangkat tidak mendukung GPS.');
    btn.disabled = true;
    navigator.geolocation.getCurrentPosition(p => {
        document.getElementById('tk-lat').value = p.coords.latitude.toFixed(7);
        document.getElementById('tk-lng').value = p.coords.longitude.toFixed(7);
        btn.disabled = false;
    }, () => { btn.disabled = false; alert('Lokasi tidak bisa diambil. Aktifkan GPS & izinkan akses lokasi.'); }, { enableHighAccuracy: true, timeout: 20000 });
});
</script>
@endpush

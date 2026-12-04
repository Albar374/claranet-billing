@extends('layouts.app')
@section('title', 'Ubah Interface Uplink')
@section('breadcrumb')
<span class="text-gray-400">Monitoring</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<a href="{{ route('traffic-setup.index') }}" class="text-gray-400 hover:text-gray-600">Setup Trafik Uplink</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Ubah</span>
@endsection

@section('content')
<div class="space-y-5 max-w-4xl">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Ubah Interface Uplink</h1>
        <p class="text-gray-500 text-sm mt-1">{{ $uplink->label ?: $uplink->interface_name }} · {{ $uplink->router?->name ?? '—' }}. Mengganti router MikroTik / nama interface mengatur ulang baseline counter (riwayat tetap disimpan).</p>
    </div>

    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('traffic-setup.update', $uplink->id) }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
        @csrf @method('PUT')
        @include('features.traffic.setup._form', ['u' => $uplink])
        <div class="flex justify-end gap-2">
            <a href="{{ route('traffic-setup.index') }}" class="px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm rounded-xl">Batal</a>
            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">Simpan</button>
        </div>
    </form>
</div>
@endsection

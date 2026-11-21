@extends('layouts.app')
@section('title', 'Developer Tools')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-code mr-1"></i> Developer Tools</span>
@endsection

@section('content')
<div class="space-y-5 max-w-2xl">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Developer Tools</h1>
        <p class="text-gray-500 text-sm mt-1">Alat khusus untuk keperluan pengembangan dan demonstrasi.</p>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif

    {{-- Safe Mode Card --}}
    <div class="bg-white rounded-xl border {{ $safeModeOn ? 'border-amber-300 shadow-amber-100' : 'border-gray-100' }} shadow-sm overflow-hidden">
        <div class="flex items-start gap-4 px-6 py-5">
            <div class="w-12 h-12 rounded-xl {{ $safeModeOn ? 'bg-amber-100' : 'bg-gray-100' }} flex items-center justify-center flex-shrink-0">
                <i class="fas fa-shield-halved text-xl {{ $safeModeOn ? 'text-amber-600' : 'text-gray-400' }}"></i>
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-3 flex-wrap">
                    <h2 class="font-semibold text-gray-800">Safe Mode</h2>
                    @if($safeModeOn)
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-700 animate-pulse">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> AKTIF
                    </span>
                    @else
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-500">
                        <span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span> Nonaktif
                    </span>
                    @endif
                </div>
                <p class="text-sm text-gray-500 mt-1">
                    Saat aktif, hanya data dari zona yang ditandai "<strong>Safe Mode</strong>" yang akan ditampilkan —
                    di dashboard, pelanggan, invoice, laporan, dan semua halaman lainnya.
                    Data zona lain seolah tidak ada. Tidak ada perubahan ke database saat toggle.
                </p>
                <div class="mt-3">
                    <form method="POST" action="{{ route('developer.safe-mode.toggle') }}">
                        @csrf
                        <button type="submit"
                                class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-lg transition-colors
                                       {{ $safeModeOn
                                           ? 'bg-amber-600 text-white hover:bg-amber-700'
                                           : 'bg-gray-800 text-white hover:bg-gray-900' }}">
                            <i class="fas {{ $safeModeOn ? 'fa-toggle-on' : 'fa-toggle-off' }}"></i>
                            {{ $safeModeOn ? 'Nonaktifkan Safe Mode' : 'Aktifkan Safe Mode' }}
                        </button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Zona yang terdaftar di safe mode --}}
        <div class="border-t border-gray-100 px-6 py-4">
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">
                Zona dengan Safe Mode
            </p>
            @if($safeZones->where('safe_mode', true)->count())
            <div class="flex flex-wrap gap-2">
                @foreach($safeZones->where('safe_mode', true) as $zone)
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-medium bg-amber-50 text-amber-700 border border-amber-200">
                    <i class="fas fa-map-marker-alt text-[10px]"></i>
                    {{ $zone->name }}
                    @unless($zone->is_active)
                    <span class="text-amber-400">(nonaktif)</span>
                    @endunless
                </span>
                @endforeach
            </div>
            @else
            <p class="text-sm text-gray-400 italic">
                Belum ada zona yang ditandai Safe Mode.
                <a href="{{ route('settings.zones') }}" class="text-blue-500 hover:underline ml-1">Kelola zona →</a>
            </p>
            @endif

            @if($safeZones->where('safe_mode', false)->count())
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mt-4 mb-2">Zona yang Disembunyikan saat Safe Mode</p>
            <div class="flex flex-wrap gap-2">
                @foreach($safeZones->where('safe_mode', false) as $zone)
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-medium bg-gray-50 text-gray-500 border border-gray-200">
                    <i class="fas fa-map-marker-alt text-[10px]"></i>
                    {{ $zone->name }}
                </span>
                @endforeach
            </div>
            @endif
        </div>

        <div class="bg-blue-50 border-t border-blue-100 px-6 py-3">
            <p class="text-xs text-blue-600">
                <i class="fas fa-info-circle mr-1"></i>
                Atur zona di <a href="{{ route('settings.zones') }}" class="underline font-medium">halaman Zona</a>
                dan reseller di <a href="{{ route('kemitraan.resellers') }}" class="underline font-medium">halaman Reseller</a> (edit → centang "Tampilkan di Safe Mode").
            </p>
        </div>
    </div>

    {{-- Reseller Safe Mode Card --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100">
            <h2 class="font-semibold text-gray-800 text-sm flex items-center gap-2">
                <i class="fas fa-handshake text-purple-500"></i> Reseller di Safe Mode
            </h2>
        </div>
        <div class="px-6 py-4 space-y-3">
            @if($safeResellers->where('safe_mode', true)->count())
            <div>
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Ditampilkan</p>
                <div class="flex flex-wrap gap-2">
                    @foreach($safeResellers->where('safe_mode', true) as $r)
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-medium bg-purple-50 text-purple-700 border border-purple-200">
                        <i class="fas fa-handshake text-[10px]"></i> {{ $r->name }}
                        @unless($r->is_active)<span class="text-purple-400">(nonaktif)</span>@endunless
                    </span>
                    @endforeach
                </div>
            </div>
            @else
            <p class="text-sm text-gray-400 italic">Belum ada reseller yang ditandai Safe Mode.</p>
            @endif

            @if($safeResellers->where('safe_mode', false)->count())
            <div>
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Disembunyikan saat Safe Mode</p>
                <div class="flex flex-wrap gap-2">
                    @foreach($safeResellers->where('safe_mode', false) as $r)
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-medium bg-gray-50 text-gray-500 border border-gray-200">
                        <i class="fas fa-handshake text-[10px]"></i> {{ $r->name }}
                    </span>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
    </div>

</div>
@endsection

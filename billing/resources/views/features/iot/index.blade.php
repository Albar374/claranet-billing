@extends('layouts.app')
@section('title', 'Perangkat IoT')
@section('breadcrumb')
<span class="text-gray-400">IoT</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Dasbor</span>
@endsection

@section('content')
@php $V = \App\Support\Features\Iot\IotAdminView::class; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Perangkat IoT</h1>
            <p class="text-gray-500 text-sm mt-1">Pantau kabinet POP/ODC/kantor: listrik PLN, UPS, suhu, kelembapan, pintu, energi, dan relay — dari perangkat siap pakai (Tuya, eWeLink, Shelly, MQTT, SNMP UPS, webhook).</p>
        </div>
        @if($canEdit && $ready)
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('iot.accounts.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl"><i class="fas fa-plug"></i> Akun Integrasi</a>
            <a href="{{ route('iot.devices.create') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl"><i class="fas fa-plus"></i> Tambah Perangkat</a>
        </div>
        @endif
    </div>

    @include('features.iot._tabs')

    @if(!$ready)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-database mr-1"></i> Tabel Perangkat IoT belum ada. Jalankan <code>php artisan migrate</code>.
    </div>
    @else
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
        @php
            $tiles = [
                ['Total Perangkat', $stats['total'], 'fa-microchip', 'text-gray-800'],
                ['Online', $stats['online'], 'fa-circle-check', 'text-green-600'],
                ['Offline', $stats['offline'], 'fa-circle-xmark', 'text-red-600'],
                ['Peringatan Aktif', $stats['alerting'], 'fa-bell', 'text-amber-600'],
                ['PLN Padam', $stats['mains_out'], 'fa-plug-circle-xmark', 'text-red-600'],
                ['UPS pakai Baterai', $stats['on_battery'], 'fa-car-battery', 'text-amber-600'],
            ];
        @endphp
        @foreach($tiles as [$l, $n, $i, $c])
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500 flex items-center gap-1"><i class="fas {{ $i }}"></i> {{ $l }}</div>
            <div class="text-2xl font-bold mt-1 {{ $c }}">{{ number_format($n, 0, ',', '.') }}</div>
        </div>
        @endforeach
    </div>

    <form method="GET" class="flex flex-wrap items-center gap-2 text-sm">
        <span class="text-gray-500">Jenis lokasi:</span>
        <a href="{{ route('iot.index') }}" class="px-3 py-1.5 rounded-lg border {{ !$lokasi ? 'bg-blue-600 text-white border-blue-600' : 'bg-white border-gray-200 text-gray-600' }}">Semua</a>
        @foreach(\App\Models\IotDevice::LOCATION_TYPES as $k => $l)
        <a href="{{ route('iot.index', ['lokasi' => $k]) }}" class="px-3 py-1.5 rounded-lg border {{ $lokasi === $k ? 'bg-blue-600 text-white border-blue-600' : 'bg-white border-gray-200 text-gray-600' }}">{{ $l }}</a>
        @endforeach
    </form>

    @if($stats['total'] === 0)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-8 text-center text-gray-500 text-sm">
        <i class="fas fa-microchip text-3xl text-gray-300 mb-2"></i>
        <p>Belum ada perangkat aktif.
            @if($canEdit)
                {{ $accountsCount ? 'Sinkronkan perangkat dari akun integrasi atau tambah perangkat manual.' : 'Mulai dengan menambahkan akun integrasi.' }}
            @endif
        </p>
    </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        @foreach($groups as $g)
        @php
            $gDevices = $g['devices'];
            $mainsOut = $gDevices->contains(fn ($d) => $d->value('mains') !== null && $d->value('mains') < 0.5);
            $onBatt   = $gDevices->contains(fn ($d) => ($d->value('ups_on_battery') ?? 0) >= 0.5);
            $offline  = $gDevices->where('online', false)->count();
            $alertN   = $gDevices->filter(fn ($d) => isset($alerting[$d->id]))->count();
        @endphp
        <div class="bg-white rounded-xl shadow-sm border {{ $mainsOut || $alertN ? 'border-red-200' : 'border-gray-100' }}">
            <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
                <h3 class="font-semibold text-gray-800"><i class="fas {{ $g['type'] === 'pop' ? 'fa-building' : ($g['type'] === 'office' ? 'fa-house-signal' : 'fa-location-dot') }} text-blue-500 mr-1"></i> {{ $g['label'] }}</h3>
                <div class="flex flex-wrap gap-1 text-xs">
                    @if($mainsOut)<span class="px-2 py-0.5 rounded-full bg-red-100 text-red-700 font-semibold"><i class="fas fa-plug-circle-xmark"></i> PLN PADAM</span>@endif
                    @if($onBatt)<span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 font-semibold"><i class="fas fa-car-battery"></i> UPS baterai</span>@endif
                    @if($alertN)<span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 font-semibold"><i class="fas fa-bell"></i> {{ $alertN }} peringatan</span>@endif
                    @if($offline)<span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 font-semibold">{{ $offline }} offline</span>@endif
                </div>
            </div>
            <ul class="divide-y divide-gray-50">
                @foreach($gDevices as $d)
                <li class="px-5 py-2.5 flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0">
                        <a href="{{ route('iot.devices.show', $d->id) }}" class="font-medium text-gray-800 hover:text-blue-600">
                            <span class="inline-block w-2 h-2 rounded-full mr-1 {{ $d->online ? 'bg-green-500' : 'bg-red-500' }}"></span>{{ $d->name }}
                        </a>
                        <div class="text-xs text-gray-400">{{ $d->typeLabel() }} · {{ $d->account?->name ?? '-' }} · {{ $V::seenText($d) }}</div>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        @foreach($V::KEY_METRICS as $m)
                            @if($d->value($m) !== null)
                                @include('features.iot._badge', ['metric' => $m, 'value' => $d->value($m)])
                            @endif
                        @endforeach
                    </div>
                </li>
                @endforeach
            </ul>
        </div>
        @endforeach
    </div>
    @endif
</div>
@endsection

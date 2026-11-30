@extends('layouts.app')
@section('title', 'Sewa Tiang & Izin Jaringan')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-tower-broadcast mr-1"></i> Sewa Tiang &amp; Izin</span>
@endsection

@use('App\Support\Features\Poles\Poles')
@section('content')
@php $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500'; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Sewa Tiang &amp; Izin Jaringan</h1>
            <p class="text-gray-500 text-sm mt-1">Registri tiang (PLN/Telkom/Pemda/milik sendiri), kontrak sewa tiang beserta pembayarannya, dan izin jaringan. Pengingat dikirim {{ $days }} hari sebelum jatuh tempo sewa / habis masa izin.</p>
        </div>
        @if($canManage)
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('poles.poles.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-plus"></i> Tiang</a>
            <a href="{{ route('poles.leases.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50"><i class="fas fa-plus"></i> Kontrak Sewa</a>
            <a href="{{ route('poles.permits.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50"><i class="fas fa-plus"></i> Izin</a>
        </div>
        @endif
    </div>

    @include('features.poles.admin._nav', ['current' => 'dashboard'])

    @unless($settings['poles_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Sewa Tiang &amp; Izin sedang <b>nonaktif</b> — pengingat harian belum dikirim dan menu <b>Data Tiang</b> teknisi (web &amp; aplikasi) disembunyikan. Data tetap bisa disiapkan di sini.
    </div>
    @endunless

    <div class="grid grid-cols-2 lg:grid-cols-4 xl:grid-cols-7 gap-3">
        @foreach([
            ['Tiang Terdaftar', number_format($summary['poles']), 'text-gray-800', route('poles.poles')],
            ['Tiang Tanpa GPS', number_format($summary['poles_no_gps']), $summary['poles_no_gps'] ? 'text-yellow-600' : 'text-gray-800', route('poles.poles', ['gps' => 'none'])],
            ['Kontrak Sewa Aktif', number_format($summary['leases_active']), 'text-gray-800', route('poles.leases', ['status' => 'active'])],
            ['Sewa Lewat Tempo', number_format($summary['leases_overdue']), $summary['leases_overdue'] ? 'text-red-600' : 'text-gray-800', route('poles.leases', ['status' => 'overdue'])],
            ['Sewa Segera Tempo', number_format($summary['leases_due_soon']), $summary['leases_due_soon'] ? 'text-yellow-600' : 'text-gray-800', route('poles.leases', ['status' => 'due_soon'])],
            ['Izin Habis', number_format($summary['permits_expired']), $summary['permits_expired'] ? 'text-red-600' : 'text-gray-800', route('poles.permits', ['state' => 'expired'])],
            ['Izin Segera Habis', number_format($summary['permits_expiring']), $summary['permits_expiring'] ? 'text-yellow-600' : 'text-gray-800', route('poles.permits', ['state' => 'expiring'])],
        ] as [$label, $val, $cls, $href])
        <a href="{{ $href }}" class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 hover:bg-gray-50">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </a>
        @endforeach
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-5 py-3 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-gray-600"><i class="fas fa-coins text-amber-500 mr-1"></i> Perkiraan biaya sewa tiang per bulan (kontrak aktif; tahunan ÷ 12)</p>
        <p class="text-lg font-bold text-gray-800">{{ Poles::rp($summary['monthly_cost']) }}</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                <h2 class="font-semibold text-gray-800"><i class="fas fa-file-contract text-blue-500 mr-1"></i> Sewa Jatuh Tempo ({{ $days }} hari)</h2>
                <a href="{{ route('poles.leases') }}" class="text-xs text-blue-600 hover:underline">Semua</a>
            </div>
            <div class="divide-y divide-gray-100">
                @forelse($dueLeases as $l)
                <a href="{{ route('poles.leases.show', $l->id) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-800 truncate">{{ $l->name }}</p>
                        <p class="text-xs text-gray-500 truncate">{{ $l->lessorLabel() }} · {{ $l->lessor_name }} · {{ $l->billedPoles() }} tiang · {{ Poles::rp($l->periodAmount()) }}/{{ $l->billing_period === 'yearly' ? 'tahun' : 'bulan' }}</p>
                    </div>
                    <div class="text-right shrink-0">
                        @include('features.poles.admin._state', ['state' => $l->dueState()])
                        <p class="text-xs text-gray-500 mt-1">{{ $l->next_due_date->format('d/m/Y') }}</p>
                    </div>
                </a>
                @empty
                <p class="px-5 py-6 text-center text-sm text-gray-400">Tidak ada sewa yang jatuh tempo dalam {{ $days }} hari.</p>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                <h2 class="font-semibold text-gray-800"><i class="fas fa-stamp text-blue-500 mr-1"></i> Izin Habis / Segera Habis</h2>
                <a href="{{ route('poles.permits') }}" class="text-xs text-blue-600 hover:underline">Semua</a>
            </div>
            <div class="divide-y divide-gray-100">
                @forelse($expiringPermits as $p)
                <div class="flex items-center justify-between gap-3 px-5 py-3">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-800 truncate">{{ $p->title }}</p>
                        <p class="text-xs text-gray-500 truncate">{{ $p->typeLabel() }} · {{ $p->issuer }}{{ $p->permit_number ? ' · No. ' . $p->permit_number : '' }}</p>
                    </div>
                    <div class="text-right shrink-0">
                        @include('features.poles.admin._state', ['state' => $p->validityState()])
                        <p class="text-xs text-gray-500 mt-1">s/d {{ $p->valid_until->format('d/m/Y') }}</p>
                    </div>
                </div>
                @empty
                <p class="px-5 py-6 text-center text-sm text-gray-400">Tidak ada izin yang habis dalam {{ $days }} hari.</p>
                @endforelse
            </div>
        </div>
    </div>

    @if($canManage)
    <form method="POST" action="{{ route('poles.settings.update') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
        @csrf
        <h2 class="font-semibold text-gray-800"><i class="fas fa-sliders text-blue-500 mr-1"></i> Pengaturan</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <label class="flex items-start gap-3 text-sm text-gray-700">
                <input type="checkbox" name="poles_enabled" value="1" class="mt-1 rounded" @checked($settings['poles_enabled'])>
                <span><b>Aktifkan Sewa Tiang &amp; Izin</b><br><span class="text-xs text-gray-500">Kirim pengingat harian (notifikasi staf + WA opsional) dan tampilkan menu Data Tiang di portal &amp; aplikasi teknisi.</span></span>
            </label>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Ingatkan H- (hari sebelum jatuh tempo / habis izin)</label>
                <input type="number" name="poles_remind_days" min="1" max="180" value="{{ $settings['poles_remind_days'] }}" class="{{ $inp }} max-w-[8rem]">
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Nomor WA penerima ringkasan pengingat (opsional)</label>
                <input type="text" name="poles_wa_numbers" value="{{ $settings['poles_wa_numbers'] }}" placeholder="08123456789, 628xxxx" class="{{ $inp }}">
                <p class="text-xs text-gray-500 mt-1">Pisahkan dengan koma. Dikirim lewat gateway WhatsApp default bila WhatsApp aktif. Notifikasi staf selalu dikirim ke Administrator &amp; pengelola menu ini.</p>
            </div>
        </div>
        <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-floppy-disk"></i> Simpan Pengaturan</button>
    </form>
    @endif
</div>
@endsection

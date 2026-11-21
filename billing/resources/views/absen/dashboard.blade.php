@extends($layout)

@section('title', 'Dashboard')

@section('content')
<div class="space-y-4 max-w-5xl">
@include('absen._nav')

@php
    $in  = $today->get('CHECK_IN');
    $out = $today->get('CHECK_OUT');
    $hour = now()->hour;
    $greet = $hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 18 ? 'Selamat sore' : 'Selamat malam'));
    $monthParam = ['month' => now()->format('Y-m')];
@endphp

{{-- Sapaan + aksi utama --}}
<div class="rounded-2xl p-5 sm:p-6 text-white shadow-sm" style="background:linear-gradient(135deg,#2563eb 0%,#1d4ed8 60%,#1e40af 100%)">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-sm text-blue-100">{{ $greet }},</p>
            <h1 class="text-xl sm:text-2xl font-bold">{{ $employee->full_name }}</h1>
            <p class="text-sm text-blue-100 mt-1">{{ $employee->title ?: $employee->role_label }} · {{ $employee->employee_code }}</p>
        </div>
        <div class="text-right">
            <p class="text-3xl font-bold tabular-nums" x-data="{t:''}" x-init="const f=()=>t=new Date().toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit'});f();setInterval(f,10000)" x-text="t">{{ now()->format('H:i') }}</p>
            <p class="text-xs text-blue-100">{{ now()->translatedFormat('l, d F Y') }}</p>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 mt-5">
        <div class="bg-white/10 rounded-xl p-3">
            <p class="text-[11px] uppercase tracking-wide text-blue-100">Check-in</p>
            <p class="text-lg font-bold">{{ $in ? $in->captured_at->format('H:i') : '--:--' }}</p>
            @if($in)<span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-white/90 {{ $in->status === 'LATE' ? 'text-amber-700' : 'text-green-700' }}">{{ $in->status_label }}</span>@endif
        </div>
        <div class="bg-white/10 rounded-xl p-3">
            <p class="text-[11px] uppercase tracking-wide text-blue-100">Check-out</p>
            <p class="text-lg font-bold">{{ $out ? $out->captured_at->format('H:i') : '--:--' }}</p>
            @if($out)<span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-white/90 {{ $out->status === 'EARLY_LEAVE' ? 'text-orange-700' : 'text-green-700' }}">{{ $out->status_label }}</span>@endif
        </div>
    </div>

    @if(!$employee->faceProfile)
        <a href="{{ route('absen.enroll') }}" class="mt-4 w-full inline-flex items-center justify-center gap-2 py-3 rounded-xl bg-white text-blue-700 font-semibold text-sm hover:bg-blue-50">
            <i class="fas fa-face-smile"></i> Rekam Wajah Dulu
        </a>
    @elseif(!$in || !$out)
        <a href="{{ route('absen.scan') }}" class="mt-4 w-full inline-flex items-center justify-center gap-2 py-3 rounded-xl bg-white text-blue-700 font-semibold text-sm hover:bg-blue-50">
            <i class="fas fa-face-smile"></i> {{ !$in ? 'Check-in Sekarang' : 'Check-out Sekarang' }}
        </a>
    @else
        <div class="mt-4 w-full inline-flex items-center justify-center gap-2 py-3 rounded-xl bg-white/15 font-semibold text-sm">
            <i class="fas fa-circle-check"></i> Absensi hari ini lengkap
        </div>
    @endif
</div>

{{-- Statistik bulan ini --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
    @foreach([
        ['Hadir', $stats['present'], 'fa-circle-check', 'bg-green-50 text-green-600', route('absen.history', $monthParam)],
        ['Terlambat', $stats['late'], 'fa-clock', 'bg-amber-50 text-amber-600', route('absen.history', $monthParam + ['status' => 'LATE'])],
        ['Pulang Cepat', $stats['early'], 'fa-person-walking-arrow-right', 'bg-orange-50 text-orange-600', route('absen.history', $monthParam + ['status' => 'EARLY_LEAVE'])],
        ['Hari Izin', $stats['leave'], 'fa-calendar-minus', 'bg-blue-50 text-blue-600', route('absen.leaves', ['status' => 'APPROVED', 'from' => now()->startOfMonth()->toDateString()])],
    ] as [$label, $value, $icon, $color, $href])
    <a href="{{ $href }}" title="Lihat {{ $label }}" class="block hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer bg-white rounded-xl border border-gray-100 shadow-sm p-4">
        <div class="flex items-center justify-between">
            <p class="text-xs font-semibold text-gray-500 uppercase">{{ $label }}</p>
            <span class="w-8 h-8 rounded-lg {{ $color }} flex items-center justify-center"><i class="fas {{ $icon }} text-sm"></i></span>
        </div>
        <p class="text-2xl font-bold text-gray-800 mt-2">{{ $value }}</p>
        <p class="text-[11px] text-gray-400">Bulan {{ now()->translatedFormat('F') }}</p>
    </a>
    @endforeach
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    {{-- Info kerja --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700"><i class="fas fa-briefcase text-gray-400 mr-1"></i> Info Kerja</h2></div>
        <dl class="divide-y divide-gray-100 text-sm">
            <div class="px-5 py-2.5 flex justify-between gap-3"><dt class="text-gray-500">Shift</dt>
                <dd class="font-medium text-gray-800 text-right">{{ $employee->shift ? $employee->shift->name . ' (' . $employee->shift->start_time . '–' . $employee->shift->end_time . ')' : 'Pilih saat absen' }}</dd></div>
            <div class="px-5 py-2.5 flex justify-between gap-3"><dt class="text-gray-500">Hari kerja</dt>
                <dd class="font-medium text-gray-800 text-right">{{ $employee->shift?->days_label ?? '-' }}</dd></div>
            <div class="px-5 py-2.5 flex justify-between gap-3"><dt class="text-gray-500">Lokasi kantor</dt>
                <dd class="font-medium text-gray-800 text-right">{{ $employee->officeLocation?->name ?? 'Kantor terdekat' }}</dd></div>
            <div class="px-5 py-2.5 flex justify-between gap-3"><dt class="text-gray-500">Data wajah</dt>
                <dd class="text-right">
                    @if($employee->faceProfile)
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700">Terdaftar</span>
                    @else
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">Belum direkam</span>
                    @endif
                </dd></div>
            <div class="px-5 py-2.5 flex justify-between gap-3"><dt class="text-gray-500">Izin</dt>
                <dd class="text-right text-xs">
                    <a href="{{ route('absen.leaves', ['status' => 'PENDING']) }}" title="Lihat izin menunggu" class="px-2 py-0.5 rounded-full font-semibold bg-amber-100 text-amber-700 hover:opacity-80 transition">{{ $leaveStats['pending'] }} menunggu</a>
                    <a href="{{ route('absen.leaves', ['status' => 'APPROVED']) }}" title="Lihat izin disetujui" class="px-2 py-0.5 rounded-full font-semibold bg-green-100 text-green-700 hover:opacity-80 transition">{{ $leaveStats['approved'] }} disetujui</a>
                </dd></div>
            @if(!empty($leaveBalance))
            <div class="px-5 py-2.5 flex justify-between gap-3"><dt class="text-gray-500">Sisa cuti tahunan</dt>
                <dd class="text-right font-semibold {{ $leaveBalance['remaining'] > 0 ? 'text-blue-700' : 'text-red-600' }}">{{ $leaveBalance['remaining'] }} / {{ $leaveBalance['entitlement'] }} hari</dd></div>
            @endif
        </dl>
    </div>

    {{-- Aktivitas terakhir --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <h2 class="text-sm font-semibold text-gray-700"><i class="fas fa-clock-rotate-left text-gray-400 mr-1"></i> Aktivitas Terakhir</h2>
            <a href="{{ route('absen.history') }}" class="text-xs text-blue-600 hover:underline">Lihat semua</a>
        </div>
        <ul class="divide-y divide-gray-100">
            @forelse($recent as $r)
            <li class="px-5 py-2.5 flex items-center gap-3">
                <span class="w-8 h-8 rounded-lg flex items-center justify-center {{ $r->attendance_type === 'CHECK_IN' ? 'bg-blue-50 text-blue-600' : 'bg-indigo-50 text-indigo-600' }}">
                    <i class="fas {{ $r->attendance_type === 'CHECK_IN' ? 'fa-right-to-bracket' : 'fa-right-from-bracket' }} text-xs"></i>
                </span>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-gray-800">{{ $r->type_label }} · {{ $r->captured_at->format('H:i') }}</p>
                    <p class="text-xs text-gray-400 truncate">{{ $r->captured_at->translatedFormat('D, d M Y') }} · {{ $r->officeLocation?->name ?? $r->branch_code }}</p>
                </div>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $r->status_badge }}">{{ $r->status_label }}</span>
            </li>
            @empty
            <li class="px-5 py-8 text-center text-sm text-gray-400">Belum ada aktivitas absensi.</li>
            @endforelse
        </ul>
    </div>
</div>
</div>
@endsection

@extends('layouts.app')

@section('title', 'Offboarding ' . ($o->employee?->full_name ?? ''))

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $d  = fn ($date) => $date ? $date->translatedFormat('d M Y') : '-';
    $e  = $o->employee;
    $st = $o->settlement ?? [];
    $editable = $canEdit && $o->status === 'PROCESS';
@endphp
<div class="space-y-6 max-w-5xl">

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Offboarding · {{ $e?->full_name ?? '-' }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ $o->type_label }} · pemberitahuan {{ $d($o->notice_date) }} · hari kerja terakhir <strong>{{ $d($o->last_working_date) }}</strong></p>
            <div class="flex flex-wrap gap-1.5 mt-1.5">
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $o->status_badge }}">{{ $o->status_label }}</span>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-gray-100 text-gray-600">Progres {{ $o->progress }}%</span>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('absensi.offboarding.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                <i class="fas fa-arrow-left"></i> Daftar
            </a>
            @if($e)
            <a href="{{ route('absensi.employees.profile', ['employee' => $e->id, 'tab' => 'offboarding']) }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                <i class="fas fa-id-card"></i> Profil
            </a>
            @endif
        </div>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Checklist & aset --}}
        <form method="POST" action="{{ route('absensi.offboarding.update', $o) }}" class="lg:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-5">
            @csrf @method('PUT')
            <div>
                <h3 class="font-semibold text-gray-800 mb-3">Checklist</h3>
                <div class="space-y-2">
                    @foreach($o->checklist ?? [] as $i => $c)
                    <label class="flex items-center gap-3 p-3 rounded-lg border {{ !empty($c['done']) ? 'border-green-200 bg-green-50' : 'border-gray-200' }}">
                        <input type="hidden" name="checklist[{{ $i }}][key]" value="{{ $c['key'] ?? $i }}">
                        <input type="hidden" name="checklist[{{ $i }}][done]" value="0">
                        <input type="checkbox" name="checklist[{{ $i }}][done]" value="1" @checked(!empty($c['done'])) @disabled(!$editable) class="w-4 h-4">
                        <span class="text-sm text-gray-700">{{ $c['label'] ?? $c['key'] ?? '-' }}</span>
                        @if(($c['key'] ?? '') === 'account')
                            <span class="ml-auto text-[11px] text-gray-400">dicentang → login karyawan dinonaktifkan saat selesai</span>
                        @endif
                    </label>
                    @endforeach
                </div>
            </div>
            <div>
                <h3 class="font-semibold text-gray-800 mb-3">Pengembalian Aset Inventaris</h3>
                <div class="space-y-2">
                    @forelse($o->assets ?? [] as $i => $a)
                    <label class="flex items-center gap-3 p-3 rounded-lg border {{ !empty($a['returned']) ? 'border-green-200 bg-green-50' : 'border-gray-200' }}">
                        <input type="hidden" name="assets[{{ $i }}][item_id]" value="{{ $a['item_id'] ?? '' }}">
                        <input type="hidden" name="assets[{{ $i }}][returned]" value="0">
                        <input type="checkbox" name="assets[{{ $i }}][returned]" value="1" @checked(!empty($a['returned'])) @disabled(!$editable) class="w-4 h-4">
                        <span class="text-sm text-gray-700">{{ $a['name'] ?? '-' }}</span>
                        <span class="ml-auto text-xs text-gray-500">× {{ $a['qty'] ?? 1 }}</span>
                    </label>
                    @empty
                    <p class="text-sm text-gray-400">Tidak ada aset inventaris yang dipegang karyawan saat offboarding dimulai.</p>
                    @endforelse
                </div>
                <p class="text-xs text-gray-400 mt-2">Catat pengembalian fisik barang di menu Inventaris; centang di sini sebagai checklist.</p>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Alasan / catatan</label>
                <textarea name="reason" rows="2" maxlength="2000" @disabled(!$editable) class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm disabled:bg-gray-50">{{ old('reason', $o->reason) }}</textarea>
            </div>
            @if($editable)
            <div class="flex justify-end">
                <button class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-floppy-disk mr-1"></i> Simpan Checklist</button>
            </div>
            @endif
        </form>

        {{-- Settlement --}}
        <div class="space-y-4">
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3 text-sm">
                <h3 class="font-semibold text-gray-800">Settlement Akhir</h3>
                @php $ls = $st['last_salary'] ?? null; @endphp
                <div class="border-b border-gray-50 pb-2">
                    <p class="text-gray-500">Gaji terakhir (perkiraan)</p>
                    @if($ls)
                        <p class="text-lg font-bold text-gray-800">{{ $rp($ls['net'] ?? 0) }}</p>
                        <p class="text-[11px] text-gray-400">{{ \Illuminate\Support\Carbon::parse($ls['start'])->translatedFormat('d M') }} – {{ \Illuminate\Support\Carbon::parse($ls['end'])->translatedFormat('d M Y') }} · hadir {{ $ls['present_days'] ?? 0 }}/{{ $ls['scheduled_days'] ?? 0 }} hari · bruto {{ $rp($ls['gross'] ?? 0) }} · potongan {{ $rp($ls['total_deductions'] ?? 0) }}</p>
                    @else
                        <p class="text-gray-400">Belum tersedia (profil gaji / mesin penggajian).</p>
                    @endif
                </div>
                <div class="flex justify-between border-b border-gray-50 pb-2">
                    <span class="text-gray-500">Sisa kasbon</span>
                    <span class="font-semibold {{ ($st['loan_outstanding'] ?? 0) > 0 ? 'text-red-600' : 'text-gray-800' }}">{{ $rp($st['loan_outstanding'] ?? 0) }}</span>
                </div>
                <div class="flex justify-between border-b border-gray-50 pb-2">
                    <span class="text-gray-500">Sisa cuti tahunan</span>
                    <span class="font-semibold text-gray-800">{{ $st['leave_remaining'] ?? 0 }} hari</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Kompensasi sisa cuti</span>
                    <span class="font-semibold text-gray-800">{{ $rp($st['leave_compensation'] ?? 0) }}</span>
                </div>
                <p class="text-[11px] text-gray-400">Kompensasi = sisa cuti × upah harian ({{ $rp($st['daily_wage'] ?? 0) }}; gaji pokok ÷ 25). Tambahkan ke slip gaji terakhir lewat penyesuaian bila dibayarkan. Sisa kasbon dipotong otomatis di slip berikutnya atau dilunasi manual di Finance.</p>
                @if(!empty($st['calculated_at']))<p class="text-[11px] text-gray-400">Dihitung {{ \Illuminate\Support\Carbon::parse($st['calculated_at'])->translatedFormat('d M Y H:i') }}</p>@endif
            </div>

            @if($editable)
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
                <form method="POST" action="{{ route('absensi.offboarding.complete.update', $o) }}" onsubmit="return confirm('Selesaikan offboarding? Karyawan dinonaktifkan. Semua checklist & aset harus sudah selesai.')">
                    @csrf
                    <button class="w-full px-4 py-2 rounded-lg text-sm text-white bg-green-600 hover:bg-green-700"><i class="fas fa-flag-checkered mr-1"></i> Selesaikan Offboarding</button>
                </form>
                <form method="POST" action="{{ route('absensi.offboarding.cancel.update', $o) }}" onsubmit="return confirm('Batalkan offboarding? Tanggal resign & akhir kontrak dikembalikan seperti sebelumnya.')">
                    @csrf
                    <button class="w-full px-4 py-2 rounded-lg text-sm border border-red-300 text-red-600 hover:bg-red-50"><i class="fas fa-ban mr-1"></i> Batalkan</button>
                </form>
            </div>
            @endif

            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 text-xs text-gray-500 space-y-1">
                <p>Dibuat oleh {{ $o->createdBy?->name ?? '-' }} · {{ $o->created_at?->translatedFormat('d M Y H:i') }}</p>
                @if($o->completed_at)<p>Diselesaikan oleh {{ $o->completedBy?->name ?? '-' }} · {{ $o->completed_at->translatedFormat('d M Y H:i') }}</p>@endif
            </div>
        </div>
    </div>
</div>
@endsection

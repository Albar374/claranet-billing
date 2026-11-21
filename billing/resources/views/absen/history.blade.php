@extends($layout)

@section('title', 'Riwayat Absensi')

@section('content')
<div class="space-y-4 max-w-5xl">
@include('absen._nav')

@php
    $ins = $records->where('attendance_type', 'CHECK_IN');
@endphp
<div class="flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Riwayat Absensi</h1>
        <p class="text-sm text-gray-500 mt-1">Periode {{ $month->translatedFormat('F Y') }}</p>
    </div>
    <form method="GET">
        @if(request()->filled('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
        <input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ now()->format('Y-m') }}"
               class="border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white" onchange="this.form.submit()">
    </form>
</div>

@if(request()->filled('status'))
<div class="flex flex-wrap items-center gap-2 text-sm">
    <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-amber-50 text-amber-700 border border-amber-100"><i class="fas fa-filter"></i> Hanya hari berstatus {{ \App\Models\HrAttendanceRecord::STATUSES[request('status')] ?? request('status') }}</span>
    <a href="{{ route('absen.history', ['month' => $month->format('Y-m')]) }}" class="text-xs text-blue-600 hover:underline">Hapus filter</a>
</div>
@endif

<div class="grid grid-cols-3 gap-3">
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs font-semibold text-gray-500 uppercase">Hadir</p><p class="text-2xl font-bold text-gray-800 mt-1">{{ $ins->count() }}</p></div>
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs font-semibold text-gray-500 uppercase">Terlambat</p><p class="text-2xl font-bold text-amber-600 mt-1">{{ $ins->where('status', 'LATE')->count() }}</p></div>
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs font-semibold text-gray-500 uppercase">Pulang Cepat</p><p class="text-2xl font-bold text-orange-600 mt-1">{{ $records->where('status', 'EARLY_LEAVE')->count() }}</p></div>
</div>

<div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                <tr>
                    <th class="px-4 py-3 text-left">Tanggal</th>
                    <th class="px-4 py-3 text-left">Masuk</th>
                    <th class="px-4 py-3 text-left">Pulang</th>
                    <th class="px-4 py-3 text-left hidden md:table-cell">Lokasi</th>
                    <th class="px-4 py-3 text-left hidden md:table-cell">Shift</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($days as $date => $pair)
                @php $in = $pair->get('CHECK_IN'); $out = $pair->get('CHECK_OUT'); $any = $in ?? $out; @endphp
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 font-medium text-gray-800 whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('D, d M') }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        @if($in)<span class="font-medium">{{ $in->captured_at->format('H:i') }}</span>
                            <span class="ml-1 px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $in->status_badge }}">{{ $in->status_label }}</span>
                        @else<span class="text-gray-300">—</span>@endif
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        @if($out)<span class="font-medium">{{ $out->captured_at->format('H:i') }}</span>
                            <span class="ml-1 px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $out->status_badge }}">{{ $out->status_label }}</span>
                        @else<span class="text-gray-300">—</span>@endif
                    </td>
                    <td class="px-4 py-3 text-gray-600 hidden md:table-cell">{{ $any->officeLocation?->name ?? $any->branch_code }}</td>
                    <td class="px-4 py-3 text-gray-600 hidden md:table-cell">{{ $any->shift?->name ?? '-' }}</td>
                </tr>
                @empty
                <tr><td colspan="5" class="px-4 py-10 text-center text-gray-400">Tidak ada absensi pada periode ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
</div>
@endsection

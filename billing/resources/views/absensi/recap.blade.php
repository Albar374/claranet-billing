@extends('layouts.app')

@section('title', 'Rekap Absensi')

@section('content')
<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Rekap Absensi per Karyawan</h1>
            <p class="text-sm text-gray-500 mt-1">Periode {{ $from->translatedFormat('d M Y') }} – {{ $to->translatedFormat('d M Y') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('absensi.records.index', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                <i class="fas fa-arrow-left"></i> Riwayat
            </a>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'excel']) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white bg-green-600 hover:bg-green-700"><i class="fas fa-file-excel"></i> Excel</a>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white bg-red-600 hover:bg-red-700"><i class="fas fa-file-pdf"></i> PDF</a>
        </div>
    </div>

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex flex-wrap gap-3 items-end">
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Dari</label>
            <input type="date" name="from" value="{{ $from->toDateString() }}" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Sampai</label>
            <input type="date" name="to" value="{{ $to->toDateString() }}" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <button class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i> Tampilkan</button>
    </form>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Karyawan</th>
                        <th class="px-4 py-3 text-left">Shift</th>
                        <th class="px-4 py-3 text-right">Hadir</th>
                        <th class="px-4 py-3 text-right">Terlambat</th>
                        <th class="px-4 py-3 text-right">Pulang Cepat</th>
                        <th class="px-4 py-3 text-right">Check-out</th>
                        <th class="px-4 py-3 text-right">Izin (hari)</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rows as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3"><p class="font-medium text-gray-800">{{ $r['employee']->full_name }}</p><p class="text-xs text-gray-400">{{ $r['employee']->employee_code }} · {{ $r['employee']->title ?: $r['employee']->role_label }}</p></td>
                        <td class="px-4 py-3 text-gray-600">{{ $r['employee']->shift?->name ?? '-' }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-gray-800">{{ $r['present'] }}</td>
                        <td class="px-4 py-3 text-right {{ $r['late'] ? 'text-amber-600 font-semibold' : 'text-gray-400' }}">{{ $r['late'] }}</td>
                        <td class="px-4 py-3 text-right {{ $r['early'] ? 'text-orange-600 font-semibold' : 'text-gray-400' }}">{{ $r['early'] }}</td>
                        <td class="px-4 py-3 text-right text-gray-600">{{ $r['checkout'] }}</td>
                        <td class="px-4 py-3 text-right {{ $r['leave'] ? 'text-blue-600 font-semibold' : 'text-gray-400' }}">{{ $r['leave'] }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('absensi.records.index', ['employee_id' => $r['employee']->id, 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Lihat riwayat"><i class="fas fa-list text-xs"></i></a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-gray-400">Belum ada karyawan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

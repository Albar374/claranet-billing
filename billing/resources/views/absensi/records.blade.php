@extends('layouts.app')

@section('title', 'Riwayat Absensi')

@section('content')
{{-- Kelas badge status (dari model) agar ikut ter-compile Tailwind:
     bg-green-100 text-green-700 bg-amber-100 text-amber-700 bg-orange-100 text-orange-700
     bg-red-100 text-red-700 bg-gray-100 text-gray-600 --}}
<div class="space-y-6" x-data="{ detail: null }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Riwayat Absensi</h1>
            <p class="text-sm text-gray-500 mt-1">Semua catatan check-in & check-out karyawan</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('absensi.records.recap', request()->only('from', 'to')) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                <i class="fas fa-table-list"></i> Rekap per Karyawan
            </a>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'excel']) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white bg-green-600 hover:bg-green-700">
                <i class="fas fa-file-excel"></i> Excel
            </a>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white bg-red-600 hover:bg-red-700">
                <i class="fas fa-file-pdf"></i> PDF
            </a>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-4 xl:grid-cols-7 gap-3 items-end">
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Dari</label>
            <input type="date" name="from" value="{{ request('from') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Sampai</label>
            <input type="date" name="to" value="{{ request('to') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Karyawan</label>
            <select name="employee_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach($employees as $e)<option value="{{ $e->id }}" @selected(request('employee_id') == $e->id)>{{ $e->full_name }} ({{ $e->employee_code }})</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Lokasi</label>
            <select name="office_location_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach($locations as $l)<option value="{{ $l->id }}" @selected(request('office_location_id') == $l->id)>{{ $l->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Tipe</label>
            <select name="type" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach(\App\Models\HrAttendanceRecord::TYPES as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select name="status" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach(\App\Models\HrAttendanceRecord::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i> Filter</button>
            <a href="{{ route('absensi.records.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600" title="Reset"><i class="fas fa-rotate-left"></i></a>
        </div>
    </form>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Waktu</th>
                        <th class="px-4 py-3 text-left">Karyawan</th>
                        <th class="px-4 py-3 text-left">Tipe</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Shift</th>
                        <th class="px-4 py-3 text-left">Lokasi</th>
                        <th class="px-4 py-3 text-right">Jarak</th>
                        <th class="px-4 py-3 text-right">Wajah</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($records as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 whitespace-nowrap"><p class="font-medium text-gray-800">{{ $r->captured_at->format('H:i') }}</p><p class="text-xs text-gray-400">{{ $r->captured_at->translatedFormat('D, d M Y') }}</p></td>
                        <td class="px-4 py-3"><p class="font-medium text-gray-800">{{ $r->employee?->full_name ?? '-' }}</p><p class="text-xs text-gray-400">{{ $r->employee?->employee_code }}</p></td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="inline-flex items-center gap-1 text-xs font-medium {{ $r->attendance_type === 'CHECK_IN' ? 'text-blue-700' : 'text-indigo-700' }}">
                                <i class="fas {{ $r->attendance_type === 'CHECK_IN' ? 'fa-right-to-bracket' : 'fa-right-from-bracket' }}"></i> {{ $r->type_label }}
                            </span>
                        </td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $r->status_badge }}">{{ $r->status_label }}</span></td>
                        <td class="px-4 py-3 text-gray-600">{{ $r->shift?->name ?? '-' }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $r->officeLocation?->name ?? $r->branch_code }}</td>
                        <td class="px-4 py-3 text-right text-gray-600 tabular-nums">{{ number_format($r->distance_meters, 0, ',', '.') }} m</td>
                        <td class="px-4 py-3 text-right tabular-nums {{ $r->face_confidence >= 0.5 ? 'text-green-700' : 'text-amber-600' }}">{{ round($r->face_confidence * 100) }}%</td>
                        <td class="px-4 py-3 text-right">
                            @php
                                $detail = [
                                    'name' => $r->employee?->full_name, 'code' => $r->employee?->employee_code,
                                    'type' => $r->type_label, 'status' => $r->status_label,
                                    'time' => $r->captured_at->translatedFormat('l, d F Y H:i:s'),
                                    'office' => $r->officeLocation?->name ?? $r->branch_code, 'shift' => $r->shift?->name,
                                    'lat' => $r->latitude, 'lng' => $r->longitude, 'acc' => round($r->accuracy), 'dist' => round($r->distance_meters),
                                    'face' => round($r->face_confidence * 100), 'live' => round($r->liveness_score * 100),
                                    'note' => $r->note, 'ip' => $r->ip_address, 'ua' => $r->user_agent,
                                ];
                            @endphp
                            <button type="button" @click='detail = @json($detail)' class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Detail"><i class="fas fa-eye text-xs"></i></button>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="px-4 py-10 text-center text-gray-400">Tidak ada data absensi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($records->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $records->links() }}</div>@endif
    </div>

    {{-- Modal detail --}}
    <div x-show="detail" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="detail=null">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-6" x-show="detail">
            <template x-if="detail">
                <div class="space-y-4">
                    <div class="flex items-start justify-between">
                        <div>
                            <h3 class="text-lg font-bold text-gray-800" x-text="detail.name"></h3>
                            <p class="text-sm text-gray-500" x-text="detail.code + ' · ' + detail.type + ' · ' + detail.status"></p>
                        </div>
                        <button @click="detail=null" class="p-1.5 text-gray-400 hover:text-gray-600"><i class="fas fa-xmark"></i></button>
                    </div>
                    <dl class="grid grid-cols-3 gap-x-3 gap-y-2 text-sm">
                        <dt class="text-gray-500">Waktu</dt><dd class="col-span-2 font-medium text-gray-800" x-text="detail.time"></dd>
                        <dt class="text-gray-500">Shift</dt><dd class="col-span-2 text-gray-800" x-text="detail.shift || '-'"></dd>
                        <dt class="text-gray-500">Lokasi</dt><dd class="col-span-2 text-gray-800" x-text="detail.office"></dd>
                        <dt class="text-gray-500">Koordinat</dt>
                        <dd class="col-span-2"><a :href="'https://www.google.com/maps?q=' + detail.lat + ',' + detail.lng" target="_blank" class="text-blue-600 hover:underline font-mono text-xs" x-text="detail.lat + ', ' + detail.lng"></a></dd>
                        <dt class="text-gray-500">Jarak / akurasi</dt><dd class="col-span-2 text-gray-800" x-text="detail.dist + ' m · ± ' + detail.acc + ' m'"></dd>
                        <dt class="text-gray-500">Wajah / liveness</dt><dd class="col-span-2 text-gray-800" x-text="detail.face + '% · ' + detail.live + '%'"></dd>
                        <dt class="text-gray-500">Catatan</dt><dd class="col-span-2 text-gray-800" x-text="detail.note || '-'"></dd>
                        <dt class="text-gray-500">IP</dt><dd class="col-span-2 text-gray-800" x-text="detail.ip || '-'"></dd>
                        <dt class="text-gray-500">Perangkat</dt><dd class="col-span-2 text-xs text-gray-500 break-all" x-text="detail.ua || '-'"></dd>
                    </dl>
                </div>
            </template>
        </div>
    </div>
</div>
@endsection

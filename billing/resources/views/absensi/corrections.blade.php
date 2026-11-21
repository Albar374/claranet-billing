@extends('layouts.app')

@section('title', 'Koreksi Absensi')

@section('content')
<div class="space-y-6" x-data="{ modal: false, review: false, action: '', decision: '', name: '' }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Koreksi Absensi</h1>
            <p class="text-sm text-gray-500 mt-1">Pengajuan perbaikan jam masuk/pulang karyawan. Koreksi yang disetujui langsung masuk ke riwayat absensi.</p>
        </div>
        @if($canReview)
        <button @click="modal = true" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
            <i class="fas fa-pen-to-square"></i> Koreksi Langsung
        </button>
        @endif
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach([['', 'Total', $counts->sum(), 'fa-inbox', 'bg-indigo-50 text-indigo-600'], ['PENDING', 'Menunggu', $counts['PENDING'] ?? 0, 'fa-hourglass-half', 'bg-amber-50 text-amber-600'], ['APPROVED', 'Disetujui', $counts['APPROVED'] ?? 0, 'fa-circle-check', 'bg-green-50 text-green-600'], ['REJECTED', 'Ditolak', $counts['REJECTED'] ?? 0, 'fa-circle-xmark', 'bg-red-50 text-red-600']] as [$st, $label, $val, $icon, $color])
        <a href="{{ route('absensi.corrections.index', $st ? ['status' => $st] : []) }}"
           class="bg-white rounded-xl border shadow-sm p-5 hover:border-blue-300 {{ request('status', '') === $st ? 'border-blue-400 ring-1 ring-blue-200' : 'border-gray-100' }}">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">{{ $label }}</p>
                <span class="w-9 h-9 rounded-lg {{ $color }} flex items-center justify-center"><i class="fas {{ $icon }}"></i></span>
            </div>
            <p class="text-2xl font-bold text-gray-800 mt-2">{{ $val }}</p>
        </a>
        @endforeach
    </div>

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        <div class="col-span-2 md:col-span-1">
            <label class="block text-xs font-medium text-gray-600 mb-1">Cari</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama / nomor" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Bulan</label>
            <input type="month" name="month" value="{{ request('month') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select name="status" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach(\App\Models\HrAttendanceCorrection::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i> Filter</button>
            <a href="{{ route('absensi.corrections.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-rotate-left"></i></a>
        </div>
    </form>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Karyawan</th>
                        <th class="px-4 py-3 text-left">Tanggal</th>
                        <th class="px-4 py-3 text-left">Jam Koreksi</th>
                        <th class="px-4 py-3 text-left">Alasan</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($items as $c)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3"><p class="font-medium text-gray-800">{{ $c->employee?->full_name ?? '-' }}</p><p class="text-xs text-gray-400">{{ $c->request_number }} · {{ $c->created_at->format('d/m/Y H:i') }}</p></td>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-700">{{ $c->date->translatedFormat('D, d M Y') }}</td>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-700">
                            <p>Masuk: <b>{{ $c->check_in_time ? substr($c->check_in_time, 0, 5) : '—' }}</b></p>
                            <p>Pulang: <b>{{ $c->check_out_time ? substr($c->check_out_time, 0, 5) : '—' }}</b></p>
                        </td>
                        <td class="px-4 py-3 text-gray-600 max-w-xs">
                            <p class="line-clamp-2">{{ $c->reason }}</p>
                            @if($c->attachment_path)<a href="{{ route('absensi.corrections.file', $c) }}" target="_blank" class="text-xs text-blue-600 hover:underline"><i class="fas fa-paperclip"></i> Lampiran</a>@endif
                            @if($c->review_note)<p class="text-xs text-gray-500 mt-1">Catatan: {{ $c->review_note }}</p>@endif
                            @if($c->reviewer_name)<p class="text-xs text-gray-400 mt-1">oleh {{ $c->reviewer_name }} · {{ $c->reviewed_at?->format('d/m/Y H:i') }}@if($c->direct) (koreksi langsung)@endif</p>@endif
                        </td>
                        <td class="px-4 py-3">
                            @php $badge = ['PENDING' => 'bg-amber-100 text-amber-700', 'APPROVED' => 'bg-green-100 text-green-700', 'REJECTED' => 'bg-red-100 text-red-700'][$c->status] ?? 'bg-gray-100 text-gray-700'; @endphp
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $badge }}">{{ $c->status_label }}</span>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($c->status === 'PENDING' && $canReview)
                            <button type="button" @click="review = true; action = '{{ route('absensi.corrections.review', $c) }}'; decision = 'APPROVE'; name = @js($c->employee?->full_name)" class="px-2.5 py-1 rounded-lg text-xs text-white bg-green-600 hover:bg-green-700">Setujui</button>
                            <button type="button" @click="review = true; action = '{{ route('absensi.corrections.review', $c) }}'; decision = 'REJECT'; name = @js($c->employee?->full_name)" class="px-2.5 py-1 rounded-lg text-xs text-white bg-red-600 hover:bg-red-700">Tolak</button>
                            @else
                            <span class="text-xs text-gray-400">—</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Belum ada pengajuan koreksi. Karyawan mengajukan lewat aplikasi {{ staff_app_name() }} (Absensi → Koreksi Absen).</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($items->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $items->links() }}</div>@endif
    </div>

    {{-- Modal setujui / tolak --}}
    <div x-show="review" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="review=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <input type="hidden" name="action" :value="decision">
                <h3 class="text-lg font-bold text-gray-800" x-text="(decision === 'APPROVE' ? 'Setujui' : 'Tolak') + ' koreksi'"></h3>
                <p class="text-sm text-gray-500" x-text="name"></p>
                <p class="text-xs text-gray-500" x-show="decision === 'APPROVE'">Jam koreksi akan ditulis ke absensi tanggal tersebut; status telat dihitung ulang dari shift.</p>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan untuk karyawan</label>
                    <textarea name="note" rows="3" maxlength="1000" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="review=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" :class="decision === 'APPROVE' ? 'bg-green-600 hover:bg-green-700' : 'bg-red-600 hover:bg-red-700'" x-text="decision === 'APPROVE' ? 'Setujui' : 'Tolak'"></button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal koreksi langsung --}}
    @if($canReview)
    <div x-show="modal" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="modal=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg">
            <form action="{{ route('absensi.corrections.store') }}" method="POST" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">Koreksi Langsung</h3>
                <p class="text-xs text-gray-500">Koreksi oleh HR langsung diterapkan ke absensi dan karyawan diberi notifikasi.</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Karyawan *</label>
                        <select name="employee_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            <option value="">Pilih karyawan</option>
                            @foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->full_name }} ({{ $e->employee_code }})</option>@endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal *</label>
                        <input type="date" name="date" max="{{ now()->toDateString() }}" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jam masuk</label>
                        <input type="time" name="check_in_time" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jam pulang</label>
                        <input type="time" name="check_out_time" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Alasan *</label>
                        <textarea name="reason" rows="3" required maxlength="2000" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="modal=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Terapkan</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection

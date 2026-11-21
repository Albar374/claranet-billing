@extends('layouts.app')

@section('title', 'Izin & Cuti')

@section('content')
<div class="space-y-6" x-data="leaveAdmin()">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Izin & Cuti</h1>
            <p class="text-sm text-gray-500 mt-1">Persetujuan izin, cuti, lembur, reimburse & request karyawan</p>
        </div>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach([['', 'Total', $stats['total'], 'fa-inbox', 'bg-indigo-50 text-indigo-600'], ['PENDING', 'Menunggu', $stats['pending'], 'fa-hourglass-half', 'bg-amber-50 text-amber-600'], ['APPROVED', 'Disetujui', $stats['approved'], 'fa-circle-check', 'bg-green-50 text-green-600'], ['REJECTED', 'Ditolak', $stats['rejected'], 'fa-circle-xmark', 'bg-red-50 text-red-600']] as [$st, $label, $val, $icon, $color])
        <a href="{{ route('absensi.leaves.index', $st ? ['status' => $st] : []) }}"
           class="bg-white rounded-xl border shadow-sm p-5 hover:border-blue-300 {{ request('status', '') === $st ? 'border-blue-400 ring-1 ring-blue-200' : 'border-gray-100' }}">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">{{ $label }}</p>
                <span class="w-9 h-9 rounded-lg {{ $color }} flex items-center justify-center"><i class="fas {{ $icon }}"></i></span>
            </div>
            <p class="text-2xl font-bold text-gray-800 mt-2">{{ $val }}</p>
        </a>
        @endforeach
    </div>

    @if(request()->filled('date'))
    <div class="flex flex-wrap items-center gap-2 text-sm">
        <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-blue-50 text-blue-700 border border-blue-100"><i class="fas fa-calendar-day"></i> Berlaku pada {{ \Illuminate\Support\Carbon::parse(request('date'))->translatedFormat('d F Y') }}</span>
        <a href="{{ route('absensi.leaves.index', request()->except(['date', 'page'])) }}" class="text-xs text-blue-600 hover:underline">Hapus filter</a>
    </div>
    @endif

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-5 gap-3 items-end">
        @if(request()->filled('date'))<input type="hidden" name="date" value="{{ request('date') }}">@endif
        <div class="col-span-2 md:col-span-1">
            <label class="block text-xs font-medium text-gray-600 mb-1">Cari</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama / kode / alasan" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Karyawan</label>
            <select name="employee_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach($employees as $e)<option value="{{ $e->id }}" @selected(request('employee_id') == $e->id)>{{ $e->full_name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Jenis</label>
            <select name="leave_type" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach(\App\Models\HrLeaveRequest::TYPES as $k => $v)<option value="{{ $k }}" @selected(request('leave_type') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select name="status" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach(\App\Models\HrLeaveRequest::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i> Filter</button>
            <a href="{{ route('absensi.leaves.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-rotate-left"></i></a>
        </div>
    </form>

    {{-- Aksi massal --}}
    <div x-show="selected.length" x-cloak class="flex flex-wrap items-center gap-3 p-3 rounded-xl bg-blue-50 border border-blue-200">
        <span class="text-sm text-blue-800"><b x-text="selected.length"></b> pengajuan dipilih</span>
        <button type="button" @click="openBulk('APPROVE')" class="px-3 py-1.5 rounded-lg text-sm text-white bg-green-600 hover:bg-green-700"><i class="fas fa-check"></i> Setujui</button>
        <button type="button" @click="openBulk('REJECT')" class="px-3 py-1.5 rounded-lg text-sm text-white bg-red-600 hover:bg-red-700"><i class="fas fa-xmark"></i> Tolak</button>
        <button type="button" @click="selected=[]" class="text-sm text-gray-500 hover:underline">Batal pilih</button>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 w-8"><input type="checkbox" @change="toggleAll($event.target.checked)" :checked="selected.length && selected.length === pendingIds.length"></th>
                        <th class="px-4 py-3 text-left">Karyawan</th>
                        <th class="px-4 py-3 text-left">Jenis</th>
                        <th class="px-4 py-3 text-left">Tanggal</th>
                        <th class="px-4 py-3 text-left">Alasan</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($leaves as $l)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3">@if($l->status === 'PENDING')<input type="checkbox" value="{{ $l->id }}" x-model.number="selected">@endif</td>
                        <td class="px-4 py-3"><p class="font-medium text-gray-800">{{ $l->employee?->full_name ?? '-' }}</p><p class="text-xs text-gray-400">{{ $l->employee?->employee_code }} · diajukan {{ $l->requested_at->format('d/m/Y H:i') }}</p></td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <p class="text-gray-800">{{ $l->type_label }}</p>
                            @if($l->request_hours)<p class="text-xs text-gray-400">{{ rtrim(rtrim(number_format($l->request_hours, 2, ',', '.'), '0'), ',') }} jam</p>@endif
                            @if($l->request_amount)<p class="text-xs text-gray-400">{{ format_currency($l->request_amount) }}</p>@endif
                            @if($l->target_date)<p class="text-xs text-gray-400">Pengganti {{ $l->target_date->format('d/m/Y') }}</p>@endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-700">{{ $l->date_start->format('d/m/Y') }}@if(!$l->date_start->equalTo($l->date_end)) – {{ $l->date_end->format('d/m/Y') }}@endif<p class="text-xs text-gray-400">{{ $l->total_days }} hari</p></td>
                        <td class="px-4 py-3 text-gray-600 max-w-xs">
                            <p class="line-clamp-2">{{ $l->reason }}</p>
                            @if($l->attachment_path)<a href="{{ route('absensi.leaves.file', $l) }}" target="_blank" class="text-xs text-blue-600 hover:underline"><i class="fas fa-paperclip"></i> Lampiran</a>@endif
                            @if($l->rejection_reason)<p class="text-xs text-red-600 mt-1">Ditolak: {{ $l->rejection_reason }}</p>@endif
                            @if($l->reviewed_by)<p class="text-xs text-gray-400 mt-1">oleh {{ $l->reviewed_by }} · {{ $l->reviewed_at?->format('d/m/Y H:i') }}</p>@endif
                        </td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $l->status_badge }}">{{ $l->status_label }}</span></td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($l->status === 'PENDING')
                            <button type="button" @click="openReview({{ $l->id }}, 'APPROVE', @js($l->employee?->full_name))" class="px-2.5 py-1 rounded-lg text-xs text-white bg-green-600 hover:bg-green-700">Setujui</button>
                            <button type="button" @click="openReview({{ $l->id }}, 'REJECT', @js($l->employee?->full_name))" class="px-2.5 py-1 rounded-lg text-xs text-white bg-red-600 hover:bg-red-700">Tolak</button>
                            @else
                            <span class="text-xs text-gray-400">—</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Tidak ada pengajuan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($leaves->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $leaves->links() }}</div>@endif
    </div>

    {{-- Modal review / bulk --}}
    <div x-show="modal" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="modal=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <template x-if="!bulk"><input type="hidden" name="_method" value="PATCH"></template>
                <template x-if="bulk"><div><template x-for="id in selected" :key="id"><input type="hidden" name="ids[]" :value="id"></template></div></template>
                <input type="hidden" name="action" :value="decision">
                <h3 class="text-lg font-bold text-gray-800" x-text="(decision === 'APPROVE' ? 'Setujui' : 'Tolak') + ' pengajuan'"></h3>
                <p class="text-sm text-gray-500" x-text="bulk ? selected.length + ' pengajuan dipilih' : name"></p>
                <div x-show="decision === 'REJECT' && !bulk">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Alasan penolakan</label>
                    <input type="text" name="rejection_reason" maxlength="1000" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan untuk karyawan</label>
                    <textarea name="notes" rows="3" maxlength="1000" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
                </div>
                <p class="text-xs text-gray-400"><i class="fas fa-bell"></i> Karyawan akan diberi notifikasi sesuai pengaturan absensi.</p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="modal=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" :class="decision === 'APPROVE' ? 'bg-green-600' : 'bg-red-600'" x-text="decision === 'APPROVE' ? 'Setujui' : 'Tolak'"></button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
function leaveAdmin() {
    return {
        selected: [], modal: false, bulk: false, decision: 'APPROVE', name: '', action: '',
        pendingIds: {{ Js::from($leaves->getCollection()->where('status', 'PENDING')->pluck('id')->values()) }},
        toggleAll(on) { this.selected = on ? [...this.pendingIds] : []; },
        openReview(id, decision, name) { this.bulk = false; this.decision = decision; this.name = name; this.action = '{{ url('absensi/izin') }}/' + id + '/review'; this.modal = true; },
        openBulk(decision) { this.bulk = true; this.decision = decision; this.action = '{{ route('absensi.leaves.bulk.update') }}'; this.modal = true; },
    };
}
</script>
@endpush
@endsection

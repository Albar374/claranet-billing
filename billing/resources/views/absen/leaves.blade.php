@extends($layout)

@section('title', 'Izin & Cuti')

@section('content')
<div class="space-y-4 max-w-5xl">
@include('absen._nav')

<div x-data="{ open: {{ $errors->any() ? 'true' : 'false' }}, type: '{{ old('leave_type', 'SAKIT') }}' }" class="space-y-4">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Izin & Cuti</h1>
            <p class="text-sm text-gray-500 mt-1">Ajukan izin, cuti, lembur, reimburse, dan lainnya</p>
        </div>
        <button @click="open = true" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
            <i class="fas fa-plus"></i> Ajukan
        </button>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([['', 'Total', $stats['total'], 'text-gray-800'], ['PENDING', 'Menunggu', $stats['pending'], 'text-amber-600'], ['APPROVED', 'Disetujui', $stats['approved'], 'text-green-600'], ['REJECTED', 'Ditolak', $stats['rejected'], 'text-red-600']] as [$st, $label, $val, $color])
        <a href="{{ route('absen.leaves', $st ? ['status' => $st] : []) }}"
           class="bg-white rounded-xl border shadow-sm p-4 hover:border-blue-300 {{ request('status', '') === $st ? 'border-blue-400 ring-1 ring-blue-200' : 'border-gray-100' }}">
            <p class="text-xs font-semibold text-gray-500 uppercase">{{ $label }}</p>
            <p class="text-2xl font-bold mt-1 {{ $color }}">{{ $val }}</p>
        </a>
        @endforeach
    </div>

    @if(request()->filled('from'))
    <div class="flex flex-wrap items-center gap-2 text-sm">
        <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-blue-50 text-blue-700 border border-blue-100"><i class="fas fa-calendar-day"></i> Berakhir sejak {{ \Illuminate\Support\Carbon::parse(request('from'))->translatedFormat('d F Y') }}</span>
        <a href="{{ route('absen.leaves', request()->except(['from', 'page'])) }}" class="text-xs text-blue-600 hover:underline">Hapus filter</a>
    </div>
    @endif

    @if(!empty($leaveBalance))
    <div class="bg-white rounded-xl border border-blue-100 shadow-sm p-4 flex flex-wrap items-center gap-4">
        <span class="w-10 h-10 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center"><i class="fas fa-umbrella-beach"></i></span>
        <div class="flex-1 min-w-[180px]">
            <p class="text-xs font-semibold text-gray-500 uppercase">Saldo Cuti Tahunan {{ $leaveBalance['year'] }}</p>
            <p class="text-xl font-bold {{ $leaveBalance['remaining'] > 0 ? 'text-blue-700' : 'text-red-600' }}">{{ $leaveBalance['remaining'] }} <span class="text-sm font-normal text-gray-400">hari tersisa</span></p>
        </div>
        <div class="text-xs text-gray-500">
            Hak {{ $leaveBalance['entitlement'] }} hari · terpakai {{ $leaveBalance['used'] }} · menunggu {{ $leaveBalance['pending'] }}
        </div>
    </div>
    @endif

    <div class="space-y-3">
        @forelse($leaves as $leave)
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <p class="font-semibold text-gray-800">{{ $leave->type_label }}</p>
                    <p class="text-xs text-gray-500 mt-0.5">
                        {{ $leave->date_start->translatedFormat('d M Y') }}@if(!$leave->date_start->equalTo($leave->date_end)) – {{ $leave->date_end->translatedFormat('d M Y') }}@endif
                        · {{ $leave->total_days }} hari
                        @if($leave->request_hours) · {{ rtrim(rtrim(number_format($leave->request_hours, 2, ',', '.'), '0'), ',') }} jam @endif
                        @if($leave->request_amount) · {{ format_currency($leave->request_amount) }} @endif
                    </p>
                </div>
                <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $leave->status_badge }}">{{ $leave->status_label }}</span>
            </div>
            <p class="text-sm text-gray-600 mt-2">{{ $leave->reason }}</p>
            @if($leave->status === 'REJECTED' && $leave->rejection_reason)
                <p class="text-xs text-red-600 mt-2"><i class="fas fa-circle-xmark mr-1"></i> Alasan ditolak: {{ $leave->rejection_reason }}</p>
            @elseif($leave->status === 'APPROVED' && $leave->notes)
                <p class="text-xs text-green-700 mt-2"><i class="fas fa-comment mr-1"></i> Catatan: {{ $leave->notes }}</p>
            @endif
            <div class="flex flex-wrap items-center gap-3 mt-3 pt-3 border-t border-gray-100 text-xs">
                <span class="text-gray-400">Diajukan {{ $leave->requested_at->translatedFormat('d M Y H:i') }}</span>
                @if($leave->attachment_path)
                    <a href="{{ route('absen.leaves.file', $leave) }}" target="_blank" class="text-blue-600 hover:underline"><i class="fas fa-paperclip"></i> Lampiran</a>
                @endif
                @if($leave->status === 'PENDING')
                    <form method="POST" action="{{ route('absen.leaves.attachment', $leave) }}" enctype="multipart/form-data" class="inline-flex items-center">
                        @csrf
                        <label class="text-blue-600 hover:underline cursor-pointer"><i class="fas fa-upload"></i> {{ $leave->attachment_path ? 'Ganti lampiran' : 'Unggah lampiran' }}
                            <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf" class="hidden" onchange="this.form.submit()">
                        </label>
                    </form>
                    <form method="POST" action="{{ route('absen.leaves.cancel', $leave) }}" onsubmit="return confirm('Batalkan pengajuan ini?')" class="ml-auto">
                        @csrf @method('DELETE')
                        <button class="text-red-600 hover:underline"><i class="fas fa-xmark"></i> Batalkan</button>
                    </form>
                @endif
            </div>
        </div>
        @empty
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-10 text-center text-sm text-gray-400">Belum ada pengajuan.</div>
        @endforelse
        {{ $leaves->links() }}
    </div>

    {{-- Modal pengajuan --}}
    <div x-show="open" x-cloak class="fixed inset-0 z-[9999] flex items-end sm:items-center justify-center p-0 sm:p-4" style="background:rgba(0,0,0,.4)" @click.self="open=false">
        <div class="bg-white rounded-t-2xl sm:rounded-2xl shadow-xl w-full max-w-lg max-h-[92vh] overflow-y-auto">
            <form method="POST" action="{{ route('absen.leaves.store') }}" enctype="multipart/form-data" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">Ajukan Izin / Cuti</h3>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Jenis pengajuan *</label>
                    <select name="leave_type" x-model="type" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        @foreach(\App\Models\HrLeaveRequest::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal mulai *</label>
                        <input type="date" name="date_start" value="{{ old('date_start', today()->toDateString()) }}" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal selesai *</label>
                        <input type="date" name="date_end" value="{{ old('date_end', today()->toDateString()) }}" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                </div>
                @if(!empty($leaveBalance))
                <div x-show="type === 'TAHUNAN'" class="px-3 py-2 rounded-lg bg-blue-50 text-blue-800 text-xs">
                    <i class="fas fa-circle-info mr-1"></i> Sisa cuti tahunan Anda <strong>{{ $leaveBalance['remaining'] }} hari</strong>. Yang dihitung hanya hari kerja terjadwal (hari libur tidak memotong saldo).
                </div>
                @endif
                <div x-show="type === 'LEMBURAN_JAM'">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Jumlah jam lembur</label>
                    <input type="number" step="0.5" min="0" name="request_hours" value="{{ old('request_hours') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div x-show="type === 'REIMBURSE' || type === 'REQUEST_OPS'">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nominal (Rp)</label>
                    <input type="number" min="0" name="request_amount" value="{{ old('request_amount') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div x-show="type === 'TUKAR_LIBUR'">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal pengganti</label>
                    <input type="date" name="target_date" value="{{ old('target_date') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Alasan *</label>
                    <textarea name="reason" rows="3" required maxlength="2000" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">{{ old('reason') }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Lampiran (surat dokter, nota, dll · maks 5 MB)</label>
                    <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf" class="w-full text-sm text-gray-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-blue-50 file:text-blue-700">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="open=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Kirim Pengajuan</button>
                </div>
            </form>
        </div>
    </div>
</div>
</div>
@endsection

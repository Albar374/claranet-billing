@extends('layouts.app')
@section('title', 'Detail Request Import')

@section('content')
@php
    $isPending = $importRequest->isPending();
    $statusCfg = match($importRequest->status) {
        'pending'  => ['bg'=>'bg-amber-50',   'border'=>'border-amber-200',  'text'=>'text-amber-700',  'dot'=>'bg-amber-400',  'label'=>'Menunggu Persetujuan'],
        'approved' => ['bg'=>'bg-emerald-50', 'border'=>'border-emerald-200','text'=>'text-emerald-700','dot'=>'bg-emerald-400','label'=>'Disetujui'],
        'rejected' => ['bg'=>'bg-red-50',     'border'=>'border-red-200',    'text'=>'text-red-700',    'dot'=>'bg-red-400',    'label'=>'Ditolak'],
        default    => ['bg'=>'bg-gray-50',    'border'=>'border-gray-200',   'text'=>'text-gray-700',   'dot'=>'bg-gray-400',   'label'=>$importRequest->status],
    };
    $columns = $importRequest->columns();
    $rows    = $importRequest->rows ?? [];
@endphp

<div class="space-y-5">

    {{-- Back + Header --}}
    <div class="flex items-center gap-3">
        <a href="{{ route('kemitraan.import-requests') }}"
           class="w-8 h-8 flex items-center justify-center rounded-lg border border-gray-200 hover:bg-gray-100 text-gray-500 transition-colors">
            <i class="fas fa-arrow-left text-xs"></i>
        </a>
        <div>
            <h1 class="text-xl font-bold text-gray-800">Detail Request Import</h1>
            <p class="text-sm text-gray-500">{{ $importRequest->reseller?->name }} &bull; {{ $importRequest->typeLabel() }}</p>
        </div>
    </div>

    @if(session('success'))
    <div class="p-4 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-sm flex items-start gap-2">
        <i class="fas fa-check-circle text-emerald-500 mt-0.5"></i>
        <div>
            <p class="font-semibold">{{ session('success') }}</p>
            @if(session('import_errors') && count(session('import_errors')) > 0)
            <ul class="mt-2 space-y-0.5 text-xs text-emerald-700 list-disc list-inside max-h-40 overflow-y-auto">
                @foreach(session('import_errors') as $err)<li>{{ $err }}</li>@endforeach
            </ul>
            @endif
        </div>
    </div>
    @endif

    @if(session('error'))
    <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-800 text-sm flex items-center gap-2">
        <i class="fas fa-circle-exclamation text-red-500"></i> {{ session('error') }}
    </div>
    @endif

    {{-- Info card --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
        <div>
            <p class="text-xs text-gray-400 mb-0.5">Reseller</p>
            <p class="font-semibold text-gray-800">{{ $importRequest->reseller?->name ?? '—' }}</p>
        </div>
        <div>
            <p class="text-xs text-gray-400 mb-0.5">Tipe Import</p>
            <p class="font-semibold text-gray-800">{{ $importRequest->typeLabel() }}</p>
        </div>
        <div>
            <p class="text-xs text-gray-400 mb-0.5">File</p>
            <p class="font-medium text-gray-700 truncate">{{ $importRequest->filename ?? '—' }}</p>
        </div>
        <div>
            <p class="text-xs text-gray-400 mb-0.5">Diajukan</p>
            <p class="font-medium text-gray-700">{{ $importRequest->created_at->locale('id')->isoFormat('D MMM YYYY, HH:mm') }}</p>
        </div>
        <div>
            <p class="text-xs text-gray-400 mb-0.5">Status</p>
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold {{ $statusCfg['bg'] }} {{ $statusCfg['border'] }} border {{ $statusCfg['text'] }}">
                <span class="w-1.5 h-1.5 rounded-full {{ $statusCfg['dot'] }}"></span>
                {{ $statusCfg['label'] }}
            </span>
        </div>
        <div>
            <p class="text-xs text-gray-400 mb-0.5">Total Baris Asli</p>
            <p class="font-semibold text-gray-800">{{ $importRequest->total_rows }}</p>
        </div>
        <div>
            <p class="text-xs text-gray-400 mb-0.5">Baris Tersisa</p>
            <p class="font-semibold text-gray-800">{{ $importRequest->rowCount() }}</p>
        </div>
        @if($importRequest->reviewed_at)
        <div>
            <p class="text-xs text-gray-400 mb-0.5">Direview oleh</p>
            <p class="font-medium text-gray-700">{{ $importRequest->reviewer?->name ?? '—' }} &bull; {{ $importRequest->reviewed_at->locale('id')->isoFormat('D MMM YY') }}</p>
        </div>
        @endif
        @if($importRequest->admin_notes)
        <div class="col-span-2 md:col-span-4">
            <p class="text-xs text-gray-400 mb-0.5">Catatan Admin</p>
            <p class="text-gray-700 italic">{{ $importRequest->admin_notes }}</p>
        </div>
        @endif
    </div>

    {{-- Action buttons (only for pending) --}}
    @if($isPending)
    <div class="flex items-center gap-3">
        <button onclick="document.getElementById('modal-approve').classList.remove('hidden')"
                class="inline-flex items-center gap-2 px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-xl transition-colors shadow-sm">
            <i class="fas fa-check"></i> Setujui &amp; Import Semua
        </button>
        <button onclick="document.getElementById('modal-reject').classList.remove('hidden')"
                class="inline-flex items-center gap-2 px-5 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-xl transition-colors shadow-sm">
            <i class="fas fa-times"></i> Tolak
        </button>
        <span class="text-sm text-gray-400">{{ $importRequest->rowCount() }} baris akan diimport</span>
    </div>
    @endif

    {{-- Data table --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <i class="fas fa-table text-gray-400 text-sm"></i>
                <h3 class="font-semibold text-gray-700 text-sm">Data Import</h3>
                <span class="text-xs text-gray-400">({{ $importRequest->rowCount() }} baris)</span>
            </div>
            @if($isPending && $importRequest->rowCount() > 0)
            <p class="text-xs text-gray-400"><i class="fas fa-info-circle"></i> Klik tombol hapus pada baris untuk menghapus sebelum disetujui</p>
            @endif
        </div>

        @if(empty($rows))
        <div class="py-12 text-center text-gray-400 text-sm">
            <i class="fas fa-inbox text-3xl block mb-2 opacity-30"></i>
            Tidak ada data tersisa.
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-xs min-w-max">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-100">
                        <th class="px-3 py-2.5 text-left text-gray-500 font-semibold uppercase tracking-wide w-10">#</th>
                        @foreach($columns as $col)
                        <th class="px-3 py-2.5 text-left text-gray-500 font-semibold uppercase tracking-wide whitespace-nowrap">{{ str_replace('_', ' ', $col) }}</th>
                        @endforeach
                        @if($isPending)
                        <th class="px-3 py-2.5 w-12"></th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50" id="rows-tbody">
                    @foreach($rows as $idx => $row)
                    <tr class="hover:bg-gray-50 transition-colors" id="row-{{ $idx }}">
                        <td class="px-3 py-2 text-gray-400 font-mono">{{ $idx + 1 }}</td>
                        @foreach($columns as $col)
                        <td class="px-3 py-2 text-gray-700 max-w-[200px]">
                            @php $val = $row[$col] ?? ''; @endphp
                            @if(strlen((string)$val) > 40)
                            <span title="{{ $val }}" class="truncate block max-w-[200px]">{{ Str::limit($val, 40) }}</span>
                            @else
                            {{ $val !== '' && $val !== null ? $val : '—' }}
                            @endif
                        </td>
                        @endforeach
                        @if($isPending)
                        <td class="px-3 py-2">
                            <button type="button"
                                    onclick="confirmDeleteRow({{ $idx }}, this)"
                                    class="w-7 h-7 flex items-center justify-center rounded-lg text-red-400 hover:bg-red-50 hover:text-red-600 transition-colors"
                                    title="Hapus baris ini">
                                <i class="fas fa-trash-alt text-[11px]"></i>
                            </button>
                        </td>
                        @endif
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

</div>

{{-- Hidden row-delete forms --}}
@if($isPending)
<form id="form-row-delete" method="POST" action="{{ route('kemitraan.import-requests.row-remove', $importRequest) }}" class="hidden">
    @csrf
    @method('DELETE')
    <input type="hidden" name="row_index" id="del-row-index">
</form>

{{-- Modal Approve --}}
<div id="modal-approve" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
        <div class="px-6 py-5 border-b border-gray-100">
            <h3 class="font-bold text-gray-800">Setujui & Import Data</h3>
            <p class="text-sm text-gray-500 mt-0.5">Semua <span id="approve-count" class="font-semibold text-emerald-600">{{ $importRequest->rowCount() }}</span> baris akan diimport ke sistem.</p>
        </div>
        <form method="POST" action="{{ route('kemitraan.import-requests.approve', $importRequest) }}">
            @csrf
            <div class="px-6 py-4 space-y-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Catatan (opsional)</label>
                    <textarea name="admin_notes" rows="2" placeholder="Catatan untuk reseller..."
                              class="w-full text-sm border border-gray-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-emerald-300 resize-none"></textarea>
                </div>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 flex gap-3 justify-end">
                <button type="button" onclick="document.getElementById('modal-approve').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-200 text-gray-600 text-sm rounded-xl hover:bg-gray-50 transition-colors">Batal</button>
                <button type="submit"
                        class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-xl transition-colors">
                    <i class="fas fa-check mr-1"></i> Setujui & Import
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Reject --}}
<div id="modal-reject" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
        <div class="px-6 py-5 border-b border-gray-100">
            <h3 class="font-bold text-gray-800">Tolak Permintaan Import</h3>
            <p class="text-sm text-gray-500 mt-0.5">Reseller akan mendapat notifikasi penolakan.</p>
        </div>
        <form method="POST" action="{{ route('kemitraan.import-requests.reject', $importRequest) }}">
            @csrf
            <div class="px-6 py-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Alasan Penolakan <span class="text-gray-400">(opsional)</span></label>
                <textarea name="admin_notes" rows="3" placeholder="Tuliskan alasan penolakan..."
                          class="w-full text-sm border border-gray-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-red-300 resize-none"></textarea>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 flex gap-3 justify-end">
                <button type="button" onclick="document.getElementById('modal-reject').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-200 text-gray-600 text-sm rounded-xl hover:bg-gray-50 transition-colors">Batal</button>
                <button type="submit"
                        class="px-5 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-xl transition-colors">
                    <i class="fas fa-times mr-1"></i> Tolak
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function confirmDeleteRow(idx, btn) {
    if (!confirm('Hapus baris #' + (idx + 1) + ' dari daftar import?')) return;
    document.getElementById('del-row-index').value = idx;
    document.getElementById('form-row-delete').submit();
}

// Close modals on backdrop click
['modal-approve','modal-reject'].forEach(id => {
    document.getElementById(id).addEventListener('click', function(e) {
        if (e.target === this) this.classList.add('hidden');
    });
});
</script>
@endif

@endsection

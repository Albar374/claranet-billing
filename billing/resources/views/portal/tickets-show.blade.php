@extends('portal.layout')
@section('title', 'Detail Tiket')

@section('content')
@php
    $isOpen = is_null($ticket->closed_at);
    $statusMap = [
        'open'        => ['bg'=>'bg-yellow-100','text'=>'text-yellow-700','label'=>'Terbuka'],
        'on_progress' => ['bg'=>'bg-blue-100',  'text'=>'text-blue-700',  'label'=>'Dalam Proses'],
        'in_progress' => ['bg'=>'bg-blue-100',  'text'=>'text-blue-700',  'label'=>'Dalam Proses'],
        'resolved'    => ['bg'=>'bg-purple-100',  'text'=>'text-purple-700',  'label'=>'Diselesaikan'],
        'closed'      => ['bg'=>'bg-purple-100', 'text'=>'text-purple-700', 'label'=>'Selesai'],
    ];
    $s = $statusMap[$ticket->status] ?? ['bg'=>'bg-gray-100','text'=>'text-gray-600','label'=>ucfirst($ticket->status)];
    if (!$isOpen) $s = ['bg'=>'bg-purple-100','text'=>'text-purple-700','label'=>'Selesai'];

    $priorityMap = [
        'low'      => ['label'=>'Rendah', 'bg'=>'bg-gray-100',   'text'=>'text-gray-600'],
        'medium'   => ['label'=>'Sedang', 'bg'=>'bg-blue-100',   'text'=>'text-blue-700'],
        'high'     => ['label'=>'Tinggi', 'bg'=>'bg-orange-100', 'text'=>'text-orange-700'],
        'critical' => ['label'=>'Kritis', 'bg'=>'bg-red-100',    'text'=>'text-red-700'],
    ];
    $p = $priorityMap[$ticket->priority] ?? ['label'=>ucfirst($ticket->priority),'bg'=>'bg-gray-100','text'=>'text-gray-600'];
@endphp

<div class="space-y-4">

    {{-- Header --}}
    <div class="flex items-center gap-3">
        <a href="{{ route('pelanggan.tickets') }}"
           class="w-9 h-9 bg-white rounded-xl border border-gray-200 flex items-center justify-center text-gray-500 hover:bg-gray-50 transition-colors shrink-0">
            <i class="fas fa-arrow-left text-sm"></i>
        </a>
        <div>
            <h2 class="text-base font-bold text-gray-800">Detail Tiket</h2>
            <p class="text-xs text-gray-400 font-mono">{{ $ticket->ticket_number }}</p>
        </div>
        @if($isOpen)
        <button onclick="openProgressModal()"
                class="ml-auto inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-500 text-white text-xs font-semibold rounded-xl hover:bg-blue-600 transition-colors">
            <i class="fas fa-plus text-xs"></i> Update Progress
        </button>
        @endif
    </div>

    {{-- Info Tiket --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <div class="flex items-start justify-between gap-3 mb-4">
            <div class="flex-1 min-w-0">
                <h3 class="font-bold text-gray-800 text-base leading-snug">{{ $ticket->title }}</h3>
                @if($ticket->complaintType)
                <p class="text-xs text-gray-400 mt-1">{{ $ticket->complaintType->name }}</p>
                @endif
            </div>
            <span class="text-xs px-2.5 py-1 rounded-full font-semibold shrink-0 {{ $s['bg'] }} {{ $s['text'] }}">
                {{ $s['label'] }}
            </span>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div class="bg-gray-50 rounded-xl p-3">
                <p class="text-xs text-gray-400 mb-1">Prioritas</p>
                <span class="text-xs font-semibold px-2 py-0.5 rounded-full {{ $p['bg'] }} {{ $p['text'] }}">
                    {{ $p['label'] }}
                </span>
            </div>
            <div class="bg-gray-50 rounded-xl p-3">
                <p class="text-xs text-gray-400 mb-1">Tanggal Dibuat</p>
                <p class="text-sm font-semibold text-gray-800">{{ $ticket->created_at->isoFormat('D MMM YYYY') }}</p>
                <p class="text-xs text-gray-400">{{ $ticket->created_at->isoFormat('HH:mm') }}</p>
            </div>
            @if($ticket->resolved_at)
            <div class="bg-purple-50 rounded-xl p-3">
                <p class="text-xs text-gray-400 mb-1">Diselesaikan</p>
                <p class="text-sm font-semibold text-purple-700">{{ $ticket->resolved_at->isoFormat('D MMM YYYY, HH:mm') }}</p>
            </div>
            @endif
            @if($ticket->closed_at)
            <div class="bg-purple-50 rounded-xl p-3">
                <p class="text-xs text-gray-400 mb-1">Ditutup</p>
                <p class="text-sm font-semibold text-purple-700">{{ $ticket->closed_at->isoFormat('D MMM YYYY, HH:mm') }}</p>
            </div>
            @endif
        </div>
    </div>

    {{-- Deskripsi --}}
    @if($ticket->description)
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <h3 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-2">
            <i class="fas fa-align-left text-blue-500"></i> Deskripsi Masalah
        </h3>
        <p class="text-sm text-gray-700 leading-relaxed whitespace-pre-line">{{ $ticket->description }}</p>
    </div>
    @endif

    @includeIf('features.dispatch.portal-card', ['ticket' => $ticket]) {{-- SMART DISPATCH: teknisi menuju lokasi --}}

    {{-- Teknisi --}}
    @if($ticket->technicians->isNotEmpty())
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <h3 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-2">
            <i class="fas fa-tools text-purple-500"></i> Teknisi Ditugaskan
        </h3>
        <div class="flex flex-wrap gap-2">
            @foreach($ticket->technicians as $tech)
            <div class="flex items-center gap-2 px-3 py-1.5 bg-purple-50 rounded-xl">
                <div class="w-5 h-5 bg-purple-200 rounded-full flex items-center justify-center">
                    <i class="fas fa-user text-purple-600 text-xs" style="font-size:9px"></i>
                </div>
                <p class="text-xs font-medium text-purple-700">{{ $tech->name }}</p>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Riwayat Progress --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-sm font-bold text-gray-700 flex items-center gap-2">
                <i class="fas fa-stream text-purple-500"></i> Riwayat Progress
            </h3>
            @if($isOpen)
            <button onclick="openProgressModal()"
                    class="inline-flex items-center gap-1 px-2.5 py-1 bg-blue-50 text-blue-600 text-xs font-semibold rounded-lg hover:bg-blue-100 transition-colors">
                <i class="fas fa-plus text-xs"></i> Tambah
            </button>
            @endif
        </div>

        <div class="relative space-y-0">
            {{-- Tiket dibuat (selalu pertama) --}}
            <div class="flex gap-2.5 pb-3 relative">
                <div class="flex flex-col items-center shrink-0">
                    <div class="w-6 h-6 bg-red-500 rounded-full flex items-center justify-center z-10">
                        <i class="fas fa-ticket-alt text-white" style="font-size:9px"></i>
                    </div>
                    @if($ticket->progresses->isNotEmpty() || $ticket->resolved_at || $ticket->closed_at)
                    <div class="w-0.5 bg-gray-100 flex-1 mt-1"></div>
                    @endif
                </div>
                <div class="flex-1 min-w-0 pt-0.5">
                    <div class="flex items-center gap-2 mb-0.5">
                        <span class="text-xs font-semibold text-red-600">Tiket Dibuat</span>
                        <span class="text-[10px] text-gray-400 ml-auto">{{ $ticket->created_at->isoFormat('D MMM YYYY, HH:mm') }}</span>
                    </div>
                    <p class="text-[11px] text-gray-500 leading-relaxed">{{ $ticket->description ?? 'Tidak ada deskripsi.' }}</p>
                </div>
            </div>

            {{-- Progress entries --}}
            @foreach($ticket->progresses as $idx => $prog)
            @php
                $isLast = $idx === $ticket->progresses->count() - 1
                    && !$ticket->resolved_at && !$ticket->closed_at;
                $iconBg = match($prog->actor_type) {
                    'admin'      => 'bg-blue-500',
                    'technician' => 'bg-orange-500',
                    'customer'   => 'bg-purple-600',
                    default      => 'bg-gray-400',
                };
                $icon = match($prog->actor_type) {
                    'admin'      => 'fas fa-user-shield',
                    'technician' => 'fas fa-tools',
                    'customer'   => 'fas fa-user',
                    default      => 'fas fa-comment',
                };
                $labelBg = match($prog->actor_type) {
                    'admin'      => 'bg-blue-100 text-blue-700',
                    'technician' => 'bg-orange-100 text-orange-700',
                    'customer'   => 'bg-purple-100 text-purple-700',
                    default      => 'bg-gray-100 text-gray-600',
                };
            @endphp
            <div class="flex gap-2.5 pb-3 relative">
                <div class="flex flex-col items-center shrink-0">
                    <div class="w-6 h-6 {{ $iconBg }} rounded-full flex items-center justify-center z-10">
                        <i class="{{ $icon }} text-white" style="font-size:9px"></i>
                    </div>
                    @if(!$isLast)
                    <div class="w-0.5 bg-gray-100 flex-1 mt-1"></div>
                    @endif
                </div>
                <div class="flex-1 min-w-0 pt-0.5">
                    <div class="flex items-center flex-wrap gap-1 mb-1">
                        <span class="text-[11px] font-semibold text-gray-700">{{ $prog->actor_name }}</span>
                        <span class="text-[10px] px-1.5 py-0.5 rounded-full font-medium {{ $labelBg }}">{{ $prog->actorLabel() }}</span>
                        <span class="text-[10px] text-gray-400 ml-auto">{{ $prog->created_at->isoFormat('D MMM, HH:mm') }}</span>
                    </div>
                    <div class="bg-gray-50 rounded-lg px-2.5 py-1.5 border border-gray-100">
                        <p class="text-[11px] text-gray-600 leading-relaxed whitespace-pre-line">{{ $prog->message }}</p>
                    </div>
                </div>
            </div>
            @endforeach

            {{-- Resolved --}}
            @if($ticket->resolved_at)
            <div class="flex gap-2.5 pb-3 relative">
                <div class="flex flex-col items-center shrink-0">
                    <div class="w-6 h-6 bg-purple-600 rounded-full flex items-center justify-center z-10">
                        <i class="fas fa-check text-white" style="font-size:9px"></i>
                    </div>
                    @if($ticket->closed_at)
                    <div class="w-0.5 bg-gray-100 flex-1 mt-1"></div>
                    @endif
                </div>
                <div class="flex-1 min-w-0 pt-0.5">
                    <div class="flex items-center gap-2 mb-0.5">
                        <span class="text-[11px] font-semibold text-purple-700">Diselesaikan</span>
                        <span class="text-[10px] text-gray-400 ml-auto">{{ $ticket->resolved_at->isoFormat('D MMM YYYY, HH:mm') }}</span>
                    </div>
                    @if($ticket->technician_notes)
                    <div class="bg-purple-50 rounded-lg px-2.5 py-1.5 border border-purple-100">
                        <p class="text-[11px] text-gray-600 whitespace-pre-line">{{ $ticket->technician_notes }}</p>
                    </div>
                    @endif
                </div>
            </div>
            @endif

            {{-- Closed --}}
            @if($ticket->closed_at)
            <div class="flex gap-2.5 relative">
                <div class="flex flex-col items-center shrink-0">
                    <div class="w-6 h-6 bg-purple-600 rounded-full flex items-center justify-center z-10">
                        <i class="fas fa-flag-checkered text-white" style="font-size:9px"></i>
                    </div>
                </div>
                <div class="flex-1 min-w-0 pt-0.5">
                    <div class="flex items-center gap-2">
                        <span class="text-[11px] font-semibold text-purple-700">Tiket Ditutup</span>
                        <span class="text-[10px] text-gray-400 ml-auto">{{ $ticket->closed_at->isoFormat('D MMM YYYY, HH:mm') }}</span>
                    </div>
                </div>
            </div>
            @endif

            {{-- Still open indicator --}}
            @if($isOpen && $ticket->progresses->isEmpty() && !$ticket->resolved_at)
            <div class="flex gap-2.5">
                <div class="flex flex-col items-center shrink-0">
                    <div class="w-6 h-6 bg-gray-200 rounded-full flex items-center justify-center animate-pulse">
                        <i class="fas fa-clock text-gray-400" style="font-size:9px"></i>
                    </div>
                </div>
                <div class="flex-1 pt-1">
                    <p class="text-[11px] text-gray-400">Menunggu tindak lanjut dari tim kami...</p>
                </div>
            </div>
            @endif
        </div>
    </div>

</div>

{{-- Modal: Tambah Progress --}}
<div id="progress-modal"
     class="fixed inset-0 z-50 flex items-end sm:items-center justify-center hidden"
     onclick="if(event.target===this) closeProgressModal()">
    <div class="absolute inset-0 bg-black/40"></div>
    <div class="relative bg-white rounded-t-2xl sm:rounded-2xl w-full max-w-lg mx-0 sm:mx-4 shadow-xl">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800 text-sm flex items-center gap-2">
                <i class="fas fa-plus-circle text-blue-500"></i> Tambah Update Progress
            </h3>
            <button onclick="closeProgressModal()" class="w-8 h-8 flex items-center justify-center rounded-xl text-gray-400 hover:bg-gray-100 transition-colors">
                <i class="fas fa-times text-sm"></i>
            </button>
        </div>
        <form method="POST" action="{{ route('pelanggan.tickets.progress', $ticket->id) }}">
            @csrf
            <div class="px-5 py-4 space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Keterangan Progress <span class="text-red-500">*</span></label>
                    <textarea name="message" rows="4" maxlength="1000" required
                              placeholder="Contoh: Internet sudah kembali normal sejak tadi siang..."
                              class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-400 resize-none"
                              id="progress-textarea">{{ old('message') }}</textarea>
                    <p class="text-xs text-gray-400 mt-1">Maks. 1000 karakter</p>
                </div>
                <div class="bg-blue-50 rounded-xl px-3 py-2.5 flex items-start gap-2">
                    <i class="fas fa-info-circle text-blue-400 mt-0.5 shrink-0 text-xs"></i>
                    <p class="text-xs text-blue-600">Update progress akan terlihat oleh admin dan teknisi yang menangani tiket ini.</p>
                </div>
            </div>
            <div class="px-5 pb-5 flex gap-3">
                <button type="button" onclick="closeProgressModal()"
                        class="flex-1 py-2.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                    Batal
                </button>
                <button type="submit"
                        class="flex-1 py-2.5 bg-blue-500 text-white text-sm font-semibold rounded-xl hover:bg-blue-600 transition-colors flex items-center justify-center gap-2">
                    <i class="fas fa-paper-plane text-xs"></i> Kirim Update
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function openProgressModal() {
    document.getElementById('progress-modal').classList.remove('hidden');
    setTimeout(() => document.getElementById('progress-textarea').focus(), 100);
}
function closeProgressModal() {
    document.getElementById('progress-modal').classList.add('hidden');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeProgressModal(); });

@if($errors->any())
openProgressModal();
@endif
</script>
@endpush
@endsection

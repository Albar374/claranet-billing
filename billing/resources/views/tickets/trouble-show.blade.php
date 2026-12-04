@extends('layouts.app')
@section('title', 'Detail Tiket Gangguan')
@section('breadcrumb')
<a href="{{ route('tickets.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-ticket mr-1"></i> Tiket Gangguan</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-500">{{ $ticket->ticket_number }}</span>
@endsection

@section('content')
@php
    $c = $ticket->customer;
    $statusMap = ['open'=>['Open','bg-yellow-100 text-yellow-700'],'in_progress'=>['In Progress','bg-blue-100 text-blue-700'],'resolved'=>['Resolved','bg-green-100 text-green-700'],'closed'=>['Closed','bg-gray-100 text-gray-500']];
    [$stLbl,$stCls] = $statusMap[$ticket->status] ?? [$ticket->status,'bg-gray-100 text-gray-500'];
    $prioMap = ['low'=>['Rendah','bg-gray-100 text-gray-600'],'medium'=>['Normal','bg-blue-100 text-blue-700'],'high'=>['Tinggi','bg-orange-100 text-orange-700'],'critical'=>['Kritis','bg-red-100 text-red-700']];
    [$prLbl,$prCls] = $prioMap[$ticket->priority] ?? [$ticket->priority,'bg-gray-100 text-gray-600'];

    // Foto data lapangan (dari pelanggan, diperbarui teknisi saat tiket).
    $fieldPhotos = collect([
        ['label'=>'Foto Rumah','path'=>$c?->photo_house],
        ['label'=>'Foto Modem','path'=>$c?->photo_modem],
        ['label'=>'Foto ODP','path'=>$c?->photo_odp],
        ['label'=>'Foto Power FO','path'=>$c?->photo_fo_power],
        ['label'=>'Foto Speedtest','path'=>$c?->photo_speedtest],
    ])->filter(fn($p)=>!empty($p['path']))->values();

    // Foto progress yang dikirim teknisi (pada tiket).
    $progressPhotos = collect([
        ['label'=>'Foto Progress 1','path'=>$ticket->photo_progress_1],
        ['label'=>'Foto Progress 2','path'=>$ticket->photo_progress_2],
    ])->filter(fn($p)=>!empty($p['path']))->values();
@endphp

<div class="space-y-4 max-w-5xl">
    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2"><i class="fas fa-circle-check"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif

    {{-- Header --}}
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <span class="font-mono text-sm font-bold text-gray-700 bg-gray-100 px-2.5 py-1 rounded-lg">{{ $ticket->ticket_number }}</span>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $stCls }}">{{ $stLbl }}</span>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $prCls }}">{{ $prLbl }}</span>
            </div>
            <h1 class="text-xl font-bold text-gray-800 mt-1.5">{{ $ticket->title }}</h1>
            <p class="text-xs text-gray-400 mt-1">
                Dibuat {{ $ticket->created_at->format('d M Y, H:i') }}@if($ticket->createdBy) oleh {{ $ticket->createdBy->name }}@endif
                @if($ticket->resolved_at)
                · <span class="text-green-600"><i class="fas fa-circle-check"></i> Diselesaikan {{ $ticket->resolved_at->format('d M Y, H:i') }}@if($ticket->resolvedBy) oleh {{ $ticket->resolvedBy->name }}@endif</span>
                @endif
            </p>
        </div>
        <a href="{{ route('tickets.index') }}" class="inline-flex items-center gap-1.5 px-3 py-2 border border-gray-200 text-gray-600 text-sm rounded-xl hover:bg-gray-50">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        {{-- Detail Gangguan --}}
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
            <h3 class="font-semibold text-gray-800 text-sm border-b border-gray-100 pb-2"><i class="fas fa-triangle-exclamation text-red-500 mr-1.5"></i>Detail Gangguan</h3>
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                <div><dt class="text-gray-400 text-xs">Jenis Gangguan</dt><dd class="text-gray-800">{{ $ticket->complaintType?->name ?? '—' }}</dd></div>
                <div><dt class="text-gray-400 text-xs">Jenis Perbaikan</dt><dd class="text-gray-800">{{ $ticket->repairTypes->pluck('name')->join(', ') ?: '—' }}</dd></div>
                <div><dt class="text-gray-400 text-xs">Teknisi</dt><dd class="text-gray-800">{{ $ticket->technicians->pluck('name')->join(', ') ?: '—' }}</dd></div>
                <div><dt class="text-gray-400 text-xs">Dilaporkan</dt><dd class="text-gray-800">{{ $ticket->created_at->format('d M Y, H:i') }}</dd></div>
            </dl>
            <div><dt class="text-gray-400 text-xs mb-1">Deskripsi</dt><dd class="text-sm text-gray-700 whitespace-pre-line">{{ $ticket->description ?: 'Tidak ada deskripsi.' }}</dd></div>
            @if($ticket->technician_notes)
            <div class="bg-red-50 border border-red-100 rounded-lg p-3">
                <p class="text-xs font-semibold text-red-700 mb-1"><i class="fas fa-note-sticky mr-1"></i>Catatan Teknisi</p>
                <p class="text-sm text-gray-700 whitespace-pre-line">{{ $ticket->technician_notes }}</p>
            </div>
            @endif
        </div>

        {{-- Data Pelanggan --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <h3 class="font-semibold text-gray-800 text-sm border-b border-gray-100 pb-2 mb-3"><i class="fas fa-user text-gray-400 mr-1.5"></i>Data Pelanggan</h3>
            @if($c)
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between gap-2"><dt class="text-gray-400 text-xs">Nama</dt><dd class="text-gray-800 font-medium text-right">{{ $c->name }}</dd></div>
                <div class="flex justify-between gap-2"><dt class="text-gray-400 text-xs">ID</dt><dd class="font-mono text-gray-800 text-right">{{ $c->customer_id }}</dd></div>
                <div class="flex justify-between gap-2"><dt class="text-gray-400 text-xs">WhatsApp</dt>
                    <dd class="text-right">@if($c->whatsapp)<a href="https://wa.me/{{ preg_replace('/\D/','',$c->whatsapp) }}" target="_blank" class="text-green-600 hover:underline">{{ $c->whatsapp }}</a>@else — @endif</dd></div>
                <div class="flex justify-between gap-2"><dt class="text-gray-400 text-xs">Paket</dt><dd class="text-blue-700 font-medium text-right">{{ $c->package?->name ?? '—' }}</dd></div>
                <div class="flex justify-between gap-2"><dt class="text-gray-400 text-xs">Zona</dt><dd class="text-gray-700 text-right">{{ $c->zone?->name ?? '—' }}</dd></div>
                <div class="flex justify-between gap-2"><dt class="text-gray-400 text-xs">Status</dt><dd class="text-gray-700 text-right">{{ ucfirst($c->status) }}</dd></div>
                <div><dt class="text-gray-400 text-xs">Alamat</dt><dd class="text-gray-700 mt-0.5">{{ $c->address ?: '—' }}</dd></div>
                <div class="pt-2 border-t border-gray-100">
                    <a href="{{ route('customers.show', $c) }}" class="inline-flex items-center gap-1 text-xs text-blue-600 hover:underline"><i class="fas fa-up-right-from-square"></i> Buka detail pelanggan</a>
                </div>
            </dl>
            @else
            <p class="text-sm text-gray-400">Tiket tidak terhubung ke pelanggan.</p>
            @endif
        </div>
    </div>

    @includeIf('features.sla._ticket-badge', ['ticket' => $ticket]) {{-- SLA TIKET --}}

    @if($c) @includeIf('features.quality._panel', ['customer' => $c]) @endif {{-- KUALITAS KONEKSI --}}

    @includeIf('features.dispatch.suggest-box', ['ticket' => $ticket]) {{-- SMART DISPATCH --}}

    {{-- Foto Data Lapangan --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <h3 class="font-semibold text-gray-800 text-sm mb-3"><i class="fas fa-tower-broadcast text-green-500 mr-1.5"></i>Foto Data Lapangan</h3>
        @if($fieldPhotos->count())
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3">
            @foreach($fieldPhotos as $fp)
            <figure class="text-center">
                <img src="/storage/{{ $fp['path'] }}" alt="{{ $fp['label'] }}"
                     class="w-full aspect-square object-cover rounded-lg border border-gray-200 cursor-pointer hover:opacity-90"
                     onclick="openTktLightbox('/storage/{{ $fp['path'] }}', '{{ $fp['label'] }}')">
                <figcaption class="text-[11px] text-gray-500 mt-1">{{ $fp['label'] }}</figcaption>
            </figure>
            @endforeach
        </div>
        @else
        <p class="text-sm text-gray-400">Belum ada foto data lapangan.</p>
        @endif
    </div>

    {{-- Foto Progress dari teknisi --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <h3 class="font-semibold text-gray-800 text-sm mb-3"><i class="fas fa-images text-purple-500 mr-1.5"></i>Foto Progress (dari Teknisi)</h3>
        @if($progressPhotos->count())
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3">
            @foreach($progressPhotos as $pp)
            <figure class="text-center">
                <img src="/storage/{{ $pp['path'] }}" alt="{{ $pp['label'] }}"
                     class="w-full aspect-square object-cover rounded-lg border border-gray-200 cursor-pointer hover:opacity-90"
                     onclick="openTktLightbox('/storage/{{ $pp['path'] }}', '{{ $pp['label'] }}')">
                <figcaption class="text-[11px] text-gray-500 mt-1">{{ $pp['label'] }}</figcaption>
            </figure>
            @endforeach
        </div>
        @else
        <p class="text-sm text-gray-400">Belum ada foto progress dari teknisi.</p>
        @endif
    </div>

    {{-- Riwayat Progress --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <h3 class="font-semibold text-gray-800 text-sm mb-3"><i class="fas fa-stream text-blue-500 mr-1.5"></i>Riwayat Progress</h3>
        <div class="space-y-2.5 mb-4">
            @forelse($ticket->progresses as $pg)
            <div class="flex gap-2.5">
                <div class="w-7 h-7 rounded-full flex items-center justify-center shrink-0 {{ $pg->actorColor() }}"><i class="{{ $pg->actorIcon() }} text-xs"></i></div>
                <div class="flex-1 min-w-0 bg-gray-50 rounded-lg px-3 py-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-gray-700">{{ $pg->actor_name ?: ucfirst($pg->actor_type) }}</span>
                        <span class="text-[11px] text-gray-400">{{ $pg->created_at->format('d M Y H:i') }}</span>
                    </div>
                    <p class="text-sm text-gray-700 whitespace-pre-line mt-0.5">{{ $pg->message }}</p>
                </div>
            </div>
            @empty
            <p class="text-sm text-gray-400 text-center py-3">Belum ada progress.</p>
            @endforelse
        </div>
        <form method="POST" action="{{ route('tickets.progress', $ticket) }}" class="flex gap-2 items-end">
            @csrf
            <textarea name="message" rows="2" required placeholder="Tulis update progress..."
                      class="flex-1 px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"></textarea>
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700 self-end whitespace-nowrap">
                <i class="fas fa-paper-plane mr-1"></i>Kirim
            </button>
        </form>
    </div>

    {{-- Edit Tiket (admin) --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5" x-data="{ editOpen: {{ $errors->any() ? 'true' : 'false' }} }">
        <div class="flex items-center justify-between">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-pen text-blue-500 mr-1.5"></i>Edit Tiket</h3>
            <button type="button" @click="editOpen=!editOpen" class="text-xs text-blue-600 hover:underline"><span x-text="editOpen ? 'Tutup' : 'Edit'"></span></button>
        </div>
        <form method="POST" action="{{ route('tickets.update', $ticket) }}" x-show="editOpen" x-cloak class="mt-4 space-y-4">
            @csrf @method('PUT')
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Judul</label>
                    <input type="text" name="title" value="{{ old('title', $ticket->title) }}" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Jenis Gangguan</label>
                    <select name="complaint_type_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        <option value="">— Pilih —</option>
                        @foreach($complaintTypes as $ct)
                        <option value="{{ $ct->id }}" {{ (int)old('complaint_type_id', $ticket->complaint_type_id)===$ct->id?'selected':'' }}>{{ $ct->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Prioritas</label>
                    <select name="priority" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        @foreach(['low'=>'Rendah','medium'=>'Normal','high'=>'Tinggi','critical'=>'Kritis'] as $val=>$lbl)
                        <option value="{{ $val }}" {{ old('priority', $ticket->priority)===$val?'selected':'' }}>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Status</label>
                    <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        @foreach(['open'=>'Open','in_progress'=>'In Progress','resolved'=>'Resolved','closed'=>'Closed'] as $val=>$lbl)
                        <option value="{{ $val }}" {{ old('status', $ticket->status)===$val?'selected':'' }}>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Teknisi</label>
                    @php $assignedTech = $ticket->technicians->pluck('id')->all(); @endphp
                    <div class="border border-gray-200 rounded-lg p-2 max-h-32 overflow-y-auto space-y-1">
                        @forelse($technicians as $tk)
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="technician_ids[]" value="{{ $tk->id }}" {{ in_array($tk->id, old('technician_ids', $assignedTech))?'checked':'' }} class="rounded border-gray-300 text-blue-600">
                            {{ $tk->name }}
                        </label>
                        @empty
                        <p class="text-xs text-gray-400">Belum ada teknisi.</p>
                        @endforelse
                    </div>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Deskripsi</label>
                    <textarea name="description" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('description', $ticket->description) }}</textarea>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Catatan Teknisi</label>
                    <textarea name="technician_notes" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('technician_notes', $ticket->technician_notes) }}</textarea>
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="px-5 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan Perubahan</button>
            </div>
        </form>
    </div>

    {{-- Aksi cepat --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <h3 class="font-semibold text-gray-800 text-sm mb-3"><i class="fas fa-gear text-gray-400 mr-1.5"></i>Aksi Cepat</h3>
        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="{{ route('tickets.notify-tech', $ticket) }}">@csrf
                <button type="submit" class="px-3 py-2 bg-gray-50 text-gray-700 text-sm rounded-lg border border-gray-200 hover:bg-gray-100"><i class="fab fa-whatsapp text-green-500 mr-1"></i> Notif Teknisi</button>
            </form>
            <form method="POST" action="{{ route('tickets.notify-customer', $ticket) }}">@csrf
                <button type="submit" class="px-3 py-2 bg-gray-50 text-gray-700 text-sm rounded-lg border border-gray-200 hover:bg-gray-100"><i class="fab fa-whatsapp text-green-500 mr-1"></i> Notif Pelanggan</button>
            </form>
            @if($ticket->status === 'resolved')
            <form method="POST" action="{{ route('tickets.close', $ticket) }}" onsubmit="return confirm('Tutup tiket {{ $ticket->ticket_number }}?');">@csrf
                <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-900"><i class="fas fa-lock mr-1"></i> Tutup Tiket</button>
            </form>
            @endif
        </div>
    </div>
</div>

{{-- Lightbox --}}
<div id="tkt-lightbox" onclick="this.classList.add('hidden')" class="hidden fixed inset-0 z-[9999] items-center justify-center p-4" style="background:rgba(0,0,0,.8);display:none">
    <div onclick="event.stopPropagation()" class="bg-gray-900 rounded-xl overflow-hidden max-w-2xl w-full">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-700">
            <span id="tkt-lightbox-title" class="text-gray-100 text-sm font-semibold"></span>
            <button onclick="document.getElementById('tkt-lightbox').style.display='none'" class="text-gray-400 hover:text-white text-lg">&times;</button>
        </div>
        <div class="p-3 bg-black flex justify-center">
            <img id="tkt-lightbox-img" src="" alt="" class="max-w-full max-h-[70vh] object-contain rounded">
        </div>
    </div>
</div>
<script>
function openTktLightbox(src, title) {
    document.getElementById('tkt-lightbox-img').src = src;
    document.getElementById('tkt-lightbox-title').textContent = title;
    const lb = document.getElementById('tkt-lightbox');
    lb.style.display = 'flex';
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') document.getElementById('tkt-lightbox').style.display='none'; });
</script>
@endsection

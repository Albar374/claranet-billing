@extends('layouts.app')
@section('title', 'Detail Project')
@section('breadcrumb')
<a href="{{ route('project-tickets.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-diagram-project mr-1"></i> Tiket Project</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-500">{{ $project->project_number }}</span>
@endsection

@section('content')
<div class="space-y-4 max-w-5xl">
    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2">
        <i class="fas fa-circle-check"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2">
        <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
    </div>
    @endif

    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h1 class="text-xl font-bold text-gray-800">{{ $project->name }}</h1>
                <span class="px-2 py-0.5 text-xs rounded {{ $project->type === 'odp' ? 'bg-indigo-100 text-indigo-700' : ($project->type === 'odc' ? 'bg-cyan-100 text-cyan-700' : 'bg-gray-100 text-gray-600') }}">{{ $project->type_label }}</span>
                <span class="px-2 py-0.5 text-xs rounded {{ $project->status_color }}">{{ $project->status_label }}</span>
                <span class="px-2 py-0.5 text-xs rounded {{ $project->priority_color }}">{{ $project->priority_label }}</span>
            </div>
            <p class="text-sm text-gray-500 font-mono">{{ $project->project_number }}</p>
        </div>
        <div class="flex items-center gap-2">
            @if(!in_array($project->status, ['closed', 'cancelled'], true))
            <form method="POST" action="{{ route('project-tickets.close', $project) }}"
                  onsubmit="return confirm('Tutup (close) tiket project {{ $project->project_number }}?{{ $project->status !== 'done' ? '\n\nCatatan: project belum berstatus Selesai.' : '' }}');">
                @csrf
                <button type="submit"
                        class="inline-flex items-center gap-1.5 px-3 py-2 bg-slate-700 text-white text-sm font-medium rounded-xl hover:bg-slate-800"
                        title="Tutup tiket project (final)">
                    <i class="fas fa-lock"></i> Close Tiket
                </button>
            </form>
            @endif
            @if($project->technicians->isNotEmpty())
            <form method="POST" action="{{ route('project-tickets.notify-tech', $project) }}"
                  onsubmit="return confirm('Kirim notifikasi WhatsApp ke {{ $project->technicians->count() }} teknisi project {{ $project->project_number }}?');">
                @csrf
                <button type="submit"
                        class="inline-flex items-center gap-1.5 px-3 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700"
                        title="Kirim/kirim ulang notifikasi ke teknisi">
                    <i class="fab fa-whatsapp"></i> Kirim WA Teknisi
                </button>
            </form>
            @endif
            <a href="{{ route('project-tickets.edit', $project) }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                <i class="fas fa-pen"></i> Edit
            </a>
            <form method="POST" action="{{ route('project-tickets.destroy', $project) }}"
                  onsubmit="return confirm('Hapus project {{ $project->project_number }}?');">
                @csrf @method('DELETE')
                <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-2 bg-red-50 text-red-600 text-sm font-medium rounded-xl border border-red-200 hover:bg-red-100">
                    <i class="fas fa-trash"></i> Hapus
                </button>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        {{-- Detail --}}
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
            <h3 class="font-semibold text-gray-800 text-sm border-b border-gray-100 pb-2">Detail Project</h3>
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                <div><dt class="text-gray-400 text-xs">Jenis</dt><dd class="text-gray-800">{{ $project->type_label }}</dd></div>
                <div><dt class="text-gray-400 text-xs">Lokasi</dt><dd class="text-gray-800">{{ $project->location ?: '—' }}</dd></div>
                <div><dt class="text-gray-400 text-xs">Koordinat</dt><dd class="text-gray-800 font-mono text-xs">{{ $project->latitude && $project->longitude ? $project->latitude.', '.$project->longitude : '—' }}</dd></div>
                <div><dt class="text-gray-400 text-xs">Waktu Mulai</dt><dd class="text-gray-800">{{ $project->start_date?->format('d M Y H:i') ?: '—' }}</dd></div>
                <div><dt class="text-gray-400 text-xs">Waktu Selesai</dt><dd class="text-gray-800">{{ $project->target_date?->format('d M Y H:i') ?: '—' }}</dd></div>
                <div><dt class="text-gray-400 text-xs">Dibuat oleh</dt><dd class="text-gray-800">{{ $project->createdBy?->name ?: '—' }}</dd></div>
                <div><dt class="text-gray-400 text-xs">Selesai pada</dt><dd class="text-gray-800">{{ $project->completed_at?->format('d M Y H:i') ?: '—' }}</dd></div>
                @if($project->closed_at)
                <div><dt class="text-gray-400 text-xs">Ditutup pada</dt><dd class="text-gray-800">{{ $project->closed_at->format('d M Y H:i') }}{{ $project->closedBy?->name ? ' · '.$project->closedBy->name : '' }}</dd></div>
                @endif
            </dl>
            @if($project->description)
            <div><dt class="text-gray-400 text-xs mb-1">Deskripsi</dt><dd class="text-sm text-gray-700 whitespace-pre-line">{{ $project->description }}</dd></div>
            @endif
            @if($project->notes)
            <div><dt class="text-gray-400 text-xs mb-1">Catatan</dt><dd class="text-sm text-gray-700 whitespace-pre-line">{{ $project->notes }}</dd></div>
            @endif
            @if($project->latitude && $project->longitude)
            <div>
                <dt class="text-gray-400 text-xs mb-1">Peta Lokasi</dt>
                <div id="proj-map" class="w-full rounded-lg border border-gray-200" style="height:220px"></div>
                <a href="https://www.google.com/maps?q={{ $project->latitude }},{{ $project->longitude }}" target="_blank"
                   class="inline-flex items-center gap-1 mt-2 text-xs text-blue-600 hover:underline"><i class="fas fa-external-link-alt"></i> Buka di Google Maps</a>
            </div>
            @endif
        </div>

        {{-- Teknisi + status --}}
        <div class="space-y-4">
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <h3 class="font-semibold text-gray-800 text-sm border-b border-gray-100 pb-2 mb-3">Teknisi Ditugaskan</h3>
                @forelse($project->technicians as $t)
                <div class="flex items-center gap-2 text-sm text-gray-700 py-1">
                    <i class="fas fa-user-gear text-gray-400"></i> {{ $t->name }}
                </div>
                @empty
                <p class="text-xs text-gray-400">Belum ada teknisi ditugaskan.</p>
                @endforelse
            </div>
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <h3 class="font-semibold text-gray-800 text-sm border-b border-gray-100 pb-2 mb-3">Ubah Status</h3>
                <form method="POST" action="{{ route('project-tickets.update-status', $project) }}" class="flex items-center gap-2">
                    @csrf @method('PATCH')
                    <select name="status" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        @foreach(['open' => 'Terbuka', 'in_progress' => 'Dikerjakan', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'] as $val => $lbl)
                        <option value="{{ $val }}" {{ $project->status === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="px-3 py-2 rounded-lg bg-blue-600 text-white text-sm">Simpan</button>
                </form>
            </div>
        </div>
    </div>

    {{-- Rencana barang --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-list-check mr-2 text-amber-500"></i>Rencana Barang (Kebutuhan)</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="text-left px-4 py-2">Barang</th>
                        <th class="text-left px-4 py-2">SN</th>
                        <th class="text-right px-4 py-2 w-20">Qty</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($project->plannedItems as $pi)
                    <tr>
                        <td class="px-4 py-2">
                            <div class="text-gray-800">{{ $pi->item?->name ?? '—' }}</div>
                            <div class="text-[11px] font-mono text-gray-400">{{ $pi->item?->code }}</div>
                        </td>
                        <td class="px-4 py-2 text-xs font-mono text-gray-600">{{ $pi->sn ?: '—' }}</td>
                        <td class="px-4 py-2 text-right font-semibold">
                            @if($pi->length_m){{ rtrim(rtrim(number_format($pi->length_m, 2), '0'), '.') }} m @else {{ $pi->qty }} @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="3" class="text-center py-6 text-gray-400">Belum ada rencana barang.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Barang terpakai --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-boxes-stacked mr-2 text-emerald-500"></i>Barang Terpakai (dari stok teknisi)</h3>
            <span class="text-xs text-gray-400">{{ $project->items->count() }} transaksi · {{ $project->items->sum('quantity') }} unit</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="text-left px-4 py-2">Barang</th>
                        <th class="text-left px-4 py-2">SN</th>
                        <th class="text-right px-4 py-2 w-16">Qty</th>
                        <th class="text-left px-4 py-2 hidden md:table-cell">Diinput oleh</th>
                        <th class="text-left px-4 py-2 hidden md:table-cell">Tanggal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($project->items as $trx)
                    <tr>
                        <td class="px-4 py-2">
                            <div class="text-gray-800">{{ $trx->item?->name ?? '—' }}</div>
                            <div class="text-[11px] font-mono text-gray-400">{{ $trx->item?->code }}</div>
                        </td>
                        <td class="px-4 py-2 text-xs font-mono text-gray-600">{{ $trx->sn ?: '—' }}</td>
                        <td class="px-4 py-2 text-right font-semibold">{{ $trx->quantity }}</td>
                        <td class="px-4 py-2 text-xs text-gray-600 hidden md:table-cell">{{ $trx->creator?->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-xs text-gray-500 hidden md:table-cell">{{ $trx->created_at?->format('d M Y H:i') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="text-center py-8 text-gray-400">Belum ada barang diinput teknisi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Foto project --}}
    @php $photos = $project->photoUrls(); @endphp
    @if(count($photos))
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <h3 class="font-semibold text-gray-800 text-sm mb-3"><i class="fas fa-images mr-2 text-purple-500"></i>Foto Project</h3>
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3">
            @foreach($photos as $url)
            <a href="{{ $url }}" target="_blank" class="block aspect-square rounded-lg overflow-hidden border border-gray-200">
                <img src="{{ $url }}" alt="Foto project" class="w-full h-full object-cover hover:scale-105 transition-transform">
            </a>
            @endforeach
        </div>
    </div>
    @endif
</div>

@if($project->latitude && $project->longitude)
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const lat = {{ $project->latitude }}, lng = {{ $project->longitude }};
    const m = L.map('proj-map').setView([lat, lng], 16);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(m);
    L.marker([lat, lng]).addTo(m);
    setTimeout(() => m.invalidateSize(), 200);
});
</script>
@endif
@endsection

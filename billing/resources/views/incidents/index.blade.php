@extends('layouts.app')
@section('title', 'Insiden Gangguan')
@section('breadcrumb')
<span class="text-gray-400">Tiket</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Insiden Gangguan</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Insiden Gangguan Massal</h1>
            <p class="text-gray-500 text-sm mt-1">Umumkan gangguan per area, kabari pelanggan terdampak, dan tampilkan di halaman status publik</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('status.public') }}" target="_blank"
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl transition-colors">
                <i class="fas fa-signal"></i> Status Page
            </a>
            <a href="{{ route('incidents.credits') }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl transition-colors">
                <i class="fas fa-receipt"></i> Kompensasi
            </a>
            @if($canEdit)
            <a href="{{ route('incidents.create') }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-xl transition-colors">
                <i class="fas fa-plus"></i> Buat Insiden
            </a>
            @endif
        </div>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-exclamation-circle"></i> {{ session('error') }}
    </div>
    @endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['Insiden Aktif', number_format($stats['active']), 'fa-triangle-exclamation', 'bg-red-100 text-red-600'],
            ['Pelanggan Terdampak', number_format($stats['affected'], 0, ',', '.'), 'fa-users', 'bg-orange-100 text-orange-600'],
            ['Tiket Tertaut (aktif)', number_format($stats['tickets']), 'fa-ticket', 'bg-blue-100 text-blue-600'],
            ['Selesai 30 Hari', number_format($stats['resolved30']), 'fa-circle-check', 'bg-green-100 text-green-600'],
        ] as [$label, $val, $icon, $tone])
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl {{ $tone }} flex items-center justify-center shrink-0"><i class="fas {{ $icon }}"></i></div>
            <div>
                <p class="text-xl font-bold text-gray-800 leading-none">{{ $val }}</p>
                <p class="text-xs text-gray-500 mt-1">{{ $label }}</p>
            </div>
        </div>
        @endforeach
    </div>

    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-3 flex flex-wrap items-center gap-2">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari judul / kode…"
               class="flex-1 min-w-[180px] border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        <select name="status" class="border border-gray-200 rounded-lg px-3 py-2 text-sm">
            <option value="">Semua status</option>
            <option value="active" @selected(request('status') === 'active')>Aktif (belum selesai)</option>
            @foreach(\App\Models\Incident::STATUSES as $k => $s)
                <option value="{{ $k }}" @selected(request('status') === $k)>{{ $s['label'] }}</option>
            @endforeach
        </select>
        <select name="severity" class="border border-gray-200 rounded-lg px-3 py-2 text-sm">
            <option value="">Semua tingkat</option>
            @foreach(\App\Models\Incident::SEVERITIES as $k => $s)
                <option value="{{ $k }}" @selected(request('severity') === $k)>{{ $s['label'] }}</option>
            @endforeach
        </select>
        <button class="px-4 py-2 bg-gray-800 hover:bg-gray-900 text-white text-sm rounded-lg"><i class="fas fa-filter mr-1"></i> Filter</button>
        @unless(auth()->user()?->hidesNominal())
        <a href="{{ route('incidents.export', request()->only(['q', 'status', 'severity'])) }}"
           class="inline-flex items-center gap-1 px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-lg">
            <i class="fas fa-file-excel"></i> Ekspor Excel
        </a>
        @endunless
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        @if($incidents->isEmpty())
            <div class="p-10 text-center text-gray-400">
                <i class="fas fa-circle-check text-4xl text-green-300 mb-3"></i>
                <p class="text-sm">Belum ada insiden. Semua layanan normal.</p>
            </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Insiden</th>
                        <th class="px-4 py-3 text-left">Tingkat</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Area</th>
                        <th class="px-4 py-3 text-right">Terdampak</th>
                        <th class="px-4 py-3 text-right">Tiket</th>
                        <th class="px-4 py-3 text-left">Mulai</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($incidents as $inc)
                    <tr class="hover:bg-gray-50 cursor-pointer" onclick="window.location='{{ route('incidents.show', $inc) }}'">
                        <td class="px-4 py-3">
                            <p class="font-semibold text-gray-800">{{ $inc->title }}</p>
                            <p class="text-xs text-gray-400">{{ $inc->code }} @unless($inc->is_public)· <i class="fas fa-eye-slash"></i> internal @endunless</p>
                        </td>
                        <td class="px-4 py-3"><span class="text-xs font-semibold px-2 py-1 rounded-full {{ $inc->severityBadge() }}">{{ $inc->severityLabel() }}</span></td>
                        <td class="px-4 py-3"><span class="text-xs font-semibold px-2 py-1 rounded-full {{ $inc->statusBadge() }}">{{ $inc->statusLabel() }}</span></td>
                        <td class="px-4 py-3 text-xs text-gray-600 max-w-xs">{{ \Illuminate\Support\Str::limit($inc->areaSummary(3), 90) }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-gray-700">{{ number_format($inc->affected_count, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-right text-gray-600">{{ $inc->tickets_count }}</td>
                        <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap">
                            {{ ($inc->started_at ?? $inc->created_at)?->isoFormat('D MMM YY, HH:mm') }}
                            @if($inc->resolved_at)<br><span class="text-green-600">Selesai {{ $inc->resolved_at->isoFormat('D MMM, HH:mm') }}</span>@endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-gray-100">{{ $incidents->links() }}</div>
        @endif
    </div>
</div>
@endsection

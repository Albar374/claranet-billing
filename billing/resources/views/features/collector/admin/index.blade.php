@extends('layouts.app')
@section('title', 'Kolektor Lapangan')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-person-walking mr-1"></i> Kolektor Lapangan</span>
@endsection

@use('App\Support\Features\Collector\Collector')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $tot = fn ($k) => array_sum(array_column($recap, $k));
@endphp
<div class="space-y-5">

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Kolektor Lapangan</h1>
            <p class="text-gray-500 text-sm mt-1">Kolektor menagih tunai ke pelanggan di area / daftar pelanggan yang ditugaskan, mencatat hasil kunjungan, lalu menyetor uang ke kasir. Setoran diterima dengan jumlah aktual sehingga selisih tercatat.</p>
        </div>
        <a href="{{ route('collector.deposits', ['status' => 'pending']) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700">
            <i class="fas fa-cash-register"></i> Setoran Menunggu @if($pendingCount)<span class="px-2 py-0.5 bg-white text-green-700 rounded-full text-xs">{{ $pendingCount }}</span>@endif
        </a>
    </div>

    @unless($settings['collector_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Kolektor Lapangan sedang <b>nonaktif</b> — menu <b>Tagih Lapangan</b> disembunyikan dan kolektor belum bisa mencatat pembayaran. Penugasan &amp; setoran tetap bisa diatur di sini.
    </div>
    @endunless

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['Tertagih (periode)', Collector::rp($tot('paid_sum')), 'text-green-600'],
            ['Tunai di Kolektor', Collector::rp($tot('held_sum')), 'text-blue-600'],
            ['Setoran Diterima (periode)', Collector::rp($tot('deposited_sum')), 'text-gray-800'],
            ['Total Selisih (periode)', Collector::rp($tot('variance_sum')), $tot('variance_sum') < 0 ? 'text-red-600' : 'text-gray-800'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    {{-- Rekap per kolektor --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="GET" class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-end justify-between gap-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-chart-column text-blue-500 mr-1"></i> Rekap per Kolektor</h2>
            <div class="flex flex-wrap items-end gap-2">
                <div><label class="block text-xs text-gray-500">Dari</label><input type="date" name="from" value="{{ $from->toDateString() }}" class="{{ $inp }}"></div>
                <div><label class="block text-xs text-gray-500">Sampai</label><input type="date" name="to" value="{{ $to->toDateString() }}" class="{{ $inp }}"></div>
                <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter"></i></button>
                @unless(auth()->user()?->hidesNominal())
                @php $range = ['from' => $from->toDateString(), 'to' => $to->toDateString()]; @endphp
                <a href="{{ route('collector.export', $range) }}" class="inline-flex items-center gap-1.5 px-3 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700" title="Rekap per kolektor untuk rentang tanggal ini">
                    <i class="fas fa-file-excel"></i> Ekspor Excel</a>
                <a href="{{ route('collector.export-visits', $range) }}" class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-green-600 text-green-700 text-sm rounded-lg hover:bg-green-50" title="Semua kunjungan & hasil tagih dalam rentang tanggal ini">
                    <i class="fas fa-file-excel"></i> Ekspor Kunjungan</a>
                @endunless
            </div>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Kolektor</th>
                        <th class="px-4 py-3 text-center">Pelanggan</th>
                        <th class="px-4 py-3 text-right">Belum Lunas</th>
                        <th class="px-4 py-3 text-center">Kunjungan</th>
                        <th class="px-4 py-3 text-right">Tertagih</th>
                        <th class="px-4 py-3 text-center">Tdk Bertemu / Janji / Menolak</th>
                        <th class="px-4 py-3 text-right">Belum Disetor</th>
                        <th class="px-4 py-3 text-right">Menunggu</th>
                        <th class="px-4 py-3 text-right">Disetor</th>
                        <th class="px-4 py-3 text-right">Selisih</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($recap as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-medium text-gray-800">{{ $r['name'] }}</td>
                        <td class="px-4 py-3 text-center">{{ number_format($r['customers']) }}</td>
                        <td class="px-4 py-3 text-right">{{ $r['outstanding_n'] }} · {{ Collector::rp($r['outstanding_sum']) }}</td>
                        <td class="px-4 py-3 text-center">{{ $r['visits'] }}</td>
                        <td class="px-4 py-3 text-right text-green-700">{{ $r['paid_count'] }} · {{ Collector::rp($r['paid_sum']) }}</td>
                        <td class="px-4 py-3 text-center text-gray-600">{{ $r['not_met'] }} / {{ $r['promise'] }} / {{ $r['refused'] }}</td>
                        <td class="px-4 py-3 text-right text-blue-700">{{ Collector::rp($r['held_sum']) }}</td>
                        <td class="px-4 py-3 text-right">{{ Collector::rp($r['pending_sum']) }}</td>
                        <td class="px-4 py-3 text-right">{{ Collector::rp($r['deposited_sum']) }}</td>
                        <td class="px-4 py-3 text-right {{ $r['variance_sum'] < 0 ? 'text-red-600 font-semibold' : 'text-gray-600' }}">{{ Collector::rp($r['variance_sum']) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="10" class="px-4 py-6 text-center text-gray-400">Belum ada kolektor yang ditugaskan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {{-- Penugasan --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold text-gray-800"><i class="fas fa-map text-blue-500 mr-1"></i> Penugasan</h2>
                @if($canManage && \Illuminate\Support\Facades\Route::has('settings.import'))
                <a href="{{ route('settings.import') }}#form-imp-penugasan-kolektor" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-gray-300 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-50" title="Impor penugasan massal dari Excel (Pengaturan › Import Data)">
                    <i class="fas fa-file-import"></i> Impor</a>
                @endif
            </div>
            @if($canManage)
            <form method="POST" action="{{ route('collector.assignments.store') }}" class="space-y-3"
                  x-data="{ q: '', items: [], open: false, picked: '',
                    async find() { if (this.q.length < 2) { this.items = []; return; }
                        const r = await fetch('{{ route('collector.search') }}?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } });
                        this.items = await r.json(); this.open = true; } }">
                @csrf
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kolektor</label>
                    <select name="user_id" required class="{{ $inp }} bg-white">
                        <option value="">— pilih staf —</option>
                        @foreach($collectors as $u)
                        <option value="{{ $u->id }}">{{ $u->name }}</option>
                        @endforeach
                    </select>
                    @if($collectors->isEmpty())
                    <p class="text-xs text-yellow-700 mt-1">Belum ada staf dengan izin <b>Tagih Lapangan</b>. Beri role <b>Kolektor</b> (atau izin "Tagih Lapangan") di menu Role.</p>
                    @endif
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Area (boleh lebih dari satu)</label>
                    <select name="zone_ids[]" multiple size="5" class="{{ $inp }} bg-white">
                        @foreach($zones as $z)
                        <option value="{{ $z->id }}">{{ $z->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="relative">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Atau pelanggan tertentu</label>
                    <input type="hidden" name="customer_id" :value="picked">
                    <input type="text" x-model="q" @input.debounce.300ms="picked = ''; find()" @focus="open = true" @click.outside="open = false"
                           placeholder="Cari nama / ID / WA..." class="{{ $inp }}" autocomplete="off">
                    <div x-show="open && items.length" x-cloak class="absolute z-30 mt-1 w-full bg-white border border-gray-200 rounded-xl shadow-lg max-h-64 overflow-y-auto">
                        <template x-for="it in items" :key="it.id">
                            <button type="button" @click="picked = it.id; q = it.label; open = false"
                                    class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-blue-50" x-text="it.label"></button>
                        </template>
                    </div>
                    <p class="text-xs text-gray-400 mt-1">Penugasan per pelanggan mengalahkan penugasan area (pelanggan itu hanya tampil di kolektor yang ditugaskan langsung).</p>
                </div>
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-plus"></i> Tambah Penugasan</button>
            </form>
            @endif

            <div class="divide-y divide-gray-100 border-t border-gray-100">
                @forelse($assignments as $uid => $rows)
                <div class="py-3">
                    <p class="font-medium text-gray-800 text-sm">{{ $assignedUsers->get($uid)?->name ?? ('User #' . $uid) }}</p>
                    <div class="flex flex-wrap gap-1.5 mt-1.5">
                        @foreach($rows as $a)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs {{ $a->zone_id ? 'bg-blue-50 text-blue-700' : 'bg-purple-50 text-purple-700' }}">
                            <i class="fas {{ $a->zone_id ? 'fa-map' : 'fa-user' }}"></i>
                            {{ $a->zone_id ? ($a->zone?->name ?? 'Area #' . $a->zone_id) : (($a->customer?->name ?? 'Pelanggan #' . $a->customer_id) . ($a->customer?->customer_id ? ' (' . $a->customer->customer_id . ')' : '')) }}
                            @if($canManage)
                            <form method="POST" action="{{ route('collector.assignments.destroy', $a->id) }}" class="inline" onsubmit="return confirm('Hapus penugasan ini?');">
                                @csrf @method('DELETE')
                                <button type="submit" class="ml-0.5 hover:text-red-600" title="Hapus"><i class="fas fa-xmark"></i></button>
                            </form>
                            @endif
                        </span>
                        @endforeach
                    </div>
                </div>
                @empty
                <p class="py-4 text-sm text-gray-400">Belum ada penugasan.</p>
                @endforelse
            </div>
        </div>

        {{-- Pengaturan --}}
        @if($canManage)
        <form method="POST" action="{{ route('collector.settings.update') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3 self-start">
            @csrf
            <h2 class="font-semibold text-gray-800"><i class="fas fa-sliders text-blue-500 mr-1"></i> Pengaturan</h2>
            @foreach([
                'collector_enabled'       => 'Aktifkan Kolektor Lapangan (menu Tagih Lapangan di web & aplikasi staf)',
                'collector_wa_receipt'    => 'Kirim kwitansi WhatsApp ke pelanggan setelah bayar tunai ke kolektor (bila konfirmasi pembayaran WA umum tidak aktif)',
                'collector_allow_partial' => 'Kolektor boleh menerima pembayaran sebagian',
                'collector_only_due'      => 'Kolektor hanya melihat tagihan yang sudah jatuh tempo',
            ] as $key => $label)
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="{{ $key }}" value="1" @checked($settings[$key]) class="rounded mt-0.5"> {{ $label }}
            </label>
            @endforeach
            <p class="text-xs text-gray-400">Pembayaran kolektor dicatat sebagai pembayaran <b>tunai</b> biasa (catatan "Kolektor: nama") sehingga invoice langsung lunas dan layanan pulih otomatis seperti pembayaran di kantor.</p>
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700"><i class="fas fa-save"></i> Simpan</button>
        </form>
        @endif
    </div>
</div>
@endsection

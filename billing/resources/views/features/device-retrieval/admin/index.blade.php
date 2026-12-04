@extends('layouts.app')
@section('title', 'Penarikan Perangkat')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-truck-ramp-box mr-1"></i> Penarikan Perangkat</span>
@endsection

@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $rp = fn ($v) => \App\Support\Features\DeviceRetrieval\DeviceRetrieval::rp($v);
@endphp
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Penarikan Perangkat Pelanggan Berhenti</h1>
        <p class="text-gray-500 text-sm mt-1">Tugas tarik ONT/router dari pelanggan yang berhenti berlangganan. Tugas memakai Tiket Dismantle (teknisi melihatnya di portal), dengan hasil per perangkat: kembali baik (masuk stok gudang), rusak, hilang, atau pelanggan menolak.</p>
    </div>

    @include('features.device-retrieval.admin._nav', ['current' => 'tasks'])

    @unless($settings['device_retrieval_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Penarikan Perangkat sedang <b>nonaktif</b> — tugas tidak dibuat otomatis saat pelanggan berhenti, tombol di detail pelanggan &amp; menu teknisi disembunyikan, dan hasil perangkat belum bisa dicatat. Alur Tiket Dismantle lama tetap berjalan seperti biasa.
    </div>
    @endunless

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        @foreach([
            ['Tugas Berjalan', number_format($summary['open_tasks']), 'text-blue-600', null],
            ['Perangkat Belum Kembali', number_format($summary['outstanding']), $summary['outstanding'] ? 'text-orange-600' : 'text-gray-800', $rp($summary['outstanding_value'])],
            ['Kembali Baik / Rusak', number_format($summary['returned_good']) . ' / ' . number_format($summary['damaged']), 'text-green-600', null],
            ['Perangkat Hilang', number_format($summary['lost']), $summary['lost'] ? 'text-red-600' : 'text-gray-800', $rp($summary['lost_value'])],
            ['Pelanggan Menolak', number_format($summary['refused']), 'text-gray-800', null],
        ] as [$label, $val, $cls, $sub])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
            @if($sub)<p class="text-xs text-gray-400">{{ $sub }}</p>@endif
        </div>
        @endforeach
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-5 py-4">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-hourglass-half text-orange-500 mr-1"></i> Umur Perangkat Belum Kembali</h2>
            @if($summary['to_charge'])
            <a href="{{ route('device-retrieval.report', ['tab' => 'lost', 'charge' => 'open']) }}" class="text-xs text-red-600 hover:underline">{{ $summary['to_charge'] }} perangkat hilang perlu ditagih ({{ $rp($summary['to_charge_value']) }})</a>
            @endif
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            @foreach($summary['aging'] as $bucket => $n)
            <a href="{{ route('device-retrieval.report', ['tab' => 'outstanding', 'aging' => $bucket]) }}" class="rounded-xl border px-4 py-3 hover:bg-gray-50 {{ $bucket === '>60' && $n ? 'border-red-200 bg-red-50' : 'border-gray-100' }}">
                <p class="text-xs text-gray-500">{{ $bucket }} hari</p>
                <p class="text-lg font-bold {{ $bucket === '>60' && $n ? 'text-red-600' : 'text-gray-800' }}">{{ number_format($n) }}</p>
            </a>
            @endforeach
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="GET" class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-end gap-3">
            <div>
                <label class="block text-xs text-gray-500 mb-1">Tampilkan</label>
                <select name="view" class="{{ $inp }}">
                    <option value="open" @selected($view === 'open')>Berjalan</option>
                    <option value="done" @selected($view === 'done')>Selesai</option>
                    <option value="all" @selected($view === 'all')>Semua</option>
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Teknisi</label>
                <select name="technician_id" class="{{ $inp }}">
                    <option value="">Semua</option>
                    @foreach($technicians as $tech)
                    <option value="{{ $tech->id }}" @selected((int) request('technician_id') === $tech->id)>{{ $tech->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex-1 min-w-[180px]">
                <label class="block text-xs text-gray-500 mb-1">Cari</label>
                <input type="text" name="search" value="{{ request('search') }}" class="{{ $inp }}" placeholder="No. tiket / nama / ID pelanggan">
            </div>
            <button class="px-4 py-2 bg-gray-800 text-white text-sm rounded-lg"><i class="fas fa-filter mr-1"></i> Filter</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">Tiket</th>
                        <th class="px-4 py-2 text-left">Pelanggan</th>
                        <th class="px-4 py-2 text-left">Teknisi</th>
                        <th class="px-4 py-2 text-center">Perangkat</th>
                        <th class="px-4 py-2 text-left">Status</th>
                        <th class="px-4 py-2 text-left">Dibuat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($tickets as $t)
                    @php $c = $t->dismantle?->customer; @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2"><a href="{{ route('device-retrieval.tasks.show', $t->id) }}" class="text-blue-600 font-medium hover:underline">{{ $t->ticket_number }}</a></td>
                        <td class="px-4 py-2">
                            <p class="font-medium text-gray-800">{{ $c?->name ?? '-' }}</p>
                            <p class="text-xs text-gray-400">{{ $c?->customer_id }} · {{ \Illuminate\Support\Str::limit($c?->address, 50) }}</p>
                        </td>
                        <td class="px-4 py-2 text-gray-700">{{ $t->technicians_list->pluck('name')->implode(', ') ?: '—' }}</td>
                        <td class="px-4 py-2 text-center">
                            @if((int) $t->items_total)
                            <span class="{{ (int) $t->items_pending ? 'text-orange-600' : 'text-green-600' }} font-medium">{{ (int) $t->items_total - (int) $t->items_pending }}/{{ (int) $t->items_total }}</span>
                            <p class="text-[11px] text-gray-400">tercatat</p>
                            @else
                            <span class="text-xs text-gray-400">belum ada daftar</span>
                            @endif
                        </td>
                        <td class="px-4 py-2">@include('features.device-retrieval.partials.ticket-badge', ['ticket' => $t])</td>
                        <td class="px-4 py-2 text-gray-500 text-xs">{{ $t->created_at?->format('d/m/Y') }}<br>{{ $t->created_at?->diffForHumans() }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Tidak ada tugas tarik.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $tickets->links() }}</div>
    </div>

    @if($canManage)
    <details class="bg-white rounded-xl shadow-sm border border-gray-100" @if(!$settings['device_retrieval_enabled']) open @endif>
        <summary class="px-5 py-3 cursor-pointer font-semibold text-gray-800"><i class="fas fa-gear text-gray-500 mr-1"></i> Pengaturan</summary>
        <form method="POST" action="{{ route('device-retrieval.settings.update') }}" class="px-5 pb-5 grid grid-cols-1 md:grid-cols-2 gap-4">
            @csrf
            @foreach([
                'device_retrieval_enabled'     => 'Aktifkan Penarikan Perangkat',
                'device_retrieval_auto_create' => 'Buat tugas tarik otomatis saat status pelanggan menjadi Nonaktif (berhenti)',
                'device_retrieval_lost_charge' => 'Perangkat hilang ditandai "perlu ditagih" (tagihan dibuat manual lewat Invoice Manual)',
                'device_retrieval_wa_reminder' => 'Kirim pengingat WA ke pelanggan yang belum mengembalikan perangkat',
            ] as $key => $label)
            <label class="flex items-start gap-2 text-sm text-gray-700 md:col-span-2">
                <input type="checkbox" name="{{ $key }}" value="1" class="rounded mt-0.5" @checked($settings[$key])> {{ $label }}
            </label>
            @endforeach
            <div>
                <label class="block text-xs text-gray-500 mb-1">Teknisi default tugas otomatis</label>
                <select name="device_retrieval_default_technician_id" class="{{ $inp }}">
                    <option value="0">— Tidak ada (ditugaskan manual) —</option>
                    @foreach($technicians as $tech)
                    <option value="{{ $tech->id }}" @selected($settings['device_retrieval_default_technician_id'] === $tech->id)>{{ $tech->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Nilai default perangkat tanpa data inventaris (Rp/unit)</label>
                <input type="number" min="0" step="1" name="device_retrieval_default_value" value="{{ (int) $settings['device_retrieval_default_value'] }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Pengingat WA pertama setelah (hari)</label>
                <input type="number" min="0" max="365" name="device_retrieval_reminder_after_days" value="{{ $settings['device_retrieval_reminder_after_days'] }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Jeda antar pengingat (hari)</label>
                <input type="number" min="1" max="365" name="device_retrieval_reminder_interval_days" value="{{ $settings['device_retrieval_reminder_interval_days'] }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Maksimum pengingat per perangkat</label>
                <input type="number" min="1" max="20" name="device_retrieval_reminder_max" value="{{ $settings['device_retrieval_reminder_max'] }}" class="{{ $inp }}">
            </div>
            <div class="md:col-span-2">
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-floppy-disk"></i> Simpan Pengaturan</button>
            </div>
        </form>
    </details>
    @endif
</div>
@endsection

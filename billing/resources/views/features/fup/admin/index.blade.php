@extends('layouts.app')
@section('title', 'FUP & Night Boost')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-gauge-simple mr-1"></i> FUP & Night Boost</span>
@endsection

@use('App\Support\Features\Fup\Fup')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $gb = fn ($bytes) => Fup::gbLabel(((int) $bytes) / Fup::GB);
@endphp
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">FUP & Night Boost</h1>
        <p class="text-gray-500 text-sm mt-1">Kuota bulanan per paket (dihitung per periode tagihan pelanggan). Lewat kuota → kecepatan diturunkan sampai periode berikutnya atau pelanggan membeli tambahan kuota dari saldo. Jendela malam memberi kecepatan lebih tinggi dan opsional pemakaian malam tidak dihitung.</p>
    </div>

    @unless($settings['fup_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur FUP sedang <b>nonaktif</b> — pemakaian tidak dihitung, tidak ada throttle / kecepatan malam, dan kecepatan yang masih terpasang dikembalikan ke paket otomatis.
    </div>
    @endunless

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['Paket ber-FUP', number_format($summary['rules']), 'text-gray-800'],
            ['Sedang Di-throttle', number_format($summary['throttled']), 'text-red-600'],
            ['Kecepatan Malam Aktif', number_format($summary['night']), 'text-indigo-600'],
            ['Penjualan Kuota Bulan Ini', Fup::rp($summary['revenue_month']), 'text-blue-600'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    @if($canManage)
    <form method="POST" action="{{ route('fup.settings.update') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
        @csrf
        <h2 class="font-semibold text-gray-800"><i class="fas fa-sliders text-blue-500 mr-1"></i> Pengaturan</h2>
        <label class="flex items-start gap-2 text-sm text-gray-700">
            <input type="checkbox" name="fup_enabled" value="1" @checked($settings['fup_enabled']) class="rounded mt-0.5"> Aktifkan FUP & Night Boost (hitung pemakaian, throttle saat kuota habis, kecepatan malam, top-up kuota di portal & aplikasi)
        </label>
        <label class="flex items-start gap-2 text-sm text-gray-700">
            <input type="checkbox" name="fup_notify_wa" value="1" @checked($settings['fup_notify_wa']) class="rounded mt-0.5"> Kirim notifikasi WhatsApp (peringatan kuota, kuota habis, top-up)
        </label>
        <div class="flex items-center gap-2 text-sm text-gray-700">
            Peringatan saat pemakaian mencapai
            <input type="number" name="fup_warning_percent" min="1" max="99" value="{{ $settings['fup_warning_percent'] }}" class="w-20 px-2 py-1 border border-gray-300 rounded-lg text-sm"> % kuota
        </div>
        <p class="text-xs text-gray-400">Dijalankan tiap 5 menit (command <code>fup:run</code>). Pemakaian dibaca dari RADIUS accounting (radacct) — pelanggan IP statis / PPPoE MikroTik lokal tanpa RADIUS tidak punya meteran kuota (kecepatan malam tetap berlaku). Penghitungan "malam tidak dihitung" mengikuti waktu sampel; atur Interim-Update NAS ≤ 5 menit agar akurat. Mengganti kecepatan (throttle / malam) memutus sesi PPPoE sekali agar kecepatan baru berlaku. Speed Boost aktif selalu didahulukan.</p>
        <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700">
            <i class="fas fa-save"></i> Simpan
        </button>
    </form>
    @endif

    {{-- Aturan per paket --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between gap-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-box text-blue-500 mr-1"></i> Aturan per Paket</h2>
            <span class="flex items-center gap-2">
                @if($canManage && \Illuminate\Support\Facades\Route::has('settings.import'))
                <a href="{{ route('settings.import') }}#form-imp-fup-aturan" title="Impor / ekspor massal lewat Pengaturan › Import Data"
                   class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-lg"><i class="fas fa-file-import"></i> Impor</a>
                @endif
                <span class="text-sm text-gray-500">{{ $packages->count() }} paket aktif</span>
            </span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Paket</th>
                        <th class="px-5 py-3 text-left">Kuota → Throttle</th>
                        <th class="px-5 py-3 text-left">Jendela Malam</th>
                        <th class="px-5 py-3 text-center">Status</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($packages as $pkg)
                    @php $r = $rules->get($pkg->id); @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3">
                            <span class="font-medium text-gray-800">{{ $pkg->name }}</span>
                            <p class="text-xs text-gray-400">{{ Fup::kbpsLabel((int) $pkg->speed_download) }}{{ $pkg->reseller_id ? ' · mitra' : '' }}</p>
                        </td>
                        <td class="px-5 py-3 text-gray-600">
                            @if($r && $r->hasQuota())
                            {{ Fup::gbLabel((float) $r->quota_gb) }} → {{ Fup::rateLabel($r->throttle_rate_down) }}
                            @else
                            <span class="text-gray-400">Tanpa kuota</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-gray-600">
                            @if($r && $r->night_enabled)
                            {{ $r->night_start }}–{{ $r->night_end }}
                            @if($r->hasNight()) · {{ Fup::rateLabel($r->night_rate_down) }} @endif
                            @if($r->night_uncounted)<span class="ml-1 px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[11px]">tidak dihitung</span>@endif
                            @else
                            <span class="text-gray-400">-</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-center">
                            @if($r)
                            <span class="px-2 py-0.5 rounded-full text-xs {{ $r->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $r->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            @else
                            <span class="text-xs text-gray-400">Belum diatur</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-right whitespace-nowrap">
                            @if($canManage)
                            <a href="{{ route('fup.rules.edit', $pkg->id) }}" class="text-blue-600 hover:underline text-xs mr-2"><i class="fas fa-pen"></i> {{ $r ? 'Ubah' : 'Atur' }}</a>
                            @if($r)
                            <form method="POST" action="{{ route('fup.rules.destroy', $pkg->id) }}" class="inline" onsubmit="return confirm('Hapus aturan FUP paket ini? Pelanggan akan kembali ke kecepatan paket.');">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-red-600 hover:underline text-xs"><i class="fas fa-trash"></i> Hapus</button>
                            </form>
                            @endif
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-5 py-6 text-center text-gray-400">Belum ada paket aktif.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Produk tambahan kuota --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between gap-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-plus-circle text-blue-500 mr-1"></i> Produk Tambahan Kuota</h2>
            <span class="flex items-center gap-2">
                @if($canManage && \Illuminate\Support\Facades\Route::has('settings.import'))
                <a href="{{ route('settings.import') }}#form-imp-fup-produk" title="Impor / ekspor massal lewat Pengaturan › Import Data"
                   class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-lg"><i class="fas fa-file-import"></i> Impor</a>
                @endif
                <span class="text-sm text-gray-500">{{ $products->count() }} produk</span>
            </span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Nama</th>
                        <th class="px-5 py-3 text-left">Paket</th>
                        <th class="px-5 py-3 text-center">Kuota</th>
                        <th class="px-5 py-3 text-center">Berlaku</th>
                        <th class="px-5 py-3 text-right">Harga</th>
                        <th class="px-5 py-3 text-center">Status</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($products as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3 font-medium text-gray-800">{{ $p->name }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ $p->package?->name ?? 'Semua paket ber-FUP' }}</td>
                        <td class="px-5 py-3 text-center">{{ Fup::gbLabel((float) $p->gb) }}</td>
                        <td class="px-5 py-3 text-center">{{ $p->days > 0 ? $p->days . ' hari' : 'Sampai akhir periode' }}</td>
                        <td class="px-5 py-3 text-right font-semibold">{{ Fup::rp($p->price) }}</td>
                        <td class="px-5 py-3 text-center">
                            <span class="px-2 py-0.5 rounded-full text-xs {{ $p->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $p->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                        </td>
                        <td class="px-5 py-3 text-right whitespace-nowrap">
                            @if($canManage)
                            <a href="{{ route('fup.topups.edit', $p->id) }}" class="text-blue-600 hover:underline text-xs mr-2"><i class="fas fa-pen"></i> Ubah</a>
                            <form method="POST" action="{{ route('fup.topups.destroy', $p->id) }}" class="inline" onsubmit="return confirm('Hapus produk ini?');">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-red-600 hover:underline text-xs"><i class="fas fa-trash"></i> Hapus</button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-5 py-6 text-center text-gray-400">Belum ada produk.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($canManage)
        <form method="POST" action="{{ route('fup.topups.store') }}" class="border-t border-gray-100 p-5 grid grid-cols-1 sm:grid-cols-7 gap-3 items-end">
            @csrf
            <div class="sm:col-span-2">
                <label class="block text-xs font-medium text-gray-600 mb-1">Nama produk</label>
                <input type="text" name="name" required maxlength="120" placeholder="mis. Tambahan 50 GB" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Paket</label>
                <select name="package_id" class="{{ $inp }} bg-white">
                    <option value="">Semua paket</option>
                    @foreach($packages as $pkg)
                    <option value="{{ $pkg->id }}">{{ $pkg->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Kuota (GB)</label>
                <input type="number" name="gb" required min="0.1" step="0.1" value="10" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Berlaku (hari, 0 = s/d akhir periode)</label>
                <input type="number" name="days" min="0" max="366" value="0" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Harga (Rp)</label>
                <input type="number" name="price" required min="0" step="1" class="{{ $inp }}">
            </div>
            <div class="flex items-center gap-3">
                <input type="hidden" name="sort" value="0">
                <label class="text-xs text-gray-600 flex items-center gap-1"><input type="checkbox" name="is_active" value="1" checked class="rounded"> Aktif</label>
                <button type="submit" class="inline-flex items-center gap-1 px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-plus"></i> Tambah</button>
            </div>
        </form>
        @endif
    </div>

    {{-- Pemakaian pelanggan periode berjalan --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="GET" class="px-5 py-3 border-b border-gray-100 flex flex-wrap gap-3 items-center">
            <h2 class="font-semibold text-gray-800 mr-auto"><i class="fas fa-chart-simple text-blue-500 mr-1"></i> Pemakaian Periode Berjalan</h2>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / ID..."
                   class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <select name="filter" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach(['all' => 'Semua', 'throttled' => 'Sedang di-throttle'] as $k => $v)
                <option value="{{ $k }}" @selected($filter === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-search"></i></button>
        </form>
        @unless(auth()->user()?->hidesNominal())
        <form method="GET" action="{{ route('fup.export') }}" class="px-5 py-2 border-b border-gray-100 flex flex-wrap gap-2 items-center justify-end text-sm">
            <input type="hidden" name="search" value="{{ request('search') }}">
            <input type="hidden" name="filter" value="{{ $filter }}">
            <label class="text-xs text-gray-500">Periode mulai (kosong = periode berjalan)</label>
            <input type="month" name="periode" class="px-2 py-1.5 border border-gray-300 rounded-lg text-sm">
            <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 bg-emerald-600 text-white text-sm rounded-lg hover:bg-emerald-700"><i class="fas fa-file-excel"></i> Ekspor Excel</button>
        </form>
        @endunless
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Pelanggan</th>
                        <th class="px-5 py-3 text-left">Periode</th>
                        <th class="px-5 py-3 text-right">Terhitung</th>
                        <th class="px-5 py-3 text-right">Malam (tidak dihitung)</th>
                        <th class="px-5 py-3 text-center">Kecepatan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($usages as $u)
                    @php $st = $states->get($u->customer_id); @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3">
                            @if($u->customer && \Illuminate\Support\Facades\Route::has('customers.show'))
                            <a href="{{ route('customers.show', $u->customer_id) }}" class="font-medium text-blue-700 hover:underline">{{ $u->customer->name }}</a>
                            @else
                            <span class="font-medium text-gray-800">{{ $u->customer?->name ?? '#' . $u->customer_id }}</span>
                            @endif
                            <p class="text-xs text-gray-400">{{ $u->customer?->customer_id }} · {{ $u->customer?->package?->name ?? '-' }}</p>
                        </td>
                        <td class="px-5 py-3 text-xs text-gray-500 whitespace-nowrap">{{ $u->period_start?->format('d/m/Y') }} – {{ $u->period_end?->copy()->subDay()->format('d/m/Y') }}</td>
                        <td class="px-5 py-3 text-right font-semibold">{{ $gb($u->counted_bytes) }}</td>
                        <td class="px-5 py-3 text-right text-gray-500">{{ $gb($u->night_bytes) }}</td>
                        <td class="px-5 py-3 text-center">
                            @if($st?->applied === 'throttle')
                            <span class="px-2 py-0.5 rounded-full text-xs bg-red-100 text-red-700">Throttle</span>
                            @elseif($st?->applied === 'night')
                            <span class="px-2 py-0.5 rounded-full text-xs bg-indigo-100 text-indigo-700">Malam</span>
                            @else
                            <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-600">Paket</span>
                            @endif
                            @if($st?->error)<p class="text-[11px] text-red-500 mt-1 max-w-xs mx-auto truncate" title="{{ $st->error }}">{{ $st->error }}</p>@endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-5 py-6 text-center text-gray-400">Belum ada data pemakaian.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $usages->links() }}</div>
    </div>

    @if($failures->isNotEmpty())
    <div class="bg-white rounded-xl shadow-sm border border-red-100">
        <div class="px-5 py-3 border-b border-red-100"><h2 class="font-semibold text-red-700"><i class="fas fa-triangle-exclamation mr-1"></i> Catatan / Gagal 24 Jam Terakhir</h2></div>
        <div class="divide-y divide-gray-100">
            @foreach($failures as $e)
            <div class="px-5 py-2 text-sm">
                <span class="font-medium text-gray-800">{{ $e->customer?->name ?? '#' . $e->customer_id }}</span>
                <span class="text-xs text-gray-400 ml-1">{{ $e->updated_at?->format('d/m H:i') }}</span>
                <p class="text-xs text-red-600">{{ $e->error }}</p>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Riwayat tambahan kuota --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-clock-rotate-left text-blue-500 mr-1"></i> Riwayat Tambahan Kuota</h2>
            @unless(auth()->user()?->hidesNominal())
            <form method="GET" action="{{ route('fup.export-topups') }}" class="flex flex-wrap gap-2 items-center text-sm">
                <input type="date" name="from" title="Dari tanggal" class="px-2 py-1.5 border border-gray-300 rounded-lg text-sm">
                <input type="date" name="to" title="Sampai tanggal" class="px-2 py-1.5 border border-gray-300 rounded-lg text-sm">
                <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 bg-emerald-600 text-white text-sm rounded-lg hover:bg-emerald-700"><i class="fas fa-file-excel"></i> Ekspor Excel</button>
            </form>
            @endunless
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Waktu</th>
                        <th class="px-5 py-3 text-left">Pelanggan</th>
                        <th class="px-5 py-3 text-left">Produk</th>
                        <th class="px-5 py-3 text-left">Berlaku s/d</th>
                        <th class="px-5 py-3 text-right">Harga</th>
                        <th class="px-5 py-3 text-left">Sumber</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($log as $row)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-5 py-3 text-gray-500 whitespace-nowrap">{{ $row->created_at?->format('d/m/Y H:i') }}</td>
                        <td class="px-5 py-3">{{ $row->customer?->name ?? '#' . $row->customer_id }}</td>
                        <td class="px-5 py-3">{{ $row->name }} · {{ Fup::gbLabel((float) $row->gb) }}
                            @if($row->note)<p class="text-xs text-gray-400">{{ $row->note }}</p>@endif
                        </td>
                        <td class="px-5 py-3 text-xs text-gray-500 whitespace-nowrap">{{ $row->expires_at?->format('d/m/Y H:i') ?? '-' }}</td>
                        <td class="px-5 py-3 text-right">{{ (float) $row->price > 0 ? Fup::rp($row->price) : 'Gratis' }}</td>
                        <td class="px-5 py-3 text-xs">{{ $row->sourceLabel() }}{{ $row->creator ? ' · ' . $row->creator->name : '' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-6 text-center text-gray-400">Belum ada riwayat.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

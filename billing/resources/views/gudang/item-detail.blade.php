@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Detail Barang: ' . $item->name)
@section('header', 'Detail Barang')

@php
    $statusMeta = [
        'in_stock'     => ['label' => 'Di Gudang',       'class' => 'bg-emerald-100 text-emerald-700'],
        'held_teknisi' => ['label' => 'Di Teknisi',      'class' => 'bg-blue-100 text-blue-700'],
        'at_customer'  => ['label' => 'Di Pelanggan',    'class' => 'bg-purple-100 text-purple-700'],
        'damaged'      => ['label' => 'Rusak',           'class' => 'bg-red-100 text-red-700'],
        'check'        => ['label' => 'Perlu Dicek',     'class' => 'bg-amber-100 text-amber-700'],
        'keluar'       => ['label' => 'Keluar',          'class' => 'bg-gray-100 text-gray-600'],
    ];
@endphp

@section('content')
<div class="mb-4 flex items-center gap-2">
    <a href="{{ route('gudang.items') }}" class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200">
        <i class="fas fa-arrow-left"></i> Kembali
    </a>
    <a href="{{ route('gudang.items.edit', $item->id) }}" class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
        <i class="fas fa-pen"></i> Edit Barang
    </a>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-5">
    {{-- Info Barang --}}
    <div class="md:col-span-1 bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-3 text-sm">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-base">{{ $item->name }}</h2>
            @if ($isOnt)
                <span class="px-2 py-0.5 text-xs font-semibold rounded bg-indigo-100 text-indigo-700">ONT</span>
            @endif
        </div>
        <div>
            <div class="text-xs text-gray-500">Kode</div>
            <div class="font-mono">{{ $item->code }}</div>
        </div>
        <div>
            <div class="text-xs text-gray-500">Kategori</div>
            <div>
                @if ($item->category)
                    {{ $item->category->name }}
                @else — @endif
            </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <div class="text-xs text-gray-500">Satuan</div>
                <div>{{ $item->unit }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500">Lokasi</div>
                <div>{{ $item->location ?: '-' }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500">Stok Saat Ini</div>
                <div class="font-bold text-lg {{ $item->is_low_stock ? 'text-red-600' : 'text-emerald-600' }}">{{ $item->stock_current }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500">Minimum</div>
                <div class="text-gray-600">{{ $item->stock_minimum }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500">Harga Beli</div>
                <div>Rp {{ number_format($item->cost_price, 0, ',', '.') }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500">Harga Jual</div>
                <div>Rp {{ number_format($item->sell_price, 0, ',', '.') }}</div>
            </div>
        </div>
        @if ($item->description)
            <div>
                <div class="text-xs text-gray-500">Deskripsi</div>
                <div class="whitespace-pre-line text-gray-700">{{ $item->description }}</div>
            </div>
        @endif
        <div>
            <div class="text-xs text-gray-500">Status</div>
            @if ($item->is_active)
                <span class="inline-block px-2 py-0.5 text-xs rounded bg-emerald-100 text-emerald-700">Aktif</span>
            @else
                <span class="inline-block px-2 py-0.5 text-xs rounded bg-gray-100 text-gray-500">Nonaktif</span>
            @endif
        </div>
    </div>

    {{-- SN list (ONT) + Transaksi --}}
    <div class="md:col-span-2 space-y-5">
        @if ($isOnt)
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
                <div class="px-5 py-3">
                    <h3 class="font-semibold">Daftar Serial Number di Gudang</h3>
                    <p class="text-xs text-gray-500 mt-0.5">
                        @if (request('sn_q'))
                            {{ $snPaged->total() }} SN cocok dengan pencarian (dari {{ $snTotalInStock }} tersedia, total {{ $snTotalRegistered }} terdaftar).
                        @else
                            {{ $snTotalInStock }} SN tersedia di gudang (dari total {{ $snTotalRegistered }} terdaftar).
                        @endif
                    </p>
                </div>
                <form method="GET" class="p-3 bg-gray-50 flex gap-2 flex-wrap">
                    @foreach (request()->except(['sn_q','sn_page']) as $k => $v)
                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                    @endforeach
                    <input type="text" name="sn_q" value="{{ request('sn_q') }}" placeholder="Cari SN / lokasi…"
                           class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm flex-1 min-w-[180px]">
                    <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800"><i class="fas fa-search"></i></button>
                    @if (request('sn_q'))
                        <a href="{{ url()->current() . '?' . http_build_query(array_merge(request()->except(['sn_q','sn_page']))) }}"
                           class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-100">Reset</a>
                    @endif
                </form>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs whitespace-nowrap">
                        <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                            <tr>
                                <th class="text-left px-3 py-1 w-10">#</th>
                                <th class="text-left px-3 py-1">SN</th>
                                <th class="text-left px-3 py-1">Lokasi</th>
                                <th class="text-left px-3 py-1">Ref Masuk</th>
                                <th class="text-left px-3 py-1">Tanggal Masuk</th>
                            </tr>
                        </thead>
                        <tbody class="">
                            @forelse ($snPaged as $sn => $state)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-3 py-1 text-xs text-gray-400">{{ ($snPaged->firstItem() ?? 0) + $loop->index }}</td>
                                    <td class="px-3 py-1 font-mono text-xs">{{ $sn }}</td>
                                    <td class="px-3 py-1">{{ $state['holder_name'] }}</td>
                                    <td class="px-3 py-1 font-mono text-xs text-gray-500">{{ $state['last_trx']->reference_number }}</td>
                                    <td class="px-3 py-1 text-xs text-gray-500">{{ $state['last_trx']->created_at->format('d M Y H:i') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center py-8 text-gray-400">Tidak ada SN yang tersedia di gudang saat ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-3 py-3 border-t border-gray-100 flex flex-col md:flex-row items-start md:items-center justify-between gap-2">
                    <div class="text-xs text-gray-500">
                        Menampilkan <b>{{ $snPaged->firstItem() ?? 0 }}</b>–<b>{{ $snPaged->lastItem() ?? 0 }}</b> dari <b>{{ $snPaged->total() }}</b> SN
                        · Halaman {{ $snPaged->currentPage() }} / {{ max(1, $snPaged->lastPage()) }}
                    </div>
                    <div>{{ $snPaged->onEachSide(1)->links() }}</div>
                </div>
            </div>
        @endif

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3">
                <h3 class="font-semibold">Riwayat Transaksi</h3>
                <p class="text-xs text-gray-500 mt-0.5">{{ $recentTrx->total() }} transaksi ditemukan.</p>
            </div>
            <form method="GET" class="p-3 bg-gray-50 grid grid-cols-1 md:grid-cols-6 gap-2">
                @foreach (request()->except(['trx_q','trx_type','trx_from','trx_to','trx_page']) as $k => $v)
                    <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                @endforeach
                <input type="text" name="trx_q" value="{{ request('trx_q') }}" placeholder="Cari ref / SN / catatan…"
                       class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm md:col-span-2">
                <select name="trx_type" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                    <option value="">— Semua Tipe —</option>
                    <option value="in"         @selected(request('trx_type')==='in')>Masuk</option>
                    <option value="out"        @selected(request('trx_type')==='out')>Keluar</option>
                    <option value="adjustment" @selected(request('trx_type')==='adjustment')>Penyesuaian</option>
                    <option value="damaged"    @selected(request('trx_type')==='damaged')>Rusak</option>
                    <option value="check"      @selected(request('trx_type')==='check')>Perlu Cek</option>
                </select>
                <input type="date" name="trx_from" value="{{ request('trx_from') }}"
                       class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm" title="Dari">
                <input type="date" name="trx_to" value="{{ request('trx_to') }}"
                       class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm" title="Sampai">
                <div class="flex gap-2">
                    <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800 flex-1"><i class="fas fa-filter"></i></button>
                    @if (request()->hasAny(['trx_q','trx_type','trx_from','trx_to']))
                        <a href="{{ url()->current() . '?' . http_build_query(request()->except(['trx_q','trx_type','trx_from','trx_to','trx_page'])) }}"
                           class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-100">Reset</a>
                    @endif
                </div>
            </form>
            <div class="overflow-x-auto">
                <table class="w-full text-xs whitespace-nowrap">
                    <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                        <tr>
                            <th class="text-left px-3 py-1">Tanggal</th>
                            <th class="text-left px-3 py-1">Ref</th>
                            <th class="text-left px-3 py-1">Tipe</th>
                            <th class="text-right px-3 py-1">Qty</th>
                            <th class="text-right px-3 py-1">Stok → Stok</th>
                            <th class="text-left px-3 py-1">Alasan</th>
                            <th class="text-left px-3 py-1">Oleh</th>
                        </tr>
                    </thead>
                    <tbody class="">
                        @forelse ($recentTrx as $trx)
                            @php
                                $typeColor = match($trx->type) {
                                    'in'         => 'bg-emerald-100 text-emerald-700',
                                    'out'        => 'bg-red-100 text-red-700',
                                    'adjustment' => 'bg-blue-100 text-blue-700',
                                    'damaged'    => 'bg-red-100 text-red-700',
                                    'check'      => 'bg-amber-100 text-amber-700',
                                    default      => 'bg-gray-100 text-gray-600',
                                };
                            @endphp
                            <tr>
                                <td class="px-3 py-1 text-xs text-gray-500">{{ $trx->created_at->format('d M Y H:i') }}</td>
                                <td class="px-3 py-1 font-mono text-xs">{{ $trx->reference_number }}</td>
                                <td class="px-3 py-1"><span class="inline-block px-2 py-0.5 text-xs rounded {{ $typeColor }}">{{ strtoupper($trx->type) }}</span></td>
                                <td class="px-3 py-1 text-right font-semibold">{{ $trx->quantity }}</td>
                                <td class="px-3 py-1 text-right text-xs text-gray-500">{{ $trx->stock_before }} → {{ $trx->stock_after }}</td>
                                <td class="px-3 py-1 text-xs">{{ $trx->reason ?: '-' }}</td>
                                <td class="px-3 py-1 text-xs text-gray-500">{{ $trx->creator?->name ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center py-6 text-gray-400">Belum ada transaksi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-3 py-3 border-t border-gray-100 flex flex-col md:flex-row items-start md:items-center justify-between gap-2">
                <div class="text-xs text-gray-500">
                    Menampilkan <b>{{ $recentTrx->firstItem() ?? 0 }}</b>–<b>{{ $recentTrx->lastItem() ?? 0 }}</b> dari <b>{{ $recentTrx->total() }}</b> transaksi
                    · Halaman {{ $recentTrx->currentPage() }} / {{ max(1, $recentTrx->lastPage()) }}
                </div>
                <div>{{ $recentTrx->onEachSide(1)->links() }}</div>
            </div>
        </div>
    </div>
</div>
@endsection

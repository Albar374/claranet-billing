@extends('layouts.reseller-portal')
@section('title', $item->name)
@section('header', 'Gudang — Detail Barang')

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <a href="{{ route('reseller.gudang.barang') }}" class="text-sm text-blue-600 hover:underline"><i class="fas fa-arrow-left mr-1"></i> Kembali</a>
            <h1 class="text-2xl font-bold text-gray-800 mt-1">{{ $item->name }}</h1>
            <p class="text-gray-500 text-sm font-mono">{{ $item->code }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <button type="button" onclick="document.getElementById('modal-adjust').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-purple-600 text-white text-sm font-medium rounded-xl hover:bg-purple-700">
                <i class="fas fa-sliders"></i> Sesuaikan Stok
            </button>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">

        {{-- Info Barang --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-3 text-sm">
            <h3 class="font-semibold text-gray-800 border-b border-gray-100 pb-2"><i class="fas fa-box text-blue-500 mr-2"></i>Info Barang</h3>
            <div class="flex justify-between"><span class="text-gray-500">Kode</span><span class="font-mono text-gray-700">{{ $item->code }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">Kategori</span><span class="text-gray-700">{{ $item->category?->name ?? '—' }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">Satuan</span><span class="text-gray-700">{{ $item->unit }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">Lokasi</span><span class="text-gray-700">{{ $item->location ?: '—' }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">Harga Beli</span><span class="text-gray-700">Rp {{ number_format($item->cost_price, 0, ',', '.') }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">Harga Jual</span><span class="text-gray-700">Rp {{ number_format($item->sell_price, 0, ',', '.') }}</span></div>
            @if($item->description)<div class="pt-2 border-t border-gray-100 text-gray-500 text-xs">{{ $item->description }}</div>@endif
        </div>

        {{-- Stok --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-col items-center justify-center text-center">
            @php $low = $item->stock_current <= $item->stock_minimum; @endphp
            <div class="w-20 h-20 rounded-full {{ $low ? 'bg-orange-100' : 'bg-blue-100' }} flex items-center justify-center mb-3">
                <span class="text-3xl font-extrabold {{ $low ? 'text-orange-700' : 'text-blue-700' }}">{{ $item->stock_current }}</span>
            </div>
            <p class="text-sm font-semibold text-gray-700">Stok Gudang</p>
            <p class="text-xs text-gray-400 mt-1">{{ $item->unit }} · Min {{ $item->stock_minimum }}</p>
            @if($low)<span class="mt-2 inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-orange-100 text-orange-700 text-xs font-semibold"><i class="fas fa-triangle-exclamation text-[10px]"></i> Stok Menipis</span>@endif
        </div>

        {{-- Stok Teknisi --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-2">
            <h3 class="font-semibold text-gray-800 text-sm border-b border-gray-100 pb-2"><i class="fas fa-screwdriver-wrench text-purple-500 mr-2"></i>Dipegang Teknisi</h3>
            @if($holdings->isEmpty())
            <p class="text-sm text-gray-400 text-center py-4">Tidak ada stok di teknisi.</p>
            @else
            @foreach($holdings as $h)
            <div class="flex items-center justify-between text-sm">
                <span class="text-gray-700">{{ $h->user?->name ?? '—' }}</span>
                <span class="font-bold text-purple-700">{{ $h->qty }} {{ $item->unit }}</span>
            </div>
            @endforeach
            @endif
        </div>

    </div>

    {{-- Riwayat Pergerakan --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-clock-rotate-left text-indigo-500 mr-2"></i>Riwayat Pergerakan</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase tracking-wide">
                    <tr>
                        <th class="px-4 py-3 text-left">No. Ref</th>
                        <th class="px-4 py-3 text-left">Tipe</th>
                        <th class="px-4 py-3 text-center">Qty</th>
                        <th class="px-4 py-3 text-center">Sebelum</th>
                        <th class="px-4 py-3 text-center">Sesudah</th>
                        <th class="px-4 py-3 text-left">Keterangan</th>
                        <th class="px-4 py-3 text-left">Tanggal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($movements as $trx)
                    @php
                        $tcls = match($trx->type) {
                            'in'         => 'bg-emerald-100 text-emerald-700',
                            'out'        => 'bg-blue-100 text-blue-700',
                            'adjustment' => 'bg-purple-100 text-purple-700',
                            'damaged'    => 'bg-red-100 text-red-700',
                            default      => 'bg-gray-100 text-gray-600',
                        };
                        $tlabel = match($trx->type) {
                            'in'         => 'Masuk',
                            'out'        => 'Keluar',
                            'adjustment' => 'Adj.',
                            'damaged'    => 'Rusak',
                            default      => ucfirst($trx->type),
                        };
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5 font-mono text-xs text-blue-700">{{ $trx->reference_number }}</td>
                        <td class="px-4 py-2.5"><span class="inline-flex px-2 py-0.5 rounded text-xs font-semibold {{ $tcls }}">{{ $tlabel }}</span></td>
                        <td class="px-4 py-2.5 text-center font-bold {{ $trx->type === 'in' ? 'text-emerald-600' : 'text-gray-700' }}">
                            {{ $trx->type === 'in' ? '+' : '' }}{{ $trx->quantity }}
                        </td>
                        <td class="px-4 py-2.5 text-center text-gray-500">{{ $trx->stock_before }}</td>
                        <td class="px-4 py-2.5 text-center font-semibold text-gray-800">{{ $trx->stock_after }}</td>
                        <td class="px-4 py-2.5 text-gray-500 text-xs max-w-[200px] truncate">{{ $trx->reason }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-500">{{ $trx->created_at->format('d M Y H:i') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400 text-sm">Belum ada riwayat pergerakan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($movements->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $movements->links() }}</div>
        @endif
    </div>

</div>

{{-- Modal Sesuaikan Stok --}}
<div id="modal-adjust" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm p-6">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-sliders text-purple-500 mr-2"></i>Sesuaikan Stok</h3>
            <button type="button" onclick="document.getElementById('modal-adjust').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('reseller.gudang.barang.adjust', $item) }}" class="space-y-3">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tipe</label>
                <select name="type" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="in">Masuk (stok tambah)</option>
                    <option value="out">Keluar (stok kurang)</option>
                    <option value="adjustment">Penyesuaian (set stok ke jumlah ini)</option>
                    <option value="damaged">Rusak/Hilang</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jumlah <span class="text-red-500">*</span></label>
                <input type="number" name="quantity" min="1" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Keterangan <span class="text-red-500">*</span></label>
                <input type="text" name="reason" required maxlength="255" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Serial Number (opsional)</label>
                <input type="text" name="sn" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-adjust').classList.add('hidden')" class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-purple-600 text-white rounded-xl text-sm hover:bg-purple-700"><i class="fas fa-check mr-1"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>
@endsection

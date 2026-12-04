{{-- ASET TETAP & PENYUSUTAN: penyusutan aset di POP/area ini untuk periode Laba (baca-saja; tidak mengubah perhitungan Laba).
     Dipanggil dari features/profit/show.blade.php: ['dimension' => ..., 'entityId' => ..., 'period' => 'YYYY-MM']. --}}
@php
    $faData = null;
    try {
        if (\App\Support\Features\FixedAsset\FixedAsset::enabled()
            && isset(\App\Support\Features\FixedAsset\FixedAsset::PROFIT_DIMENSIONS[$dimension ?? ''])
            && (int) ($entityId ?? 0) > 0) {
            $faData = \App\Support\Features\FixedAsset\FixedAsset::forProfitEntity($dimension, (int) $entityId, (string) $period);
        }
    } catch (\Throwable) {
        $faData = null;
    }
@endphp
@if($faData && $faData['assets'])
<div class="bg-white rounded-xl shadow-sm border border-gray-100">
    <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-semibold text-gray-800"><i class="fas fa-boxes-stacked text-blue-500 mr-1"></i> Penyusutan Aset Tetap · {{ \App\Support\Features\FixedAsset\FixedAsset::periodLabel($period) }}</h2>
        <div class="text-sm text-gray-600">
            Total <b class="text-orange-600">{{ \App\Support\Features\FixedAsset\FixedAsset::rp($faData['total']) }}</b>
            · nilai buku {{ \App\Support\Features\FixedAsset\FixedAsset::rp($faData['book_value']) }}
        </div>
    </div>
    <p class="px-5 pt-2 text-xs text-gray-400">Informasi saja — belum termasuk dalam Total Biaya &amp; Laba di atas.</p>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500"><tr><th class="px-4 py-2 text-left">Aset</th><th class="px-4 py-2 text-left">Kategori</th><th class="px-4 py-2 text-right">Penyusutan</th><th class="px-4 py-2 text-right">Nilai Buku</th></tr></thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($faData['assets'] as $x)
                <tr>
                    <td class="px-4 py-2">@if(Route::has('fixed-assets.show'))<a href="{{ route('fixed-assets.show', $x['asset']->id) }}" class="text-blue-600 hover:underline">{{ $x['asset']->code }}</a>@else{{ $x['asset']->code }}@endif <span class="text-xs text-gray-500">{{ $x['asset']->name }}</span></td>
                    <td class="px-4 py-2">{{ $x['asset']->categoryLabel() }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ \App\Support\Features\FixedAsset\FixedAsset::rp($x['amount']) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ \App\Support\Features\FixedAsset\FixedAsset::rp($x['book_value']) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

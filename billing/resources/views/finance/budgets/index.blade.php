@extends('layouts.app')

@section('title', 'Anggaran')

@section('content')
<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Anggaran</h1>
            <p class="text-sm text-gray-500 mt-1">Anggaran vs realisasi pengeluaran per kategori — {{ $periodLabel }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" class="flex items-center gap-2">
                <input type="month" name="month" value="{{ $period }}" onchange="this.form.submit()" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </form>
            @if($canEdit)
            <form method="POST" action="{{ route('finance.budgets.copy') }}"
                  onsubmit="return confirm('Salin anggaran {{ $prevLabel }} ke {{ $periodLabel }}? Kategori yang sudah punya anggaran tidak ditimpa.')">
                @csrf
                <input type="hidden" name="period" value="{{ $period }}">
                <button class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white disabled:opacity-50" style="background:#1d4ed8"
                        @disabled($prevCount === 0) title="{{ $prevCount === 0 ? 'Belum ada anggaran di ' . $prevLabel : $prevCount . ' anggaran di ' . $prevLabel }}">
                    <i class="fas fa-copy"></i> Salin dari bulan lalu
                </button>
            </form>
            @endif
        </div>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    {{-- Ringkasan --}}
    @php
        $totalRemaining = $totalBudget - $totalRealized;
        $barTotal = min(100, (float) ($totalPercent ?? 0));
    @endphp
    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Total Anggaran</p>
            <p class="text-xl font-bold text-blue-700">{{ format_currency($totalBudget) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Total Realisasi</p>
            <p class="text-xl font-bold text-red-600">{{ format_currency($totalRealized) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Sisa Anggaran</p>
            <p class="text-xl font-bold {{ $totalRemaining >= 0 ? 'text-green-600' : 'text-red-600' }}">{{ format_currency($totalRemaining) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Pemakaian (kategori beranggaran)</p>
            <p class="text-xl font-bold {{ ($totalPercent ?? 0) > 100 ? 'text-red-600' : 'text-gray-800' }}">{{ $totalPercent !== null ? number_format($totalPercent, 1, ',', '.') . '%' : '-' }}</p>
            <div class="mt-2 h-2 rounded-full bg-gray-100 overflow-hidden">
                <div class="h-2 rounded-full {{ ($totalPercent ?? 0) > 100 ? 'bg-red-500' : (($totalPercent ?? 0) >= 80 ? 'bg-amber-500' : 'bg-green-500') }}" style="width: {{ $barTotal }}%"></div>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Kategori</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Anggaran</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Realisasi</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Sisa</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase w-56">Pemakaian</th>
                        @if($canEdit)<th class="px-4 py-2"></th>@endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($rows as $r)
                    @php
                        $over = $r->percent !== null && $r->percent > 100;
                        $bar  = $r->percent !== null ? min(100, $r->percent) : 0;
                        $barColor = $over ? 'bg-red-500' : (($r->percent ?? 0) >= 80 ? 'bg-amber-500' : 'bg-green-500');
                    @endphp
                    <tr class="hover:bg-gray-50 align-top" x-data="{ edit: false }">
                        <td class="px-4 py-3 text-sm text-gray-700">
                            {{ $r->name }}
                            @unless($r->is_active)<span class="ml-1 text-[10px] text-gray-400">(nonaktif)</span>@endunless
                            @if($r->budget_notes)<p class="text-xs text-gray-400 mt-0.5">{{ $r->budget_notes }}</p>@endif
                        </td>
                        <td class="px-4 py-3 text-sm text-right">
                            <template x-if="!edit">
                                <span class="{{ $r->budget !== null ? 'font-medium text-gray-800' : 'text-gray-400' }}">{{ $r->budget !== null ? format_currency($r->budget) : 'Belum diatur' }}</span>
                            </template>
                            @if($canEdit)
                            <template x-if="edit">
                                <form method="POST" action="{{ route('finance.budgets.store') }}" class="flex flex-col items-end gap-1">
                                    @csrf
                                    <input type="hidden" name="category_id" value="{{ $r->id }}">
                                    <input type="hidden" name="period" value="{{ $period }}">
                                    <input type="number" name="amount" min="0" step="1000" value="{{ $r->budget !== null ? (int) $r->budget : '' }}" placeholder="Jumlah (0 = hapus)" class="w-40 border border-gray-300 rounded-lg px-2 py-1 text-sm text-right" x-init="$el.focus()">
                                    <input type="text" name="notes" maxlength="255" value="{{ $r->budget_notes }}" placeholder="Catatan (opsional)" class="w-40 border border-gray-300 rounded-lg px-2 py-1 text-xs">
                                    <div class="flex gap-1">
                                        <button type="button" @click="edit=false" class="px-2 py-1 rounded-lg text-xs border border-gray-300 text-gray-600">Batal</button>
                                        <button type="submit" class="px-2 py-1 rounded-lg text-xs text-white" style="background:#1d4ed8">Simpan</button>
                                    </div>
                                </form>
                            </template>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-sm text-right text-red-600">
                            <a href="{{ route('finance.transactions.index', ['type' => 'expense', 'category_id' => $r->id, 'from' => $period . '-01', 'to' => \App\Models\FinanceBudget::periodRange($period)[1]]) }}" class="hover:underline">{{ format_currency($r->realized) }}</a>
                        </td>
                        <td class="px-4 py-3 text-sm text-right {{ $r->remaining !== null && $r->remaining < 0 ? 'text-red-600 font-semibold' : 'text-gray-700' }}">
                            {{ $r->remaining !== null ? format_currency($r->remaining) : '-' }}
                        </td>
                        <td class="px-4 py-3 text-sm">
                            @if($r->percent !== null)
                            <div class="flex items-center gap-2">
                                <div class="flex-1 h-2 rounded-full bg-gray-100 overflow-hidden">
                                    <div class="h-2 rounded-full {{ $barColor }}" style="width: {{ $bar }}%"></div>
                                </div>
                                <span class="w-14 text-right text-xs {{ $over ? 'text-red-600 font-semibold' : 'text-gray-600' }}">{{ number_format($r->percent, 1, ',', '.') }}%</span>
                            </div>
                            @else
                            <span class="text-xs text-gray-400">{{ $r->realized > 0 ? 'Tanpa anggaran' : '-' }}</span>
                            @endif
                        </td>
                        @if($canEdit)
                        <td class="px-4 py-3 text-right">
                            <button type="button" x-show="!edit" @click="edit=true" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Atur anggaran"><i class="fas fa-pen text-xs"></i></button>
                        </td>
                        @endif
                    </tr>
                    @empty
                    <tr><td colspan="{{ $canEdit ? 6 : 5 }}" class="px-4 py-8 text-center text-sm text-gray-400">Belum ada kategori pengeluaran. Tambahkan di menu Kategori Keuangan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($uncategorized > 0)
    <p class="text-xs text-gray-500"><i class="fas fa-circle-info"></i> Pengeluaran tanpa kategori pada periode ini: <span class="font-semibold text-red-600">{{ format_currency($uncategorized) }}</span> (tidak masuk perhitungan anggaran).</p>
    @endif
</div>
@endsection

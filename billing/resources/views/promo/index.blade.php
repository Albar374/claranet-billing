@extends('layouts.app')
@section('title', 'Kode Promo')
@section('breadcrumb')
<span class="text-gray-400">Pelanggan</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Kode Promo</span>
@endsection

@section('content')
<div class="space-y-5">
    @include('promo._nav', ['showCreate' => $canEdit])

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        @foreach([
            ['Kupon aktif', number_format($stats['active']), 'fa-ticket text-blue-500'],
            ['Kupon terpakai', number_format($stats['used']), 'fa-receipt text-green-500'],
            ['Potongan invoice', 'Rp ' . number_format($stats['discount'], 0, ',', '.'), 'fa-money-bill-wave text-amber-500'],
            ['Referral', number_format($stats['referral']), 'fa-user-group text-purple-500'],
            ['Pendaftaran menunggu', number_format($stats['pending_signups']), 'fa-hourglass-half text-gray-500'],
        ] as [$lbl, $val, $ic])
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="flex items-center gap-2 text-xs text-gray-500"><i class="fas {{ $ic }}"></i>{{ $lbl }}</div>
            <div class="text-lg font-bold text-gray-800 mt-1">{{ $val }}</div>
        </div>
        @endforeach
    </div>

    @if($canEdit)
        @include('promo._apply_form')
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="p-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <h3 class="font-semibold text-gray-800">Daftar Kode Promo</h3>
            <div class="flex flex-wrap items-center gap-2">
            <form method="GET" class="flex gap-2">
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari kode / nama…" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                <button class="px-3 py-2 bg-gray-100 hover:bg-gray-200 rounded-lg text-sm"><i class="fas fa-search"></i></button>
            </form>
            @if($canEdit)
            @if(\Illuminate\Support\Facades\Route::has('settings.import'))
            <a href="{{ route('settings.import') }}#form-imp-kupon-promo" title="Impor / ekspor kode promo lewat Pengaturan › Import Data"
               class="inline-flex items-center gap-1 px-3 py-2 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 rounded-lg text-sm"><i class="fas fa-file-import"></i> Impor</a>
            @endif
            @endif
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Kode</th>
                        <th class="px-4 py-3 text-left">Potongan</th>
                        <th class="px-4 py-3 text-left">Berlaku</th>
                        <th class="px-4 py-3 text-left">Syarat</th>
                        <th class="px-4 py-3 text-center">Terpakai</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                @forelse($coupons as $c)
                    @php
                        $st = $c->statusLabel();
                        $stCls = ['aktif' => 'bg-green-100 text-green-700', 'terjadwal' => 'bg-blue-100 text-blue-700', 'habis' => 'bg-amber-100 text-amber-700', 'kadaluarsa' => 'bg-gray-100 text-gray-600', 'nonaktif' => 'bg-red-100 text-red-700'][$st] ?? 'bg-gray-100 text-gray-600';
                        $pk = collect($c->package_ids ?? [])->map(fn ($id) => $packages[$id]->name ?? ('#' . $id));
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <div class="font-mono font-bold text-gray-800">{{ $c->code }}</div>
                            <div class="text-xs text-gray-500">{{ $c->name }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-gray-700">{{ $c->valueLabel() }}</div>
                            <div class="text-xs text-gray-500">{{ $c->months }} bulan tagihan</div>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600 whitespace-nowrap">
                            {{ $c->valid_from?->isoFormat('D MMM YY') ?? '—' }} s/d {{ $c->valid_until?->isoFormat('D MMM YY') ?? '∞' }}
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600 space-y-0.5">
                            @if($c->new_customer_only)<div><i class="fas fa-user-plus text-blue-400 mr-1"></i>Pelanggan baru</div>@endif
                            <div><i class="fas fa-box text-gray-400 mr-1"></i>{{ $pk->isEmpty() ? 'Semua paket' : $pk->implode(', ') }}</div>
                            <div><i class="fas fa-user text-gray-400 mr-1"></i>Maks {{ $c->quota_per_customer }}x / pelanggan</div>
                        </td>
                        <td class="px-4 py-3 text-center whitespace-nowrap">
                            <a href="{{ route('promo.usages', ['coupon' => $c->id]) }}" class="font-semibold text-blue-600 hover:underline">{{ $c->used_count }}</a>
                            <span class="text-gray-400">/ {{ $c->quota_total ?? '∞' }}</span>
                        </td>
                        <td class="px-4 py-3 text-center"><span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $stCls }}">{{ ucfirst($st) }}</span></td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($canEdit)
                            <a href="{{ route('promo.edit', $c) }}" class="inline-flex items-center px-2.5 py-1.5 text-xs bg-gray-100 hover:bg-gray-200 rounded-lg" title="Edit"><i class="fas fa-pen"></i></a>
                            <form method="POST" action="{{ route('promo.destroy', $c) }}" class="inline" onsubmit="return confirm('Hapus / nonaktifkan kode {{ $c->code }}?')">
                                @csrf @method('DELETE')
                                <button class="inline-flex items-center px-2.5 py-1.5 text-xs bg-red-50 text-red-600 hover:bg-red-100 rounded-lg" title="Hapus"><i class="fas fa-trash"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-12 text-center text-gray-500">
                        <i class="fas fa-ticket text-3xl text-gray-300 mb-2 block"></i>Belum ada kode promo.
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($coupons->hasPages())<div class="p-4 border-t border-gray-100">{{ $coupons->links() }}</div>@endif
    </div>
</div>
@endsection

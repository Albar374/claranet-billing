@extends('layouts.app')
@section('title', 'Batch ' . $batch->code)
@section('breadcrumb')
<a href="{{ route('vouchers.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-wifi mr-1"></i> Voucher Hotspot</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">{{ $batch->code }}</span>
@endsection

@section('content')
@php
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $p = $batch->profile;
    [$plbl, $pcls] = $batch->pushLabel();
@endphp
<div class="space-y-4" x-data="{ sel: [], sell: false, all(e) { this.sel = e.target.checked ? [...document.querySelectorAll('[data-vid]')].map(x => x.dataset.vid) : [] } }">
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800 font-mono">{{ $batch->code }}</h1>
            <p class="text-gray-500 text-sm mt-1">
                {{ $p?->name }} · Router: <b>{{ $p?->device?->name ?? 'belum dipilih' }}</b> · user-profile <code>{{ $p?->hotspot_profile }}</code>
                @if($batch->reseller) · <span class="text-purple-700"><i class="fas fa-handshake"></i> {{ $batch->reseller->name }}</span>@endif
            </p>
            <p class="text-xs text-gray-400 mt-1">Dibuat {{ $batch->created_at?->format('d/m/Y H:i') }} oleh {{ $batch->creator?->name ?? '-' }}
                @if($batch->synced_at) · Sync terakhir {{ $batch->synced_at->format('d/m/Y H:i') }}@endif</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <span class="text-xs px-2 py-1 rounded-full {{ $pcls }}"><i class="fas fa-server mr-1"></i>{{ $plbl }}</span>
            @if($canEdit)
            <form method="POST" action="{{ route('vouchers.batches.push', $batch) }}" onsubmit="return confirm('Kirim voucher yang belum ada ke router {{ $p?->device?->name }}?')">
                @csrf
                <button class="px-3 py-2 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700"><i class="fas fa-paper-plane mr-1"></i> Kirim ke Router</button>
            </form>
            <form method="POST" action="{{ route('vouchers.batches.sync', $batch) }}">
                @csrf
                <button class="px-3 py-2 rounded-lg border border-gray-300 bg-white text-sm hover:bg-gray-50"><i class="fas fa-rotate mr-1"></i> Sync Status</button>
            </form>
            @endif
            <a href="{{ route('vouchers.print', ['batch' => $batch->id, 'layout' => 'a4']) }}" target="_blank" class="px-3 py-2 rounded-lg border border-gray-300 bg-white text-sm hover:bg-gray-50"><i class="fas fa-print mr-1"></i> Cetak A4</a>
            <a href="{{ route('vouchers.print', ['batch' => $batch->id, 'layout' => 'thermal']) }}" target="_blank" class="px-3 py-2 rounded-lg border border-gray-300 bg-white text-sm hover:bg-gray-50"><i class="fas fa-receipt mr-1"></i> Thermal 58mm</a>
            @if($canEdit && $canDelete)
            <form method="POST" action="{{ route('vouchers.batches.destroy', $batch) }}" onsubmit="return confirm('Hapus batch ini beserta semua kodenya?')">
                @csrf @method('DELETE')
                <button class="px-3 py-2 rounded-lg border border-red-200 text-red-600 text-sm hover:bg-red-50"><i class="fas fa-trash"></i></button>
            </form>
            @endif
        </div>
    </div>

    @if($batch->push_message)
    <div class="rounded-lg bg-gray-50 border border-gray-200 text-gray-600 text-xs px-4 py-2"><i class="fas fa-circle-info mr-1"></i> Kirim terakhir: {{ $batch->push_message }}</div>
    @endif
    @if($errors->any())
    <div class="rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="flex flex-wrap gap-2">
        <a href="{{ route('vouchers.batches.show', $batch) }}" class="text-xs px-3 py-1 rounded-full border {{ request('status') ? 'border-gray-200 text-gray-500' : 'border-blue-300 bg-blue-50 text-blue-700' }}">Semua {{ array_sum($counts) }}</a>
        @foreach(\App\Models\HotspotVoucher::STATUSES as $k => [$lbl, $cls])
        <a href="{{ route('vouchers.batches.show', [$batch, 'status' => $k]) }}" class="text-xs px-3 py-1 rounded-full {{ $cls }} {{ request('status') === $k ? 'ring-2 ring-offset-1 ring-blue-400' : '' }}">{{ $lbl }} {{ $counts[$k] ?? 0 }}</a>
        @endforeach
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between gap-2 flex-wrap">
            <h2 class="text-sm font-semibold text-gray-700">Kode Voucher</h2>
            <div class="flex items-center gap-2 text-sm" x-show="sel.length" x-cloak>
                <span class="text-gray-500"><b x-text="sel.length"></b> dipilih</span>
                <a :href="'{{ route('vouchers.print') }}?ids=' + sel.join(',')" target="_blank" class="px-3 py-1.5 rounded-lg border border-gray-300 hover:bg-gray-50"><i class="fas fa-print mr-1"></i> Cetak</a>
                @if($canEdit && !$batch->reseller_id)
                <button type="button" @click="sell = true" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white hover:bg-emerald-700"><i class="fas fa-cash-register mr-1"></i> Jual</button>
                @endif
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-3 py-2 w-8"><input type="checkbox" @change="all($event)"></th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Username</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Password</th>
                        <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Router</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Pemakaian</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Penjualan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($vouchers as $v)
                    @php [$slbl, $scls] = $v->statusLabel(); @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-1.5"><input type="checkbox" data-vid="{{ $v->id }}" value="{{ $v->id }}" x-model="sel"></td>
                        <td class="px-3 py-1.5 font-mono font-semibold">{{ $v->username }}</td>
                        <td class="px-3 py-1.5 font-mono text-gray-600">{{ $v->password }}</td>
                        <td class="px-3 py-1.5 text-center"><span class="text-[11px] px-2 py-0.5 rounded-full {{ $scls }}">{{ $slbl }}</span></td>
                        <td class="px-3 py-1.5 text-center">{!! $v->pushed ? '<i class="fas fa-check text-emerald-600"></i>' : '<i class="fas fa-minus text-gray-300"></i>' !!}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-500">
                            @if($v->uptime_seconds){{ \App\Models\HotspotVoucherProfile::humanSeconds($v->uptime_seconds) }}@endif
                            @if($v->bytes_used) · {{ number_format($v->bytes_used / 1048576, 1, ',', '.') }} MB @endif
                            @if($v->expires_at)<div>s/d {{ $v->expires_at->format('d/m H:i') }}</div>@endif
                        </td>
                        <td class="px-3 py-1.5 text-xs">{{ $v->sale?->sale_number ?? '—' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Tidak ada voucher.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-gray-100">{{ $vouchers->links() }}</div>
    </div>

    @if($canEdit && !$batch->reseller_id)
    <div x-show="sell" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @keydown.escape.window="sell = false">
        <form method="POST" action="{{ route('vouchers.sales.store') }}" @click.outside="sell = false" class="bg-white rounded-xl shadow-xl w-full max-w-md p-5 space-y-3">
            @csrf
            <input type="hidden" name="profile_id" value="{{ $batch->profile_id }}">
            <template x-for="id in sel" :key="id"><input type="hidden" name="voucher_ids[]" :value="id"></template>
            <h3 class="text-lg font-semibold text-gray-800">Jual <span x-text="sel.length"></span> voucher</h3>
            <p class="text-xs text-gray-500">Hanya voucher berstatus <b>Baru</b> yang akan terjual.</p>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Harga satuan</label>
                    <input type="number" name="unit_price" min="0" step="any" value="{{ (float) $p?->price }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Metode</label>
                    <select name="payment_method" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="tunai">Tunai</option><option value="transfer">Transfer</option><option value="qris">QRIS</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <input type="text" name="buyer_name" placeholder="Nama pembeli" maxlength="120" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <input type="text" name="buyer_phone" placeholder="No. HP" maxlength="30" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Catat ke Kas (Finance)</label>
                <select name="account_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="">— Tidak dicatat —</option>
                    @foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
                </select>
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" @click="sell = false" class="px-4 py-2 rounded-lg border border-gray-300 text-sm">Batal</button>
                <button class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm hover:bg-emerald-700">Simpan Penjualan</button>
            </div>
        </form>
    </div>
    @endif
</div>
@endsection

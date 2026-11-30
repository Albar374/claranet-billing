@extends('layouts.app')
@section('title', 'Kontrak ' . $lease->name)
@section('breadcrumb')
<a href="{{ route('poles.leases') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-file-contract mr-1"></i> Sewa Tiang</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">{{ $lease->name }}</span>
@endsection

@use('App\Support\Features\Poles\Poles')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $state = $lease->dueState();
    $nextStart = $lease->next_due_date ?? $lease->start_date;
    $nextEnd = Poles::advanceDue($nextStart, (string) $lease->billing_period)->subDay();
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $lease->name }}</h1>
            <p class="text-gray-500 text-sm mt-1">{{ $lease->lessorLabel() }} · {{ $lease->lessor_name }}{{ $lease->contract_number ? ' · No. ' . $lease->contract_number : '' }}</p>
        </div>
        @if($canManage)
        <div class="flex gap-2">
            <a href="{{ route('poles.leases.edit', $lease->id) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm rounded-xl hover:bg-gray-50"><i class="fas fa-pen"></i> Ubah</a>
            <form method="POST" action="{{ route('poles.leases.destroy', $lease->id) }}">
                @csrf @method('DELETE')
                <button type="submit" data-confirm="Hapus kontrak {{ $lease->name }}? Bila sudah ada pembayaran, kontrak hanya ditandai Dibatalkan." class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-red-200 text-red-600 text-sm rounded-xl hover:bg-red-50"><i class="fas fa-trash"></i> Hapus</button>
            </form>
        </div>
        @endif
    </div>

    @include('features.poles.admin._nav', ['current' => 'leases'])
    @include('features.poles.admin._flash')

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        @foreach([
            ['Status', null],
            ['Jatuh Tempo Berikut', $lease->next_due_date?->format('d/m/Y') ?? '-'],
            ['Tiang Ditagih', number_format($lease->billedPoles()) . ($lease->poles_count ? ' (daftar)' : ' (jumlah)')],
            ['Tagihan ' . $lease->periodLabel(), Poles::rp($lease->periodAmount())],
            ['Harga per Tiang', Poles::rp($lease->price_per_pole)],
        ] as [$label, $val])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            @if($val === null)
            <div class="mt-1">@include('features.poles.admin._state', ['state' => $state])</div>
            @else
            <p class="text-lg font-bold {{ $label === 'Jatuh Tempo Berikut' && $state === 'overdue' ? 'text-red-600' : 'text-gray-800' }}">{{ $val }}</p>
            @endif
        </div>
        @endforeach
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-5 py-3 text-sm text-gray-600 grid grid-cols-1 md:grid-cols-3 gap-2">
        <p><span class="text-gray-400">Masa kontrak:</span> {{ $lease->start_date?->format('d/m/Y') }} – {{ $lease->end_date?->format('d/m/Y') ?? 'tanpa batas' }}</p>
        <p><span class="text-gray-400">Kontak:</span> {{ $lease->lessor_contact ?: '-' }}</p>
        <p><span class="text-gray-400">Dibuat:</span> {{ $lease->created_at?->format('d/m/Y') }}{{ $lease->creator ? ' · ' . $lease->creator->name : '' }}</p>
        @if($lease->notes)<p class="md:col-span-3 whitespace-pre-line"><span class="text-gray-400">Catatan:</span> {{ $lease->notes }}</p>@endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="lg:col-span-2 bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100">
                <h2 class="font-semibold text-gray-800"><i class="fas fa-receipt text-blue-500 mr-1"></i> Riwayat Pembayaran</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="px-4 py-3 text-left">Periode</th>
                            <th class="px-4 py-3 text-right">Nominal</th>
                            <th class="px-4 py-3 text-left">Dibayar</th>
                            <th class="px-4 py-3 text-left">Bukti</th>
                            <th class="px-4 py-3 text-right"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($payments as $p)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">{{ $p->periodLabel() }}</td>
                            <td class="px-4 py-3 text-right font-medium">{{ Poles::rp($p->amount) }}</td>
                            <td class="px-4 py-3 text-gray-600">
                                {{ $p->paid_at?->format('d/m/Y') }} · {{ Poles::PAYMENT_METHODS[$p->method] ?? $p->method }}
                                @if($p->reference)<span class="block text-xs text-gray-500">Ref: {{ $p->reference }}</span>@endif
                                @if($p->finance_transaction_id)<span class="block text-xs text-green-700"><i class="fas fa-book"></i> Tercatat di Transaksi Kas</span>@endif
                                @if($p->creator)<span class="block text-xs text-gray-400">{{ $p->creator->name }}</span>@endif
                            </td>
                            <td class="px-4 py-3">
                                @if($p->proof_path)
                                <a href="{{ route('poles.files.show', ['kind' => 'bukti', 'id' => $p->id]) }}" target="_blank" rel="noopener" class="text-xs text-blue-600 hover:underline"><i class="fas fa-paperclip"></i> Lihat</a>
                                @else
                                <span class="text-xs text-gray-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if($canManage && (int) $p->id === $latestId)
                                <form method="POST" action="{{ route('poles.payments.destroy', $p->id) }}" class="inline">
                                    @csrf @method('DELETE')
                                    <button type="submit" data-confirm="Hapus pembayaran periode {{ $p->periodLabel() }}? Jatuh tempo kembali ke {{ $p->period_start->format('d/m/Y') }}." class="px-2 py-1 text-xs text-red-600 hover:bg-red-50 rounded"><i class="fas fa-trash"></i></button>
                                </form>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">Belum ada pembayaran.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3">{{ $payments->links() }}</div>
        </div>

        <div class="space-y-5">
            @if($canManage && $lease->status !== 'cancelled')
            <form method="POST" action="{{ route('poles.payments.store', $lease->id) }}" enctype="multipart/form-data" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
                @csrf
                <h2 class="font-semibold text-gray-800"><i class="fas fa-money-bill-wave text-green-600 mr-1"></i> Catat Pembayaran</h2>
                <p class="text-xs text-gray-500">Periode <b>{{ $nextStart->format('d/m/Y') }} s/d {{ $nextEnd->format('d/m/Y') }}</b>. Setelah dicatat, jatuh tempo maju ke {{ Poles::advanceDue($nextStart, (string) $lease->billing_period)->format('d/m/Y') }}.</p>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal Bayar</label>
                    <input type="date" name="paid_at" value="{{ old('paid_at', now()->toDateString()) }}" required class="{{ $inp }}">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nominal (Rp)</label>
                    <input type="number" name="amount" value="{{ old('amount', $lease->periodAmount()) }}" min="0" step="any" class="{{ $inp }}">
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Metode</label>
                        <select name="method" class="{{ $inp }} bg-white">
                            @foreach(Poles::PAYMENT_METHODS as $k => $lbl)<option value="{{ $k }}" @selected(old('method', 'transfer') === $k)>{{ $lbl }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Referensi</label>
                        <input type="text" name="reference" value="{{ old('reference') }}" maxlength="120" class="{{ $inp }}">
                    </div>
                </div>
                @if($accounts->isNotEmpty())
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catat ke Transaksi Kas (opsional)</label>
                    <select name="finance_account_id" class="{{ $inp }} bg-white">
                        <option value="">— Tidak dicatat —</option>
                        @foreach($accounts as $a)<option value="{{ $a->id }}" @selected((string) old('finance_account_id', $lease->finance_account_id) === (string) $a->id)>{{ $a->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Kategori Pengeluaran</label>
                    <select name="finance_category_id" class="{{ $inp }} bg-white">
                        <option value="">—</option>
                        @foreach($categories as $c)<option value="{{ $c->id }}" @selected((string) old('finance_category_id', $lease->finance_category_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach
                    </select>
                </div>
                @endif
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Bukti Bayar (jpg/png/pdf, maks 5 MB)</label>
                    <input type="file" name="proof" accept=".jpg,.jpeg,.png,.webp,.pdf" class="text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                    <textarea name="notes" rows="2" maxlength="2000" class="{{ $inp }}">{{ old('notes') }}</textarea>
                </div>
                <button type="submit" class="w-full inline-flex justify-center items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700"><i class="fas fa-check"></i> Simpan Pembayaran</button>
            </form>
            @endif

            <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
                <h2 class="px-5 py-3 border-b border-gray-100 font-semibold text-gray-800 text-sm">Daftar Tiang ({{ $lease->poles->count() }})</h2>
                <div class="divide-y divide-gray-100 max-h-80 overflow-y-auto">
                    @forelse($lease->poles as $pl)
                    <a href="{{ route('poles.poles.show', $pl->id) }}" class="flex justify-between px-5 py-2 text-sm hover:bg-gray-50"><span class="text-blue-600">{{ $pl->code }}</span><span class="text-xs text-gray-500 truncate ml-2">{{ $pl->address }}</span></a>
                    @empty
                    <p class="px-5 py-4 text-sm text-gray-400">Daftar tiang belum diisi — tagihan memakai jumlah {{ number_format((int) $lease->pole_count) }} tiang.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

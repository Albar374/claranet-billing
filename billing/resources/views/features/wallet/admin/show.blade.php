@extends('layouts.app')
@section('title', 'Saldo ' . $customer->name)
@section('breadcrumb')
<a href="{{ route('saldo.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-wallet mr-1"></i> Saldo Pelanggan</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-600">{{ $customer->name }}</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $customer->name }}</h1>
            <p class="text-gray-500 text-sm mt-1">{{ $customer->customer_id }} · {{ $customer->whatsapp }}</p>
        </div>
        <a href="{{ route('saldo.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-100 text-gray-600 text-sm font-medium rounded-xl hover:bg-gray-200">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    @include('features.wallet.admin._tabs')

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        {{-- Kartu saldo + auto-bayar --}}
        <div class="rounded-2xl p-6 text-white" style="background:linear-gradient(90deg,#7c3aed 0%,#2563eb 100%);">
            <p class="text-sm opacity-90">Saldo saat ini</p>
            <p class="text-4xl font-extrabold">Rp {{ number_format((float) $wallet->balance, 0, ',', '.') }}</p>
            <form method="POST" action="{{ route('saldo.autopay.update', $customer->id) }}" class="mt-4 flex items-center justify-between gap-3 rounded-xl px-4 py-3" style="background:rgba(255,255,255,.15);">
                @csrf
                <input type="hidden" name="auto_pay" value="{{ $wallet->auto_pay ? 0 : 1 }}">
                <div class="text-sm">
                    <p class="font-semibold">Auto-bayar tagihan</p>
                    <p class="text-xs opacity-90">{{ $wallet->auto_pay ? 'Aktif' : 'Nonaktif' }}</p>
                </div>
                <button type="submit" class="px-3 py-1.5 bg-white text-purple-700 text-xs font-semibold rounded-lg">
                    {{ $wallet->auto_pay ? 'Matikan' : 'Aktifkan' }}
                </button>
            </form>
        </div>

        {{-- Form top up / penyesuaian --}}
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm p-5" x-data="{ kind: 'topup' }">
            <h3 class="text-sm font-bold text-gray-700 mb-3"><i class="fas fa-plus-circle text-green-500 mr-1"></i> Top Up / Penyesuaian Saldo</h3>
            <form method="POST" action="{{ route('saldo.store', $customer->id) }}" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @csrf
                <div>
                    <label class="text-xs text-gray-500">Jenis</label>
                    <select name="kind" x-model="kind" class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm bg-white">
                        <option value="topup">Top up (kasir/admin)</option>
                        <option value="adjustment_plus">Penyesuaian (+)</option>
                        <option value="adjustment_minus">Penyesuaian (−)</option>
                        <option value="compensation">Kredit kompensasi (+)</option>
                        <option value="refund">Refund ke saldo (+)</option>
                        <option value="withdraw">Penarikan / refund tunai (−)</option>
                    </select>
                </div>
                <div>
                    <label class="text-xs text-gray-500">Nominal (Rp)</label>
                    <input type="number" name="amount" min="1" step="1" required value="{{ old('amount') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm">
                </div>
                <div x-show="kind === 'topup'">
                    <label class="text-xs text-gray-500">Metode</label>
                    <select name="method" class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm bg-white">
                        <option value="cash">Tunai</option>
                        <option value="transfer">Transfer (wajib bukti)</option>
                    </select>
                </div>
                <div>
                    <label class="text-xs text-gray-500">Bukti (jpg/png/pdf, opsional)</label>
                    <input type="file" name="proof" accept=".jpg,.jpeg,.png,.webp,.pdf" class="w-full text-sm">
                </div>
                <div class="sm:col-span-2">
                    <label class="text-xs text-gray-500">Catatan</label>
                    <input type="text" name="note" maxlength="400" value="{{ old('note') }}" class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm">
                </div>
                <div class="sm:col-span-2 flex items-center justify-between gap-3 flex-wrap">
                    <label class="inline-flex items-center gap-2 text-sm text-gray-600" x-show="kind === 'topup'">
                        <input type="hidden" name="notify" value="0">
                        <input type="checkbox" name="notify" value="1" checked class="rounded"> Kirim notifikasi WA ke pelanggan
                    </label>
                    <button type="submit" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"
                            onclick="return confirm('Simpan mutasi saldo ini?')">
                        <i class="fas fa-save"></i> Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Tagihan belum lunas --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100 text-sm font-semibold text-gray-700"><i class="fas fa-file-invoice text-red-500 mr-1"></i> Tagihan Belum Lunas</div>
        <div class="divide-y divide-gray-100">
            @forelse($unpaid as $inv)
            @php $sisa = max(0, (float) $inv->total_amount - (float) $inv->paid_amount); @endphp
            <div class="px-5 py-3 flex items-center justify-between gap-3 flex-wrap text-sm">
                <div>
                    <p class="font-medium text-gray-800">{{ $inv->invoice_number }} <span class="badge-{{ $inv->status }} ml-1">{{ $inv->status }}</span></p>
                    <p class="text-xs text-gray-500">Jatuh tempo {{ optional($inv->due_date)->format('d/m/Y') }} · sisa Rp {{ number_format($sisa, 0, ',', '.') }}</p>
                </div>
                @if((float) $wallet->balance >= $sisa)
                <form method="POST" action="{{ route('saldo.invoice.update', [$customer->id, $inv->id]) }}" onsubmit="return confirm('Bayar {{ $inv->invoice_number }} dari saldo?')">
                    @csrf
                    <button class="px-3 py-1.5 bg-green-600 hover:bg-green-700 text-white text-xs font-semibold rounded-lg"><i class="fas fa-check mr-1"></i> Bayar dari saldo</button>
                </form>
                @else
                <span class="text-xs text-gray-400">Saldo kurang</span>
                @endif
            </div>
            @empty
            <p class="px-5 py-6 text-sm text-gray-400 text-center">Tidak ada tagihan menunggak.</p>
            @endforelse
        </div>
    </div>

    {{-- Mutasi --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100 text-sm font-semibold text-gray-700"><i class="fas fa-right-left text-blue-500 mr-1"></i> Mutasi Saldo</div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Tanggal</th>
                        <th class="px-5 py-3 text-left">Jenis</th>
                        <th class="px-5 py-3 text-left">Keterangan</th>
                        <th class="px-5 py-3 text-right">Nominal</th>
                        <th class="px-5 py-3 text-right">Saldo</th>
                        <th class="px-5 py-3 text-left">Oleh</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($transactions as $tx)
                    <tr>
                        <td class="px-5 py-2.5 text-xs text-gray-500 whitespace-nowrap">{{ $tx->created_at->format('d/m/Y H:i') }}</td>
                        <td class="px-5 py-2.5">{{ $tx->typeLabel() }}</td>
                        <td class="px-5 py-2.5 text-gray-600">
                            {{ $tx->note }}
                            @if($tx->reference)<span class="block text-xs text-gray-400">{{ $tx->reference }}</span>@endif
                            @if($tx->proof_path)<a href="{{ storage_url($tx->proof_path) }}" target="_blank" class="text-xs text-blue-600 hover:underline"><i class="fas fa-paperclip"></i> bukti</a>@endif
                        </td>
                        <td class="px-5 py-2.5 text-right font-semibold whitespace-nowrap {{ (float) $tx->amount >= 0 ? 'text-green-600' : 'text-red-600' }}">
                            {{ (float) $tx->amount >= 0 ? '+' : '−' }}Rp {{ number_format(abs((float) $tx->amount), 0, ',', '.') }}
                        </td>
                        <td class="px-5 py-2.5 text-right whitespace-nowrap">Rp {{ number_format((float) $tx->balance_after, 0, ',', '.') }}</td>
                        <td class="px-5 py-2.5 text-xs text-gray-500">{{ $tx->creator?->name ?? 'Sistem' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-8 text-center text-gray-400">Belum ada mutasi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($transactions->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $transactions->links() }}</div>
        @endif
    </div>

    @if($topups->isNotEmpty())
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100 text-sm font-semibold text-gray-700"><i class="fas fa-globe text-purple-500 mr-1"></i> Top Up Online</div>
        <div class="divide-y divide-gray-100">
            @foreach($topups as $t)
            <div class="px-5 py-2.5 flex items-center justify-between gap-3 text-sm flex-wrap">
                <span class="text-gray-700">{{ $t->order_id }} · Rp {{ number_format((float) $t->amount, 0, ',', '.') }}</span>
                <span class="flex items-center gap-2">
                    <span class="text-xs px-2 py-0.5 rounded-full {{ $t->status === 'paid' ? 'bg-green-100 text-green-700' : ($t->status === 'pending' ? 'bg-yellow-100 text-yellow-700' : 'bg-gray-100 text-gray-500') }}">{{ $t->status }}</span>
                    @if($t->status === 'pending')
                    <form method="POST" action="{{ route('saldo.topup.update', $t->id) }}">@csrf
                        <button class="text-xs text-blue-600 hover:underline">Cek status</button>
                    </form>
                    @endif
                </span>
            </div>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection

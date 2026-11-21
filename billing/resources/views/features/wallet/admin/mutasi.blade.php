@extends('layouts.app')
@section('title', 'Mutasi Saldo')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-wallet mr-1"></i> Saldo Pelanggan / Mutasi</span>
@endsection

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Mutasi Saldo</h1>
        <p class="text-gray-500 text-sm mt-1">Semua pergerakan saldo pelanggan</p>
    </div>

    @include('features.wallet.admin._tabs')

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <form method="GET" class="flex flex-wrap gap-3">
            <div class="flex-1 min-w-[200px]">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari pelanggan / referensi / catatan..."
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <select name="type" class="w-full sm:w-auto px-4 py-2.5 border border-gray-300 rounded-xl text-sm bg-white">
                <option value="">Semua jenis</option>
                @foreach(\App\Models\WalletTransaction::TYPES as $k => $v)
                <option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <input type="month" name="month" value="{{ request('month') }}" class="w-full sm:w-auto px-4 py-2.5 border border-gray-300 rounded-xl text-sm">
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2.5 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700">
                <i class="fas fa-search"></i> Filter
            </button>
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700">
                <i class="fas fa-file-csv"></i> Export CSV
            </a>
        </form>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Tanggal</th>
                        <th class="px-5 py-3 text-left">Pelanggan</th>
                        <th class="px-5 py-3 text-left">Jenis</th>
                        <th class="px-5 py-3 text-left">Keterangan</th>
                        <th class="px-5 py-3 text-right">Nominal</th>
                        <th class="px-5 py-3 text-right">Saldo</th>
                        <th class="px-5 py-3 text-left">Oleh</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($transactions as $tx)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-2.5 text-xs text-gray-500 whitespace-nowrap">{{ $tx->created_at->format('d/m/Y H:i') }}</td>
                        <td class="px-5 py-2.5">
                            @if($tx->customer)
                            <a href="{{ route('saldo.show', $tx->customer_id) }}" class="font-medium text-blue-600 hover:underline">{{ $tx->customer->name }}</a>
                            <span class="block text-xs text-gray-400">{{ $tx->customer->customer_id }}</span>
                            @else
                            <span class="text-gray-400">#{{ $tx->customer_id }}</span>
                            @endif
                        </td>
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
                    <tr><td colspan="7" class="px-5 py-10 text-center text-gray-400">Belum ada mutasi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($transactions->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $transactions->links() }}</div>
        @endif
    </div>
</div>
@endsection

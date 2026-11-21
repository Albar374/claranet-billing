@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Keuangan Vendor')
@section('header', 'Keuangan Vendor')

@php
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $badge = ['pending' => 'bg-yellow-100 text-yellow-800', 'processing' => 'bg-blue-100 text-blue-800', 'completed' => 'bg-green-100 text-green-800', 'rejected' => 'bg-red-100 text-red-700'];
@endphp

@section('content')
<div class="space-y-4">
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 uppercase font-semibold">Total Bagi Hasil</p>
            <p class="text-xl font-bold text-gray-800 mt-1">{{ $rp($profitTotal) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 uppercase font-semibold">Sudah Diajukan / Dicairkan</p>
            <p class="text-xl font-bold text-blue-700 mt-1">{{ $rp($withdrawn) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 uppercase font-semibold">Saldo Tersedia</p>
            <p class="text-xl font-bold text-green-700 mt-1">{{ $rp($available) }}</p>
            @if($over > 0)<p class="text-[11px] text-red-500 mt-0.5">Kelebihan pencairan {{ $rp($over) }}</p>@endif
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        {{-- Ajukan pencairan --}}
        <form method="POST" action="{{ route('teknisi.vendor.withdraw') }}" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3">
            @csrf
            <h2 class="font-semibold text-gray-700"><i class="fas fa-money-bill-transfer text-gray-400 mr-1"></i> Ajukan Pencairan</h2>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jumlah (Rp)</label>
                <input type="number" name="amount" min="1" max="{{ (int) floor($available) }}" step="1" required value="{{ old('amount') }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm" @disabled($available <= 0)>
                @error('amount')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                <p class="text-[11px] text-gray-400 mt-1">Maksimal {{ $rp($available) }}</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                <textarea name="notes" rows="2" maxlength="500" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">{{ old('notes') }}</textarea>
            </div>
            <div class="text-xs text-gray-500">
                Rekening: {{ $vendor->bank_name ?: '—' }} {{ $vendor->bank_account }}@if($vendor->bank_holder) a.n. {{ $vendor->bank_holder }}@endif
            </div>
            <button type="submit" @disabled($available <= 0)
                    class="w-full px-3 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700 disabled:opacity-50">Ajukan</button>
        </form>

        {{-- Pemasukan per bulan --}}
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-4 py-3 border-b border-gray-200"><h2 class="font-semibold text-gray-700">Pemasukan Bagi Hasil (12 bulan terakhir)</h2></div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="text-left px-4 py-1.5">Bulan</th>
                            <th class="text-right px-4 py-1.5">Invoice Lunas</th>
                            <th class="text-right px-4 py-1.5">Bagi Hasil</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($income as $m)
                        <tr>
                            <td class="px-4 py-1.5">{{ \Carbon\Carbon::createFromFormat('Y-m', $m['ym'])->locale('id')->isoFormat('MMMM YYYY') }}</td>
                            <td class="px-4 py-1.5 text-right">{{ $m['cnt'] }}</td>
                            <td class="px-4 py-1.5 text-right font-mono text-green-700">{{ $rp($m['share']) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="text-center py-10 text-gray-400">Belum ada pemasukan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Riwayat pencairan --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-4 py-3 border-b border-gray-200"><h2 class="font-semibold text-gray-700">Riwayat Pencairan</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="text-left px-4 py-1.5">Tanggal</th>
                        <th class="text-right px-4 py-1.5">Jumlah</th>
                        <th class="text-center px-4 py-1.5">Status</th>
                        <th class="text-left px-4 py-1.5 hidden md:table-cell">Catatan</th>
                        <th class="text-right px-4 py-1.5 w-16">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($withdrawals as $w)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5 text-xs text-gray-600">{{ $w->created_at?->format('d M Y H:i') }}</td>
                        <td class="px-4 py-1.5 text-right font-mono font-semibold">{{ $rp($w->amount) }}</td>
                        <td class="px-4 py-1.5 text-center">
                            <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full {{ $badge[$w->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $w->statusLabel() }}</span>
                            @if($w->approver)<div class="text-[11px] text-gray-400">{{ $w->approver->name }}</div>@endif
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-600 hidden md:table-cell">
                            {{ $w->notes ?: '—' }}
                            @if($w->proof_image)<a href="{{ asset('storage/' . $w->proof_image) }}" target="_blank" class="ml-1 text-blue-600 hover:underline"><i class="fas fa-image"></i> Bukti</a>@endif
                        </td>
                        <td class="px-4 py-1.5 text-right">
                            @if($w->isCancelable())
                            <form method="POST" action="{{ route('teknisi.vendor.withdraw.cancel', $w) }}" onsubmit="return confirm('Batalkan pengajuan pencairan ini?')">
                                @csrf @method('DELETE')
                                <button type="submit" title="Batalkan" class="p-1.5 rounded-lg text-red-500 hover:bg-red-50"><i class="fas fa-xmark"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="text-center py-10 text-gray-400">
                        <i class="fas fa-wallet text-3xl mb-2 block"></i>Belum ada pengajuan pencairan.
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($withdrawals->hasPages())
        <div class="p-4 border-t border-gray-200">{{ $withdrawals->links() }}</div>
        @endif
    </div>
</div>
@endsection

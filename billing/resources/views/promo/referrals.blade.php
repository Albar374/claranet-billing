@extends('layouts.app')
@section('title', 'Referral Pelanggan')
@section('breadcrumb')
<a href="{{ route('promo.index') }}" class="text-gray-400 hover:text-gray-600">Kode Promo</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Referral</span>
@endsection

@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm';
    $set = fn ($k) => old($k, $settings[$k] ?? '');
@endphp
<div class="space-y-5">
    @include('promo._nav', ['showCreate' => false])

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
        {{-- Leaderboard --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 xl:col-span-1">
            <div class="p-4 border-b border-gray-100">
                <h3 class="font-semibold text-gray-800"><i class="fas fa-trophy text-amber-500 mr-1.5"></i>Leaderboard Pengajak</h3>
            </div>
            <ol class="divide-y divide-gray-100">
                @forelse($board as $i => $b)
                    @php $c = $customers[$b->conn . ':' . $b->referrer_customer_id] ?? null; @endphp
                    <li class="px-4 py-3 flex items-center gap-3">
                        <span class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold {{ $i === 0 ? 'bg-amber-100 text-amber-700' : ($i < 3 ? 'bg-gray-100 text-gray-700' : 'bg-gray-50 text-gray-500') }}">{{ $i + 1 }}</span>
                        <div class="min-w-0 flex-1">
                            <div class="font-medium text-gray-800 truncate">{{ $c->name ?? ('#' . $b->referrer_customer_id) }}</div>
                            <div class="text-xs text-gray-500">{{ $c->customer_id ?? '' }}</div>
                        </div>
                        <div class="text-right">
                            <div class="font-bold text-gray-800">{{ (int) $b->rewarded }}</div>
                            <div class="text-[11px] text-gray-400">{{ (int) $b->pending }} menunggu</div>
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-gray-500 text-sm">Belum ada referral.</li>
                @endforelse
            </ol>
        </div>

        {{-- Pengaturan --}}
        <form method="POST" action="{{ route('promo.settings.update') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 space-y-4 xl:col-span-2"
              x-data="{ rt: '{{ in_array($set('promo_referral_reward_type'), ['points', 'discount', 'wallet'], true) ? $set('promo_referral_reward_type') : 'points' }}', dt: '{{ in_array($set('promo_referee_discount_type'), ['none', 'percent', 'nominal'], true) ? $set('promo_referee_discount_type') : 'nominal' }}' }">
            @csrf @method('PUT')
            <div class="flex items-center justify-between">
                <h3 class="font-semibold text-gray-800"><i class="fas fa-sliders text-blue-500 mr-1.5"></i>Pengaturan Referral</h3>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="hidden" name="promo_referral_enabled" value="0">
                    <input type="checkbox" name="promo_referral_enabled" value="1" @checked($set('promo_referral_enabled') === '1') class="rounded border-gray-300" @disabled(!$canEdit)>
                    Program aktif
                </label>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Reward pengajak</label>
                    <select name="promo_referral_reward_type" x-model="rt" class="{{ $inp }}" @disabled(!$canEdit)>
                        <option value="points">Poin reward</option>
                        <option value="discount">Diskon tagihan berikutnya</option>
                        <option value="wallet">Saldo pelanggan{{ $walletAvailable ? '' : ' (fitur Saldo belum ada → diskon)' }}</option>
                    </select>
                </div>
                <div x-show="rt === 'points'">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Jumlah poin</label>
                    <input type="number" min="0" name="promo_referral_reward_points" value="{{ $set('promo_referral_reward_points') }}" class="{{ $inp }}" @disabled(!$canEdit)>
                </div>
                <div x-show="rt !== 'points'">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Nominal reward (Rp)</label>
                    <input type="number" min="0" name="promo_referral_reward_amount" value="{{ $set('promo_referral_reward_amount') }}" class="{{ $inp }}" @disabled(!$canEdit)>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Reward diberikan saat</label>
                    <select name="promo_referral_trigger" class="{{ $inp }}" @disabled(!$canEdit)>
                        <option value="first_paid" @selected($set('promo_referral_trigger') === 'first_paid')>Invoice pertama yang diajak lunas</option>
                        <option value="installed" @selected($set('promo_referral_trigger') === 'installed')>Yang diajak terpasang (jadi pelanggan)</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Diskon untuk yang diajak</label>
                    <select name="promo_referee_discount_type" x-model="dt" class="{{ $inp }}" @disabled(!$canEdit)>
                        <option value="none">Tidak ada</option>
                        <option value="percent">Persen (%)</option>
                        <option value="nominal">Nominal (Rp)</option>
                    </select>
                </div>
                <div x-show="dt !== 'none'">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Nilai diskon</label>
                    <input type="number" min="0" step="0.01" name="promo_referee_discount_value" value="{{ $set('promo_referee_discount_value') }}" class="{{ $inp }}" @disabled(!$canEdit)>
                </div>
                <div x-show="dt !== 'none'">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Selama (bulan)</label>
                    <input type="number" min="1" max="12" name="promo_referee_discount_months" value="{{ $set('promo_referee_discount_months') }}" class="{{ $inp }}" @disabled(!$canEdit)>
                </div>
            </div>

            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                <input type="hidden" name="promo_referral_wa" value="0">
                <input type="checkbox" name="promo_referral_wa" value="1" @checked($set('promo_referral_wa') === '1') class="rounded border-gray-300" @disabled(!$canEdit)>
                Kirim WhatsApp ke pengajak saat reward diberikan
            </label>

            <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-gray-100">
                <p class="text-xs text-gray-500">Kredit diskon belum terpakai: <strong>Rp {{ number_format($pendingCredits, 0, ',', '.') }}</strong> (dipotong otomatis ke invoice berikutnya, cek harian <code>promo:process</code>).</p>
                @if($canEdit)
                <button class="px-4 py-2 text-sm bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg"><i class="fas fa-save mr-1"></i> Simpan</button>
                @endif
            </div>
        </form>
    </div>

    {{-- Daftar referral --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="p-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <h3 class="font-semibold text-gray-800">Daftar Referral</h3>
            <form method="GET" class="flex gap-2">
                <select name="status" class="px-3 py-2 border border-gray-300 rounded-lg text-sm" onchange="this.form.submit()">
                    <option value="">Semua status</option>
                    <option value="pending" @selected(request('status') === 'pending')>Menunggu</option>
                    <option value="rewarded" @selected(request('status') === 'rewarded')>Sudah reward</option>
                    <option value="cancelled" @selected(request('status') === 'cancelled')>Batal</option>
                </select>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2.5 text-left">Tanggal</th>
                        <th class="px-4 py-2.5 text-left">Pengajak</th>
                        <th class="px-4 py-2.5 text-left">Yang diajak</th>
                        <th class="px-4 py-2.5 text-left">Kode</th>
                        <th class="px-4 py-2.5 text-left">Status</th>
                        <th class="px-4 py-2.5 text-right">Reward</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                @forelse($list as $r)
                    @php
                        $a = $customers[$r->conn . ':' . $r->referrer_customer_id] ?? null;
                        $b = $customers[$r->conn . ':' . $r->referee_customer_id] ?? null;
                    @endphp
                    <tr>
                        <td class="px-4 py-2.5 text-xs text-gray-500 whitespace-nowrap">{{ $r->created_at?->isoFormat('D MMM YY') }}</td>
                        <td class="px-4 py-2.5">{{ $a->name ?? ('#' . $r->referrer_customer_id) }}<div class="text-xs text-gray-400">{{ $a->customer_id ?? '' }}</div></td>
                        <td class="px-4 py-2.5">{{ $b->name ?? ('#' . $r->referee_customer_id) }}<div class="text-xs text-gray-400">{{ $b->customer_id ?? '' }}</div></td>
                        <td class="px-4 py-2.5 font-mono text-xs">{{ $r->code }}</td>
                        <td class="px-4 py-2.5">
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ ['pending' => 'bg-amber-100 text-amber-700', 'rewarded' => 'bg-green-100 text-green-700'][$r->status] ?? 'bg-gray-100 text-gray-600' }}">
                                {{ ['pending' => 'Menunggu lunas', 'rewarded' => 'Sudah reward', 'cancelled' => 'Batal'][$r->status] ?? $r->status }}
                            </span>
                        </td>
                        <td class="px-4 py-2.5 text-right text-xs whitespace-nowrap">
                            @if($r->status === 'rewarded')
                                {{ $r->reward_type === 'points' ? number_format((float) $r->reward_value, 0, ',', '.') . ' poin' : 'Rp ' . number_format((float) $r->reward_value, 0, ',', '.') }}
                                <div class="text-gray-400">{{ $r->rewarded_at?->isoFormat('D MMM YY') }}</div>
                            @else — @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500 text-sm">Belum ada referral.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($list->hasPages())<div class="p-4 border-t border-gray-100">{{ $list->links() }}</div>@endif
    </div>
</div>
@endsection

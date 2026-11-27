@extends('layouts.app')
@section('title', 'Laporan Saldo')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-wallet mr-1"></i> Saldo Pelanggan / Laporan</span>
@endsection

@section('content')
@php
    $bulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $labels = \App\Models\WalletTransaction::TYPES;
    $totals = array_fill_keys($types, 0.0);
@endphp
<div class="space-y-5">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Saldo {{ $year }}</h1>
            <p class="text-gray-500 text-sm mt-1">Rekap mutasi saldo per bulan per jenis</p>
        </div>
        <form method="GET" class="flex items-center gap-2">
            <select name="year" onchange="this.form.submit()" class="px-4 py-2 border border-gray-300 rounded-xl text-sm bg-white">
                @for($y = now()->year; $y >= now()->year - 4; $y--)
                <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                @endfor
            </select>
        </form>
    </div>

    @include('features.wallet.admin._tabs')

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr>
                    <th class="px-4 py-3 text-left">Bulan</th>
                    @foreach($types as $t)<th class="px-4 py-3 text-right">{{ $labels[$t] }}</th>@endforeach
                    <th class="px-4 py-3 text-right">Net</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($table as $m => $row)
                @php $net = array_sum($row); foreach ($row as $k => $v) $totals[$k] += $v; @endphp
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-2.5 font-medium text-gray-700">{{ $bulan[$m] }}</td>
                    @foreach($types as $t)
                    <td class="px-4 py-2.5 text-right whitespace-nowrap {{ $row[$t] > 0 ? 'text-green-600' : ($row[$t] < 0 ? 'text-red-600' : 'text-gray-300') }}">
                        {{ $row[$t] == 0 ? '-' : number_format($row[$t], 0, ',', '.') }}
                    </td>
                    @endforeach
                    <td class="px-4 py-2.5 text-right font-semibold whitespace-nowrap">{{ number_format($net, 0, ',', '.') }}</td>
                </tr>
                @endforeach
            </tbody>
            <tfoot class="bg-gray-50 font-bold">
                <tr>
                    <td class="px-4 py-3">Total</td>
                    @foreach($types as $t)<td class="px-4 py-3 text-right whitespace-nowrap">{{ number_format($totals[$t], 0, ',', '.') }}</td>@endforeach
                    <td class="px-4 py-3 text-right whitespace-nowrap">{{ number_format(array_sum($totals), 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {{-- Top up online --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100 text-sm font-semibold text-gray-700 flex items-center justify-between">
                <span><i class="fas fa-globe text-purple-500 mr-1"></i> Top Up Online Terbaru</span>
                <span class="text-xs {{ $gateway ? 'text-green-600' : 'text-gray-400' }}">DOKU {{ $gateway ? 'aktif' : 'nonaktif' }}</span>
            </div>
            <div class="divide-y divide-gray-100 max-h-[480px] overflow-y-auto">
                @forelse($topups as $t)
                <div class="px-5 py-2.5 flex items-center justify-between gap-3 text-sm">
                    <div class="min-w-0">
                        <p class="text-gray-800 truncate">{{ $t->customer?->name ?? '#' . $t->customer_id }}</p>
                        <p class="text-xs text-gray-400">{{ $t->order_id }} · {{ $t->created_at->format('d/m/Y H:i') }}</p>
                    </div>
                    <div class="text-right shrink-0">
                        <p class="font-semibold">Rp {{ number_format((float) $t->amount, 0, ',', '.') }}</p>
                        <span class="text-xs px-2 py-0.5 rounded-full {{ $t->status === 'paid' ? 'bg-green-100 text-green-700' : ($t->status === 'pending' ? 'bg-yellow-100 text-yellow-700' : 'bg-gray-100 text-gray-500') }}">{{ $t->status }}</span>
                        @if($t->status === 'pending')
                        <form method="POST" action="{{ route('saldo.topup.update', $t->id) }}" class="inline">@csrf
                            <button class="text-xs text-blue-600 hover:underline ml-1">Cek</button>
                        </form>
                        @endif
                    </div>
                </div>
                @empty
                <p class="px-5 py-6 text-center text-gray-400 text-sm">Belum ada top up online.</p>
                @endforelse
            </div>
        </div>

        {{-- Pengaturan --}}
        <div id="pengaturan" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h3 class="text-sm font-semibold text-gray-700 mb-3"><i class="fas fa-gear text-gray-500 mr-1"></i> Pengaturan Saldo</h3>
            <form method="POST" action="{{ route('saldo.settings.update') }}" class="space-y-3 text-sm">
                @csrf
                @foreach([
                    'wallet_enabled'          => 'Fitur saldo aktif (menu Saldo di portal pelanggan)',
                    'wallet_notify_wa'        => 'Kirim notifikasi WA (top up & bayar dari saldo)',
                    'wallet_autopay_on_issue' => 'Auto-bayar langsung saat invoice terbit (pelanggan auto-bayar)',
                    'wallet_autopay_default'  => 'Dompet baru: auto-bayar aktif secara default',
                ] as $key => $label)
                <label class="flex items-center gap-2 text-gray-700">
                    <input type="checkbox" name="{{ $key }}" value="1" @checked($settings[$key]) class="rounded"> {{ $label }}
                </label>
                @endforeach
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="text-xs text-gray-500">Minimal top up online (Rp)</label>
                        <input type="number" name="wallet_min_topup" min="1000" value="{{ $settings['wallet_min_topup'] }}" class="w-full px-3 py-2 border border-gray-300 rounded-xl">
                    </div>
                    <div>
                        <label class="text-xs text-gray-500">Maksimal top up online (Rp)</label>
                        <input type="number" name="wallet_max_topup" min="1000" value="{{ $settings['wallet_max_topup'] }}" class="w-full px-3 py-2 border border-gray-300 rounded-xl">
                    </div>
                </div>
                <div class="rounded-xl border border-purple-100 bg-purple-50/50 p-3 space-y-2">
                    <label class="flex items-center gap-2 text-gray-700">
                        <input type="checkbox" name="wallet_autopay_reminder_enabled" value="1" @checked($settings['wallet_autopay_reminder_enabled']) class="rounded">
                        Ingatkan pelanggan auto-bayar bila saldo kurang sebelum jatuh tempo
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="text-xs text-gray-500">Jam kirim pengingat</label>
                            <input type="time" name="wallet_autopay_reminder_time" value="{{ $settings['wallet_autopay_reminder_time'] }}" class="w-full px-3 py-2 border border-gray-300 rounded-xl">
                        </div>
                        <div>
                            <label class="text-xs text-gray-500">Hari sebelum jatuh tempo</label>
                            <input type="text" name="wallet_autopay_reminder_days" value="{{ $settings['wallet_autopay_reminder_days'] }}" placeholder="3,1" class="w-full px-3 py-2 border border-gray-300 rounded-xl">
                        </div>
                    </div>
                    <p class="text-xs text-gray-400">Pisahkan dengan koma, mis. <code>3,1</code> = H-3 dan H-1 (0 = hari jatuh tempo). Satu pengingat per tagihan per hari-ke, lewat notifikasi aplikasi/portal + WA (bila notifikasi WA aktif).</p>
                </div>
                <p class="text-xs text-gray-400">Auto-bayar harian juga dijalankan oleh command <code>wallet:autopay</code> (terjadwal 07.00); pengingat oleh <code>wallet:autopay-reminder</code>.</p>
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white font-medium rounded-xl hover:bg-blue-700">
                    <i class="fas fa-save"></i> Simpan Pengaturan
                </button>
            </form>
        </div>
    </div>
</div>
@endsection

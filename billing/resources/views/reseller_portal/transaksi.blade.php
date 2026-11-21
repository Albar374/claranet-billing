@extends('layouts.reseller-portal')
@section('title', 'Transaksi Keuangan')

@section('content')
<div class="space-y-5">

    <div>
        <h1 class="text-xl font-bold text-gray-800">Transaksi Keuangan</h1>
        <p class="text-gray-500 text-sm mt-0.5">Riwayat transaksi masuk dan keluar. Pencairan yang ditolak tidak dihitung.</p>
    </div>

    {{-- Filter --}}
    <form method="GET" action="{{ route('reseller.transaksi') }}" class="flex flex-wrap gap-3 items-end" id="txFilter">
        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">Dari Tanggal</label>
            <input type="date" name="date_from" id="date_from" value="{{ $dateFrom }}"
                   class="px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-300 bg-white">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">Sampai Tanggal</label>
            <input type="date" name="date_to" id="date_to" value="{{ $dateTo }}"
                   class="px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-300 bg-white">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">Tipe</label>
            <select name="type" class="px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-300 bg-white">
                <option value="">Semua</option>
                <option value="credit" @selected($typeFilter === 'credit')>Masuk</option>
                <option value="debit"  @selected($typeFilter === 'debit')>Keluar</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">Tampilkan</label>
            <select name="per_page" class="px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-300 bg-white">
                @foreach([10, 20, 30, 50] as $opt)
                    <option value="{{ $opt }}" @selected($perPage === $opt)>{{ $opt }} data</option>
                @endforeach
            </select>
        </div>
        <button type="submit"
                class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-filter mr-1"></i> Filter
        </button>
        {{-- Quick date range shortcuts --}}
        <div class="flex gap-1.5 flex-wrap">
            <button type="button" onclick="setRange('today')"
                    class="px-2.5 py-1.5 text-xs font-medium text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors">Hari Ini</button>
            <button type="button" onclick="setRange('this_month')"
                    class="px-2.5 py-1.5 text-xs font-medium text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors">Bulan Ini</button>
            <button type="button" onclick="setRange('last_month')"
                    class="px-2.5 py-1.5 text-xs font-medium text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors">Bulan Lalu</button>
            <button type="button" onclick="setRange('this_year')"
                    class="px-2.5 py-1.5 text-xs font-medium text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors">Tahun Ini</button>
        </div>
    </form>
    <script>
    function setRange(preset) {
        const today = new Date();
        let from, to;
        const fmt = d => d.toISOString().slice(0, 10);
        if (preset === 'today') {
            from = to = fmt(today);
        } else if (preset === 'this_month') {
            from = fmt(new Date(today.getFullYear(), today.getMonth(), 1));
            to   = fmt(new Date(today.getFullYear(), today.getMonth() + 1, 0));
        } else if (preset === 'last_month') {
            from = fmt(new Date(today.getFullYear(), today.getMonth() - 1, 1));
            to   = fmt(new Date(today.getFullYear(), today.getMonth(), 0));
        } else if (preset === 'this_year') {
            from = fmt(new Date(today.getFullYear(), 0, 1));
            to   = fmt(new Date(today.getFullYear(), 11, 31));
        }
        document.getElementById('date_from').value = from;
        document.getElementById('date_to').value   = to;
        document.getElementById('txFilter').submit();
    }
    </script>

    {{-- Kartu Ringkasan --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        <div class="bg-gray-50 border border-gray-200 rounded-xl p-4">
            <p class="text-xs text-gray-500 font-medium mb-1">Saldo Awal Periode</p>
            <p class="text-base font-bold font-mono {{ $saldoAwal >= 0 ? 'text-gray-700' : 'text-red-600' }}">
                Rp {{ number_format($saldoAwal, 0, ',', '.') }}
            </p>
        </div>
        <div class="bg-green-50 border border-green-200 rounded-xl p-4">
            <p class="text-xs text-green-600 font-medium mb-1"><i class="fas fa-arrow-down mr-1"></i>Total Masuk</p>
            <p class="text-base font-bold font-mono text-green-700">Rp {{ number_format($totalCredit, 0, ',', '.') }}</p>
        </div>
        <div class="bg-red-50 border border-red-200 rounded-xl p-4">
            <p class="text-xs text-red-500 font-medium mb-1"><i class="fas fa-arrow-up mr-1"></i>Total Keluar</p>
            <p class="text-base font-bold font-mono text-red-600">Rp {{ number_format($totalDebit, 0, ',', '.') }}</p>
            <div class="mt-1.5 space-y-0.5">
                <p class="text-[10px] text-red-400 flex justify-between gap-2">
                    <span>Pencairan</span>
                    <span class="font-mono">Rp {{ number_format($totalWithdrawal, 0, ',', '.') }}</span>
                </p>
                <p class="text-[10px] text-orange-400 flex justify-between gap-2">
                    <span>Pajak & Beban</span>
                    <span class="font-mono">Rp {{ number_format($totalBebanPajak, 0, ',', '.') }}</span>
                </p>
            </div>
        </div>
        <div class="bg-blue-50 border border-blue-200 rounded-xl p-4">
            <p class="text-xs text-blue-600 font-medium mb-1"><i class="fas fa-wallet mr-1"></i>Saldo Akhir Periode</p>
            <p class="text-base font-bold font-mono {{ $saldoAkhir >= 0 ? 'text-blue-700' : 'text-red-600' }}">
                Rp {{ number_format($saldoAkhir, 0, ',', '.') }}
            </p>
        </div>
    </div>

    {{-- Tabel --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <span class="font-semibold text-gray-700 text-sm">Daftar Transaksi</span>
            <span class="text-xs text-gray-400">{{ $paginator->total() }} entri</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Tanggal</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Keterangan</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide w-32">Referensi</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold text-green-600 uppercase tracking-wide">Masuk (Rp)</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold text-red-500 uppercase tracking-wide">Keluar (Rp)</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold text-blue-600 uppercase tracking-wide">Saldo (Rp)</th>
                        <th class="px-4 py-2.5 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($paginator as $row)
                    @php
                        $kind        = $row['kind'] ?? '';
                        $isCredit    = $row['type'] === 'credit';
                        $isBeban     = $kind === 'beban';
                        $isPph21     = $kind === 'pph21';
                        $isWithdrawal = $kind === 'withdrawal';
                        $groupId     = $row['group_id'] ?? null;
                        // Detail rows (only beban tied to a withdrawal) are hidden by default
                        $isDetail    = $isBeban && $groupId !== null;
                        $borderColor = $isCredit    ? 'border-l-green-400'
                                     : ($isBeban    ? 'border-l-orange-400'
                                     : ($isPph21    ? 'border-l-purple-400'
                                     :                'border-l-red-400'));
                        $iconBg      = $isCredit    ? 'bg-green-100 text-green-600'
                                     : ($isBeban    ? 'bg-orange-100 text-orange-500'
                                     : ($isPph21    ? 'bg-purple-100 text-purple-600'
                                     :                'bg-red-100 text-red-600'));
                        $icon        = $isCredit    ? 'fa-arrow-down'
                                     : ($isBeban    ? 'fa-percent'
                                     : ($isPph21    ? 'fa-landmark'
                                     :                'fa-arrow-up'));
                        $debitColor  = $isBeban  ? 'text-orange-600'
                                     : ($isPph21 ? 'text-purple-600'
                                     :             'text-red-600');
                    @endphp
                    <tr class="hover:bg-gray-50 border-l-2 {{ $borderColor }} {{ $isDetail ? 'wd-detail hidden' : '' }}"
                        @if($isDetail) data-group="wd-{{ $groupId }}" @endif>
                        <td class="px-4 py-3 text-gray-500 text-xs whitespace-nowrap {{ $isDetail ? 'pl-8' : '' }}">
                            {{ \Carbon\Carbon::parse($row['date'])->format('d M Y') }}
                            @if(!$isBeban && !$isPph21)
                            <br><span class="text-gray-400">{{ \Carbon\Carbon::parse($row['date'])->format('H:i') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 {{ $isDetail ? 'pl-8' : '' }}">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex items-center justify-center w-6 h-6 rounded-full flex-shrink-0 {{ $iconBg }}">
                                    <i class="fas {{ $icon }} text-[10px]"></i>
                                </span>
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <p class="font-medium text-gray-800 text-sm leading-tight">{{ $row['description'] }}</p>
                                        @if($isWithdrawal && $groupId !== null)
                                            <button type="button"
                                                    onclick="toggleWdGroup('wd-{{ $groupId }}', this)"
                                                    class="wd-toggle inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-medium text-gray-500 bg-gray-100 hover:bg-gray-200 rounded-md transition-colors"
                                                    data-group="wd-{{ $groupId }}">
                                                <i class="fas fa-chevron-down text-[8px] transition-transform duration-200"></i>
                                                <span>detail</span>
                                            </button>
                                        @endif
                                    </div>
                                    @if($row['method'] ?? false)
                                        <p class="text-xs text-gray-400 mt-0.5">{{ strtoupper($row['method']) }}</p>
                                    @elseif($isBeban)
                                        <p class="text-[10px] text-orange-400 mt-0.5">Potongan periode</p>
                                        @if(!empty($row['children']))
                                            <ul class="mt-1 space-y-0.5">
                                                @foreach($row['children'] as $ch)
                                                <li class="flex items-center gap-1.5 text-[10px] text-orange-500">
                                                    <span class="w-1 h-1 rounded-full bg-orange-300 flex-shrink-0"></span>
                                                    <span class="font-medium">{{ $ch['name'] }} {{ $ch['percent'] }}%</span>
                                                    <span class="text-orange-400 font-mono ml-auto">Rp {{ number_format($ch['amount'], 0, ',', '.') }}</span>
                                                </li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    @elseif($isPph21)
                                        <p class="text-[10px] text-purple-400 mt-0.5">Pajak penghasilan pencairan</p>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3 font-mono text-xs text-gray-400">{{ $row['reference'] }}</td>
                        <td class="px-4 py-3 text-right font-mono font-semibold {{ $isCredit ? 'text-green-700' : 'text-gray-200' }}">
                            {{ $row['credit'] > 0 ? number_format($row['credit'], 0, ',', '.') : '—' }}
                        </td>
                        <td class="px-4 py-3 text-right font-mono font-semibold {{ !$isCredit ? $debitColor : 'text-gray-200' }}">
                            {{ $row['debit'] > 0 ? number_format($row['debit'], 0, ',', '.') : '—' }}
                        </td>
                        <td class="px-4 py-3 text-right font-mono text-sm font-semibold {{ $row['balance'] >= 0 ? 'text-blue-700' : 'text-red-600' }}">
                            Rp {{ number_format($row['balance'], 0, ',', '.') }}
                        </td>
                        <td class="px-4 py-3 text-center">
                            @if($isCredit)
                                <span class="inline-flex items-center px-2 py-0.5 text-[10px] font-semibold rounded-full bg-green-100 text-green-700">Berhasil</span>
                            @elseif($isBeban)
                                <span class="inline-flex items-center px-2 py-0.5 text-[10px] font-semibold rounded-full bg-orange-100 text-orange-600">Potongan</span>
                            @elseif($isPph21)
                                <span class="inline-flex items-center px-2 py-0.5 text-[10px] font-semibold rounded-full bg-purple-100 text-purple-600">PPh 21</span>
                            @elseif(($row['status'] ?? '') === 'completed')
                                <span class="inline-flex items-center px-2 py-0.5 text-[10px] font-semibold rounded-full bg-blue-100 text-blue-700">Selesai</span>
                            @elseif(($row['status'] ?? '') === 'pending')
                                <span class="inline-flex items-center px-2 py-0.5 text-[10px] font-semibold rounded-full bg-amber-100 text-amber-700">Pending</span>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="text-center py-16 text-gray-400">
                            <i class="fas fa-receipt text-4xl mb-3 block opacity-40"></i>
                            <p class="text-sm">Tidak ada transaksi pada periode ini.</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
                @if($paginator->count() > 0)
                <tfoot class="bg-gray-50 border-t-2 border-gray-200">
                    <tr>
                        <td colspan="3" class="px-4 py-2.5 text-xs font-bold text-gray-500 uppercase">Total Periode</td>
                        <td class="px-4 py-2.5 text-right font-mono font-bold text-green-700">
                            {{ number_format($totalCredit, 0, ',', '.') }}
                        </td>
                        <td class="px-4 py-2.5 text-right font-mono font-bold text-red-600">
                            {{ number_format($totalDebit, 0, ',', '.') }}
                        </td>
                        <td class="px-4 py-2.5 text-right font-mono font-bold {{ $saldoAkhir >= 0 ? 'text-blue-700' : 'text-red-600' }}">
                            Rp {{ number_format($saldoAkhir, 0, ',', '.') }}
                        </td>
                        <td></td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
        @if($paginator->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">
            {{ $paginator->links() }}
        </div>
        @endif
    </div>

</div>

<script>
function toggleWdGroup(group, btn) {
    const rows = document.querySelectorAll('tr[data-group="' + group + '"]');
    const isOpen = !rows[0]?.classList.contains('hidden');
    rows.forEach(r => r.classList.toggle('hidden', isOpen));
    const icon = btn.querySelector('i');
    if (icon) icon.style.transform = isOpen ? '' : 'rotate(180deg)';
}
</script>
@endsection

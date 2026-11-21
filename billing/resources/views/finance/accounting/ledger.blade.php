@extends('layouts.app')

@section('title', 'Buku Besar')

@section('content')
<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Buku Besar</h1>
            <p class="text-sm text-gray-500 mt-1">{{ $from->translatedFormat('d M Y') }} — {{ $to->translatedFormat('d M Y') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 print:hidden">
            <form method="GET" action="{{ url()->current() }}" class="flex flex-wrap items-center gap-2">
                <select name="account_id" class="border border-gray-300 rounded-lg px-2 py-2 text-sm max-w-xs">
                    @foreach($accounts as $a)
                    <option value="{{ $a->id }}" @selected($account && $account->id === $a->id)>{{ $a->code }} {{ $a->name }}{{ $a->is_active ? '' : ' (nonaktif)' }}</option>
                    @endforeach
                </select>
                <input type="date" name="from" value="{{ $from->toDateString() }}" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
                <span class="text-gray-400 text-sm">s/d</span>
                <input type="date" name="to" value="{{ $to->toDateString() }}" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
                <button class="px-3 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i></button>
            </form>
            @if($data)
            @include('finance.reports._export')
            @endif
            <button onclick="window.print()" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-print"></i></button>
        </div>
    </div>

    @include('finance.accounting._nav')

    @if(!$data)
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-8 text-center text-gray-400">Belum ada akun.</div>
    @else
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Saldo Awal</p><p class="text-lg font-bold text-gray-800">{{ format_currency($data['opening']) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Total Debit</p><p class="text-lg font-bold text-gray-800">{{ format_currency($data['debit']) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Total Kredit</p><p class="text-lg font-bold text-gray-800">{{ format_currency($data['credit']) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Saldo Akhir</p><p class="text-lg font-bold {{ $data['closing'] < 0 ? 'text-red-600' : 'text-blue-700' }}">{{ format_currency($data['closing']) }}</p></div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 text-sm">
            <span class="font-mono text-gray-500">{{ $account->code }}</span>
            <span class="font-semibold text-gray-800">{{ $account->name }}</span>
            <span class="text-xs text-gray-400">· {{ $account->type_label }} · saldo normal {{ $account->normal_balance === 'DEBIT' ? 'Debit' : 'Kredit' }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">No. Jurnal</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Keterangan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Debit</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Kredit</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Saldo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr class="bg-gray-50">
                        <td colspan="5" class="px-4 py-2 text-gray-600 font-medium">Saldo Awal (termasuk saldo awal akun)</td>
                        <td class="px-4 py-2 text-right font-medium">{{ format_currency($data['opening']) }}</td>
                    </tr>
                    @forelse($data['rows'] as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 whitespace-nowrap text-gray-600">{{ \Illuminate\Support\Carbon::parse($r->journal_date)->format('d M Y') }}</td>
                        <td class="px-4 py-2 whitespace-nowrap"><a href="{{ route('finance.accounting.journals.show', $r->journal_id) }}" class="font-mono text-blue-600 hover:underline">{{ $r->journal_number }}</a></td>
                        <td class="px-4 py-2 text-gray-700">
                            {{ $r->description }}
                            @if($r->memo)<div class="text-xs text-gray-400">{{ $r->memo }}</div>@endif
                            @if($r->account_code !== $account->code)<div class="text-xs text-gray-400">Sub-akun {{ $r->account_code }} {{ $r->account_name }}</div>@endif
                        </td>
                        <td class="px-4 py-2 text-right text-gray-800">{{ $r->debit > 0 ? format_currency($r->debit) : '' }}</td>
                        <td class="px-4 py-2 text-right text-gray-800">{{ $r->credit > 0 ? format_currency($r->credit) : '' }}</td>
                        <td class="px-4 py-2 text-right {{ $r->balance < 0 ? 'text-red-600' : 'text-gray-800' }}">{{ format_currency($r->balance) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-6 text-center text-gray-400">Tidak ada mutasi pada periode ini.</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-gray-200 bg-blue-50 font-semibold">
                        <td colspan="3" class="px-4 py-2 text-gray-800">Total Mutasi / Saldo Akhir</td>
                        <td class="px-4 py-2 text-right">{{ format_currency($data['debit']) }}</td>
                        <td class="px-4 py-2 text-right">{{ format_currency($data['credit']) }}</td>
                        <td class="px-4 py-2 text-right {{ $data['closing'] < 0 ? 'text-red-600' : 'text-blue-700' }}">{{ format_currency($data['closing']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection

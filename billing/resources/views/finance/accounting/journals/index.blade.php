@extends('layouts.app')

@section('title', 'Jurnal Umum')

@section('content')
<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Jurnal Umum</h1>
            <p class="text-sm text-gray-500 mt-1">{{ $from->translatedFormat('d M Y') }} — {{ $to->translatedFormat('d M Y') }} · jurnal otomatis dari Transaksi Kas, saldo awal, dan jurnal manual</p>
        </div>
        <div class="flex items-center gap-2 print:hidden">
            @include('finance.reports._export')
            <a href="{{ route('finance.accounting.journals.create') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
                <i class="fas fa-plus"></i> Jurnal Manual
            </a>
        </div>
    </div>

    @include('finance.accounting._nav')

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Jurnal Diposting (sesuai filter)</p>
            <p class="text-xl font-bold text-gray-800">{{ number_format((int) ($totals->cnt ?? 0)) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Total Nilai Jurnal Diposting</p>
            <p class="text-xl font-bold text-blue-700">{{ format_currency((float) ($totals->total ?? 0)) }}</p>
        </div>
    </div>

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-7 gap-3 print:hidden">
        <input type="date" name="from" value="{{ $from->toDateString() }}" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
        <input type="date" name="to" value="{{ $to->toDateString() }}" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
        <select name="source" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <option value="">Semua Sumber</option>
            @foreach(\App\Models\AccJournal::SOURCES as $v => $l)
            <option value="{{ $v }}" @selected(request('source') === $v)>{{ $l }}</option>
            @endforeach
        </select>
        <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <option value="">Semua Status</option>
            @foreach(\App\Models\AccJournal::STATUSES as $v => $l)
            <option value="{{ $v }}" @selected(request('status') === $v)>{{ $l }}</option>
            @endforeach
        </select>
        <select name="account_id" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <option value="">Semua Akun</option>
            @foreach($accounts as $a)
            <option value="{{ $a->id }}" @selected((string) request('account_id') === (string) $a->id)>{{ $a->code }} {{ $a->name }}</option>
            @endforeach
        </select>
        <input type="text" name="search" value="{{ request('search') }}" placeholder="No. jurnal / keterangan" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
        <button class="px-3 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-search"></i> Filter</button>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">No. Jurnal</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Keterangan</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Akun</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Debit</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Kredit</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($journals as $j)
                    @php $void = $j->status === 'VOID'; @endphp
                    @foreach($j->lines as $i => $l)
                    <tr class="{{ $void ? 'opacity-50' : '' }} {{ $i === 0 ? '' : 'border-t-0' }}">
                        @if($i === 0)
                        <td class="px-4 py-2 align-top whitespace-nowrap text-gray-600" rowspan="{{ $j->lines->count() }}">{{ $j->journal_date?->format('d M Y') }}</td>
                        <td class="px-4 py-2 align-top whitespace-nowrap" rowspan="{{ $j->lines->count() }}">
                            <a href="{{ route('finance.accounting.journals.show', $j) }}" class="font-mono text-blue-600 hover:underline">{{ $j->journal_number }}</a>
                            <div class="text-xs text-gray-400">{{ $j->source_label }}</div>
                            @if($void)<span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-gray-200 text-gray-600">VOID</span>@endif
                        </td>
                        <td class="px-4 py-2 align-top text-gray-700" rowspan="{{ $j->lines->count() }}">{{ $j->description }}</td>
                        @endif
                        <td class="px-4 py-1.5 text-gray-700 {{ (float) $l->credit > 0 ? 'pl-10' : '' }}">
                            <span class="font-mono text-xs text-gray-500">{{ $l->account->code ?? '' }}</span> {{ $l->account->name ?? '-' }}
                            @if($l->memo)<div class="text-xs text-gray-400">{{ $l->memo }}</div>@endif
                        </td>
                        <td class="px-4 py-1.5 text-right text-gray-800">{{ (float) $l->debit > 0 ? format_currency((float) $l->debit) : '' }}</td>
                        <td class="px-4 py-1.5 text-right text-gray-800">{{ (float) $l->credit > 0 ? format_currency((float) $l->credit) : '' }}</td>
                    </tr>
                    @endforeach
                    @empty
                    <tr><td colspan="6" class="px-5 py-8 text-center text-gray-400">Tidak ada jurnal pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($journals->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $journals->links() }}</div>
        @endif
    </div>
</div>
@endsection

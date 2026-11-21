@extends('layouts.app')

@section('title', 'Transaksi Kas')

@section('content')
<div class="space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Transaksi Kas</h1>
            <p class="text-sm text-gray-500 mt-1">Catatan pemasukan, pengeluaran, dan transfer antar akun</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('finance.transactions.create', ['type'=>'income']) }}" class="inline-flex items-center gap-2 px-3 py-2 rounded-xl text-sm font-medium text-white bg-green-600"><i class="fas fa-plus"></i> Pemasukan</a>
            <a href="{{ route('finance.transactions.create', ['type'=>'expense']) }}" class="inline-flex items-center gap-2 px-3 py-2 rounded-xl text-sm font-medium text-white bg-red-600"><i class="fas fa-plus"></i> Pengeluaran</a>
            <a href="{{ route('finance.transactions.create', ['type'=>'transfer']) }}" class="inline-flex items-center gap-2 px-3 py-2 rounded-xl text-sm font-medium text-white bg-blue-600"><i class="fas fa-right-left"></i> Transfer</a>
        </div>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif

    {{-- Ringkasan sesuai filter tanggal --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Total Pemasukan (ledger)</p>
            <p class="text-xl font-bold text-green-600">{{ format_currency($sumIncome) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Total Pengeluaran</p>
            <p class="text-xl font-bold text-red-600">{{ format_currency($sumExpense) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Selisih</p>
            <p class="text-xl font-bold {{ ($sumIncome-$sumExpense) >= 0 ? 'text-blue-700' : 'text-red-600' }}">{{ format_currency($sumIncome - $sumExpense) }}</p>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-6 gap-3">
        <select name="type" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <option value="">Semua Tipe</option>
            @foreach(['income'=>'Pemasukan','expense'=>'Pengeluaran','transfer'=>'Transfer'] as $v=>$l)
            <option value="{{ $v }}" @selected(request('type')===$v)>{{ $l }}</option>
            @endforeach
        </select>
        <select name="account_id" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <option value="">Semua Akun</option>
            @foreach($accounts as $a)<option value="{{ $a->id }}" @selected(request('account_id')==$a->id)>{{ $a->name }}</option>@endforeach
        </select>
        <select name="category_id" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <option value="">Semua Kategori</option>
            @foreach($categories as $c)<option value="{{ $c->id }}" @selected(request('category_id')==$c->id)>{{ $c->name }}</option>@endforeach
        </select>
        <input type="date" name="from" value="{{ request('from') }}" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
        <input type="date" name="to" value="{{ request('to') }}" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
        <div class="flex gap-2">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari..." class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <button class="px-3 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-search"></i></button>
        </div>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">No</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tipe</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Keterangan</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Akun</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Kategori</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Jumlah</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($transactions as $t)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-sm text-gray-500 whitespace-nowrap">{{ $t->trx_date->format('d/m/Y') }}</td>
                        <td class="px-4 py-2 text-xs font-mono text-gray-400">{{ $t->trx_number }}</td>
                        <td class="px-4 py-2">
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-{{ $t->type_color }}-100 text-{{ $t->type_color }}-700">{{ $t->type_label }}</span>
                        </td>
                        <td class="px-4 py-2 text-sm text-gray-700">{{ $t->description ?: '—' }}</td>
                        <td class="px-4 py-2 text-sm text-gray-600">
                            {{ $t->account->name ?? '—' }}@if($t->type==='transfer') <i class="fas fa-arrow-right text-[10px] text-gray-400"></i> {{ $t->toAccount->name ?? '' }}@endif
                        </td>
                        <td class="px-4 py-2 text-sm text-gray-500">{{ $t->category->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-sm text-right font-semibold whitespace-nowrap text-{{ $t->type_color }}-600">
                            {{ $t->type === 'expense' ? '−' : ($t->type === 'income' ? '+' : '') }}{{ format_currency($t->amount) }}
                        </td>
                        <td class="px-4 py-2">
                            <div class="flex items-center justify-end gap-1">
                                @if($t->attachment)<a href="{{ asset('storage/'.$t->attachment) }}" target="_blank" class="p-1.5 text-gray-400 hover:text-gray-700" title="Lampiran"><i class="fas fa-paperclip text-xs"></i></a>@endif
                                <a href="{{ route('finance.transactions.edit', $t) }}" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50"><i class="fas fa-pen text-xs"></i></a>
                                <form method="POST" action="{{ route('finance.transactions.destroy', $t) }}" onsubmit="return confirm('Hapus transaksi ini?')">
                                    @csrf @method('DELETE')
                                    <button class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50"><i class="fas fa-trash text-xs"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">Belum ada transaksi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-gray-100">{{ $transactions->links() }}</div>
    </div>
</div>

{{-- Jadikan semua dropdown filter (tipe, akun, kategori) bisa dicari --}}
@include('partials.searchable-select')
@endsection

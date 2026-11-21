@extends('layouts.app')

@section('title', 'Jurnal ' . $journal->journal_number)

@section('content')
@php
    $void = $journal->status === 'VOID';
    $sumD = (float) $journal->lines->sum('debit');
    $sumC = (float) $journal->lines->sum('credit');
@endphp
<div class="max-w-4xl mx-auto space-y-6" x-data="{ voidOpen: false }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Jurnal <span class="font-mono">{{ $journal->journal_number }}</span></h1>
            <p class="text-sm text-gray-500 mt-1">{{ $journal->journal_date?->translatedFormat('d M Y') }} · {{ $journal->source_label }}</p>
        </div>
        <div class="flex items-center gap-2 print:hidden">
            <a href="{{ route('finance.accounting.journals.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-arrow-left"></i> Kembali</a>
            @if($journal->is_manual && !$void)
            <button type="button" @click="voidOpen = true" class="px-3 py-2 rounded-lg text-sm border border-red-300 text-red-700 bg-red-50 hover:bg-red-100"><i class="fas fa-ban"></i> Batalkan</button>
            @endif
            <button onclick="window.print()" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-print"></i></button>
        </div>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())
    <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">
        @foreach($errors->all() as $e)<div>&#9888; {{ $e }}</div>@endforeach
    </div>
    @endif

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
        <div><p class="text-xs text-gray-500">Keterangan</p><p class="text-gray-800">{{ $journal->description }}</p></div>
        <div>
            <p class="text-xs text-gray-500">Status</p>
            @if($void)<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-200 text-gray-600">Dibatalkan (VOID)</span>
            @else<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Diposting</span>@endif
        </div>
        <div>
            <p class="text-xs text-gray-500">Sumber</p>
            <p class="text-gray-800">
                {{ $journal->source_label }}
                @if($trx)
                    · <span class="font-mono">{{ $trx->trx_number }}</span>
                    ({{ $trx->type_label }}{{ $trx->category ? ', ' . $trx->category->name : '' }}{{ $trx->account ? ', ' . $trx->account->name : '' }}{{ $trx->toAccount ? ' → ' . $trx->toAccount->name : '' }})
                    @if($trx->reference)<span class="text-gray-500">ref {{ $trx->reference }}</span>@endif
                @elseif($journal->source_type === \App\Models\AccJournal::SOURCE_FINANCE)
                    <span class="text-gray-400">(transaksi kas sudah dihapus)</span>
                @elseif($openingAccount)
                    · {{ $openingAccount->code }} {{ $openingAccount->name }}
                @endif
            </p>
        </div>
        <div><p class="text-xs text-gray-500">Dibuat</p><p class="text-gray-800">{{ $journal->created_at?->format('d M Y H:i') }}{{ $journal->createdBy ? ' · ' . $journal->createdBy->name : '' }}</p></div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-gray-200 bg-gray-50">
                    <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Akun</th>
                    <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Memo</th>
                    <th class="px-5 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Debit</th>
                    <th class="px-5 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Kredit</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($journal->lines as $l)
                <tr>
                    <td class="px-5 py-2 {{ (float) $l->credit > 0 ? 'pl-12' : '' }}">
                        @if($l->account)
                        <a href="{{ route('finance.accounting.ledger', ['account_id' => $l->account_id, 'from' => $journal->journal_date?->copy()->startOfMonth()->toDateString(), 'to' => $journal->journal_date?->copy()->endOfMonth()->toDateString()]) }}" class="hover:underline">
                            <span class="font-mono text-xs text-gray-500">{{ $l->account->code }}</span> {{ $l->account->name }}
                        </a>
                        @else - @endif
                    </td>
                    <td class="px-5 py-2 text-gray-500">{{ $l->memo }}</td>
                    <td class="px-5 py-2 text-right text-gray-800">{{ (float) $l->debit > 0 ? format_currency((float) $l->debit) : '' }}</td>
                    <td class="px-5 py-2 text-right text-gray-800">{{ (float) $l->credit > 0 ? format_currency((float) $l->credit) : '' }}</td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="border-t-2 border-gray-200 bg-gray-50 font-semibold">
                    <td class="px-5 py-2" colspan="2">Total</td>
                    <td class="px-5 py-2 text-right">{{ format_currency($sumD) }}</td>
                    <td class="px-5 py-2 text-right">{{ format_currency($sumC) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
    @if(!$journal->is_manual)
    <p class="text-xs text-gray-400">Jurnal otomatis: berubah mengikuti {{ $journal->source_type === \App\Models\AccJournal::SOURCE_OPENING ? 'saldo awal akun' : 'Transaksi Kas sumbernya (ubah/hapus transaksi → jurnal diperbarui/di-VOID)' }}.</p>
    @endif

    @if($journal->is_manual && !$void)
    <div x-show="voidOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="voidOpen=false">
        <form method="POST" action="{{ route('finance.accounting.journals.void.update', $journal) }}" class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 space-y-4">
            @csrf
            <h3 class="text-lg font-bold text-gray-800">Batalkan Jurnal</h3>
            <p class="text-sm text-gray-600">Jurnal {{ $journal->journal_number }} akan berstatus VOID dan tidak dihitung di laporan.</p>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Alasan</label>
                <input type="text" name="reason" maxlength="255" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" @click="voidOpen=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Tutup</button>
                <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white bg-red-600">Batalkan Jurnal</button>
            </div>
        </form>
    </div>
    @endif
</div>
@endsection

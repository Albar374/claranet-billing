@extends('layouts.app')

@section('title', 'Jurnal Manual')

@section('content')
@php
    $oldLines = old('lines');
    $initLines = is_array($oldLines) && count($oldLines) ? array_values($oldLines) : [
        ['account_id' => '', 'debit' => '', 'credit' => '', 'memo' => ''],
        ['account_id' => '', 'debit' => '', 'credit' => '', 'memo' => ''],
    ];
    $accountOptions = $accounts->map(fn ($a) => ['id' => $a->id, 'label' => $a->code . ' ' . $a->name . ' (' . $a->type_label . ')'])->values();
@endphp
<div class="max-w-5xl mx-auto space-y-6" x-data="journalForm()">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Jurnal Manual</h1>
            <p class="text-sm text-gray-500 mt-1">Penyesuaian, modal, hutang/piutang, penyusutan, dsb. Total debit harus sama dengan total kredit.</p>
        </div>
        <a href="{{ route('finance.accounting.journals.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-arrow-left"></i> Kembali</a>
    </div>

    @if($errors->any())
    <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">
        @foreach($errors->all() as $e)<div>&#9888; {{ $e }}</div>@endforeach
    </div>
    @endif

    <form method="POST" action="{{ route('finance.accounting.journals.store') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
        @csrf
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal *</label>
                <input type="date" name="journal_date" value="{{ old('journal_date', now()->toDateString()) }}" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div class="md:col-span-3">
                <label class="block text-xs font-medium text-gray-600 mb-1">Keterangan *</label>
                <input type="text" name="description" value="{{ old('description') }}" required maxlength="255" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="mis. Setoran modal pemilik">
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Akun</th>
                        <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase w-40">Debit</th>
                        <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase w-40">Kredit</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Memo</th>
                        <th class="px-3 py-2 w-10"></th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="(line, i) in lines" :key="line.key">
                        <tr class="border-b border-gray-100">
                            <td class="px-3 py-2">
                                <select :name="'lines[' + i + '][account_id]'" x-model="line.account_id" class="w-full border border-gray-300 rounded-lg px-2 py-2 text-sm">
                                    <option value="">— Pilih akun —</option>
                                    <template x-for="a in accounts" :key="a.id">
                                        <option :value="String(a.id)" x-text="a.label" :selected="String(a.id) === String(line.account_id)"></option>
                                    </template>
                                </select>
                            </td>
                            <td class="px-3 py-2"><input type="number" step="0.01" min="0" :name="'lines[' + i + '][debit]'" x-model="line.debit" @input="if (num(line.debit) > 0) line.credit = ''" class="w-full border border-gray-300 rounded-lg px-2 py-2 text-sm text-right"></td>
                            <td class="px-3 py-2"><input type="number" step="0.01" min="0" :name="'lines[' + i + '][credit]'" x-model="line.credit" @input="if (num(line.credit) > 0) line.debit = ''" class="w-full border border-gray-300 rounded-lg px-2 py-2 text-sm text-right"></td>
                            <td class="px-3 py-2"><input type="text" maxlength="255" :name="'lines[' + i + '][memo]'" x-model="line.memo" class="w-full border border-gray-300 rounded-lg px-2 py-2 text-sm"></td>
                            <td class="px-3 py-2 text-center">
                                <button type="button" @click="remove(i)" x-show="lines.length > 2" class="text-gray-400 hover:text-red-600" title="Hapus baris"><i class="fas fa-times"></i></button>
                            </td>
                        </tr>
                    </template>
                </tbody>
                <tfoot>
                    <tr class="bg-gray-50 font-semibold">
                        <td class="px-3 py-2">
                            <button type="button" @click="add()" class="text-sm text-blue-600 hover:underline"><i class="fas fa-plus"></i> Tambah baris</button>
                        </td>
                        <td class="px-3 py-2 text-right" x-text="rupiah(totalDebit)"></td>
                        <td class="px-3 py-2 text-right" x-text="rupiah(totalCredit)"></td>
                        <td class="px-3 py-2" colspan="2">
                            <span x-show="balanced" class="text-green-700 text-xs"><i class="fas fa-check-circle"></i> Seimbang</span>
                            <span x-show="!balanced" class="text-red-600 text-xs"><i class="fas fa-triangle-exclamation"></i> Selisih <span x-text="rupiah(Math.abs(totalDebit - totalCredit))"></span></span>
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="text-xs text-gray-400">Akun kas/bank tidak tersedia di sini — mutasi kas dicatat lewat Transaksi Kas agar saldo kas finance &amp; akuntansi tetap sama. Akun induk tidak bisa dipakai.</p>

        <div class="flex justify-end gap-2">
            <a href="{{ route('finance.accounting.journals.index') }}" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</a>
            <button type="submit" :disabled="!balanced" class="px-4 py-2 rounded-lg text-sm text-white disabled:opacity-50" style="background:#1d4ed8">Simpan Jurnal</button>
        </div>
    </form>
</div>

@push('scripts')
<script>
function journalForm() {
    let seq = 0;
    const mk = (l) => ({ key: ++seq, account_id: l && l.account_id ? String(l.account_id) : '', debit: l && l.debit ? l.debit : '', credit: l && l.credit ? l.credit : '', memo: l && l.memo ? l.memo : '' });
    return {
        accounts: @json($accountOptions),
        lines: @json($initLines).map(mk),
        num(v) { const n = parseFloat(v); return isNaN(n) ? 0 : n; },
        get totalDebit() { return Math.round(this.lines.reduce((s, l) => s + this.num(l.debit), 0) * 100) / 100; },
        get totalCredit() { return Math.round(this.lines.reduce((s, l) => s + this.num(l.credit), 0) * 100) / 100; },
        get balanced() { return this.totalDebit > 0 && Math.abs(this.totalDebit - this.totalCredit) < 0.005; },
        add() { this.lines.push(mk(null)); },
        remove(i) { this.lines.splice(i, 1); },
        rupiah(v) { return 'Rp ' + Math.round(v).toLocaleString('id-ID'); },
    };
}
</script>
@endpush
@endsection

@extends('layouts.app')

@section('title', 'Bagan Akun')

@section('content')
@php
    $typeColors = ['ASSET' => 'bg-blue-50 text-blue-800', 'LIABILITY' => 'bg-amber-50 text-amber-800', 'EQUITY' => 'bg-gray-100 text-gray-700', 'REVENUE' => 'bg-green-50 text-green-800', 'EXPENSE' => 'bg-red-50 text-red-800'];
    $parentOptions = $parents->map(fn ($p) => ['id' => $p->id, 'label' => $p->code . ' ' . $p->name, 'type' => $p->type])->values();
@endphp
<div class="space-y-6" x-data="accModal()">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Bagan Akun (COA)</h1>
            <p class="text-sm text-gray-500 mt-1">Daftar akun double-entry. Akun kas/bank &amp; akun kategori dibuat otomatis dari modul Finance.</p>
        </div>
        <button @click="openCreate()" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
            <i class="fas fa-plus"></i> Tambah Akun
        </button>
    </div>

    @include('finance.accounting._nav')

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())
    <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">
        @foreach($errors->all() as $e)<div>&#9888; {{ $e }}</div>@endforeach
    </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Kode</th>
                        <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Nama Akun</th>
                        <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Sumber</th>
                        <th class="px-5 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Saldo Awal</th>
                        <th class="px-5 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Saldo Saat Ini</th>
                        <th class="px-5 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-5 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($sections as $type => $sec)
                    <tr class="{{ $typeColors[$type] ?? 'bg-gray-50' }}">
                        <td colspan="4" class="px-5 py-2 text-xs font-semibold uppercase">{{ $sec['label'] }} <span class="font-normal normal-case">(saldo normal {{ in_array($type, ['ASSET', 'EXPENSE'], true) ? 'Debit' : 'Kredit' }})</span></td>
                        <td class="px-5 py-2 text-right text-xs font-semibold">{{ format_currency($sec['tree']['total']) }}</td>
                        <td colspan="2"></td>
                    </tr>
                    @forelse($sec['tree']['rows'] as $r)
                    @php
                        $a = $r['account'];
                        $payload = [
                            'id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'type' => $a->type,
                            'parent_id' => $a->parent_id, 'opening_balance' => (float) $a->opening_balance,
                            'description' => $a->description, 'is_active' => (bool) $a->is_active,
                            'is_cash' => (bool) $a->finance_account_id, 'is_system' => (bool) $a->system_key,
                        ];
                        $source = $a->finance_account_id ? 'Akun Kas & Bank' : ($a->finance_category_id ? 'Kategori: ' . ($a->financeCategory->name ?? '-') : ($a->system_key ? 'Sistem' : 'Manual'));
                    @endphp
                    <tr class="hover:bg-gray-50 {{ $a->is_active ? '' : 'opacity-60' }}">
                        <td class="px-5 py-2 font-mono text-gray-700 whitespace-nowrap">{{ $a->code }}</td>
                        <td class="px-5 py-2 text-gray-800 {{ $r['header'] ? 'font-semibold' : '' }}" style="padding-left: {{ 20 + $r['depth'] * 20 }}px">
                            {{ $a->name }}
                            @if($a->description)<div class="text-xs text-gray-400 font-normal">{{ $a->description }}</div>@endif
                        </td>
                        <td class="px-5 py-2 text-xs text-gray-500">{{ $source }}</td>
                        <td class="px-5 py-2 text-right text-gray-600">{{ abs((float) $a->opening_balance) >= 0.005 ? format_currency((float) $a->opening_balance) : '—' }}</td>
                        <td class="px-5 py-2 text-right {{ $r['header'] ? 'font-semibold' : '' }} {{ $r['amount'] < 0 ? 'text-red-600' : 'text-gray-800' }}">
                            <a href="{{ route('finance.accounting.ledger', ['account_id' => $a->id]) }}" class="hover:underline" title="Buku besar">{{ format_currency($r['amount']) }}</a>
                        </td>
                        <td class="px-5 py-2 text-center">
                            @if($a->is_active)<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Aktif</span>
                            @else<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500">Nonaktif</span>@endif
                        </td>
                        <td class="px-5 py-2">
                            <div class="flex items-center justify-end gap-1">
                                <button type="button" @click='openEdit(@json($payload))' class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Edit"><i class="fas fa-pen text-sm"></i></button>
                                @if(!$a->system_key && !$a->finance_account_id && !$r['header'] && (int) $a->lines_count === 0)
                                <form method="POST" action="{{ route('finance.accounting.accounts.destroy', $a) }}" onsubmit="return confirm('Hapus akun {{ $a->code }}?')">
                                    @csrf @method('DELETE')
                                    <button class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50" title="Hapus"><i class="fas fa-trash text-sm"></i></button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-5 py-3 text-center text-gray-400 text-xs">Belum ada akun.</td></tr>
                    @endforelse
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <p class="text-xs text-gray-400">Basis kas: jurnal dibuat otomatis dari Transaksi Kas (pemasukan → Dr Kas / Cr Pendapatan, pengeluaran → Dr Beban / Cr Kas, transfer → Dr Kas tujuan / Cr Kas asal). Kategori "Kasbon Karyawan" &amp; "Pelunasan Kasbon" memakai akun Piutang Karyawan. Ubah tipe akun kategori (mis. menjadi Aset) bila kategori tersebut sebenarnya pembelian aset. Saldo awal akun kas mengikuti menu Akun Kas &amp; Bank.</p>

    {{-- Modal tambah/edit --}}
    <div x-show="open" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="open=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>
                <h3 class="text-lg font-bold text-gray-800" x-text="editing ? 'Edit Akun' : 'Tambah Akun'"></h3>

                <template x-if="form.is_cash">
                    <p class="p-3 rounded-lg bg-blue-50 text-blue-800 text-xs">Akun kas/bank: nama, status &amp; saldo awal mengikuti menu Akun Kas &amp; Bank. Di sini hanya kode akun yang bisa diubah.</p>
                </template>

                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Kode *</label>
                        <input type="text" name="code" x-model="form.code" required maxlength="20" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="1-1400">
                    </div>
                    <div class="col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Nama Akun *</label>
                        <input type="text" name="name" x-model="form.name" :required="!form.is_cash" :disabled="form.is_cash" maxlength="150" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm disabled:bg-gray-100">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tipe *</label>
                        <select x-model="form.type" :disabled="form.is_cash || form.is_system" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm disabled:bg-gray-100">
                            @foreach(\App\Models\AccAccount::TYPES as $v => $l)
                            <option value="{{ $v }}">{{ $l }}</option>
                            @endforeach
                        </select>
                        {{-- select disabled tidak terkirim → kirim lewat hidden --}}
                        <input type="hidden" name="type" :value="form.type">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Akun Induk</label>
                        <select name="parent_id" x-model="form.parent_id" :disabled="form.is_cash" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm disabled:bg-gray-100">
                            <option value="">— Tanpa induk —</option>
                            <template x-for="p in parents.filter(p => p.type === form.type && p.id !== form.id)" :key="p.id">
                                <option :value="String(p.id)" x-text="p.label" :selected="String(p.id) === String(form.parent_id)"></option>
                            </template>
                        </select>
                    </div>
                </div>
                <div x-show="!form.is_cash && ['ASSET','LIABILITY','EQUITY'].includes(form.type)">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Saldo Awal</label>
                    <input type="number" step="0.01" name="opening_balance" x-model="form.opening_balance" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <p class="text-xs text-gray-400 mt-1">Dijurnal otomatis lawan akun 3-9000 Saldo Awal. Positif = sisi saldo normal akun.</p>
                </div>
                <div x-show="!form.is_cash">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Keterangan</label>
                    <input type="text" name="description" x-model="form.description" maxlength="255" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700" x-show="!form.is_cash">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" x-model="form.is_active"> Aktif
                </label>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="open=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
function accModal() {
    const blank = () => ({ id: null, code: '', name: '', type: 'ASSET', parent_id: '', opening_balance: 0, description: '', is_active: true, is_cash: false, is_system: false });
    return {
        open: false, editing: false, action: @json(route('finance.accounting.accounts.store')),
        parents: @json($parentOptions),
        form: blank(),
        openCreate() {
            this.editing = false;
            this.action = @json(route('finance.accounting.accounts.store'));
            this.form = blank();
            this.open = true;
        },
        openEdit(acc) {
            this.editing = true;
            this.action = @json(url('finance/akuntansi/akun')) + '/' + acc.id;
            this.form = Object.assign(blank(), acc, { parent_id: acc.parent_id ? String(acc.parent_id) : '', description: acc.description || '' });
            this.open = true;
        },
    };
}
</script>
@endpush
@endsection

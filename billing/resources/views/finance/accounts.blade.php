@extends('layouts.app')

@section('title', 'Akun Kas & Bank')

@section('content')
<div class="space-y-6" x-data="accountModal()">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Akun Kas &amp; Bank</h1>
            <p class="text-sm text-gray-500 mt-1">Kelola akun kas, rekening bank, dan e-wallet beserta saldonya</p>
        </div>
        <button @click="openCreate()" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
            <i class="fas fa-plus"></i> Tambah Akun
        </button>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Nama Akun</th>
                        <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Jenis</th>
                        <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Detail</th>
                        <th class="px-5 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Saldo Awal</th>
                        <th class="px-5 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Saldo Berjalan</th>
                        <th class="px-5 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-5 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($accounts as $acc)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-2 text-sm font-medium text-gray-800">{{ $acc->name }}</td>
                        <td class="px-5 py-2 text-sm text-gray-600">{{ $acc->type_label }}</td>
                        <td class="px-5 py-2 text-sm text-gray-500">
                            @if($acc->account_number)
                                <span class="font-mono">{{ $acc->account_number }}</span>
                                <span class="text-gray-400">{{ $acc->bank_name ? '· '.$acc->bank_name : '' }} {{ $acc->account_holder ? '· '.$acc->account_holder : '' }}</span>
                            @else <span class="text-gray-400">—</span> @endif
                        </td>
                        <td class="px-5 py-2 text-sm text-right text-gray-600">{{ format_currency($acc->opening_balance) }}</td>
                        <td class="px-5 py-2 text-sm text-right font-semibold {{ $acc->current_balance < 0 ? 'text-red-600' : 'text-gray-800' }}">{{ format_currency($acc->current_balance) }}</td>
                        <td class="px-5 py-2 text-center">
                            @if($acc->is_active)<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Aktif</span>
                            @else<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500">Nonaktif</span>@endif
                        </td>
                        <td class="px-5 py-2">
                            <div class="flex items-center justify-end gap-1">
                                <button @click='openEdit(@json($acc))' class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Edit"><i class="fas fa-pen text-sm"></i></button>
                                <form method="POST" action="{{ route('finance.accounts.destroy', $acc) }}" onsubmit="return confirm('Hapus akun ini?')">
                                    @csrf @method('DELETE')
                                    <button class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50" title="Hapus"><i class="fas fa-trash text-sm"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-5 py-8 text-center text-gray-400">Belum ada akun kas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal --}}
    <div x-show="open" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="open=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>
                <h3 class="text-lg font-bold text-gray-800" x-text="editing ? 'Edit Akun' : 'Tambah Akun'"></h3>

                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nama Akun *</label>
                    <input type="text" name="name" x-model="form.name" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jenis *</label>
                        <select name="type" x-model="form.type" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            <option value="cash">Kas Tunai</option>
                            <option value="bank">Rekening Bank</option>
                            <option value="ewallet">E-Wallet</option>
                            <option value="other">Lainnya</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Saldo Awal</label>
                        <input type="number" step="0.01" min="0" name="opening_balance" x-model="form.opening_balance" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3" x-show="form.type !== 'cash'">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Nama Bank / Provider</label>
                        <input type="text" name="bank_name" x-model="form.bank_name" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">No. Rekening</label>
                        <input type="text" name="account_number" x-model="form.account_number" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div class="col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Atas Nama</label>
                        <input type="text" name="account_holder" x-model="form.account_holder" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Keterangan</label>
                    <input type="text" name="notes" x-model="form.notes" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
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
function accountModal() {
    return {
        open: false, editing: false, action: '{{ route('finance.accounts.store') }}',
        form: { name:'', type:'cash', opening_balance:0, bank_name:'', account_number:'', account_holder:'', notes:'', is_active:true },
        openCreate() {
            this.editing = false; this.action = '{{ route('finance.accounts.store') }}';
            this.form = { name:'', type:'cash', opening_balance:0, bank_name:'', account_number:'', account_holder:'', notes:'', is_active:true };
            this.open = true;
        },
        openEdit(acc) {
            this.editing = true;
            this.action = '{{ url('finance/akun') }}/' + acc.id;
            this.form = { name:acc.name, type:acc.type, opening_balance:acc.opening_balance, bank_name:acc.bank_name||'', account_number:acc.account_number||'', account_holder:acc.account_holder||'', notes:acc.notes||'', is_active: !!acc.is_active };
            this.open = true;
        },
    };
}
</script>
@endpush
@endsection

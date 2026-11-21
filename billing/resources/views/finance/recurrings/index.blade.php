@extends('layouts.app')

@section('title', 'Biaya Rutin')

@section('content')
<div class="space-y-6" x-data="recurringModal()">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Biaya Rutin</h1>
            <p class="text-sm text-gray-500 mt-1">Transaksi berulang tiap bulan — dicatat otomatis ke Transaksi Kas pada tanggalnya</p>
        </div>
        @if($canEdit)
        <button @click="openCreate()" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
            <i class="fas fa-plus"></i> Tambah Biaya Rutin
        </button>
        @endif
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Pengeluaran Rutin / Bulan</p>
            <p class="text-xl font-bold text-red-600">{{ format_currency($monthlyExpense) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Pemasukan Rutin / Bulan</p>
            <p class="text-xl font-bold text-green-600">{{ format_currency($monthlyIncome) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Item Aktif</p>
            <p class="text-xl font-bold text-gray-800">{{ $recurrings->where('is_active', true)->count() }} <span class="text-sm font-normal text-gray-400">/ {{ $recurrings->count() }}</span></p>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tgl</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Keterangan</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tipe</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Akun</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Kategori</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Jumlah</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Bulan Ini</th>
                        @if($canEdit)<th class="px-4 py-2"></th>@endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($recurrings as $r)
                    <tr class="hover:bg-gray-50 {{ $r->is_active ? '' : 'opacity-60' }}">
                        <td class="px-4 py-3 text-sm text-gray-700">Tgl {{ $r->day_of_month }}</td>
                        <td class="px-4 py-3 text-sm text-gray-700">
                            {{ $r->description }}
                            @unless($r->is_active)<span class="ml-1 text-[10px] text-gray-400">(nonaktif)</span>@endunless
                        </td>
                        <td class="px-4 py-3 text-sm">
                            <span class="px-2 py-0.5 rounded-full text-xs {{ $r->type === 'income' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">{{ $r->type_label }}</span>
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-600">{{ $r->account->name ?? '-' }}</td>
                        <td class="px-4 py-3 text-sm text-gray-600">{{ $r->category->name ?? '-' }}</td>
                        <td class="px-4 py-3 text-sm text-right font-medium {{ $r->type === 'income' ? 'text-green-600' : 'text-red-600' }}">{{ format_currency((float) $r->amount) }}</td>
                        <td class="px-4 py-3 text-sm">
                            @if($r->last_generated_period === $period)
                                <span class="text-xs text-green-700"><i class="fas fa-check"></i> Tercatat</span>
                            @elseif($r->is_active)
                                <span class="text-xs text-amber-600"><i class="fas fa-clock"></i> Menunggu tgl {{ $r->day_of_month }}</span>
                            @else
                                <span class="text-xs text-gray-400">-</span>
                            @endif
                        </td>
                        @if($canEdit)
                        <td class="px-4 py-3">
                            <span class="flex items-center justify-end gap-1">
                                @if($r->last_generated_period !== $period)
                                <form method="POST" action="{{ route('finance.recurrings.generate', $r) }}" onsubmit="return confirm('Catat transaksi biaya rutin ini sekarang (tanggal hari ini)?')">
                                    @csrf
                                    <button class="px-2 py-1 rounded-lg text-xs text-white bg-green-600" title="Catat sekarang"><i class="fas fa-bolt"></i> Catat sekarang</button>
                                </form>
                                @endif
                                <button @click='openEdit(@json($r))' class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50"><i class="fas fa-pen text-xs"></i></button>
                                <form method="POST" action="{{ route('finance.recurrings.destroy', $r) }}" onsubmit="return confirm('Hapus biaya rutin ini? Transaksi yang sudah tercatat tidak ikut terhapus.')">
                                    @csrf @method('DELETE')
                                    <button class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50"><i class="fas fa-trash text-xs"></i></button>
                                </form>
                            </span>
                        </td>
                        @endif
                    </tr>
                    @empty
                    <tr><td colspan="{{ $canEdit ? 8 : 7 }}" class="px-4 py-8 text-center text-sm text-gray-400">Belum ada biaya rutin.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($canEdit)
    {{-- Modal --}}
    <div x-show="open" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="open=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>
                <h3 class="text-lg font-bold text-gray-800" x-text="editing ? 'Edit Biaya Rutin' : 'Tambah Biaya Rutin'"></h3>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Keterangan *</label>
                    <input type="text" name="description" x-model="form.description" required maxlength="255" placeholder="mis. Sewa kantor, Biaya upstream" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tipe *</label>
                        <select name="type" x-model="form.type" @change="form.category_id=''" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            <option value="expense">Pengeluaran</option>
                            <option value="income">Pemasukan</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal tiap bulan *</label>
                        <select name="day_of_month" x-model="form.day_of_month" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            @for($d = 1; $d <= 28; $d++)<option value="{{ $d }}">{{ $d }}</option>@endfor
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Akun *</label>
                    <select name="account_id" x-model="form.account_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="">— Pilih akun —</option>
                        @foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Kategori</label>
                    <select name="category_id" x-model="form.category_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="">— Tanpa kategori —</option>
                        @foreach($categories as $c)
                        <option value="{{ $c->id }}" x-show="form.type === '{{ $c->type }}'">{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Jumlah *</label>
                    <input type="number" name="amount" x-model="form.amount" required min="0.01" step="any" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="is_active" value="1" x-model="form.is_active"> Aktif (dicatat otomatis)
                </label>
                <p class="text-xs text-gray-400">Dicatat otomatis sekali per bulan saat tanggalnya tiba. Bila tanggal bulan ini sudah lewat saat item ditambahkan, pencatatan dimulai bulan depan — gunakan "Catat sekarang" bila perlu.</p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="open=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Simpan</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>

@push('scripts')
<script>
function recurringModal() {
    const blank = () => ({ description:'', type:'expense', day_of_month:'1', account_id:'', category_id:'', amount:'', is_active:true });
    return {
        open:false, editing:false, action:'{{ route('finance.recurrings.store') }}',
        form: blank(),
        openCreate() { this.editing=false; this.action='{{ route('finance.recurrings.store') }}'; this.form=blank(); this.open=true; },
        openEdit(r) {
            this.editing=true;
            this.action='{{ url('finance/biaya-rutin') }}/'+r.id;
            this.form={
                description:r.description, type:r.type, day_of_month:String(r.day_of_month),
                account_id:String(r.account_id), category_id:r.category_id ? String(r.category_id) : '',
                amount:r.amount, is_active:!!r.is_active,
            };
            this.open=true;
        },
    };
}
</script>
@endpush
@endsection

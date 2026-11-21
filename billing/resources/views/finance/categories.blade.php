@extends('layouts.app')

@section('title', 'Kategori Keuangan')

@section('content')
<div class="space-y-6" x-data="catModal()">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Kategori Keuangan</h1>
            <p class="text-sm text-gray-500 mt-1">Kategori untuk pemasukan dan pengeluaran</p>
        </div>
        <button @click="openCreate('expense')" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
            <i class="fas fa-plus"></i> Tambah Kategori
        </button>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        @foreach([['income','Pemasukan',$income,'green'],['expense','Pengeluaran',$expense,'red']] as [$type,$label,$list,$color])
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                <h2 class="text-sm font-semibold text-{{ $color }}-700"><i class="fas fa-circle text-[8px] mr-1"></i> {{ $label }}</h2>
                <button @click="openCreate('{{ $type }}')" class="text-xs text-blue-600 hover:underline"><i class="fas fa-plus"></i> Tambah</button>
            </div>
            <ul class="divide-y divide-gray-100">
                @forelse($list as $cat)
                <li class="px-5 py-2.5 flex items-center justify-between hover:bg-gray-50">
                    <span class="text-sm text-gray-700">{{ $cat->name }}
                        @unless($cat->is_active)<span class="ml-1 text-[10px] text-gray-400">(nonaktif)</span>@endunless
                    </span>
                    <span class="flex items-center gap-1">
                        <button @click='openEdit(@json($cat))' class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50"><i class="fas fa-pen text-xs"></i></button>
                        <form method="POST" action="{{ route('finance.categories.destroy', $cat) }}" onsubmit="return confirm('Hapus kategori ini?')">
                            @csrf @method('DELETE')
                            <button class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50"><i class="fas fa-trash text-xs"></i></button>
                        </form>
                    </span>
                </li>
                @empty
                <li class="px-5 py-6 text-center text-sm text-gray-400">Belum ada kategori.</li>
                @endforelse
            </ul>
        </div>
        @endforeach
    </div>

    {{-- Modal --}}
    <div x-show="open" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="open=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>
                <h3 class="text-lg font-bold text-gray-800" x-text="editing ? 'Edit Kategori' : 'Tambah Kategori'"></h3>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nama *</label>
                    <input type="text" name="name" x-model="form.name" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Tipe *</label>
                    <select name="type" x-model="form.type" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="income">Pemasukan</option>
                        <option value="expense">Pengeluaran</option>
                    </select>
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
function catModal() {
    return {
        open:false, editing:false, action:'{{ route('finance.categories.store') }}',
        form:{ name:'', type:'expense', is_active:true },
        openCreate(type) { this.editing=false; this.action='{{ route('finance.categories.store') }}'; this.form={name:'',type:type,is_active:true}; this.open=true; },
        openEdit(cat) { this.editing=true; this.action='{{ url('finance/kategori') }}/'+cat.id; this.form={name:cat.name,type:cat.type,is_active:!!cat.is_active}; this.open=true; },
    };
}
</script>
@endpush
@endsection

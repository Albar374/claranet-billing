@extends('layouts.app')
@section('title', 'Pengaturan Bagi Hasil')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Pengaturan Bagi Hasil</span>
@endsection

@section('content')
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Pengaturan Bagi Hasil</h1>
        <p class="text-gray-500 text-sm mt-1">Kelola beban biaya pemotongan dan PPH 21 untuk perhitungan pendapatan reseller.</p>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

        {{-- Kolom kiri: Tambah + PPH 21 --}}
        <div class="space-y-4">

            {{-- Tambah Beban --}}
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <h2 class="font-semibold text-gray-800 mb-4">Tambah Beban Biaya</h2>
                <form method="POST" action="{{ route('kemitraan.deductions.store') }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Nama Beban</label>
                        <input type="text" name="name" required placeholder="cth: Biaya Operasional"
                               value="{{ old('name') }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        @error('name')<p class="text-xs text-red-500 mt-0.5">{{ $message }}</p>@enderror
                    </div>

                    {{-- Toggle Tipe --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Tipe Pemotongan</label>
                        <div class="flex rounded-lg border border-gray-300 overflow-hidden text-sm">
                            <label class="flex-1 text-center cursor-pointer">
                                <input type="radio" name="value_type" value="percent" class="sr-only" checked
                                       onchange="addToggleType(this.value)">
                                <span id="add-tab-percent" class="block px-3 py-2 font-medium bg-blue-600 text-white transition-colors">
                                    % Persen
                                </span>
                            </label>
                            <label class="flex-1 text-center cursor-pointer">
                                <input type="radio" name="value_type" value="nominal" class="sr-only"
                                       onchange="addToggleType(this.value)">
                                <span id="add-tab-nominal" class="block px-3 py-2 font-medium bg-white text-gray-600 transition-colors">
                                    Rp Nominal
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="flex gap-2">
                        {{-- Input persen --}}
                        <div class="flex-1" id="add-field-percent">
                            <label class="block text-xs font-medium text-gray-500 mb-1">Persentase (%)</label>
                            <input type="number" name="percent" min="0" max="100" step="0.01"
                                   placeholder="0.00" value="{{ old('percent') }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-right focus:outline-none focus:ring-2 focus:ring-blue-500">
                            @error('percent')<p class="text-xs text-red-500 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                        {{-- Input nominal --}}
                        <div class="flex-1 hidden" id="add-field-nominal">
                            <label class="block text-xs font-medium text-gray-500 mb-1">Nominal (Rp)</label>
                            <input type="number" name="nominal" min="0" step="100"
                                   placeholder="0" value="{{ old('nominal') }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-right focus:outline-none focus:ring-2 focus:ring-blue-500">
                            @error('nominal')<p class="text-xs text-red-500 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                        <div class="w-20">
                            <label class="block text-xs font-medium text-gray-500 mb-1">Urutan</label>
                            <input type="number" name="sort_order" min="0" placeholder="0" value="{{ old('sort_order', 0) }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-right focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                    </div>
                    <div class="flex items-center justify-between">
                        <label class="flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
                            <input type="checkbox" name="is_active" value="1" checked
                                   class="w-4 h-4 text-blue-600 rounded border-gray-300">
                            Aktif
                        </label>
                        <button type="submit"
                                class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
                            <i class="fas fa-plus mr-1"></i> Tambah
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Tabel Beban Biaya --}}
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3 border-b border-gray-200 flex items-center justify-between">
                <h2 class="font-semibold text-gray-800">Daftar Beban Biaya</h2>
                <span class="text-xs text-gray-400">{{ $deductions->count() }} beban</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 border-b border-gray-200">
                        <tr>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Nama Beban</th>
                            <th class="px-4 py-2.5 text-right text-xs font-semibold text-gray-500 uppercase tracking-wide">Nilai</th>
                            <th class="px-4 py-2.5 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide">Status</th>
                            <th class="px-4 py-2.5 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide">Urutan</th>
                            <th class="px-4 py-2.5 w-20"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($deductions as $d)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2.5">
                                <span class="font-medium text-gray-800">{{ $d->name }}</span>
                                <span class="ml-1.5 text-[10px] px-1.5 py-0.5 rounded font-medium
                                    {{ $d->value_type === 'nominal' ? 'bg-purple-100 text-purple-600' : 'bg-blue-100 text-blue-600' }}">
                                    {{ $d->value_type === 'nominal' ? 'Nominal' : 'Persen' }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                @if($d->value_type === 'nominal')
                                    <span class="font-mono font-semibold text-purple-700">
                                        Rp {{ number_format($d->nominal, 0, ',', '.') }}
                                    </span>
                                @else
                                    <span class="font-mono font-semibold text-blue-700">
                                        {{ rtrim(rtrim(number_format($d->percent, 2, ',', '.'), '0'), ',') }}%
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-center">
                                @if($d->is_active)
                                    <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-green-100 text-green-700">Aktif</span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-gray-100 text-gray-500">Nonaktif</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-center text-gray-400 text-xs">{{ $d->sort_order }}</td>
                            <td class="px-4 py-2.5">
                                <div class="flex items-center gap-2 justify-end">
                                    <button type="button"
                                            onclick="openEditModal({{ $d->id }}, '{{ addslashes($d->name) }}', '{{ $d->value_type }}', {{ $d->percent }}, {{ $d->nominal }}, {{ $d->sort_order }}, {{ $d->is_active ? 1 : 0 }})"
                                            class="p-1.5 text-gray-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors" title="Edit">
                                        <i class="fas fa-edit text-xs"></i>
                                    </button>
                                    <form method="POST" action="{{ route('kemitraan.deductions.destroy', $d) }}"
                                          onsubmit="return confirm('Hapus beban \'{{ addslashes($d->name) }}\'?')">
                                        @csrf @method('DELETE')
                                        <button type="submit"
                                                class="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors" title="Hapus">
                                            <i class="fas fa-trash text-xs"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="text-center py-12 text-gray-400">
                                <i class="fas fa-sliders text-3xl mb-2 block"></i>
                                Belum ada beban biaya.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                    @if($deductions->where('is_active', true)->where('value_type', 'percent')->isNotEmpty())
                    <tfoot class="bg-gray-50 border-t-2 border-gray-200">
                        <tr>
                            <td class="px-4 py-2.5 text-xs font-bold text-gray-500 uppercase">Total Pemotongan Aktif (Persen)</td>
                            <td class="px-4 py-2.5 text-right font-mono font-bold text-red-600">
                                {{ rtrim(rtrim(number_format($deductions->where('is_active', true)->where('value_type', 'percent')->sum('percent'), 2, ',', '.'), '0'), ',') }}%
                            </td>
                            <td colspan="3"></td>
                        </tr>
                    </tfoot>
                    @endif
                </table>
            </div>
        </div>

    </div>
</div>

{{-- Modal Edit --}}
<div id="modal-edit-deduction" class="hidden fixed inset-0 flex items-center justify-center p-4"
     style="z-index:99999;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeEditModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-bold text-gray-800 text-lg">Edit Beban Biaya</h3>
            <button onclick="closeEditModal()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <form id="form-edit-deduction" method="POST">
            @csrf @method('PUT')
            <div class="space-y-4">
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Nama Beban</label>
                    <input type="text" id="edit-name" name="name" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                {{-- Toggle Tipe --}}
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Tipe Pemotongan</label>
                    <div class="flex rounded-lg border border-gray-300 overflow-hidden text-sm">
                        <label class="flex-1 text-center cursor-pointer">
                            <input type="radio" id="edit-type-percent" name="value_type" value="percent" class="sr-only"
                                   onchange="editToggleType('percent')">
                            <span id="edit-tab-percent" class="block px-3 py-2 font-medium transition-colors">% Persen</span>
                        </label>
                        <label class="flex-1 text-center cursor-pointer">
                            <input type="radio" id="edit-type-nominal" name="value_type" value="nominal" class="sr-only"
                                   onchange="editToggleType('nominal')">
                            <span id="edit-tab-nominal" class="block px-3 py-2 font-medium transition-colors">Rp Nominal</span>
                        </label>
                    </div>
                </div>

                <div class="flex gap-3">
                    <div class="flex-1" id="edit-field-percent">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Persentase (%)</label>
                        <input type="number" id="edit-percent" name="percent" min="0" max="100" step="0.01"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-right font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div class="flex-1 hidden" id="edit-field-nominal">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Nominal (Rp)</label>
                        <input type="number" id="edit-nominal" name="nominal" min="0" step="100"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-right font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div class="w-24">
                        <label class="block text-xs font-medium text-gray-500 mb-1">Urutan</label>
                        <input type="number" id="edit-sort" name="sort_order" min="0"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-right focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" id="edit-active" name="is_active" value="1"
                           class="w-4 h-4 text-blue-600 rounded border-gray-300">
                    <span class="text-sm text-gray-700">Aktif</span>
                </label>
            </div>
            <div class="flex gap-3 mt-6">
                <button type="submit"
                        class="flex-1 px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
                <button type="button" onclick="closeEditModal()"
                        class="px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                    Batal
                </button>
            </div>
        </form>
    </div>
</div>

@endsection

<script>
const baseUrl = '{{ rtrim(route("kemitraan.deductions", []), "/") }}';

/* ── Form Tambah ─────────────────────────────── */
function addToggleType(type) {
    const isNominal = type === 'nominal';
    document.getElementById('add-field-percent').classList.toggle('hidden', isNominal);
    document.getElementById('add-field-nominal').classList.toggle('hidden', !isNominal);
    document.getElementById('add-tab-percent').className = 'block px-3 py-2 font-medium transition-colors ' +
        (!isNominal ? 'bg-blue-600 text-white' : 'bg-white text-gray-600');
    document.getElementById('add-tab-nominal').className = 'block px-3 py-2 font-medium transition-colors ' +
        (isNominal  ? 'bg-purple-600 text-white' : 'bg-white text-gray-600');
}

/* ── Form Edit ───────────────────────────────── */
function editToggleType(type) {
    const isNominal = type === 'nominal';
    document.getElementById('edit-field-percent').classList.toggle('hidden', isNominal);
    document.getElementById('edit-field-nominal').classList.toggle('hidden', !isNominal);
    document.getElementById('edit-tab-percent').className = 'block px-3 py-2 font-medium transition-colors ' +
        (!isNominal ? 'bg-blue-600 text-white' : 'bg-white text-gray-600');
    document.getElementById('edit-tab-nominal').className = 'block px-3 py-2 font-medium transition-colors ' +
        (isNominal  ? 'bg-purple-600 text-white' : 'bg-white text-gray-600');
}

function openEditModal(id, name, valueType, percent, nominal, sort, isActive) {
    document.getElementById('form-edit-deduction').action = baseUrl + '/' + id;
    document.getElementById('edit-name').value    = name;
    document.getElementById('edit-percent').value = percent;
    document.getElementById('edit-nominal').value = nominal;
    document.getElementById('edit-sort').value    = sort;
    document.getElementById('edit-active').checked = isActive === 1;

    // Set radio
    document.getElementById('edit-type-' + valueType).checked = true;
    editToggleType(valueType);

    document.getElementById('modal-edit-deduction').classList.remove('hidden');
    setTimeout(() => document.getElementById('edit-name').focus(), 50);
}

function closeEditModal() {
    document.getElementById('modal-edit-deduction').classList.add('hidden');
}

document.addEventListener('keydown', e => { if (e.key === 'Escape') closeEditModal(); });
</script>

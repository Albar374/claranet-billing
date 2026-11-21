@extends('layouts.app')

@section('title', 'Rekening Bank')

@section('content')
<div class="space-y-6">

    {{-- Header --}}
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Rekening Bank</h1>
            <p class="text-sm text-gray-500 mt-1">Kelola daftar rekening bank untuk pembayaran pelanggan</p>
        </div>
        <button onclick="openModal()" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
            <i class="fas fa-plus"></i> Tambah Rekening
        </button>
    </div>

    {{-- Flash --}}
    @if(session('success'))
    <div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>
    @endif

    {{-- Tabel --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-5 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase w-10">No</th>
                        <th class="px-5 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama Bank</th>
                        <th class="px-5 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nomor Rekening</th>
                        <th class="px-5 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Atas Nama</th>
                        <th class="px-5 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Keterangan</th>
                        <th class="px-5 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-5 py-1.5"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($accounts as $i => $acc)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-5 py-1.5 text-sm text-gray-400">{{ $i + 1 }}</td>
                        <td class="px-5 py-1.5 text-sm font-medium text-gray-800">
                            <span class="inline-flex items-center gap-1.5">
                                <i class="fas fa-building-columns text-blue-400"></i> {{ $acc->bank_name }}
                            </span>
                        </td>
                        <td class="px-5 py-1.5 text-sm font-mono font-semibold text-gray-800 tracking-wider">{{ $acc->account_number }}</td>
                        <td class="px-5 py-1.5 text-sm text-gray-600">{{ $acc->account_name }}</td>
                        <td class="px-5 py-1.5 text-sm text-gray-400">{{ $acc->notes ?? '—' }}</td>
                        <td class="px-5 py-1.5">
                            @if($acc->is_active)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">
                                <i class="fas fa-circle text-[6px]"></i> Aktif
                            </span>
                            @else
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500">
                                <i class="fas fa-circle text-[6px]"></i> Nonaktif
                            </span>
                            @endif
                        </td>
                        <td class="px-5 py-1.5">
                            <div class="flex items-center gap-1">
                                <button onclick="openEdit({{ $acc->id }}, {{ json_encode($acc) }})"
                                    class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Edit">
                                    <i class="fas fa-pen text-sm"></i>
                                </button>
                                <button type="button" onclick="deleteAccount({{ $acc->id }}, {{ json_encode($acc->bank_name) }})"
                                    class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50" title="Hapus">
                                    <i class="fas fa-trash text-sm"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-5 py-12 text-center">
                            <i class="fas fa-building-columns text-gray-300 text-4xl mb-3 block"></i>
                            <p class="text-gray-500 text-sm">Belum ada rekening bank</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Modal Tambah / Edit --}}
<div id="modal-rekening" class="fixed inset-0 z-50 flex items-center justify-center hidden">
    <div class="absolute inset-0 bg-black/40" onclick="closeModal()"></div>
    <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-md mx-4">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 id="modal-title" class="text-lg font-semibold text-gray-800">Tambah Rekening</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="modal-form" method="POST" action="{{ route('bank-accounts.store') }}">
            @csrf
            <span id="method-field"></span>
            <div class="p-5 space-y-3">

                <div>
                    <label class="block text-xs font-semibold text-gray-500 mb-1">Nama Bank <span class="text-red-500">*</span></label>
                    <input type="text" name="bank_name" required placeholder="cth: Bank BCA, Mandiri, BRI..."
                        class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-500 mb-1">Nomor Rekening <span class="text-red-500">*</span></label>
                    <input type="text" name="account_number" required placeholder="cth: 1234567890"
                        class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-500 mb-1">Atas Nama <span class="text-red-500">*</span></label>
                    <input type="text" name="account_name" required placeholder="cth: PT Pandawa Net"
                        class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-500 mb-1">Keterangan</label>
                    <input type="text" name="notes" placeholder="opsional"
                        class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                <div class="flex items-center gap-2 pt-1">
                    <input type="checkbox" name="is_active" value="1" id="chk-active" checked
                        class="w-4 h-4 text-blue-600 rounded border-gray-300">
                    <label for="chk-active" class="text-sm text-gray-700">Rekening aktif</label>
                </div>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-3">
                <button type="button" onclick="closeModal()"
                    class="px-4 py-2 text-sm text-gray-600 bg-gray-100 rounded-xl hover:bg-gray-200">Batal</button>
                <button type="submit"
                    style="background:#1d4ed8;color:#fff;padding:8px 20px;border-radius:12px;font-size:14px;font-weight:600;border:none;cursor:pointer">
                    Simpan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
const modal = document.getElementById('modal-rekening');
const form  = document.getElementById('modal-form');

function openModal() {
    document.getElementById('modal-title').textContent = 'Tambah Rekening';
    form.action = '{{ route('bank-accounts.store') }}';
    document.getElementById('method-field').innerHTML = '';
    form.reset();
    document.getElementById('chk-active').checked = true;
    modal.classList.remove('hidden');
}

function openEdit(id, data) {
    document.getElementById('modal-title').textContent = 'Edit Rekening';
    form.action = `/bank-accounts/${id}`;
    document.getElementById('method-field').innerHTML =
        '<input type="hidden" name="_method" value="PUT">';
    form.reset();

    form.bank_name.value      = data.bank_name;
    form.account_number.value = data.account_number;
    form.account_name.value   = data.account_name;
    form.notes.value          = data.notes ?? '';
    document.getElementById('chk-active').checked = !!data.is_active;
    modal.classList.remove('hidden');
}

function deleteAccount(id, name) {
    // Pakai confirmDialog async: window.confirm di-override app (selalu return false) → pola
    // `if (!confirm()) return;` tak jalan. Submit dilakukan di callback OK.
    const doDelete = () => {
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = `/bank-accounts/${id}`;
        f.innerHTML = `<input type="hidden" name="_token" value="{{ csrf_token() }}">
                       <input type="hidden" name="_method" value="DELETE">`;
        document.body.appendChild(f);
        f.submit();
    };
    if (typeof confirmDialog === 'function') {
        confirmDialog(`Hapus rekening "${name}"?`, doDelete);
    } else {
        doDelete();
    }
}

function closeModal() { modal.classList.add('hidden'); }
</script>
@endsection

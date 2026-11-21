@extends('layouts.reseller-portal')
@section('title', 'Manajemen Teknisi')
@section('header', 'Manajemen Teknisi')

@section('content')
@php
    $summary   = $summary ?? [];
    $monthName = now()->locale('id')->isoFormat('MMMM YYYY');
    $totOpen   = collect($summary)->sum(fn ($s) => (int) $s->open_count);
    $totWait   = collect($summary)->sum(fn ($s) => (int) $s->waiting_count);
    $totDone   = collect($summary)->sum(fn ($s) => (int) $s->done_month);
    // Modal yang perlu dibuka ulang setelah validasi gagal.
    $reopen    = old('_form');
@endphp
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <p class="text-sm text-gray-500">Kelola teknisi yang bertugas di area reseller Anda. Akun teknisi dipakai login di portal teknisi &amp; aplikasi Android (username atau email + password).</p>
        </div>
        <button onclick="openModal()" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Tambah Teknisi
        </button>
    </div>

    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif
    @if($errors->any())
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <ul class="list-disc list-inside space-y-0.5">
            @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
        </ul>
    </div>
    @endif

    {{-- Ringkasan bulan ini --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">Teknisi Aktif</p>
            <p class="text-xl font-bold text-gray-800">{{ $teknisi->where('is_active', true)->count() }}<span class="text-sm font-normal text-gray-400"> / {{ $teknisi->count() }}</span></p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">Tiket Berjalan</p>
            <p class="text-xl font-bold text-amber-600">{{ $totOpen }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">Menunggu Ditutup</p>
            <p class="text-xl font-bold text-blue-600">{{ $totWait }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">Selesai {{ $monthName }}</p>
            <p class="text-xl font-bold text-emerald-600">{{ $totDone }}</p>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
        <table class="w-full">
            <thead>
                <tr class="border-b border-gray-100 bg-gray-50">
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Login</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">HP / WA</th>
                    <th class="px-5 py-3 text-center text-xs font-semibold text-gray-500 uppercase">Berjalan</th>
                    <th class="px-5 py-3 text-center text-xs font-semibold text-gray-500 uppercase whitespace-nowrap">Selesai Bln Ini</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($teknisi as $tek)
                @php $s = $summary[$tek->id] ?? null; @endphp
                <tr class="hover:bg-gray-50">
                    <td class="px-5 py-3">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-lg bg-blue-100 flex items-center justify-center text-blue-600 font-bold text-sm">
                                {{ strtoupper(substr($tek->name, 0, 1)) }}
                            </div>
                            <div>
                                <span class="text-sm font-medium text-gray-800">{{ $tek->name }}</span>
                                @if($tek->last_login)
                                <div class="text-[11px] text-gray-400">Login terakhir {{ $tek->last_login->diffForHumans() }}</div>
                                @else
                                <div class="text-[11px] text-gray-400">Belum pernah login</div>
                                @endif
                            </div>
                        </div>
                    </td>
                    <td class="px-5 py-3">
                        @if($tek->username)
                        <div class="text-sm text-gray-800 font-mono">{{ $tek->username }}</div>
                        @endif
                        @if($tek->email && !str_ends_with($tek->email, '@teknisi.local'))
                        <div class="text-xs text-gray-400">{{ $tek->email }}</div>
                        @endif
                    </td>
                    <td class="px-5 py-3 text-sm text-gray-600">{{ $tek->phone ?: '-' }}</td>
                    <td class="px-5 py-3 text-center">
                        <span class="text-sm font-semibold {{ ($s->open_count ?? 0) > 0 ? 'text-amber-600' : 'text-gray-400' }}">{{ (int) ($s->open_count ?? 0) }}</span>
                        @if(($s->waiting_count ?? 0) > 0)
                        <div class="text-[11px] text-blue-600" title="Sudah diselesaikan teknisi, menunggu Anda menutup tiket">+{{ (int) $s->waiting_count }} tunggu tutup</div>
                        @endif
                    </td>
                    <td class="px-5 py-3 text-center">
                        <span class="text-sm font-semibold {{ ($s->done_month ?? 0) > 0 ? 'text-emerald-600' : 'text-gray-400' }}">{{ (int) ($s->done_month ?? 0) }}</span>
                        @if(($s->done_month ?? 0) > 0)
                        <div class="text-[11px] text-gray-400">{{ (int) $s->done_install }} pasang · {{ (int) $s->done_complaint }} gangguan</div>
                        @endif
                    </td>
                    <td class="px-5 py-3">
                        @if($tek->is_active)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Aktif</span>
                        @else
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600">Nonaktif</span>
                        @endif
                    </td>
                    <td class="px-5 py-3">
                        <div class="flex items-center justify-end gap-2">
                            <button type="button"
                                    data-id="{{ $tek->id }}"
                                    data-name="{{ $tek->name }}"
                                    data-username="{{ $tek->username }}"
                                    data-email="{{ str_ends_with((string) $tek->email, '@teknisi.local') ? '' : $tek->email }}"
                                    data-phone="{{ $tek->phone }}"
                                    data-active="{{ $tek->is_active ? '1' : '0' }}"
                                    onclick="openEditModal(this)"
                                    class="px-3 py-1.5 text-xs font-medium bg-amber-50 text-amber-700 rounded-lg hover:bg-amber-100 transition-colors">
                                <i class="fas fa-pen mr-1"></i> Edit
                            </button>
                            <form method="POST" action="{{ route('reseller.teknisi.destroy', $tek) }}"
                                  onsubmit="return confirm(@js('Hapus teknisi ' . $tek->name . ' dari daftar Anda? Akun loginnya akan dinonaktifkan.'))">
                                @csrf @method('DELETE')
                                <button type="submit" class="px-3 py-1.5 text-xs font-medium bg-red-50 text-red-700 rounded-lg hover:bg-red-100 transition-colors">
                                    <i class="fas fa-trash mr-1"></i> Hapus
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-5 py-12 text-center text-gray-400 text-sm">
                    <i class="fas fa-hard-hat text-3xl text-gray-200 mb-3 block"></i>
                    Belum ada teknisi terdaftar.
                </td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

</div>

{{-- Modal Tambah --}}
<div id="modal-tambah" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-black/40"
     onclick="if(event.target===this)closeModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[92vh] overflow-y-auto" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <p class="text-sm font-semibold text-gray-800"><i class="fas fa-hard-hat text-blue-500 mr-2"></i>Tambah Teknisi</p>
            <button type="button" onclick="closeModal()" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100"><i class="fas fa-times text-sm"></i></button>
        </div>
        <form method="POST" action="{{ route('reseller.teknisi.store') }}">
            @csrf
            <input type="hidden" name="_form" value="create">
            <div class="px-6 py-5 space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Nama Lengkap <span class="text-red-500">*</span></label>
                    <input type="text" name="name" required maxlength="150" value="{{ $reopen === 'create' ? old('name') : '' }}" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-400" placeholder="Budi Santoso">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Username Login</label>
                    <input type="text" name="username" maxlength="50" pattern="[A-Za-z0-9._\-]+" value="{{ $reopen === 'create' ? old('username') : '' }}" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-400" placeholder="budi.teknisi" autocomplete="off">
                    <p class="text-[11px] text-gray-400 mt-1">Tanpa spasi. Kosongkan untuk dibuat otomatis dari email/nama.</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Email <span class="text-gray-400 font-normal">(opsional)</span></label>
                    <input type="email" name="email" value="{{ $reopen === 'create' ? old('email') : '' }}" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-400" placeholder="teknisi@email.com">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">No. HP / WhatsApp</label>
                    <input type="text" name="phone" maxlength="20" inputmode="tel" value="{{ $reopen === 'create' ? old('phone') : '' }}" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-400" placeholder="0812xxxxxxx">
                    <p class="text-[11px] text-gray-400 mt-1">Dipakai untuk notifikasi WhatsApp saat teknisi ditugaskan.</p>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">Password <span class="text-red-500">*</span></label>
                        <input type="password" name="password" required minlength="6" autocomplete="new-password" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">Konfirmasi <span class="text-red-500">*</span></label>
                        <input type="password" name="password_confirmation" required minlength="6" autocomplete="new-password" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" id="create-active" value="1" checked class="w-4 h-4 rounded accent-blue-600">
                    <label for="create-active" class="text-sm text-gray-700">Akun aktif (bisa login)</label>
                </div>
            </div>
            <div class="flex gap-3 px-6 pb-6">
                <button type="button" onclick="closeModal()" class="flex-1 px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200">Batal</button>
                <button type="submit" class="flex-[2] px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700"><i class="fas fa-save mr-1.5"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit --}}
<div id="modal-edit" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-black/40"
     onclick="if(event.target===this)closeEditModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[92vh] overflow-y-auto" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <p class="text-sm font-semibold text-gray-800"><i class="fas fa-pen text-amber-500 mr-2"></i>Edit Teknisi</p>
            <button type="button" onclick="closeEditModal()" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100"><i class="fas fa-times text-sm"></i></button>
        </div>
        <form method="POST" id="form-edit" action="">
            @csrf @method('PUT')
            <input type="hidden" name="_form" id="edit-form-key" value="">
            <div class="px-6 py-5 space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Nama Lengkap <span class="text-red-500">*</span></label>
                    <input type="text" name="name" id="edit-name" required maxlength="150" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-400">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Username Login</label>
                    <input type="text" name="username" id="edit-username" maxlength="50" pattern="[A-Za-z0-9._\-]+" autocomplete="off" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-amber-400">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Email <span class="text-gray-400 font-normal">(opsional)</span></label>
                    <input type="email" name="email" id="edit-email" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-400">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">No. HP / WhatsApp</label>
                    <input type="text" name="phone" id="edit-phone" maxlength="20" inputmode="tel" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-400">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">Reset Password <span class="text-gray-400 font-normal">(opsional)</span></label>
                        <input type="password" name="password" minlength="6" autocomplete="new-password" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-400">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">Konfirmasi</label>
                        <input type="password" name="password_confirmation" minlength="6" autocomplete="new-password" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-400">
                    </div>
                </div>
                <p class="text-[11px] text-gray-400 -mt-2">Kosongkan jika tidak ingin mengganti password. Reset password / nonaktifkan akan mengeluarkan teknisi dari aplikasi.</p>
                <div class="flex items-center gap-3">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" id="edit-active" value="1" class="w-4 h-4 rounded accent-blue-600">
                    <label for="edit-active" class="text-sm text-gray-700">Akun aktif (bisa login)</label>
                </div>
            </div>
            <div class="flex gap-3 px-6 pb-6">
                <button type="button" onclick="closeEditModal()" class="flex-1 px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200">Batal</button>
                <button type="submit" class="flex-[2] px-4 py-2.5 bg-amber-600 text-white text-sm font-semibold rounded-xl hover:bg-amber-700"><i class="fas fa-save mr-1.5"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
var TEKNISI_UPDATE_URL = @js(route('reseller.teknisi.update', ['user' => '__ID__']));
function openModal() { document.getElementById('modal-tambah').classList.remove('hidden'); }
function closeModal() { document.getElementById('modal-tambah').classList.add('hidden'); }
function fillEdit(d) {
    document.getElementById('form-edit').action = TEKNISI_UPDATE_URL.replace('__ID__', d.id);
    document.getElementById('edit-form-key').value = 'edit:' + d.id;
    document.getElementById('edit-name').value     = d.name || '';
    document.getElementById('edit-username').value = d.username || '';
    document.getElementById('edit-email').value    = d.email || '';
    document.getElementById('edit-phone').value    = d.phone || '';
    document.getElementById('edit-active').checked = d.active === '1' || d.active === true;
    document.getElementById('modal-edit').classList.remove('hidden');
}
function openEditModal(btn) { fillEdit(btn.dataset); }
function closeEditModal() { document.getElementById('modal-edit').classList.add('hidden'); }

// Validasi gagal → buka lagi modal yang tadi dikirim beserta isian sebelumnya.
@if($reopen === 'create')
openModal();
@elseif(is_string($reopen) && str_starts_with($reopen, 'edit:'))
fillEdit({
    id: @js((int) substr($reopen, 5)),
    name: @js(old('name')), username: @js(old('username')), email: @js(old('email')),
    phone: @js(old('phone')), active: @js(old('is_active') ? '1' : '0')
});
@endif
</script>
@endpush
@endsection

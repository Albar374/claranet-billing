@extends('layouts.app')
@section('title', 'Request Pemasangan')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-file-signature mr-1"></i> Request Pemasangan</span>
@endsection

@section('content')
@php
    // Nama perusahaan A/B dari setting (default: Pandawa Net / Pandawa Global).
    $companyA = setting('company_a_name') ?: 'Pandawa Net';
    $companyB = setting('company_b_name') ?: 'Pandawa Global';
@endphp
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Request Pemasangan</h1>
            <p class="text-gray-500 text-sm mt-1">Permintaan pemasangan yang masuk dari landing page</p>
        </div>
        @if(\Illuminate\Support\Facades\Route::has('signup.form'))
        @php $signupOn = \App\Services\Signup\SignupService::enabled(); @endphp
        <button type="button" onclick="document.getElementById('signup-link-modal').classList.remove('hidden')"
                class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium rounded-xl bg-purple-600 text-white hover:bg-purple-700">
            <i class="fas fa-link"></i> Link Pendaftaran
            <span class="ml-1 px-1.5 py-0.5 rounded-md text-[10px] font-bold {{ $signupOn ? 'bg-green-500' : 'bg-red-500' }}">
                {{ $signupOn ? 'AKTIF' : 'DITUTUP' }}
            </span>
        </button>
        @endif
    </div>

    @if(\Illuminate\Support\Facades\Route::has('signup.form'))
    @include('installation-requests._signup-link-modal')
    @endif

    @if(session('success'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif

    {{-- Filter --}}
    <form method="GET" class="flex flex-wrap gap-2 items-center">
        <div class="relative">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs pointer-events-none"></i>
            <input type="text" name="search" value="{{ request('search') }}"
                   placeholder="Cari nama / nomor / alamat..."
                   class="pl-8 pr-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 w-56">
        </div>
        <select name="status" class="px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="">Semua Status</option>
            <option value="pending"   {{ request('status') === 'pending'    ? 'selected' : '' }}>Pending</option>
            <option value="processed" {{ request('status') === 'processed'  ? 'selected' : '' }}>Diproses</option>
            <option value="rejected"  {{ request('status') === 'rejected'   ? 'selected' : '' }}>Ditolak</option>
        </select>
        <select name="per_page" onchange="this.form.submit()" class="px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            @foreach([10,25,50,100] as $pp)
            <option value="{{ $pp }}" {{ (int) request('per_page', 20) === $pp ? 'selected' : '' }}>{{ $pp }} / hal</option>
            @endforeach
        </select>
        <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm rounded-xl hover:bg-blue-700">Cari</button>
        @if(request('search') || request('status'))
        <a href="{{ route('installation-requests.index') }}" class="px-4 py-2 bg-gray-100 text-gray-600 text-sm rounded-xl hover:bg-gray-200">Reset</a>
        @endif
        @if(\Illuminate\Support\Facades\Route::has('installation-requests.export') && !auth()->user()?->hidesNominal())
        <a href="{{ route('installation-requests.export', request()->only('search', 'status')) }}" class="inline-flex items-center gap-1.5 px-4 py-2 bg-green-600 text-white text-sm rounded-xl hover:bg-green-700">
            <i class="fas fa-file-excel"></i> Ekspor Excel
        </a>
        @endif
    </form>

    {{-- Bulk action bar (muncul saat ada baris tercentang) --}}
    <div id="ir-bulk-bar" class="hidden items-center gap-3 px-4 py-2.5 bg-blue-50 border border-blue-200 rounded-xl">
        <span class="text-sm text-blue-700 font-medium"><span id="ir-selected-count">0</span> dipilih</span>
        <button type="button" id="ir-bulk-delete-btn"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
            <i class="fas fa-trash"></i> Hapus Terpilih
        </button>
        <button type="button" onclick="irClearSelection()"
                class="text-xs text-gray-500 hover:text-gray-700">Batal</button>
    </div>

    {{-- Form tersembunyi untuk bulk delete --}}
    <form id="ir-bulk-form" method="POST" action="{{ route('installation-requests.bulk-destroy') }}" class="hidden">
        @csrf
    </form>

    {{-- Tabel --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-1.5 text-center w-10">
                            <input type="checkbox" id="ir-check-all" class="w-4 h-4 rounded border-gray-300 text-blue-600">
                        </th>
                        <th class="px-5 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Waktu</th>
                        <th class="px-5 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-5 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Kontak</th>
                        <th class="px-5 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Alamat</th>
                        <th class="px-5 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                        <th class="px-5 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-5 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase w-16">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($requests as $req)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5 text-center">
                            <input type="checkbox" value="{{ $req->id }}" class="ir-row-check w-4 h-4 rounded border-gray-300 text-blue-600">
                        </td>
                        <td class="px-5 py-1.5 text-xs text-gray-400 whitespace-nowrap">
                            {{ $req->created_at->format('d M Y') }}<br>
                            <span class="text-gray-300">{{ $req->created_at->format('H:i') }}</span>
                        </td>
                        <td class="px-5 py-1.5">
                            <p class="text-sm font-semibold text-gray-800">{{ $req->name }}</p>
                            @if($req->email)
                            <p class="text-xs text-gray-400">{{ $req->email }}</p>
                            @endif
                        </td>
                        <td class="px-5 py-1.5">
                            <a href="https://wa.me/{{ preg_replace('/\D/','',$req->whatsapp) }}" target="_blank"
                               class="flex items-center gap-1.5 text-sm text-green-600 hover:underline">
                                <i class="fab fa-whatsapp text-xs"></i> {{ $req->whatsapp }}
                            </a>
                        </td>
                        <td class="px-5 py-1.5 text-sm text-gray-600 max-w-xs">
                            <span class="block truncate max-w-[200px]" title="{{ $req->address }}">{{ $req->address }}</span>
                            @if($req->maps_pin)
                            @php [$mlat, $mlon] = array_pad(explode(',', $req->maps_pin, 2), 2, '0'); @endphp
                            <a href="https://www.openstreetmap.org/?mlat={{ trim($mlat) }}&mlon={{ trim($mlon) }}&zoom=17"
                               target="_blank"
                               class="inline-flex items-center gap-1 text-xs text-blue-500 hover:underline mt-0.5">
                                <i class="fas fa-map-marker-alt text-[10px]"></i> Lihat di Maps
                            </a>
                            @endif
                        </td>
                        <td class="px-5 py-1.5 text-sm text-gray-600">
                            {{ $req->package?->name ?? '—' }}
                            @if($req->package)
                            <p class="text-xs text-gray-400">Rp {{ number_format($req->package->price, 0, ',', '.') }}/bln</p>
                            @endif
                        </td>
                        <td class="px-5 py-1.5 text-center">
                            @if ($req->status === 'processed')
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-full bg-green-100 text-green-700">
                                    <i class="fas fa-check-circle"></i> Diproses
                                </span>
                                @if ($req->assigned_company)
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 mt-1 text-[11px] font-semibold rounded-full {{ $req->assigned_company === 'b' ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700' }}">
                                    <i class="fas fa-building text-[10px]"></i> {{ $req->assigned_company === 'b' ? $companyB : $companyA }}
                                </span>
                                @endif
                            @elseif ($req->status === 'rejected')
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-full bg-red-100 text-red-700">
                                    <i class="fas fa-times-circle"></i> Ditolak
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-full bg-gray-100 text-gray-500">
                                    <i class="fas fa-hourglass-half"></i> Belum diproses
                                </span>
                            @endif
                        </td>
                        <td class="px-5 py-1.5 text-center">
                            {{-- Aksi digabung ke menu 3-titik (kebab). Panel pakai position:fixed
                                 agar tak terpotong wrapper tabel overflow-x-auto. --}}
                            <div class="relative inline-block" x-data="{ menuOpen: false, top: 0, right: 0 }">
                                <button type="button"
                                        @click.stop="const r=$el.getBoundingClientRect();top=r.bottom+4;right=window.innerWidth-r.right;menuOpen=!menuOpen"
                                        class="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors">
                                    <i class="fas fa-ellipsis-v"></i>
                                </button>
                                <div x-show="menuOpen" @click.outside="menuOpen=false" x-transition x-cloak
                                     :style="`position:fixed;top:${top}px;right:${right}px;z-index:9999;width:210px`"
                                     class="bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden text-left">
                                    @if ($req->status !== 'processed' && $req->status !== 'rejected')
                                    <a href="{{ route('prospects.create', ['from_request' => $req->id]) }}"
                                       class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-blue-50">
                                        <i class="fas fa-user-plus w-4 text-blue-600"></i> Input ke Calon Pelanggan
                                    </a>
                                    <button type="button"
                                            @click="menuOpen=false; openPendingModal('pf-{{ $req->id }}', '{{ addslashes($req->name) }}')"
                                            class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-amber-50">
                                        <i class="fas fa-user-clock w-4 text-amber-600"></i> Pending
                                    </button>
                                    <div class="border-t border-gray-100"></div>
                                    @endif
                                    <a href="{{ route('installation-requests.show', $req) }}"
                                       class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                                        <i class="fas fa-eye w-4 text-blue-500"></i> Detail
                                    </a>
                                    <div class="border-t border-gray-100"></div>
                                    <button type="button"
                                            onclick="confirmDialog('Hapus request pemasangan dari {{ addslashes($req->name) }}?', function(){ document.getElementById('ir-del-{{ $req->id }}').submit(); }, 'Ya, Hapus')"
                                            class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-red-600 hover:bg-red-50">
                                        <i class="fas fa-trash w-4"></i> Hapus
                                    </button>
                                </div>
                            </div>
                            {{-- Form tersembunyi utk aksi menu --}}
                            <form id="pf-{{ $req->id }}" method="POST" action="{{ route('installation-requests.to-pending', $req) }}" class="hidden">
                                @csrf
                                <input type="hidden" name="notes" class="pending-notes-input">
                                <input type="hidden" name="company" class="pending-company-input">
                            </form>
                            <form id="ir-del-{{ $req->id }}" method="POST" action="{{ route('installation-requests.destroy', $req) }}" class="hidden">
                                @csrf @method('DELETE')
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-5 py-12 text-center text-sm text-gray-400">
                            <i class="fas fa-file-signature text-4xl text-gray-200 block mb-3"></i>
                            Belum ada request pemasangan.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($requests->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $requests->links() }}</div>
        @endif
    </div>
</div>

{{-- Modal Konfirmasi Pending --}}
<div id="pending-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center gap-3 px-6 py-4 border-b border-gray-100">
            <div class="w-9 h-9 rounded-full bg-amber-100 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-user-clock text-amber-600"></i>
            </div>
            <div>
                <h3 class="font-semibold text-gray-800 text-sm">Pindahkan ke Pelanggan Pending</h3>
                <p id="pending-modal-name" class="text-xs text-gray-500 mt-0.5"></p>
            </div>
        </div>
        <div class="px-6 py-4 space-y-3">
            <p class="text-sm text-gray-600">Data request akan dipindahkan ke daftar <strong>Pelanggan Pending</strong> untuk ditindaklanjuti nanti.</p>

            {{-- Pilih perusahaan tujuan --}}
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Masukkan ke Perusahaan <span class="text-red-500">*</span></label>
                <div class="grid grid-cols-2 gap-2">
                    <label class="cursor-pointer">
                        <input type="radio" name="pending-company" value="a" class="peer sr-only" checked>
                        <div class="px-3 py-2 text-sm text-center rounded-lg border border-gray-300 text-gray-600 peer-checked:border-blue-500 peer-checked:bg-blue-50 peer-checked:text-blue-700 peer-checked:font-semibold transition-colors">
                            <i class="fas fa-building mr-1"></i> {{ $companyA }}
                        </div>
                    </label>
                    <label class="cursor-pointer">
                        <input type="radio" name="pending-company" value="b" class="peer sr-only">
                        <div class="px-3 py-2 text-sm text-center rounded-lg border border-gray-300 text-gray-600 peer-checked:border-purple-500 peer-checked:bg-purple-50 peer-checked:text-purple-700 peer-checked:font-semibold transition-colors">
                            <i class="fas fa-building mr-1"></i> {{ $companyB }}
                        </div>
                    </label>
                </div>
                <p class="text-[11px] text-gray-400 mt-1">Calon pelanggan akan dibuat di database perusahaan terpilih.</p>
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Catatan <span class="text-gray-400 font-normal">(opsional)</span></label>
                <textarea id="pending-modal-notes" rows="3" maxlength="500"
                          placeholder="Alasan pending, info tambahan, dll."
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-400 resize-none"></textarea>
                <p class="text-[11px] text-gray-400 mt-1">Catatan akan ditambahkan ke data calon pelanggan.</p>
            </div>
        </div>
        <div class="flex justify-end gap-2 px-6 py-4 border-t border-gray-100">
            <button type="button" onclick="closePendingModal()"
                    class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50">
                Batal
            </button>
            <button type="button" onclick="submitPending()"
                    class="px-4 py-2 text-sm font-medium bg-amber-600 text-white rounded-lg hover:bg-amber-700">
                <i class="fas fa-user-clock mr-1"></i> Ya, Pending
            </button>
        </div>
    </div>
</div>

@push('scripts')
<script>
// ── Selection + bulk delete ───────────────────────────────────────────
const irCheckAll = document.getElementById('ir-check-all');
function irRowChecks() { return [...document.querySelectorAll('.ir-row-check')]; }
function irUpdateBulkBar() {
    const checked = irRowChecks().filter(c => c.checked);
    const bar = document.getElementById('ir-bulk-bar');
    document.getElementById('ir-selected-count').textContent = checked.length;
    bar.classList.toggle('hidden', checked.length === 0);
    bar.classList.toggle('flex', checked.length > 0);
    if (irCheckAll) {
        const all = irRowChecks();
        irCheckAll.checked = all.length > 0 && checked.length === all.length;
        irCheckAll.indeterminate = checked.length > 0 && checked.length < all.length;
    }
}
function irClearSelection() {
    irRowChecks().forEach(c => c.checked = false);
    if (irCheckAll) { irCheckAll.checked = false; irCheckAll.indeterminate = false; }
    irUpdateBulkBar();
}
if (irCheckAll) irCheckAll.addEventListener('change', function() {
    irRowChecks().forEach(c => c.checked = this.checked);
    irUpdateBulkBar();
});
irRowChecks().forEach(c => c.addEventListener('change', irUpdateBulkBar));

document.getElementById('ir-bulk-delete-btn')?.addEventListener('click', function() {
    const checked = irRowChecks().filter(c => c.checked);
    if (!checked.length) return;
    confirmDialog('Hapus ' + checked.length + ' request pemasangan yang dipilih?', function() {
        const f = document.getElementById('ir-bulk-form');
        f.querySelectorAll('input[name="ids[]"]').forEach(el => el.remove());
        checked.forEach(cb => {
            const inp = document.createElement('input');
            inp.type = 'hidden'; inp.name = 'ids[]'; inp.value = cb.value;
            f.appendChild(inp);
        });
        f.submit();
    }, 'Ya, Hapus');
});

let _pendingFormId = null;
function openPendingModal(formId, name) {
    _pendingFormId = formId;
    document.getElementById('pending-modal-name').textContent = name;
    document.getElementById('pending-modal-notes').value = '';
    // Reset pilihan perusahaan ke A tiap kali modal dibuka.
    const a = document.querySelector('input[name="pending-company"][value="a"]');
    if (a) a.checked = true;
    document.getElementById('pending-modal').classList.remove('hidden');
    setTimeout(() => document.getElementById('pending-modal-notes').focus(), 100);
}
function closePendingModal() {
    document.getElementById('pending-modal').classList.add('hidden');
    _pendingFormId = null;
}
function submitPending() {
    if (!_pendingFormId) return;
    const form    = document.getElementById(_pendingFormId);
    const notes   = document.getElementById('pending-modal-notes').value.trim();
    const company = document.querySelector('input[name="pending-company"]:checked')?.value || 'a';
    form.querySelector('.pending-notes-input').value   = notes;
    form.querySelector('.pending-company-input').value = company;
    form.submit();
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closePendingModal(); });
</script>
@endpush

@endsection

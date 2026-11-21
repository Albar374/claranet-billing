@extends('layouts.app')
@section('title', 'Pelanggan Dismantle')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-users mr-1"></i>
    <a href="{{ route('customers.index') }}" class="hover:text-gray-600">Pelanggan</a>
    <i class="fas fa-chevron-right text-xs mx-1"></i>
</span>
<span class="text-gray-600">Pelanggan Dismantle</span>
@endsection

@section('content')
<div class="space-y-4">

    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Pelanggan Dismantle</h1>
            <p class="text-gray-500 text-xs mt-0.5">Pelanggan dengan tagihan jatuh tempo &gt; 2 bulan atau status off permanen</p>
        </div>
        <div class="flex gap-2"
             x-show="$store.display.appMode === 'advance'" x-cloak>
            <a href="{{ route('customer-dismantles.report') }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-purple-600 text-white text-sm font-medium rounded-xl hover:bg-purple-700 transition-colors">
                <i class="fas fa-chart-bar"></i> Laporan
            </a>
            <form method="POST" action="{{ route('customer-dismantles.sync') }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-700 text-white text-sm font-medium rounded-xl hover:bg-gray-800 transition-colors">
                    <i class="fas fa-rotate"></i> Sync Ulang
                </button>
            </form>
        </div>
    </div>

    {{-- Stats — disembunyikan saat Mode Basic --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3"
         x-show="$store.display.appMode === 'advance'" x-cloak>
        <div class="bg-white rounded-xl border border-gray-100 p-4 shadow-sm">
            <p class="text-xs text-gray-500">Total Dismantle</p>
            <p class="text-2xl font-bold text-gray-800 mt-1">{{ $stats['total'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 p-4 shadow-sm">
            <p class="text-xs text-gray-500">Belum Diambil</p>
            <p class="text-2xl font-bold text-red-600 mt-1">{{ $stats['not_taken'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 p-4 shadow-sm">
            <p class="text-xs text-gray-500">Sedang Diproses</p>
            <p class="text-2xl font-bold text-blue-600 mt-1">{{ $stats['in_progress'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 p-4 shadow-sm">
            <p class="text-xs text-gray-500">Sudah Diambil</p>
            <p class="text-2xl font-bold text-green-600 mt-1">{{ $stats['taken'] }}</p>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex flex-wrap gap-3 items-end">
        <div class="flex-1 min-w-48">
            <label class="block text-xs font-medium text-gray-600 mb-1">Cari Pelanggan</label>
            <input type="text" name="search" value="{{ request('search') }}"
                   placeholder="Nama, WhatsApp, ID..."
                   class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Alasan</label>
            <select name="reason" class="px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">Semua</option>
                <option value="overdue" {{ request('reason') === 'overdue' ? 'selected' : '' }}>Jatuh Tempo</option>
                <option value="permanently_off" {{ request('reason') === 'permanently_off' ? 'selected' : '' }}>Off Permanen</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status Alat</label>
            <select name="equipment_status" class="px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">Semua</option>
                <option value="not_taken"   {{ request('equipment_status') === 'not_taken'   ? 'selected' : '' }}>Belum Diambil</option>
                <option value="in_progress" {{ request('equipment_status') === 'in_progress' ? 'selected' : '' }}>Sedang Diproses</option>
                <option value="taken"       {{ request('equipment_status') === 'taken'       ? 'selected' : '' }}>Sudah Diambil</option>
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
                <i class="fas fa-search mr-1.5"></i> Cari
            </button>
            @if(request()->hasAny(['search','reason','equipment_status']))
            <a href="{{ route('customer-dismantles.index') }}" class="px-3 py-2 bg-gray-100 text-gray-700 text-sm rounded-lg hover:bg-gray-200 transition-colors">
                <i class="fas fa-times"></i>
            </a>
            @endif
        </div>
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-100">
                        <th class="px-4 py-3 text-left font-semibold text-gray-600 text-xs">Pelanggan</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600 text-xs">WhatsApp</th>
                        <th class="px-4 py-3 text-right font-semibold text-gray-600 text-xs">Total Tunggakan</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600 text-xs">Alasan</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600 text-xs">Status Alat</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600 text-xs">Teknisi / Tiket</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600 text-xs w-12"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($dismantles as $d)
                    @php
                        $cust   = $d->customer;
                        $ticket = $d->tickets->whereNotIn('status', ['cancelled'])->first();
                        $techNames = '';
                        if ($ticket) {
                            $ids = $ticket->technician_ids ?? [];
                            if (!empty($ids)) {
                                $techNames = \App\Models\User::whereIn('id', $ids)->pluck('name')->implode(', ');
                            } elseif ($ticket->technician) {
                                $techNames = $ticket->technician->name;
                            }
                        }
                    @endphp
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-800">{{ $cust->name }}</p>
                            <p class="text-xs text-gray-400">{{ $cust->customer_id }}</p>
                        </td>
                        <td class="px-4 py-3 text-gray-600">
                            {{ $cust->whatsapp ?: ($cust->phone ?: '-') }}
                        </td>
                        <td class="px-4 py-3 text-right font-semibold {{ $d->total_arrears > 0 ? 'text-red-600' : 'text-gray-400' }}">
                            Rp {{ number_format($d->total_arrears, 0, ',', '.') }}
                        </td>
                        <td class="px-4 py-3 text-center">
                            @if($d->reason === 'overdue')
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-orange-100 text-orange-700 text-xs font-medium rounded-full">
                                <i class="fas fa-clock text-[10px]"></i> Jatuh Tempo
                            </span>
                            @else
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-red-100 text-red-700 text-xs font-medium rounded-full">
                                <i class="fas fa-power-off text-[10px]"></i> Off Permanen
                            </span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            @php $c = ['not_taken'=>'gray','in_progress'=>'blue','taken'=>'green'][$d->equipment_status] ?? 'gray'; @endphp
                            <span class="inline-flex items-center px-2.5 py-1 bg-{{ $c }}-100 text-{{ $c }}-700 text-xs font-medium rounded-full">
                                {{ $d->equipment_status_label }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-center text-xs">
                            @if($ticket)
                            <div class="text-gray-700 font-medium font-mono">{{ $ticket->ticket_number }}</div>
                            @if($techNames)
                            <div class="text-gray-400 mt-0.5">{{ $techNames }}</div>
                            @else
                            <div class="text-gray-400 italic mt-0.5">Tanpa teknisi</div>
                            @endif
                            @else
                            <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <button onclick="openDismantleMenu(event, {
                                        id: {{ $d->id }},
                                        custUrl: '{{ route('customers.show', $cust) }}',
                                        canTake: {{ $d->equipment_status === 'not_taken' ? 'true' : 'false' }},
                                        canCancel: {{ $d->equipment_status === 'in_progress' ? 'true' : 'false' }},
                                        cancelUrl: '{{ route('customer-dismantles.cancel', $d) }}',
                                        removeUrl: '{{ route('customer-dismantles.remove', $d) }}',
                                        custName: '{{ addslashes($cust->name) }}'
                                    })"
                                    class="p-1.5 text-gray-400 hover:text-gray-700 hover:bg-gray-100 rounded-lg transition-colors">
                                <i class="fas fa-ellipsis-v text-sm"></i>
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-4 py-12 text-center text-gray-400">
                            <i class="fas fa-user-slash text-3xl mb-2 block"></i>
                            <p>Belum ada pelanggan dismantle</p>
                            <p class="text-xs mt-1">Klik "Sync Ulang" untuk mendeteksi pelanggan yang memenuhi kriteria</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($dismantles->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $dismantles->links() }}
        </div>
        @endif
    </div>

</div>

{{-- Modal Ambil Alat --}}
<div id="modal-take-equipment" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeTakeModal()">
    <div id="modal-take-panel" style="background:#fff;border-radius:20px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:560px;max-height:90vh;overflow-y:auto;animation:dialogIn .2s ease">
        <div style="padding:24px 24px 0;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;background:#fff;z-index:1;border-bottom:1px solid #f3f4f6;padding-bottom:16px;margin-bottom:16px">
            <div style="display:flex;align-items:center;gap:12px">
                <div style="width:44px;height:44px;background:#f0fdf4;border-radius:12px;display:flex;align-items:center;justify-content:center">
                    <i class="fas fa-truck-ramp-box" style="color:#16a34a;font-size:20px"></i>
                </div>
                <div>
                    <p style="font-size:16px;font-weight:700;color:#111827;margin:0">Ambil Alat</p>
                    <p id="take-customer-name" style="font-size:12px;color:#6b7280;margin:0"></p>
                </div>
            </div>
            <button onclick="closeTakeModal()" style="width:32px;height:32px;border-radius:8px;border:none;background:#f3f4f6;color:#6b7280;cursor:pointer;font-size:14px">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form id="form-take-equipment" method="POST">
            @csrf
            <div style="padding:0 24px 24px;display:flex;flex-direction:column;gap:16px">

                {{-- Teknisi --}}
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:8px">
                        Pilih Teknisi <span style="font-weight:400;color:#9ca3af">(opsional, bisa lebih dari satu)</span>
                    </label>
                    <div style="border:1.5px solid #d1d5db;border-radius:9px;overflow:hidden;max-height:160px;overflow-y:auto">
                        @foreach($technicians as $tech)
                        <label style="display:flex;align-items:center;gap:10px;padding:8px 12px;cursor:pointer;border-bottom:1px solid #f3f4f6;transition:background .15s"
                               onmouseover="this.style.background='#f9fafb'" onmouseout="this.style.background=''">
                            <input type="checkbox" name="technician_ids[]" value="{{ $tech->id }}"
                                   style="width:16px;height:16px;accent-color:#16a34a;cursor:pointer;flex-shrink:0">
                            <span style="font-size:13px;color:#111827">{{ $tech->name }}</span>
                        </label>
                        @endforeach
                        @if($technicians->isEmpty())
                        <div style="padding:12px;font-size:12px;color:#9ca3af;text-align:center">Belum ada teknisi aktif</div>
                        @endif
                    </div>
                    <p style="font-size:11px;color:#9ca3af;margin:4px 0 0">1 tiket akan dibuat dengan semua teknisi yang dipilih</p>
                </div>

                {{-- Daftar Alat yang Harus Diambil --}}
                <div>
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px">
                        <label style="font-size:12px;font-weight:600;color:#374151">
                            Daftar Alat yang Harus Diambil <span style="font-weight:400;color:#9ca3af">(opsional)</span>
                        </label>
                        <button type="button" onclick="addEquipRow()"
                                style="font-size:12px;color:#2563eb;background:none;border:none;cursor:pointer;padding:0;font-weight:600">
                            <i class="fas fa-plus-circle"></i> Tambah
                        </button>
                    </div>
                    <div id="equipment-rows" style="display:flex;flex-direction:column;gap:8px"></div>
                    <p style="font-size:11px;color:#9ca3af;margin:6px 0 0">Tentukan alat apa saja yang harus dikembalikan oleh pelanggan</p>
                </div>

                {{-- Catatan --}}
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:6px">Catatan</label>
                    <textarea name="notes" rows="2" placeholder="Catatan tambahan (opsional)..."
                              style="width:100%;padding:9px 12px;border:1.5px solid #d1d5db;border-radius:9px;font-size:13px;color:#111827;outline:none;resize:none;box-sizing:border-box"></textarea>
                </div>

                <p style="font-size:12px;color:#6b7280;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:10px 12px;margin:0">
                    <i class="fas fa-info-circle" style="color:#16a34a;margin-right:6px"></i>
                    Tiket akan langsung aktif — teknisi dapat mengambil alat tanpa perlu persetujuan gudang.
                </p>
                <div style="display:flex;gap:10px">
                    <button type="button" onclick="closeTakeModal()"
                            style="flex:1;background:#f3f4f6;color:#374151;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500">
                        Batal
                    </button>
                    <button type="submit"
                            style="flex:1;background:#16a34a;color:#fff;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600">
                        <i class="fas fa-paper-plane" style="margin-right:6px"></i>Buat Tiket
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- Global context menu --}}
<div id="dismantle-ctx-menu" class="hidden" style="position:fixed;z-index:99999;min-width:210px;background:#fff;border:1px solid #e5e7eb;border-radius:12px;box-shadow:0 12px 40px rgba(0,0,0,0.14);padding:4px 0;font-size:13px;">
    <a id="dctx-detail" href="#" class="flex items-center gap-2.5 px-4 py-2 text-gray-700 hover:bg-gray-50 transition-colors">
        <i class="fas fa-eye w-4 text-blue-500"></i> Detail Pelanggan
    </a>
    <button id="dctx-take" type="button" onclick="closeDismantleMenu();openTakeModal(window._dctx.id, window._dctx.custName)"
            class="w-full flex items-center gap-2.5 px-4 py-2 text-gray-700 hover:bg-gray-50 transition-colors">
        <i class="fas fa-truck-ramp-box w-4 text-green-600"></i> Ambil Alat
    </button>
    <button id="dctx-cancel" type="button"
            onclick="if(confirm('Batalkan permintaan pengambilan alat?')){closeDismantleMenu();document.getElementById('dctx-cancel-form').submit()}"
            class="w-full flex items-center gap-2.5 px-4 py-2 text-gray-700 hover:bg-gray-50 transition-colors">
        <i class="fas fa-ban w-4 text-yellow-500"></i> Batalkan Permintaan
    </button>
    <div class="border-t border-gray-100 my-1"></div>
    <button id="dctx-remove" type="button"
            onclick="if(confirm('Hapus data dismantle pelanggan ini?')){closeDismantleMenu();document.getElementById('dctx-remove-form').submit()}"
            class="w-full flex items-center gap-2.5 px-4 py-2 text-red-600 hover:bg-red-50 transition-colors">
        <i class="fas fa-trash w-4"></i> Hapus dari List
    </button>
</div>
<form id="dctx-cancel-form" method="POST" style="display:none">@csrf</form>
<form id="dctx-remove-form" method="POST" style="display:none">@csrf @method('DELETE')</form>

@push('scripts')
<script>
window._dctx = {};

// Inventory items for equipment autocomplete
const inventoryItems = @json($inventoryItems->map(fn($i)=>['id'=>$i->id,'name'=>$i->name,'unit'=>$i->unit]));

function addEquipRow(name='', qty=1, sn='') {
    const container = document.getElementById('equipment-rows');
    const idx = container.children.length;
    const row = document.createElement('div');
    row.style.cssText = 'display:flex;gap:8px;align-items:center';
    row.innerHTML = `
        <input list="inv-items-list" name="equipment_list[${idx}][name]" value="${name}"
               placeholder="Nama alat (misal: Modem ZTE F660)"
               style="flex:2;padding:7px 10px;border:1.5px solid #d1d5db;border-radius:8px;font-size:12px;color:#111827;outline:none">
        <input type="number" name="equipment_list[${idx}][qty]" value="${qty}" min="1" placeholder="Qty"
               style="width:60px;padding:7px 8px;border:1.5px solid #d1d5db;border-radius:8px;font-size:12px;text-align:center;outline:none">
        <input type="text" name="equipment_list[${idx}][sn]" value="${sn}" placeholder="SN (opsional)"
               style="flex:1;padding:7px 10px;border:1.5px solid #d1d5db;border-radius:8px;font-size:12px;color:#111827;outline:none">
        <button type="button" onclick="this.closest('div').remove()"
                style="width:28px;height:28px;border-radius:8px;background:#fee2e2;color:#ef4444;border:none;cursor:pointer;flex-shrink:0;font-size:13px">
            <i class="fas fa-times"></i>
        </button>`;
    container.appendChild(row);
}

// Build datalist for inventory items
document.addEventListener('DOMContentLoaded', function () {
    const dl = document.createElement('datalist');
    dl.id = 'inv-items-list';
    inventoryItems.forEach(it => {
        const opt = document.createElement('option');
        opt.value = it.name;
        dl.appendChild(opt);
    });
    document.body.appendChild(dl);
});

function openDismantleMenu(e, d) {
    e.stopPropagation();
    window._dctx = d;
    const menu = document.getElementById('dismantle-ctx-menu');

    document.getElementById('dctx-detail').href = d.custUrl;
    document.getElementById('dctx-take').classList.toggle('hidden', !d.canTake);
    document.getElementById('dctx-cancel').classList.toggle('hidden', !d.canCancel);
    document.getElementById('dctx-cancel-form').action = d.cancelUrl;
    document.getElementById('dctx-remove-form').action = d.removeUrl;

    menu.classList.remove('hidden');
    const menuW = 210, menuH = 160;
    const rect = e.currentTarget.getBoundingClientRect();
    let top = rect.bottom + window.scrollY + 4;
    let left = rect.left + window.scrollX - menuW + rect.width;
    if (left + menuW > window.innerWidth - 8) left = window.innerWidth - menuW - 8;
    if (left < 8) left = 8;
    if (rect.bottom + menuH > window.innerHeight) top = rect.top + window.scrollY - menuH - 4;
    menu.style.top = top + 'px';
    menu.style.left = left + 'px';
}

function closeDismantleMenu() {
    document.getElementById('dismantle-ctx-menu').classList.add('hidden');
}

document.addEventListener('click', function(e) {
    if (!document.getElementById('dismantle-ctx-menu').contains(e.target)) closeDismantleMenu();
});

function openTakeModal(id, name) {
    document.getElementById('take-customer-name').textContent = name;
    document.getElementById('form-take-equipment').action = '/customer-dismantles/' + id + '/take';
    // Reset equipment rows
    document.getElementById('equipment-rows').innerHTML = '';
    // Reset checkboxes
    document.querySelectorAll('#form-take-equipment input[type=checkbox]').forEach(cb => cb.checked = false);
    document.querySelector('#form-take-equipment textarea[name=notes]').value = '';
    document.getElementById('modal-take-equipment').classList.remove('hidden');
}
function closeTakeModal() {
    document.getElementById('modal-take-equipment').classList.add('hidden');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeTakeModal(); closeDismantleMenu(); } });
</script>
<style>
@keyframes dialogIn {
    from { opacity:0; transform:scale(.95) translateY(8px) }
    to   { opacity:1; transform:scale(1)  translateY(0) }
}
</style>
@endpush
@endsection

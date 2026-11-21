@extends('layouts.app')
@section('title', 'Tiket Dismantle')
@section('breadcrumb')
<span class="text-gray-400">
    <a href="{{ route('customer-dismantles.index') }}" class="hover:text-gray-600">
        <i class="fas fa-user-slash mr-1"></i>Dismantle
    </a>
    <i class="fas fa-chevron-right text-xs mx-1"></i>
</span>
<span class="text-gray-600">Tiket Dismantle</span>
@endsection

@section('content')
<div class="space-y-4">

    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Tiket Dismantle</h1>
            <p class="text-gray-500 text-xs mt-0.5">Semua tiket pengambilan alat pelanggan dismantle</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('customer-dismantles.report') }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-purple-600 text-white text-sm font-medium rounded-xl hover:bg-purple-700 transition-colors">
                <i class="fas fa-chart-bar"></i> Laporan
            </a>
            <a href="{{ route('customer-dismantles.index') }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                <i class="fas fa-arrow-left"></i> Daftar Dismantle
            </a>
        </div>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
        @foreach([
            ['label'=>'Aktif',              'val'=>$counts['all_active'],     'color'=>'blue',   'status'=>''],
            ['label'=>'Dalam Proses',        'val'=>$counts['in_progress'],    'color'=>'blue',   'status'=>'in_progress'],
            ['label'=>'Sedang Diambil',      'val'=>$counts['taking'],         'color'=>'indigo', 'status'=>'taking'],
            ['label'=>'Serah Gudang',        'val'=>$counts['pending_return'], 'color'=>'orange', 'status'=>'pending_return'],
            ['label'=>'Selesai',             'val'=>$counts['done'],           'color'=>'green',  'status'=>'done'],
        ] as $stat)
        <a href="{{ $stat['status'] ? '?status='.$stat['status'] : '?' }}"
           class="bg-white rounded-xl border border-gray-100 p-3 shadow-sm hover:shadow-md transition-shadow text-center block {{ request('status') === $stat['status'] ? 'ring-2 ring-offset-1 ring-blue-400' : '' }}">
            <p class="text-xs text-gray-500 mb-1">{{ $stat['label'] }}</p>
            <p class="text-xl font-bold text-{{ $stat['color'] }}-600">{{ $stat['val'] }}</p>
        </a>
        @endforeach
    </div>

    {{-- Filter --}}
    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex flex-wrap gap-3 items-end">
        <div class="flex-1 min-w-48">
            <label class="block text-xs font-medium text-gray-600 mb-1">Cari</label>
            <input type="text" name="search" value="{{ request('search') }}"
                   placeholder="Nama pelanggan atau nomor tiket..."
                   class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select name="status" class="px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">Semua Aktif</option>
                <option value="in_progress"    {{ request('status')==='in_progress'    ? 'selected':'' }}>Dalam Proses</option>
                <option value="taking"         {{ request('status')==='taking'         ? 'selected':'' }}>Sedang Diambil</option>
                <option value="pending_return" {{ request('status')==='pending_return' ? 'selected':'' }}>Serah ke Gudang</option>
                <option value="done"           {{ request('status')==='done'           ? 'selected':'' }}>Selesai</option>
                <option value="cancelled"      {{ request('status')==='cancelled'      ? 'selected':'' }}>Dibatalkan</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Tampilkan</label>
            <select name="per_page" onchange="this.form.submit()"
                    class="px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                @foreach([10,25,50,100] as $n)
                <option value="{{ $n }}" {{ (int)request('per_page', 25) === $n ? 'selected' : '' }}>{{ $n }} baris</option>
                @endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
                <i class="fas fa-search mr-1.5"></i> Cari
            </button>
            @if(request()->hasAny(['search','status','per_page']))
            <a href="{{ route('customer-dismantles.tickets') }}" class="px-3 py-2 bg-gray-100 text-gray-700 text-sm rounded-lg hover:bg-gray-200 transition-colors">
                <i class="fas fa-times"></i>
            </a>
            @endif
        </div>
    </form>

    {{-- Bulk Toolbar --}}
    <div id="bulk-toolbar" class="hidden bg-blue-50 border border-blue-200 rounded-xl px-4 py-3 flex flex-wrap items-center gap-3">
        <span class="text-sm font-medium text-blue-700">
            <span id="bulk-count">0</span> tiket dipilih
        </span>
        <div class="flex items-center gap-2 ml-auto">
            <select id="bulk-action-select" class="px-3 py-1.5 text-sm border border-blue-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">-- Pilih Aksi --</option>
                <option value="cancel">Batalkan Tiket</option>
                <option value="delete">Hapus Tiket</option>
            </select>
            <button type="button" onclick="submitBulkAction()"
                    class="px-4 py-1.5 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
                <i class="fas fa-check mr-1.5"></i> Terapkan
            </button>
            <button type="button" onclick="clearSelection()"
                    class="px-3 py-1.5 bg-white text-gray-600 text-sm border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors">
                Batal
            </button>
        </div>
    </div>

    {{-- Hidden bulk form --}}
    <form id="bulk-form" method="POST" action="{{ route('customer-dismantles.tickets.bulk-action') }}" class="hidden">
        @csrf
        <input type="hidden" name="action" id="bulk-action-input">
        <div id="bulk-ids-container"></div>
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-100">
                        <th class="px-4 py-3 w-10">
                            <input type="checkbox" id="select-all" class="w-4 h-4 accent-blue-600 cursor-pointer" title="Pilih semua">
                        </th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600 text-xs">No. Tiket</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600 text-xs">Pelanggan</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600 text-xs">Daftar Alat</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600 text-xs">Status</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600 text-xs">Teknisi</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600 text-xs">Tindakan Teknisi</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600 text-xs">Tanggal</th>
                        <th class="px-4 py-3 text-center font-semibold text-gray-600 text-xs w-20">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($tickets as $ticket)
                    @php
                        $cust = $ticket->dismantle?->customer;
                        $sColors = [
                            'pending'        => 'bg-yellow-100 text-yellow-700',
                            'in_progress'    => 'bg-blue-100 text-blue-700',
                            'taking'         => 'bg-indigo-100 text-indigo-700',
                            'pending_return' => 'bg-orange-100 text-orange-700',
                            'done'           => 'bg-green-100 text-green-700',
                            'cancelled'      => 'bg-gray-100 text-gray-500',
                        ];
                        $sc = $sColors[$ticket->status] ?? 'bg-gray-100 text-gray-500';
                        $techIds = $ticket->technician_ids ?? [];
                        $techNames = !empty($techIds)
                            ? \App\Models\User::whereIn('id', $techIds)->pluck('name')->implode(', ')
                            : ($ticket->technician?->name ?? '');
                        $equipList = $ticket->equipment_list ?? [];
                    @endphp
                    <tr class="hover:bg-gray-50 transition-colors {{ $ticket->status === 'pending_return' ? 'bg-amber-50/40' : '' }}">
                        <td class="px-4 py-3 w-10">
                            <input type="checkbox" class="row-check w-4 h-4 accent-blue-600 cursor-pointer" value="{{ $ticket->id }}">
                        </td>
                        <td class="px-4 py-3">
                            <span class="font-mono text-xs text-indigo-600 font-semibold">{{ $ticket->ticket_number }}</span>
                        </td>
                        <td class="px-4 py-3 max-w-[200px]">
                            @if($cust)
                            <a href="{{ route('customers.show', $cust) }}" class="font-medium text-gray-800 hover:text-blue-600 text-sm">{{ $cust->name }}</a>
                            <div class="text-xs text-gray-400 mt-0.5">{{ $cust->customer_id }}</div>
                            @if($cust->whatsapp)
                            <div class="text-xs text-green-600 mt-0.5">
                                <i class="fab fa-whatsapp"></i> {{ $cust->whatsapp }}
                            </div>
                            @endif
                            @if($cust->address)
                            <div class="text-xs text-gray-400 mt-0.5 truncate max-w-[180px]" title="{{ $cust->address }}">
                                <i class="fas fa-map-marker-alt text-[9px]"></i> {{ Str::limit($cust->address, 40) }}
                            </div>
                            @endif
                            @else
                            <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 max-w-[180px]">
                            @if(!empty($equipList))
                            <div class="space-y-1">
                                @foreach($equipList as $eq)
                                <div class="flex items-center gap-1.5 text-xs">
                                    <i class="fas fa-box text-[9px] text-gray-400 flex-shrink-0"></i>
                                    <span class="text-gray-700 font-medium">{{ $eq['name'] }}</span>
                                    <span class="text-gray-400">×{{ $eq['qty'] ?? 1 }}</span>
                                    @if(!empty($eq['sn']))
                                    <span class="font-mono text-gray-400 text-[10px]">SN: {{ $eq['sn'] }}</span>
                                    @endif
                                </div>
                                @endforeach
                            </div>
                            @else
                            <span class="text-xs text-gray-400 italic">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-full {{ $sc }}">
                                {{ $ticket->status_label }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-xs">
                            @if($techNames)
                            <span class="text-gray-700">{{ $techNames }}</span>
                            @else
                            <span class="text-gray-400 italic">Tanpa teknisi</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @if($ticket->pickup_action)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 text-xs rounded-full font-medium
                                {{ $ticket->pickup_action === 'stok_saya' ? 'bg-purple-100 text-purple-700' : 'bg-orange-100 text-orange-700' }}">
                                <i class="fas {{ $ticket->pickup_action === 'stok_saya' ? 'fa-box-archive' : 'fa-rotate-left' }} text-[9px]"></i>
                                {{ $ticket->pickup_action === 'stok_saya' ? 'Masuk Stok' : 'Kembali Gudang' }}
                            </span>
                            @if($ticket->action_resolution)
                            <span class="ml-1 inline-flex items-center gap-1 px-2 py-0.5 text-xs rounded-full font-medium
                                {{ $ticket->action_resolution === 'approved' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                                {{ $ticket->action_resolution === 'approved' ? 'Diterima' : 'Ditolak' }}
                            </span>
                            @endif
                            @if($ticket->pickup_notes)
                            <p class="text-xs text-gray-400 italic mt-0.5">{{ Str::limit($ticket->pickup_notes, 40) }}</p>
                            @endif
                            @else
                            <span class="text-xs text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center text-xs text-gray-400 whitespace-nowrap">
                            {{ $ticket->created_at->format('d M Y') }}
                            @if($ticket->completed_at)
                            <br><span class="text-green-600">Selesai {{ $ticket->completed_at->format('d M') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <div class="flex items-center justify-center gap-1">
                                <button onclick="openDetailModal({{ json_encode([
                                    'ticket_number' => $ticket->ticket_number,
                                    'status_label'  => $ticket->status_label,
                                    'status'        => $ticket->status,
                                    'cust_name'     => $cust?->name ?? '—',
                                    'cust_id'       => $cust?->customer_id ?? '',
                                    'cust_phone'    => $cust?->whatsapp ?? $cust?->phone ?? '',
                                    'cust_address'  => $cust?->address ?? '',
                                    'package'       => $cust?->package?->name ?? '',
                                    'tech_names'    => $techNames,
                                    'equip_list'    => $equipList,
                                    'pickup_action' => $ticket->pickup_action,
                                    'pickup_notes'  => $ticket->pickup_notes,
                                    'notes'         => $ticket->notes,
                                    'created_at'    => $ticket->created_at->format('d M Y H:i'),
                                    'completed_at'  => $ticket->completed_at?->format('d M Y H:i'),
                                ]) }})"
                                        class="p-1.5 text-blue-500 hover:text-blue-700 hover:bg-blue-50 rounded-lg transition-colors"
                                        title="Detail">
                                    <i class="fas fa-eye text-sm"></i>
                                </button>
                                @if(!in_array($ticket->status, ['done','cancelled']))
                                <button onclick="openAssignModal({{ $ticket->id }}, {{ json_encode($techIds) }}, '{{ addslashes($cust?->name ?? '') }}')"
                                        class="p-1.5 text-gray-400 hover:text-gray-700 hover:bg-gray-100 rounded-lg transition-colors"
                                        title="Ubah Teknisi">
                                    <i class="fas fa-user-pen text-sm"></i>
                                </button>
                                <form method="POST" action="{{ route('customer-dismantles.tickets.bulk-action') }}"
                                      onsubmit="return confirm('Batalkan tiket {{ $ticket->ticket_number }}?')">
                                    @csrf
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="ticket_ids[]" value="{{ $ticket->id }}">
                                    <button type="submit" class="p-1.5 text-orange-400 hover:text-orange-600 hover:bg-orange-50 rounded-lg transition-colors" title="Batalkan">
                                        <i class="fas fa-ban text-sm"></i>
                                    </button>
                                </form>
                                @endif
                                <form method="POST" action="{{ route('customer-dismantles.tickets.bulk-action') }}"
                                      onsubmit="return confirm('Hapus tiket {{ $ticket->ticket_number }}? Tindakan ini tidak dapat dibatalkan.')">
                                    @csrf
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="ticket_ids[]" value="{{ $ticket->id }}">
                                    <button type="submit" class="p-1.5 text-red-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors" title="Hapus">
                                        <i class="fas fa-trash text-sm"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" class="px-4 py-12 text-center text-gray-400">
                            <i class="fas fa-ticket text-3xl mb-2 block"></i>
                            <p>Tidak ada tiket dismantle</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($tickets->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $tickets->links() }}
        </div>
        @endif
    </div>

</div>

{{-- Modal Detail Tiket --}}
<div id="modal-ticket-detail" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeDetailModal()">
    <div style="background:#fff;border-radius:20px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:540px;max-height:90vh;overflow-y:auto;animation:dialogIn .2s ease">
        <div style="padding:20px 24px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #f3f4f6;position:sticky;top:0;background:#fff;z-index:1">
            <div>
                <p id="detail-ticket-number" style="font-size:15px;font-weight:700;color:#111827;margin:0;font-family:monospace"></p>
                <p id="detail-status-label" style="font-size:12px;color:#6b7280;margin:2px 0 0"></p>
            </div>
            <button onclick="closeDetailModal()" style="width:32px;height:32px;border-radius:8px;border:none;background:#f3f4f6;color:#6b7280;cursor:pointer;font-size:14px">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div style="padding:20px 24px;display:flex;flex-direction:column;gap:14px">
            {{-- Customer --}}
            <div style="background:#f8fafc;border-radius:10px;padding:12px 14px">
                <p style="font-size:11px;font-weight:600;color:#9ca3af;text-transform:uppercase;letter-spacing:.06em;margin:0 0 8px">Data Pelanggan</p>
                <p id="detail-cust-name" style="font-size:14px;font-weight:600;color:#111827;margin:0 0 2px"></p>
                <p id="detail-cust-id" style="font-size:11px;color:#6b7280;margin:0 0 2px"></p>
                <p id="detail-cust-phone" style="font-size:12px;color:#16a34a;margin:0 0 2px"></p>
                <p id="detail-cust-address" style="font-size:12px;color:#6b7280;margin:0 0 2px"></p>
                <p id="detail-package" style="font-size:12px;color:#4f46e5;margin:0"></p>
            </div>
            {{-- Teknisi --}}
            <div>
                <p style="font-size:11px;font-weight:600;color:#9ca3af;text-transform:uppercase;letter-spacing:.06em;margin:0 0 4px">Teknisi</p>
                <p id="detail-tech-names" style="font-size:13px;color:#111827;margin:0"></p>
            </div>
            {{-- Equipment --}}
            <div>
                <p style="font-size:11px;font-weight:600;color:#9ca3af;text-transform:uppercase;letter-spacing:.06em;margin:0 0 6px">Daftar Alat yang Diambil</p>
                <div id="detail-equip-list"></div>
            </div>
            {{-- Notes --}}
            <div id="detail-notes-wrap">
                <p style="font-size:11px;font-weight:600;color:#9ca3af;text-transform:uppercase;letter-spacing:.06em;margin:0 0 4px">Catatan</p>
                <p id="detail-notes" style="font-size:13px;color:#374151;margin:0"></p>
            </div>
            {{-- Dates --}}
            <div style="display:flex;gap:14px;flex-wrap:wrap">
                <div>
                    <p style="font-size:11px;color:#9ca3af;margin:0 0 2px">Dibuat</p>
                    <p id="detail-created-at" style="font-size:12px;font-weight:600;color:#374151;margin:0"></p>
                </div>
                <div id="detail-completed-wrap">
                    <p style="font-size:11px;color:#9ca3af;margin:0 0 2px">Selesai</p>
                    <p id="detail-completed-at" style="font-size:12px;font-weight:600;color:#16a34a;margin:0"></p>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Modal Assign Teknisi --}}
<div id="modal-dismantle-ticket" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeAssignModal()">
    <div id="modal-dismantle-ticket-panel" style="background:#fff;border-radius:20px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:440px;overflow:hidden;animation:dialogIn .2s ease">
        <div style="padding:24px 24px 0;display:flex;align-items:center;justify-content:space-between">
            <div style="display:flex;align-items:center;gap:12px">
                <div style="width:44px;height:44px;background:#f0fdf4;border-radius:12px;display:flex;align-items:center;justify-content:center">
                    <i class="fas fa-user-pen" style="color:#16a34a;font-size:20px"></i>
                </div>
                <div>
                    <p style="font-size:16px;font-weight:700;color:#111827;margin:0">Ubah Penugasan Teknisi</p>
                    <p id="assign-customer-name" style="font-size:12px;color:#6b7280;margin:0"></p>
                </div>
            </div>
            <button onclick="closeAssignModal()" style="width:32px;height:32px;border-radius:8px;border:none;background:#f3f4f6;color:#6b7280;cursor:pointer;font-size:14px">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form id="form-assign" method="POST">
            @csrf
            <div style="padding:20px 24px 24px;display:flex;flex-direction:column;gap:14px">
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:8px">
                        Pilih Teknisi <span style="font-weight:400;color:#9ca3af">(bisa lebih dari satu)</span>
                    </label>
                    <div id="assign-tech-list" style="border:1.5px solid #d1d5db;border-radius:9px;overflow:hidden;max-height:180px;overflow-y:auto">
                        @foreach($technicians as $tech)
                        <label style="display:flex;align-items:center;gap:10px;padding:8px 12px;cursor:pointer;border-bottom:1px solid #f3f4f6"
                               onmouseover="this.style.background='#f9fafb'" onmouseout="this.style.background=''">
                            <input type="checkbox" name="technician_ids[]" value="{{ $tech->id }}"
                                   style="width:16px;height:16px;accent-color:#16a34a;cursor:pointer;flex-shrink:0">
                            <span style="font-size:13px;color:#111827">{{ $tech->name }}</span>
                        </label>
                        @endforeach
                    </div>
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:6px">Catatan</label>
                    <textarea name="notes" rows="2" placeholder="Catatan tambahan (opsional)..."
                              style="width:100%;padding:9px 12px;border:1.5px solid #d1d5db;border-radius:9px;font-size:13px;color:#111827;outline:none;resize:none;box-sizing:border-box"></textarea>
                </div>
                <div style="display:flex;gap:10px">
                    <button type="button" onclick="closeAssignModal()"
                            style="flex:1;background:#f3f4f6;color:#374151;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500">
                        Batal
                    </button>
                    <button type="submit"
                            style="flex:1;background:#16a34a;color:#fff;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600">
                        <i class="fas fa-save" style="margin-right:6px"></i>Simpan
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function openDetailModal(d) {
    document.getElementById('detail-ticket-number').textContent = d.ticket_number;
    document.getElementById('detail-status-label').textContent  = d.status_label;
    document.getElementById('detail-cust-name').textContent     = d.cust_name;
    document.getElementById('detail-cust-id').textContent       = d.cust_id;
    const phone = d.cust_phone;
    const phoneEl = document.getElementById('detail-cust-phone');
    phoneEl.textContent = phone ? '📱 ' + phone : '';
    document.getElementById('detail-cust-address').textContent  = d.cust_address ? '📍 ' + d.cust_address : '';
    document.getElementById('detail-package').textContent       = d.package ? 'Paket: ' + d.package : '';
    document.getElementById('detail-tech-names').textContent    = d.tech_names || 'Tanpa teknisi';

    // Equipment list
    const equipEl = document.getElementById('detail-equip-list');
    if (d.equip_list && d.equip_list.length > 0) {
        equipEl.innerHTML = d.equip_list.map(eq =>
            `<div style="display:flex;align-items:center;gap:8px;padding:6px 10px;background:#fffbeb;border:1px solid #fde68a;border-radius:7px;margin-bottom:4px">
                <i class="fas fa-box" style="color:#d97706;font-size:11px;flex-shrink:0"></i>
                <span style="font-size:13px;font-weight:600;color:#111827">${eq.name}</span>
                <span style="font-size:12px;color:#9ca3af">×${eq.qty || 1}</span>
                ${eq.sn ? `<span style="font-size:11px;color:#9ca3af;font-family:monospace">SN: ${eq.sn}</span>` : ''}
            </div>`
        ).join('');
    } else {
        equipEl.innerHTML = '<p style="font-size:12px;color:#9ca3af;font-style:italic;margin:0">Tidak ada daftar alat</p>';
    }

    const notes = d.notes || d.pickup_notes;
    const notesWrap = document.getElementById('detail-notes-wrap');
    notesWrap.style.display = notes ? '' : 'none';
    document.getElementById('detail-notes').textContent = notes || '';

    document.getElementById('detail-created-at').textContent  = d.created_at;
    const compWrap = document.getElementById('detail-completed-wrap');
    compWrap.style.display = d.completed_at ? '' : 'none';
    document.getElementById('detail-completed-at').textContent = d.completed_at || '';

    document.getElementById('modal-ticket-detail').classList.remove('hidden');
}
function closeDetailModal() {
    document.getElementById('modal-ticket-detail').classList.add('hidden');
}

function openAssignModal(ticketId, currentIds, custName) {
    document.getElementById('assign-customer-name').textContent = custName;
    document.getElementById('form-assign').action = '/customer-dismantles/tiket/' + ticketId + '/assign';
    const checks = document.querySelectorAll('#assign-tech-list input[type=checkbox]');
    checks.forEach(cb => {
        cb.checked = Array.isArray(currentIds) && currentIds.includes(parseInt(cb.value));
    });
    document.getElementById('modal-dismantle-ticket').classList.remove('hidden');
}
function closeAssignModal() {
    document.getElementById('modal-dismantle-ticket').classList.add('hidden');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeAssignModal(); closeDetailModal(); } });

// Bulk selection
const selectAll  = document.getElementById('select-all');
const toolbar    = document.getElementById('bulk-toolbar');
const bulkCount  = document.getElementById('bulk-count');

function getChecked() {
    return Array.from(document.querySelectorAll('.row-check:checked'));
}

function updateToolbar() {
    const checked = getChecked();
    if (checked.length > 0) {
        bulkCount.textContent = checked.length;
        toolbar.classList.remove('hidden');
    } else {
        toolbar.classList.add('hidden');
    }
    selectAll.indeterminate = checked.length > 0 && checked.length < document.querySelectorAll('.row-check').length;
    selectAll.checked = checked.length > 0 && checked.length === document.querySelectorAll('.row-check').length;
}

selectAll.addEventListener('change', function () {
    document.querySelectorAll('.row-check').forEach(cb => { cb.checked = this.checked; });
    updateToolbar();
});

document.querySelectorAll('.row-check').forEach(cb => {
    cb.addEventListener('change', updateToolbar);
});

function clearSelection() {
    document.querySelectorAll('.row-check').forEach(cb => { cb.checked = false; });
    selectAll.checked = false;
    toolbar.classList.add('hidden');
}

function submitBulkAction() {
    const action = document.getElementById('bulk-action-select').value;
    if (!action) { alert('Pilih aksi terlebih dahulu.'); return; }
    const ids = getChecked().map(cb => cb.value);
    if (ids.length === 0) { alert('Pilih minimal satu tiket.'); return; }

    const labels = { cancel: 'membatalkan', delete: 'menghapus' };
    if (!confirm(`Yakin ingin ${labels[action]} ${ids.length} tiket yang dipilih?`)) return;

    document.getElementById('bulk-action-input').value = action;
    const container = document.getElementById('bulk-ids-container');
    container.innerHTML = ids.map(id => `<input type="hidden" name="ticket_ids[]" value="${id}">`).join('');
    document.getElementById('bulk-form').submit();
}
</script>
<style>
@keyframes dialogIn {
    from { opacity:0; transform:scale(.95) translateY(8px) }
    to   { opacity:1; transform:scale(1)  translateY(0) }
}
</style>
@endpush
@endsection

@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Dismantle Alat')
@section('header', 'Dismantle Alat Pelanggan')

@section('content')
<div class="space-y-5">

    {{-- Stats --}}
    <div class="grid grid-cols-3 gap-4">
        <div class="bg-white rounded-xl p-4 border border-slate-200">
            <div class="text-xs text-slate-500">Sedang Diproses</div>
            <div class="text-2xl font-bold text-blue-600 mt-1">{{ $counts['in_progress'] }}</div>
        </div>
        <div class="bg-white rounded-xl p-4 border border-slate-200">
            <div class="text-xs text-slate-500">Alat Sudah Diambil</div>
            <div class="text-2xl font-bold text-green-600 mt-1">{{ $counts['taken'] }}</div>
        </div>
        <div class="bg-white rounded-xl p-4 border border-slate-200 {{ $counts['pending_return'] > 0 ? 'ring-2 ring-amber-400' : '' }}">
            <div class="text-xs text-slate-500">Serah Gudang (Perlu Konfirmasi)</div>
            <div class="text-2xl font-bold text-amber-600 mt-1">{{ $counts['pending_return'] }}</div>
        </div>
    </div>

    {{-- ── Pending Return (Teknisi mau serahkan ke Gudang) ── --}}
    @if($pendingReturnTickets->isNotEmpty())
    <div class="bg-white rounded-xl border-2 border-amber-300 overflow-hidden">
        <div class="px-5 py-3 bg-amber-50 border-b border-amber-200 flex items-center gap-2">
            <i class="fas fa-bell text-amber-500"></i>
            <h2 class="font-bold text-amber-800">Teknisi Ingin Menyerahkan Alat ke Gudang</h2>
            <span class="ml-auto text-xs bg-amber-500 text-white px-2 py-0.5 rounded-full font-bold">{{ $pendingReturnTickets->count() }}</span>
        </div>
        <div class="divide-y divide-slate-100">
            @foreach($pendingReturnTickets as $t)
            @php $cust = $t->dismantle?->customer; @endphp
            <div class="p-4 flex items-start gap-4">
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap mb-1">
                        <span class="font-mono text-xs text-indigo-600 font-semibold">{{ $t->ticket_number }}</span>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-orange-100 text-orange-700 text-xs rounded-full font-medium">
                            <i class="fas fa-rotate-left text-[9px]"></i> Serahkan ke Gudang
                        </span>
                    </div>
                    <p class="font-semibold text-slate-800">{{ $cust?->name ?? '—' }}</p>
                    <div class="flex flex-wrap gap-x-4 mt-1 text-xs text-slate-500">
                        <span><i class="fas fa-user-hard-hat mr-1"></i>Teknisi: {{ $t->technician?->name ?? '—' }}</span>
                        @if($t->pickup_at)
                        <span><i class="fas fa-clock mr-1"></i>Diambil: {{ $t->pickup_at->format('d M Y H:i') }}</span>
                        @endif
                    </div>
                    @if($t->pickup_notes)
                    <p class="text-xs text-slate-400 mt-1 italic">"{{ $t->pickup_notes }}"</p>
                    @endif

                    {{-- Equipment list --}}
                    @php $eqList = $t->equipment_list ?? []; @endphp
                    @if(!empty($eqList))
                    <div class="mt-2 p-2 bg-slate-50 rounded-lg border border-slate-200">
                        <p class="text-[10px] text-slate-500 font-semibold uppercase tracking-wide mb-1">Alat yang Dikembalikan:</p>
                        @foreach($eqList as $eq)
                        <div class="flex items-center gap-2 text-xs text-slate-600">
                            <i class="fas fa-box text-[9px] text-slate-400"></i>
                            <span class="font-medium">{{ $eq['name'] }}</span>
                            <span class="text-slate-400">× {{ $eq['qty'] ?? 1 }}</span>
                            @if(!empty($eq['sn']))
                            <span class="font-mono text-slate-400">SN: {{ $eq['sn'] }}</span>
                            @endif
                        </div>
                        @endforeach
                    </div>
                    @endif
                </div>
                <div class="flex flex-col gap-1.5 flex-shrink-0">
                    <button onclick="openResolveModal({{ $t->id }}, 'approved', '{{ addslashes($t->technician?->name ?? '') }}')"
                            class="inline-flex items-center gap-1.5 px-3 py-2 bg-green-600 text-white text-xs font-semibold rounded-lg hover:bg-green-700 transition-colors">
                        <i class="fas fa-check"></i> Terima
                    </button>
                    <button onclick="openResolveModal({{ $t->id }}, 'rejected', '{{ addslashes($t->technician?->name ?? '') }}')"
                            class="inline-flex items-center gap-1.5 px-3 py-2 bg-red-50 text-red-600 text-xs font-semibold rounded-lg hover:bg-red-100 border border-red-200 transition-colors">
                        <i class="fas fa-times"></i> Tolak
                    </button>
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Filter --}}
    <form method="GET" class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap gap-3 items-end">
        <div class="flex-1 min-w-40">
            <label class="block text-xs font-medium text-slate-600 mb-1">Cari Pelanggan</label>
            <input type="text" name="search" value="{{ request('search') }}"
                   placeholder="Nama pelanggan..."
                   class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-400">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Status</label>
            <select name="equipment_status" class="px-3 py-2 text-sm border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-400">
                <option value="" {{ !request('equipment_status') ? 'selected' : '' }}>Sedang Diproses</option>
                <option value="in_progress" {{ request('equipment_status') === 'in_progress' ? 'selected' : '' }}>Dalam Proses</option>
                <option value="taken" {{ request('equipment_status') === 'taken' ? 'selected' : '' }}>Sudah Diambil</option>
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">
                <i class="fas fa-search mr-1.5"></i> Cari
            </button>
            @if(request()->hasAny(['search','equipment_status']))
            <a href="{{ route('gudang.dismantle') }}" class="px-3 py-2 bg-slate-100 text-slate-700 text-sm rounded-lg hover:bg-slate-200">
                <i class="fas fa-times"></i>
            </a>
            @endif
        </div>
    </form>

    {{-- ── Main List ── --}}
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-3 border-b border-slate-200 flex items-center justify-between">
            <h2 class="font-semibold text-slate-800">Daftar Dismantle Aktif</h2>
            <span class="text-xs text-slate-500">{{ $dismantles->total() }} data</span>
        </div>
        <div class="divide-y divide-slate-100">
            @forelse($dismantles as $d)
            @php
                $cust    = $d->customer;
                $ticket  = $d->tickets->whereNotIn('status', ['cancelled'])->first();
                $techIds = $ticket?->technician_ids ?? [];
                $techNames = !empty($techIds)
                    ? \App\Models\User::whereIn('id', $techIds)->pluck('name')->implode(', ')
                    : ($ticket?->technician?->name ?? '');
                $eqList = $ticket?->equipment_list ?? [];
            @endphp
            <div class="p-4 hover:bg-slate-50 transition-colors">
                <div class="flex items-start gap-4">
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-2 flex-wrap mb-1">
                            <span class="font-semibold text-slate-800">{{ $cust->name }}</span>
                            <span class="text-xs text-slate-400">{{ $cust->customer_id }}</span>
                            @if($d->reason === 'overdue')
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-orange-100 text-orange-700 text-xs rounded-full">
                                <i class="fas fa-clock text-[9px]"></i> Jatuh Tempo
                            </span>
                            @else
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-red-100 text-red-700 text-xs rounded-full">
                                <i class="fas fa-power-off text-[9px]"></i> Off Permanen
                            </span>
                            @endif
                        </div>
                        <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500 mb-2">
                            <span><i class="fas fa-phone mr-1"></i>{{ $cust->whatsapp ?: ($cust->phone ?: '—') }}</span>
                            @if($d->total_arrears > 0)
                            <span class="text-red-600 font-medium"><i class="fas fa-exclamation-triangle mr-1"></i>Tunggakan: Rp {{ number_format($d->total_arrears, 0, ',', '.') }}</span>
                            @endif
                            @if($d->requested_at)
                            <span>Tiket dibuat: {{ $d->requested_at->format('d M Y') }}</span>
                            @endif
                        </div>

                        {{-- Status --}}
                        @php $bc = ['not_taken'=>'bg-gray-100 text-gray-600','in_progress'=>'bg-blue-100 text-blue-700','taken'=>'bg-green-100 text-green-700'][$d->equipment_status] ?? 'bg-gray-100 text-gray-600'; @endphp
                        <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full {{ $bc }}">
                            {{ $d->equipment_status_label }}
                        </span>

                        {{-- Ticket info --}}
                        @if($ticket)
                        <div class="mt-3 p-3 bg-slate-50 rounded-lg border border-slate-100">
                            <div class="flex items-center gap-2 flex-wrap mb-1.5">
                                <span class="font-mono text-xs text-indigo-600 font-semibold">{{ $ticket->ticket_number }}</span>
                                @php
                                    $tColors = ['in_progress'=>'bg-blue-100 text-blue-700','taking'=>'bg-indigo-100 text-indigo-700','pending_return'=>'bg-orange-100 text-orange-700','done'=>'bg-green-100 text-green-700'];
                                    $tc = $tColors[$ticket->status] ?? 'bg-gray-100 text-gray-600';
                                @endphp
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-medium {{ $tc }}">{{ $ticket->status_label }}</span>
                            </div>
                            <div class="text-xs text-slate-500 flex flex-wrap gap-3">
                                <span><i class="fas fa-user-hard-hat mr-1"></i>{{ $techNames ?: 'Tanpa teknisi' }}</span>
                                @if($ticket->pickup_at)
                                <span><i class="fas fa-truck mr-1"></i>Diambil {{ $ticket->pickup_at->format('d M Y') }}</span>
                                @endif
                                @if($ticket->pickup_action)
                                <span class="{{ $ticket->pickup_action === 'stok_saya' ? 'text-purple-600' : 'text-orange-600' }} font-medium">
                                    · {{ $ticket->pickup_action === 'stok_saya' ? 'Stok Teknisi' : 'Serah Gudang' }}
                                </span>
                                @endif
                            </div>
                            @if(!empty($eqList))
                            <div class="mt-2 pt-2 border-t border-slate-200">
                                <p class="text-[10px] text-slate-400 font-semibold uppercase tracking-wide mb-1">Daftar Alat:</p>
                                <div class="flex flex-wrap gap-x-3 gap-y-1">
                                    @foreach($eqList as $eq)
                                    <span class="text-xs text-slate-600">
                                        <i class="fas fa-box text-[9px] text-slate-400 mr-1"></i>
                                        <span class="font-medium">{{ $eq['name'] }}</span> ×{{ $eq['qty'] ?? 1 }}
                                        @if(!empty($eq['sn']))<span class="font-mono text-slate-400">({{ $eq['sn'] }})</span>@endif
                                    </span>
                                    @endforeach
                                </div>
                            </div>
                            @endif
                        </div>
                        @else
                        <p class="text-xs text-slate-400 mt-2 italic">Belum ada tiket</p>
                        @endif
                    </div>

                    <div class="flex flex-col items-end gap-2 flex-shrink-0">
                        @if($d->equipment_status === 'taken')
                        <span class="text-xs text-green-600 font-medium">
                            <i class="fas fa-circle-check"></i> Selesai
                        </span>
                        @elseif($ticket?->status === 'in_progress')
                        <span class="text-xs text-blue-500 italic">Teknisi sedang<br>dalam proses</span>
                        @elseif($ticket?->status === 'taking')
                        <span class="text-xs text-indigo-500 italic">Sedang diambil</span>
                        @endif
                    </div>
                </div>
            </div>
            @empty
            <div class="px-4 py-12 text-center text-slate-400">
                <i class="fas fa-inbox text-3xl mb-2 block"></i>
                <p>Belum ada permintaan dismantle aktif</p>
            </div>
            @endforelse
        </div>
        @if($dismantles->hasPages())
        <div class="px-4 py-3 border-t border-slate-200">
            {{ $dismantles->links() }}
        </div>
        @endif
    </div>

</div>

{{-- Modal Resolve Return --}}
<div id="modal-resolve" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99999;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeResolveModal()">
    <div id="modal-resolve-panel" style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:420px;overflow:hidden;animation:dialogIn .2s ease">
        <div style="padding:24px 24px 0;display:flex;align-items:center;gap:12px">
            <div id="resolve-icon-wrap" style="width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                <i id="resolve-icon" style="font-size:20px"></i>
            </div>
            <div>
                <p id="resolve-title" style="font-size:16px;font-weight:700;color:#111827;margin:0"></p>
                <p id="resolve-tech" style="font-size:12px;color:#6b7280;margin:0"></p>
            </div>
        </div>
        <form id="form-resolve" method="POST">
            @csrf
            <input type="hidden" name="resolution" id="resolve-resolution">
            <div style="padding:20px 24px 24px;display:flex;flex-direction:column;gap:14px">
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:6px">Catatan</label>
                    <textarea name="resolution_notes" rows="3" placeholder="Keterangan penerimaan/penolakan (opsional)..."
                              style="width:100%;padding:9px 12px;border:1.5px solid #d1d5db;border-radius:9px;font-size:13px;color:#111827;outline:none;resize:none;box-sizing:border-box"></textarea>
                </div>
                <div style="display:flex;gap:10px">
                    <button type="button" onclick="closeResolveModal()"
                            style="flex:1;background:#f3f4f6;color:#374151;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500">
                        Batal
                    </button>
                    <button type="submit" id="resolve-submit-btn"
                            style="flex:1;color:#fff;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600">
                        Konfirmasi
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function openResolveModal(ticketId, resolution, techName) {
    const isApprove = resolution === 'approved';
    document.getElementById('resolve-resolution').value = resolution;
    document.getElementById('form-resolve').action = '/gudang/dismantle-ticket/' + ticketId + '/resolve';
    document.getElementById('resolve-tech').textContent = 'Teknisi: ' + techName;
    document.querySelector('#form-resolve textarea[name=resolution_notes]').value = '';

    const iconWrap = document.getElementById('resolve-icon-wrap');
    const icon     = document.getElementById('resolve-icon');
    const title    = document.getElementById('resolve-title');
    const submitBtn = document.getElementById('resolve-submit-btn');

    if (isApprove) {
        iconWrap.style.background = '#f0fdf4';
        icon.className = 'fas fa-check-circle';
        icon.style.color = '#16a34a';
        title.textContent = 'Terima Pengembalian Alat';
        submitBtn.style.background = '#16a34a';
        submitBtn.textContent = 'Terima';
    } else {
        iconWrap.style.background = '#fef2f2';
        icon.className = 'fas fa-times-circle';
        icon.style.color = '#dc2626';
        title.textContent = 'Tolak Pengembalian';
        submitBtn.style.background = '#dc2626';
        submitBtn.textContent = 'Tolak';
    }

    document.getElementById('modal-resolve').classList.remove('hidden');
}
function closeResolveModal() {
    document.getElementById('modal-resolve').classList.add('hidden');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeResolveModal(); });
</script>
<style>
@keyframes dialogIn {
    from { opacity:0;transform:scale(.95) translateY(8px) }
    to   { opacity:1;transform:scale(1) translateY(0) }
}
</style>
@endpush
@endsection

@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Tiket Dismantle')
@section('header', 'Tiket Dismantle Pelanggan')

@section('content')
<div class="space-y-5">

    {{-- Tiket Aktif --}}
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-3 border-b border-slate-200 flex items-center justify-between">
            <h2 class="font-semibold text-slate-800 flex items-center gap-2">
                <i class="fas fa-truck-ramp-box text-amber-500"></i> Tiket Aktif
            </h2>
            <div class="flex items-center gap-3">
                <span class="text-xs text-slate-500">{{ $tickets->total() }} tiket</span>
                <a href="{{ route('teknisi.tickets.dismantle.report') }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-purple-100 text-purple-700 text-xs font-medium rounded-lg hover:bg-purple-200 transition-colors">
                    <i class="fas fa-chart-bar text-[10px]"></i> Laporan
                </a>
            </div>
        </div>
        <div class="divide-y divide-slate-100">
            @forelse($tickets as $ticket)
            @php
                $cust = $ticket->dismantle?->customer;
                $sColors = [
                    'pending'        => 'bg-yellow-100 text-yellow-700',
                    'in_progress'    => 'bg-blue-100 text-blue-700',
                    'taking'         => 'bg-indigo-100 text-indigo-700',
                    'pending_return' => 'bg-orange-100 text-orange-700',
                ];
                $sc = $sColors[$ticket->status] ?? 'bg-gray-100 text-gray-600';
                $equipList = $ticket->equipment_list ?? [];
            @endphp
            <div class="p-4 hover:bg-slate-50 transition-colors">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-2 flex-wrap mb-1">
                            <span class="font-mono text-xs text-indigo-600 font-semibold">{{ $ticket->ticket_number }}</span>
                            <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full font-medium {{ $sc }}">
                                {{ $ticket->status_label }}
                            </span>
                            @if($ticket->status === 'pending_return')
                            <span class="text-xs text-amber-600 font-medium flex items-center gap-1">
                                <i class="fas fa-clock text-[10px]"></i> Menunggu konfirmasi gudang
                            </span>
                            @endif
                        </div>

                        <p class="font-semibold text-slate-800">{{ $cust?->name ?? '—' }}</p>
                        <div class="flex flex-wrap gap-x-4 gap-y-1 mt-1.5 text-xs text-slate-500">
                            <span><i class="fas fa-phone mr-1"></i>{{ $cust?->whatsapp ?: ($cust?->phone ?: '—') }}</span>
                            <span><i class="fas fa-map-marker-alt mr-1"></i>{{ Str::limit($cust?->address ?? '—', 50) }}</span>
                            @if($cust?->modem_sn)
                            <span><i class="fas fa-router mr-1"></i>SN: {{ $cust->modem_sn }}</span>
                            @endif
                            @if($cust?->olt_port)
                            <span><i class="fas fa-network-wired mr-1"></i>OLT: {{ $cust->olt_port }}/{{ $cust->olt_ont_id }}</span>
                            @endif
                        </div>

                        @if($ticket->dismantle)
                        <div class="flex items-center gap-3 mt-2">
                            @if($ticket->dismantle->reason === 'overdue')
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-orange-100 text-orange-700 text-xs rounded-full">
                                <i class="fas fa-clock text-[9px]"></i> Jatuh Tempo
                            </span>
                            @else
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-red-100 text-red-700 text-xs rounded-full">
                                <i class="fas fa-power-off text-[9px]"></i> Off Permanen
                            </span>
                            @endif
                            @if($ticket->dismantle->total_arrears > 0)
                            <span class="text-xs text-red-600 font-medium">
                                Tunggakan: Rp {{ number_format($ticket->dismantle->total_arrears, 0, ',', '.') }}
                            </span>
                            @endif
                        </div>
                        @endif

                        {{-- Equipment list --}}
                        @if(!empty($equipList))
                        <div class="mt-2 p-2 bg-amber-50 border border-amber-200 rounded-lg">
                            <p class="text-[10px] text-amber-700 font-semibold uppercase tracking-wide mb-1.5">Alat yang Harus Diambil:</p>
                            <div class="space-y-1">
                                @foreach($equipList as $eq)
                                <div class="flex items-center gap-2 text-xs">
                                    <i class="fas fa-box text-amber-500 text-[9px] flex-shrink-0"></i>
                                    <span class="font-medium text-slate-700">{{ $eq['name'] }}</span>
                                    <span class="text-slate-500">× {{ $eq['qty'] ?? 1 }}</span>
                                    @if(!empty($eq['sn']))
                                    <span class="font-mono text-slate-400 text-[10px]">SN: {{ $eq['sn'] }}</span>
                                    @endif
                                </div>
                                @endforeach
                            </div>
                        </div>
                        @endif

                        {{-- pickup action info --}}
                        @if($ticket->pickup_action)
                        <div class="mt-2 text-xs text-slate-500">
                            Pilihan: <span class="font-semibold {{ $ticket->pickup_action === 'stok_saya' ? 'text-purple-700' : 'text-orange-700' }}">
                                {{ $ticket->pickup_action === 'stok_saya' ? 'Masukan ke Stok Saya' : 'Kembalikan ke Gudang' }}
                            </span>
                            @if($ticket->pickup_notes)
                            · <em>{{ $ticket->pickup_notes }}</em>
                            @endif
                        </div>
                        @endif

                        @if($ticket->notes)
                        <p class="text-xs text-slate-400 mt-1.5 italic">{{ $ticket->notes }}</p>
                        @endif
                    </div>

                    {{-- Action buttons --}}
                    <div class="flex flex-col items-end gap-2 flex-shrink-0">

                        @if($ticket->status === 'in_progress')
                        {{-- Step 1: Ambil Alat --}}
                        <form method="POST" action="{{ route('teknisi.tickets.dismantle.pickup', $ticket) }}">
                            @csrf
                            <button type="submit"
                                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-indigo-600 text-white text-xs font-semibold rounded-lg hover:bg-indigo-700 transition-colors">
                                <i class="fas fa-truck-ramp-box"></i> Ambil Alat
                            </button>
                        </form>

                        @elseif($ticket->status === 'taking')
                        {{-- Step 2: Pilih tindakan --}}
                        <div class="flex flex-col gap-1.5">
                            <p class="text-[10px] text-slate-400 text-right font-medium uppercase tracking-wide">Pilih Tindakan</p>
                            <button onclick="openActionModal({{ $ticket->id }}, 'stok', '{{ addslashes($cust?->name ?? '') }}')"
                                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-purple-600 text-white text-xs font-semibold rounded-lg hover:bg-purple-700 transition-colors">
                                <i class="fas fa-box-archive"></i> Stok Saya
                            </button>
                            <button onclick="openActionModal({{ $ticket->id }}, 'return', '{{ addslashes($cust?->name ?? '') }}')"
                                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-orange-500 text-white text-xs font-semibold rounded-lg hover:bg-orange-600 transition-colors">
                                <i class="fas fa-rotate-left"></i> Serahkan Gudang
                            </button>
                        </div>

                        @elseif($ticket->status === 'pending_return')
                        <span class="inline-flex items-center gap-1.5 px-3 py-2 bg-amber-50 text-amber-700 text-xs font-semibold rounded-lg border border-amber-200">
                            <i class="fas fa-hourglass-half"></i> Menunggu Gudang
                        </span>

                        @elseif($ticket->status === 'pending')
                        <span class="text-xs text-slate-400">Menunggu penugasan</span>
                        @endif

                        <span class="text-xs text-slate-400 whitespace-nowrap">
                            {{ $ticket->created_at->format('d M Y') }}
                        </span>
                    </div>
                </div>
            </div>
            @empty
            <div class="px-4 py-10 text-center text-slate-400">
                <i class="fas fa-check-circle text-3xl mb-2 block text-green-400"></i>
                <p>Tidak ada tiket dismantle aktif</p>
            </div>
            @endforelse
        </div>
        @if($tickets->hasPages())
        <div class="px-4 py-3 border-t border-slate-200">
            {{ $tickets->links() }}
        </div>
        @endif
    </div>

    {{-- Riwayat --}}
    @if($done->count())
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-3 border-b border-slate-200">
            <h2 class="font-semibold text-slate-800 flex items-center gap-2">
                <i class="fas fa-history text-slate-400"></i> Riwayat Selesai (20 Terakhir)
            </h2>
        </div>
        <div class="divide-y divide-slate-100">
            @foreach($done as $ticket)
            @php $cust = $ticket->dismantle?->customer; @endphp
            <div class="px-4 py-3 flex items-center justify-between gap-4">
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 mb-0.5 flex-wrap">
                        <span class="font-mono text-xs text-slate-400">{{ $ticket->ticket_number }}</span>
                        <span class="inline-flex items-center px-2 py-0.5 bg-green-100 text-green-700 text-xs rounded-full">Selesai</span>
                        @if($ticket->pickup_action)
                        <span class="text-xs {{ $ticket->pickup_action === 'stok_saya' ? 'text-purple-600' : 'text-orange-600' }}">
                            · {{ $ticket->pickup_action === 'stok_saya' ? 'Stok Saya' : 'Kembali ke Gudang' }}
                        </span>
                        @endif
                    </div>
                    <p class="font-medium text-slate-700 truncate">{{ $cust?->name ?? '—' }}</p>
                </div>
                <span class="text-xs text-slate-400 whitespace-nowrap flex-shrink-0">
                    {{ $ticket->completed_at?->format('d M Y') ?? '—' }}
                </span>
            </div>
            @endforeach
        </div>
    </div>
    @endif

</div>

{{-- Modal Tindakan (Stok / Serahkan ke Gudang) --}}
<div id="modal-action" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeActionModal()">
    <div id="modal-action-panel" style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:400px;overflow:hidden;animation:dialogIn .2s ease">
        <div style="padding:24px 24px 0">
            <div id="action-icon-wrap" style="width:52px;height:52px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 12px">
                <i id="action-icon" style="font-size:22px"></i>
            </div>
            <p id="action-title" style="font-size:15px;font-weight:700;color:#111827;margin:0 0 4px;text-align:center"></p>
            <p id="action-customer" style="font-size:13px;color:#6b7280;margin:0 0 16px;text-align:center"></p>
        </div>
        <form id="form-action" method="POST">
            @csrf
            <div style="padding:0 24px 24px;display:flex;flex-direction:column;gap:12px">
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:6px">Catatan (opsional)</label>
                    <textarea name="pickup_notes" rows="3" placeholder="Keterangan kondisi alat, lokasi, dll..."
                              style="width:100%;padding:9px 12px;border:1.5px solid #d1d5db;border-radius:9px;font-size:13px;color:#111827;outline:none;resize:none;box-sizing:border-box"></textarea>
                </div>
                <p id="action-info" style="font-size:12px;color:#6b7280;border-radius:8px;padding:10px 12px;margin:0"></p>
                <div style="display:flex;gap:10px">
                    <button type="button" onclick="closeActionModal()"
                            style="flex:1;background:#f3f4f6;color:#374151;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500">
                        Batal
                    </button>
                    <button type="submit" id="action-submit-btn"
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
function openActionModal(ticketId, type, custName) {
    const isStok = type === 'stok';
    const iconWrap  = document.getElementById('action-icon-wrap');
    const icon      = document.getElementById('action-icon');
    const title     = document.getElementById('action-title');
    const customer  = document.getElementById('action-customer');
    const info      = document.getElementById('action-info');
    const submitBtn = document.getElementById('action-submit-btn');
    const form      = document.getElementById('form-action');
    document.querySelector('#form-action textarea[name=pickup_notes]').value = '';

    if (isStok) {
        iconWrap.style.background = '#f3e8ff';
        icon.className = 'fas fa-box-archive';
        icon.style.color = '#7c3aed';
        title.textContent = 'Masukan ke Stok Saya';
        info.style.background = '#faf5ff';
        info.style.border = '1px solid #e9d5ff';
        info.innerHTML = '<i class="fas fa-info-circle" style="color:#7c3aed;margin-right:6px"></i>Alat akan langsung masuk stok pribadi Anda.';
        submitBtn.style.background = '#7c3aed';
        form.action = '/teknisi/tiket-dismantle/' + ticketId + '/stok';
    } else {
        iconWrap.style.background = '#fff7ed';
        icon.className = 'fas fa-rotate-left';
        icon.style.color = '#ea580c';
        title.textContent = 'Serahkan ke Gudang';
        info.style.background = '#fff7ed';
        info.style.border = '1px solid #fed7aa';
        info.innerHTML = '<i class="fas fa-info-circle" style="color:#ea580c;margin-right:6px"></i>Alat akan diserahkan ke gudang. Menunggu konfirmasi penerimaan dari gudang.';
        submitBtn.style.background = '#ea580c';
        form.action = '/teknisi/tiket-dismantle/' + ticketId + '/kembalikan';
    }

    customer.textContent = 'Pelanggan: ' + custName;
    document.getElementById('modal-action').classList.remove('hidden');
}
function closeActionModal() {
    document.getElementById('modal-action').classList.add('hidden');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeActionModal(); });
</script>
<style>
@keyframes dialogIn {
    from { opacity:0;transform:scale(.95) translateY(8px) }
    to   { opacity:1;transform:scale(1) translateY(0) }
}
</style>
@endpush
@endsection

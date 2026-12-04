{{-- PENARIKAN PERANGKAT: kartu di detail pelanggan (admin). Butuh $customer. Tersembunyi bila fitur nonaktif / tabel belum ada /
     tanpa izin device-retrieval.index, dan untuk pelanggan aktif yang tidak punya tugas tarik. --}}
@php
    $__dr = ['show' => false];
    try {
        $__u = auth()->user();
        $__ctx = app(\App\Services\DeveloperRoleContextService::class);
        $__conn = $customer->getConnectionName() ?: \Illuminate\Support\Facades\DB::getDefaultConnection();
        $__can = fn ($p) => $__u && ($__ctx->canUseDeveloperBypass($__u) || $__u->hasRole('Administrator') || $__ctx->canAccessPermission($__u, $p));
        if ($__u && \App\Support\Features\DeviceRetrieval\DeviceRetrieval::enabled($__conn) && $__can(\App\Support\Features\DeviceRetrieval\DeviceRetrieval::PERMISSION)) {
            $__open = \App\Support\Features\DeviceRetrieval\DeviceRetrieval::openTicketFor($customer);
            $__items = \App\Support\Features\DeviceRetrieval\DeviceRetrievalItem::on($__conn)->where('customer_id', $customer->id)->get(['id', 'dismantle_ticket_id', 'outcome']);
            $__dr = [
                'show'     => $customer->status !== 'active' || $__open || $__items->isNotEmpty(),
                'open'     => $__open,
                'pending'  => $__open ? $__items->where('dismantle_ticket_id', $__open->id)->whereNull('outcome')->count() : 0,
                'total'    => $__open ? $__items->where('dismantle_ticket_id', $__open->id)->count() : 0,
                'lost'     => $__items->where('outcome', 'lost')->count(),
                'returned' => $__items->whereIn('outcome', ['returned_good', 'damaged'])->count(),
                'canEdit'  => $__can(\App\Support\Features\DeviceRetrieval\DeviceRetrieval::PERMISSION_EDIT),
            ];
        }
    } catch (\Throwable $e) { $__dr = ['show' => false]; }
@endphp
@if($__dr['show'])
<div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
    <div class="flex items-center justify-between mb-2">
        <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-truck-ramp-box text-orange-500"></i> Penarikan Perangkat</h3>
        @if($__dr['open'])
        <a href="{{ route('device-retrieval.tasks.show', $__dr['open']->id) }}" class="text-xs text-blue-600 hover:underline">{{ $__dr['open']->ticket_number }} →</a>
        @endif
    </div>
    @if($__dr['open'])
        <p class="text-sm text-gray-700">Tugas tarik berjalan · {{ $__dr['open']->status_label }}</p>
        <p class="text-xs text-gray-500 mt-1">{{ $__dr['total'] - $__dr['pending'] }}/{{ $__dr['total'] }} perangkat tercatat · teknisi: {{ $__dr['open']->technicians_list->pluck('name')->implode(', ') ?: 'belum ditugaskan' }}</p>
    @else
        @if($__dr['returned'] || $__dr['lost'])
        <p class="text-xs text-gray-500 mb-2">Riwayat: {{ $__dr['returned'] }} perangkat kembali{{ $__dr['lost'] ? ', ' . $__dr['lost'] . ' hilang' : '' }}.</p>
        @endif
        @if($__dr['canEdit'])
        <form method="POST" action="{{ route('device-retrieval.tasks.store', $customer->id) }}" onsubmit="return confirm('Buat tugas tarik perangkat untuk pelanggan ini?')">
            @csrf
            <input type="text" name="notes" maxlength="500" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm mb-2" placeholder="Catatan untuk teknisi (opsional)">
            <button type="submit" class="w-full inline-flex justify-center items-center gap-2 px-3 py-2 bg-orange-500 text-white text-sm font-medium rounded-lg hover:bg-orange-600"><i class="fas fa-truck-ramp-box"></i> Buat Tugas Tarik</button>
        </form>
        @else
        <p class="text-xs text-gray-500">Belum ada tugas tarik perangkat.</p>
        @endif
    @endif
</div>
@endif

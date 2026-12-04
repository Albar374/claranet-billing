{{-- SLA TIKET: ringkasan SLA di detail tiket. Diam (tidak tampil apa pun) bila fitur mati / tabel belum ada / tiket tanpa SLA. --}}
@php
    $__sla = null;
    try {
        if (isset($ticket) && \App\Support\Features\Sla\Sla::enabled()) {
            $__slaConn = $ticket->getConnectionName() ?: \Illuminate\Support\Facades\DB::getDefaultConnection();
            if (\App\Support\Features\Sla\Sla::ready($__slaConn)) {
                $__sla = \App\Support\Features\Sla\TicketSla::on($__slaConn)->with('policy')->where('ticket_id', $ticket->id)->first();
            }
        }
    } catch (\Throwable) {
        $__sla = null;
    }
@endphp
@if($__sla)
@php
    $__st = \App\Support\Features\Sla\Sla::stateOf($__sla);
    $__info = \App\Support\Features\Sla\Sla::STATES[$__st];
@endphp
<div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
        <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-stopwatch text-gray-400 mr-1.5"></i>SLA Tiket
            @if($__sla->policy)<span class="text-xs font-normal text-gray-400">· {{ $__sla->policy->name }} ({{ $__sla->policy->business_hours ? 'jam kerja' : '24/7' }})</span>@endif
        </h3>
        <div class="flex items-center gap-2">
            <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $__info['cls'] }}">{{ $__info['label'] }}</span>
            @if($__sla->escalation_level)<span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-purple-100 text-purple-700">Eskalasi L{{ $__sla->escalation_level }}</span>@endif
        </div>
    </div>
    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2 text-sm">
        <div>
            <dt class="text-gray-400 text-xs">Target respons</dt>
            <dd class="text-gray-800">{{ $__sla->response_due_at?->format('d M Y, H:i') ?? '—' }}
                @if($__sla->responded_at)
                    <span class="text-xs {{ $__sla->response_breached ? 'text-red-600' : 'text-green-600' }}">· direspons {{ $__sla->responded_at->format('d M H:i') }}</span>
                @else
                    <span class="text-xs {{ $__sla->response_due_at && now()->gt($__sla->response_due_at) ? 'text-red-600' : 'text-gray-500' }}">· {{ \App\Support\Features\Sla\Sla::humanLeft($__sla->response_due_at) }}</span>
                @endif
            </dd>
        </div>
        <div>
            <dt class="text-gray-400 text-xs">Target selesai</dt>
            <dd class="text-gray-800">{{ $__sla->resolve_due_at?->format('d M Y, H:i') ?? '—' }}
                @if($__sla->resolved_at)
                    <span class="text-xs {{ $__sla->resolve_breached ? 'text-red-600' : 'text-green-600' }}">· selesai {{ $__sla->resolved_at->format('d M H:i') }}</span>
                @else
                    <span class="text-xs {{ $__sla->resolve_due_at && now()->gt($__sla->resolve_due_at) ? 'text-red-600' : 'text-gray-500' }}">· {{ \App\Support\Features\Sla\Sla::humanLeft($__sla->resolve_due_at) }}</span>
                @endif
            </dd>
        </div>
    </dl>
</div>
@endif

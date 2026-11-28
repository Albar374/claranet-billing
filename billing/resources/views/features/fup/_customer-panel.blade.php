{{-- FUP & NIGHT BOOST: panel di detail pelanggan (admin). Butuh $customer.
     Tabel belum ada / paket tanpa aturan & tanpa state / error → tidak tampil. Tidak pernah menggagalkan halaman. --}}
@php
    $__f = null;
    try {
        if (isset($customer) && $customer && \Illuminate\Support\Facades\Route::has('fup.index')
            && \App\Support\Features\Fup\Fup::ready(\App\Support\Features\Fup\Fup::conn($customer))) {
            $__conn = \App\Support\Features\Fup\Fup::conn($customer);
            $__rule = \App\Support\Features\Fup\Fup::rule($customer);
            $__st = \App\Support\Features\Fup\Models\CustomerFupState::on($__conn)->where('customer_id', $customer->id)->first();
            if ($__rule || $__st?->applied) {
                $__u = \App\Support\Features\Fup\Fup::usage($customer);
                [$__ps, $__pe] = \App\Support\Features\Fup\Fup::period($customer);
                $__f = [
                    'enabled'  => \App\Support\Features\Fup\Fup::enabled(),
                    'rule'     => $__rule,
                    'state'    => $__st,
                    'used'     => (int) ($__u?->counted_bytes ?? 0),
                    'night'    => (int) ($__u?->night_bytes ?? 0),
                    'limit'    => \App\Support\Features\Fup\Fup::limitBytes($customer, $__rule),
                    'extra'    => \App\Support\Features\Fup\Fup::extraGb($customer),
                    'period'   => $__ps->format('d/m/Y') . ' – ' . $__pe->copy()->subDay()->format('d/m/Y'),
                    'sampled'  => $__st?->sampled_at,
                ];
            }
        }
        $__u2 = auth()->user();
        $__ctx = app(\App\Services\DeveloperRoleContextService::class);
        $__canFup = $__u2 && ($__ctx->canUseDeveloperBypass($__u2) || $__u2->hasRole('Administrator') || $__ctx->canAccessPermission($__u2, 'fup.index.edit'));
    } catch (\Throwable $e) { $__f = null; $__canFup = false; }
    $__gb = fn ($b) => \App\Support\Features\Fup\Fup::gbLabel(((int) $b) / \App\Support\Features\Fup\Fup::GB);
@endphp
@if($__f)
<div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
    <div class="flex items-center justify-between mb-3 gap-2">
        <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-gauge-simple text-blue-500"></i> FUP & Night Boost</h3>
        @php $__ap = $__f['state']?->applied; @endphp
        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $__ap === 'throttle' ? 'bg-red-100 text-red-700' : ($__ap === 'night' ? 'bg-indigo-100 text-indigo-700' : 'bg-gray-100 text-gray-600') }}">
            {{ $__ap === 'throttle' ? 'Throttle' : ($__ap === 'night' ? 'Kecepatan malam' : 'Kecepatan paket') }}
        </span>
    </div>
    @unless($__f['enabled'])<p class="text-xs text-yellow-700 mb-2">Fitur FUP sedang nonaktif.</p>@endunless
    <dl class="text-sm space-y-1">
        <div class="flex justify-between gap-2"><dt class="text-gray-500">Periode</dt><dd class="text-gray-800">{{ $__f['period'] }}</dd></div>
        @if($__f['limit'] !== null)
        <div class="flex justify-between gap-2"><dt class="text-gray-500">Terpakai</dt><dd class="font-semibold text-gray-800">{{ $__gb($__f['used']) }} / {{ $__gb($__f['limit']) }}</dd></div>
        @if($__f['extra'] > 0)<div class="flex justify-between gap-2"><dt class="text-gray-500">Tambahan kuota</dt><dd class="text-gray-800">{{ \App\Support\Features\Fup\Fup::gbLabel($__f['extra']) }}</dd></div>@endif
        @endif
        @if($__f['night'] > 0)<div class="flex justify-between gap-2"><dt class="text-gray-500">Malam (tidak dihitung)</dt><dd class="text-gray-800">{{ $__gb($__f['night']) }}</dd></div>@endif
        @if($__f['rule'] && $__f['rule']->night_enabled)<div class="flex justify-between gap-2"><dt class="text-gray-500">Jendela malam</dt><dd class="text-gray-800">{{ $__f['rule']->night_start }}–{{ $__f['rule']->night_end }}{{ $__f['rule']->hasNight() ? ' · ' . \App\Support\Features\Fup\Fup::rateLabel($__f['rule']->night_rate_down) : '' }}</dd></div>@endif
        <div class="flex justify-between gap-2"><dt class="text-gray-500">Sampel terakhir</dt><dd class="text-gray-800">{{ $__f['sampled']?->format('d/m H:i') ?? '-' }}</dd></div>
        @if($__f['state']?->network_target)<div class="flex justify-between gap-2"><dt class="text-gray-500">Target jaringan</dt><dd class="text-gray-800 font-mono text-xs">{{ $__f['state']->network_mode }}: {{ $__f['state']->network_target }}</dd></div>@endif
    </dl>
    @if($__f['state']?->error)<p class="text-xs text-red-600 mt-2">{{ $__f['state']->error }}</p>@endif
    @if($__canFup)
    <div class="mt-3 pt-3 border-t border-gray-100 space-y-2">
        @if($__f['limit'] !== null)
        <form method="POST" action="{{ route('fup.customers.grant.store', $customer->id) }}" class="flex flex-wrap gap-2 items-center">
            @csrf
            <input type="number" name="gb" min="0.1" step="0.1" value="10" required class="w-20 px-2 py-1 border border-gray-300 rounded-lg text-sm" title="GB">
            <input type="text" name="note" maxlength="200" required placeholder="Alasan (tercatat)" class="flex-1 min-w-[8rem] px-2 py-1 border border-gray-300 rounded-lg text-sm">
            <button type="submit" class="px-3 py-1 bg-green-600 text-white text-xs font-medium rounded-lg hover:bg-green-700"><i class="fas fa-plus mr-1"></i>Beri GB</button>
        </form>
        @endif
        <div class="flex flex-wrap gap-3">
            <form method="POST" action="{{ route('fup.customers.sync.update', $customer->id) }}">
                @csrf
                <button type="submit" class="text-xs text-blue-600 hover:underline"><i class="fas fa-rotate mr-1"></i>Evaluasi ulang</button>
            </form>
            @if($__f['limit'] !== null)
            <form method="POST" action="{{ route('fup.customers.usage.destroy', $customer->id) }}" onsubmit="return confirm('Nolkan pemakaian periode ini?');">
                @csrf @method('DELETE')
                <button type="submit" class="text-xs text-red-600 hover:underline"><i class="fas fa-eraser mr-1"></i>Reset pemakaian</button>
            </form>
            @endif
        </div>
    </div>
    @endif
</div>
@endif

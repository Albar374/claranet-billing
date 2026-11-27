{{-- RETENSI: risiko berhenti pelanggan di detail pelanggan (admin). Butuh $customer. Tersembunyi bila fitur nonaktif / tabel belum ada. --}}
@php
    $__cs = null; $__show = false; $__fu = null;
    try {
        if (\App\Support\Features\Churn\ChurnRisk::enabled() && $customer->status === 'active') {
            $__cs = \App\Support\Features\Churn\ChurnRisk::forCustomer($customer);
            $__show = \App\Support\Features\Churn\ChurnRisk::ready($customer->getConnectionName());
            if ($__show) {
                $__fu = \App\Models\ChurnFollowup::on($customer->getConnectionName() ?: \Illuminate\Support\Facades\DB::getDefaultConnection())
                    ->where('customer_id', $customer->id)->latest('id')->first();
            }
        }
    } catch (\Throwable $e) { $__show = false; }
    $__lvl = $__cs->level ?? null;
    $__box = ['tinggi' => 'border-red-200 bg-red-50', 'sedang' => 'border-amber-200 bg-amber-50', 'rendah' => 'border-gray-100 bg-white'];
@endphp
@if($__show)
<div class="rounded-xl shadow-sm border p-5 {{ $__box[$__lvl] ?? 'border-gray-100 bg-white' }}">
    <div class="flex items-center justify-between mb-2">
        <h3 class="font-semibold text-gray-800 flex items-center gap-2">
            <i class="fas fa-heart-crack {{ $__lvl === 'tinggi' ? 'text-red-500' : ($__lvl === 'sedang' ? 'text-amber-500' : 'text-gray-400') }}"></i> Risiko Berhenti
        </h3>
        @if($__cs)
        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ \App\Support\Features\Churn\ChurnRisk::LEVEL_BADGES[$__lvl] ?? 'bg-gray-100 text-gray-600' }}">
            {{ \App\Support\Features\Churn\ChurnRisk::LEVELS[$__lvl] ?? $__lvl }} · {{ $__cs->score }}
        </span>
        @endif
    </div>
    @if($__cs)
        @forelse($__cs->reasonTexts() as $__t)
        <p class="text-xs text-gray-700 leading-5"><i class="fas fa-circle text-[5px] align-middle text-gray-400 mr-1"></i>{{ $__t }}</p>
        @empty
        <p class="text-xs text-gray-500">Tidak ada sinyal risiko.</p>
        @endforelse
        <p class="text-[11px] text-gray-400 mt-2">Dihitung {{ $__cs->computed_at?->format('d/m/Y H:i') }}</p>
    @else
        <p class="text-xs text-gray-500">Skor belum dihitung.</p>
    @endif
    @if($__fu)
    <p class="text-[11px] text-gray-500 mt-1"><i class="fas fa-clock-rotate-left mr-1"></i>{{ $__fu->actionLabel() }} · {{ $__fu->created_at?->format('d/m/Y H:i') }}</p>
    @endif
    @if(\Illuminate\Support\Facades\Route::has('churn.index'))
    <a href="{{ route('churn.index', ['q' => $customer->customer_id, 'level' => 'semua', 'scope' => 'all']) }}" class="inline-flex items-center gap-1 mt-3 text-xs text-blue-600 hover:underline">
        Tindak lanjut <i class="fas fa-arrow-right"></i>
    </a>
    @endif
</div>
@endif

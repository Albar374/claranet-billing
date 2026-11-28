{{-- MUTASI BANK: kode unik transfer + mutasi yang tercocokkan, di sidebar detail invoice admin. Butuh $invoice. --}}
@php
    $__bmInfo = null; $__bmMatched = collect();
    try {
        if (class_exists(\App\Support\Features\BankMutation\BankMutation::class) && \App\Support\Features\BankMutation\BankMutation::enabled()) {
            $__bmConn = $invoice->getConnectionName() ?: \Illuminate\Support\Facades\DB::getDefaultConnection();
            $__bmInfo = \App\Support\Features\BankMutation\BankMutation::transferInfo($invoice);
            if (\App\Support\Features\BankMutation\BankMutation::hasTable(\App\Support\Features\BankMutation\BankMutation::CONN, 'bank_mutations')) {
                $__bmMatched = \App\Support\Features\BankMutation\Mutation::where('invoice_connection', $__bmConn)
                    ->where('invoice_id', $invoice->id)->orderByDesc('id')->limit(5)->get();
            }
        }
    } catch (\Throwable) { $__bmInfo = null; $__bmMatched = collect(); }
@endphp
@if($__bmInfo || $__bmMatched->isNotEmpty())
<div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
    <h3 class="font-semibold text-gray-800 mb-3 flex items-center gap-2">
        <i class="fas fa-building-columns text-indigo-500"></i> Transfer Kode Unik
    </h3>
    @if($__bmInfo)
    <p class="text-2xl font-bold text-indigo-700">Rp {{ number_format($__bmInfo['amount'], 0, ',', '.') }}</p>
    <p class="text-xs text-gray-500 mt-1">
        Sisa tagihan Rp {{ number_format($__bmInfo['base_amount'], 0, ',', '.') }} + kode unik <b>{{ $__bmInfo['unique_code'] }}</b>
        @if($__bmInfo['expires']) · berlaku s/d {{ $__bmInfo['expires']->format('d/m/Y H:i') }} @endif
    </p>
    <p class="text-xs text-gray-400 mt-2">Kode unik tidak mengubah total invoice. Transfer dengan nominal ini dicocokkan otomatis dari mutasi bank.</p>
    @endif
    @if($__bmMatched->isNotEmpty())
    <div class="mt-3 pt-3 border-t border-gray-100 space-y-1">
        @foreach($__bmMatched as $__bmM)
        <a href="{{ route('bank-mutations.show', $__bmM->id) }}" class="flex items-center justify-between text-xs text-gray-600 hover:text-indigo-600">
            <span><i class="fas fa-arrow-down-long text-green-500 mr-1"></i> Mutasi #{{ $__bmM->id }} · {{ $__bmM->mutation_date?->format('d/m/Y') }}</span>
            <span class="font-semibold">Rp {{ number_format((float) $__bmM->amount, 0, ',', '.') }}</span>
        </a>
        @endforeach
    </div>
    @endif
</div>
@endif

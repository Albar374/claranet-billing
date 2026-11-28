{{-- MUTASI BANK: instruksi transfer kode unik di daftar tagihan portal pelanggan. Butuh $inv (Invoice). --}}
@php
    $__bmInfo = null;
    try {
        if (class_exists(\App\Support\Features\BankMutation\BankMutation::class) && \App\Support\Features\BankMutation\BankMutation::enabled()
            && in_array($inv->status, \App\Support\Features\BankMutation\BankMutation::OPEN_STATUSES, true)) {
            $__bmInfo = \App\Support\Features\BankMutation\BankMutation::transferInfo($inv);
        }
    } catch (\Throwable) { $__bmInfo = null; }
@endphp
@if($__bmInfo)
<details class="mt-3 rounded-xl border border-purple-100 bg-purple-50/50 px-3 py-2 text-sm">
    <summary class="cursor-pointer text-purple-700 font-medium text-xs">
        <i class="fas fa-building-columns mr-1"></i> Bayar via transfer bank — Rp {{ number_format($__bmInfo['amount'], 0, ',', '.') }}
    </summary>
    <div class="mt-2 space-y-2">
        <div class="flex items-center gap-2 flex-wrap">
            <span class="text-lg font-bold text-gray-800">Rp {{ number_format($__bmInfo['amount'], 0, ',', '.') }}</span>
            <button type="button" onclick="navigator.clipboard.writeText('{{ $__bmInfo['amount'] }}');this.textContent='Tersalin';"
                    class="px-2 py-0.5 text-xs border border-purple-300 text-purple-700 rounded-lg bg-white">Salin nominal</button>
        </div>
        <p class="text-xs text-gray-500">
            Tagihan Rp {{ number_format($__bmInfo['base_amount'], 0, ',', '.') }} + kode unik <b>{{ $__bmInfo['unique_code'] }}</b>
            @if($__bmInfo['expires']) · berlaku s/d {{ $__bmInfo['expires']->isoFormat('D MMM YYYY HH:mm') }} @endif
        </p>
        @foreach($__bmInfo['accounts'] as $__bmAcc)
        <div class="flex items-center justify-between gap-2 bg-white rounded-lg border border-gray-100 px-3 py-2">
            <div class="text-xs text-gray-700">
                <b>{{ $__bmAcc['bank'] }}</b> · <span class="font-mono">{{ $__bmAcc['number'] }}</span>
                <span class="block text-gray-400">a.n. {{ $__bmAcc['name'] }}</span>
            </div>
            <button type="button" onclick="navigator.clipboard.writeText(@js(preg_replace('/\s+/', '', $__bmAcc['number'])));this.textContent='Tersalin';"
                    class="px-2 py-0.5 text-xs border border-gray-300 text-gray-600 rounded-lg">Salin</button>
        </div>
        @endforeach
        <p class="text-xs text-amber-700 bg-amber-50 rounded-lg px-3 py-2">{{ $__bmInfo['note'] }}</p>
    </div>
</details>
@endif

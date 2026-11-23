{{-- KONTRAK DIGITAL: kartu ringkas di detail pelanggan (admin). Butuh $customer. --}}
@php
    $__k = null; $__show = false;
    try {
        if (\App\Support\Features\Contract::ready($customer->getConnectionName())) {
            $__k = \App\Support\Features\Contract::forCustomer($customer);
            $__show = $__k || \App\Support\Features\Contract::enabled();
        }
    } catch (\Throwable $e) { $__show = false; }
    $__badge = ['draft' => 'bg-gray-100 text-gray-600', 'sent' => 'bg-yellow-100 text-yellow-700', 'signed' => 'bg-green-100 text-green-700', 'void' => 'bg-red-100 text-red-700'];
@endphp
@if($__show)
<div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5" x-data="{ copied: false }">
    <div class="flex items-center justify-between mb-3">
        <h3 class="font-semibold text-gray-800 flex items-center gap-2">
            <i class="fas fa-file-signature text-blue-500"></i> Kontrak
        </h3>
        @if($__k)
        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $__badge[$__k->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $__k->statusLabel() }}</span>
        @endif
    </div>
    @if($__k)
        @php $__link = \App\Support\Features\Contract::signUrl($__k); @endphp
        <p class="text-xs text-gray-500 font-mono">{{ $__k->number }}</p>
        @if($__k->isSigned())
        <p class="text-xs text-gray-500 mt-1">Ditandatangani {{ $__k->signer_name }} · {{ $__k->signed_at?->format('d/m/Y H:i') }}</p>
        @elseif($__k->sent_at)
        <p class="text-xs text-gray-500 mt-1">Dikirim {{ $__k->sent_at->format('d/m/Y H:i') }}</p>
        @endif
        <div class="flex flex-wrap gap-1.5 mt-3">
            @if($__k->isSigned())
            <a href="{{ route('contracts.pdf', $__k) }}" target="_blank" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100">
                <i class="fas fa-file-pdf"></i> Unduh PDF
            </a>
            @else
            <button type="button" @click="navigator.clipboard.writeText(@js($__link)); copied = true; setTimeout(() => copied = false, 1500)"
                    class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-gray-100 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-200">
                <i class="fas fa-copy"></i> <span x-text="copied ? 'Tersalin' : 'Salin Link'"></span>
            </button>
            <a href="{{ $__link }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-gray-100 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-200">
                <i class="fas fa-pen-nib"></i> Tanda Tangan
            </a>
            <form method="POST" action="{{ route('contracts.resend', $__k) }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-green-50 text-green-700 text-xs font-medium rounded-lg hover:bg-green-100">
                    <i class="fab fa-whatsapp"></i> Kirim Ulang
                </button>
            </form>
            @endif
        </div>
    @else
        <p class="text-xs text-gray-500">Belum ada kontrak berlangganan.</p>
        <form method="POST" action="{{ route('contracts.store') }}" class="mt-3">
            @csrf
            <input type="hidden" name="customer_id" value="{{ $customer->id }}">
            <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700">
                <i class="fas fa-paper-plane"></i> Buat & Kirim Kontrak
            </button>
        </form>
    @endif
</div>
@endif

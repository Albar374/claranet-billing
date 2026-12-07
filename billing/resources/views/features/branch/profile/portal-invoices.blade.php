@php
    // MULTI CABANG — kartu kantor cabang di daftar tagihan portal pelanggan. Saklar mati → tidak ada output.
    $bp = \App\Support\Features\Branch\BranchProfile::forCustomer($customer ?? null);
    $bpLogo = $bp ? \App\Support\Features\Branch\BranchProfile::logoSrc($bp) : null;
    $bpWa = $bp ? \App\Support\Features\Branch\BranchProfile::waNumber($bp['whatsapp']) : '';
@endphp
@if($bp)
    <div class="mt-4 border border-gray-100 rounded-xl p-4 bg-gray-50 text-xs text-gray-600 space-y-1">
        <div class="flex items-center gap-2 mb-1">
            @if($bpLogo)<img src="{{ $bpLogo }}" alt="Logo cabang" class="h-7">@else<i class="fas fa-building text-blue-500"></i>@endif
            <div>
                <p class="text-xs uppercase tracking-wide text-gray-400 font-semibold">Kantor Cabang</p>
                <p class="text-sm font-bold text-gray-800">{{ $bp['name'] }}</p>
            </div>
        </div>
        @if($bp['address'])<p><i class="fas fa-map-marker-alt w-4 text-gray-400"></i> {{ $bp['address'] }}</p>@endif
        @if($bp['phone'])<p><i class="fas fa-phone w-4 text-gray-400"></i> {{ $bp['phone'] }}</p>@endif
        @if($bp['whatsapp'])<p><i class="fab fa-whatsapp w-4 text-green-500"></i> <a href="https://wa.me/{{ $bpWa }}" target="_blank" rel="noopener" class="text-green-600 font-semibold">{{ $bp['whatsapp'] }}</a></p>@endif
        @if($bp['email'])<p><i class="fas fa-envelope w-4 text-gray-400"></i> {{ $bp['email'] }}</p>@endif
        @if($bp['bank_accounts'])
        <p class="pt-1 font-semibold text-gray-700">Rekening Pembayaran Cabang</p>
        @foreach($bp['bank_accounts'] as $acc)
        <p><span class="font-semibold">{{ $acc['bank'] }}</span> <span class="font-mono">{{ $acc['number'] }}</span>@if($acc['holder']) a.n. {{ $acc['holder'] }}@endif</p>
        @endforeach
        @endif
        @if($bp['invoice_note'])<p class="pt-1 text-gray-500">{!! nl2br(e($bp['invoice_note'])) !!}</p>@endif
    </div>
@endif

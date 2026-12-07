@php
    // MULTI CABANG — identitas cabang di cetak invoice. Saklar mati → tidak ada output sama sekali.
    $bp = \App\Support\Features\Branch\BranchProfile::forInvoice($invoice ?? null);
    $bpLogo = $bp ? \App\Support\Features\Branch\BranchProfile::logoSrc($bp) : null;
@endphp
@if($bp)
            <div style="border:1px solid #e5e7eb;border-left:3px solid {{ $themeColor ?? '#1e40af' }};border-radius:4px;padding:6px 12px;font-size:11px;color:#374151;margin-bottom:6px;line-height:1.5">
                @if($bpLogo)<img src="{{ $bpLogo }}" alt="Logo cabang" style="height:28px;display:block;margin-bottom:3px">@endif
                <div style="font-weight:bold;color:{{ $themeColor ?? '#1e40af' }}">Cabang {{ $bp['name'] }}</div>
                @if($bp['address'])<div>{{ $bp['address'] }}</div>@endif
                @if($bp['phone'] || $bp['whatsapp'])<div>@if($bp['phone'])Telp: {{ $bp['phone'] }}@endif @if($bp['whatsapp'])WA: {{ $bp['whatsapp'] }}@endif</div>@endif
                @if($bp['email'])<div>{{ $bp['email'] }}</div>@endif
                @if($bp['bank_accounts'])
                <div style="margin-top:3px"><strong>Rekening Pembayaran:</strong></div>
                @foreach($bp['bank_accounts'] as $acc)
                <div>{{ $acc['bank'] }} {{ $acc['number'] }}@if($acc['holder']) a.n. {{ $acc['holder'] }}@endif</div>
                @endforeach
                @endif
                @if($bp['invoice_note'])<div style="margin-top:3px;color:#6b7280;white-space:pre-line">{{ $bp['invoice_note'] }}</div>@endif
            </div>
@endif

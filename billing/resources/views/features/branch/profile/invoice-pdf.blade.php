@php
    // MULTI CABANG — identitas cabang di PDF invoice (dompdf: inline style, logo = path file lokal).
    // Saklar mati → tidak ada output sama sekali.
    $bp = \App\Support\Features\Branch\BranchProfile::forInvoice($invoice ?? null);
    $bpLogo = $bp ? \App\Support\Features\Branch\BranchProfile::logoSrc($bp, true) : null;
@endphp
@if($bp)
            <div style="border:1px solid #e5e7eb;border-left:3px solid {{ $tc ?? '#1e40af' }};padding:5px 10px;font-size:10px;color:#374151;margin-bottom:6px;line-height:1.4">
                @if($bpLogo)<img src="{{ $bpLogo }}" alt="Logo cabang" style="height:24px;display:block;margin-bottom:3px">@endif
                <div style="font-weight:bold;color:{{ $tc ?? '#1e40af' }}">Cabang {{ $bp['name'] }}</div>
                @if($bp['address'])<div>{{ $bp['address'] }}</div>@endif
                @if($bp['phone'] || $bp['whatsapp'])<div>@if($bp['phone'])Telp: {{ $bp['phone'] }}@endif @if($bp['whatsapp'])WA: {{ $bp['whatsapp'] }}@endif</div>@endif
                @if($bp['email'])<div>{{ $bp['email'] }}</div>@endif
                @if($bp['bank_accounts'])
                <div style="margin-top:3px"><strong>Rekening Pembayaran:</strong></div>
                @foreach($bp['bank_accounts'] as $acc)
                <div>{{ $acc['bank'] }} {{ $acc['number'] }}@if($acc['holder']) a.n. {{ $acc['holder'] }}@endif</div>
                @endforeach
                @endif
                @if($bp['invoice_note'])<div style="margin-top:3px;color:#6b7280">{!! nl2br(e($bp['invoice_note'])) !!}</div>@endif
            </div>
@endif

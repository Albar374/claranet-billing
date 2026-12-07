@php
    // MULTI CABANG — identitas cabang di halaman invoice publik. Saklar mati → tidak ada output sama sekali.
    $bp = \App\Support\Features\Branch\BranchProfile::forInvoice($invoice ?? null);
    $bpLogo = $bp ? \App\Support\Features\Branch\BranchProfile::logoSrc($bp) : null;
    $bpColor = $tc ?? '#1e40af';
    $bpWa = $bp ? \App\Support\Features\Branch\BranchProfile::waNumber($bp['whatsapp']) : '';
@endphp
@if($bp)
            <div style="margin-top:20px;padding:16px 20px;background:#f8fafc;border:1px solid #e5e7eb;border-left:4px solid {{ $bpColor }};border-radius:0 12px 12px 0;font-size:12px;color:#374151;line-height:1.7">
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:4px">
                    @if($bpLogo)<img src="{{ $bpLogo }}" alt="Logo cabang" style="height:28px">@endif
                    <div>
                        <div style="font-size:10px;color:#9ca3af;text-transform:uppercase;letter-spacing:1px;font-weight:600">Kantor Cabang</div>
                        <div style="font-weight:700;font-size:14px;color:{{ $bpColor }}">{{ $bp['name'] }}</div>
                    </div>
                </div>
                @if($bp['address'])<div>{{ $bp['address'] }}</div>@endif
                @if($bp['phone'])<div>Telp: {{ $bp['phone'] }}</div>@endif
                @if($bp['whatsapp'])<div>WhatsApp: <a href="https://wa.me/{{ $bpWa }}" target="_blank" rel="noopener" style="color:{{ $bpColor }};font-weight:600;text-decoration:none">{{ $bp['whatsapp'] }}</a></div>@endif
                @if($bp['email'])<div>{{ $bp['email'] }}</div>@endif
                @if($bp['bank_accounts'])
                <div style="margin-top:8px;font-weight:600">Rekening Pembayaran Cabang:</div>
                @foreach($bp['bank_accounts'] as $acc)
                <div>Bank: <strong>{{ $acc['bank'] }}</strong> &nbsp;|&nbsp; No. Rek: <strong>{{ $acc['number'] }}</strong>@if($acc['holder']) &nbsp;|&nbsp; A/N: <strong>{{ $acc['holder'] }}</strong>@endif</div>
                @endforeach
                @endif
                @if($bp['invoice_note'])<div style="margin-top:8px;color:#6b7280">{!! nl2br(e($bp['invoice_note'])) !!}</div>@endif
            </div>
@endif

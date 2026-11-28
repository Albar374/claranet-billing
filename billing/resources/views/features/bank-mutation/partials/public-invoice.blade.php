{{-- MUTASI BANK: instruksi transfer kode unik di halaman invoice publik (inv/{token}). Butuh $invoice. --}}
@php
    $__bmInfo = null;
    try {
        if (class_exists(\App\Support\Features\BankMutation\BankMutation::class) && \App\Support\Features\BankMutation\BankMutation::enabled()) {
            $__bmInfo = \App\Support\Features\BankMutation\BankMutation::transferInfo($invoice);
        }
    } catch (\Throwable) { $__bmInfo = null; }
    $__bmColor = setting('invoice_theme_color', '#1e40af');
@endphp
@if($__bmInfo)
<div style="margin-top:20px;border:1.5px solid {{ $__bmColor }};border-radius:12px;padding:16px 18px;background:#f8fafc">
    <div style="font-weight:700;color:#111827;margin-bottom:6px">&#127974; Transfer Bank (verifikasi otomatis)</div>
    <div style="font-size:12px;color:#6b7280;margin-bottom:10px">Transfer tepat sejumlah:</div>
    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <span style="font-size:22px;font-weight:800;color:{{ $__bmColor }};letter-spacing:.5px">Rp {{ number_format($__bmInfo['amount'], 0, ',', '.') }}</span>
        <button type="button" onclick="navigator.clipboard.writeText('{{ $__bmInfo['amount'] }}');this.textContent='Tersalin';"
                style="padding:5px 10px;background:#fff;border:1.5px solid {{ $__bmColor }};color:{{ $__bmColor }};border-radius:7px;font-size:12px;font-weight:600;cursor:pointer">Salin</button>
    </div>
    <div style="font-size:11px;color:#6b7280;margin-top:4px">
        Tagihan Rp {{ number_format($__bmInfo['base_amount'], 0, ',', '.') }} + kode unik <strong>{{ $__bmInfo['unique_code'] }}</strong>
        @if($__bmInfo['expires']) · berlaku s/d {{ $__bmInfo['expires']->isoFormat('D MMM YYYY HH:mm') }} @endif
    </div>
    <div style="margin-top:12px">
        @foreach($__bmInfo['accounts'] as $__bmAcc)
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 0;border-top:1px dashed #e5e7eb;font-size:13px">
            <div>
                <strong>{{ $__bmAcc['bank'] }}</strong> · <span style="font-family:monospace">{{ $__bmAcc['number'] }}</span><br>
                <span style="font-size:11px;color:#6b7280">a.n. {{ $__bmAcc['name'] }}</span>
            </div>
            <button type="button" onclick="navigator.clipboard.writeText(@js(preg_replace('/\s+/', '', $__bmAcc['number'])));this.textContent='Tersalin';"
                    style="padding:5px 10px;background:#fff;border:1px solid #d1d5db;color:#374151;border-radius:7px;font-size:12px;cursor:pointer">Salin</button>
        </div>
        @endforeach
    </div>
    <div style="margin-top:10px;font-size:11px;color:#92400e;background:#fffbeb;border-radius:8px;padding:8px 12px">{{ $__bmInfo['note'] }}</div>
</div>
@endif

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>Kontrak {{ $contract->number }} — {{ $companyName }}</title>
    @include('partials.favicon')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    @php
        $tc = setting('invoice_theme_color', '#1e40af');
        try { $logoUrl = storage_url(brand_logo_path()); } catch (\Throwable $e) { $logoUrl = null; }
        $customer = $contract->customer;
    @endphp
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; color: #1f2937; background: #f3f4f6; font-size: 15px; line-height: 1.55; }
        .wrap { max-width: 760px; margin: 0 auto; padding: 16px 12px 40px; }
        .card { background: #fff; border-radius: 16px; box-shadow: 0 2px 12px rgba(0,0,0,.07); overflow: hidden; margin-bottom: 14px; }
        .head { display: flex; align-items: center; gap: 12px; padding: 16px 18px; border-bottom: 3px solid {{ $tc }}; }
        .head img { width: 44px; height: 44px; object-fit: contain; border-radius: 10px; }
        .head .name { font-weight: 700; font-size: 17px; color: {{ $tc }}; }
        .head .sub { font-size: 12px; color: #6b7280; }
        .pad { padding: 16px 18px; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 16px; font-size: 13px; }
        .meta .l { color: #6b7280; font-size: 11px; text-transform: uppercase; letter-spacing: .5px; }
        .meta .v { font-weight: 600; word-break: break-word; }
        .badge { display: inline-block; padding: 3px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; }
        .b-sent { background: #fef9c3; color: #854d0e; } .b-draft { background: #f3f4f6; color: #4b5563; }
        .b-signed { background: #dcfce7; color: #15803d; } .b-void { background: #fee2e2; color: #b91c1c; }
        .doc { max-height: 60vh; overflow-y: auto; padding: 16px 18px; border-top: 1px solid #f1f5f9; border-bottom: 1px solid #f1f5f9; background: #fcfcfd; font-size: 14px; -webkit-overflow-scrolling: touch; }
        .doc.full { max-height: none; }
        .doc h2 { font-size: 17px; text-align: center; margin: 4px 0 10px; }
        .doc h3 { font-size: 15px; margin: 16px 0 6px; color: #111827; }
        .doc p { margin: 0 0 10px; }
        .alert { padding: 12px 14px; border-radius: 12px; font-size: 14px; margin-bottom: 14px; }
        .a-ok { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
        .a-err { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
        .a-warn { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; }
        label.chk { display: flex; gap: 10px; align-items: flex-start; font-size: 14px; padding: 12px; background: #f8fafc; border-radius: 12px; cursor: pointer; }
        label.chk input { width: 22px; height: 22px; margin-top: 1px; flex-shrink: 0; accent-color: {{ $tc }}; }
        .field { margin-top: 14px; }
        .field label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: #374151; }
        .field input[type=text] { width: 100%; padding: 12px 14px; border: 1px solid #d1d5db; border-radius: 12px; font-size: 16px; }
        .sigbox { position: relative; border: 2px dashed #cbd5e1; border-radius: 14px; background: #fff; height: 220px; touch-action: none; }
        .sigbox canvas { width: 100%; height: 100%; display: block; border-radius: 12px; touch-action: none; }
        .sigbox .hint { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; color: #cbd5e1; font-size: 14px; pointer-events: none; }
        .sigbox .line { position: absolute; left: 18px; right: 18px; bottom: 44px; border-bottom: 1px solid #e5e7eb; pointer-events: none; }
        .row { display: flex; justify-content: space-between; align-items: center; margin-top: 8px; font-size: 12px; color: #6b7280; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; border: 0; border-radius: 12px; padding: 14px 18px; font-size: 16px; font-weight: 700; cursor: pointer; text-decoration: none; }
        .btn-primary { width: 100%; background: {{ $tc }}; color: #fff; margin-top: 16px; }
        .btn-primary:disabled { opacity: .5; cursor: not-allowed; }
        .btn-light { background: #f1f5f9; color: #334155; padding: 8px 12px; font-size: 13px; font-weight: 600; }
        .btn-green { background: #16a34a; color: #fff; width: 100%; }
        .sigimg { max-width: 260px; max-height: 120px; display: block; margin: 6px 0; }
        .foot { text-align: center; font-size: 12px; color: #9ca3af; margin-top: 18px; }
        .mono { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 11px; word-break: break-all; }
        @media (max-width: 480px) { .meta { grid-template-columns: 1fr; } .doc { max-height: 55vh; } }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <div class="head">
            @if($logoUrl)<img src="{{ $logoUrl }}" alt="Logo">@endif
            <div>
                <div class="name">{{ $companyName }}</div>
                <div class="sub">Perjanjian Berlangganan Internet</div>
            </div>
        </div>
        <div class="pad">
            <div class="meta">
                <div><div class="l">Nomor Kontrak</div><div class="v">{{ $contract->number }}</div></div>
                <div><div class="l">Status</div><div class="v"><span class="badge b-{{ $contract->status }}">{{ $contract->statusLabel() }}</span></div></div>
                <div><div class="l">Pelanggan</div><div class="v">{{ $contract->customerName() }}</div></div>
                <div><div class="l">ID Pelanggan</div><div class="v">{{ $contract->customerCode() }}</div></div>
            </div>
        </div>
    </div>

    @if(session('success'))<div class="alert a-ok"><i class="fas fa-circle-check"></i> {{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert a-err"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert a-err"><i class="fas fa-circle-exclamation"></i> {{ $errors->first() }}</div>@endif

    @if($contract->isVoid())
        <div class="alert a-err">
            <b><i class="fas fa-ban"></i> Kontrak ini telah dibatalkan</b> dan tidak dapat ditandatangani.
            Silakan hubungi {{ $companyName }} untuk informasi lebih lanjut.
        </div>
    @elseif($contract->isSigned())
        <div class="card">
            <div class="pad">
                <div style="text-align:center; margin-bottom: 12px;">
                    <div style="width:56px;height:56px;border-radius:50%;background:#dcfce7;color:#16a34a;display:inline-flex;align-items:center;justify-content:center;font-size:26px;"><i class="fas fa-file-signature"></i></div>
                    <h2 style="margin:8px 0 2px;font-size:18px;">Sudah Ditandatangani</h2>
                    <div style="font-size:13px;color:#6b7280;">oleh <b>{{ $contract->signer_name }}</b> pada {{ $contract->signed_at?->format('d/m/Y H:i') }}</div>
                </div>
                <a href="{{ route('contract.pdf', $contract->token) }}" class="btn btn-green"><i class="fas fa-file-pdf"></i> Unduh PDF Kontrak</a>
                <div class="row" style="display:block;margin-top:12px;">
                    Kode verifikasi dokumen (SHA-256):
                    <div class="mono">{{ $contract->document_hash }}</div>
                </div>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="pad" style="padding-bottom:10px;display:flex;justify-content:space-between;align-items:center;gap:8px;">
            <b><i class="fas fa-file-contract" style="color:{{ $tc }}"></i> Isi Perjanjian</b>
            <button type="button" class="btn btn-light" onclick="document.getElementById('doc').classList.toggle('full')"><i class="fas fa-up-right-and-down-left-from-center"></i> Perluas</button>
        </div>
        <div id="doc" class="doc">{!! $contract->body_snapshot !!}</div>
        @if($contract->isSignable())
        <div class="pad" style="font-size:12px;color:#6b7280;"><i class="fas fa-circle-info"></i> Gulir untuk membaca seluruh isi perjanjian sebelum menandatangani.</div>
        @endif
    </div>

    @if($contract->isSignable())
    <form method="POST" action="{{ route('contract.sign.submit', $contract->token) }}" id="signForm" class="card">
        @csrf
        <div class="pad">
            <b style="font-size:16px;"><i class="fas fa-pen-nib" style="color:{{ $tc }}"></i> Tanda Tangan</b>

            <div class="field">
                <label class="chk">
                    <input type="checkbox" name="agree" value="1" id="agree" @checked(old('agree'))>
                    <span>Saya telah membaca dan menyetujui seluruh isi Perjanjian Berlangganan ini.</span>
                </label>
            </div>

            <div class="field">
                <label for="signer_name">Nama Penanda Tangan</label>
                <input type="text" id="signer_name" name="signer_name" maxlength="150" required autocomplete="name"
                       value="{{ old('signer_name', $customer?->name ?? $contract->customer_name) }}">
            </div>

            <div class="field">
                <label>Tanda tangan di kotak berikut</label>
                <div class="sigbox" id="sigbox">
                    <div class="line"></div>
                    <div class="hint" id="sigHint"><i class="fas fa-signature" style="margin-right:6px"></i> Goreskan tanda tangan di sini</div>
                    <canvas id="sigCanvas"></canvas>
                </div>
                <div class="row">
                    <span>Gunakan jari atau stylus.</span>
                    <button type="button" class="btn btn-light" id="sigClear"><i class="fas fa-eraser"></i> Hapus</button>
                </div>
            </div>
            <input type="hidden" name="signature" id="signature">

            <button type="submit" class="btn btn-primary" id="submitBtn"><i class="fas fa-check"></i> Tanda Tangani Kontrak</button>
            <div class="row" style="display:block;text-align:center;">
                Dengan menekan tombol di atas, tanda tangan elektronik Anda, waktu, dan alamat IP akan dicatat sebagai bukti persetujuan.
            </div>
        </div>
    </form>
    @endif

    <div class="foot">&copy; {{ date('Y') }} {{ $companyName }}</div>
</div>

@if($contract->isSignable())
<script src="https://cdn.jsdelivr.net/npm/signature_pad@4.1.7/dist/signature_pad.umd.min.js"></script>
<script>
(function () {
    var canvas = document.getElementById('sigCanvas');
    var hint = document.getElementById('sigHint');
    var form = document.getElementById('signForm');
    if (!canvas || !form) return;
    if (typeof SignaturePad === 'undefined') {
        hint.textContent = 'Gagal memuat alat tanda tangan. Periksa koneksi internet lalu muat ulang halaman.';
        return;
    }
    var pad = new SignaturePad(canvas, { minWidth: 1, maxWidth: 2.8, penColor: '#111827', backgroundColor: 'rgba(255,255,255,0)' });
    pad.addEventListener('beginStroke', function () { hint.style.display = 'none'; });

    function resize() {
        var data = pad.isEmpty() ? null : pad.toData();
        var ratio = Math.min(Math.max(window.devicePixelRatio || 1, 1), 2);
        canvas.width = canvas.offsetWidth * ratio;
        canvas.height = canvas.offsetHeight * ratio;
        canvas.getContext('2d').scale(ratio, ratio);
        pad.clear();
        if (data) { pad.fromData(data); hint.style.display = 'none'; }
    }
    window.addEventListener('resize', resize);
    resize();

    document.getElementById('sigClear').addEventListener('click', function () {
        pad.clear(); hint.style.display = 'flex';
    });

    form.addEventListener('submit', function (e) {
        if (!document.getElementById('agree').checked) {
            e.preventDefault(); alert('Centang persetujuan terlebih dahulu.'); return;
        }
        if (!document.getElementById('signer_name').value.trim()) {
            e.preventDefault(); alert('Nama penanda tangan wajib diisi.'); return;
        }
        if (pad.isEmpty()) {
            e.preventDefault(); alert('Silakan bubuhkan tanda tangan terlebih dahulu.'); return;
        }
        document.getElementById('signature').value = pad.toDataURL('image/png');
        var btn = document.getElementById('submitBtn');
        btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';
    });
})();
</script>
@endif
</body>
</html>

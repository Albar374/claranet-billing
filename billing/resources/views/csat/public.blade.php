<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow">
    <title>Survei Kepuasan — {{ $isp }}</title>
    @php $favicon = brand_favicon_path(); @endphp
    <link rel="icon" href="{{ $favicon ? storage_url($favicon) : asset('favicon.ico') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        *{box-sizing:border-box}
        body{margin:0;font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f1f5f9;color:#1e293b}
        .wrap{max-width:480px;margin:0 auto;padding:20px 16px 40px}
        .brand{display:flex;align-items:center;gap:10px;justify-content:center;margin:8px 0 18px}
        .brand img{height:36px;width:auto}
        .brand span{font-weight:700;font-size:17px}
        .card{background:#fff;border-radius:18px;box-shadow:0 4px 20px rgba(15,23,42,.06);padding:22px 18px;margin-bottom:14px}
        h1{font-size:20px;margin:0 0 6px;text-align:center}
        .muted{color:#64748b;font-size:14px;text-align:center;margin:0}
        .label{font-weight:600;font-size:15px;margin:0 0 10px}
        .stars{display:flex;flex-direction:row-reverse;justify-content:center;gap:6px}
        .stars input{display:none}
        .stars label{font-size:40px;color:#cbd5e1;cursor:pointer;transition:color .15s,transform .1s;line-height:1}
        .stars label:active{transform:scale(.9)}
        .stars input:checked ~ label,.stars label:hover,.stars label:hover ~ label{color:#f59e0b}
        .stars.sm label{font-size:28px}
        .hint{text-align:center;font-size:13px;color:#64748b;min-height:18px;margin-top:6px}
        .aspect{padding:12px 0;border-top:1px solid #f1f5f9}
        .aspect:first-of-type{border-top:0}
        .aspect p{margin:0 0 6px;font-size:14px;text-align:center}
        .nps{display:grid;grid-template-columns:repeat(6,1fr);gap:8px}
        .nps input{display:none}
        .nps label{display:flex;align-items:center;justify-content:center;height:46px;border-radius:12px;border:1.5px solid #e2e8f0;font-weight:700;cursor:pointer;font-size:16px;background:#fff}
        .nps input:checked + label{color:#fff;border-color:transparent}
        .nps .d input:checked + label{background:#ef4444}
        .nps .p input:checked + label{background:#f59e0b}
        .nps .g input:checked + label{background:#16a34a}
        .scale{display:flex;justify-content:space-between;font-size:12px;color:#64748b;margin-top:8px}
        textarea{width:100%;border:1.5px solid #e2e8f0;border-radius:12px;padding:12px;font:inherit;font-size:15px;min-height:96px;resize:vertical}
        textarea:focus{outline:none;border-color:#2563eb}
        .btn{display:block;width:100%;background:#2563eb;color:#fff;border:0;border-radius:14px;padding:15px;font-size:16px;font-weight:700;cursor:pointer}
        .btn:active{background:#1d4ed8}
        .err{background:#fef2f2;color:#b91c1c;border-radius:12px;padding:10px 12px;font-size:14px;margin-bottom:12px}
        .state{text-align:center;padding:30px 18px}
        .state .ic{font-size:54px;margin-bottom:12px}
        .foot{text-align:center;font-size:12px;color:#94a3b8;margin-top:18px}
    </style>
</head>
<body>
<div class="wrap">
    <div class="brand">
        @if($logo)<img src="{{ $logo }}" alt="">@endif
        <span>{{ $isp }}</span>
    </div>

    @if($state === 'done')
        <div class="card state">
            <div class="ic" style="color:#16a34a"><i class="fas fa-circle-check"></i></div>
            <h1>Terima kasih!</h1>
            <p class="muted">Penilaian Anda sudah kami terima dan sangat membantu kami meningkatkan layanan.</p>
        </div>
    @elseif($state === 'expired')
        <div class="card state">
            <div class="ic" style="color:#94a3b8"><i class="fas fa-hourglass-end"></i></div>
            <h1>Link survei kedaluwarsa</h1>
            <p class="muted">Masa berlaku survei ini telah habis. Terima kasih atas perhatian Anda.</p>
        </div>
    @else
        <form method="POST" action="{{ url('/survei/' . $survey->token) }}">
            @csrf
            <div class="card">
                <h1>{{ $survey->isNps() ? 'Survei Kepuasan Layanan' : 'Bagaimana layanan kami?' }}</h1>
                <p class="muted">
                    Halo {{ $survey->name ?: 'Pelanggan' }}
                    @if(!$survey->isNps() && $ticketNo) — tiket <b>{{ $ticketNo }}</b> @endif
                </p>
            </div>

            @if($errors->any())
                <div class="err">{{ $errors->first() }}</div>
            @endif

            @if($survey->isNps())
                <div class="card">
                    <p class="label">Seberapa besar kemungkinan Anda merekomendasikan {{ $isp }} kepada teman atau keluarga?</p>
                    <div class="nps">
                        @for($i = 0; $i <= 10; $i++)
                            <div class="{{ $i <= 6 ? 'd' : ($i <= 8 ? 'p' : 'g') }}">
                                <input type="radio" name="nps_score" id="nps{{ $i }}" value="{{ $i }}" @checked((string) old('nps_score') === (string) $i)>
                                <label for="nps{{ $i }}">{{ $i }}</label>
                            </div>
                        @endfor
                    </div>
                    <div class="scale"><span>0 = Tidak mungkin</span><span>10 = Sangat mungkin</span></div>
                </div>
            @else
                <div class="card">
                    <p class="label" style="text-align:center">Penilaian keseluruhan</p>
                    <div class="stars" data-hint="hint-main">
                        @for($i = 5; $i >= 1; $i--)
                            <input type="radio" name="rating" id="r{{ $i }}" value="{{ $i }}" @checked((string) old('rating') === (string) $i)>
                            <label for="r{{ $i }}" title="{{ $i }}"><i class="fas fa-star"></i></label>
                        @endfor
                    </div>
                    <div class="hint" id="hint-main"></div>
                </div>

                <div class="card">
                    <p class="label">Detail penilaian <span style="font-weight:400;color:#94a3b8">(opsional)</span></p>
                    @foreach($aspects as $key => $label)
                        <div class="aspect">
                            <p>{{ $label }}</p>
                            <div class="stars sm">
                                @for($i = 5; $i >= 1; $i--)
                                    <input type="radio" name="{{ $key }}" id="{{ $key }}{{ $i }}" value="{{ $i }}" @checked((string) old($key) === (string) $i)>
                                    <label for="{{ $key }}{{ $i }}" title="{{ $i }}"><i class="fas fa-star"></i></label>
                                @endfor
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="card">
                <p class="label">Kritik &amp; saran <span style="font-weight:400;color:#94a3b8">(opsional)</span></p>
                <textarea name="comment" maxlength="1000" placeholder="Ceritakan pengalaman Anda...">{{ old('comment') }}</textarea>
            </div>

            <button type="submit" class="btn"><i class="fas fa-paper-plane"></i>&nbsp; Kirim Penilaian</button>
        </form>
    @endif

    <div class="foot">&copy; {{ date('Y') }} {{ $isp }}</div>
</div>
<script>
    (function () {
        var labels = {1: 'Sangat buruk', 2: 'Buruk', 3: 'Cukup', 4: 'Baik', 5: 'Sangat baik'};
        document.querySelectorAll('.stars[data-hint]').forEach(function (box) {
            var hint = document.getElementById(box.dataset.hint);
            var upd = function () {
                var c = box.querySelector('input:checked');
                hint.textContent = c ? labels[c.value] : '';
            };
            box.addEventListener('change', upd);
            upd();
        });
    })();
</script>
</body>
</html>

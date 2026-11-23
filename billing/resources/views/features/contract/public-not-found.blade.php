<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Link Kontrak Tidak Valid — {{ setting('company_name', config('app.name')) }}</title>
    @include('partials.favicon')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 16px; box-sizing: border-box;
               font-family: system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; background: #f3f4f6; color: #1f2937; }
        .box { background: #fff; border-radius: 20px; box-shadow: 0 4px 20px rgba(0,0,0,.08); max-width: 420px; width: 100%; padding: 32px 24px; text-align: center; }
        .ic { width: 64px; height: 64px; border-radius: 50%; background: #fee2e2; color: #dc2626; display: inline-flex; align-items: center; justify-content: center; font-size: 28px; }
        h1 { font-size: 19px; margin: 14px 0 6px; }
        p { font-size: 14px; color: #6b7280; margin: 0; line-height: 1.6; }
    </style>
</head>
<body>
    <div class="box">
        <div class="ic"><i class="fas fa-file-circle-xmark"></i></div>
        <h1>Link Kontrak Tidak Ditemukan</h1>
        <p>Link kontrak tidak valid atau sudah tidak berlaku. Silakan hubungi {{ setting('company_name', config('app.name')) }} untuk mendapatkan link terbaru.</p>
    </div>
</body>
</html>

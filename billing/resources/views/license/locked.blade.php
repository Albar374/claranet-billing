<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aplikasi Dikunci</title>
    @include('partials.favicon')
    <style>
        :root {
            color-scheme: light;
            --bg-main: #f9fafb;
            --bg-soft: #f3f4f6;
            --card: #ffffff;
            --card-soft: #f8fafc;
            --border: #e5e7eb;
            --border-soft: #f1f5f9;
            --text-main: #111827;
            --text-soft: #4b5563;
            --text-muted: #6b7280;
            --danger: #dc2626;
            --danger-soft: #fef2f2;
            --danger-border: #fecaca;
            --accent: #2563eb;
            --accent-hover: #1d4ed8;
            --accent-soft: #eff6ff;
            --field-bg: #ffffff;
            --shadow: 0 18px 48px rgba(15, 23, 42, 0.10);
            --radius-xl: 24px;
            --radius-lg: 18px;
            --radius-md: 14px;
        }

        * {
            box-sizing: border-box;
        }

        html, body {
            margin: 0;
            min-height: 100%;
            font-family: Inter, "Segoe UI", Arial, sans-serif;
            background:
                radial-gradient(circle at top left, rgba(37, 99, 235, 0.08), transparent 26%),
                linear-gradient(180deg, #f8fbff 0%, var(--bg-main) 100%);
            color: var(--text-main);
        }

        body::before,
        body::after {
            content: "";
            position: fixed;
            inset: auto;
            width: 320px;
            height: 320px;
            border-radius: 999px;
            filter: blur(80px);
            opacity: 0.5;
            pointer-events: none;
        }

        body::before {
            top: -100px;
            left: -100px;
            background: rgba(37, 99, 235, 0.16);
        }

        body::after {
            right: -120px;
            bottom: -120px;
            background: rgba(239, 68, 68, 0.10);
        }

        .page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px 16px;
        }

        .shell {
            width: 100%;
            max-width: 960px;
            display: grid;
            grid-template-columns: minmax(0, 1.05fr) minmax(320px, 0.95fr);
            overflow: hidden;
            border: 1px solid var(--border);
            border-radius: var(--radius-xl);
            background: var(--card);
            box-shadow: var(--shadow);
        }

        .hero {
            padding: 40px;
            background:
                linear-gradient(180deg, rgba(37, 99, 235, 0.96), rgba(30, 64, 175, 0.96)),
                linear-gradient(145deg, #2563eb, #1e3a8a);
            border-right: 1px solid rgba(191, 219, 254, 0.4);
        }

        .panel {
            padding: 40px;
            background: var(--card);
        }

        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 14px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.24);
            color: #dbeafe;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
        }

        .dot {
            width: 10px;
            height: 10px;
            border-radius: 999px;
            background: #fca5a5;
            box-shadow: 0 0 0 6px rgba(252, 165, 165, 0.22);
        }

        .title {
            margin: 20px 0 12px;
            font-size: clamp(32px, 5vw, 48px);
            line-height: 1.05;
            font-weight: 800;
            letter-spacing: -0.04em;
            color: #ffffff;
        }

        .lead {
            margin: 0;
            max-width: 500px;
            color: rgba(255, 255, 255, 0.84);
            font-size: 16px;
            line-height: 1.7;
        }

        .notice,
        .status-box,
        .form-wrap,
        .stat {
            border: 1px solid var(--border);
            border-radius: var(--radius-lg);
            background: var(--card);
        }

        .notice,
        .status-box,
        .form-wrap {
            padding: 18px 20px;
        }

        .notice {
            margin-bottom: 18px;
            background: var(--danger-soft);
            border-color: var(--danger-border);
        }

        .notice-title,
        .status-title {
            margin: 0;
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.12em;
        }

        .notice-title {
            color: #b91c1c;
        }

        .status-title {
            color: #b91c1c;
        }

        .notice-text,
        .status-text {
            margin: 8px 0 0;
            color: var(--text-main);
            font-size: 14px;
            line-height: 1.7;
        }

        .status-box {
            background: #fff7f7;
            border-color: #fecaca;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
            margin-top: 18px;
        }

        .stat {
            padding: 16px 18px;
            background: var(--card-soft);
            border-color: var(--border-soft);
        }

        .stat-label {
            display: block;
            margin-bottom: 10px;
            color: var(--text-muted);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.12em;
            text-transform: uppercase;
        }

        .stat-value {
            margin: 0;
            color: var(--text-main);
            font-size: 15px;
            font-weight: 700;
            line-height: 1.5;
            word-break: break-word;
        }

        .form-wrap {
            margin-top: 24px;
        }

        .form-title {
            margin: 0;
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -0.03em;
        }

        .form-subtitle {
            margin: 8px 0 0;
            color: var(--text-soft);
            font-size: 14px;
            line-height: 1.7;
        }

        .field {
            margin-top: 20px;
        }

        .field label {
            display: block;
            margin-bottom: 8px;
            color: var(--text-main);
            font-size: 14px;
            font-weight: 700;
        }

        .field input {
            width: 100%;
            padding: 14px 16px;
            border-radius: var(--radius-md);
            border: 1px solid #d1d5db;
            background: var(--field-bg);
            color: var(--text-main);
            font-size: 15px;
            outline: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease;
        }

        .field input::placeholder {
            color: #9ca3af;
        }

        .field input:focus {
            border-color: rgba(37, 99, 235, 0.72);
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.12);
            transform: translateY(-1px);
        }

        .field-error {
            margin: 10px 0 0;
            color: #fca5a5;
            font-size: 13px;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 20px;
        }

        .btn {
            appearance: none;
            border: 0;
            border-radius: 999px;
            padding: 13px 20px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            transition: transform 0.2s ease, opacity 0.2s ease, box-shadow 0.2s ease;
        }

        .btn:hover {
            transform: translateY(-1px);
        }

        .btn-primary {
            background: var(--accent);
            color: #ffffff;
            box-shadow: 0 10px 22px rgba(37, 99, 235, 0.18);
        }

        .btn-primary:hover {
            background: var(--accent-hover);
        }

        .btn-secondary {
            background: #ffffff;
            color: var(--text-soft);
            border: 1px solid #d1d5db;
        }

        .hint {
            margin: 18px 0 0;
            color: var(--text-muted);
            font-size: 13px;
            line-height: 1.7;
        }

        @media (max-width: 900px) {
            .shell {
                grid-template-columns: 1fr;
            }

            .hero {
                border-right: 0;
                border-bottom: 1px solid var(--border);
            }
        }

        @media (max-width: 640px) {
            .hero,
            .panel {
                padding: 28px 22px;
            }

            .stats {
                grid-template-columns: 1fr;
            }

            .actions {
                flex-direction: column;
            }

            .btn {
                width: 100%;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <div class="page">
        <div class="shell">
            <section class="hero">
                <div class="eyebrow">
                    <span class="dot"></span>
                    Lisensi Tidak Aktif
                </div>
                <h1 class="title">Aplikasi dikunci</h1>
                <p class="lead">
                    Token GitHub yang dipakai sebagai lisensi tidak valid, expired, atau belum dikonfigurasi.
                    Masukkan License Code yang benar untuk membuka kembali aplikasi.
                </p>
            </section>

            <section class="panel">
                @if(!empty($error))
                <div class="notice">
                    <p class="notice-title">Gagal verifikasi</p>
                    <p class="notice-text">{{ $error }}</p>
                </div>
                @endif

                <div class="status-box">
                    <p class="status-title">Status lisensi</p>
                    <p class="status-text">{{ $license['message'] ?? 'Lisensi tidak aktif.' }}</p>
                </div>

                <div class="stats">
                    <div class="stat">
                        <span class="stat-label">Repository</span>
                        <p class="stat-value">{{ $license['repo'] ?? '-' }}</p>
                    </div>
                    <div class="stat">
                        <span class="stat-label">Branch</span>
                        <p class="stat-value">{{ $license['branch'] ?? '-' }}</p>
                    </div>
                    <div class="stat">
                        <span class="stat-label">Pemeriksaan Terakhir</span>
                        <p class="stat-value">{{ $license['checked_at'] ?? '-' }}</p>
                    </div>
                    <div class="stat">
                        <span class="stat-label">Kode Respons</span>
                        <p class="stat-value">{{ $license['http_status'] ?? '-' }}</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('license.recover') }}" class="form-wrap">
                    @csrf

                    <h2 class="form-title">License Code</h2>
                    <p class="form-subtitle">Masukkan token GitHub yang valid untuk membuka kembali aplikasi.</p>

                    <div class="field">
                        <label for="license_code">Kode lisensi</label>
                        <input
                            id="license_code"
                            name="license_code"
                            type="password"
                            autocomplete="off"
                            spellcheck="false"
                            placeholder="Masukkan License Code"
                        >
                        @error('license_code')
                        <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="actions">
                        <button type="submit" class="btn btn-primary">Simpan License Code</button>
                        <button type="button" onclick="location.reload()" class="btn btn-secondary">Coba Lagi</button>
                    </div>

                    <p class="hint">
                        Setelah token valid disimpan, aplikasi akan kembali dapat diakses seperti biasa.
                    </p>
                </form>
            </section>
        </div>
    </div>
</body>
</html>

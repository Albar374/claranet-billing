<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'xendit' => [
        // Token verifikasi webhook (x-callback-token). Utama dari Setting xendit_webhook_token.
        'webhook_token' => env('XENDIT_WEBHOOK_TOKEN', ''),
    ],

    'wa_gateway' => [
        'url' => env('WA_GATEWAY_URL', 'http://localhost:3001'),
        // TANPA default: kunci lama 'billing-wa-secret-2024' tertulis di repo (publik bagi
        // siapa pun yg pernah melihat kode). Kosong = semua webhook x-api-key menolak.
        'key' => env('WA_GATEWAY_KEY', ''),
    ],

    'recaptcha' => [
        'site_key'   => env('RECAPTCHA_SITE_KEY', ''),
        'secret_key' => env('RECAPTCHA_SECRET_KEY', ''),
    ],

    'mikrotik_term' => [
        // Base WebSocket URL daemon `mikrotik:ws-server`.
        // Dev:  ws://localhost:8090
        // Prod: wss://your-domain/mt-term (di-proxy nginx)
        'ws_url' => env('MIKROTIK_TERM_WS_URL', ''),
    ],

    // AI Assistant admin via 9Router (proxy OpenAI-compatible, default port 20128).
    // 9Router: https://github.com/decolua/9router
    'ai_assistant' => [
        'base_url' => rtrim(env('AI_ASSISTANT_BASE_URL', 'http://localhost:20128/v1'), '/'),
        'api_key'  => env('AI_ASSISTANT_API_KEY', ''),
        'model'    => env('AI_ASSISTANT_MODEL', 'cc/claude-sonnet-4.5'),
        'timeout'  => (int) env('AI_ASSISTANT_TIMEOUT', 120),
    ],

    // Integrasi mesin MyAsistant (/api/integrasi). Lewat config (bukan env() di
    // provider) supaya tetap terbaca setelah `php artisan config:cache`.
    'integrasi' => [
        // Batas permintaan dengan kunci valid, untuk SELURUH bot (per kunci, bukan per IP).
        'rate_limit'      => (int) env('INTEGRASI_RATE_LIMIT', 300),
        // Berapa jam hasil verifikasi ID pelanggan berlaku untuk satu nomor pengirim.
        // Default 1 jam: sesi pendek supaya nomor yang tidak terdaftar tidak
        // menempel lama di satu pelanggan. Bisa dinaikkan dari halaman Pengaturan.
        'verifikasi_jam'  => (int) env('INTEGRASI_VERIFIKASI_JAM', 1),
    ],

];

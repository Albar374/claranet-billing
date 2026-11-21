<?php

/*
| Integrasi mesin CCTV (service Docker `cctv`, Node + FFmpeg).
| Browser memanggil mesin same-origin lewat nginx: {public_path}/api/...
| Server billing memanggil langsung ke internal_url.
| sso_secret WAJIB sama dengan AUTH_SECRET mesin.
*/
return [
    'enabled'      => filter_var(env('CCTV_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    'internal_url' => rtrim((string) env('CCTV_INTERNAL_URL', 'http://cctv:4200'), '/'),
    'public_path'  => rtrim((string) env('CCTV_PUBLIC_PATH', '/cctv-engine'), '/'),
    'sso_secret'   => env('CCTV_SSO_SECRET'),
    'token_ttl'    => (int) env('CCTV_TOKEN_TTL', 43200),
    'timeout'      => (float) env('CCTV_TIMEOUT', 4),
    // Live view WebRTC lewat go2rtc (proxy nginx same-origin). Lihat docs/cctv-webrtc-contract.md.
    'rtc_enabled'  => filter_var(env('CCTV_RTC_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    'rtc_path'     => rtrim((string) env('CCTV_RTC_PATH', '/cctv-rtc'), '/'),
];

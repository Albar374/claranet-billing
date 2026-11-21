{{--
    Bootstrap halaman CCTV: menyuntik window.CCTV (token SSO, role, izin) + memuat /js/cctv/client.js.
    Dipakai: @include('cctv._bootstrap') di dalam @section('content') setiap halaman CCTV.
--}}
@php
    $cctvUser   = auth()->user();
    $cctvStatus = $cctvStatus ?? \App\Http\Controllers\CctvController::engineStatus();
    $cctvToken  = null;
    $cctvExp    = null;
    if ($cctvUser && ($cctvStatus['enabled'] ?? false) && ($cctvStatus['configured'] ?? false)) {
        try {
            $cctvToken = \App\Services\Cctv\CctvSso::token($cctvUser);
            $cctvExp   = \App\Services\Cctv\CctvSso::expiresAt($cctvToken);
        } catch (\Throwable $e) {
            $cctvToken = null;
        }
    }
    $cctvBase = (string) config('cctv.public_path', '/cctv-engine');
    $cctvCan  = $cctvUser ? \App\Services\Cctv\CctvSso::capabilities($cctvUser) : [];
    $cctvBoot = [
        'base'       => $cctvBase,
        'api'        => $cctvBase . '/api',
        'rtc'        => \App\Http\Controllers\CctvController::rtcPath(),
        'token'      => $cctvToken,
        'exp'        => $cctvExp,
        'role'       => $cctvUser ? \App\Services\Cctv\CctvSso::role($cctvUser) : 'guest',
        'user'       => [
            'id'       => $cctvUser?->id,
            'name'     => $cctvUser?->name,
            'username' => $cctvUser?->username,
        ],
        'can'        => [
            'edit_cameras' => (bool) ($cctvCan['edit_cameras'] ?? false),
            'settings'     => (bool) ($cctvCan['settings'] ?? false),
            'access'       => (bool) ($cctvCan['access'] ?? false),
            'ptz'          => (bool) ($cctvCan['ptz'] ?? false),
        ],
        'enabled'    => (bool) ($cctvStatus['enabled'] ?? false),
        'configured' => (bool) ($cctvStatus['configured'] ?? false),
        'online'     => (bool) ($cctvStatus['online'] ?? false),
        'message'    => $cctvStatus['message'] ?? null,
        'tokenUrl'   => route('cctv.token'),
        'csrf'       => csrf_token(),
    ];
@endphp
<script>window.CCTV = @json($cctvBoot);</script>
<script src="{{ asset('js/cctv/client.js') }}?v={{ file_exists(public_path('js/cctv/client.js')) ? filemtime(public_path('js/cctv/client.js')) : 1 }}"></script>

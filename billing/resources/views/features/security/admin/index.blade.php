@extends('layouts.app')
@section('title', 'Keamanan Login')
@section('breadcrumb')
<span class="text-gray-400">Sistem</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Keamanan Login</span>
@endsection

@section('content')
@php
    $s = $settings;
    $inp = 'mt-1 w-full border border-gray-200 rounded-lg px-3 py-2';
    $reqRoles = collect(preg_split('/[,;]+/', (string) $s['security_2fa_required_roles']))->map(fn ($r) => mb_strtolower(trim($r)))->filter()->all();
@endphp
<div class="space-y-5" x-data="{ showSettings: {{ $canEdit && !$s['security_2fa_enabled'] && !$s['security_login_history_enabled'] && !$s['security_lockout_attempts'] ? 'true' : 'false' }} }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Keamanan Login</h1>
            <p class="text-gray-500 text-sm mt-1">Verifikasi 2 langkah (2FA), kunci akun setelah password salah, riwayat login & paksa logout</p>
        </div>
        <div class="flex items-center gap-2">
            @if(Route::has('security.logins'))
            <a href="{{ route('security.logins') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl">
                <i class="fas fa-clock-rotate-left"></i> Riwayat Login
            </a>
            @endif
            @if($canEdit)
            <button type="button" @click="showSettings = !showSettings" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl">
                <i class="fas fa-gear"></i> Pengaturan
            </button>
            @endif
        </div>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm"><i class="fas fa-check-circle mr-1"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm"><i class="fas fa-circle-exclamation mr-1"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ $errors->first() }}</div>
    @endif

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
        <div class="bg-white rounded-xl border border-gray-100 p-4"><div class="text-gray-500 text-xs">2FA</div><div class="font-bold {{ $s['security_2fa_enabled'] ? 'text-green-600' : 'text-gray-400' }}">{{ $s['security_2fa_enabled'] ? 'Aktif' : 'Nonaktif' }}</div><div class="text-xs text-gray-500">{{ $stats['with_2fa'] }} user ber-2FA</div></div>
        <div class="bg-white rounded-xl border border-gray-100 p-4"><div class="text-gray-500 text-xs">Kunci akun</div><div class="font-bold {{ $s['security_lockout_attempts'] > 0 ? 'text-green-600' : 'text-gray-400' }}">{{ $s['security_lockout_attempts'] > 0 ? $s['security_lockout_attempts'] . '× salah → ' . $s['security_lockout_minutes'] . ' menit' : 'Nonaktif' }}</div><div class="text-xs text-gray-500">{{ $stats['locked'] }} akun terkunci</div></div>
        <div class="bg-white rounded-xl border border-gray-100 p-4"><div class="text-gray-500 text-xs">Riwayat login</div><div class="font-bold {{ $s['security_login_history_enabled'] ? 'text-green-600' : 'text-gray-400' }}">{{ $s['security_login_history_enabled'] ? 'Dicatat' : 'Tidak dicatat' }}</div><div class="text-xs text-gray-500">{{ $stats['failed24'] !== null ? $stats['failed24'] . ' gagal / 24 jam' : '—' }}</div></div>
        <div class="bg-white rounded-xl border border-gray-100 p-4"><div class="text-gray-500 text-xs">Peringatan perangkat baru</div><div class="font-bold {{ $s['security_login_alert'] && $s['security_login_history_enabled'] ? 'text-green-600' : 'text-gray-400' }}">{{ $s['security_login_alert'] && $s['security_login_history_enabled'] ? 'Aktif' : 'Nonaktif' }}</div><div class="text-xs text-gray-500">WA {{ $waReady ? 'siap' : 'belum siap' }}</div></div>
    </div>

    @if($canEdit)
    <form x-show="showSettings" x-cloak method="POST" action="{{ route('security.settings.update') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-5 text-sm">
        @csrf
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div class="space-y-3">
                <h4 class="font-semibold text-gray-700">Verifikasi 2 langkah (web)</h4>
                <label class="flex items-center gap-2"><input type="checkbox" name="security_2fa_enabled" value="1" class="rounded" @checked($s['security_2fa_enabled'])> Aktifkan 2FA (user bisa mengaktifkan di Profil)</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="security_2fa_wa_enabled" value="1" class="rounded" @checked($s['security_2fa_wa_enabled'])> Izinkan kode lewat WhatsApp {{ $waReady ? '' : '(gateway WA belum siap)' }}</label>
                <div>
                    <span class="text-gray-600">Role wajib 2FA</span>
                    <div class="mt-1 max-h-40 overflow-y-auto border border-gray-200 rounded-lg p-2 space-y-1">
                        <input type="hidden" name="required_roles[]" value="">
                        @foreach($roles as $r)
                        <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="required_roles[]" value="{{ $r }}" class="rounded" @checked(in_array(mb_strtolower($r), $reqRoles, true))> {{ $r }}</label>
                        @endforeach
                    </div>
                </div>
                <label class="block"><span class="text-gray-600">Masa tenggang wajib 2FA (hari)</span>
                    <input type="number" name="security_2fa_grace_days" min="0" max="90" value="{{ $s['security_2fa_grace_days'] }}" class="{{ $inp }}"></label>
                @if($graceEnds)<p class="text-xs text-gray-500">Wajib 2FA berlaku penuh mulai {{ $graceEnds->format('d/m/Y H:i') }}.</p>@endif
                <label class="block"><span class="text-gray-600">Ingat perangkat (hari, 0 = selalu minta kode)</span>
                    <input type="number" name="security_2fa_remember_days" min="0" max="90" value="{{ $s['security_2fa_remember_days'] }}" class="{{ $inp }}"></label>
            </div>
            <div class="space-y-3">
                <h4 class="font-semibold text-gray-700">Kunci akun</h4>
                <label class="block"><span class="text-gray-600">Kunci setelah N password salah berturut-turut (0 = mati)</span>
                    <input type="number" name="security_lockout_attempts" min="0" max="100" value="{{ $s['security_lockout_attempts'] }}" class="{{ $inp }}"></label>
                <label class="block"><span class="text-gray-600">Lama kunci (menit)</span>
                    <input type="number" name="security_lockout_minutes" min="1" max="1440" value="{{ $s['security_lockout_minutes'] }}" class="{{ $inp }}"></label>
                <p class="text-xs text-gray-500">Darurat (admin terkunci / kehilangan HP): <code class="bg-gray-100 px-1 rounded">php artisan security:reset-2fa email@domain --unlock</code></p>
            </div>
            <div class="space-y-3">
                <h4 class="font-semibold text-gray-700">Riwayat & peringatan</h4>
                <label class="flex items-center gap-2"><input type="checkbox" name="security_login_history_enabled" value="1" class="rounded" @checked($s['security_login_history_enabled'])> Catat riwayat login (web & aplikasi staf)</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="security_login_alert" value="1" class="rounded" @checked($s['security_login_alert'])> Peringatan login dari perangkat / jaringan baru (butuh riwayat login)</label>
                <label class="block"><span class="text-gray-600">Nomor WA owner untuk login admin (kosong = nomor Laporan Owner)</span>
                    <input type="text" name="security_login_alert_wa_numbers" value="{{ $s['security_login_alert_wa_numbers'] }}" class="{{ $inp }}" placeholder="08123..., 08571..."></label>
                <label class="block"><span class="text-gray-600">Simpan riwayat login (hari)</span>
                    <input type="number" name="security_login_retention_days" min="7" max="3650" value="{{ $s['security_login_retention_days'] }}" class="{{ $inp }}"></label>
            </div>
        </div>
        <div class="flex justify-between items-center border-t border-gray-100 pt-4">
            <p class="text-xs text-gray-500">2FA hanya berlaku untuk login web. Login aplikasi staf Android tidak berubah pada rilis ini.</p>
            <button class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-xl"><i class="fas fa-save mr-1"></i> Simpan</button>
        </div>
    </form>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="GET" class="p-4 flex flex-wrap gap-2 items-end border-b border-gray-100 text-sm">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama / email / username" class="border border-gray-200 rounded-lg px-3 py-2 w-64">
            <select name="status" class="border border-gray-200 rounded-lg px-3 py-2">
                <option value="">Semua user</option>
                <option value="2fa" @selected(request('status') === '2fa')>2FA aktif</option>
                <option value="no2fa" @selected(request('status') === 'no2fa')>Tanpa 2FA</option>
                <option value="locked" @selected(request('status') === 'locked')>Terkunci</option>
            </select>
            <button class="px-4 py-2 bg-gray-800 text-white rounded-lg">Filter</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase"><tr>
                    <th class="px-4 py-2 text-left">User</th><th class="px-4 py-2 text-left">Role</th><th class="px-4 py-2 text-left">2FA</th>
                    <th class="px-4 py-2 text-left">Status kunci</th><th class="px-4 py-2 text-left">Login terakhir</th><th class="px-4 py-2 text-right">Aksi</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-50">
                @forelse($users as $u)
                @php $st = $states[$u->id] ?? null; $locked = $st && $st->isLocked(); @endphp
                <tr>
                    <td class="px-4 py-2"><div class="font-medium text-gray-800">{{ $u->name }}</div><div class="text-xs text-gray-500">{{ $u->email ?: $u->username }} @unless($u->is_active)<span class="text-red-500">(nonaktif)</span>@endunless</div></td>
                    <td class="px-4 py-2 text-xs text-gray-600">{{ $u->roles->pluck('name')->implode(', ') }}</td>
                    <td class="px-4 py-2 text-xs">
                        @if($st && $st->hasTwoFactor())
                            <span class="px-2 py-0.5 rounded-full bg-green-100 text-green-700">{{ $st->two_factor_method === 'wa' ? 'WhatsApp' : 'Authenticator' }}</span>
                            <span class="text-gray-400 ml-1">{{ $st->recoveryCodesLeft() }} kode pemulihan</span>
                        @else
                            <span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-500">Tidak</span>
                        @endif
                    </td>
                    <td class="px-4 py-2 text-xs">
                        @if($locked)<span class="px-2 py-0.5 rounded-full bg-red-100 text-red-700">Terkunci s/d {{ $st->locked_until->format('d/m H:i') }}</span>
                        @elseif($st && $st->failed_logins > 0)<span class="text-amber-600">{{ $st->failed_logins }}× gagal</span>
                        @else<span class="text-gray-400">—</span>@endif
                    </td>
                    <td class="px-4 py-2 text-xs text-gray-500">{{ optional($u->last_login)->format('d/m/Y H:i') ?? '—' }}<div class="font-mono">{{ $u->last_login_ip }}</div></td>
                    <td class="px-4 py-2 text-right whitespace-nowrap text-xs">
                        @if(Route::has('security.logins'))
                        <a href="{{ route('security.logins', ['user_id' => $u->id]) }}" class="text-blue-600 underline mr-2">Riwayat</a>
                        @endif
                        @if($canEdit)
                            @if($locked || ($st && $st->failed_logins > 0))
                            <form method="POST" action="{{ route('security.users.unlock', $u->id) }}" class="inline">@csrf<button class="text-green-700 underline mr-2">Buka kunci</button></form>
                            @endif
                            @if($st && $st->hasTwoFactor())
                            <form method="POST" action="{{ route('security.users.reset-2fa', $u->id) }}" class="inline" onsubmit="return confirm('Reset 2FA {{ addslashes($u->name) }}? User akan login hanya dengan password sampai mengaktifkan 2FA lagi.')">@csrf<button class="text-amber-700 underline mr-2">Reset 2FA</button></form>
                            @endif
                            @if($u->id !== auth()->id())
                            <form method="POST" action="{{ route('security.users.force-logout', $u->id) }}" class="inline" onsubmit="return confirm('Paksa logout {{ addslashes($u->name) }} dari semua perangkat & aplikasi staf?')">@csrf<button class="text-red-600 underline">Paksa logout</button></form>
                            @endif
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="px-4 py-6 text-center text-gray-400">Tidak ada user.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4">{{ $users->links() }}</div>
        @unless($dbSessions)
        <p class="px-4 pb-4 text-xs text-gray-500">Catatan: sesi disimpan di luar database (SESSION_DRIVER bukan database) — "Paksa logout" hanya memutus "ingat saya", perangkat tepercaya & aplikasi staf; sesi browser yang sedang terbuka berakhir saat kedaluwarsa.</p>
        @endunless
    </div>
</div>
@endsection

{{-- KEAMANAN LOGIN: Profil → Keamanan Akun (2FA, kode pemulihan, sesi & perangkat). Di-@include dari profile/index.
     Tidak tampil sama sekali bila semua fitur keamanan mati & user tidak punya 2FA. --}}
@php
    $SEC = \App\Support\Features\Security\Security::class;
    $TF = \App\Support\Features\Security\TwoFactor::class;
    $secUser = auth()->user();
    $secShow = $secUser && $SEC::ready() && ($SEC::twoFactorEnabled() || $SEC::historyEnabled() || $SEC::lockoutEnabled() || $TF::hasTwoFactor($secUser));
@endphp
@if($secShow)
@php
    $secState = $TF::state($secUser);
    $secHas = (bool) $secState?->hasTwoFactor();
    $secTfaOn = $SEC::twoFactorEnabled();
    $secRequired = $TF::requiredFor($secUser);
    $secDeadline = $TF::graceDeadlineFor($secUser);
    $secWa = $SEC::waOtpAllowed() && $TF::phoneFor($secUser) !== null;
    $secPhone = $TF::maskPhone($TF::phoneFor($secUser));
    $secSetup = \App\Http\Controllers\Features\SecurityProfileController::setupSecret(request());
    $secQrUrl = $secSetup ? $TF::otpauthUrl($secUser, $secSetup) : null;
    $secQr = $secQrUrl ? \App\Support\Features\Security\Totp::qrDataUri($secQrUrl) : null;
    $secSessions = \App\Support\Features\Security\Sessions::listFor($secUser, request()->session()->getId());
    $secDbSessions = \App\Support\Features\Security\Sessions::usesDatabase();
    $secDevices = \App\Support\Features\Security\TrustedDevice::where('user_id', $secUser->id)->where('expires_at', '>', now())->count();
    $secEvents = $SEC::historyEnabled()
        ? \App\Support\Features\Security\LoginEvent::where('user_id', $secUser->id)->latest('id')->limit(10)->get()
        : collect();
    $secErr = $errors->getBag('security')->first() ?: ($errors->first('sec_code') ?: $errors->first('sec_password'));
    $secInp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400';
@endphp
<div id="keamanan-akun" class="space-y-4">

    @if(session('security_recovery_codes'))
    <div class="bg-amber-50 border border-amber-300 rounded-xl p-4">
        <h3 class="text-sm font-bold text-amber-800 mb-1"><i class="fas fa-key mr-1"></i> Kode pemulihan — simpan sekarang!</h3>
        <p class="text-xs text-amber-700 mb-3">Setiap kode hanya bisa dipakai sekali untuk masuk bila HP/WhatsApp tidak tersedia. Kode ini <b>tidak akan ditampilkan lagi</b>.</p>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 font-mono text-sm">
            @foreach(session('security_recovery_codes') as $rc)
            <div class="bg-white border border-amber-200 rounded-lg px-2 py-1 text-center select-all">{{ $rc }}</div>
            @endforeach
        </div>
    </div>
    @endif

    @if($secErr)
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl"><i class="fas fa-circle-exclamation mr-1"></i> {{ $secErr }}</div>
    @endif

    {{-- Verifikasi 2 langkah --}}
    @if($secTfaOn || $secHas)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-shield-halved mr-2 text-blue-500"></i>Verifikasi 2 Langkah (2FA)</h3>
            @if($secHas)
            <span class="inline-flex items-center gap-1 text-[11px] font-medium px-2 py-0.5 rounded-full bg-green-100 text-green-700"><i class="fas fa-check-circle"></i> Aktif · {{ $secState->two_factor_method === 'wa' ? 'WhatsApp' : 'Aplikasi authenticator' }}</span>
            @else
            <span class="inline-flex items-center gap-1 text-[11px] font-medium px-2 py-0.5 rounded-full {{ $secRequired ? 'bg-red-100 text-red-700' : 'bg-gray-100 text-gray-600' }}"><i class="fas fa-circle-minus"></i> {{ $secRequired ? 'Wajib — belum aktif' : 'Belum aktif' }}</span>
            @endif
        </div>
        <div class="px-4 py-4 text-sm space-y-4">
            <p class="text-xs text-gray-500">Setelah password benar, login web meminta kode dari aplikasi authenticator atau WhatsApp. Berlaku untuk login web; aplikasi staf Android belum memakai 2FA pada rilis ini.</p>
            @if($secDeadline)
            <div class="px-3 py-2 bg-amber-50 border border-amber-200 text-amber-800 text-xs rounded-lg"><i class="fas fa-clock mr-1"></i> Role Anda wajib 2FA. Aktifkan sebelum <b>{{ $secDeadline->format('d/m/Y H:i') }}</b> — setelah itu login tidak bisa diselesaikan tanpa 2FA.</div>
            @endif

            @if(!$secHas && $secTfaOn)
                @if($secSetup)
                <div class="border border-blue-100 bg-blue-50/40 rounded-xl p-4">
                    <p class="font-semibold text-gray-700 mb-2">1. Pindai QR dengan aplikasi authenticator</p>
                    <div class="flex flex-col sm:flex-row gap-4 items-center">
                        @if($secQr)<img src="{{ $secQr }}" alt="QR 2FA" class="w-40 h-40 bg-white rounded-lg">@endif
                        <div class="text-xs text-gray-600 space-y-1 min-w-0">
                            <div>Atau masukkan kunci manual:</div>
                            <div class="font-mono text-sm bg-white border rounded px-2 py-1 break-all select-all">{{ trim(chunk_split($secSetup, 4, ' ')) }}</div>
                            @unless($secQr)<div class="text-[11px] text-gray-400 break-all select-all">{{ $secQrUrl }}</div>@endunless
                        </div>
                    </div>
                    <p class="font-semibold text-gray-700 mt-4 mb-2">2. Masukkan kode 6 digit</p>
                    <form method="POST" action="{{ route('profile.security.totp.confirm') }}" class="flex gap-2">
                        @csrf
                        <input type="text" name="sec_code" inputmode="numeric" maxlength="6" required autocomplete="one-time-code" class="{{ $secInp }} text-center tracking-widest" placeholder="123456">
                        <button class="px-4 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold rounded-lg">Aktifkan</button>
                    </form>
                    <form method="POST" action="{{ route('profile.security.cancel') }}" class="mt-2">@csrf<button class="text-xs text-gray-500 underline">Batal</button></form>
                </div>
                @else
                <form method="POST" action="{{ route('profile.security.totp.start') }}">
                    @csrf
                    <button class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold rounded-lg"><i class="fas fa-mobile-screen mr-1"></i> Atur aplikasi authenticator</button>
                </form>
                @endif

                @if($secWa)
                <div class="border border-gray-100 rounded-xl p-4">
                    <p class="font-semibold text-gray-700 mb-2"><i class="fab fa-whatsapp text-green-600 mr-1"></i> Atau pakai kode WhatsApp ke {{ $secPhone }}</p>
                    <div class="flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('profile.security.wa.send') }}">@csrf<input type="hidden" name="purpose" value="enroll">
                            <button class="px-3 py-2 border border-gray-300 hover:bg-gray-50 text-xs font-semibold rounded-lg">Kirim kode</button></form>
                        <form method="POST" action="{{ route('profile.security.wa.confirm') }}" class="flex gap-2">
                            @csrf
                            <input type="text" name="sec_code" inputmode="numeric" maxlength="6" required class="{{ $secInp }} w-32 text-center tracking-widest" placeholder="Kode WA">
                            <button class="px-3 bg-green-600 hover:bg-green-700 text-white text-xs font-semibold rounded-lg">Aktifkan WA</button>
                        </form>
                    </div>
                </div>
                @endif
            @endif

            @if($secHas)
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="text-xs text-gray-600 space-y-1">
                    <div>Aktif sejak: <b>{{ optional($secState->two_factor_confirmed_at)->format('d/m/Y H:i') }}</b></div>
                    <div>Sisa kode pemulihan: <b>{{ $secState->recoveryCodesLeft() }}</b></div>
                    <div>Perangkat tepercaya: <b>{{ $secDevices }}</b>
                        @if($secDevices > 0)
                        <form method="POST" action="{{ route('profile.security.devices.forget') }}" class="inline">@csrf
                            <button class="ml-1 text-red-600 underline">hapus semua</button></form>
                        @endif
                    </div>
                    @if($secTfaOn && !$secSetup)
                    <form method="POST" action="{{ route('profile.security.totp.start') }}" class="pt-2">@csrf
                        <button class="text-blue-600 underline">{{ $secState->two_factor_method === 'totp' ? 'Pindah ke HP/aplikasi baru' : 'Ganti ke aplikasi authenticator' }}</button></form>
                    @elseif($secTfaOn && $secSetup)
                    <div class="border border-blue-100 bg-blue-50/40 rounded-xl p-3 mt-2">
                        @if($secQr)<img src="{{ $secQr }}" alt="QR 2FA" class="w-36 h-36 bg-white rounded-lg mb-2">@endif
                        <div class="font-mono text-xs bg-white border rounded px-2 py-1 break-all select-all mb-2">{{ trim(chunk_split($secSetup, 4, ' ')) }}</div>
                        <form method="POST" action="{{ route('profile.security.totp.confirm') }}" class="flex gap-2">@csrf
                            <input type="text" name="sec_code" inputmode="numeric" maxlength="6" required class="{{ $secInp }} text-center" placeholder="Kode baru">
                            <button class="px-3 bg-blue-600 text-white rounded-lg">Simpan</button></form>
                        <form method="POST" action="{{ route('profile.security.cancel') }}" class="mt-1">@csrf<button class="text-gray-500 underline">Batal</button></form>
                    </div>
                    @endif
                </div>
                <div class="space-y-3">
                    @if($secWa)
                    <form method="POST" action="{{ route('profile.security.wa.send') }}">@csrf<input type="hidden" name="purpose" value="action">
                        <button class="text-xs text-green-700 underline"><i class="fab fa-whatsapp mr-1"></i>Kirim kode WA untuk konfirmasi</button></form>
                    @endif
                    <form method="POST" action="{{ route('profile.security.recovery') }}" class="space-y-2">
                        @csrf
                        <input type="password" name="sec_password" required class="{{ $secInp }}" placeholder="Password saat ini" autocomplete="current-password">
                        <input type="text" name="sec_code" required maxlength="32" class="{{ $secInp }}" placeholder="Kode 2FA / kode pemulihan" autocomplete="one-time-code">
                        <div class="flex flex-wrap gap-2">
                            <button class="px-3 py-2 bg-gray-800 hover:bg-gray-900 text-white text-xs font-semibold rounded-lg"><i class="fas fa-key mr-1"></i> Buat kode pemulihan baru</button>
                            @unless($secRequired)
                            <button formaction="{{ route('profile.security.disable') }}" onclick="return confirm('Nonaktifkan verifikasi 2 langkah?')"
                                    class="px-3 py-2 bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 text-xs font-semibold rounded-lg"><i class="fas fa-power-off mr-1"></i> Nonaktifkan 2FA</button>
                            @endunless
                        </div>
                    </form>
                </div>
            </div>
            @endif
        </div>
    </div>
    @endif

    {{-- Perangkat & Sesi Saya --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-4 py-3 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-laptop mr-2 text-indigo-500"></i>Perangkat &amp; Sesi Saya</h3>
        </div>
        <div class="px-4 py-4 text-sm space-y-4">
            @if($secDbSessions)
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead><tr class="text-left text-gray-500 border-b"><th class="py-2 pr-3">Perangkat</th><th class="py-2 pr-3">IP</th><th class="py-2 pr-3">Aktivitas terakhir</th><th></th></tr></thead>
                    <tbody>
                    @forelse($secSessions as $s)
                    <tr class="border-b border-gray-50">
                        <td class="py-2 pr-3">{{ $s['device'] }} @if($s['current'])<span class="ml-1 px-1.5 py-0.5 rounded bg-green-100 text-green-700 text-[10px]">Sesi ini</span>@endif</td>
                        <td class="py-2 pr-3 font-mono">{{ $s['ip'] }}</td>
                        <td class="py-2 pr-3">{{ $s['last_activity']->diffForHumans() }}</td>
                        <td class="py-2 text-right">
                            @unless($s['current'])
                            <form method="POST" action="{{ route('profile.security.session.destroy') }}">@csrf
                                <input type="hidden" name="ref" value="{{ $s['ref'] }}">
                                <button class="text-red-600 underline">Akhiri</button></form>
                            @endunless
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="py-3 text-gray-400">Tidak ada sesi aktif lain.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @else
            <p class="text-xs text-gray-500">Daftar sesi aktif hanya tersedia bila sesi disimpan di database. Gunakan tombol di bawah untuk mengeluarkan perangkat lain.</p>
            @endif

            @if($secEvents->isNotEmpty())
            <div>
                <p class="text-xs font-semibold text-gray-600 mb-1">Riwayat login terakhir</p>
                <ul class="text-xs text-gray-600 divide-y divide-gray-50">
                    @foreach($secEvents as $ev)
                    <li class="py-1.5 flex flex-wrap gap-x-3">
                        <span class="w-28 text-gray-400">{{ $ev->created_at?->format('d/m/Y H:i') }}</span>
                        <span class="font-medium {{ in_array($ev->event, ['failed','locked','2fa_failed']) ? 'text-red-600' : 'text-gray-700' }}">{{ \App\Support\Features\Security\LoginEvent::EVENTS[$ev->event] ?? $ev->event }}</span>
                        <span>{{ \App\Support\Features\Security\LoginEvent::CHANNELS[$ev->channel] ?? $ev->channel }}</span>
                        <span>{{ $ev->device }}</span>
                        <span class="font-mono">{{ $ev->ip }}</span>
                    </li>
                    @endforeach
                </ul>
            </div>
            @endif

            <form method="POST" action="{{ route('profile.security.logout-others') }}" class="border-t border-gray-100 pt-4 space-y-2"
                  onsubmit="return confirm('Keluarkan semua perangkat lain?')">
                @csrf
                <p class="text-xs text-gray-500">Keluarkan semua sesi lain (browser lain, "ingat saya", perangkat tepercaya 2FA). Sesi di perangkat ini tetap masuk.</p>
                <div class="flex flex-col sm:flex-row gap-2">
                    <input type="password" name="sec_password" required class="{{ $secInp }} sm:max-w-xs" placeholder="Password saat ini" autocomplete="current-password">
                    <label class="flex items-center gap-2 text-xs text-gray-600"><input type="checkbox" name="include_app" value="1" class="rounded"> Termasuk aplikasi staf</label>
                    <button class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg"><i class="fas fa-right-from-bracket mr-1"></i> Keluar dari semua perangkat lain</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

{{-- Lock Screen WAJIB: kunci layar setelah 1 menit tidak aktif → minta PIN 6 digit.
     - User belum set PIN → pop-up SETUP muncul & berulang tiap 20 detik (input 2× + verifikasi).
     - Sudah set → idle 60 dtk mengunci; salah 3× → logout.
     PIN di-hash di server (users.lock_pin). Verifikasi via AJAX. --}}
@auth
{{-- Hanya untuk dashboard admin — user portal (reseller/teknisi/gudang/sales) dikecualikan. --}}
@if(empty(auth()->user()->portalType()))
@php $lockPinSet = !empty(auth()->user()->lock_pin); @endphp

{{-- Overlay SETUP PIN (saat belum set) --}}
<div id="lock-setup" role="dialog" aria-modal="true"
     style="display:none;position:fixed;inset:0;z-index:2147483645;background:rgba(15,23,42,0.80);backdrop-filter:blur(5px);-webkit-backdrop-filter:blur(5px);align-items:center;justify-content:center;padding:16px;font-family:system-ui,-apple-system,'Segoe UI',sans-serif">
    <div style="background:#fff;border-radius:20px;box-shadow:0 25px 60px rgba(0,0,0,0.35);width:100%;max-width:400px;overflow:hidden;animation:lockIn .2s ease">
        <div style="padding:28px 28px 8px;text-align:center">
            <div style="width:64px;height:64px;margin:0 auto 16px;border-radius:50%;background:#eff6ff;display:flex;align-items:center;justify-content:center">
                <i class="fas fa-shield-halved" style="color:#2563eb;font-size:28px"></i>
            </div>
            <h2 style="margin:0 0 8px;font-size:18px;font-weight:700;color:#0f172a">Aktifkan Kunci Layar</h2>
            <p style="margin:0;font-size:13px;line-height:1.6;color:#475569">
                Demi keamanan, semua pengguna wajib membuat <b>PIN 6 digit</b>. Layar akan terkunci otomatis
                setelah 1 menit tidak digunakan. Masukkan PIN dua kali untuk konfirmasi.
            </p>
        </div>
        <div style="padding:18px 28px 8px">
            <input id="lock-setup-pin1" type="password" inputmode="numeric" autocomplete="new-password" data-lpignore="true" data-1p-ignore maxlength="6" placeholder="• • • • • •"
                   style="width:100%;text-align:center;letter-spacing:10px;font-size:22px;padding:12px;border:1px solid #e2e8f0;border-radius:12px;margin-bottom:10px;outline:none">
            <input id="lock-setup-pin2" type="password" inputmode="numeric" autocomplete="new-password" data-lpignore="true" data-1p-ignore maxlength="6" placeholder="Ulangi PIN"
                   style="width:100%;text-align:center;letter-spacing:10px;font-size:22px;padding:12px;border:1px solid #e2e8f0;border-radius:12px;outline:none">
            <p id="lock-setup-err" style="display:none;margin:10px 0 0;font-size:12px;color:#dc2626;text-align:center"></p>
        </div>
        <div style="padding:16px 28px 26px">
            <button type="button" id="lock-setup-btn"
                    style="width:100%;display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:13px 20px;background:#2563eb;color:#fff;border:none;border-radius:12px;font-size:14px;font-weight:600;cursor:pointer"
                    onmouseover="this.style.background='#1d4ed8'" onmouseout="this.style.background='#2563eb'">
                <i class="fas fa-lock"></i> Simpan PIN
            </button>
        </div>
    </div>
</div>

{{-- Overlay UNLOCK (layar terkunci) --}}
<div id="lock-screen" role="dialog" aria-modal="true"
     style="display:none;position:fixed;inset:0;z-index:2147483646;background:rgba(15,23,42,0.92);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);align-items:center;justify-content:center;padding:16px;font-family:system-ui,-apple-system,'Segoe UI',sans-serif">
    <div style="width:100%;max-width:360px;text-align:center;color:#fff">
        <div style="width:72px;height:72px;margin:0 auto 18px;border-radius:50%;background:rgba(255,255,255,0.1);display:flex;align-items:center;justify-content:center">
            <i class="fas fa-lock" style="font-size:30px"></i>
        </div>
        <h2 style="margin:0 0 6px;font-size:20px;font-weight:700">Layar Terkunci</h2>
        <p id="lock-screen-name" style="margin:0 0 20px;font-size:13px;color:#cbd5e1"></p>
        <input id="lock-screen-pin" type="password" inputmode="numeric" autocomplete="one-time-code" data-lpignore="true" data-1p-ignore maxlength="6" placeholder="• • • • • •"
               style="width:100%;text-align:center;letter-spacing:12px;font-size:24px;padding:14px;border:1px solid rgba(255,255,255,0.25);border-radius:14px;background:rgba(255,255,255,0.08);color:#fff;outline:none">
        <p id="lock-screen-err" style="display:none;margin:12px 0 0;font-size:12px;color:#fca5a5"></p>
        <p style="margin:18px 0 0;font-size:11px;color:#94a3b8">Masukkan PIN 6 digit. Salah 3 kali akan keluar otomatis.</p>
    </div>
</div>

<form id="lock-logout-form" method="POST" action="{{ route('logout') }}" style="display:none">@csrf</form>
<style>
@keyframes lockIn{from{opacity:0;transform:translateY(12px) scale(.97)}to{opacity:1;transform:none}}
@keyframes lockShake{10%,90%{transform:translateX(-2px)}20%,80%{transform:translateX(4px)}30%,50%,70%{transform:translateX(-8px)}40%,60%{transform:translateX(8px)}}
.lock-shake{animation:lockShake .4s}
</style>
<script>
(function () {
    var PIN_SET   = @json($lockPinSet);
    var SET_URL   = @json(route('lock.set'));
    var VERIFY_URL= @json(route('lock.verify'));
    var CSRF      = @json(csrf_token());
    var USER_NAME = @json(auth()->user()->name);

    // Interval idle (detik) dapat diatur di Pengaturan Sistem (lock_screen_timeout).
    // Clamp minimal 10 detik agar tak langsung terus-terusan mengunci.
    var IDLE_MS   = Math.max(10, parseInt(@json((int) setting('lock_screen_timeout', 60)), 10) || 60) * 1000;
    var NAG_MS    = 20000;  // belum set PIN → pop-up tiap 20 detik
    var MAX_FAIL  = 3;      // salah 3× → logout

    var setup   = document.getElementById('lock-setup');
    var lock    = document.getElementById('lock-screen');
    var pin1     = document.getElementById('lock-setup-pin1');
    var pin2     = document.getElementById('lock-setup-pin2');
    var setErr   = document.getElementById('lock-setup-err');
    var setBtn   = document.getElementById('lock-setup-btn');
    var lockPin  = document.getElementById('lock-screen-pin');
    var lockErr  = document.getElementById('lock-screen-err');
    var lockName = document.getElementById('lock-screen-name');
    if (!setup || !lock) return;

    lockName.textContent = USER_NAME || '';
    var idleTimer = null, nagTimer = null, fails = 0, locked = false;

    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            body: JSON.stringify(body),
        });
    }
    function onlyDigits(el) { el.value = el.value.replace(/\D/g, '').slice(0, 6); }

    // ── SETUP PIN (belum set) ───────────────────────────────────────────────
    function showSetup() {
        if (PIN_SET) return;
        setup.style.display = 'flex';
        setErr.style.display = 'none';
        pin1.value = ''; pin2.value = '';
        setTimeout(function () { pin1.focus(); }, 50);
    }
    function hideSetup() { setup.style.display = 'none'; }
    function scheduleNag() {
        if (PIN_SET) return;
        clearTimeout(nagTimer);
        nagTimer = setTimeout(function () { showSetup(); scheduleNag(); }, NAG_MS);
    }
    [pin1, pin2].forEach(function (el) { el.addEventListener('input', function () { onlyDigits(el); }); });
    pin2.addEventListener('keydown', function (e) { if (e.key === 'Enter') saveSetup(); });

    function saveSetup() {
        var a = pin1.value, b = pin2.value;
        if (a.length !== 6) { return showSetErr('PIN harus 6 digit angka.'); }
        if (a !== b)        { return showSetErr('Konfirmasi PIN tidak sama.'); }
        setBtn.disabled = true; setBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan…';
        post(SET_URL, { pin: a, pin_confirmation: b }).then(function (r) {
            return r.json().then(function (j) { return { ok: r.ok, j: j }; });
        }).then(function (res) {
            setBtn.disabled = false; setBtn.innerHTML = '<i class="fas fa-lock"></i> Simpan PIN';
            if (res.ok && res.j.ok) {
                PIN_SET = true;
                clearTimeout(nagTimer);
                hideSetup();
                startIdleWatch();
            } else {
                showSetErr((res.j && res.j.message) || 'Gagal menyimpan PIN.');
            }
        }).catch(function () {
            setBtn.disabled = false; setBtn.innerHTML = '<i class="fas fa-lock"></i> Simpan PIN';
            showSetErr('Gangguan jaringan. Coba lagi.');
        });
    }
    function showSetErr(m) { setErr.textContent = m; setErr.style.display = 'block'; }
    setBtn.addEventListener('click', saveSetup);

    // ── UNLOCK (terkunci) ───────────────────────────────────────────────────
    function doLock() {
        if (locked || !PIN_SET) return;
        locked = true;
        sessionStorage.setItem('rgl_locked', '1');
        fails = 0;
        lock.style.display = 'flex';
        lockErr.style.display = 'none';
        lockPin.value = '';
        setTimeout(function () { lockPin.focus(); }, 50);
    }
    function doUnlock() {
        locked = false;
        sessionStorage.removeItem('rgl_locked');
        lock.style.display = 'none';
        resetIdle();
    }
    function logout() {
        document.getElementById('lock-logout-form').submit();
    }
    lockPin.addEventListener('input', function () {
        onlyDigits(lockPin);
        if (lockPin.value.length === 6) verifyUnlock();
    });
    function verifyUnlock() {
        var val = lockPin.value;
        lockPin.disabled = true;
        post(VERIFY_URL, { pin: val }).then(function (r) {
            return r.json().then(function (j) { return { ok: r.ok, j: j }; });
        }).then(function (res) {
            lockPin.disabled = false;
            if (res.ok && res.j.ok) { doUnlock(); return; }
            fails++;
            lockPin.value = '';
            if (fails >= MAX_FAIL) {
                lockErr.textContent = 'PIN salah 3 kali. Keluar…';
                lockErr.style.display = 'block';
                setTimeout(logout, 800);
                return;
            }
            lockErr.textContent = 'PIN salah. Sisa percobaan: ' + (MAX_FAIL - fails) + '.';
            lockErr.style.display = 'block';
            lock.firstElementChild.classList.add('lock-shake');
            setTimeout(function () { lock.firstElementChild.classList.remove('lock-shake'); lockPin.focus(); }, 400);
        }).catch(function () {
            lockPin.disabled = false;
            lockErr.textContent = 'Gangguan jaringan. Coba lagi.';
            lockErr.style.display = 'block';
        });
    }

    // ── Idle watcher ────────────────────────────────────────────────────────
    function resetIdle() {
        if (!PIN_SET || locked) return;
        clearTimeout(idleTimer);
        idleTimer = setTimeout(doLock, IDLE_MS);
    }
    var lastReset = 0;
    function onActivity() {
        if (locked) return;
        var now = (window.performance && performance.now) ? performance.now() : +new Date();
        if (now - lastReset < 1000) return; // throttle
        lastReset = now;
        resetIdle();
    }
    function startIdleWatch() {
        ['mousemove', 'mousedown', 'keydown', 'touchstart', 'scroll', 'click'].forEach(function (ev) {
            window.addEventListener(ev, onActivity, { passive: true });
        });
        resetIdle();
    }

    // ── Init ─────────────────────────────────────────────────────────────────
    function init() {
        if (!PIN_SET) {
            showSetup();
            scheduleNag();
            return;
        }
        // Pertahankan status terkunci saat reload halaman.
        if (sessionStorage.getItem('rgl_locked') === '1') { doLock(); }
        startIdleWatch();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
</script>
@endif
@endauth

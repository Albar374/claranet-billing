<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Features\Security\LoginEvent;
use App\Support\Features\Security\Security;
use App\Support\Features\Security\Sessions;
use App\Support\Features\Security\TwoFactor;
use App\Support\Features\Security\UserSecurity;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;

/**
 * Admin: Keamanan Login (pengaturan 2FA / kunci akun / riwayat + status per user & aksi
 * buka kunci, reset 2FA, paksa logout) dan Riwayat Login (filter + ekspor Excel).
 * Izin: security.index (lihat), security.index.edit (ubah & aksi), security.logins (riwayat).
 */
class SecurityAdminController extends Controller
{
    private const EXPORT_MAX = 20000;

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Keamanan Login belum dimigrasi. Jalankan php artisan migrate.');
    }

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(Security::MENU);
    }

    public function index(Request $request)
    {
        if (!Security::ready()) return $this->notReady();

        $q = User::query()->with('roles:id,name')->orderBy('name');
        if ($s = trim((string) $request->input('q', ''))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('username', 'like', "%{$s}%"));
        }
        $status = (string) $request->input('status', '');
        if (in_array($status, ['2fa', 'no2fa', 'locked'], true)) {
            $ids = match ($status) {
                '2fa'    => UserSecurity::whereNotNull('two_factor_confirmed_at')->whereNotNull('two_factor_method')->pluck('user_id'),
                'locked' => UserSecurity::where('locked_until', '>', now())->pluck('user_id'),
                default  => UserSecurity::whereNotNull('two_factor_confirmed_at')->whereNotNull('two_factor_method')->pluck('user_id'),
            };
            $status === 'no2fa' ? $q->whereNotIn('id', $ids) : $q->whereIn('id', $ids);
        }
        $users = $q->paginate(30)->withQueryString();
        $states = UserSecurity::whereIn('user_id', $users->pluck('id'))->get()->keyBy('user_id');

        $stats = [
            'with_2fa' => UserSecurity::whereNotNull('two_factor_confirmed_at')->whereNotNull('two_factor_method')->count(),
            'locked'   => UserSecurity::where('locked_until', '>', now())->count(),
            'failed24' => Security::historyEnabled() ? LoginEvent::whereIn('event', ['failed', '2fa_failed'])->where('created_at', '>=', now()->subDay())->count() : null,
        ];

        return view('features.security.admin.index', [
            'settings'  => Security::settings(),
            'users'     => $users,
            'states'    => $states,
            'stats'     => $stats,
            'canEdit'   => $this->canEdit(),
            'roles'     => Role::where('guard_name', 'web')->orderBy('name')->pluck('name'),
            'graceEnds' => Security::graceEndsAt(),
            'waReady'   => \App\Support\Features\OwnerReport::waReady(),
            'dbSessions'=> Sessions::usesDatabase(),
        ]);
    }

    public function updateSettings(Request $request)
    {
        if (!Security::ready()) return $this->notReady();
        $data = $request->validate([
            'security_2fa_required_roles'     => 'nullable|string|max:1000',
            'security_2fa_grace_days'         => 'nullable|integer|min:0|max:90',
            'security_2fa_remember_days'      => 'nullable|integer|min:0|max:90',
            'security_lockout_attempts'       => 'nullable|integer|min:0|max:100',
            'security_lockout_minutes'        => 'nullable|integer|min:1|max:1440',
            'security_login_retention_days'   => 'nullable|integer|min:7|max:3650',
            'security_login_alert_wa_numbers' => 'nullable|string|max:500',
            'required_roles'                  => 'nullable|array',
            'required_roles.*'                => 'nullable|string|max:100',
        ]);
        if (is_array($request->input('required_roles'))) {
            $data['security_2fa_required_roles'] = implode(', ', array_filter(array_map('strval', $request->input('required_roles'))));
        }
        foreach (['security_2fa_enabled', 'security_2fa_wa_enabled', 'security_login_history_enabled', 'security_login_alert'] as $k) {
            $data[$k] = $request->boolean($k);
        }
        Security::saveSettings($data);
        return redirect()->route('security.index')->with('success', 'Pengaturan Keamanan Login disimpan.');
    }

    /** Admin non-Developer tidak boleh mengutak-atik akun Developer. */
    private function guardTarget(User $target): ?string
    {
        if (!$this->canEdit()) return 'Anda hanya memiliki akses lihat pada menu ini.';
        if ($target->isDeveloper() && !auth()->user()->isDeveloper()) return 'Akun Developer hanya bisa diubah oleh Developer.';
        return null;
    }

    private function target(int $id): User
    {
        return User::query()->findOrFail($id);
    }

    public function unlock(int $user)
    {
        $u = $this->target($user);
        if ($err = $this->guardTarget($u)) return back()->with('error', $err);
        \App\Support\Features\Security\Lockout::unlock($u);
        $this->audit('unlock', "Buka kunci akun {$u->name} (#{$u->id})", $u);
        return back()->with('success', "Kunci akun {$u->name} dibuka.");
    }

    public function resetTwoFactor(int $user)
    {
        $u = $this->target($user);
        if ($err = $this->guardTarget($u)) return back()->with('error', $err);
        TwoFactor::adminReset($u);
        $this->audit('reset_2fa', "Reset 2FA user {$u->name} (#{$u->id})", $u);
        return back()->with('success', "2FA {$u->name} direset. User bisa login dengan password lalu mengaktifkan 2FA lagi.");
    }

    public function forceLogout(Request $request, int $user)
    {
        $u = $this->target($user);
        if ($err = $this->guardTarget($u)) return back()->with('error', $err);
        if ((int) $u->id === (int) auth()->id()) {
            return back()->with('error', 'Untuk akun sendiri gunakan "Keluar dari semua perangkat lain" di Profil.');
        }
        Sessions::forceLogout($u, auth()->user(), $request);
        $this->audit('force_logout', "Paksa logout {$u->name} (#{$u->id})", $u);
        return back()->with('success', "{$u->name} dikeluarkan dari semua sesi web, \"ingat saya\" & aplikasi staf.");
    }

    private function audit(string $action, string $desc, User $u): void
    {
        try {
            \App\Services\ActivityLogger::log('security', $action, $desc, ['subject_type' => User::class, 'subject_id' => $u->id]);
        } catch (\Throwable) {
        }
    }

    // ── Riwayat Login ───────────────────────────────────────────────────────

    private function eventsQuery(Request $request)
    {
        $q = LoginEvent::query()->with('user:id,name,email,username');
        if ($ev = $request->input('event')) {
            if (array_key_exists($ev, LoginEvent::EVENTS)) $q->where('event', $ev);
        }
        if ($ch = $request->input('channel')) {
            if (array_key_exists($ch, LoginEvent::CHANNELS)) $q->where('channel', $ch);
        }
        if ($uid = (int) $request->input('user_id')) $q->where('user_id', $uid);
        if ($s = trim((string) $request->input('q', ''))) {
            $userIds = User::query()->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('username', 'like', "%{$s}%"))
                ->limit(500)->pluck('id');
            $q->where(fn ($w) => $w->where('login', 'like', "%{$s}%")->orWhere('ip', 'like', "%{$s}%")->orWhereIn('user_id', $userIds));
        }
        try {
            if ($request->filled('from')) $q->where('created_at', '>=', \Carbon\Carbon::parse((string) $request->input('from'))->startOfDay());
            if ($request->filled('to')) $q->where('created_at', '<=', \Carbon\Carbon::parse((string) $request->input('to'))->endOfDay());
        } catch (\Throwable) {
            // tanggal tidak valid → abaikan filter
        }
        return $q->orderByDesc('id');
    }

    public function logins(Request $request)
    {
        if (!Security::ready()) return $this->notReady();
        return view('features.security.admin.logins', [
            'events'  => $this->eventsQuery($request)->paginate(50)->withQueryString(),
            'enabled' => Security::historyEnabled(),
        ]);
    }

    public function export(Request $request)
    {
        if (!Security::ready()) return $this->notReady();
        @set_time_limit(300);
        $rows = $this->eventsQuery($request)->limit(self::EXPORT_MAX)->get()->map(fn (LoginEvent $e) => [
            $e->created_at, $e->user?->name, $e->login, LoginEvent::EVENTS[$e->event] ?? $e->event,
            LoginEvent::CHANNELS[$e->channel] ?? $e->channel, $e->ip, $e->device, $e->user_agent, $e->note,
        ])->all();
        $headings = ['Waktu', 'User', 'Login', 'Kejadian', 'Kanal', 'IP', 'Perangkat', 'User Agent', 'Catatan'];
        return Excel::download(new RowsExport('Riwayat Login', $headings, $rows), 'riwayat-login-' . now()->format('Ymd-His') . '.xlsx');
    }
}

<?php

namespace App\AppModules\Dashboard;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Http\Controllers\UpdateController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Info Aplikasi (UpdateController::index): versi terpasang, status lisensi, sumber update, info sistem.
 * Hak akses = route web (role Developer/super-admin + permission menu update.index).
 *  - Filter "Cek versi terbaru" → hasil UpdateController::check (GitHub) ditampilkan di halaman.
 *  - Aksi: Jalankan Update (update.apply), Simpan Sumber Update (update.settings), Simpan License Code
 *    (update.license-code) — semuanya route web asli.
 */
class AppInfoPage extends DashPage
{
    public function key(): string { return 'app-info'; }
    public function menuRoutes(): array { return ['update.index']; }
    public function title(): string { return 'Info Aplikasi'; }
    public function icon(): string { return 'fa-cloud-arrow-down'; }

    public function canView(User $user): bool { return $this->devCanView($user); }
    public function canWrite(User $user): bool { return $this->canView($user) && parent::canWrite($user); }

    public function filters(): array
    {
        return [Field::make('check', 'Cek versi terbaru (GitHub)')->type('toggle')];
    }

    public function actions(): array
    {
        return [
            Action::make('apply', 'Jalankan Update')->route('update.apply')->global()->icon('fa-cloud-arrow-down')->tone('warning')
                ->confirm('Jalankan update aplikasi ke versi terbaru dari GitHub sekarang?'),
            Action::make('settings', 'Sumber Update')->route('update.settings')->global()->icon('fa-code-branch')->tone('neutral')
                ->fields([
                    Field::make('update_github_repo', 'Repository GitHub')->required()->placeholder('owner/repo atau URL GitHub')
                        ->help('Mis. rglprnm/skynet-billing atau https://github.com/owner/repo'),
                    Field::make('update_github_token', 'Token GitHub (opsional)')->type('password')
                        ->help('Kosongkan untuk tetap memakai token tersimpan.'),
                ]),
            Action::make('license', 'License Code')->route('update.license-code')->global()->icon('fa-key')->tone('neutral')
                ->fields([Field::make('license_code', 'License Code')->type('password')->required()]),
        ];
    }

    public function blocks(User $user, Request $request): array
    {
        $d = $this->callWeb(UpdateController::class, 'index')['data'];
        $lic = (array) ($d['licenseStatus'] ?? []);

        $blocks = [];
        if (!($lic['valid'] ?? false)) {
            $blocks[] = ['type' => 'text', 'tone' => 'danger', 'title' => 'Lisensi aplikasi tidak aktif',
                'text' => ($lic['message'] ?? 'Token GitHub lisensi tidak valid atau sudah kedaluwarsa.')
                    . "\nSelama lisensi belum valid, modul aplikasi lain dikunci; perbarui License Code di halaman ini."];
        } elseif (($lic['status'] ?? '') === 'grace') {
            $blocks[] = ['type' => 'text', 'tone' => 'warning', 'title' => 'Verifikasi lisensi memakai cache', 'text' => (string) ($lic['message'] ?? '')];
        }

        $blocks[] = ['type' => 'stats', 'items' => [
            self::stat('Versi Terpasang', 0, 'v' . ($d['currentVersion'] ?? '0.0.0'), 'fa-code-branch', 'primary'),
            self::stat('Lisensi', ($lic['valid'] ?? false) ? 1 : 0, ($lic['valid'] ?? false) ? 'Aktif' : 'Tidak aktif', 'fa-key',
                ($lic['valid'] ?? false) ? 'success' : 'danger', $lic['status'] ?? null),
        ]];

        if (filter_var($this->filterValue('check', false), FILTER_VALIDATE_BOOLEAN)) {
            $c = $this->callWeb(UpdateController::class, 'check')['data'];
            if (!empty($c['error'])) {
                $blocks[] = ['type' => 'text', 'tone' => 'warning', 'title' => 'Cek Update', 'text' => (string) $c['error']];
            } else {
                $blocks[] = ['type' => 'kv', 'title' => 'Cek Update', 'items' => array_values(array_filter([
                    ['label' => 'Versi terpasang', 'display' => 'v' . ($c['current'] ?? '-')],
                    ['label' => 'Versi terbaru', 'display' => 'v' . ($c['latest'] ?? '-')],
                    ['label' => 'Status', 'display' => !empty($c['has_update']) ? 'Update tersedia' : 'Sudah versi terbaru',
                        'tone' => !empty($c['has_update']) ? 'warning' : 'success'],
                    !empty($c['published']) ? ['label' => 'Dirilis', 'display' => (string) $c['published']] : null,
                ]))];
                if (!empty($c['changelog'])) {
                    $blocks[] = ['type' => 'console', 'title' => 'Changelog', 'lines' => preg_split('/\r?\n/', (string) $c['changelog'])];
                }
            }
        }

        $blocks[] = ['type' => 'kv', 'title' => 'Sumber Update', 'items' => [
            ['label' => 'Repository', 'display' => (string) (($d['repo'] ?? '') ?: '-')],
            ['label' => 'URL', 'display' => (string) ($d['repoUrl'] ?? '-')],
            ['label' => 'Branch', 'display' => (string) ($d['branch'] ?? 'main')],
            ['label' => 'Token', 'display' => !empty($d['hasToken']) ? 'Tersimpan (berakhiran ' . mb_substr((string) $d['tokenInput'], -4) . ')' : 'Belum ada'],
            ['label' => 'Verifikasi lisensi', 'display' => (string) ($lic['message'] ?? '-')],
        ]];

        $blocks[] = ['type' => 'kv', 'title' => 'Info Sistem', 'items' => $this->systemInfo()];
        $blocks[] = ['type' => 'kv', 'title' => 'Pengembang', 'items' => [
            ['label' => 'Nama', 'display' => 'Ragil Purnomo'],
            ['label' => 'Peran', 'display' => 'Developer & Maintainer'],
            ['label' => 'GitHub', 'display' => 'github.com/rglprnm'],
        ]];
        $blocks[] = $this->actionsBlock(['apply', 'settings', 'license']);

        return $blocks;
    }

    private function systemInfo(): array
    {
        $db = '-';
        try {
            $db = (string) (DB::selectOne('select version() as v')->v ?? '-');
        } catch (\Throwable) {
        }
        $items = [
            ['label' => 'Aplikasi', 'display' => (string) config('app.name')],
            ['label' => 'Environment', 'display' => (string) config('app.env')],
            ['label' => 'Laravel', 'display' => app()->version()],
            ['label' => 'PHP', 'display' => PHP_VERSION],
            ['label' => 'Database', 'display' => DB::connection()->getDriverName() . ' ' . $db],
            ['label' => 'Zona waktu', 'display' => (string) config('app.timezone')],
            ['label' => 'Waktu server', 'display' => now()->format('d M Y H:i:s')],
        ];
        $free = @disk_free_space(base_path());
        $total = @disk_total_space(base_path());
        if ($free !== false && $total) {
            $items[] = ['label' => 'Disk', 'display' => self::bytes($total - $free) . ' / ' . self::bytes($total) . ' terpakai'];
        }

        return $items;
    }
}

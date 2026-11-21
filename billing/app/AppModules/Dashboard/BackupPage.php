<?php

namespace App\AppModules\Dashboard;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Http\Controllers\BackupController;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Http\Request;

/**
 * Backup Database (BackupController): web tidak menyimpan file backup di server — tiap unduhan membuat
 * dump SQL baru (streaming, BackupController::download ?company=a|b). Halaman native menampilkan
 * database per perusahaan yang boleh di-backup user (sama dengan web) + aksi unduh per perusahaan
 * (Action download → route web backup.download). Tidak ada daftar/hapus backup karena web tidak punya.
 * Hak akses = route web (role Developer/super-admin + permission menu backup.index).
 */
class BackupPage extends DashPage
{
    public function key(): string { return 'db-backup'; }
    public function menuRoutes(): array { return ['backup.index']; }
    public function title(): string { return 'Backup Database'; }
    public function icon(): string { return 'fa-database'; }

    public function canView(User $user): bool { return $this->devCanView($user); }
    public function canWrite(User $user): bool { return $this->canView($user) && parent::canWrite($user); }

    /** Perusahaan yang boleh di-backup user (aturan BackupController::index). */
    protected function allowedKeys(?User $user): array
    {
        if (!$user) return [];
        $isDev = $user->hasRole(User::DEVELOPER_ROLE);
        $out = [];
        foreach (CompanyContext::COMPANIES as $cid => $meta) {
            if ($isDev || $user->company_id === null || $user->company_id === $cid) {
                $out[$cid === CompanyContext::COMPANY_A ? 'a' : 'b'] = CompanyContext::nameFor($cid);
            }
        }
        return $out;
    }

    public function actions(): array
    {
        $opts = $this->allowedKeys($this->user);

        return [
            Action::make('download', 'Unduh Backup (.sql)')->route('backup.download')->method('GET')->download()->global()
                ->icon('fa-download')
                ->fields([Field::make('company', 'Perusahaan')->type('select')->options($opts ?: ['a' => 'Perusahaan A'])
                    ->default(array_key_first($opts) ?: 'a')->required()])
                ->input(fn ($m, array $data) => ['company' => in_array($data['company'] ?? 'a', ['a', 'b'], true) ? $data['company'] : 'a']),
        ];
    }

    public function blocks(User $user, Request $request): array
    {
        $companies = $this->callWeb(BackupController::class, 'index')['data']['companies'] ?? [];

        $items = [];
        foreach ($companies as $c) {
            $items[] = [
                'title'    => $c['name'],
                'subtitle' => $c['database'] . ' @ ' . $c['host'] . ($c['port'] ? ':' . $c['port'] : '') . ' · koneksi ' . $c['connection'],
                'meta'     => $c['reachable'] ? self::num($c['tables'] ?? 0) . ' tabel' : 'Tidak terhubung',
                'icon'     => 'fa-database',
                'badge'    => $c['reachable'] ? ['label' => 'Terhubung', 'tone' => 'success'] : ['label' => 'Gagal', 'tone' => 'danger'],
            ];
        }

        return [
            ['type' => 'text', 'tone' => 'info', 'text' => "Backup dibuat saat diunduh: file .sql berisi struktur + data seluruh tabel database perusahaan yang dipilih.\nServer tidak menyimpan salinan backup — simpan file hasil unduhan di tempat aman."],
            ['type' => 'list', 'title' => 'Database', 'empty' => 'Tidak ada database yang boleh di-backup.', 'items' => $items],
            $this->actionsBlock(['download']),
        ];
    }
}

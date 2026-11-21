<?php

namespace App\AppModules\JaringanLive;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\User;
use App\Services\RadiusService;
use Illuminate\Http\Request;

/**
 * RADIUS → Koneksi Server (RadiusController::index): kartu status (RadiusService::status(), cache 20 dtk
 * sama dengan web), konfigurasi tersimpan, aksi Simpan Konfigurasi (radius.config), Tes Koneksi
 * (radius.test) dan Migrasi Data (radius.migrate, hanya saat integrasi aktif — sama dengan tombol web).
 * Server tak terjangkau → status "Tak terhubung" + blok peringatan (bukan 500).
 */
class RadiusServerPage extends LivePage
{
    public function key(): string { return 'radius-server'; }
    public function menuRoutes(): array { return ['radius.index']; }
    public function title(): string { return 'Koneksi Server RADIUS'; }
    public function icon(): string { return 'fa-plug'; }

    private function radius(): RadiusService
    {
        return app(RadiusService::class);
    }

    public function blocks(User $user, Request $request): array
    {
        $svc = $this->radius();
        $config = $svc->config();
        try {
            $st = $svc->status();
        } catch (\Throwable $e) {
            $st = ['ok' => false, 'message' => $e->getMessage(), 'counts' => []];
        }
        $ok = (bool) ($st['ok'] ?? false);
        $count = fn ($k) => isset($st['counts'][$k]) && $st['counts'][$k] !== null ? self::num($st['counts'][$k]) : '–';

        $blocks = [
            ['type' => 'stats', 'items' => [
                ['label' => 'Status', 'value' => $ok ? 1 : 0, 'display' => $ok ? 'Terhubung' : 'Tak terhubung', 'icon' => $ok ? 'fa-circle-check' : 'fa-circle-xmark', 'tone' => $ok ? 'success' : 'danger'],
                ['label' => 'User (secret)', 'value' => $st['counts']['radcheck'] ?? null, 'display' => $count('radcheck'), 'icon' => 'fa-user-lock', 'tone' => 'info', 'link' => ['module' => 'radius-users']],
                ['label' => 'Profile', 'value' => $st['counts']['radgroupreply'] ?? null, 'display' => $count('radgroupreply'), 'icon' => 'fa-sliders', 'tone' => 'primary', 'link' => ['module' => 'radius-profiles']],
                ['label' => 'Sesi Online', 'value' => $st['counts']['online'] ?? null, 'display' => $count('online'), 'icon' => 'fa-circle-nodes', 'tone' => 'warning'],
            ]],
        ];
        if (!$ok) {
            $blocks[] = self::warn('Tidak bisa terhubung ke server RADIUS' . (!empty($st['message']) ? ': ' . $st['message'] : '.'));
        }
        if (!$config['enabled']) {
            $blocks[] = self::warn('Integrasi RADIUS belum diaktifkan. Menu Profile/Secret/NAS/Pool tampil kosong sampai integrasi diaktifkan & disimpan.');
        }

        $blocks[] = ['type' => 'kv', 'title' => 'Konfigurasi', 'items' => [
            ['label' => 'Integrasi RADIUS', 'display' => $config['enabled'] ? 'Aktif' : 'Nonaktif', 'tone' => $config['enabled'] ? 'success' : 'neutral'],
            ['label' => 'Mode RADIUS Global', 'display' => setting('radius_global_mode', '0') === '1' ? 'Aktif' : 'Nonaktif'],
            ['label' => 'Host / IP Server', 'display' => (string) $config['host']],
            ['label' => 'Port', 'display' => (string) $config['port']],
            ['label' => 'Nama Database', 'display' => (string) $config['database']],
            ['label' => 'User Database', 'display' => (string) $config['username']],
            ['label' => 'Password Database', 'display' => ($config['password'] ?? '') !== '' ? '••••••' : 'kosong'],
        ]];

        $blocks[] = ['type' => 'actions', 'items' => ['save', 'test', 'migrate']];
        $blocks[] = ['type' => 'text', 'tone' => 'neutral', 'title' => 'Migrasi Data ke RADIUS',
            'text' => "Salin semua data PPPoE dari billing (perusahaan A & B) ke server RADIUS: Secret pelanggan (radcheck), Profile (radgroupreply), pemetaan user→profile (radusergroup), dan IP Pool (radippool). Satu arah & idempoten — aman diulang. Tidak mengubah data billing."
                . ($config['enabled'] ? '' : "\nAktifkan & simpan integrasi RADIUS dulu.")];
        $blocks[] = ['type' => 'text', 'tone' => 'neutral', 'title' => 'Catatan',
            'text' => 'Nilai di sini terhubung ke database daloRADIUS (bukan halaman web-nya). Pastikan user MySQL memiliki akses ke tabel radcheck, radgroupreply, radusergroup, nas, radippool, dan radacct. Di sisi MikroTik, arahkan AAA ke server RADIUS ini (/ppp aaa set use-radius=yes) dan daftarkan router pada menu NAS / Router.'];

        return $blocks;
    }

    public function actions(): array
    {
        $c = $this->user ? $this->radius()->config() : ['enabled' => false, 'host' => '', 'port' => '3306', 'database' => 'radius', 'username' => '', 'password' => ''];

        return [
            Action::make('save', 'Simpan Konfigurasi')->route('radius.config')->icon('fa-save')->global()->fields([
                Field::make('radius_enabled', 'Aktifkan Integrasi RADIUS')->type('toggle')->default((bool) $c['enabled'])
                    ->help('Saat aktif, menu Profile/Secret/NAS/Pool membaca & menulis ke database server RADIUS.'),
                Field::make('radius_global_mode', 'Mode RADIUS Global')->type('toggle')->default(setting('radius_global_mode', '0') === '1')
                    ->help('Form tambah/edit pelanggan tidak perlu memilih MikroTik (auth ke RADIUS pusat).'),
                Field::make('radius_db_host', 'Host / IP Server')->required()->max(191)->default((string) $c['host'])->placeholder('mis. 192.168.88.10'),
                Field::make('radius_db_port', 'Port')->type('number')->required()->default((string) $c['port'])->placeholder('3306'),
                Field::make('radius_db_name', 'Nama Database')->required()->max(191)->default((string) $c['database'])->placeholder('radius'),
                Field::make('radius_db_user', 'User Database')->required()->max(191)->default((string) $c['username'])->placeholder('radius'),
                Field::make('radius_db_pass', 'Password Database')->type('password')->max(191)
                    ->help('Biarkan kosong jika tidak ingin mengubah password yang tersimpan.'),
            ]),
            Action::make('test', 'Tes Koneksi')->route('radius.test')->icon('fa-plug')->tone('neutral')->global(),
            Action::make('migrate', 'Migrasikan Data Sekarang')->route('radius.migrate')->icon('fa-arrow-right-arrow-left')->global()
                ->confirm('Salin semua data PPPoE billing (A & B) ke server RADIUS? Proses satu arah & idempoten — data billing tidak diubah.')
                ->visible(fn ($m, $u) => $this->radius()->enabled()),
        ];
    }
}

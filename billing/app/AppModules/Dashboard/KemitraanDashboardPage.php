<?php

namespace App\AppModules\Dashboard;

/**
 * Dashboard Kemitraan (DashboardController::kemitraanIndex) — dashboard utama yang di-scope ke
 * pelanggan reseller (customers.reseller_id NOT NULL). Tautan pelanggan → modul kemitraan-customers.
 * Bila ada reseller mode "Setoran ke ISP": blok Setoran Mitra (menunggu verifikasi → modul
 * kemitraan-setoran status=pending, total sisa setoran).
 */
class KemitraanDashboardPage extends DashboardPage
{
    public function key(): string { return 'kemitraan-dashboard'; }
    public function menuRoutes(): array { return ['kemitraan.dashboard']; }
    public function title(): string { return 'Dashboard Kemitraan'; }
    public function icon(): string { return 'fa-handshake'; }

    protected function scope(): string { return 'kemitraan'; }
    protected function customerModule(): string { return 'kemitraan-customers'; }
    protected function webMethod(): string { return 'kemitraanIndex'; }

    protected function mainBlocks(array $d, string $month): array
    {
        $blocks = parent::mainBlocks($d, $month);

        $sum = class_exists(\App\Support\ResellerSetoranDashboard::class)
            ? \App\Support\ResellerSetoranDashboard::summary(safe_reseller_ids()) : null;
        if (!$sum) return $blocks;

        $setoran = ['type' => 'stats', 'title' => 'Setoran Mitra', 'items' => [
            self::stat('Menunggu Verifikasi', $sum['pending'], null, 'fa-hand-holding-dollar', 'warning',
                $this->rupiah($sum['pending_amount']) . ' · ' . self::num($sum['resellers']) . ' mitra mode setoran',
                $this->link('kemitraan-setoran', null, ['status' => 'pending'])),
            self::stat('Total Sisa Setoran', $sum['outstanding'], $this->rupiah($sum['outstanding']), 'fa-file-invoice-dollar',
                $sum['outstanding'] > 0 ? 'danger' : 'success', 'Kewajiban setor ke ISP', $this->link('kemitraan-setoran')),
        ]];

        // Sisipkan setelah blok Invoice bulan berjalan (blok ke-2).
        array_splice($blocks, min(2, count($blocks)), 0, [$setoran]);

        return $blocks;
    }
}

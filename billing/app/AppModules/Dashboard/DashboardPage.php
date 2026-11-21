<?php

namespace App\AppModules\Dashboard;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Http\Controllers\DashboardController;
use App\Models\User;
use App\Services\DeveloperRoleContextService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Dashboard (/admin, DashboardController::index). Data = view data controller web:
 *  - role Teknisi (termasuk mode role aktif Developer) → dashboard teknisi (4 kartu tiket + daftar tiket aktif);
 *  - role lain (admin, sales, hrd, gudang, …) → dashboard utama (pelanggan, invoice bulan ini, grafik
 *    pendapatan/pertumbuhan, isolir/PSB/off bulan ini).
 * Aksi: Generate Invoice Bulan Ini (invoices.bulk-generate) & Broadcast WA Isolir (dashboard.broadcast-isolir).
 */
class DashboardPage extends DashPage
{
    public function key(): string { return 'dashboard'; }
    public function menuRoutes(): array { return ['dashboard']; }
    public function title(): string { return 'Dashboard'; }
    public function icon(): string { return 'fa-gauge-high'; }

    /** 'admin' | 'kemitraan' (scope DashboardController::buildIndexView). */
    protected function scope(): string { return 'admin'; }

    /** Modul daftar pelanggan untuk tautan kartu/daftar. */
    protected function customerModule(): string { return 'customers'; }

    protected function webMethod(): string { return 'index'; }

    /**
     * Dashboard Kemitraan menampilkan pemasukan pelanggan reseller (pemasukan mitra) — hanya Developer
     * (User::canSeeMitraRevenue). Dashboard admin (pelanggan ISP, reseller_id NULL) tidak terpengaruh.
     */
    protected function hidesMitraRevenue(): bool
    {
        if ($this->scope() !== 'kemitraan') return false;
        $u = $this->user;
        if (!$u) return !(function_exists('can_see_mitra_revenue') && can_see_mitra_revenue());
        try {
            return !(method_exists($u, 'canSeeMitraRevenue') && $u->canSeeMitraRevenue());
        } catch (\Throwable) {
            return true;
        }
    }

    /** Kartu nominal: angka asli, atau "Disembunyikan" (ikon gembok) bila pemasukan mitra disembunyikan. */
    protected function moneyStat(string $label, mixed $value, string $icon, string $tone, ?string $hint = null, ?array $link = null): array
    {
        if ($this->hidesMitraRevenue()) {
            return self::stat($label, 0, 'Disembunyikan', 'fa-lock', 'neutral', $hint, $link);
        }
        return self::stat($label, $value, $this->rupiah($value), $icon, $tone, $hint, $link);
    }

    public function filters(): array
    {
        $opts = [];
        for ($i = 0; $i < 12; $i++) {
            $d = now()->startOfMonth()->subMonths($i);
            $opts[$d->format('Y-m')] = $d->locale('id')->isoFormat('MMMM YYYY');
        }
        $opts['none'] = 'Tanpa tagihan bulanan';
        $opts['all'] = 'Semua bulan';

        return [
            Field::make('isolir_month', 'Bulan isolir (daftar)')->type('select')->options($opts)->default(now()->format('Y-m')),
        ];
    }

    public function actions(): array
    {
        $ctx = fn () => app(DeveloperRoleContextService::class);

        return [
            Action::make('generate-invoices', 'Generate Invoice Bulan Ini')->route('invoices.bulk-generate')->global()
                ->icon('fa-wand-magic-sparkles')->permission('view')
                ->confirm('Generate invoice untuk bulan ini?')
                ->visible(fn ($m, User $u) => $this->scope() === 'admin' && $ctx()->canAccessPermission($u, 'invoices.index'))
                ->input(fn () => ['month' => now()->format('Y-m')]),
            Action::make('broadcast-isolir', 'Broadcast WA ke Semua Isolir')->route('dashboard.broadcast-isolir')->global()
                ->icon('fa-brands fa-whatsapp')->tone('success')->permission('view')
                ->confirm('Kirim pesan WhatsApp ke SEMUA pelanggan isolir?')
                ->input(fn () => ['scope' => $this->scope()]),
        ];
    }

    public function blocks(User $user, Request $request): array
    {
        $month = (string) $this->filterValue('isolir_month', now()->format('Y-m'));
        $res = $this->callWeb(DashboardController::class, $this->webMethod(), ['isolir_month' => $month]);
        if ($res['view'] === 'dashboard.technician') {
            return $this->technicianBlocks($res['data']);
        }

        return $this->mainBlocks($res['data'], $month);
    }

    // ── Dashboard utama (admin / kemitraan) ─────────────────────────────────
    protected function mainBlocks(array $d, string $month): array
    {
        $s = $d['stats'] ?? [];
        $cm = $this->customerModule();
        $monthLabel = now()->locale('id')->isoFormat('MMMM YYYY');
        $masked = $this->user && $this->user->hidesNominal();
        $hideMitra = $this->hidesMitraRevenue();
        $ym = now()->format('Y-m');

        $blocks = [];
        $blocks[] = ['type' => 'stats', 'title' => 'Pelanggan', 'items' => [
            self::stat('Total Pelanggan', $s['total_customers'] ?? 0, null, 'fa-users', 'primary', null, $this->link($cm)),
            self::stat('Aktif', $s['active_customers'] ?? 0, null, 'fa-circle-check', 'success', null, $this->link($cm, null, ['status' => 'active'])),
            self::stat('Off Sementara', $s['off_sementara'] ?? 0, null, 'fa-pause', 'info', null, $this->link($cm, null, ['status' => 'off_sementara'])),
            self::stat('Off Permanen', $s['disconnected'] ?? 0, null, 'fa-user-slash', 'danger', null, $this->link($cm, null, ['status' => 'inactive'])),
            self::stat('Gratis', $s['free_customers'] ?? 0, null, 'fa-gift', 'info', null, $this->link($cm, null, ['free' => '1'])),
            self::stat('Isolir', $s['suspended_current_month'] ?? 0, null, 'fa-ban', 'warning',
                'Isolir ' . $monthLabel . ' · Total ' . self::num($s['suspended'] ?? 0), $this->link($cm, null, ['status' => 'isolir', 'isolir_month' => $ym])),
            self::stat('PSB / Pelanggan Baru', $s['new_customers_month'] ?? 0, null, 'fa-user-plus', 'success', $monthLabel, $this->link($cm, null, ['join_month' => $ym])),
            self::stat('Pelanggan Off', $s['off_customers_month'] ?? 0, null, 'fa-user-xmark', 'danger', $monthLabel, $this->link($cm, null, ['off_month' => $ym])),
            $this->moneyStat('Total Revenue', $s['revenue_total'] ?? 0, 'fa-coins', 'primary'),
        ]];

        // Invoice bulanan (period_start bulan ini, sama dengan kartu web): admin → invoices, kemitraan → kemitraan-invoices.
        $inv = fn (array $f = []) => $this->link($this->scope() === 'admin' ? 'invoices' : 'kemitraan-invoices', null, ['period' => $ym] + $f);
        $blocks[] = ['type' => 'stats', 'title' => 'Invoice ' . $monthLabel, 'items' => [
            $this->moneyStat('Total Tagihan', $s['invoice_total_amount'] ?? 0, 'fa-file-invoice', 'primary',
                self::num($s['invoice_total'] ?? 0) . ' invoice', $inv()),
            // Persen lunas dari nominal membocorkan rasio pemasukan → non-Developer kemitraan pakai persen jumlah invoice.
            $this->moneyStat('Lunas', $s['invoice_paid_amount'] ?? 0, 'fa-circle-check', 'success',
                self::num($s['invoice_paid_total'] ?? 0) . ' invoice · ' . ($hideMitra
                    ? self::pct((float) ($s['invoice_paid_total'] ?? 0), (float) ($s['invoice_total'] ?? 0))
                    : self::pct((float) ($s['invoice_paid_amount'] ?? 0), (float) ($s['invoice_total_amount'] ?? 0))), $inv(['status' => 'paid'])),
            $this->moneyStat('Belum Lunas', $s['invoice_unpaid_amount'] ?? 0, 'fa-hourglass-half', 'danger',
                self::num($s['invoice_unpaid_total'] ?? 0) . ' invoice · ' . self::pct((float) ($s['invoice_unpaid_total'] ?? 0), (float) ($s['invoice_total'] ?? 0)), $inv(['status' => 'open'])),
            self::stat('Jatuh Tempo', $s['invoices_overdue'] ?? 0, null, 'fa-triangle-exclamation', 'warning', null, $inv(['status' => 'past_due'])),
            self::stat('Off Sementara', $s['invoices_temp_off'] ?? 0, null, 'fa-pause', 'info', null, $inv(['status' => 'temporarily_off'])),
            $this->moneyStat('Revenue Bulan Ini', $s['revenue_month'] ?? 0, 'fa-money-bill-wave', 'success', null,
                $this->scope() === 'admin' ? $this->link('report-pendapatan', null, ['month' => $ym]) : null),
        ]];

        $blocks[] = ['type' => 'chart', 'title' => 'Distribusi Pelanggan', 'chart' => 'donut',
            'labels' => ['Aktif', 'Off Sementara', 'Off Permanen'],
            'series' => [['name' => 'Pelanggan', 'data' => [(int) ($s['active_customers'] ?? 0), (int) ($s['off_sementara'] ?? 0), (int) ($s['disconnected'] ?? 0)]]]];

        $rev = $d['monthlyRevenue'] ?? [];
        if ($hideMitra) {
            $blocks[] = ['type' => 'text', 'title' => 'Pendapatan 12 bulan', 'text' => 'Disembunyikan — pemasukan mitra hanya dapat dilihat oleh Developer.', 'tone' => 'neutral'];
        } elseif ($masked) {
            $blocks[] = ['type' => 'text', 'title' => 'Pendapatan 12 bulan', 'text' => 'Nominal disembunyikan untuk akun ini.', 'tone' => 'neutral'];
        } else {
            $blocks[] = ['type' => 'chart', 'title' => 'Pendapatan 12 bulan terakhir', 'chart' => 'line', 'money' => true,
                'labels' => array_column($rev, 'label'),
                'series' => [
                    ['name' => 'Total', 'data' => array_map(fn ($r) => (float) $r['cash'] + (float) $r['transfer'] + (float) $r['doku'], $rev), 'tone' => 'primary'],
                    ['name' => 'Cash', 'data' => array_map(fn ($r) => (float) $r['cash'], $rev), 'tone' => 'success'],
                    ['name' => 'Transfer', 'data' => array_map(fn ($r) => (float) $r['transfer'], $rev), 'tone' => 'info'],
                    ['name' => 'Doku', 'data' => array_map(fn ($r) => (float) $r['doku'], $rev), 'tone' => 'warning'],
                ]];
        }

        $g = $d['customerGrowth'] ?? [];
        $blocks[] = ['type' => 'chart', 'title' => 'Total Pelanggan Aktif (kumulatif)', 'chart' => 'line',
            'labels' => array_column($g, 'label'),
            'series' => [['name' => 'Total Aktif', 'data' => array_map(fn ($r) => (int) $r['cumulative'], $g), 'tone' => 'info']]];
        $blocks[] = ['type' => 'chart', 'title' => 'Pertumbuhan & Churn', 'chart' => 'bar',
            'labels' => array_column($g, 'label'),
            'series' => [
                ['name' => 'Aktif Baru', 'data' => array_map(fn ($r) => (int) $r['new'], $g), 'tone' => 'success'],
                ['name' => 'Off Permanen', 'data' => array_map(fn ($r) => (int) $r['inactive'], $g), 'tone' => 'danger'],
                ['name' => 'Off Sementara', 'data' => array_map(fn ($r) => (int) $r['temp_off'], $g), 'tone' => 'primary'],
            ]];

        // Isolir per bulan tagihan + daftar (filter bulan sama dengan modal web).
        $months = $d['suspendedMonths'] ?? [];
        if ($months || ($d['suspendedNoInvoice'] ?? 0) > 0) {
            $rows = array_map(fn ($m) => ['bulan' => $m['label'], 'jumlah' => self::num($m['count'])], $months);
            if (($d['suspendedNoInvoice'] ?? 0) > 0) $rows[] = ['bulan' => 'Tanpa tagihan bulanan', 'jumlah' => self::num($d['suspendedNoInvoice'])];
            $rows[] = ['bulan' => 'Semua bulan', 'jumlah' => self::num($s['suspended'] ?? 0)];
            $blocks[] = ['type' => 'table', 'title' => 'Isolir per Bulan Tagihan', 'columns' => [
                ['key' => 'bulan', 'label' => 'Bulan tagihan'], ['key' => 'jumlah', 'label' => 'Pelanggan', 'align' => 'end'],
            ], 'rows' => $rows];
        }
        $selLabel = match ($month) {
            'all'  => 'semua bulan',
            'none' => 'tanpa tagihan bulanan',
            default => preg_match('/^\d{4}-\d{2}$/', $month) ? Carbon::createFromFormat('Y-m-d', $month . '-01')->locale('id')->isoFormat('MMMM YYYY') : $month,
        };
        $blocks[] = ['type' => 'list', 'title' => 'Pelanggan Isolir — ' . $selLabel . ' (maks. 50)', 'empty' => 'Tidak ada pelanggan suspend',
            'items' => $this->customerItems($d['suspendedList'] ?? [], 'warning', fn ($c) => 'Sejak ' . ($c->updated_at?->locale('id')->diffForHumans() ?? '-'))];
        $blocks[] = ['type' => 'list', 'title' => 'PSB / Pelanggan Baru — ' . $monthLabel, 'empty' => 'Belum ada pelanggan baru bulan ini',
            'items' => $this->customerItems($d['newCustomersList'] ?? [], 'success', fn ($c) => 'Gabung ' . ($c->join_date ? Carbon::parse($c->join_date)->format('d M Y') : '-'))];
        $blocks[] = ['type' => 'list', 'title' => 'Pelanggan Off — ' . $monthLabel, 'empty' => 'Tidak ada pelanggan off bulan ini',
            'items' => $this->customerItems($d['offCustomersList'] ?? [], 'danger', fn ($c) => $c->updated_at?->format('d M Y'), true)];
        $blocks[] = $this->actionsBlock(['generate-invoices', 'broadcast-isolir']);

        return $blocks;
    }

    protected function customerItems(iterable $list, string $tone, \Closure $meta, bool $offBadge = false): array
    {
        $cm = $this->customerModule();
        $items = [];
        foreach ($list as $c) {
            $items[] = array_filter([
                'title'    => $c->name,
                'subtitle' => trim(($c->customer_id ? $c->customer_id . ' · ' : '') . ($c->zone?->name ?? '-') . ' · ' . ($c->package?->name ?? '-')),
                'meta'     => $meta($c),
                'badge'    => $offBadge ? ($c->status === 'inactive' ? ['label' => 'Off Permanen', 'tone' => 'danger'] : ['label' => 'Off Sementara', 'tone' => 'info']) : null,
                'link'     => $this->link($cm, (string) $c->id),
            ], fn ($v) => $v !== null && $v !== '');
        }
        return $items;
    }

    // ── Dashboard teknisi ──────────────────────────────────────────────────
    protected function technicianBlocks(array $d): array
    {
        $s = $d['stats'] ?? [];
        // "Bulan ini" = closed_at bulan berjalan (filter date_from/date_to Laporan Tiket).
        $month = ['date_from' => now()->startOfMonth()->toDateString(), 'date_to' => now()->endOfMonth()->toDateString()];
        $blocks = [['type' => 'stats', 'title' => 'Tiket Saya', 'items' => [
            self::stat('Gangguan Aktif', $s['complaint_active'] ?? 0, null, 'fa-triangle-exclamation', 'danger', 'Belum selesai', $this->link('tickets')),
            self::stat('Pasang Aktif', $s['install_active'] ?? 0, null, 'fa-screwdriver-wrench', 'info', 'Belum selesai', $this->link('installation-tickets')),
            self::stat('Gangguan Selesai', $s['complaint_done'] ?? 0, null, 'fa-circle-check', 'success', 'Bulan ini', $this->link('technician-report', null, ['tab' => 'complaint'] + $month)),
            self::stat('Pasang Selesai', $s['install_done'] ?? 0, null, 'fa-house-signal', 'success', 'Bulan ini', $this->link('technician-report', null, ['tab' => 'install'] + $month)),
        ]]];

        $items = [];
        foreach ($d['myComplaintTickets'] ?? [] as $t) {
            $items[] = array_filter([
                'title'    => $t->customer?->name ?? ($t->ticket_number ?? ('Tiket #' . $t->id)),
                'subtitle' => trim(($t->ticket_number ?? '') . ' · ' . ($t->complaintType?->name ?? 'Gangguan'), ' ·'),
                'meta'     => $t->created_at?->format('d M Y H:i'),
                'badge'    => ['label' => (string) $t->status, 'tone' => $t->status === 'open' ? 'danger' : 'warning'],
                'link'     => $this->link('tickets', (string) $t->id),
            ]);
        }
        $blocks[] = ['type' => 'list', 'title' => 'Tiket Gangguan Aktif', 'empty' => 'Tidak ada tiket gangguan aktif', 'items' => $items];

        $items = [];
        foreach ($d['myInstallTickets'] ?? [] as $t) {
            $items[] = array_filter([
                'title'    => $t->prospect?->name ?? ($t->ticket_number ?? ('Tiket #' . $t->id)),
                'subtitle' => trim(($t->ticket_number ?? '') . ' · ' . ($t->prospect?->package?->name ?? '-'), ' ·'),
                'meta'     => $t->created_at?->format('d M Y H:i'),
                'badge'    => ['label' => (string) $t->status, 'tone' => 'info'],
                'link'     => $this->link('installation-tickets', (string) $t->id),
            ]);
        }
        $blocks[] = ['type' => 'list', 'title' => 'Tiket Pemasangan Aktif', 'empty' => 'Tidak ada tiket pemasangan aktif', 'items' => $items];

        return $blocks;
    }
}

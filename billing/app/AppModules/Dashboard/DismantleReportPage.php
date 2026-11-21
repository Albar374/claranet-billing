<?php

namespace App\AppModules\Dashboard;

use App\AppModules\Field;
use App\Http\Controllers\CustomerDismantleController;
use App\Models\DismantleTicket;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Dismantle Selesai / Laporan Dismantle (CustomerDismantleController::dismantleReport): kartu status
 * tiket, grafik dibuat vs selesai per bulan, top teknisi, tiket aktif terbaru.
 * Web memakai rentang tetap 6 bulan; filter "Rentang" (default 6 bulan = web) hanya mengubah grafik.
 * Web tidak punya ekspor untuk laporan ini.
 */
class DismantleReportPage extends DashPage
{
    public const RANGES = ['3' => '3 bulan terakhir', '6' => '6 bulan terakhir', '12' => '12 bulan terakhir'];

    public function key(): string { return 'dismantle-report'; }
    public function menuRoutes(): array { return ['customer-dismantles.report']; }
    public function title(): string { return 'Dismantle Selesai'; }
    public function icon(): string { return 'fa-truck-ramp-box'; }

    public function filters(): array
    {
        return [Field::make('months', 'Rentang grafik')->type('select')->options(self::RANGES)->default('6')];
    }

    public function blocks(User $user, Request $request): array
    {
        $d = $this->callWeb(CustomerDismantleController::class, 'dismantleReport')['data'];
        $s = $d['stats'] ?? [];
        $t = 'dismantle-tickets';

        $blocks = [['type' => 'stats', 'title' => 'Status Tiket Dismantle', 'items' => [
            self::stat('Total Tiket', $s['total'] ?? 0, null, 'fa-ticket', 'neutral', null, $this->link($t, null, ['status' => 'all'])),
            self::stat('Dalam Proses', $s['in_progress'] ?? 0, null, 'fa-spinner', 'info', null, $this->link($t, null, ['status' => 'in_progress'])),
            self::stat('Sedang Diambil', $s['taking'] ?? 0, null, 'fa-truck-ramp-box', 'primary', null, $this->link($t, null, ['status' => 'taking'])),
            self::stat('Serah Gudang', $s['pending_return'] ?? 0, null, 'fa-rotate-left', 'warning', null, $this->link($t, null, ['status' => 'pending_return'])),
            self::stat('Selesai', $s['done'] ?? 0, null, 'fa-circle-check', 'success', null, $this->link($t, null, ['status' => 'done'])),
            self::stat('Dibatalkan', $s['cancelled'] ?? 0, null, 'fa-ban', 'danger', null, $this->link($t, null, ['status' => 'cancelled'])),
        ]]];

        $months = (int) $this->filterValue('months', '6');
        $chart = $months === 6 ? ($d['chart'] ?? []) : $this->chart(in_array($months, [3, 12], true) ? $months : 6);
        $blocks[] = ['type' => 'chart', 'title' => 'Tiket Dismantle per Bulan', 'chart' => 'bar',
            'labels' => $chart['labels'] ?? [],
            'series' => [
                ['name' => 'Dibuat', 'data' => array_map('intval', $chart['created'] ?? []), 'tone' => 'info'],
                ['name' => 'Selesai', 'data' => array_map('intval', $chart['done'] ?? []), 'tone' => 'success'],
            ]];

        $top = [];
        foreach ($d['topTech'] ?? [] as $i => $row) {
            $top[] = ['title' => ($i + 1) . '. ' . ($row->technician?->name ?? 'Tidak diketahui'), 'meta' => self::num($row->total) . ' tiket', 'icon' => 'fa-medal'];
        }
        $blocks[] = ['type' => 'list', 'title' => 'Top Teknisi (Selesai)', 'empty' => 'Belum ada data', 'items' => $top];

        $recent = [];
        foreach ($d['recent'] ?? [] as $tk) {
            $recent[] = array_filter([
                'title'    => $tk->dismantle?->customer?->name ?? '—',
                'subtitle' => $tk->ticket_number . ' · ' . ($tk->technician?->name ?? '—'),
                'meta'     => $tk->created_at?->format('d M Y'),
                'badge'    => ['label' => (string) $tk->status_label, 'tone' => match ($tk->status) {
                    'taking' => 'primary', 'pending_return' => 'warning', default => 'info',
                }],
                'link'     => $this->link($t, (string) $tk->id),
            ]);
        }
        $blocks[] = ['type' => 'list', 'title' => 'Tiket Aktif Terbaru', 'empty' => 'Tidak ada tiket aktif', 'items' => $recent];

        return $blocks;
    }

    /** Sama dengan perhitungan grafik web (dismantleReport) untuk rentang selain 6 bulan. */
    private function chart(int $months): array
    {
        $from = now()->subMonths($months - 1)->startOfMonth();
        $byMonth = DismantleTicket::where('created_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(created_at,'%Y-%m') as ym, COUNT(*) as c")->groupBy('ym')->pluck('c', 'ym');
        $doneByMonth = DismantleTicket::where('status', 'done')->where('completed_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(completed_at,'%Y-%m') as ym, COUNT(*) as c")->groupBy('ym')->pluck('c', 'ym');

        $labels = []; $created = []; $done = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $m = now()->subMonths($i)->startOfMonth();
            $key = $m->format('Y-m');
            $labels[] = $m->locale('id')->isoFormat('MMM YYYY');
            $created[] = (int) ($byMonth[$key] ?? 0);
            $done[] = (int) ($doneByMonth[$key] ?? 0);
        }

        return compact('labels', 'created', 'done');
    }
}

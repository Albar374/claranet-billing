<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Field;
use App\AppModules\Keuangan\Support\ReportModule;
use App\Http\Controllers\ReportController;
use App\Models\ComplaintType;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Laporan → Laporan Gangguan (ReportController::complaints → buildComplaintReport web): statistik utama,
 * per jenis gangguan, per zona, per status, per prioritas, top teknisi. Grafik tren harian hanya di web.
 */
class ReportComplaintsModule extends ReportModule
{
    public const STATUS = ['open' => 'Open', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];

    public function key(): string { return 'report-complaints'; }
    public function menuRoutes(): array { return ['reports.complaints']; }
    public function title(): string { return 'Laporan Gangguan'; }
    public function icon(): string { return 'fa-triangle-exclamation'; }

    public function filters(): array
    {
        return [
            self::filter('date_from', 'Dari Tanggal (default awal bulan)', 'date'),
            self::filter('date_to', 'Sampai Tanggal (default akhir bulan)', 'date'),
            self::filter('zone_id', 'Zona')->options(fn () => Zone::safeMode()->orderBy('name')->pluck('name', 'id')->all()),
            self::filter('complaint_type_id', 'Jenis Gangguan')->options(fn () => ComplaintType::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            self::filter('status', 'Status')->options(self::STATUS),
            self::filter('technician_id', 'Teknisi')->options(fn () => User::roleInsensitive(User::TEKNISI_ROLE)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
        ];
    }

    protected function build(User $user, Request $request): array
    {
        $params = [];
        foreach (['date_from', 'date_to', 'zone_id', 'complaint_type_id', 'status', 'technician_id'] as $k) $params[$k] = $this->f($k);
        $d = $this->webPrivate(ReportController::class, 'buildComplaintReport', $params);
        $p = ($d['dateFrom'] ?? '') . ' s/d ' . ($d['dateTo'] ?? '');
        $res = fn ($t, $r) => "Selesai {$r} · Open " . ($t - $r);

        $rows = [
            self::count('total', 'Total Tiket Gangguan', $d['totalTickets'] ?? 0, 'Ringkasan', $p, 'info'),
            self::count('open', 'Belum Selesai', $d['openTickets'] ?? 0, 'Ringkasan', null, 'warning'),
            self::count('resolved', 'Selesai', $d['resolvedTickets'] ?? 0, 'Ringkasan', null, 'success'),
            ['id' => 'avg', 'title' => 'Rata-rata Penyelesaian', 'badge' => 'Ringkasan', 'tone' => 'neutral',
                'subtitle' => Field::formatNumber($d['avgResolutionHours'] ?? 0) . ' jam', 'v1' => $d['avgResolutionHours'] ?? 0],
        ];
        foreach ($d['byComplaintType'] ?? [] as $i => $r) {
            $rows[] = self::count('jenis-' . $i, $r['name'], $r['total'], 'Per Jenis Gangguan',
                $res($r['total'], $r['resolved']) . ($r['avg_hours'] !== null ? ' · rata-rata ' . Field::formatNumber($r['avg_hours']) . ' jam' : ''));
        }
        foreach ($d['byZone'] ?? [] as $r) {
            $rows[] = self::count('zona-' . $r->id, $r->name, $r->total, 'Per Zona', $res((int) $r->total, (int) $r->resolved));
        }
        foreach ($d['byStatus'] ?? [] as $r) {
            $rows[] = self::count('status-' . $r->status, self::STATUS[$r->status] ?? ucfirst((string) $r->status), $r->total, 'Per Status');
        }
        foreach ($d['byPriority'] ?? [] as $r) {
            $rows[] = self::count('prioritas-' . ($r->priority ?: 'none'), ucfirst((string) ($r->priority ?: 'Tanpa prioritas')), $r->total, 'Per Prioritas');
        }
        foreach ($d['byTechnician'] ?? [] as $r) {
            $rows[] = self::count('teknisi-' . $r->id, $r->name, $r->total, 'Top Teknisi', 'Selesai ' . (int) $r->resolved, 'info');
        }
        return [$rows];
    }

    public function row(Model $m): array
    {
        $row = parent::row($m);
        if ($m->cnt !== null) $row['meta'] = Field::formatNumber($m->cnt) . ' tiket';
        return $row;
    }
}

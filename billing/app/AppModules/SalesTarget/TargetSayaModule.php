<?php

namespace App\AppModules\SalesTarget;

use App\AppModules\Field;
use App\AppModules\Portal\PortalModule;
use App\Models\Sales;
use App\Models\User;
use App\Support\Features\SalesTarget\SalesPerformance;
use App\Support\Features\SalesTarget\SalesTarget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal sales → "Target Saya" (menu web salesportal.targets): daftar target bulanan milik sales login (master Sales lewat
 * user_id / nama) + capaian tiap bulan; ringkasan di atas daftar = capaian bulan ini (tampil walau belum ada target).
 * Hanya baca. Tersembunyi bila fitur nonaktif (sales_target_enabled) / tabel belum ada / user bukan portal sales.
 */
class TargetSayaModule extends PortalModule
{
    /** @var array<int, ?Sales> cache per instance (user id → master Sales) */
    private array $salesCache = [];

    protected function portal(): string { return 'sales'; }

    public function key(): string { return 'sales-target-saya'; }
    public function menuRoutes(): array { return ['salesportal.targets']; }
    public function title(): string { return 'Target Saya'; }
    public function icon(): string { return 'fa-bullseye'; }

    public function canView(User $user): bool
    {
        return SalesPerformance::available() && parent::canView($user);
    }

    public function canWrite(User $user): bool
    {
        return false;
    }

    private function salesOf(User $user): ?Sales
    {
        if (!array_key_exists($user->id, $this->salesCache)) {
            $this->salesCache[$user->id] = SalesPerformance::salesForUser($user);
        }
        return $this->salesCache[$user->id];
    }

    public function query(User $user, Request $request): Builder
    {
        $sales = $this->salesOf($user);
        $q = SalesTarget::query()->where('scope', 'sales');
        return $sales ? $q->where('sales_id', $sales->id) : $q->whereRaw('1 = 0');
    }

    public function defaultSort(): array { return ['period', 'desc']; }
    public function sortable(): array { return ['period' => 'Periode']; }

    private static function tone(?float $score): string
    {
        if ($score === null) return 'neutral';
        return $score >= 100 ? 'success' : ($score >= 70 ? 'info' : ($score >= 40 ? 'warning' : 'danger'));
    }

    private function achievementOf(SalesTarget $t): ?array
    {
        $sales = $t->sales;
        return $sales ? SalesPerformance::salesAchievement($sales, $t->period) : null;
    }

    public function row(Model $model): array
    {
        /** @var SalesTarget $model */
        $a = $this->achievementOf($model);
        $sub = $a
            ? 'Pelanggan ' . $a['customers'] . ($a['target_customers'] ? '/' . $a['target_customers'] : '')
                . ' · MRC ' . Field::formatMoney($a['mrc']) . ($a['target_mrc'] > 0 ? ' / ' . Field::formatMoney($a['target_mrc']) : '')
            : null;
        return [
            'id'       => $model->id,
            'title'    => SalesPerformance::periodLabel($model->period),
            'subtitle' => $sub,
            'badge'    => ['label' => $a && $a['score'] !== null ? SalesPerformance::pct($a['score']) : '—', 'tone' => self::tone($a['score'] ?? null)],
            'meta'     => $a ? 'Lead ' . $a['funnel']['leads'] . ($a['target_leads'] ? '/' . $a['target_leads'] : '') . ' · konversi ' . SalesPerformance::pct($a['funnel']['conversion']) : null,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('period', 'Periode')->value(fn ($m) => SalesPerformance::periodLabel($m->period)),
            Field::make('target_customers', 'Target Pelanggan Baru')->type('number'),
            Field::make('target_mrc', 'Target MRC Baru')->money(),
            Field::make('target_leads', 'Target Lead')->type('number'),
            Field::make('notes', 'Catatan'),
        ];
    }

    public function detail(Model $model): array
    {
        /** @var SalesTarget $model */
        $a = $this->achievementOf($model);
        if (!$a) return parent::detail($model);
        $f = $a['funnel'];
        return parent::detail($model) + ['sections' => [
            ['title' => 'Capaian', 'fields' => [
                self::line('Pelanggan baru', $a['customers'], $a['customers'] . ($a['target_customers'] ? ' / ' . $a['target_customers'] . ' (' . SalesPerformance::pct($a['pct_customers']) . ')' : '')),
                self::line('Pelanggan baru aktif', $a['active']),
                self::line('MRC baru', $a['mrc'], Field::formatMoney($a['mrc']) . ($a['target_mrc'] > 0 ? ' / ' . Field::formatMoney($a['target_mrc']) . ' (' . SalesPerformance::pct($a['pct_mrc']) . ')' : '')),
                self::line('Lead', $f['leads'], $f['leads'] . ($a['target_leads'] ? ' / ' . $a['target_leads'] . ' (' . SalesPerformance::pct($a['pct_leads']) . ')' : '')),
                self::line('Skor capaian', $a['score'], $a['score'] !== null ? SalesPerformance::pct($a['score']) : 'Tanpa target'),
            ]],
            ['title' => 'Funnel Lead', 'fields' => [
                self::line('Lead masuk', $f['leads']),
                self::line('Ditindaklanjuti', $f['followed']),
                self::line('Request / survei', $f['requests']),
                self::line('Terpasang', $f['closed']),
                self::line('Konversi lead → pasang', $f['conversion'], SalesPerformance::pct($f['conversion'])),
            ]],
        ]];
    }

    /** Capaian bulan ini (tampil walau belum ada target bulan ini). */
    public function listSummary(Builder $q, User $user): array
    {
        $sales = $this->salesOf($user);
        if (!$sales) {
            return [['label' => 'Status', 'value' => 'Akun belum terhubung ke data Sales', 'type' => 'text', 'tone' => 'warning']];
        }
        $a = SalesPerformance::salesAchievement($sales, now()->format('Y-m'));
        return [
            ['label' => 'Pelanggan baru bulan ini', 'value' => $a['customers'], 'display' => $a['customers'] . ($a['target_customers'] ? ' / ' . $a['target_customers'] : ''), 'type' => 'number'],
            ['label' => 'MRC baru bulan ini', 'value' => $a['mrc'], 'type' => 'money'],
            ['label' => 'Lead bulan ini', 'value' => $a['funnel']['leads'], 'type' => 'number'],
            ['label' => 'Capaian', 'value' => $a['score'], 'display' => $a['score'] !== null ? SalesPerformance::pct($a['score']) : 'Tanpa target', 'type' => 'text', 'tone' => self::tone($a['score'])],
        ];
    }
}

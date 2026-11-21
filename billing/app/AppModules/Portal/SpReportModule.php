<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\ProspectCustomer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Sales → Laporan Terpasang (report): prospek sales ini yang sudah aktif jadi pelanggan
 * (suggested_customer_id terisi, status activated), filter bulan (approved_at), urut approved_at
 * terbaru. Grafik 6 bulan web → bagian "Terpasang 6 Bulan Terakhir" di detail. Hanya baca.
 */
class SpReportModule extends SpRequestsModule
{
    public function key(): string { return 'sp-report'; }
    public function menuRoutes(): array { return ['salesportal.report']; }
    public function title(): string { return 'Laporan Terpasang'; }
    public function icon(): string { return 'fa-chart-line'; }

    public function query(User $user, Request $request): Builder
    {
        $q = $this->base($user, $request)->whereNotNull('prospect_customers.suggested_customer_id')->where('prospect_customers.status', 'activated');
        if ($month = $this->filterValue($request, 'month')) {
            $ts = strtotime($month . '-01');
            if ($ts) $q->whereYear('prospect_customers.approved_at', date('Y', $ts))->whereMonth('prospect_customers.approved_at', date('m', $ts));
        }
        return $q;
    }

    public function defaultSort(): array { return ['approved_at', 'desc']; }
    public function sortable(): array { return ['approved_at' => 'Tanggal Aktif', 'name' => 'Nama']; }

    public function filters(): array
    {
        return [self::readFilter(Field::make('month', 'Bulan')->type('select')->options(fn () => self::monthOptions()))];
    }

    public function row(Model $model): array
    {
        return ['meta' => collect([$model->suggested_customer_id, $model->approved_at ? 'Aktif ' . Field::formatDate($model->approved_at, 'date') : null])->filter()->implode(' · ') ?: null]
            + parent::row($model);
    }

    public function detail(Model $model): array
    {
        $monthly = [];
        for ($i = 5; $i >= 0; $i--) {
            $mo = now()->subMonths($i);
            $n = ProspectCustomer::where('sales_id', $model->sales_id)->whereNotNull('suggested_customer_id')
                ->whereYear('approved_at', $mo->year)->whereMonth('approved_at', $mo->month)->count();
            $monthly[] = self::line($mo->locale('id')->translatedFormat('M Y'), $n);
        }
        return parent::detail($model) + ['sections' => [['title' => 'Terpasang 6 Bulan Terakhir', 'fields' => $monthly]]];
    }
}

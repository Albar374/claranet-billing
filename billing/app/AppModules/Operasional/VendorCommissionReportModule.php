<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Vendor → Laporan Bagi Hasil (VendorController::commissionReport): per vendor, invoice
 * TERBAYAR (paid_at) pada bulan terpilih × persen bagi hasil. Detail = rincian per pelanggan
 * (commissionDetail). Hanya baca.
 */
class VendorCommissionReportModule extends OperasionalModule
{
    public function key(): string { return 'vendor-report-commission'; }
    public function menuRoutes(): array { return ['vendor.report.commission']; }
    public function title(): string { return 'Laporan Bagi Hasil Vendor'; }
    public function icon(): string { return 'fa-percent'; }

    /** [bulan Y-m, awal, akhir] dari filter `month` (default bulan ini) — VendorController::resolveMonth. */
    protected function period(): array
    {
        $month = (string) ($this->filterValue('month') ?? now()->format('Y-m'));
        try {
            $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        } catch (\Throwable) {
            $month = now()->format('Y-m');
            $start = now()->startOfMonth();
        }
        return [$month, $start, $start->copy()->endOfMonth()];
    }

    public function query(User $user, Request $request): Builder
    {
        [, $start, $end] = $this->period();
        $paid = fn (string $agg) => Invoice::query()
            ->join('customers', 'customers.id', '=', 'invoices.customer_id')
            ->where('invoices.status', 'paid')
            ->whereBetween('invoices.paid_at', [$start, $end])
            ->whereColumn('customers.vendor_id', 'vendors.id')
            ->selectRaw($agg);

        return Vendor::select('vendors.*')
            ->selectSub($paid('COALESCE(SUM(invoices.total_amount), 0)'), 'paid_total')
            ->selectSub($paid('COUNT(*)'), 'paid_count')
            ->withCount('customers');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'customers_count' => 'Jumlah pelanggan']; }
    public function searchable(): array { return ['name']; }

    public function filters(): array
    {
        return [
            Field::make('month', 'Periode')->type('select')->options(self::monthOptions())->default(now()->format('Y-m'))
                ->apply(fn () => null),
        ];
    }

    private static function share(Model $m): float
    {
        return round((float) $m->paid_total * (float) $m->profit_share_percent / 100, 2);
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => self::num($model->paid_count) . ' invoice terbayar · ' . self::rupiah($model->paid_total),
            'badge'    => ['label' => self::rupiah(self::share($model)), 'tone' => 'success'],
            'meta'     => self::num($model->customers_count) . ' pelanggan · ' . (float) $model->profit_share_percent . '%',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Vendor'),
            Field::make('customers_count', 'Pelanggan')->type('number'),
            Field::make('paid_count', 'Invoice Terbayar')->type('number'),
            Field::make('paid_total', 'Total Terbayar')->money(),
            Field::make('profit_share_percent', 'Persen')->type('number'),
            Field::make('profit_share', 'Bagi Hasil')->money()->value(fn ($m) => self::share($m)),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('period', 'Periode')->value(fn () => $this->period()[1]->locale('id')->translatedFormat('F Y')),
            ...$this->listFields(),
        ];
    }

    /** Rincian per pelanggan = VendorController::commissionDetailData. */
    public function detail(Model $model): array
    {
        [, $start, $end] = $this->period();
        $percent = (float) $model->profit_share_percent;
        $paid = Invoice::where('status', 'paid')->whereBetween('paid_at', [$start, $end])
            ->whereHas('customer', fn ($c) => $c->where('vendor_id', $model->id))
            ->groupBy('customer_id')->selectRaw('customer_id, SUM(total_amount) as paid_total, COUNT(*) as paid_count')
            ->get()->keyBy('customer_id');
        $customers = Customer::whereIn('id', $paid->keys())->orderBy('name')->get(['id', 'name', 'customer_id']);

        return parent::detail($model) + ['sections' => [
            ['title' => 'Pelanggan Terbayar', 'fields' => $customers->map(function ($c) use ($paid, $percent) {
                $t = (float) $paid[$c->id]->paid_total;
                return self::line($c->name . ' (' . $c->customer_id . ')',
                    $paid[$c->id]->paid_count . ' invoice · ' . self::rupiah($t) . ' · bagi hasil ' . self::rupiah(round($t * $percent / 100, 2)));
            })->values()->all()],
        ]];
    }
}

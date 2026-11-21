<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Vendor → Laporan Bagi Hasil (report): per pelanggan vendor, invoice LUNAS pada bulan terpilih
 * (paid_at) → total bayar × persen bagi hasil vendor. Urut total bayar terbesar. Hanya baca.
 */
class TkVendorReportModule extends TkVendorBase
{
    public function key(): string { return 'tk-vendor-report'; }
    public function menuRoutes(): array { return ['teknisi.vendor.report']; }
    public function title(): string { return 'Laporan Bagi Hasil'; }
    public function icon(): string { return 'fa-chart-pie'; }

    private function month(): array
    {
        $m = (string) (($this->request ? $this->filterValue($this->request, 'month') : null) ?: now()->format('Y-m'));
        try { $start = \Carbon\Carbon::createFromFormat('Y-m', $m)->startOfMonth(); } catch (\Throwable) { $start = now()->startOfMonth(); }
        return [$start, (clone $start)->endOfMonth()];
    }

    private function percent(): float
    {
        return (float) (self::vendorOf($this->user)?->profit_share_percent ?? 0);
    }

    public function query(User $user, Request $request): Builder
    {
        $vendorId = self::vendorOf($user)?->id ?? 0;
        [$from, $to] = $this->month();
        $paid = Invoice::query()->where('status', 'paid')->whereBetween('paid_at', [$from, $to])
            ->groupBy('customer_id')->selectRaw('customer_id, SUM(total_amount) as paid_total, COUNT(*) as paid_count');

        return Customer::with(['package', 'zone'])->where('customers.vendor_id', $vendorId)
            ->joinSub($paid, 'pi', 'pi.customer_id', '=', 'customers.id')
            ->select('customers.*', 'pi.paid_total', 'pi.paid_count')
            ->orderByDesc('pi.paid_total');
    }

    public function searchable(): array { return ['name', 'customer_id']; }
    /** Urutan query (total bayar terbesar) — kolom alias tidak boleh di-qualify engine. */
    public function defaultSort(): array { return []; }
    public function sortable(): array { return []; }

    public function filters(): array
    {
        return [self::readFilter(Field::make('month', 'Bulan')->type('select')->options(fn () => self::monthOptions())->default(now()->format('Y-m')))];
    }

    public function row(Model $model): array
    {
        $share = round((float) $model->paid_total * $this->percent() / 100, 2);
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => collect([$model->customer_id, $model->package?->name])->filter()->implode(' · ') ?: null,
            'badge'    => ['label' => Field::formatMoney($share), 'tone' => 'success'],
            'meta'     => (int) $model->paid_count . ' invoice lunas · ' . Field::formatMoney($model->paid_total),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('customer_id', 'ID Pelanggan'),
            Field::make('name', 'Nama'),
            Field::make('package_name', 'Paket')->value(fn ($m) => $m->package?->name),
            Field::make('zone_name', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('paid_count', 'Invoice Lunas')->type('number'),
            Field::make('paid_total', 'Total Bayar')->money(),
            Field::make('percent', 'Persen Bagi Hasil')->value(fn () => $this->percent())->display(fn ($v) => Field::formatNumber($v) . '%'),
            Field::make('profit_share', 'Bagi Hasil')->money()->value(fn ($m) => round((float) $m->paid_total * $this->percent() / 100, 2)),
        ];
    }
}

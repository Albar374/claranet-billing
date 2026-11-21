<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Field;
use App\AppModules\Keuangan\Support\Opsi;
use App\AppModules\Keuangan\Support\ReportModule;
use App\Http\Controllers\ReportController;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Laporan → Laporan Invoice (ReportController::invoices): ringkasan (data view web) + per zona,
 * lalu rincian invoice periode (query disalin dari controller: period_start dalam rentang, bukan temporarily_off,
 * pelanggan ISP, filter zona & status lunas/belum).
 */
class ReportInvoiceModule extends ReportModule
{
    public const RANGES = ['month' => 'Per Bulan', '3months' => '3 Bulan Terakhir', '6months' => '6 Bulan Terakhir', '1year' => '1 Tahun Terakhir'];

    public function key(): string { return 'report-invoices'; }
    public function menuRoutes(): array { return ['reports.invoices']; }
    public function title(): string { return 'Laporan Invoice'; }
    public function icon(): string { return 'fa-receipt'; }

    public function searchable(): array { return ['title', 'subtitle']; }

    public function filters(): array
    {
        return [
            self::filter('range', 'Rentang')->options(self::RANGES),
            self::filter('month', 'Bulan (default bulan ini)')->options(fn () => Opsi::months(36, 1)),
            self::filter('status', 'Status')->options(['paid' => 'Lunas', 'unpaid' => 'Belum Lunas']),
            self::filter('zone_id', 'Zona')->options(fn () => Zone::safeMode()->orderBy('name')->pluck('name', 'id')->all()),
        ];
    }

    protected function build(User $user, Request $request): array
    {
        $range = in_array($this->f('range'), ['3months', '6months', '1year'], true) ? $this->f('range') : '';
        $ym = Opsi::ym($this->f('month'));
        $zoneId = $this->f('zone_id');
        $status = $this->f('status');
        $d = $this->webData(ReportController::class, 'invoices', [
            'range' => $range, 'year' => $ym[0] ?? null, 'month' => $ym[1] ?? null, 'zone_id' => $zoneId,
        ]);
        $s = $d['summary'] ?? [];
        $p = (string) ($d['periodLabel'] ?? '');

        $rows = [
            self::sum('total', 'Total Invoice', $s['total_amount'] ?? 0, 'Ringkasan', $p, 'info', (int) ($s['total'] ?? 0)),
            self::sum('lunas', 'Lunas', $s['paid_amount'] ?? 0, 'Ringkasan', ($s['paid'] ?? 0) . ' invoice', 'success', (int) ($s['paid'] ?? 0)),
            self::sum('belum', 'Belum Lunas', $s['unpaid_amount'] ?? 0, 'Ringkasan', ($s['unpaid'] ?? 0) . ' invoice', 'warning', (int) ($s['unpaid'] ?? 0)),
        ];
        foreach ($d['chartByZone'] ?? [] as $i => $z) {
            $rows[] = self::sum('zona-' . $i, $z->zone, $z->amount, 'Per Zona', $z->total . ' invoice', 'neutral', (int) $z->total);
        }

        // Rentang tanggal = ReportController::invoices.
        if ($range === '3months')      [$from, $to] = [now()->subMonths(2)->startOfMonth(), now()->endOfMonth()];
        elseif ($range === '6months')  [$from, $to] = [now()->subMonths(5)->startOfMonth(), now()->endOfMonth()];
        elseif ($range === '1year')    [$from, $to] = [now()->subMonths(11)->startOfMonth(), now()->endOfMonth()];
        else {
            $base = Carbon::create($ym[0] ?? now()->year, $ym[1] ?? now()->month, 1);
            [$from, $to] = [$base->copy()->startOfMonth(), $base->copy()->endOfMonth()];
        }
        $sz = safe_zone_ids();
        $q = Invoice::query()
            ->whereBetween('period_start', [$from, $to])
            ->where('invoices.status', '!=', 'temporarily_off')
            ->whereHas('customer', fn ($c) => $c->whereNull('reseller_id')
                ->when($zoneId, fn ($q) => $q->where('zone_id', $zoneId))
                ->when($sz !== null, fn ($q) => $q->whereIn('zone_id', $sz)));
        if ($status === 'paid') $q->where('invoices.status', 'paid');
        elseif ($status === 'unpaid') $q->whereIn('invoices.status', ['unpaid', 'overdue']);

        $cust = '(SELECT c.name FROM customers c WHERE c.id = invoices.customer_id)';
        $zone = '(SELECT z.name FROM customers c JOIN zones z ON z.id = c.zone_id WHERE c.id = invoices.customer_id)';
        $data = $q->toBase()->selectRaw(self::selectCols([
            'id'       => "CONCAT('i', invoices.id)",
            'grp'      => "'invoice'",
            'title'    => 'invoices.invoice_number',
            'subtitle' => "CONCAT_WS(' · ', {$cust}, DATE_FORMAT(invoices.period_start, '%d/%m/%Y'), {$zone})",
            'badge'    => 'invoices.status',
            'amount'   => 'invoices.total_amount',
            'dt'       => 'invoices.period_start',
            'sort_key' => self::DATA_SORT . ' + (4102444800 - UNIX_TIMESTAMP(invoices.period_start))',
            'ref_id'   => 'invoices.id',
            'v1'       => 'invoices.paid_amount',
            't1'       => $cust,
        ]));

        return [$rows, $data];
    }

    public function row(Model $m): array
    {
        $row = parent::row($m);
        if ($m->grp === 'invoice') $row['badge'] = Opsi::badge($m->badge);
        return $row;
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Keterangan'),
            Field::make('t1', 'Pelanggan'),
            Field::make('subtitle', 'Rincian'),
            Field::make('badge', 'Status / Kelompok')->display(fn ($v, $m) => $m?->grp === 'invoice' ? Opsi::statusLabel($v) : ($v ?? '-')),
            Field::make('dt', 'Periode')->type('date'),
            Field::make('amount', 'Total')->type('money'),
            Field::make('v1', 'Dibayar')->type('money'),
            Field::make('cnt', 'Jumlah Invoice')->type('number'),
        ];
    }
}

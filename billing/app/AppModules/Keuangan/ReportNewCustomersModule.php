<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Field;
use App\AppModules\Keuangan\Support\Opsi;
use App\AppModules\Keuangan\Support\ReportModule;
use App\Http\Controllers\ReportController;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Laporan → Laporan Invoice Pelanggan Baru (ReportController::newCustomers): ringkasan + daftar invoice
 * is_new_customer per tahun (opsional bulan) periode, pelanggan ISP.
 */
class ReportNewCustomersModule extends ReportModule
{
    public function key(): string { return 'report-new-customers'; }
    public function menuRoutes(): array { return ['reports.new-customers']; }
    public function title(): string { return 'Laporan Invoice Pelanggan Baru'; }
    public function icon(): string { return 'fa-user-plus'; }

    public function filters(): array
    {
        $years = range(now()->year, now()->year - 6);
        return [
            self::filter('year', 'Tahun (default tahun ini)')->options(array_combine($years, $years)),
            self::filter('month', 'Bulan')->options(Opsi::BULAN),
        ];
    }

    protected function build(User $user, Request $request): array
    {
        $year = (int) ($this->f('year') ?: now()->year);
        $month = $this->f('month') ? (int) $this->f('month') : '';
        $d = $this->webData(ReportController::class, 'newCustomers', ['year' => $year, 'month' => $month === '' ? null : $month]);
        $s = $d['summary'] ?? [];
        $p = ($month !== '' ? Opsi::BULAN[$month] . ' ' : 'Tahun ') . $year;

        $rows = [
            self::sum('total', 'Total Invoice Pelanggan Baru', $s['total_amount'] ?? 0, 'Ringkasan', $p, 'info', (int) ($s['total'] ?? 0)),
            self::sum('lunas', 'Lunas', $s['paid_amount'] ?? 0, 'Ringkasan', ($s['paid'] ?? 0) . ' invoice', 'success', (int) ($s['paid'] ?? 0)),
            self::count('belum', 'Belum Lunas', $s['unpaid'] ?? 0, 'Ringkasan', 'invoice unpaid/overdue', 'warning'),
        ];

        $sz = safe_zone_ids();
        $q = Invoice::query()->where('is_new_customer', true)->whereYear('period_start', $year)
            ->whereHas('customer', fn ($c) => $c->whereNull('reseller_id')->when($sz !== null, fn ($q) => $q->whereIn('zone_id', $sz)));
        if ($month !== '') $q->whereMonth('period_start', $month);

        $cust = '(SELECT c.name FROM customers c WHERE c.id = invoices.customer_id)';
        $pkg = '(SELECT p.name FROM customers c JOIN packages p ON p.id = c.package_id WHERE c.id = invoices.customer_id)';
        $data = $q->toBase()->selectRaw(self::selectCols([
            'id'       => "CONCAT('i', invoices.id)",
            'grp'      => "'invoice'",
            'title'    => "CONCAT_WS(' · ', invoices.invoice_number, {$cust})",
            'subtitle' => "CONCAT_WS(' · ', DATE_FORMAT(invoices.period_start, '%d/%m/%Y'), {$pkg})",
            'badge'    => 'invoices.status',
            'amount'   => 'invoices.total_amount',
            'dt'       => 'invoices.period_start',
            'sort_key' => self::DATA_SORT . ' + (4102444800 - UNIX_TIMESTAMP(invoices.period_start))',
            'ref_id'   => 'invoices.id',
            't1'       => $cust,
            't2'       => $pkg,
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
            Field::make('t2', 'Paket'),
            Field::make('dt', 'Periode')->type('date'),
            Field::make('badge', 'Status / Kelompok')->display(fn ($v, $m) => $m?->grp === 'invoice' ? Opsi::statusLabel($v) : ($v ?? '-')),
            Field::make('amount', 'Total')->type('money'),
            Field::make('cnt', 'Jumlah Invoice')->type('number'),
        ];
    }
}

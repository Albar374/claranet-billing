<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Field;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Laporan → Laporan Invoice Reseller (KemitraanController::invoiceReport). Satu baris per
 * reseller: jumlah & nilai invoice, lunas, belum lunas pada periode (period_start) terpilih, urut
 * nilai lunas terbesar. Detail: rincian + breakdown metode pembayaran. Hanya lihat (grafik tetap di web).
 */
class InvoiceReportModule extends KemitraanModule
{
    public const METHODS = ['cash' => 'Tunai', 'transfer' => 'Transfer Bank', 'doku' => 'DOKU', 'midtrans' => 'Midtrans', 'xendit' => 'Xendit'];

    public function key(): string { return 'kemitraan-invoice-report'; }
    public function menuRoutes(): array { return ['kemitraan.invoice-report']; }
    public function title(): string { return 'Laporan Invoice Reseller'; }
    public function icon(): string { return 'fa-chart-line'; }

    /** Agregat invoice per reseller (subquery berkorelasi, sama dengan perhitungan per reseller di web). */
    public function query(User $user, Request $request): Builder
    {
        [$start, $end] = $this->period();
        $base = fn (?array $statuses) => Invoice::query()
            ->whereHas('customer', fn ($c) => $c->whereColumn('customers.reseller_id', 'resellers.id'))
            ->where('period_start', '>=', $start->toDateString())->where('period_start', '<=', $end->toDateString())
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses));
        $count = fn (?array $s) => $base($s)->selectRaw('COUNT(*)');
        $sum = fn (?array $s) => $base($s)->selectRaw('COALESCE(SUM(total_amount), 0)');
        $unpaid = ['unpaid', 'overdue', 'partial'];

        return Reseller::safeMode()->select('resellers.*')
            ->selectSub($count(null), 'inv_total')->selectSub($sum(null), 'inv_total_amount')
            ->selectSub($count(['paid']), 'inv_paid')->selectSub($sum(['paid']), 'inv_paid_amount')
            ->selectSub($count($unpaid), 'inv_unpaid')->selectSub($sum($unpaid), 'inv_unpaid_amount')
            // Web: urut nilai lunas terbesar (alias subquery — tidak lewat sort engine yang meng-qualify kolom).
            // Non-Developer: urut nama (peringkat nilai lunas = pemasukan mitra).
            ->when($this->seesMitraRevenue(), fn ($q) => $q->orderByDesc('inv_paid_amount'))->orderBy('resellers.name');
    }

    public function searchable(): array { return ['name']; }
    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['name' => 'Nama reseller']; }

    public function filters(): array
    {
        return array_merge($this->periodFilters(), [
            Field::make('reseller_id', 'Reseller')->type('select')->options($this->resellerOptions())
                ->apply(fn ($q, $v) => $q->where('resellers.id', (int) $v)),
        ]);
    }

    private static function pct(Model $m): float
    {
        return (int) $m->inv_total > 0 ? round(((int) $m->inv_paid / (int) $m->inv_total) * 100, 1) : 0;
    }

    public function row(Model $m): array
    {
        $badge = ['label' => Field::formatNumber(self::pct($m)) . '%', 'tone' => self::pct($m) >= 80 ? 'success' : (self::pct($m) >= 50 ? 'warning' : 'danger')];
        if (!$this->seesMitraRevenue()) {
            return [
                'id'       => $m->id,
                'title'    => $m->name,
                'subtitle' => (int) $m->inv_paid . ' lunas dari ' . (int) $m->inv_total . ' invoice · nilai ' . self::HIDDEN_REVENUE,
                'badge'    => $badge,
                'meta'     => (int) $m->inv_unpaid . ' belum lunas',
            ];
        }
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => 'Lunas ' . Field::formatMoney($m->inv_paid_amount) . ' dari ' . Field::formatMoney($m->inv_total_amount),
            'badge'    => ['label' => Field::formatNumber(self::pct($m)) . '%', 'tone' => self::pct($m) >= 80 ? 'success' : (self::pct($m) >= 50 ? 'warning' : 'danger')],
            'meta'     => (int) $m->inv_total . ' invoice · ' . (int) $m->inv_unpaid . ' belum lunas (' . Field::formatMoney($m->inv_unpaid_amount) . ')',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Reseller'),
            Field::make('inv_total', 'Invoice')->type('number'),
            $this->revenueField('inv_total_amount', 'Nilai Invoice'),
            $this->revenueField('inv_paid_amount', 'Lunas'),
            $this->revenueField('inv_unpaid_amount', 'Belum Lunas'),
        ];
    }

    public function detailFields(): array
    {
        [$start, $end] = $this->period();
        return [
            Field::make('name', 'Reseller'),
            Field::make('period', 'Periode')->value(fn () => Field::formatDate($start, 'date') . ' – ' . Field::formatDate($end, 'date')),
            Field::make('inv_total', 'Total Invoice')->type('number'),
            $this->revenueField('inv_total_amount', 'Nilai Invoice'),
            Field::make('inv_paid', 'Invoice Lunas')->type('number'),
            $this->revenueField('inv_paid_amount', 'Nilai Lunas'),
            Field::make('inv_unpaid', 'Invoice Belum Lunas')->type('number'),
            $this->revenueField('inv_unpaid_amount', 'Nilai Belum Lunas'),
            Field::make('paid_pct', 'Persentase Lunas')->value(fn ($m) => self::pct($m))->display(fn ($v) => Field::formatNumber($v) . '%'),
        ];
    }

    /** + breakdown jenis pembayaran (tabel payments di periode, seperti kartu web). */
    public function detail(Model $m): array
    {
        [$start, $end] = $this->period();
        if (!$this->seesMitraRevenue()) {
            // Total pembayaran pelanggan reseller per metode = pemasukan mitra — hanya Developer.
            return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => [[
                'title'  => 'Jenis Pembayaran',
                'fields' => [self::line('Pemasukan mitra hanya dapat dilihat oleh Developer', null, self::HIDDEN_REVENUE)],
            ]]];
        }
        $rows = Payment::query()
            ->whereHas('invoice.customer', fn ($q) => $q->where('reseller_id', $m->id))
            ->where('paid_at', '>=', $start->toDateTimeString())
            ->where('paid_at', '<=', $end->copy()->endOfDay()->toDateTimeString())
            ->selectRaw('COALESCE(method, "lainnya") as method, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('method')->get()->sortByDesc('total');

        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => [[
            'title'  => 'Jenis Pembayaran',
            'fields' => $rows->map(fn ($p) => self::line(
                (self::METHODS[$p->method] ?? ucfirst($p->method ?: 'Lainnya')) . ' · ' . (int) $p->count . ' transaksi',
                (float) $p->total, Field::formatMoney($p->total)))->values()->all(),
        ]]];
    }
}

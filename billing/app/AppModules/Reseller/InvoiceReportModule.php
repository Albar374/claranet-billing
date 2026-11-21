<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\AppModules\Keuangan\Support\Opsi;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Laporan → Laporan Invoice (ResellerPortalController::laporanInvoice). Read-only:
 * invoice pelanggan reseller dengan jatuh tempo di bulan terpilih (default bulan ini), urut jatuh tempo terbaru.
 * Status tampil seperti web: Lunas / Belum Jatuh Tempo / Terlambat. Detail = invoice + ringkasan bulan.
 */
class InvoiceReportModule extends ResellerModule
{
    public const STATE = ['paid' => 'Lunas', 'unpaid' => 'Belum Jatuh Tempo', 'overdue' => 'Terlambat'];

    public function key(): string { return 'reseller-invoice-report'; }
    public function menuRoutes(): array { return ['reseller.laporan.invoice']; }
    public function title(): string { return 'Laporan Invoice'; }
    public function icon(): string { return 'fa-file-invoice'; }

    /** Dasar laporan; detail (route {id}) tidak dibatasi bulan agar invoice bulan mana pun bisa dibuka. */
    private function base(User $user, ?Request $request, ?string $ym = null): Builder
    {
        $rid = $this->rid($user);
        $q = Invoice::with('customer')->whereHas('customer', fn ($c) => $c->where('reseller_id', $rid));
        $isDetail = $ym === null && $request?->route('id') !== null;
        if (!$isDetail) {
            $q->whereBetween('due_date', self::monthRange($ym ?? (string) ($this->filterValue($request, 'month') ?: now()->format('Y-m'))));
        }
        return $q;
    }

    public function query(User $user, Request $request): Builder
    {
        return $this->base($user, $request)->latest('due_date');
    }

    public function searchable(): array { return ['invoice_number', 'customer.name']; }

    public function filters(): array
    {
        $open = ['unpaid', 'overdue', 'partial'];
        return [
            Field::make('month', 'Bulan Jatuh Tempo')->type('select')->options(fn () => self::monthOptions(11))->default(now()->format('Y-m'))->apply(fn () => null),
            Field::make('state', 'Status')->type('select')->options(self::STATE)->apply(fn ($q, $v) => match ($v) {
                'paid'    => $q->where('invoices.status', 'paid'),
                'unpaid'  => $q->whereIn('invoices.status', $open)->where('due_date', '>=', today()),
                'overdue' => $q->whereIn('invoices.status', $open)->where('due_date', '<', today()),
                default   => null,
            }),
        ];
    }

    private static function state(Model $m): string
    {
        if ($m->status === 'paid') return 'paid';
        if (in_array($m->status, ['unpaid', 'overdue', 'partial'], true)) return $m->due_date && $m->due_date->lt(today()) ? 'overdue' : 'unpaid';
        return (string) $m->status;
    }

    public function row(Model $m): array
    {
        $s = self::state($m);
        return [
            'id'       => $m->id,
            'title'    => $m->invoice_number,
            'subtitle' => ($m->customer?->name ?? '-') . ' · JT ' . Field::formatDate($m->due_date, 'date'),
            'badge'    => ['label' => self::STATE[$s] ?? Opsi::statusLabel($s), 'tone' => ['paid' => 'success', 'unpaid' => 'warning', 'overdue' => 'danger'][$s] ?? 'neutral'],
            'meta'     => Field::formatMoney($m->total_amount),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('invoice_number', 'No. Invoice'),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('due_date', 'Jatuh Tempo')->type('date'),
            Field::make('total_amount', 'Total')->money(),
            Field::make('paid_amount', 'Dibayar')->money(),
            Field::make('state', 'Status')->value(fn ($m) => self::STATE[self::state($m)] ?? Opsi::statusLabel($m->status)),
            Field::make('paid_at', 'Tanggal Lunas')->type('datetime'),
        ];
    }

    /** Ringkasan bulan (kartu stats web). */
    public function detail(Model $m): array
    {
        $base = fn () => $this->base($this->user, null, $m->due_date?->format('Y-m') ?? now()->format('Y-m'))->getQuery();
        $open = ['unpaid', 'overdue', 'partial'];
        $sum = fn ($q) => [$q->count(), (float) (clone $q)->sum('total_amount')];
        [$pc, $pa] = $sum($base()->where('status', 'paid'));
        [$uc, $ua] = $sum($base()->whereIn('status', $open)->where('due_date', '>=', today()));
        [$oc, $oa] = $sum($base()->whereIn('status', $open)->where('due_date', '<', today()));
        $period = $m->due_date ? $m->due_date->locale('id')->isoFormat('MMMM YYYY') : '-';
        return [
            'fields'   => $this->resolveFields($this->detailFields(), $m),
            'sections' => [['title' => 'Ringkasan ' . $period, 'fields' => [
                self::line("Lunas ({$pc})", $pa, Field::formatMoney($pa)),
                self::line("Belum Jatuh Tempo ({$uc})", $ua, Field::formatMoney($ua)),
                self::line("Terlambat ({$oc})", $oa, Field::formatMoney($oa)),
            ]]],
        ];
    }
}

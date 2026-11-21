<?php

namespace App\AppModules\Keuangan;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\AppModules\Keuangan\Support\InvoiceActions;
use App\AppModules\Keuangan\Support\Opsi;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Transaksi → Titip Bayar (InvoiceController::titipBayar): invoice yang punya pembayaran titip,
 * aksi Terima Uang (setor) / Batalkan setoran lewat route payments.* web.
 */
class TitipBayarModule extends AppModule
{
    use InvoiceActions;

    public function key(): string { return 'titip-bayar'; }
    public function menuRoutes(): array { return ['invoices.titip-bayar']; }
    public function title(): string { return 'Titip Bayar'; }
    public function icon(): string { return 'fa-hand-holding-dollar'; }

    /** Sama dengan InvoiceController::titipBayarQuery (filter di filters()). */
    public function query(User $user, Request $request): Builder
    {
        $sz = safe_zone_ids();
        return Invoice::with(['customer.reseller', 'customer.zone', 'package', 'payments'])
            ->whereHas('customer', fn ($c) => $c->when($sz !== null, fn ($q) => $q->whereIn('zone_id', $sz)))
            ->whereHas('payments', fn ($p) => $p->where('is_titip', true));
    }

    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function searchable(): array { return ['invoice_number', 'customer.name', 'customer.customer_id', 'payments.titip_by']; }

    public function filters(): array
    {
        return [
            Field::make('settle', 'Status Setoran')->type('select')->options(['unsettled' => 'Belum Disetor', 'settled' => 'Sudah Disetor'])
                ->apply(fn ($q, $v) => $q->whereHas('payments', fn ($p) => $p->where('is_titip', true)
                    ->when($v === 'settled', fn ($w) => $w->whereNotNull('titip_settled_at'), fn ($w) => $w->whereNull('titip_settled_at')))),
            Field::make('owner', 'Pemilik')->type('select')->options(['isp' => 'ISP', 'reseller' => 'Reseller'])
                ->apply(fn ($q, $v) => $q->whereHas('customer', fn ($c) => $v === 'reseller' ? $c->whereNotNull('reseller_id') : $c->whereNull('reseller_id'))),
            Field::make('reseller_id', 'Reseller')->type('select')->options(fn () => Reseller::safeMode()->orderBy('name')->pluck('name', 'id')->all())
                ->apply(fn ($q, $v) => $q->whereHas('customer', fn ($c) => $c->where('reseller_id', (int) $v))),
            // Bulan = tanggal pembayaran titip (paid_at).
            Field::make('month', 'Bulan Titip')->type('select')->options(fn () => $this->months())
                ->apply(function ($q, $v) {
                    if ($ym = Opsi::ym($v)) $q->whereHas('payments', fn ($p) => $p->where('is_titip', true)
                        ->whereYear('paid_at', $ym[0])->whereMonth('paid_at', $ym[1]));
                }),
        ];
    }

    /** Bulan yang punya pembayaran titip (dropdown web). */
    private function months(): array
    {
        return Payment::where('is_titip', true)->whereNotNull('paid_at')
            ->selectRaw("DATE_FORMAT(paid_at, '%Y-%m') as ym")->distinct()->orderByDesc('ym')->pluck('ym')
            ->mapWithKeys(fn ($ym) => [$ym => Opsi::BULAN[(int) substr($ym, 5, 2)] . ' ' . substr($ym, 0, 4)])->all();
    }

    private static function titip(Model $m): ?Payment
    {
        return $m->payments->first(fn ($p) => $p->is_titip);
    }

    public function row(Model $m): array
    {
        $t = self::titip($m);
        $unsettled = $m->unsettled_titip_payment;
        return [
            'id'       => $m->id,
            'title'    => $m->invoice_number,
            'subtitle' => trim(($m->customer?->name ?? '-') . ($t?->titip_by ? ' · dititipkan ' . $t->titip_by : '')
                . ($m->customer?->reseller ? ' · ' . $m->customer->reseller->name : '')),
            'badge'    => $unsettled ? ['label' => 'Belum Disetor', 'tone' => 'warning'] : ['label' => 'Sudah Disetor', 'tone' => 'success'],
            'meta'     => Field::formatMoney($m->payments->where('is_titip', true)->sum('amount'))
                . ($t?->paid_at ? ' · ' . Field::formatDate($t->paid_at, 'date') : ''),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('invoice_number', 'No. Invoice'),
            Field::make('status', 'Status Invoice')->type('select')->options(Opsi::INVOICE_STATUS)->badge(Opsi::STATUS_TONE),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('owner', 'Pemilik')->value(fn ($m) => $m->customer?->reseller?->name ?? 'ISP'),
            Field::make('titip_by', 'Dititipkan oleh')->value(fn ($m) => self::titip($m)?->titip_by),
            Field::make('titip_amount', 'Jumlah Titip')->type('money')->value(fn ($m) => $m->payments->where('is_titip', true)->sum('amount')),
            Field::make('titip_paid_at', 'Tanggal Titip')->type('datetime')->value(fn ($m) => self::titip($m)?->paid_at),
            Field::make('settled_at', 'Disetor')->type('datetime')->value(fn ($m) => $m->settled_titip_payment?->titip_settled_at),
            Field::make('settled_via', 'Disetor via')->value(fn ($m) => $m->settled_titip_payment
                ? trim(($m->settled_titip_payment->titip_settled_method ?? '') . ' ' . ($m->settled_titip_payment->titip_settled_bank_info ?? '')) : null),
            Field::make('total_amount', 'Total Tagihan')->type('money'),
        ];
    }

    public function detail(Model $m): array
    {
        $m->loadMissing(['items', 'payments', 'customer.zone']);
        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => self::invoiceSections($m)];
    }

    public function actions(): array
    {
        return [self::terimaTitipAction(), self::batalkanTitipAction()];
    }
}

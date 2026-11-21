<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Keuangan\Support\InvoiceActions;
use App\AppModules\Keuangan\Support\Opsi;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Tagihan Reseller (KemitraanController::invoices + invoices/show mode kemitraan).
 * Invoice pelanggan reseller, filter reseller/status/periode/zona/metode; tambah lewat
 * kemitraan.invoices.store, ubah invoices.update (kemitraan_mode), aksi bayar/WA/batal sama dengan
 * Invoice Bulanan + aksi global "Generate Invoice Reseller" (kemitraan.invoices.bulk-generate).
 */
class ResellerInvoiceModule extends KemitraanModule
{
    use InvoiceActions;

    public function key(): string { return 'kemitraan-invoices'; }
    public function menuRoutes(): array { return ['kemitraan.invoices']; }
    public function title(): string { return 'Tagihan Reseller'; }
    public function icon(): string { return 'fa-file-invoice'; }

    public function query(User $user, Request $request): Builder
    {
        $sr = safe_reseller_ids();
        $q = Invoice::with(['customer.reseller', 'customer.zone', 'package', 'payments'])
            ->whereHas('customer', fn ($c) => $c->whereNotNull('reseller_id')->when($sr !== null, fn ($w) => $w->whereIn('reseller_id', $sr)));

        if (($search = $this->takeSearch($request)) !== '') {
            $numOnly = preg_replace('/\D/', '', $search);
            $q->where(function ($w) use ($search, $numOnly) {
                $w->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', function ($c) use ($search, $numOnly) {
                      $c->where('name', 'like', "%{$search}%")->orWhere('customer_id', 'like', "%{$search}%");
                      if (strlen($numOnly) >= 5) {
                          foreach (Customer::phoneVariants($numOnly) as $v) {
                              $c->orWhere('whatsapp', 'like', "%{$v}%")->orWhere('phone', 'like', "%{$v}%");
                          }
                      }
                  });
            });
        }

        return $q;
    }

    public function searchable(): array { return ['invoice_number', 'customer.name']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array
    {
        return ['created_at' => 'Terbaru', 'invoice_date' => 'Tanggal invoice', 'due_date' => 'Jatuh tempo', 'total_amount' => 'Total'];
    }

    public function filters(): array
    {
        return [
            Field::make('reseller_id', 'Reseller')->type('select')->options($this->resellerOptions())
                ->apply(fn ($q, $v) => $q->whereHas('customer', fn ($c) => $c->where('reseller_id', (int) $v))),
            Field::make('status', 'Status')->type('select')->options(Opsi::INVOICE_STATUS_FILTER)
                ->apply(fn ($q, $v) => Opsi::applyInvoiceStatus($q, $v)),
            // Web default bulan berjalan; aplikasi memakai default filter yang sama.
            Field::make('period', 'Periode')->type('select')->options(fn () => Opsi::months())->default(now()->format('Y-m'))
                ->apply(function ($q, $v) {
                    if ($ym = Opsi::ym($v)) $q->whereYear('period_start', $ym[0])->whereMonth('period_start', $ym[1]);
                }),
            Field::make('zone_id', 'Zona')->type('select')->options(fn () => Zone::safeMode()->orderBy('name')->pluck('name', 'id')->all())
                ->apply(fn ($q, $v) => $q->whereHas('customer', fn ($c) => $c->where('zone_id', $v))),
            Field::make('payment_method', 'Metode Bayar')->type('select')->options(fn () => $this->paymentMethods())
                ->apply(fn ($q, $v) => $v === '_none'
                    ? $q->where(fn ($w) => $w->whereNull('payment_method')->orWhere('payment_method', ''))
                    : $q->where('payment_method', $v)),
        ];
    }

    /** KemitraanController::kemitraanPaymentMethodOptions. */
    private function paymentMethods(): array
    {
        $vals = Invoice::query()->whereNotNull('payment_method')->where('payment_method', '!=', '')
            ->whereHas('customer', fn ($c) => $c->whereNotNull('reseller_id'))
            ->distinct()->pluck('payment_method')->sort()->values();
        $out = [];
        foreach ($vals as $v) $out[$v] = Opsi::methodLabel($v);
        return $out + ['_none' => 'Belum ada metode'];
    }

    public function row(Model $m): array
    {
        $period = $m->period_start ? $m->period_start->format('d M') . ' - ' . $m->period_end?->format('d M Y') : null;
        return [
            'id'       => $m->id,
            'title'    => $m->invoice_number,
            'subtitle' => trim(($m->customer?->name ?? '-') . ' · ' . ($m->customer?->customer_id ?? '') . ($period ? ' · ' . $period : '')),
            'badge'    => $m->pending_due_date && $m->pending_due_date->gte(today()) && in_array($m->status, ['unpaid', 'overdue', 'partial'], true)
                ? ['label' => 'Dipending', 'tone' => 'info'] : Opsi::badge($m->status),
            'meta'     => collect([$m->customer?->reseller?->name, Field::formatMoney($m->total_amount)])->filter()->implode(' · '),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('invoice_number', 'No. Invoice'),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->customer?->reseller?->name),
            Field::make('period_start', 'Periode')->type('date'),
            Field::make('total_amount', 'Total')->money(),
            Field::make('status', 'Status')->type('select')->options(Opsi::INVOICE_STATUS)->badge(Opsi::STATUS_TONE),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('invoice_number', 'No. Invoice'),
            Field::make('status', 'Status')->type('select')->options(Opsi::INVOICE_STATUS)->badge(Opsi::STATUS_TONE),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->customer?->reseller?->name),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package?->name),
            Field::make('period', 'Periode')->value(fn ($m) => $m->period_start
                ? $m->period_start->format('d M Y') . ' - ' . $m->period_end?->format('d M Y') : null),
            Field::make('invoice_date', 'Tanggal Invoice')->type('date'),
            Field::make('due_date', 'Jatuh Tempo')->type('date'),
            Field::make('pending_due_date', 'Dipending Hingga')->type('date'),
            Field::make('total_amount', 'Total Tagihan')->money(),
            Field::make('paid_amount', 'Sudah Dibayar')->money(),
            Field::make('remaining', 'Sisa Tagihan')->money()->value(fn ($m) => (float) $m->total_amount - (float) $m->paid_amount),
            Field::make('payment_method', 'Metode Bayar')->display(fn ($v) => Opsi::methodLabel($v)),
            Field::make('paid_at', 'Tanggal Lunas')->type('datetime'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    public function detail(Model $m): array
    {
        $m->loadMissing(['items', 'payments.receivedBy', 'customer.zone']);
        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => self::invoiceSections($m)];
    }

    /** Form invoices/create (mode kemitraan) & modal edit invoices/show. */
    public function formFields(): array
    {
        return [
            Field::make('customer_id', 'Pelanggan Reseller')->type('select')->remote()->required()->on('create')
                ->help('Cari nama / ID pelanggan reseller aktif'),
            Field::make('invoice_number', 'No. Invoice')->required()->max(50)->on('edit'),
            Field::make('invoice_date', 'Tanggal Invoice')->type('date')->required()->on('edit'),
            Field::make('period_start', 'Periode Mulai')->type('date')->required()->default(now()->startOfMonth()->toDateString()),
            Field::make('period_end', 'Periode Selesai')->type('date')->required()->default(now()->endOfMonth()->toDateString()),
            Field::make('due_date', 'Jatuh Tempo')->type('date')->required()->default(now()->startOfMonth()->addDays(9)->toDateString()),
            Field::make('discount_amount', 'Diskon')->money()->min(0)->default(0),
            Field::make('status', 'Status')->type('select')->required()->on('edit')
                ->options(['unpaid' => 'Unpaid', 'partial' => 'Partial', 'overdue' => 'Overdue', 'cancelled' => 'Cancelled']),
            Field::make('use_admin_fee', 'Biaya Admin')->type('toggle')->default(false)->value(fn ($m) => (float) $m->admin_fee > 0),
            Field::make('is_new_customer', 'Invoice Pemasangan Baru')->type('toggle')->default(false)->on('create'),
            Field::make('send_wa', 'Kirim Notifikasi WA')->type('toggle')->default(true)->on('create'),
            Field::make('notes', 'Catatan')->type('textarea'),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'kemitraan.invoices.store',
            'update'  => 'invoices.update',
            'destroy' => 'invoices.destroy',
            'show'    => 'kemitraan.invoices.show',
        ];
    }

    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        return $mode === 'edit' ? ['kemitraan_mode' => '1'] : [];
    }

    public function allows(string $ability, Model $m): bool
    {
        return match ($ability) {
            'edit'   => !in_array($m->status, ['paid', 'cancelled'], true),
            'delete' => $m->status !== 'paid',
            default  => true,
        };
    }

    public function actions(): array
    {
        return [
            self::payAction(),
            self::sendWaAction(),
            self::pendingDueAction('invoices.set-pending-due'),
            self::terimaTitipAction(),
            self::batalkanTitipAction(),
            self::cancelPaymentAction(),
            Action::make('cancel', 'Batalkan Invoice')->route('invoices.bulk-action')->icon('fa-ban')->tone('danger')
                ->visible(fn ($m) => $m && !in_array($m->status, ['paid', 'cancelled'], true))
                ->params(fn () => [])
                ->input(fn ($m) => ['ids' => [$m->id], 'action' => 'cancel'])
                ->confirm('Batalkan invoice ini?'),
            // Modal "Generate Invoice" di halaman Tagihan Reseller.
            Action::make('bulk-generate', 'Generate Invoice Reseller')->route('kemitraan.invoices.bulk-generate')->icon('fa-wand-magic-sparkles')->global()
                ->fields([
                    Field::make('month', 'Bulan')->type('select')->required()->options(fn () => Opsi::months(2, 1))->default(now()->format('Y-m')),
                    Field::make('reseller_id', 'Reseller')->type('select')->options($this->resellerOptions())->help('Kosong = semua reseller'),
                    Field::make('invoice_date', 'Tanggal Invoice')->type('date'),
                    Field::make('send_wa', 'Kirim Notifikasi WA')->type('toggle')->default(true),
                ])
                ->confirm('Buat invoice bulanan untuk pelanggan reseller pada bulan terpilih?'),
        ];
    }

    public function options(string $field, string $q): array
    {
        return $field === 'customer_id' ? Opsi::customers($q, true) : [];
    }
}

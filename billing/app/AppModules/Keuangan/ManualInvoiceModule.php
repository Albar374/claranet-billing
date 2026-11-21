<?php

namespace App\AppModules\Keuangan;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\AppModules\Keuangan\Support\InvoiceActions;
use App\AppModules\Keuangan\Support\Opsi;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Invoice → Invoice Manual (ManualInvoiceController): pemasangan baru, aktivasi ulang, lainnya.
 * Form tambah native memakai SATU baris item (items[0][...]); invoice multi-item tetap lewat web.
 */
class ManualInvoiceModule extends AppModule
{
    use InvoiceActions;

    public function key(): string { return 'invoices-manual'; }
    public function menuRoutes(): array { return ['invoices.manual.index']; }
    public function title(): string { return 'Invoice Manual'; }
    public function icon(): string { return 'fa-file-invoice'; }

    /** Sama dengan ManualInvoiceController::index. */
    public function query(User $user, Request $request): Builder
    {
        return Invoice::with(['customer.zone', 'items', 'payments'])->where('is_manual', true);
    }

    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Terbaru', 'invoice_date' => 'Tanggal invoice', 'total_amount' => 'Total']; }
    public function searchable(): array { return ['invoice_number', 'customer.name', 'customer.customer_id']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')
                ->options(collect(Opsi::INVOICE_STATUS)->except('pending_due')->all())
                ->apply(fn ($q, $v) => $q->where('invoices.status', $v)),
            Field::make('type', 'Jenis')->type('select')->options(Opsi::MANUAL_TYPES)
                ->apply(fn ($q, $v) => $q->where('manual_type', $v)),
            // Invoice manual tidak punya period_start → web memfilter bulan pada invoice_date.
            Field::make('period', 'Bulan')->type('select')->options(fn () => Opsi::months())->default(now()->format('Y-m'))
                ->apply(function ($q, $v) {
                    if ($ym = Opsi::ym($v)) $q->whereYear('invoice_date', $ym[0])->whereMonth('invoice_date', $ym[1]);
                }),
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->invoice_number,
            'subtitle' => trim(($m->customer?->name ?? '-') . ' · ' . (Opsi::MANUAL_TYPES[$m->manual_type] ?? 'Manual')
                . ' · ' . ($m->invoice_date?->format('d M Y') ?? '')),
            'badge'    => Opsi::badge($m->status),
            'meta'     => Field::formatMoney($m->total_amount),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('invoice_number', 'No. Invoice'),
            Field::make('status', 'Status')->type('select')->options(Opsi::INVOICE_STATUS)->badge(Opsi::STATUS_TONE),
            Field::make('manual_type', 'Jenis')->type('select')->options(Opsi::MANUAL_TYPES),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('invoice_date', 'Tanggal Invoice')->type('date'),
            Field::make('due_date', 'Jatuh Tempo')->type('date'),
            Field::make('due_at', 'Batas Bayar')->type('datetime'),
            Field::make('pending_due_date', 'Dipending Hingga')->type('date'),
            Field::make('billing_month', 'Bulan Tagihan')->value(fn ($m) => $m->period_start ? Opsi::monthLabel($m->period_start) : null),
            Field::make('total_amount', 'Total Tagihan')->type('money'),
            Field::make('paid_amount', 'Sudah Dibayar')->type('money'),
            Field::make('remaining', 'Sisa Tagihan')->type('money')->value(fn ($m) => (float) $m->total_amount - (float) $m->paid_amount),
            Field::make('gateway_payment_url', 'Link Pembayaran DOKU')->type('url'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    public function detail(Model $m): array
    {
        $m->loadMissing(['items', 'payments.receivedBy', 'customer.zone']);
        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => self::invoiceSections($m)];
    }

    /**
     * Create = invoices/manual-create (customer_id, invoice_date, due_date, manual_type, items[], tax_enabled,
     * admin_fee_enabled, send_wa, notes). Edit = modal edit manual-show (invoice_date, due_date, manual_type,
     * billing_month, status (hidden = status saat ini), notes, admin_fee_enabled).
     */
    public function formFields(): array
    {
        return [
            Field::make('customer_id', 'Pelanggan')->type('select')->remote()->required()->on('create'),
            Field::make('invoice_date', 'Tanggal Invoice')->type('date')->required()->default(now()->toDateString()),
            Field::make('due_date', 'Jatuh Tempo')->type('date')->required()->default(now()->toDateString()),
            Field::make('manual_type', 'Jenis Invoice')->type('select')->required()->options(Opsi::MANUAL_TYPES)->default('pemasangan_baru'),
            Field::make('item_description', 'Deskripsi Item')->input('items.0.description')->required()->max(255)->on('create')
                ->placeholder('cth: Biaya Pemasangan'),
            Field::make('item_quantity', 'Jumlah')->type('number')->input('items.0.quantity')->required()->min(0.01)->default(1)->on('create'),
            Field::make('item_unit_price', 'Harga Satuan')->type('money')->input('items.0.unit_price')->required()->min(0)->on('create'),
            Field::make('billing_month', 'Bulan Tagihan')->type('select')->on('edit')->options(fn () => Opsi::months(24, 3))
                ->value(fn ($m) => $m->period_start?->format('Y-m'))->help('Kosong = tanpa periode'),
            Field::make('status', 'Status')->type('select')->required()->on('edit')
                ->options(['unpaid' => 'Unpaid', 'partial' => 'Partial', 'overdue' => 'Overdue', 'cancelled' => 'Cancelled']),
            Field::make('tax_enabled', 'Kenakan PPN')->type('toggle')->default(false)->on('create'),
            Field::make('admin_fee_enabled', 'Biaya Admin')->type('toggle')->default(false)->value(fn ($m) => (float) $m->admin_fee > 0)
                ->help('Rp ' . number_format((int) setting('admin_fee', 5000), 0, ',', '.')),
            Field::make('send_wa', 'Kirim Notifikasi WA')->type('toggle')->default(false)->on('create'),
            Field::make('notes', 'Catatan')->type('textarea')->max(1000),
        ];
    }

    /** items.0.* → items[0][...] seperti baris item form web. */
    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        return Arr::undot(parent::toWebInput($data, $mode, $model));
    }

    public function routes(): array
    {
        return [
            'store'   => 'invoices.manual.store',
            'update'  => 'invoices.manual.update',
            'destroy' => 'invoices.manual.destroy',
            'show'    => 'invoices.manual.show',
        ];
    }

    /** Edit seperti tombol web (belum lunas/batal); hapus ditolak bila sudah ada pembayaran. */
    public function allows(string $ability, Model $m): bool
    {
        return match ($ability) {
            'edit'   => !in_array($m->status, ['paid', 'cancelled'], true),
            'delete' => (float) $m->paid_amount <= 0,
            default  => true,
        };
    }

    public function actions(): array
    {
        return [
            self::payAction(false),
            self::sendWaAction(),
            self::payDokuAction('invoices.manual.pay-doku'),
            self::pendingDueAction('invoices.manual.set-pending-due'),
            self::terimaTitipAction(),
            self::batalkanTitipAction(),
            self::cancelPaymentAction(),
        ];
    }

    public function options(string $field, string $q): array
    {
        // Form manual web memakai pencarian pelanggan yang sama (ISP).
        return $field === 'customer_id' ? Opsi::customers($q) : [];
    }
}

<?php

namespace App\AppModules\Reseller;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Keuangan\Support\InvoiceActions;
use App\AppModules\Keuangan\Support\Opsi;
use App\Models\CustomerChangeRequest;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Tagihan (ResellerPortalController::invoices/invoiceShow). Invoice pelanggan milik
 * reseller; cari no. invoice / nama / ID pelanggan, filter status, bulan, tahun, zona.
 * Aksi: tandai lunas (manual), kirim WA tagihan/konfirmasi, ajukan pending jatuh tempo (approval admin).
 * Bayar DOKU (payment gateway eksternal) & cetak/PDF tetap di web.
 */
class InvoiceModule extends ResellerModule
{
    use InvoiceActions;

    public const STATUS = ['unpaid' => 'Unpaid', 'partial' => 'Partial', 'paid' => 'Paid', 'overdue' => 'Overdue', 'cancelled' => 'Cancelled', 'temporarily_off' => 'Temporarily Off'];

    public function key(): string { return 'reseller-invoices'; }
    public function menuRoutes(): array { return ['reseller.invoices']; }
    public function title(): string { return 'Tagihan'; }
    public function icon(): string { return 'fa-file-invoice'; }

    public function query(User $user, Request $request): Builder
    {
        $rid = $this->rid($user);
        $q = Invoice::with(['customer', 'package'])->whereHas('customer', fn ($c) => $c->where('reseller_id', $rid));
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('invoice_number', 'like', "%{$s}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$s}%")->orWhere('customer_id', 'like', "%{$s}%")));
        }
        return $q->latest();
    }

    public function searchable(): array { return ['invoice_number']; }

    public function filters(): array
    {
        $years = range(max((int) now()->year - 4, 2020), (int) now()->year);
        return [
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->apply(fn ($q, $v) => $q->where('invoices.status', $v)),
            Field::make('month', 'Bulan')->type('select')->options(Opsi::BULAN)->apply(fn ($q, $v) => $q->whereMonth('invoice_date', (int) $v)),
            Field::make('year', 'Tahun')->type('select')->options(array_combine($years, $years))->apply(fn ($q, $v) => $q->whereYear('invoice_date', (int) $v)),
            Field::make('zone_id', 'Zona')->type('select')->options(fn () => Zone::where('reseller_id', $this->rid())->orderBy('name')->pluck('name', 'id')->all())
                ->apply(fn ($q, $v) => $q->whereHas('customer', fn ($c) => $c->where('zone_id', (int) $v))),
        ];
    }

    /** Id invoice yang sedang diajukan pending ke admin (badge web). */
    private ?array $pendingIds = null;

    private function pendingRequestIds(): array
    {
        $rid = $this->rid();
        return $this->pendingIds ??= array_flip(CustomerChangeRequest::where('reseller_id', $rid)->where('request_type', 'invoice_set_pending')
            ->where('status', 'pending')->get()->pluck('new_data.invoice_id')->filter()->map(fn ($id) => (int) $id)->all());
    }

    public function row(Model $m): array
    {
        $pendingDue = $m->pending_due_date && $m->pending_due_date->gte(today()) && in_array($m->status, ['unpaid', 'overdue', 'partial'], true);
        return [
            'id'       => $m->id,
            'title'    => $m->invoice_number,
            'subtitle' => trim(($m->customer?->name ?? '-') . ' · ' . ($m->customer?->customer_id ?? '')),
            'badge'    => $pendingDue ? ['label' => 'Dipending', 'tone' => 'info'] : Opsi::badge($m->status),
            'meta'     => Field::formatMoney($m->total_amount) . ' · JT ' . ($m->due_date ? Field::formatDate($m->due_date, 'date') : '-')
                . (isset($this->pendingRequestIds()[$m->id]) ? ' · Menunggu approval pending' : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('invoice_number', 'No. Invoice'),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('total_amount', 'Total')->money(),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(Opsi::STATUS_TONE),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('invoice_number', 'No. Invoice'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(Opsi::STATUS_TONE),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package?->name),
            Field::make('period', 'Periode')->value(fn ($m) => $m->period_start ? $m->period_start->format('d M Y') . ' - ' . $m->period_end?->format('d M Y') : null),
            Field::make('invoice_date', 'Tanggal Invoice')->type('date'),
            Field::make('due_date', 'Jatuh Tempo')->type('date'),
            Field::make('pending_due_date', 'Dipending Hingga')->type('date'),
            Field::make('total_amount', 'Total Tagihan')->money(),
            Field::make('paid_amount', 'Sudah Dibayar')->money(),
            Field::make('payment_method', 'Metode Bayar')->display(fn ($v) => Opsi::methodLabel($v)),
            Field::make('paid_at', 'Tanggal Lunas')->type('datetime'),
            Field::make('gateway_payment_url', 'Link Pembayaran')->type('url'),
            Field::make('wa_notified_at', 'WA Terkirim')->type('datetime'),
        ];
    }

    public function detail(Model $m): array
    {
        $m->loadMissing(['items', 'payments.receivedBy', 'customer.zone']);
        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => self::invoiceSections($m)];
    }

    public function actions(): array
    {
        $open = fn ($m) => $m && in_array($m->status, ['unpaid', 'partial', 'overdue'], true);
        return [
            Action::make('mark-paid', 'Tandai Lunas')->route('reseller.invoices.mark-paid')->icon('fa-check')->tone('success')
                ->visible(fn ($m) => $open($m) && (float) $m->total_amount - (float) $m->paid_amount > 0)
                ->confirm('Tandai invoice ini lunas (konfirmasi manual)?'),
            Action::make('send-wa', 'Kirim WA')->route('reseller.invoices.send-wa')->icon('fa-brands fa-whatsapp')->tone('neutral')
                ->visible(fn ($m) => $m && $m->status !== 'cancelled' && $m->customer?->whatsapp)
                ->labelUsing(fn ($m) => $m->status === 'paid' ? 'Kirim Konfirmasi Bayar (WA)' : 'Kirim Tagihan (WA)')
                ->confirm('Kirim notifikasi WhatsApp ke pelanggan?'),
            // Modal pending invoice: pending_due_date (bulan yang sama dengan jatuh tempo) + catatan → request admin.
            Action::make('set-pending-due', 'Ajukan Pending Jatuh Tempo')->route('reseller.invoices.set-pending-due')->icon('fa-clock')->tone('warning')
                ->visible(fn ($m) => $open($m) && !isset($this->pendingRequestIds()[$m->id]))
                ->fields([
                    Field::make('pending_due_date', 'Pending Hingga')->type('date')->required()->help('Setelah hari ini, di bulan yang sama dengan jatuh tempo'),
                    Field::make('notes', 'Catatan')->type('textarea')->max(500),
                ]),
        ];
    }
}

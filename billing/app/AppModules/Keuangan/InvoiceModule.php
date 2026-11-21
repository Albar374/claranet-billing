<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\AppModules\Keuangan\Support\InvoiceActions;
use App\AppModules\Keuangan\Support\Opsi;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Invoice → Invoice Bulanan (InvoiceController). Daftar + filter status/periode/zona/metode,
 * detail (pelanggan, item, ringkasan, riwayat bayar), buat/ubah/hapus, dan aksi: catat pembayaran,
 * kirim WA, batalkan pembayaran, pending jatuh tempo, temporarily off, batalkan invoice, DOKU, titip.
 */
class InvoiceModule extends AppModule
{
    use InvoiceActions;

    public function key(): string { return 'invoices'; }
    public function menuRoutes(): array { return ['invoices.index']; }
    public function title(): string { return 'Invoice Bulanan'; }
    public function icon(): string { return 'fa-receipt'; }

    /** Sama dengan InvoiceController::index — pelanggan ISP (tanpa reseller), bukan invoice manual. */
    public function query(User $user, Request $request): Builder
    {
        $sz = safe_zone_ids();
        return Invoice::with(['customer.zone', 'package', 'payments'])
            ->whereHas('customer', fn ($c) => $c->whereNull('reseller_id')
                ->when($sz !== null, fn ($q) => $q->whereIn('zone_id', $sz)))
            ->where('is_manual', false);
    }

    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array
    {
        return ['created_at' => 'Terbaru', 'invoice_date' => 'Tanggal invoice', 'due_date' => 'Jatuh tempo', 'total_amount' => 'Total'];
    }
    /** No. invoice, nama / ID / WA / HP pelanggan (web juga mencocokkan varian 08/628). */
    public function searchable(): array
    {
        return ['invoice_number', 'customer.name', 'customer.customer_id', 'customer.whatsapp', 'customer.phone'];
    }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(Opsi::INVOICE_STATUS_FILTER)
                ->apply(fn ($q, $v) => Opsi::applyInvoiceStatus($q, $v)),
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

    /** InvoiceController::availablePaymentMethods(false) + "Belum ada metode". */
    private function paymentMethods(): array
    {
        $vals = Invoice::query()->whereNotNull('payment_method')->where('payment_method', '!=', '')
            ->whereHas('customer', fn ($c) => $c->whereNull('reseller_id'))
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
            'title'    => $m->invoice_number . ($m->is_new_customer ? ' · Pelanggan Baru' : ''),
            'subtitle' => trim(($m->customer?->name ?? '-') . ' · ' . ($m->customer?->customer_id ?? '') . ($period ? ' · ' . $period : '')),
            'badge'    => $m->pending_due_date && $m->pending_due_date->gte(today()) && in_array($m->status, ['unpaid', 'overdue', 'partial'], true)
                ? ['label' => 'Dipending', 'tone' => 'info'] : Opsi::badge($m->status),
            'meta'     => Field::formatMoney($m->total_amount) . ((float) $m->paid_amount > 0 && $m->status !== 'paid' ? ' · dibayar ' . Field::formatMoney($m->paid_amount) : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('invoice_number', 'No. Invoice'),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('period_start', 'Periode')->type('date'),
            Field::make('total_amount', 'Total')->type('money'),
            Field::make('status', 'Status')->type('select')->options(Opsi::INVOICE_STATUS)->badge(Opsi::STATUS_TONE),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('invoice_number', 'No. Invoice'),
            Field::make('status', 'Status')->type('select')->options(Opsi::INVOICE_STATUS)->badge(Opsi::STATUS_TONE),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package?->name),
            Field::make('period', 'Periode')->value(fn ($m) => $m->period_start
                ? $m->period_start->format('d M Y') . ' - ' . $m->period_end?->format('d M Y') : null),
            Field::make('invoice_date', 'Tanggal Invoice')->type('date'),
            Field::make('due_date', 'Jatuh Tempo')->type('date'),
            Field::make('pending_due_date', 'Dipending Hingga')->type('date'),
            Field::make('total_amount', 'Total Tagihan')->type('money'),
            Field::make('paid_amount', 'Sudah Dibayar')->type('money'),
            Field::make('remaining', 'Sisa Tagihan')->type('money')->value(fn ($m) => (float) $m->total_amount - (float) $m->paid_amount),
            Field::make('payment_method', 'Metode Bayar')->display(fn ($v) => Opsi::methodLabel($v)),
            Field::make('paid_at', 'Tanggal Lunas')->type('datetime'),
            Field::make('wa_notified_at', 'WA Terkirim')->type('datetime'),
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
     * Form web: create = invoices/create (customer_id, period_start, period_end, due_date, discount_amount,
     * notes, is_new_customer, use_admin_fee, send_wa); edit = modal edit di invoices/show
     * (invoice_number, invoice_date, due_date, period_start, period_end, discount_amount, status, use_admin_fee, notes, mark_new_install).
     */
    public function formFields(): array
    {
        return [
            Field::make('customer_id', 'Pelanggan')->type('select')->remote()->required()->on('create')
                ->help('Cari nama / ID pelanggan aktif'),
            Field::make('invoice_number', 'No. Invoice')->required()->max(50)->on('edit')
                ->help('Harus unik di Perusahaan A & B'),
            Field::make('invoice_date', 'Tanggal Invoice')->type('date')->required()->on('edit'),
            Field::make('period_start', 'Periode Mulai')->type('date')->required()->default(now()->startOfMonth()->toDateString()),
            Field::make('period_end', 'Periode Selesai')->type('date')->required()->default(now()->endOfMonth()->toDateString()),
            Field::make('due_date', 'Jatuh Tempo')->type('date')->required()->default(now()->startOfMonth()->addDays(9)->toDateString()),
            Field::make('discount_amount', 'Diskon')->type('money')->min(0)->default(0),
            Field::make('status', 'Status')->type('select')->required()->on('edit')
                ->options(['unpaid' => 'Unpaid', 'partial' => 'Partial', 'overdue' => 'Overdue', 'cancelled' => 'Cancelled']),
            Field::make('use_admin_fee', 'Biaya Admin')->type('toggle')->default(false)->value(fn ($m) => (float) $m->admin_fee > 0)
                ->help('Rp ' . number_format((int) setting('admin_fee', 5000), 0, ',', '.')),
            Field::make('is_new_customer', 'Invoice Pemasangan Baru')->type('toggle')->default(false)->on('create')
                ->help('Jatuh tempo dalam hitungan jam & masuk Invoice Manual'),
            Field::make('send_wa', 'Kirim Notifikasi WA')->type('toggle')->default(true)->on('create'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('mark_new_install', 'Tandai Pemasangan Baru')->type('toggle')->default(false)->on('edit')->value(fn () => false)
                ->help('Pindahkan ke Invoice Manual sebagai invoice pemasangan baru'),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'invoices.store',
            'update'  => 'invoices.update',
            'destroy' => 'invoices.destroy',
            'show'    => 'invoices.show',
        ];
    }

    /** Edit hanya invoice belum lunas/batal (tombol Edit web); hapus ditolak bila lunas. */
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
            self::payDokuAction('invoices.pay-doku'),
            self::pendingDueAction('invoices.set-pending-due'),
            Action::make('edit-dates', 'Edit Tanggal')->route('invoices.update-dates')->method('PUT')->icon('fa-calendar-day')->tone('warning')
                ->visible(fn ($m) => $m?->status === 'paid')
                ->fields([
                    Field::make('period_start', 'Periode Mulai')->type('date')->help('Kosongkan = tetap'),
                    Field::make('period_end', 'Periode Selesai')->type('date')->help('Kosongkan = tetap'),
                    Field::make('invoice_date', 'Tanggal Invoice')->type('date')->help('Kosongkan = tetap'),
                    Field::make('due_date', 'Jatuh Tempo')->type('date')->help('Kosongkan = tetap'),
                    Field::make('mark_new_install', 'Tandai Pemasangan Baru')->type('toggle')->default(false),
                ])
                // Modal web selalu mengirim keempat tanggal (terisi nilai saat ini).
                ->input(function ($m, array $data) {
                    $in = [];
                    foreach (['period_start', 'period_end', 'invoice_date', 'due_date'] as $k) {
                        if (empty($data[$k])) $in[$k] = $m->{$k}?->format('Y-m-d');
                    }
                    return $in;
                })
                ->confirm('Tarif prorate ikut disesuaikan menurut tanggal periode mulai. Lanjutkan?'),
            Action::make('temporarily-off', 'Temporarily Off')->route('invoices.set-temporarily-off')->icon('fa-power-off')->tone('neutral')
                ->visible(fn ($m) => $m && !in_array($m->status, ['temporarily_off', 'paid'], true))
                ->confirm('Tandai invoice ini Temporarily Off?'),
            Action::make('unset-temporarily-off', 'Aktifkan Kembali')->route('invoices.unset-temporarily-off')->icon('fa-play')->tone('primary')
                ->visible(fn ($m) => $m?->status === 'temporarily_off')
                ->confirm('Aktifkan kembali invoice ini (status unpaid)?'),
            self::terimaTitipAction(),
            self::batalkanTitipAction(),
            self::cancelPaymentAction(),
            // Web: aksi massal "Batalkan" (ids[] + action=cancel) — hanya invoice yang belum lunas.
            Action::make('cancel', 'Batalkan Invoice')->route('invoices.bulk-action')->icon('fa-ban')->tone('danger')
                ->visible(fn ($m) => $m && !in_array($m->status, ['paid', 'cancelled'], true))
                ->params(fn () => [])
                ->input(fn ($m) => ['ids' => [$m->id], 'action' => 'cancel'])
                ->confirm('Batalkan invoice ini?'),
        ];
    }

    public function options(string $field, string $q): array
    {
        return $field === 'customer_id' ? Opsi::customers($q) : [];
    }
}

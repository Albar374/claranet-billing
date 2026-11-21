<?php

namespace App\AppModules\Keuangan\Support;

use App\AppModules\Action;
use App\AppModules\Field;
use Illuminate\Database\Eloquent\Model;

/**
 * Aksi invoice bersama (Invoice Bulanan, Invoice Manual, Titip Bayar) — semua diteruskan ke route web
 * yang sama dengan tombol/modal di invoices/show & manual-show (nama input persis form web).
 */
trait InvoiceActions
{
    protected static function payable(?Model $m): bool
    {
        return $m && in_array($m->status, ['unpaid', 'partial', 'overdue'], true);
    }

    /**
     * Modal "Catat Pembayaran" (invoices.pay): method (+bank_account_info dari pilihan rekening),
     * amount (kosong = sisa tagihan seperti nilai awal form web), apply_admin_fee, paid_at, is_titip, titip_by, notes.
     * $withAdminFee=false untuk Invoice Manual: form web manual tidak mengirim apply_admin_fee.
     */
    protected static function payAction(bool $withAdminFee = true): Action
    {
        $fields = [
            Field::make('method', 'Metode Pembayaran')->type('select')->required()->options(fn () => Opsi::payMethodOptions())->default('cash'),
            Field::make('amount', 'Jumlah Bayar')->type('money')->min(1)->help('Kosongkan = sisa tagihan'),
        ];
        if ($withAdminFee) {
            $fields[] = Field::make('apply_admin_fee', 'Biaya Admin')->type('toggle')
                ->help('Matikan untuk membebaskan biaya admin invoice ini');
        }
        $fields[] = Field::make('paid_at', 'Tanggal Bayar')->type('datetime')->help('Kosongkan = sekarang');
        $fields[] = Field::make('is_titip', 'Titip Bayar')->type('toggle')->default(false);
        $fields[] = Field::make('titip_by', 'Dititipkan oleh')->max(150)->showIf('is_titip', '=', true);
        $fields[] = Field::make('notes', 'Catatan')->placeholder('Opsional');

        return Action::make('pay', 'Catat Pembayaran')->route('invoices.pay')->icon('fa-money-bill-wave')->tone('success')
            ->visible(fn ($m) => self::payable($m))
            ->fields($fields)
            ->confirm('Pastikan detail pembayaran sudah benar sebelum menyimpan.')
            ->input(function ($m, array $data) use ($withAdminFee) {
                [$method, $bank] = Opsi::payMethodInput($data['method'] ?? 'cash');
                $in = ['method' => $method, 'bank_account_info' => $bank];
                if (!isset($data['amount']) || $data['amount'] === '' || $data['amount'] === null) {
                    $in['amount'] = (float) $m->total_amount - (float) $m->paid_amount;
                }
                // Checkbox web tercentang bila invoice punya biaya admin.
                if ($withAdminFee && !array_key_exists('apply_admin_fee', $data)) {
                    $in['apply_admin_fee'] = (float) $m->admin_fee > 0 ? '1' : '0';
                }
                if (!filter_var($data['is_titip'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $in['is_titip'] = '0';
                    $in['titip_by'] = '';
                }
                return $in;
            });
    }

    protected static function sendWaAction(): Action
    {
        return Action::make('send-wa', 'Kirim WA')->route('invoices.send-wa')->icon('fa-whatsapp')->tone('success')
            ->visible(fn ($m) => (bool) $m?->customer?->whatsapp)
            ->labelUsing(fn ($m) => in_array($m->status, ['paid', 'verified'], true) ? 'Kirim Konfirmasi WA' : 'Kirim Tagihan WA')
            ->confirm('Kirim notifikasi WhatsApp invoice ini ke pelanggan?');
    }

    protected static function cancelPaymentAction(): Action
    {
        return Action::make('cancel-payment', 'Batalkan Pembayaran')->route('invoices.cancel-payment')->icon('fa-rotate-left')->tone('danger')
            ->visible(fn ($m) => $m && $m->customer && $m->payments->isNotEmpty())
            ->fields([Field::make('reason', 'Alasan pembatalan')->type('textarea')->max(500)->placeholder('mis. dana transfer batal / salah input')])
            ->confirm('Hapus seluruh pembayaran invoice ini, kembalikan status ke belum dibayar, kembalikan poin loyalti, dan isolir ulang bila masih menunggak?');
    }

    protected static function pendingDueAction(string $route): Action
    {
        return Action::make('pending-due', 'Pending Jatuh Tempo')->route($route)->icon('fa-clock')->tone('warning')
            ->visible(fn ($m) => $m && in_array($m->status, ['unpaid', 'overdue'], true))
            ->fields([Field::make('pending_due_date', 'Pending hingga')->type('date')->required()->help('Harus setelah hari ini')]);
    }

    protected static function payDokuAction(string $route): Action
    {
        return Action::make('pay-doku', 'Buat Link DOKU')->route($route)->icon('fa-bolt')->tone('neutral')
            ->visible(fn ($m) => self::payable($m) && setting('doku_enabled'))
            ->labelUsing(fn ($m) => $m->gateway_payment_url && $m->payment_method === 'doku' ? 'Buat Link DOKU Baru' : 'Bayar dengan DOKU');
    }

    /** Modal "Terima Uang" titip (payments.terima-titip): settle_method + settle_bank_info. */
    protected static function terimaTitipAction(): Action
    {
        return Action::make('terima-titip', 'Terima Uang Titipan')->route('payments.terima-titip')->icon('fa-hand-holding-dollar')->tone('success')
            ->visible(fn ($m) => (bool) $m?->unsettled_titip_payment)
            ->params(fn ($m) => [$m->unsettled_titip_payment->id])
            ->fields([Field::make('settle_method', 'Diterima via')->type('select')->required()->options(fn () => Opsi::payMethodOptions())->default('cash')])
            ->input(function ($m, array $data) {
                [$method, $bank] = Opsi::payMethodInput($data['settle_method'] ?? 'cash');
                return ['settle_method' => $method, 'settle_bank_info' => $bank];
            })
            ->confirm('Konfirmasi uang titipan sudah diterima/disetor?');
    }

    protected static function batalkanTitipAction(): Action
    {
        return Action::make('batalkan-titip', 'Batalkan Setoran Titip')->route('payments.batalkan-titip')->icon('fa-rotate-left')->tone('warning')
            ->visible(fn ($m) => (bool) $m?->settled_titip_payment)
            ->params(fn ($m) => [$m->settled_titip_payment->id])
            ->confirm('Batalkan setoran titipan? Status kembali ke belum disetor.');
    }

    /** Section detail: item, ringkasan, riwayat pembayaran (sama dengan kartu di invoices/show). */
    protected static function invoiceSections(Model $inv): array
    {
        $money = fn ($label, $v) => ['label' => $label, 'value' => (float) $v, 'display' => Field::formatMoney($v)];
        $text = fn ($label, $v) => ['label' => $label, 'value' => $v, 'display' => $v === null || $v === '' ? '-' : (string) $v];

        $c = $inv->customer;
        $sections = [[
            'title'  => 'Pelanggan',
            'fields' => [
                $text('Nama', $c?->name), $text('ID Pelanggan', $c?->customer_id), $text('WhatsApp', $c?->whatsapp ?: $c?->phone),
                $text('Alamat', $c ? ($c->installation_address ?: $c->address) : null), $text('Zona', $c?->zone?->name),
            ],
        ]];

        $items = $inv->items->map(fn ($it) => [
            'label'   => (string) $it->description . ((float) $it->quantity > 1 ? ' ×' . Field::formatNumber($it->quantity) : ''),
            'value'   => (float) $it->total_price,
            'display' => Field::formatMoney($it->total_price),
        ])->values()->all();
        if ($items) $sections[] = ['title' => 'Rincian Item', 'fields' => $items];

        // PPN inklusif: bila tax_amount 0, PPN diturunkan dari subtotal (sama dengan tabel index web).
        $pct = (float) ($inv->tax_percent ?? 0) > 0 ? (float) $inv->tax_percent : 11.0;
        $ppn = (float) $inv->tax_amount > 0 ? (float) $inv->tax_amount : round((float) $inv->subtotal * $pct / (100 + $pct), 2);
        $sum = [$money('Subtotal', $inv->subtotal), $money('PPN (' . Field::formatNumber($pct) . '%)', $ppn)];
        if ((float) $inv->admin_fee > 0) $sum[] = $money('Biaya Admin', $inv->admin_fee);
        if ((float) $inv->discount_amount > 0) $sum[] = $money('Diskon', -1 * (float) $inv->discount_amount);
        $sum[] = $money('Total Tagihan', $inv->total_amount);
        $sum[] = $money('Sudah Dibayar', $inv->paid_amount);
        $sum[] = $money('Sisa Tagihan', (float) $inv->total_amount - (float) $inv->paid_amount);
        $sections[] = ['title' => 'Ringkasan', 'fields' => $sum];

        $pays = $inv->payments->sortByDesc('paid_at')->map(function ($p) {
            $info = collect([
                Opsi::methodLabel($p->method),
                $p->paid_at ? Field::formatDate($p->paid_at) : null,
                $p->is_titip ? 'Titip' . ($p->titip_by ? ' oleh ' . $p->titip_by : '') . ($p->titip_settled_at ? ' (disetor)' : ' (belum disetor)') : null,
                $p->notes,
            ])->filter()->implode(' · ');
            return ['label' => ($p->payment_number ?: 'Pembayaran') . ' — ' . $info, 'value' => (float) $p->amount, 'display' => Field::formatMoney($p->amount)];
        })->values()->all();
        if ($pays) $sections[] = ['title' => 'Riwayat Pembayaran', 'fields' => $pays];

        return $sections;
    }
}

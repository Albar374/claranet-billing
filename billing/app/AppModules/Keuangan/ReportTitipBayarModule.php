<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Field;
use App\AppModules\Keuangan\Support\Opsi;
use App\AppModules\Keuangan\Support\ReportModule;
use App\Http\Controllers\ReportController;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Laporan → Laporan Titip Bayar (ReportController::titipBayar): ringkasan (data view web) + daftar
 * pembayaran titip (query disalin: is_titip, paid_at dalam rentang, filter pemilik & status setoran).
 */
class ReportTitipBayarModule extends ReportModule
{
    public function key(): string { return 'report-titip-bayar'; }
    public function menuRoutes(): array { return ['reports.titip-bayar']; }
    public function title(): string { return 'Laporan Titip Bayar'; }
    public function icon(): string { return 'fa-hand-holding-dollar'; }

    public function filters(): array
    {
        return [
            self::filter('from', 'Dari Tanggal (default awal bulan)', 'date'),
            self::filter('to', 'Sampai Tanggal (default akhir bulan)', 'date'),
            self::filter('owner', 'Pemilik')->options(['isp' => 'ISP', 'reseller' => 'Reseller']),
            self::filter('settle', 'Status Setoran')->options(['unsettled' => 'Belum Disetor', 'settled' => 'Sudah Disetor']),
        ];
    }

    protected function build(User $user, Request $request): array
    {
        $fromS = Opsi::dateOrNull($this->f('from'));
        $toS = Opsi::dateOrNull($this->f('to'));
        $owner = in_array($this->f('owner'), ['isp', 'reseller'], true) ? $this->f('owner') : '';
        $settle = in_array($this->f('settle'), ['settled', 'unsettled'], true) ? $this->f('settle') : '';
        $d = $this->webData(ReportController::class, 'titipBayar', ['from' => $fromS, 'to' => $toS, 'owner' => $owner, 'settle' => $settle]);
        $p = isset($d['from'], $d['to']) ? $d['from']->format('d M Y') . ' — ' . $d['to']->format('d M Y') : '';

        $rows = [
            self::sum('total', 'Total Titip Bayar', $d['totalAmount'] ?? 0, 'Ringkasan', $p, 'info', (int) ($d['totalCount'] ?? 0)),
            self::sum('isp', 'Pelanggan ISP', $d['ispAmount'] ?? 0, 'Ringkasan', null, 'info'),
            self::sum('reseller', 'Pelanggan Reseller', $d['resellerAmount'] ?? 0, 'Ringkasan', null, 'info'),
            self::sum('settled', 'Sudah Disetor', $d['settledAmount'] ?? 0, 'Ringkasan', null, 'success'),
            self::sum('unsettled', 'Belum Disetor', $d['unsettledAmount'] ?? 0, 'Ringkasan', null, 'warning'),
        ];
        // Total pembayaran pelanggan reseller = pemasukan mitra → hanya Developer. Semua pemilik: total
        // dari pelanggan ISP saja (data web owner=isp); filter Reseller: semua total disembunyikan.
        if (!$this->seesMitraRevenue()) {
            if ($owner === 'reseller') {
                $rows = array_map(fn ($r) => $r['id'] === 'isp' ? $r : self::hideAmount($r), $rows);
            } elseif ($owner === '') {
                $isp = $this->webData(ReportController::class, 'titipBayar', ['from' => $fromS, 'to' => $toS, 'owner' => 'isp', 'settle' => $settle]);
                $note = 'Pelanggan ISP saja · pelanggan reseller disembunyikan';
                $rows = [
                    self::sum('total', 'Total Titip Bayar', $isp['totalAmount'] ?? 0, 'Ringkasan', trim($p . ' · ' . $note, ' ·'), 'info', (int) ($isp['totalCount'] ?? 0)),
                    self::sum('isp', 'Pelanggan ISP', $isp['ispAmount'] ?? 0, 'Ringkasan', null, 'info'),
                    self::hideAmount(self::sum('reseller', 'Pelanggan Reseller', null, 'Ringkasan', null, 'info')),
                    self::sum('settled', 'Sudah Disetor', $isp['settledAmount'] ?? 0, 'Ringkasan', $note, 'success'),
                    self::sum('unsettled', 'Belum Disetor', $isp['unsettledAmount'] ?? 0, 'Ringkasan', $note, 'warning'),
                ];
            }
        }

        $from = $fromS ? Carbon::parse($fromS)->startOfDay() : now()->startOfMonth();
        $to = $toS ? Carbon::parse($toS)->endOfDay() : now()->endOfMonth();
        $q = Payment::query()->where('is_titip', true)
            ->whereBetween('paid_at', [$from->toDateTimeString(), $to->toDateTimeString()]);
        if ($owner === 'isp')        $q->whereHas('customer', fn ($c) => $c->whereNull('reseller_id'));
        if ($owner === 'reseller')   $q->whereHas('customer', fn ($c) => $c->whereNotNull('reseller_id'));
        if ($settle === 'settled')   $q->whereNotNull('titip_settled_at');
        if ($settle === 'unsettled') $q->whereNull('titip_settled_at');

        $cust = '(SELECT c.name FROM customers c WHERE c.id = payments.customer_id)';
        $inv = '(SELECT i.invoice_number FROM invoices i WHERE i.id = payments.invoice_id)';
        $data = $q->toBase()->selectRaw(self::selectCols([
            'id'       => "CONCAT('p', payments.id)",
            'grp'      => "'titip'",
            'title'    => "CONCAT_WS(' · ', payments.payment_number, {$cust})",
            'subtitle' => "CONCAT_WS(' · ', DATE_FORMAT(payments.paid_at, '%d/%m/%Y %H:%i'), CONCAT('dititipkan ', payments.titip_by), {$inv})",
            'badge'    => "IF(payments.titip_settled_at IS NULL, 'Belum Disetor', 'Sudah Disetor')",
            'tone'     => "IF(payments.titip_settled_at IS NULL, 'warning', 'success')",
            'amount'   => 'payments.amount',
            'dt'       => 'payments.paid_at',
            'sort_key' => self::DATA_SORT . ' + (4102444800 - UNIX_TIMESTAMP(payments.paid_at))',
            'ref_id'   => 'payments.id',
            't1'       => 'payments.titip_by',
            't2'       => $inv,
            't3'       => 'payments.method',
            't4'       => 'payments.titip_settled_at',
        ]));

        return [$rows, $data];
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Pembayaran'),
            Field::make('t2', 'Invoice'),
            Field::make('t1', 'Dititipkan oleh'),
            Field::make('dt', 'Tanggal Titip')->type('datetime'),
            Field::make('t3', 'Metode')->display(fn ($v) => $v ? Opsi::methodLabel($v) : '-'),
            Field::make('badge', 'Status Setoran'),
            Field::make('t4', 'Disetor')->type('datetime'),
            Field::make('amount', 'Jumlah')->type('money'),
            Field::make('cnt', 'Jumlah Data')->type('number'),
        ];
    }
}

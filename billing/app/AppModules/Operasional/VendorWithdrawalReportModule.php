<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Models\User;
use App\Models\VendorWithdrawal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Vendor → Laporan Pencairan Dana (VendorController::withdrawalReport): rincian pencairan per
 * periode (default bulan ini seperti web mode=month), status & vendor. Hanya baca; saldo vendor
 * (belum dicairkan) tampil di detail.
 */
class VendorWithdrawalReportModule extends VendorWithdrawalModule
{
    public function key(): string { return 'vendor-report-withdrawals'; }
    public function menuRoutes(): array { return ['vendor.report.withdrawals']; }
    public function title(): string { return 'Laporan Pencairan Dana Vendor'; }
    public function icon(): string { return 'fa-money-bill-transfer'; }

    /** Opsi periode: semua waktu, 24 bulan terakhir (Y-m), 5 tahun terakhir (Y). */
    public static function periodOptions(): array
    {
        $years = [];
        for ($y = (int) now()->year; $y > (int) now()->year - 5; $y--) $years[(string) $y] = 'Tahun ' . $y;
        return ['all' => 'Semua Waktu'] + self::monthOptions() + $years;
    }

    public function query(User $user, Request $request): Builder
    {
        $q = VendorWithdrawal::with('approver');
        // Detail satu baris: periode default tidak membatasi (baris dari daftar periode mana pun).
        if (($id = $request->route('id')) !== null && $id !== '_') return $q;
        $from = $this->filterValue('date_from');
        $to = $this->filterValue('date_to');
        if ($from || $to) {
            // mode=date (rentang tanggal)
            $start = Carbon::parse($from ?: $to)->startOfDay();
            $end = Carbon::parse($to ?: $from)->endOfDay();
            if ($end->lt($start)) [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
            return $q->whereBetween('created_at', [$start, $end]);
        }
        $period = (string) ($this->filterValue('period') ?? now()->format('Y-m'));
        if ($period === 'all') return $q;
        if (preg_match('/^\d{4}-\d{2}$/', $period)) {
            $start = Carbon::createFromFormat('Y-m', $period)->startOfMonth();
            return $q->whereBetween('created_at', [$start, $start->copy()->endOfMonth()]);
        }
        if (preg_match('/^\d{4}$/', $period)) {
            $start = Carbon::create((int) $period, 1, 1)->startOfYear();
            return $q->whereBetween('created_at', [$start, $start->copy()->endOfYear()]);
        }
        return $q;
    }

    public function filters(): array
    {
        return [
            Field::make('period', 'Periode')->type('select')->options(self::periodOptions())->default(now()->format('Y-m'))
                ->apply(fn () => null),
            Field::make('date_from', 'Dari Tanggal')->type('date')->apply(fn () => null),
            Field::make('date_to', 'Sampai Tanggal')->type('date')->apply(fn () => null),
            Field::make('status', 'Status')->type('select')->options(self::STATUSES),
            Field::make('vendor_id', 'Vendor')->type('select')->options(self::vendorOptions()),
        ];
    }

    public function actions(): array
    {
        return [];
    }
}

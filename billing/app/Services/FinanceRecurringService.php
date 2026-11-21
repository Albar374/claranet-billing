<?php

namespace App\Services;

use App\Models\FinanceRecurring;
use App\Models\FinanceTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pencatatan Biaya Rutin ke buku transaksi (finance_transactions).
 *
 * Idempoten per bulan: setiap item hanya dicatat sekali per periode (YYYY-MM) —
 * ditandai lewat `last_generated_period` yang dicek ulang di dalam transaksi DB
 * dengan lock baris, sehingga aman walau scheduler / tombol "Catat sekarang"
 * terpanggil bersamaan. Saldo akun dihitung dari transaksi (FinanceAccount::balance),
 * jadi cukup membuat baris transaksi.
 */
class FinanceRecurringService
{
    /**
     * Catat satu item untuk periode bulan $date. Return transaksi baru, atau null bila
     * item sudah dicatat pada periode tsb / nonaktif (untuk jalur otomatis).
     *
     * @param  bool  $manual  true = tombol "Catat sekarang" (tanggal transaksi = $date apa adanya,
     *                        item nonaktif tetap boleh dicatat).
     */
    public function generate(FinanceRecurring $recurring, ?Carbon $date = null, bool $manual = false, ?int $userId = null): ?FinanceTransaction
    {
        $date   = ($date ?? now())->copy();
        $period = $date->format('Y-m');

        return DB::transaction(function () use ($recurring, $date, $period, $manual, $userId) {
            /** @var FinanceRecurring|null $row */
            $row = FinanceRecurring::whereKey($recurring->getKey())->lockForUpdate()->first();
            if (!$row || $row->last_generated_period === $period) {
                return null;
            }
            if (!$manual && !$row->is_active) {
                return null;
            }

            // Otomatis: tanggal transaksi = tanggal jatuh tempo pada bulan tsb.
            $trxDate = $manual
                ? $date->toDateString()
                : $date->copy()->startOfMonth()->addDays(max(1, min(28, (int) $row->day_of_month)) - 1)->toDateString();

            $trx = FinanceTransaction::create([
                'trx_number'  => FinanceTransaction::generateNumber(),
                'type'        => $row->type,
                'account_id'  => $row->account_id,
                'category_id' => $row->category_id,
                'amount'      => $row->amount,
                'trx_date'    => $trxDate,
                'description' => $row->description,
                'reference'   => 'RUTIN-' . $row->id . '-' . str_replace('-', '', $period),
                'created_by'  => $userId ?? $row->created_by,
            ]);

            $row->forceFill(['last_generated_period' => $period])->save();

            return $trx;
        });
    }

    /**
     * Catat semua item aktif yang jatuh tempo (day_of_month <= hari ini) dan belum
     * dicatat bulan ini, pada koneksi DB aktif. Return jumlah transaksi dibuat.
     */
    public function runDue(?Carbon $today = null): int
    {
        $today  = ($today ?? now())->copy();
        $period = $today->format('Y-m');
        $count  = 0;

        $items = FinanceRecurring::active()
            ->where('day_of_month', '<=', $today->day)
            ->where(fn ($q) => $q->whereNull('last_generated_period')->orWhere('last_generated_period', '!=', $period))
            ->orderBy('id')
            ->get();

        foreach ($items as $item) {
            if ($this->generate($item, $today, false)) {
                $count++;
            }
        }

        return $count;
    }
}

<?php

namespace App\Observers;

use App\Models\FinanceAccount;
use App\Models\FinanceTransaction;
use App\Services\AccountingService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Jurnal akuntansi otomatis (kontrak v2 §9): setiap Transaksi Kas dibuat/diubah → jurnal di-posting
 * ulang (idempoten); dihapus → jurnal VOID. Akun Kas & Bank dibuat/diubah → akun kas COA & jurnal
 * saldo awal disinkronkan. Dijalankan SETELAH commit dan dibungkus try/catch sehingga TIDAK PERNAH
 * menggagalkan transaksi kas. Bila gagal, `php artisan accounting:rebuild` memperbaikinya.
 */
class AccountingObserver implements ShouldHandleEventsAfterCommit
{
    /** Cache keberadaan tabel per koneksi (migration akuntansi belum jalan → diam). */
    private static array $ready = [];

    public function saved(Model $model): void
    {
        $this->handle($model, false);
    }

    public function deleted(Model $model): void
    {
        $this->handle($model, true);
    }

    private function handle(Model $m, bool $deleted): void
    {
        try {
            $conn = $m->getConnectionName() ?? config('database.default');
            if (empty(self::$ready[$conn])) {
                // Hanya hasil "ada" yang di-cache, agar proses panjang tetap jalan setelah migrasi.
                self::$ready[$conn] = Schema::connection($conn)->hasTable('acc_journals');
                if (!self::$ready[$conn]) {
                    return;
                }
            }
            $svc = app(AccountingService::class);

            if ($m instanceof FinanceTransaction) {
                $deleted ? $svc->voidFinanceTransaction((int) $m->getKey()) : $svc->postFinanceTransaction($m);
            } elseif ($m instanceof FinanceAccount) {
                $deleted ? $svc->releaseDeletedFinanceAccounts() : $svc->syncFinanceAccount($m);
            }
        } catch (\Throwable $e) {
            Log::warning('Accounting: jurnal otomatis gagal untuk ' . class_basename($m) . ' #' . $m->getKey() . ': ' . $e->getMessage());
        }
    }
}

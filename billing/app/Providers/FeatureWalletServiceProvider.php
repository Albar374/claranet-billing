<?php

namespace App\Providers;

use App\Models\Invoice;
use App\Support\Features\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

/**
 * SALDO: auto-bayar saat invoice terbit.
 * Invoice baru (unpaid) dikumpulkan lalu diproses saat request/command SELESAI (terminating),
 * supaya total & item invoice sudah final dan transaksi pembuat invoice sudah commit.
 * Aktif bila setting wallet_enabled & wallet_autopay_on_issue (default 1).
 */
class FeatureWalletServiceProvider extends ServiceProvider
{
    /** @var array<string, int[]> conn => invoice ids */
    private static array $pending = [];
    private static bool $hooked = false;

    public function boot(): void
    {
        Invoice::created(function (Invoice $invoice) {
            try {
                if (in_array($invoice->status, ['paid', 'cancelled'], true)) return;
                $conn = $invoice->getConnectionName() ?: DB::getDefaultConnection();
                self::$pending[$conn][] = (int) $invoice->id;
                if (!self::$hooked) {
                    self::$hooked = true;
                    $this->app->terminating(fn () => self::flush());
                }
            } catch (\Throwable) {}
        });
    }

    public static function flush(): void
    {
        $batches = self::$pending;
        self::$pending = [];
        self::$hooked = false;
        if (!$batches) return;
        try {
            if (!Wallet::enabled() || !setting('wallet_autopay_on_issue', '1')) return;
        } catch (\Throwable) {
            return;
        }
        $original = DB::getDefaultConnection();
        foreach ($batches as $conn => $ids) {
            try {
                if (!Wallet::ready($conn)) continue;
                DB::setDefaultConnection($conn);
                foreach (array_chunk(array_unique($ids), 500) as $chunk) {
                    Wallet::autopay(false, null, $chunk);
                }
            } catch (\Throwable $e) {
                Log::warning('[Wallet] autopay saat invoice terbit gagal: ' . $e->getMessage());
            } finally {
                DB::setDefaultConnection($original);
            }
        }
    }
}

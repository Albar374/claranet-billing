<?php

namespace App\Console\Commands;

use App\Models\WalletTopup;
use App\Services\CompanyContext;
use App\Support\Features\Wallet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class WalletAutopay extends Command
{
    protected $signature = 'wallet:autopay {--dry-run : Hanya tampilkan invoice yang akan dibayar} {--no-sync : Lewati cek status top up pending}';
    protected $description = 'Bayar otomatis invoice unpaid/overdue dari saldo pelanggan yang mengaktifkan auto-bayar (semua perusahaan)';

    public function handle(): int
    {
        if (!Wallet::enabled()) {
            $this->warn('Fitur saldo nonaktif (setting wallet_enabled).');
            return self::SUCCESS;
        }
        $dry = (bool) $this->option('dry-run');

        // Sinkron top up online yang masih pending (webhook terlewat) — tidak saat dry-run.
        if (!$dry && !$this->option('no-sync')) {
            $original = DB::getDefaultConnection();
            foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
                try {
                    if (!config("database.connections.{$conn}") || !Wallet::ready($conn)) continue;
                    DB::setDefaultConnection($conn);
                    WalletTopup::on($conn)->where('status', 'pending')->whereNotNull('payment_url')
                        ->where('created_at', '>=', now()->subDays(3))->limit(200)->get()
                        ->each(fn ($t) => $this->line("[{$conn}] topup {$t->order_id}: " . Wallet::syncTopup($t)));
                } catch (\Throwable $e) {
                    $this->warn("[{$conn}] sync topup: " . $e->getMessage());
                } finally {
                    DB::setDefaultConnection($original);
                }
            }
        }

        $r = Wallet::autopay($dry, fn ($m) => $this->line($m));
        $this->info(sprintf('%sDiperiksa %d invoice · dibayar %d (%s) · dilewati %d',
            $dry ? '[DRY-RUN] ' : '', $r['checked'], $r['paid'], Wallet::rp($r['amount']), $r['skipped']));
        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Services\CompanyContext;
use App\Services\DokuService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Backfill gateway_order_id_history untuk invoice unpaid yang sudah ada di production
 * SEBELUM auto-heal di createPayment dirilis. Untuk invoice yang gateway_order_id sudah
 * meng-overwrite ke nilai retry tinggi (mis. R5) tapi history hanya berisi [R4, R5] atau
 * tidak ada sama sekali, command ini merekonstruksi list lengkap [base, R1, ..., R{n}].
 *
 * Setelah backfill, scheduler bisa scan SEMUA varian yang pernah dibuat dan menemukan
 * invoice yang sebenarnya sudah paid di variant lama tapi belum ter-mark di billing.
 *
 * Usage:
 *   php artisan doku:backfill-order-history             # dry-run, lihat preview
 *   php artisan doku:backfill-order-history --apply     # eksekusi update
 */
class DokuBackfillOrderHistory extends Command
{
    protected $signature   = 'doku:backfill-order-history {--apply : Eksekusi update (tanpa flag = dry-run preview)}';
    protected $description = 'Rekonstruksi gateway_order_id_history untuk invoice unpaid yang history-nya terlanjur incomplete';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $mode  = $apply ? 'APPLY' : 'DRY-RUN';
        $this->info("Mode: <fg=yellow>{$mode}</>");
        $this->newLine();

        $svc = app(DokuService::class);
        $derive = (new \ReflectionMethod($svc, 'deriveHistoryFromOrderId'));
        $derive->setAccessible(true);

        $totalScanned = 0;
        $totalUpdate  = 0;
        $totalSkip    = 0;

        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            DB::setDefaultConnection($conn);
            config(['database.default' => $conn]);

            $this->info("=== Koneksi: {$conn} ===");

            $query = Invoice::on($conn)
                ->where('status', 'unpaid')
                ->whereNotNull('gateway_order_id');

            $count = (clone $query)->count();
            $this->line("  Invoice unpaid dengan gateway_order_id: {$count}");

            $rows = [];
            $query->orderBy('id')->chunkById(200, function ($invoices) use (
                &$totalScanned, &$totalUpdate, &$totalSkip, &$rows,
                $svc, $derive, $apply, $conn
            ) {
                foreach ($invoices as $inv) {
                    $totalScanned++;

                    $base       = $inv->invoice_number;
                    $existing   = $inv->gateway_order_id;
                    $currentHis = is_array($inv->gateway_order_id_history) ? $inv->gateway_order_id_history : [];

                    // Derive history lengkap dari pola gateway_order_id terakhir
                    $derived = $derive->invoke($svc, $base, $existing);

                    // Merge dengan history existing supaya tidak hilang nilai yg sudah disimpan
                    $merged = array_values(array_unique(array_merge($derived, $currentHis)));

                    // Skip kalau sudah identik
                    if ($merged === $currentHis) {
                        $totalSkip++;
                        continue;
                    }

                    $totalUpdate++;
                    $rows[] = [
                        $conn,
                        $base,
                        $existing,
                        json_encode($currentHis) ?: '(null)',
                        json_encode($merged),
                    ];

                    if ($apply) {
                        $inv->updateQuietly(['gateway_order_id_history' => $merged]);
                    }
                }
            });

            if (!empty($rows)) {
                // Tampilkan maksimum 20 baris preview agar tidak overflow
                $preview = array_slice($rows, 0, 20);
                $this->table(['Conn', 'Invoice', 'gateway_order_id', 'Before', 'After'], $preview);
                if (count($rows) > 20) {
                    $this->line("  (... +" . (count($rows) - 20) . " baris lain)");
                }
            }
            $this->newLine();
        }

        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->info("Total scanned : {$totalScanned}");
        $this->info("Akan diupdate : <fg=yellow>{$totalUpdate}</>");
        $this->info("Sudah lengkap : {$totalSkip}");
        $this->newLine();

        if (!$apply && $totalUpdate > 0) {
            $this->warn("Ini DRY-RUN. Jalankan dengan --apply untuk benar-benar update.");
            $this->line("  php artisan doku:backfill-order-history --apply");
        }
        if ($apply && $totalUpdate > 0) {
            $this->info("✓ Backfill selesai. Scheduler berikutnya akan scan semua varian yang baru di-restore.");
            $this->line("  Jalankan manual untuk percepat: php artisan doku:sync-all");
        }

        return Command::SUCCESS;
    }
}

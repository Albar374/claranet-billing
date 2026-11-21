<?php

namespace App\Console\Commands;

use App\Services\AccountingService;
use App\Services\CompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill / bangun ulang jurnal akuntansi dari seluruh Transaksi Kas (idempoten):
 * COA default, akun kas per Akun Kas & Bank, akun per kategori, jurnal saldo awal, jurnal tiap
 * transaksi, dan VOID jurnal yang transaksi kasnya sudah terhapus. Memproses semua DB perusahaan.
 */
class AccountingRebuildCommand extends Command
{
    protected $signature = 'accounting:rebuild {--connection= : Hanya koneksi DB ini (default: semua perusahaan)}';

    protected $description = 'Bangun ulang jurnal akuntansi double-entry dari semua transaksi kas (multi-DB, idempoten)';

    public function handle(): int
    {
        $original = DB::getDefaultConnection();
        $only = $this->option('connection');
        $conns = $only ? [$only] : app(CompanyContext::class)->allConnections();

        try {
            foreach ($conns as $conn) {
                try {
                    if (!config("database.connections.{$conn}")) {
                        $this->warn("[{$conn}] Koneksi tidak dikenal — dilewati.");
                        continue;
                    }
                    DB::connection($conn)->getPdo();

                    DB::setDefaultConnection($conn);
                    config(['database.default' => $conn]);

                    if (!Schema::hasTable('acc_journals') || !Schema::hasTable('finance_transactions')) {
                        $this->warn("[{$conn}] Tabel akuntansi/finance belum ada — jalankan migrate dulu.");
                        continue;
                    }

                    // Instance baru per koneksi (cache akun sistem tidak terbawa antar DB).
                    $svc = new AccountingService();
                    $stats = $svc->rebuild(function (array $s) use ($conn) {
                        $this->line("[{$conn}] … {$s['posted']} transaksi diproses");
                    });
                    $this->info("[{$conn}] Selesai: {$stats['accounts']} akun disinkronkan, {$stats['posted']} jurnal transaksi kas, "
                        . "{$stats['voided']} jurnal yatim di-VOID, {$stats['failed']} gagal.");
                } catch (\Throwable $e) {
                    $this->warn("[{$conn}] Skip: {$e->getMessage()}");
                }
            }
        } finally {
            DB::setDefaultConnection($original);
            config(['database.default' => $original]);
        }

        return self::SUCCESS;
    }
}

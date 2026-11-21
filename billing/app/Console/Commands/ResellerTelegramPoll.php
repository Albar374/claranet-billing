<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use App\Services\ResellerTelegram;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Polling update bot Telegram milik reseller (getUpdates) — memproses /start <kode>
 * (menautkan pelanggan/teknisi) dan /stop. Tanpa webhook/IP publik.
 * Loop Perusahaan A & B (CompanyContext::allConnections). Aman bila migrasi
 * Telegram reseller belum dijalankan (dilewati). Dijadwalkan tiap menit (routes/console.php).
 */
class ResellerTelegramPoll extends Command
{
    protected $signature = 'reseller:telegram-poll';

    protected $description = 'Ambil update bot Telegram reseller (tautkan/lepas pelanggan & teknisi)';

    public function handle(): int
    {
        if (!class_exists(ResellerTelegram::class)) {
            $this->warn('ResellerTelegram belum tersedia — lewati.');
            return self::SUCCESS;
        }

        $original = DB::getDefaultConnection();
        $total    = 0;

        try {
            foreach (app(CompanyContext::class)->allConnections() as $conn) {
                try {
                    if (!config("database.connections.{$conn}")) {
                        continue;
                    }
                    DB::connection($conn)->getPdo();

                    DB::setDefaultConnection($conn);
                    config(['database.default' => $conn]);

                    if (!Schema::hasColumn('resellers', 'telegram_bot_config') || !Schema::hasTable('reseller_telegram_links')) {
                        $this->line("[{$conn}] tabel Telegram reseller belum dimigrasi — lewati.");
                        continue;
                    }

                    $n = (int) ResellerTelegram::pollAll();
                    $total += $n;
                    if ($n > 0) {
                        $this->info("[{$conn}] {$n} update Telegram diproses.");
                    }
                } catch (\Throwable $e) {
                    $this->warn("[{$conn}] dilewati: " . $e->getMessage());
                    \Log::warning("[Reseller Telegram poll] skip {$conn}: " . $e->getMessage());
                }
            }
        } finally {
            DB::setDefaultConnection($original);
            config(['database.default' => $original]);
        }

        $this->info("Total update Telegram diproses: {$total}.");
        return self::SUCCESS;
    }
}

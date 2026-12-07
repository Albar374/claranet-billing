<?php

namespace App\Console\Commands;

use App\Support\Features\Branch\BranchNotify;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * MULTI CABANG — kirim `ticket.overdue` ke tujuan notifikasi cabang (branch_notify_targets) untuk tiket
 * open/in_progress yang umurnya ≥ branch_notify_overdue_hours (default 24). Maks. sekali per tiket per
 * tujuan per hari. Loop Perusahaan A & B. Tambahan dari notif:ticket-overdue (grup) — tidak menggantikan.
 * Master: branch_enabled + branch_notify_enabled (default 0) → berhenti sendiri bila mati.
 */
class BranchNotifyOverdue extends Command
{
    protected $signature = 'branch:notify-overdue {--dry-run : Tampilkan saja, jangan kirim} {--limit=200 : Maks. tiket per perusahaan}';

    protected $description = 'Notifikasi cabang: tiket melewati SLA ke grup/nomor WA cabang';

    public function handle(): int
    {
        if (!BranchNotify::enabled()) {
            $this->line('Notifikasi cabang nonaktif — lewati.');
            return self::SUCCESS;
        }

        $original = DB::getDefaultConnection();
        $total = 0;
        foreach (BranchNotify::connections() as $conn) {
            try {
                DB::setDefaultConnection($conn);
                config(['database.default' => $conn]);
                $n = BranchNotify::scanOverdue($conn, max(1, (int) $this->option('limit')), (bool) $this->option('dry-run'), fn ($l) => $this->line($l));
                $total += $n;
                $this->line("[{$conn}] tiket overdue cabang: {$n}");
            } catch (\Throwable $e) {
                $this->error("[{$conn}] gagal: " . $e->getMessage());
            } finally {
                DB::setDefaultConnection($original);
                config(['database.default' => $original]);
            }
        }
        $this->info("Selesai. Tiket diproses: {$total}.");
        return self::SUCCESS;
    }
}

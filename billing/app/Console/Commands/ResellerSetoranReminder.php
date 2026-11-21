<?php

namespace App\Console\Commands;

use App\Models\Reseller;
use App\Support\ResellerSetoran;
use App\Support\ResellerSetoranNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengingat kewajiban setoran mitra (mode "Setoran ke ISP"):
 *  - H-3 sebelum jatuh tempo → pengingat;
 *  - hari H & setelahnya (selama masih ada sisa) → peringatan terlambat (admin ikut diberi tahu).
 * Maks. sekali per hari per reseller/periode (cache key). Loop Perusahaan A & B.
 * Dijadwalkan harian 09:00 Asia/Jakarta (routes/console.php).
 */
class ResellerSetoranReminder extends Command
{
    protected $signature = 'reseller:setoran-reminder {--dry-run : Tampilkan saja, jangan kirim notifikasi}';

    protected $description = 'Kirim pengingat setoran mitra (H-3 & lewat jatuh tempo)';

    private const DAYS_BEFORE = 3;

    public function handle(): int
    {
        if (!class_exists(ResellerSetoran::class)) {
            $this->warn('ResellerSetoran belum tersedia — lewati.');
            return self::SUCCESS;
        }

        $dry      = (bool) $this->option('dry-run');
        $today    = now('Asia/Jakarta')->startOfDay();
        $original = DB::getDefaultConnection();
        $sent     = 0;

        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try {
                DB::setDefaultConnection($conn);
                config(['database.default' => $conn]);

                if (!Schema::hasColumn('resellers', 'revenue_mode') || !Schema::hasTable('reseller_deposits')) {
                    $this->line("[{$conn}] tabel setoran belum dimigrasi — lewati.");
                    continue;
                }

                $resellers = Reseller::where('is_active', true)
                    ->where('revenue_mode', 'setoran')
                    ->orderBy('name')
                    ->get();

                foreach ($resellers as $r) {
                    try {
                        foreach (ResellerSetoran::periods($r, 12) as $p) {
                            if ((int) ($p['outstanding'] ?? 0) <= 0 || empty($p['due_date'])) continue;

                            $due  = $p['due_date']->copy()->startOfDay();
                            $days = (int) $today->diffInDays($due, false); // >0 = belum jatuh tempo
                            $kind = $days === self::DAYS_BEFORE ? 'due_soon' : ($days <= 0 ? 'overdue' : null);
                            if (!$kind) continue;

                            $key = "setoran-reminder:{$conn}:{$r->id}:{$p['period']}:" . $today->format('Y-m-d');
                            if (Cache::has($key)) continue;

                            $this->line(sprintf('[%s] %s · %s · sisa Rp %s · jatuh tempo %s → %s%s',
                                $conn, $r->name, $p['period'], number_format((int) $p['outstanding'], 0, ',', '.'),
                                $due->format('Y-m-d'), $kind, $dry ? ' (dry-run)' : ''));

                            if ($dry) continue;

                            Cache::put($key, 1, now()->addHours(36));
                            ResellerSetoranNotifier::reminder($r, $p, $kind);
                            $sent++;
                        }
                    } catch (\Throwable $e) {
                        $this->warn("[{$conn}] reseller #{$r->id} gagal: " . $e->getMessage());
                        \Log::warning("[Setoran reminder] {$conn} reseller #{$r->id}: " . $e->getMessage());
                    }
                }
            } catch (\Throwable $e) {
                $this->warn("[{$conn}] dilewati: " . $e->getMessage());
                \Log::warning("[Setoran reminder] skip {$conn}: " . $e->getMessage());
            }
        }

        DB::setDefaultConnection($original);
        config(['database.default' => $original]);

        $this->info($dry ? 'Dry-run selesai.' : "Pengingat setoran terkirim: {$sent}.");
        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Ticket;
use App\Support\Features\Sla\Sla;
use Illuminate\Console\Command;

/**
 * SLA TIKET: hitung (ulang) baris ticket_sla untuk tiket yang dibuat N hari terakhir (default 90) — semua perusahaan.
 * Dipakai setelah menambah/mengubah kebijakan atau saat fitur pertama kali diaktifkan. Tidak mengirim notifikasi.
 * --only-missing = hanya tiket yang belum punya baris SLA.
 */
class SlaBackfill extends Command
{
    protected $signature = 'sla:backfill {--days=90 : Tiket yang dibuat N hari terakhir} {--only-missing : Lewati tiket yang sudah punya SLA} {--force : Jalankan walau sla_enabled = 0}';
    protected $description = 'SLA Tiket: hitung ulang batas waktu SLA tiket lama (semua perusahaan)';

    public function handle(): int
    {
        if (!Sla::enabled() && !$this->option('force')) {
            $this->line('SLA Tiket nonaktif (setting sla_enabled). Pakai --force untuk tetap menghitung.');
            return self::SUCCESS;
        }
        $days = max(1, min(3650, (int) $this->option('days')));
        foreach (Sla::connections() as $conn) {
            $n = Sla::onConnection($conn, fn () => self::recompute($conn, $days, (bool) $this->option('only-missing')));
            $this->line("[{$conn}] dihitung: {$n} tiket");
        }
        return self::SUCCESS;
    }

    public static function recompute(string $conn, int $days, bool $onlyMissing = false): int
    {
        $policies = Sla::policies($conn);
        if ($policies->isEmpty()) return 0;
        $n = 0;
        $q = Ticket::on($conn)->where('created_at', '>=', now()->subDays($days))->orderBy('id');
        if ($onlyMissing) {
            $q->whereNotExists(fn ($w) => $w->select(\Illuminate\Support\Facades\DB::raw(1))->from('ticket_sla')
                ->whereColumn('ticket_sla.ticket_id', 'tickets.id'));
        }
        $q->chunkById(500, function ($tickets) use ($policies, &$n) {
            foreach ($tickets as $t) {
                try {
                    if (Sla::computeBaseline($t, $policies)) $n++;
                } catch (\Throwable) {
                    // lanjut tiket berikutnya
                }
            }
        });
        return $n;
    }
}

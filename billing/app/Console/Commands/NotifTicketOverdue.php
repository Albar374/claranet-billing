<?php

namespace App\Console\Commands;

use App\Models\GroupChannel;
use App\Models\GroupChannelLog;
use App\Models\Ticket;
use App\Services\CompanyContext;
use App\Services\GroupNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notifikasi Grup — SLA tiket: kirim `ticket.overdue` untuk tiket open/in_progress yang
 * umurnya ≥ options.overdue_hours saluran (default 24 jam). Maks. sekali per tiket per
 * saluran per hari (dedupe_key). Loop Perusahaan A & B. Sekalian memangkas log > 90 hari
 * (sekali sehari). Dijadwalkan tiap jam (routes/console.php).
 */
class NotifTicketOverdue extends Command
{
    protected $signature = 'notif:ticket-overdue {--dry-run : Tampilkan saja, jangan kirim} {--limit=200 : Maks. tiket per perusahaan}';

    protected $description = 'Notifikasi Grup: kirim peringatan tiket melewati SLA + pangkas log lama';

    public function handle(): int
    {
        try {
            $channels = GroupChannel::active()->get()->filter(fn (GroupChannel $c) => $c->subscribes('ticket.overdue'));
        } catch (\Throwable) {
            $this->warn('Tabel group_notification_channels belum ada — lewati.');
            return self::SUCCESS;
        }

        $this->pruneLogs();

        if ($channels->isEmpty()) {
            $this->line('Tidak ada saluran aktif yang berlangganan ticket.overdue.');
            return self::SUCCESS;
        }

        $minHours = (int) max(1, $channels->map(fn ($c) => (int) $c->option('overdue_hours', 24) ?: 24)->min());
        $limit    = max(1, (int) $this->option('limit'));
        $dry      = (bool) $this->option('dry-run');
        $original = DB::getDefaultConnection();
        $total    = 0;

        $conns = CompanyContext::singleCompany()
            ? [CompanyContext::CONNECTION_A]
            : [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B];

        foreach ($conns as $conn) {
            try {
                DB::setDefaultConnection($conn);
                config(['database.default' => $conn]);
                if (!Schema::connection($conn)->hasTable('tickets')) continue;

                $tickets = Ticket::on($conn)
                    ->whereIn('status', ['open', 'in_progress'])
                    ->where('created_at', '<=', now()->subHours($minHours))
                    ->where('created_at', '>=', now()->subDays(60)) // tiket "zombie" lama tidak di-spam
                    ->orderBy('created_at')
                    ->limit($limit)
                    ->get();

                foreach ($tickets as $t) {
                    $age = round($t->created_at->diffInMinutes(now()) / 60, 2);
                    if ($dry) {
                        $this->line("[{$conn}] {$t->ticket_number} umur {$age} jam");
                        continue;
                    }
                    GroupNotifier::notify('ticket.overdue', [
                        'subject'    => $t,
                        'connection' => $conn,
                        'age_hours'  => $age,
                        'dedupe_key' => "overdue:{$conn}:{$t->id}",
                    ]);
                    $total++;
                }
                $this->line("[{$conn}] diperiksa: {$tickets->count()} tiket overdue (≥ {$minHours} jam).");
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

    private function pruneLogs(): void
    {
        if (!Cache::add('group-notif-prune:' . now()->toDateString(), 1, now()->addDay())) return;
        try {
            $n = GroupChannelLog::where('created_at', '<', now()->subDays(90))->delete();
            if ($n) $this->line("Log notifikasi grup dipangkas: {$n} baris.");
        } catch (\Throwable $e) {
            $this->warn('Gagal pangkas log: ' . $e->getMessage());
        }
    }
}

<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clone seluruh data master/config dari Perusahaan A (mysql) ke Perusahaan B
 * (mysql_b), KECUALI tabel pelanggan, invoice, dan data operasional terkait
 * (tickets, prospects, transactions, dll).
 *
 * Pemakaian:
 *   php artisan app:clone-a-to-b
 *   php artisan app:clone-a-to-b --dry-run            # preview saja
 *   php artisan app:clone-a-to-b --include=mikrotik_devices,zones  # batasi
 *   php artisan app:clone-a-to-b --extra-exclude=announcements     # exclude tambahan
 *
 * Yang DIKECUALIKAN by default:
 *   • Pelanggan & turunannya: customers, customer_*, prospect_customers
 *   • Invoice & payment: invoices, invoice_items, payments
 *   • Tiket operasional: tickets, ticket_*, dismantle_tickets, relocation_tickets,
 *                        installation_requests
 *   • Inventory movement: inventory_transactions, item_requests, item_request_items,
 *                         user_item_holdings, whatsapp_logs
 *   • Runtime/system: migrations, jobs, job_batches, failed_jobs, sessions,
 *                     cache, cache_locks, password_reset_tokens,
 *                     personal_access_tokens, agent_* (AI runtime)
 *   • Notification operasional: staff_notifications, customer_notifications
 */
class CloneCompanyAToB extends Command
{
    protected $signature = 'app:clone-a-to-b
                            {--dry-run : Tampilkan tabel yang akan di-copy tanpa mengeksekusi}
                            {--include=* : Hanya copy tabel-tabel ini (override default include-all)}
                            {--extra-exclude=* : Tambahan tabel untuk dikecualikan}';

    protected $description = 'Clone data master/config dari Perusahaan A ke Perusahaan B (skip pelanggan & invoice).';

    /** Tabel yang DIKECUALIKAN by default — alasan: per-company operasional atau runtime. */
    private const EXCLUDED_TABLES = [
        // ── Pelanggan & turunannya ──────────────────────────
        'customers',
        'customer_change_requests',
        'customer_dismantles',
        'customer_fcm_tokens',
        'customer_notifications',
        'customer_otps',
        'customer_point_logs',
        'customer_points',
        'customer_portal_sessions',
        'customer_usages',
        'prospect_customers',
        'paket_change_requests',

        // ── Invoice & payment ──────────────────────────────
        'invoices',
        'invoice_items',
        'payments',

        // ── Tiket operasional (refer ke customer) ───────────
        'tickets',
        'ticket_progresses',
        'ticket_repair_types',
        'ticket_technicians',
        'dismantle_tickets',
        'relocation_tickets',
        'installation_requests',

        // ── Inventory movement (per-customer / per-teknisi) ──
        'inventory_transactions',
        'item_requests',
        'item_request_items',
        'user_item_holdings',

        // ── Log & notification operasional ──────────────────
        'whatsapp_logs',
        'staff_notifications',

        // ── Runtime / system ─────────────────────────────────
        'migrations',
        'jobs',
        'job_batches',
        'failed_jobs',
        'sessions',
        'cache',
        'cache_locks',
        'password_reset_tokens',
        'personal_access_tokens',

        // ── AI agent runtime ─────────────────────────────────
        'agent_memories',
        'agent_messages',
        'agent_prompt_usage',
        'agent_prompt_versions',
        'agent_sessions',
        'agent_trace_spans',
        'agent_vector_memories',

        // ── ONU monitoring data (snapshot per-OLT, akan di-fetch ulang) ─
        'onu_data',
    ];

    public function handle(): int
    {
        $dry      = (bool) $this->option('dry-run');
        $include  = (array) $this->option('include');
        $extraExc = (array) $this->option('extra-exclude');

        $sourceConn = CompanyContext::CONNECTION_A;
        $targetConn = CompanyContext::CONNECTION_B;

        // Pastikan target connection reachable
        try {
            DB::connection($targetConn)->getPdo();
        } catch (\Throwable $e) {
            $this->error("Tidak bisa konek ke DB B ({$targetConn}): " . $e->getMessage());
            return self::FAILURE;
        }

        // Ambil semua tabel di DB A
        $allTables = collect(DB::connection($sourceConn)->select('SHOW TABLES'))
            ->map(fn ($row) => array_values((array) $row)[0])
            ->all();

        $exclude = array_merge(self::EXCLUDED_TABLES, $extraExc);

        // Tentukan tabel yang akan di-copy
        if (!empty($include)) {
            $candidates = array_intersect($allTables, $include);
        } else {
            $candidates = array_diff($allTables, $exclude);
        }
        $candidates = array_values($candidates);

        if (empty($candidates)) {
            $this->warn('Tidak ada tabel yang memenuhi kriteria untuk di-copy.');
            return self::SUCCESS;
        }

        $this->info('Clone Perusahaan A → Perusahaan B' . ($dry ? '  (DRY-RUN)' : ''));
        $this->line("Source : {$sourceConn} (" . config("database.connections.{$sourceConn}.database") . ')');
        $this->line("Target : {$targetConn} (" . config("database.connections.{$targetConn}.database") . ')');
        $this->newLine();

        // Preview daftar tabel + jumlah row
        $this->line('Tabel yang akan di-copy:');
        $totalRows = 0;
        $previews = [];
        foreach ($candidates as $t) {
            try {
                if (!Schema::connection($sourceConn)->hasTable($t)) {
                    $previews[] = [$t, '-', 'tabel tidak ada di A', 'skip'];
                    continue;
                }
                if (!Schema::connection($targetConn)->hasTable($t)) {
                    $previews[] = [$t, '-', 'tabel tidak ada di B', 'skip'];
                    continue;
                }
                $countA = DB::connection($sourceConn)->table($t)->count();
                $countB = DB::connection($targetConn)->table($t)->count();
                $previews[] = [$t, $countA, $countB, $countA > 0 ? 'copy' : 'kosong'];
                $totalRows += $countA;
            } catch (\Throwable $e) {
                $previews[] = [$t, '-', 'error: ' . $e->getMessage(), 'skip'];
            }
        }
        $this->table(['Tabel', 'Rows di A', 'Rows di B sekarang', 'Status'], $previews);
        $this->newLine();
        $this->line("Total tabel: " . count($candidates) . " | Total row di A: {$totalRows}");

        // Yang DIKECUALIKAN — info untuk transparency
        if (empty($include)) {
            $this->newLine();
            $this->line('<comment>Tabel yang DIKECUALIKAN dari clone (pelanggan / invoice / operasional):</comment>');
            $excluded = array_intersect($allTables, $exclude);
            sort($excluded);
            $this->line('  ' . implode(', ', $excluded));
        }

        if ($dry) {
            $this->newLine();
            $this->info('Dry-run selesai. Tidak ada perubahan dilakukan.');
            return self::SUCCESS;
        }

        $this->newLine();
        $this->warn('PERHATIAN: Semua row di tabel target akan DI-TRUNCATE sebelum copy ulang.');
        if (!$this->confirm('Lanjut clone Perusahaan A → Perusahaan B?', false)) {
            $this->warn('Dibatalkan.');
            return self::SUCCESS;
        }

        // Eksekusi clone — FK check off, truncate balik (child → parent), insert maju (parent → child)
        DB::connection($targetConn)->statement('SET FOREIGN_KEY_CHECKS=0;');

        try {
            // Truncate (urutan tidak terlalu penting karena FK off)
            foreach ($candidates as $t) {
                if (!Schema::connection($targetConn)->hasTable($t)) continue;
                try {
                    DB::connection($targetConn)->table($t)->truncate();
                } catch (\Throwable $e) {
                    $this->warn("  [truncate-fail] {$t}: " . $e->getMessage());
                }
            }

            // Copy chunked
            $copied = 0;
            $bar = $this->output->createProgressBar(count($candidates));
            $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %message%');

            foreach ($candidates as $t) {
                $bar->setMessage(str_pad($t, 35));
                if (!Schema::connection($sourceConn)->hasTable($t) || !Schema::connection($targetConn)->hasTable($t)) {
                    $bar->advance();
                    continue;
                }
                $tableCopied = 0;
                try {
                    DB::connection($sourceConn)->table($t)->orderBy($this->primaryKeyFor($sourceConn, $t))
                        ->chunk(500, function ($rows) use ($targetConn, $t, &$tableCopied, &$copied) {
                            $batch = array_map(fn ($r) => (array) $r, $rows->all());
                            if (!empty($batch)) {
                                DB::connection($targetConn)->table($t)->insert($batch);
                                $tableCopied += count($batch);
                                $copied += count($batch);
                            }
                        });
                } catch (\Throwable $e) {
                    $this->newLine();
                    $this->warn("  [copy-fail] {$t}: " . $e->getMessage());
                }
                $bar->advance();
            }
            $bar->finish();
            $this->newLine(2);
            $this->info("Clone selesai: {$copied} row ter-copy ke DB B.");
        } finally {
            DB::connection($targetConn)->statement('SET FOREIGN_KEY_CHECKS=1;');
        }

        return self::SUCCESS;
    }

    /** Cari primary key column untuk orderBy chunk. Default ke 'id'. */
    private function primaryKeyFor(string $conn, string $table): string
    {
        try {
            $rows = DB::connection($conn)->select(
                "SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'"
            );
            if (!empty($rows)) return $rows[0]->Column_name;
        } catch (\Throwable) {}
        return 'id';
    }
}

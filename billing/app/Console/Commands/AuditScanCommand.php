<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use App\Support\Features\Audit\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * AUDIT & ANTI-KECURANGAN: jalankan semua aturan deteksi per perusahaan → audit_findings (idempoten,
 * tanpa duplikat), notifikasi lonceng staf, lalu ringkasan WA harian ke audit_wa_numbers (sekali sehari
 * setelah audit_wa_digest_time). Dijadwalkan tiap jam (routes/console.php). Master: setting audit_enabled.
 */
class AuditScanCommand extends Command
{
    protected $signature = 'audit:scan {--no-digest : Jangan kirim ringkasan WA} {--digest-now : Kirim ringkasan WA sekarang (abaikan jam & batas harian)}';
    protected $description = 'Pindai temuan Audit & Anti-Kecurangan (diskon, pembatalan, tunai, setoran, invoice hilang, paket, referensi ganda) — semua perusahaan';

    public function handle(): int
    {
        if (!Audit::enabled()) {
            $this->warn('Audit & Anti-Kecurangan nonaktif (setting audit_enabled).');
            return self::SUCCESS;
        }

        $conns = CompanyContext::singleCompany()
            ? [CompanyContext::CONNECTION_A]
            : [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B];
        $original = DB::getDefaultConnection();
        $ctx = app(CompanyContext::class);
        $originalCompany = $ctx->id();

        foreach ($conns as $conn) {
            if (!config("database.connections.{$conn}")) continue;
            try {
                DB::setDefaultConnection($conn);
                config(['database.default' => $conn]);
                $ctx->set($conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A);
                if (!Audit::ready($conn)) {
                    $this->warn("[{$conn}] tabel audit_findings belum ada — dilewati.");
                    continue;
                }
                $r = Audit::scan(fn ($m) => $this->line("[{$conn}] {$m}"));
                $this->info("[{$conn}] {$r['new']} temuan baru" . ($r['errors'] ? ' · ' . count($r['errors']) . ' aturan gagal' : ''));

                if (!$this->option('no-digest')) {
                    $d = Audit::sendDigest((bool) $this->option('digest-now'));
                    if ($d['sent'] > 0) {
                        $this->info("[{$conn}] ringkasan WA terkirim ke {$d['sent']} nomor ({$d['findings']} temuan).");
                    } elseif ($d['skipped'] && $this->option('digest-now')) {
                        $this->line("[{$conn}] ringkasan WA dilewati: {$d['skipped']}");
                    }
                }
            } catch (\Throwable $e) {
                $this->error("[{$conn}] gagal: " . $e->getMessage());
                report($e);
            } finally {
                DB::setDefaultConnection($original);
                config(['database.default' => $original]);
                $ctx->set($originalCompany);
            }
        }
        return self::SUCCESS;
    }
}

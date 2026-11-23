<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use App\Support\Features\OwnerReport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Laporan Owner Otomatis.
 *  - Tanpa {period} (mode jadwal, dipanggil harian pada owner_report_send_time): hanya jalan bila
 *    owner_report_enabled=1; membuat laporan weekly bila hari ini = weekly_day dan/atau monthly bila
 *    tanggal hari ini = monthly_day, untuk tiap perusahaan, HANYA bila laporan periode itu belum ada.
 *  - Dengan {period} (weekly|monthly, manual): buat laporan periode terakhir yang lengkap untuk tiap
 *    perusahaan; dilewati bila sudah ada kecuali --force (buat ulang).
 * --send = kirim ke WA/email sesuai pengaturan.
 */
class OwnerReportCommand extends Command
{
    protected $signature = 'report:owner
        {period? : weekly|monthly (kosong = mode jadwal sesuai pengaturan)}
        {--send : Kirim ke WhatsApp/email owner}
        {--force : Buat ulang walau laporan periode itu sudah ada (hanya dengan {period})}';

    protected $description = 'Buat (dan kirim) Laporan Owner mingguan/bulanan untuk tiap perusahaan';

    public function handle(): int
    {
        $arg = $this->argument('period');
        if ($arg !== null && !in_array($arg, OwnerReport::PERIODS, true)) {
            $this->error('Periode harus weekly atau monthly.');
            return self::FAILURE;
        }

        if ($arg === null) {
            if (!OwnerReport::enabled()) {
                $this->line('Laporan Owner nonaktif (owner_report_enabled=0).');
                return self::SUCCESS;
            }
            $periods = OwnerReport::duePeriods();
            if (!$periods) {
                $this->line('Tidak ada laporan yang dijadwalkan hari ini.');
                return self::SUCCESS;
            }
            $force = false;
        } else {
            $periods = [$arg];
            $force = (bool) $this->option('force');
        }
        $send = (bool) $this->option('send');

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
                $ctx->set(OwnerReport::companyIdFor($conn));
                if (!OwnerReport::ready($conn)) {
                    $this->warn("[{$conn}] tabel owner_reports belum ada — dilewati.");
                    continue;
                }
                foreach ($periods as $period) {
                    if (!$force && OwnerReport::exists($period)) {
                        $this->line("[{$conn}] {$period}: laporan periode ini sudah ada — dilewati.");
                        continue;
                    }
                    $r = OwnerReport::generate($period, $send);
                    $this->info("[{$conn}] {$period} {$r->period_label}: {$r->status}" . ($r->error ? " ({$r->error})" : ''));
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

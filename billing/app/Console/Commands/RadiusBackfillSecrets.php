<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\CompanyContext;
use App\Services\RadiusService;
use Illuminate\Console\Command;

/**
 * Pastikan SEMUA pelanggan PPPoE (admin & reseller) punya secret di RADIUS.
 * Idempotent: syncCustomer upsert radcheck/radusergroup/radgroupreply. Lintas-DB A & B.
 *
 * Pakai: php artisan radius:backfill-secrets [--dry-run]
 */
class RadiusBackfillSecrets extends Command
{
    protected $signature = 'radius:backfill-secrets {--dry-run : hitung saja, tanpa menulis}';
    protected $description = 'Dorong secret PPPoE semua pelanggan (admin & reseller) ke RADIUS';

    public function handle(): int
    {
        $radius = app(RadiusService::class);
        if (!$radius->enabled()) { $this->error('RADIUS tidak aktif / belum dikonfigurasi.'); return self::FAILURE; }

        $dry = (bool) $this->option('dry-run');
        $total = 0; $synced = 0; $skip = 0;

        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            \DB::setDefaultConnection($conn);
            config(['database.default' => $conn]);

            Customer::on($conn)
                ->whereNotNull('pppoe_username')->where('pppoe_username', '!=', '')
                ->whereNotNull('pppoe_password')->where('pppoe_password', '!=', '')
                ->with('package')
                ->chunkById(300, function ($custs) use ($radius, $dry, &$total, &$synced, &$skip) {
                    foreach ($custs as $c) {
                        $total++;
                        if ($dry) { $skip++; continue; }
                        try { $radius->syncCustomer($c); $synced++; }
                        catch (\Throwable $e) { $skip++; $this->warn("gagal {$c->pppoe_username}: " . $e->getMessage()); }
                    }
                });
        }

        \DB::setDefaultConnection(CompanyContext::CONNECTION_A);
        config(['database.default' => CompanyContext::CONNECTION_A]);

        $this->info($dry
            ? "DRY-RUN: {$total} pelanggan PPPoE akan di-sync ke RADIUS."
            : "Selesai: {$total} pelanggan diproses, {$synced} ter-sync ke RADIUS, {$skip} dilewati/gagal.");
        return self::SUCCESS;
    }
}

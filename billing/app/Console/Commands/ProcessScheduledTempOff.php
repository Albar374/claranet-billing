<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\MikrotikDevice;
use App\Services\CompanyContext;
use App\Services\MikrotikService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProcessScheduledTempOff extends Command
{
    protected $signature   = 'customers:process-scheduled-temp-off';
    protected $description = 'Ubah profile Mikrotik ke ISOLIR untuk pelanggan off sementara yang jadwalnya sudah tiba (multi-DB)';

    public function handle(): int
    {
        $original = DB::getDefaultConnection();
        $totalProcessed = 0;

        try {
            foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
                try {
                    if (!config("database.connections.{$conn}")) {
                        continue;
                    }
                    // Cek koneksi sehat
                    DB::connection($conn)->getPdo();

                    DB::setDefaultConnection($conn);
                    config(['database.default' => $conn]);

                    $this->info("=== [{$conn}] memproses pelanggan ===");
                    $totalProcessed += $this->processForCurrentDb();
                } catch (\Throwable $e) {
                    $this->warn("[{$conn}] Skip: {$e->getMessage()}");
                }
            }
        } finally {
            DB::setDefaultConnection($original);
            config(['database.default' => $original]);
        }

        $this->newLine();
        $this->info("Selesai. Total diproses (semua perusahaan): {$totalProcessed} pelanggan.");
        return self::SUCCESS;
    }

    /**
     * Memproses pelanggan off_sementara yang sudah jatuh tempo di DB aktif saat ini.
     * Return jumlah pelanggan yang diproses.
     */
    private function processForCurrentDb(): int
    {
        $customers = Customer::whereNotNull('temp_off_scheduled_at')
            ->whereDate('temp_off_scheduled_at', '<=', today())
            ->where('status', 'off_sementara')
            ->with('mikrotikDevice')
            ->get();

        if ($customers->isEmpty()) {
            $this->info('  Tidak ada pelanggan yang perlu diproses.');
            return 0;
        }

        $service = new MikrotikService();

        foreach ($customers as $customer) {
            try {
                $customer->update(['service_status' => 'isolir', 'temp_off_scheduled_at' => null]);

                // Tentukan tipe koneksi: static (punya IP, tanpa PPPoE) di-isolir via address-list.
                $isStatic = $customer->connection_type === 'static'
                    || (empty($customer->pppoe_username) && !empty($customer->ip_address));
                $devices = $customer->mikrotikDevice
                    ? collect([$customer->mikrotikDevice])
                    : MikrotikDevice::where('is_active', true)->get();

                if ($isStatic && $customer->ip_address) {
                    $changed = false;
                    foreach ($devices as $dev) {
                        try {
                            if ($service->connect($dev)) {
                                // Static isolir: masuk ISOLIR, keluar localnet
                                if ($service->applyStaticAddressList($customer->ip_address, false, $customer->name)) $changed = true;
                                $service->disconnect();
                            }
                        } catch (\Throwable) {}
                    }
                    $status = $changed ? 'ISOLIR (static) diterapkan' : 'gagal/tidak ditemukan di Mikrotik';
                    $this->info("  {$customer->name} (Static: {$customer->ip_address}) — {$status}");
                } elseif ($customer->pppoe_username) {
                    // Skema isolir RADIUS (ADMIN only; reseller pakai MikroTik). isolir()
                    // internal sudah guard reseller + putus sesi.
                    app(\App\Services\RadiusService::class)->isolir($customer);
                    $changed = false;
                    foreach ($devices as $dev) {
                        try {
                            if ($service->connect($dev)) {
                                if ($service->setUserProfile($customer->pppoe_username, 'ISOLIR')) $changed = true;
                                $service->disconnect();
                            }
                        } catch (\Throwable) {}
                    }
                    $status = $changed ? 'ISOLIR diterapkan' : 'gagal/tidak ditemukan di Mikrotik';
                    $this->info("  {$customer->name} (PPPoE: {$customer->pppoe_username}) — {$status}");
                } else {
                    $this->info("  {$customer->name} — tanpa PPPoE/IP, status off sementara dicatat.");
                }
            } catch (\Throwable $e) {
                $this->error("  Gagal proses {$customer->name}: {$e->getMessage()}");
            }
        }

        return $customers->count();
    }
}

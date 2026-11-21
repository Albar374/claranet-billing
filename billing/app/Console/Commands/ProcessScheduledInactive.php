<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\OltDevice;
use App\Services\OltService;
use App\Services\WhatsappService;
use Illuminate\Console\Command;

class ProcessScheduledInactive extends Command
{
    protected $signature   = 'customers:process-scheduled-inactive';
    protected $description = 'Nonaktifkan pelanggan yang jadwal inactive-nya sudah tiba';

    public function handle(): int
    {
        $wa = app(WhatsappService::class);
        $totalProcessed = 0;
        $original = \DB::getDefaultConnection();

        // Proses ke kedua DB (Perusahaan A + B). Cron CLI default = mysql,
        // tanpa loop ini customer Perusahaan B tidak akan pernah ter-nonaktif.
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try {
                \DB::setDefaultConnection($conn);
                config(['database.default' => $conn]);

                $customers = Customer::whereNotNull('inactive_scheduled_at')
                    ->whereDate('inactive_scheduled_at', '<=', today())
                    ->where('status', '!=', 'inactive')
                    ->with(['mikrotikDevice', 'oltDevice'])
                    ->get();

                if ($customers->isEmpty()) {
                    continue;
                }

                $this->info("[{$conn}] Memproses {$customers->count()} pelanggan…");

        foreach ($customers as $customer) {
            try {
                $customer->update(['status' => 'inactive', 'service_status' => 'aktif', 'inactive_scheduled_at' => null]);

                // Off permanen → HAPUS dari MikroTik. PPPoE: hapus secret. Static: hapus Simple Queue.
                $isStatic = $customer->connection_type === 'static'
                    || (empty($customer->pppoe_username) && !empty($customer->ip_address));

                if ($isStatic) {
                    $queueName = $customer->customer_id ?: ('static-' . $customer->id);
                    $svc = new \App\Services\MikrotikService();
                    $devices = $customer->mikrotikDevice
                        ? collect([$customer->mikrotikDevice])
                        : \App\Models\MikrotikDevice::where('is_active', true)->get();
                    foreach ($devices as $dev) {
                        try {
                            if ($svc->connect($dev)) {
                                $svc->deleteSimpleQueue($queueName);
                                $svc->disconnect();
                            }
                        } catch (\Throwable) {}
                    }
                } elseif ($customer->pppoe_username) {
                    $device = $customer->mikrotikDevice;
                    if ($device) {
                        try {
                            $api = new \App\Services\RouterosAPI();
                            if ($api->connect($device->host, $device->username, $device->password)) {
                                $api->comm('/ppp/secret/remove', ['.id' => $api->comm(
                                    '/ppp/secret/getall', ['?name' => $customer->pppoe_username]
                                )[0]['.id'] ?? null]);
                                $api->disconnect();
                            }
                        } catch (\Throwable) {}
                    }
                }

                // Hapus ONT dari OLT
                if ($customer->olt_device_id && $customer->olt_port && $customer->olt_ont_id) {
                    try {
                        $olt = new OltService();
                        $oltDevice = $customer->oltDevice;
                        if ($oltDevice && $olt->connect($oltDevice)) {
                            $olt->unregisterOnt($customer->olt_port, $customer->olt_ont_id);
                            $olt->disconnect();
                            $this->info("  ONT {$customer->olt_ont_id} dihapus dari OLT {$oltDevice->name}");
                        }
                    } catch (\Throwable) {}
                }

                // Kirim notifikasi WA
                try {
                    $wa->sendCustomerStatusNotification($customer, 'customer_inactive');
                } catch (\Throwable) {}

                $this->info("Dinonaktifkan: {$customer->name} (ID: {$customer->customer_id})");
                $totalProcessed++;
            } catch (\Throwable $e) {
                $this->error("Gagal nonaktifkan {$customer->name}: {$e->getMessage()}");
            }
        }
            } catch (\Throwable $e) {
                $this->warn("[{$conn}] Skip: " . $e->getMessage());
            }
        }

        \DB::setDefaultConnection($original);
        config(['database.default' => $original]);

        $this->newLine();
        $this->info("Selesai. Total dinonaktifkan: {$totalProcessed} pelanggan (kedua DB).");
        return self::SUCCESS;
    }
}

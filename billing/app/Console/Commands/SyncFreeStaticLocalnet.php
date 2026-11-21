<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\MikrotikDevice;
use App\Services\CompanyContext;
use App\Services\MikrotikService;
use Illuminate\Console\Command;

/**
 * Masukkan IP pelanggan FREE (paket gratis, harga 0) yang berkoneksi STATIC ke
 * firewall address-list 'localnet' di MikroTik — untuk pelanggan admin/ISP MAUPUN
 * reseller.
 *
 * Kenapa perlu: IP static normalnya masuk localnet lewat sinkronisasi pelanggan
 * aktif (mikrotikSyncSimpleQueue). Pelanggan free tidak punya invoice sehingga
 * sering tidak pernah memicu sinkron itu → IP-nya tidak masuk localnet → tidak
 * dapat internet. Command ini menambal (backfill) hal tersebut.
 *
 * Hanya pelanggan: status=active, service_status != isolir, punya ip_address,
 * koneksi static, paket harga 0, dan punya mikrotik_device_id.
 *
 * Default: preview. Pakai --apply untuk benar-benar menulis ke MikroTik.
 * Aditif & idempotent (addToAddressList cek duplikat).
 */
class SyncFreeStaticLocalnet extends Command
{
    protected $signature = 'customers:sync-free-localnet
        {--apply : Tulis ke MikroTik (tanpa flag ini hanya preview)}
        {--company=both : DB target: a, b, atau both}';

    protected $description = 'Masukkan IP pelanggan free (static) ke address-list localnet di MikroTik (admin & reseller)';

    public function handle(): int
    {
        $apply   = (bool) $this->option('apply');
        $company = strtolower((string) $this->option('company'));
        $conns   = match ($company) {
            'a'     => [CompanyContext::CONNECTION_A],
            'b'     => [CompanyContext::CONNECTION_B],
            default => [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B],
        };

        $this->info($apply ? '== MODE APPLY (menulis ke MikroTik) ==' : '== MODE PREVIEW (pakai --apply utk eksekusi) ==');

        $totCandidates = 0; $totDone = 0; $totFail = 0; $totSkipNoDev = 0;

        foreach ($conns as $conn) {
            $this->newLine();
            $this->line("---- DB: {$conn} ----");

            try {
                // Pelanggan free static aktif, dikelompokkan per mikrotik_device_id.
                $customers = Customer::on($conn)
                    ->where('status', 'active')
                    ->where(fn ($q) => $q->whereNull('service_status')->orWhere('service_status', '!=', 'isolir'))
                    ->whereNotNull('ip_address')
                    ->where(fn ($q) => $q->where('connection_type', 'static')
                        ->orWhere(fn ($w) => $w->whereNull('pppoe_username')->whereNotNull('ip_address')))
                    ->whereHas('package', fn ($q) => $q->where('price', 0))
                    ->with(['package:id,name,price', 'reseller:id,name'])
                    ->get(['id', 'customer_id', 'name', 'ip_address', 'connection_type', 'pppoe_username', 'service_status', 'package_id', 'reseller_id', 'mikrotik_device_id']);

                $totCandidates += $customers->count();

                // Pisahkan yang tidak punya device
                [$withDev, $noDev] = $customers->partition(fn ($c) => !empty($c->mikrotik_device_id));
                $totSkipNoDev += $noDev->count();
                foreach ($noDev as $c) {
                    $this->warn("  SKIP {$c->customer_id} {$c->name} (IP {$c->ip_address}) — belum punya MikroTik device");
                }

                // Group per device → connect sekali per router
                $byDevice = $withDev->groupBy('mikrotik_device_id');
                foreach ($byDevice as $deviceId => $custs) {
                    $device = MikrotikDevice::on($conn)->find($deviceId);
                    $devName = $device?->name ?? "device#{$deviceId}";

                    if (!$device) {
                        $this->warn("  SKIP {$custs->count()} pelanggan — device#{$deviceId} tidak ditemukan");
                        $totFail += $custs->count();
                        continue;
                    }

                    $scope = $device->reseller_id ? "reseller:{$device->reseller_id}" : 'admin';
                    $this->line("  • {$devName} ({$scope}) — {$custs->count()} IP free static");

                    $svc = null;
                    if ($apply) {
                        $svc = new MikrotikService();
                        if (!$svc->connect($device)) {
                            $this->error("    gagal connect: " . ($svc->getLastError() ?: 'unknown'));
                            $totFail += $custs->count();
                            continue;
                        }
                    }

                    foreach ($custs as $c) {
                        if (!$apply) {
                            $this->line("      [preview] {$c->customer_id} {$c->name} → localnet {$c->ip_address}");
                            $totDone++;
                            continue;
                        }
                        $ok = $svc->addToAddressList(MikrotikService::LIST_ACTIVE, $c->ip_address, $c->name);
                        if ($ok) {
                            $totDone++;
                        } else {
                            $totFail++;
                            $this->error("      GAGAL {$c->customer_id} {$c->ip_address}: " . ($svc->getLastError() ?: 'unknown'));
                        }
                    }

                    if ($svc) $svc->disconnect();
                }
            } catch (\Throwable $e) {
                $this->error("  {$conn} error: " . $e->getMessage());
            }
        }

        $this->newLine();
        $this->info(sprintf(
            'Selesai. Kandidat: %d, %s: %d, gagal: %d, tanpa device: %d.',
            $totCandidates, $apply ? 'masuk localnet' : 'akan dimasukkan', $totDone, $totFail, $totSkipNoDev
        ));
        if (!$apply && $totDone > 0) {
            $this->warn('Jalankan ulang dengan --apply untuk menulis ke MikroTik.');
        }

        return self::SUCCESS;
    }
}

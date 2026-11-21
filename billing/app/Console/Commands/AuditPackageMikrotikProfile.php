<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Package;
use App\Models\PppoeProfile;
use App\Services\CompanyContext;
use Illuminate\Console\Command;

class AuditPackageMikrotikProfile extends Command
{
    protected $signature   = 'mikrotik:audit-profile {--reseller-id= : Filter paket per reseller}';
    protected $description = 'Audit paket: cek mana yang mikrotik_profile-nya kosong / tidak ada PppoeProfile match-nya';

    public function handle(): int
    {
        $resellerId = (int) $this->option('reseller-id') ?: null;

        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            $this->newLine();
            $this->line("===== Connection: <fg=cyan>{$conn}</> =====");

            $pkgs = Package::on($conn)
                ->when($resellerId, fn($q) => $q->where('reseller_id', $resellerId))
                ->orderBy('reseller_id')->orderBy('name')->get();

            if ($pkgs->isEmpty()) {
                $this->warn("Tidak ada paket di {$conn}.");
                continue;
            }

            $emptyProfile = [];
            $noDbProfile  = [];
            $okProfile    = [];

            foreach ($pkgs as $p) {
                $custCount = Customer::on($conn)->where('package_id', $p->id)->count();
                $row = [
                    'id'        => $p->id,
                    'reseller'  => $p->reseller_id ?: '-',
                    'name'      => $p->name,
                    'profile'   => $p->mikrotik_profile,
                    'customers' => $custCount,
                ];
                if (empty($p->mikrotik_profile)) {
                    $emptyProfile[] = $row;
                } else {
                    $dbProf = PppoeProfile::on($conn)->where('name', $p->mikrotik_profile)->first();
                    if (!$dbProf) {
                        $noDbProfile[] = $row;
                    } else {
                        $okProfile[] = $row + ['rate_limit' => $dbProf->rate_limit];
                    }
                }
            }

            if ($emptyProfile) {
                $this->error("\n[!] Paket TANPA mikrotik_profile (akan di-skip saat sync):");
                $this->table(['ID', 'Reseller', 'Nama Paket', 'Profile', '#Pelanggan'], array_map(fn($r) => [$r['id'], $r['reseller'], $r['name'], '<KOSONG>', $r['customers']], $emptyProfile));
            }
            if ($noDbProfile) {
                $this->warn("\n[!] Paket dengan profile yang TIDAK ADA di PppoeProfile (perlu di-create profile di billing):");
                $this->table(['ID', 'Reseller', 'Nama Paket', 'Profile', '#Pelanggan'], array_map(fn($r) => [$r['id'], $r['reseller'], $r['name'], $r['profile'], $r['customers']], $noDbProfile));
            }
            if ($okProfile) {
                $this->info("\n[✓] Paket dengan profile valid (siap sync):");
                $this->table(['ID', 'Reseller', 'Nama Paket', 'Profile', 'Rate Limit', '#Pelanggan'], array_map(fn($r) => [$r['id'], $r['reseller'], $r['name'], $r['profile'], $r['rate_limit'], $r['customers']], $okProfile));
            }
        }

        $this->newLine();
        $this->info('Audit selesai. Paket dengan profile valid akan ter-sync dengan benar. Paket bermasalah perlu di-fix sebelum sync.');
        return Command::SUCCESS;
    }
}

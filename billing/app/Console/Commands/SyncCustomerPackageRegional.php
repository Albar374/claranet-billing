<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Package;
use App\Services\CompanyContext;
use Illuminate\Console\Command;

/**
 * Samakan paket pelanggan ISP dengan regional pelanggannya.
 *
 * Banyak paket bernama sama tapi beda regional. Kalau pelanggan regional X tapi
 * package_id-nya menunjuk paket regional Y, profile/harga MikroTik bisa tertukar.
 * Command ini, untuk setiap pelanggan ISP (reseller_id NULL) yang regional-nya
 * di-set: kalau paketnya berada di regional lain, cari paket bernama SAMA di
 * regional pelanggan lalu pindahkan package_id ke paket tersebut.
 *
 * Aturan:
 *  - Pelanggan reseller         → dilewati (tidak pakai regional).
 *  - Pelanggan tanpa regional   → dilewati (tidak ada acuan).
 *  - Paket tanpa regional (free/official) → dibiarkan (valid lintas regional).
 *  - Paket sudah se-regional    → OK, tidak diubah.
 *  - Paket beda regional + ada padanan se-regional → dipindah.
 *  - Paket beda regional + TIDAK ada padanan → dilaporkan (tidak bisa otomatis).
 *
 * Default: preview saja (tidak mengubah). Pakai --apply untuk benar-benar menyimpan.
 * Idempotent — aman diulang.
 */
class SyncCustomerPackageRegional extends Command
{
    protected $signature = 'customers:sync-package-regional
        {--apply : Simpan perubahan (tanpa flag ini hanya preview)}
        {--company=both : DB target: a, b, atau both}';

    protected $description = 'Pindahkan paket pelanggan ISP ke paket bernama sama yang se-regional dengan pelanggannya';

    public function handle(): int
    {
        $apply   = (bool) $this->option('apply');
        $company = strtolower((string) $this->option('company'));
        $conns   = match ($company) {
            'a'     => [CompanyContext::CONNECTION_A],
            'b'     => [CompanyContext::CONNECTION_B],
            default => [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B],
        };

        $this->info($apply ? '== MODE APPLY (menyimpan perubahan) ==' : '== MODE PREVIEW (tidak mengubah, pakai --apply utk simpan) ==');

        $totFixed = 0; $totUnfixable = 0; $totOk = 0; $totSkip = 0;

        foreach ($conns as $conn) {
            $this->newLine();
            $this->line("---- DB: {$conn} ----");

            try {
                // Cache paket per (regional_id, nama lower) utk pencarian padanan cepat.
                $packagesByRegionName = Package::on($conn)
                    ->whereNull('reseller_id')
                    ->where('is_active', true)
                    ->get(['id', 'name', 'regional_id'])
                    ->groupBy(fn ($p) => $p->regional_id . '|' . mb_strtolower(trim($p->name)));

                $rows = [];

                Customer::on($conn)
                    ->whereNull('reseller_id')
                    ->whereNotNull('regional_id')
                    ->whereNotNull('package_id')
                    ->with(['package:id,name,regional_id', 'regional:id,name'])
                    ->chunkById(500, function ($customers) use (
                        $conn, $apply, $packagesByRegionName, &$rows,
                        &$totFixed, &$totUnfixable, &$totOk, &$totSkip
                    ) {
                        foreach ($customers as $c) {
                            $pkg = $c->package;
                            if (!$pkg) { $totSkip++; continue; }

                            // Paket tanpa regional → valid lintas regional, biarkan.
                            if (!$pkg->regional_id) { $totSkip++; continue; }

                            // Sudah se-regional → OK.
                            if ((int) $pkg->regional_id === (int) $c->regional_id) { $totOk++; continue; }

                            // Mismatch — cari padanan bernama sama di regional pelanggan.
                            $key     = $c->regional_id . '|' . mb_strtolower(trim($pkg->name));
                            $matches = $packagesByRegionName->get($key);
                            $target  = $matches?->first();

                            if (!$target) {
                                $totUnfixable++;
                                $rows[] = [$c->customer_id, mb_strimwidth($c->name, 0, 20, '…'),
                                    $c->regional?->name ?? $c->regional_id,
                                    $pkg->name . ' [reg ' . $pkg->regional_id . ']',
                                    'TIDAK ADA padanan'];
                                continue;
                            }

                            $totFixed++;
                            $rows[] = [$c->customer_id, mb_strimwidth($c->name, 0, 20, '…'),
                                $c->regional?->name ?? $c->regional_id,
                                $pkg->name . ' [reg ' . $pkg->regional_id . ']',
                                '→ paket#' . $target->id . ' [reg ' . $target->regional_id . ']'];

                            if ($apply) {
                                Customer::on($conn)->whereKey($c->id)->update(['package_id' => $target->id]);
                            }
                        }
                    });

                if ($rows) {
                    $this->table(['ID Plg', 'Nama', 'Regional Plg', 'Paket Lama', 'Aksi'], $rows);
                } else {
                    $this->line('  (tidak ada mismatch)');
                }
            } catch (\Throwable $e) {
                $this->error("  {$conn} error: " . $e->getMessage());
            }
        }

        $this->newLine();
        $this->info(sprintf(
            'Selesai. %s: %d, sudah benar: %d, dilewati: %d, tak bisa otomatis: %d.',
            $apply ? 'Dipindah' : 'Akan dipindah',
            $totFixed, $totOk, $totSkip, $totUnfixable
        ));
        if (!$apply && $totFixed > 0) {
            $this->warn('Jalankan ulang dengan --apply untuk menyimpan perubahan.');
        }
        if ($totUnfixable > 0) {
            $this->warn("$totUnfixable pelanggan tidak punya paket bernama sama di regionalnya — perlu dibuatkan paketnya dulu atau perbaiki manual.");
        }

        return self::SUCCESS;
    }
}

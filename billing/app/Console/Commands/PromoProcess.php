<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PromoCredit;
use App\Models\PromoReferral;
use App\Support\Features\Promo;
use Illuminate\Console\Command;

/**
 * Jaring pengaman fitur PROMO (harian):
 *  1. Referral pending yang invoice yang-diajak sudah lunas (mis. lunas lewat jalur raw/bulk
 *     yang tidak memicu event model) → beri reward pengajak.
 *  2. Kredit promo pending → potongkan ke invoice belum lunas (invoice bulanan dibuat lewat
 *     raw insert sehingga tidak memicu hook Invoice::created).
 */
class PromoProcess extends Command
{
    protected $signature = 'promo:process {--dry-run : Hanya tampilkan, tanpa mengubah data}';
    protected $description = 'Proses reward referral tertunda & potong kredit promo ke invoice belum lunas';

    public function handle(): int
    {
        if (!Promo::ready()) {
            $this->warn('Tabel promo belum ada — jalankan migrate.');
            return self::SUCCESS;
        }
        $dry = (bool) $this->option('dry-run');

        $rewarded = 0;
        PromoReferral::where('status', 'pending')->orderBy('id')->chunkById(200, function ($refs) use ($dry, &$rewarded) {
            foreach ($refs as $ref) {
                try {
                    $paid = Invoice::on($ref->conn)->where('customer_id', $ref->referee_customer_id)
                        ->where('status', 'paid')->where('paid_amount', '>', 0)->exists();
                    $installedMode = (string) Promo::setting('promo_referral_trigger') === 'installed';
                    if (!$paid && !$installedMode) continue;
                    $r = Promo::rewardReferral($ref, null, $dry);
                    if ($r) { $rewarded++; $this->line(($dry ? '[dry] ' : '') . "Referral #{$ref->id}: {$r}"); }
                } catch (\Throwable $e) {
                    $this->error("Referral #{$ref->id}: " . $e->getMessage());
                }
            }
        });

        $applied = 0.0;
        $pairs = PromoCredit::where('status', 'pending')->where('amount', '>', 0)
            ->select('conn', 'customer_id')->distinct()->get();
        foreach ($pairs as $p) {
            try {
                $c = Customer::on($p->conn)->find($p->customer_id);
                if (!$c) continue;
                $amt = Promo::applyCredits($c, null, $dry);
                if ($amt > 0) {
                    $applied += $amt;
                    $this->line(($dry ? '[dry] ' : '') . "Kredit {$c->name}: " . Promo::rupiah($amt));
                }
            } catch (\Throwable $e) {
                $this->error("Kredit {$p->conn}#{$p->customer_id}: " . $e->getMessage());
            }
        }

        $this->info(($dry ? '[DRY-RUN] ' : '') . "Reward referral: {$rewarded}; kredit dipotong: " . Promo::rupiah($applied));
        return self::SUCCESS;
    }
}

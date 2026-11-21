<?php

namespace App\Support;

use App\Models\Reseller;
use App\Models\ResellerDeposit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ringkasan "Setoran Mitra" untuk widget dashboard kemitraan (web & native).
 * null = belum ada reseller mode setoran (widget tidak ditampilkan) / tabel belum dimigrasi.
 */
class ResellerSetoranDashboard
{
    /**
     * @param array|null $resellerIds batas reseller (safe_reseller_ids()); null = semua.
     * @return array{resellers:int,pending:int,pending_amount:int,outstanding:int}|null
     */
    public static function summary(?array $resellerIds = null): ?array
    {
        try {
            if (!class_exists(ResellerSetoran::class) || !class_exists(ResellerDeposit::class)) return null;
            if (!Schema::hasColumn('resellers', 'revenue_mode') || !Schema::hasTable('reseller_deposits')) return null;

            $setoran = Reseller::where('revenue_mode', 'setoran')
                ->when($resellerIds !== null, fn ($q) => $q->whereIn('id', $resellerIds ?: [0]))
                ->get();
            if ($setoran->isEmpty()) return null;

            $pendingQ = ResellerDeposit::where('status', 'pending')
                ->when($resellerIds !== null, fn ($q) => $q->whereIn('reseller_id', $resellerIds ?: [0]));

            // Sisa setoran dihitung per reseller/periode (berat) → cache singkat.
            $key = 'setoran-dash:' . DB::getDefaultConnection() . ':' . md5(json_encode($resellerIds));
            $outstanding = (int) Cache::remember($key, 300, function () use ($setoran) {
                $sum = 0;
                foreach ($setoran as $r) {
                    try {
                        $sum += (int) ResellerSetoran::outstandingTotal($r);
                    } catch (\Throwable) {
                    }
                }
                return $sum;
            });

            return [
                'resellers'      => $setoran->count(),
                'pending'        => (int) (clone $pendingQ)->count(),
                'pending_amount' => (int) round((float) (clone $pendingQ)->sum('amount')),
                'outstanding'    => $outstanding,
            ];
        } catch (\Throwable $e) {
            \Log::warning('[Setoran dashboard] ' . $e->getMessage());
            return null;
        }
    }
}

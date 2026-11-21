<?php

namespace App\Observers;

use App\Services\CompanyContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Mirror ODP (pinned ke `mysql`) ke `mysql_b` dengan id yang sama.
 *
 * ODP dipakai bersama A & B (satu peta infrastruktur). Model di-pin ke DB A
 * sebagai sumber tunggal; peta selalu membaca dari A. Mirror ke DB B HANYA
 * dibutuhkan agar FK per-perusahaan yang mereference odps tetap valid di B
 * (customers.odp_id, prospect_customers.odp_id, tickets.odp_id,
 * relocation_tickets.new_odp_id).
 *
 * Kolom FK yang menunjuk tabel PER-PERUSAHAAN (odc_id, zone_id, reseller_id)
 * di-NULL-kan pada salinan B — di B tabel odcs/zones/resellers punya baris
 * berbeda, dan kolom itu hanya dipakai untuk tampilan peta yang selalu dibaca
 * dari A. Kolom non-FK (nama, koordinat, kapasitas, dll) disalin apa adanya.
 */
class OdpMirrorObserver
{
    /** Kolom FK ke tabel per-perusahaan yang harus di-NULL-kan di salinan B. */
    private const NULL_ON_MIRROR = ['odc_id', 'zone_id', 'reseller_id'];

    public function saved(Model $model): void
    {
        try {
            $row = $model->getAttributes();
            foreach (self::NULL_ON_MIRROR as $col) {
                if (array_key_exists($col, $row)) {
                    $row[$col] = null;
                }
            }
            DB::connection(CompanyContext::CONNECTION_B)
                ->table($model->getTable())
                ->updateOrInsert(['id' => $model->getKey()], $row);
        } catch (\Throwable $e) {
            Log::warning('[OdpMirror] Gagal mirror save ke DB B', [
                'id'    => $model->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function deleted(Model $model): void
    {
        try {
            DB::connection(CompanyContext::CONNECTION_B)
                ->table($model->getTable())
                ->where('id', $model->getKey())
                ->delete();
        } catch (\Throwable $e) {
            Log::warning('[OdpMirror] Gagal mirror delete ke DB B', [
                'id'    => $model->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}

<?php

namespace App\Observers;

use App\Services\CompanyContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Mirror DUA-ARAH untuk konfigurasi jaringan yang dipakai bersama Perusahaan A
 * & B: OLT, MikroTik, PPPoE Profile, Paket, Regional, IP Pool.
 *
 * Beda dari InventoryMirrorObserver (satu arah A→B, model di-pin ke mysql):
 * model-model di sini TIDAK di-pin koneksi — mereka ikut koneksi default yang
 * di-switch SetCompanyContext. Jadi observer menulis ke koneksi LAWAN dari
 * tempat baris disimpan (edit di A → tulis B, edit di B → tulis A).
 *
 * LOOP-SAFE tanpa flag: mirror memakai raw query builder
 * (DB::connection()->table()) yang TIDAK memicu Eloquent event, sehingga tidak
 * ada mirror balik. Sama seperti mekanisme InventoryMirrorObserver.
 *
 * Cakupan: HANYA baris admin/perusahaan (reseller_id IS NULL). Baris milik
 * reseller tetap per-DB (FK reseller_id → resellers berbeda tiap perusahaan).
 */
class SharedConfigMirrorObserver
{
    /**
     * Kolom FK yang menunjuk tabel PER-DB (bukan shared) sehingga id-nya tidak
     * valid di DB lawan → SELALU di-NULL saat mirror. Key = nama tabel.
     */
    private const NULL_COLUMNS = [
        'olt_devices' => ['router_id'], // network_routers per-DB (tidak disinkron)
        // regionals/zones.regional_id: regionals tanpa reseller_id (semua admin,
        // selalu ikut sinkron) → aman dibiarkan.
    ];

    /**
     * Kolom FK ke tabel SHARED yang punya scope reseller (zones): dipertahankan
     * HANYA bila baris yang dirujuk = admin (ada di DB target). Bila menunjuk
     * zona milik reseller (tak disinkron) → di-NULL agar tak langgar FK.
     */
    private const SHARED_FK = ['zone_id' => 'zones'];

    /** Koneksi lawan dari tempat model disimpan. */
    private function targetConnection(Model $model): string
    {
        return $model->getConnectionName() === CompanyContext::CONNECTION_B
            ? CompanyContext::CONNECTION_A
            : CompanyContext::CONNECTION_B;
    }

    /** Hanya baris admin (reseller_id NULL) yang disinkron. */
    private function isAdminRow(Model $model): bool
    {
        return $model->getAttribute('reseller_id') === null;
    }

    public function saved(Model $model): void
    {
        if (!$this->isAdminRow($model)) return;

        try {
            $table  = $model->getTable();
            $attrs  = $model->getAttributes();
            $target = $this->targetConnection($model);

            // NULL-kan kolom FK per-DB agar tidak melanggar FK di DB lawan.
            foreach (self::NULL_COLUMNS[$table] ?? [] as $col) {
                if (array_key_exists($col, $attrs)) $attrs[$col] = null;
            }

            // Kolom FK ke tabel shared ber-scope reseller (zone_id): pertahankan
            // hanya bila baris rujukan ada sebagai admin di DB target.
            foreach (self::SHARED_FK as $col => $refTable) {
                if (empty($attrs[$col] ?? null)) continue;
                $isSharedAdmin = DB::connection($target)->table($refTable)
                    ->where('id', $attrs[$col])->whereNull('reseller_id')->exists();
                if (!$isSharedAdmin) $attrs[$col] = null;
            }

            // GUARD: baris admin & reseller berbagi tabel + sekuens id yang sama,
            // jadi id baris admin di satu DB bisa BENTROK dengan id baris milik
            // reseller di DB lawan. updateOrInsert yang hanya match by id akan
            // menimpa baris reseller (reseller_id → NULL) → "router reseller jadi
            // umum". Bila id tujuan sudah dipakai baris reseller, JANGAN timpa.
            $existing = DB::connection($target)->table($table)
                ->where('id', $model->getKey())->first();
            if ($existing !== null && ($existing->reseller_id ?? null) !== null) {
                Log::warning('[SharedConfigMirror] Lewati mirror: id bentrok dengan baris reseller di DB lawan', [
                    'table'       => $table,
                    'id'          => $model->getKey(),
                    'reseller_id' => $existing->reseller_id,
                ]);
                return;
            }

            DB::connection($target)
                ->table($table)
                ->updateOrInsert(['id' => $model->getKey()], $attrs);
        } catch (\Throwable $e) {
            Log::warning('[SharedConfigMirror] Gagal mirror save', [
                'table' => $model->getTable(),
                'id'    => $model->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function deleted(Model $model): void
    {
        if (!$this->isAdminRow($model)) return;

        try {
            // Hanya hapus baris ADMIN di DB lawan. whereNull('reseller_id')
            // mencegah penghapusan router milik reseller yang kebetulan berbagi id.
            DB::connection($this->targetConnection($model))
                ->table($model->getTable())
                ->where('id', $model->getKey())
                ->whereNull('reseller_id')
                ->delete();
        } catch (\Throwable $e) {
            Log::warning('[SharedConfigMirror] Gagal mirror delete', [
                'table' => $model->getTable(),
                'id'    => $model->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}

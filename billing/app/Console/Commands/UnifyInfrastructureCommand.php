<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Satukan infrastruktur peta jaringan Perusahaan A & B menjadi satu set bersama.
 *
 * Strategi (keputusan user: GABUNGKAN A + B):
 *  - DB A (mysql) = basis kanonik. ID A DIPERTAHANKAN → tautan pelanggan A
 *    (customers.odp_id) tidak putus.
 *  - Baris infra khusus B disalin ke A dengan ID BARU (anti-tabrakan), dengan
 *    remap referensi internal (odp.odc_id, router.pop_id, fiber from/to + cores).
 *    Kolom FK ke tabel per-perusahaan (zone_id, reseller_id) di-NULL-kan.
 *  - Setelah A memuat gabungan, DB B dibangun ulang: odps di-mirror dari A
 *    (untuk FK customers.odp_id di B); tabel infra lain di B dikosongkan
 *    (model sudah pinned ke A, jadi salinan B tak terpakai).
 *
 * Idempotent-guard: kalau odps di B sudah = mirror A (id identik), dianggap
 * sudah tergabung → batal, kecuali --force.
 *
 * OLT (olt_devices) TIDAK disentuh — sudah di-mirror dua arah dgn id konsisten.
 */
class UnifyInfrastructureCommand extends Command
{
    protected $signature = 'app:unify-infrastructure {--dry-run : Tampilkan rencana tanpa menulis} {--force : Jalankan walau terdeteksi sudah tergabung}';
    protected $description = 'Gabungkan infrastruktur peta (ODC/ODP/POP/Router/FiberLink/JB) Perusahaan A & B menjadi satu set bersama';

    private const A = 'mysql';
    private const B = CompanyContext::CONNECTION_B;

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $a   = DB::connection(self::A);
        $b   = DB::connection(self::B);

        // Guard: sudah tergabung? (odps B identik id-nya dengan A)
        $aOdpIds = $a->table('odps')->orderBy('id')->pluck('id')->all();
        $bOdpIds = $b->table('odps')->orderBy('id')->pluck('id')->all();
        if (! $this->option('force') && $aOdpIds === $bOdpIds && ! empty($aOdpIds)) {
            $this->warn('Terdeteksi infrastruktur sudah tergabung (odps A == B). Gunakan --force untuk paksa jalan.');
            return self::SUCCESS;
        }

        $this->info($dry ? '=== DRY RUN (tidak menulis) ===' : '=== MENJALANKAN penggabungan ===');

        // Ambil baris khusus B (yang akan disalin ke A dengan id baru).
        $bOdcs    = $b->table('odcs')->get();
        $bPops    = $b->table('pops')->get();
        $bRouters = $b->table('network_routers')->get();
        $bOdps    = $b->table('odps')->get();
        $bJbs     = $b->table('joint_boxes')->get();
        $bFibers  = $b->table('fiber_links')->get();

        $this->line("Data B → disalin ke A: odcs={$bOdcs->count()}, pops={$bPops->count()}, routers={$bRouters->count()}, odps={$bOdps->count()}, joint_boxes={$bJbs->count()}, fiber_links={$bFibers->count()}");

        // Peta id lama(B) → id baru(A) per tipe.
        $mapOdc = []; $mapPop = []; $mapRouter = []; $mapOdp = []; $mapJb = [];

        // Counter id baru = max id A saat ini + 1 (per tabel).
        $nextId = fn (string $table) => ((int) $a->table($table)->max('id')) + 1;
        $idOdc = $nextId('odcs'); $idPop = $nextId('pops'); $idRouter = $nextId('network_routers');
        $idOdp = $nextId('odps'); $idJb = $nextId('joint_boxes');

        $now = now();

        if ($dry) {
            $this->line('Rencana ID baru: odcs mulai '.$idOdc.', pops '.$idPop.', routers '.$idRouter.', odps '.$idOdp.', joint_boxes '.$idJb);
            $this->line('fiber_links B akan di-remap ujung & core-nya, lalu odps A di-mirror ke B; tabel infra B lain dikosongkan.');
            $this->info('DRY RUN selesai. Tidak ada perubahan.');
            return self::SUCCESS;
        }

        DB::connection(self::A)->transaction(function () use (
            $a, $bOdcs, $bPops, $bRouters, $bOdps, $bJbs, $bFibers,
            &$mapOdc, &$mapPop, &$mapRouter, &$mapOdp, &$mapJb,
            &$idOdc, &$idPop, &$idRouter, &$idOdp, &$idJb, $now
        ) {
            // 1) ODC (NULL zone_id/reseller_id/olt_device_id — per-company)
            foreach ($bOdcs as $r) {
                $new = $idOdc++;
                $mapOdc[$r->id] = $new;
                $a->table('odcs')->insert([
                    'id' => $new, 'name' => $r->name, 'address' => $r->address ?? null,
                    'latitude' => $r->latitude, 'longitude' => $r->longitude,
                    'capacity' => $r->capacity ?? 8, 'zone_id' => null, 'olt_device_id' => null,
                    'reseller_id' => null, 'notes' => $r->notes ?? null, 'photo' => $r->photo ?? null,
                    'is_active' => $r->is_active ?? 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            // 2) POP
            foreach ($bPops as $r) {
                $new = $idPop++;
                $mapPop[$r->id] = $new;
                $a->table('pops')->insert([
                    'id' => $new, 'name' => $r->name, 'address' => $r->address ?? null,
                    'latitude' => $r->latitude, 'longitude' => $r->longitude,
                    'notes' => $r->notes ?? null, 'is_active' => $r->is_active ?? 1,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            // 3) Router (remap pop_id)
            foreach ($bRouters as $r) {
                $new = $idRouter++;
                $mapRouter[$r->id] = $new;
                $a->table('network_routers')->insert([
                    'id' => $new, 'name' => $r->name, 'host' => $r->host ?? null,
                    'latitude' => $r->latitude, 'longitude' => $r->longitude,
                    'pop_id' => $r->pop_id ? ($mapPop[$r->pop_id] ?? null) : null,
                    'notes' => $r->notes ?? null, 'is_active' => $r->is_active ?? 1,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            // 4) ODP (remap odc_id; NULL zone_id/reseller_id)
            foreach ($bOdps as $r) {
                $new = $idOdp++;
                $mapOdp[$r->id] = $new;
                $a->table('odps')->insert([
                    'id' => $new, 'name' => $r->name, 'address' => $r->address ?? null,
                    'latitude' => $r->latitude, 'longitude' => $r->longitude,
                    'capacity' => $r->capacity ?? 8,
                    'odc_id' => $r->odc_id ? ($mapOdc[$r->odc_id] ?? null) : null,
                    'zone_id' => null, 'reseller_id' => null,
                    'notes' => $r->notes ?? null, 'photo' => $r->photo ?? null,
                    'is_active' => $r->is_active ?? 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            // 5) Joint boxes
            foreach ($bJbs as $r) {
                $new = $idJb++;
                $mapJb[$r->id] = $new;
                $a->table('joint_boxes')->insert([
                    'id' => $new, 'name' => $r->name,
                    'latitude' => $r->latitude, 'longitude' => $r->longitude,
                    'notes' => $r->notes ?? null, 'photo' => $r->photo ?? null,
                    'is_active' => $r->is_active ?? 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            // 6) Fiber links (remap from/to + cores). olt id konsisten A/B → tak di-remap.
            $remapEndpoint = function (?string $type, $id) use ($mapOdc, $mapOdp, $mapPop, $mapJb) {
                if ($id === null) return null;
                return match ($type) {
                    'odc' => $mapOdc[$id] ?? null,
                    'odp' => $mapOdp[$id] ?? null,
                    'pop' => $mapPop[$id] ?? null,
                    'jb'  => $mapJb[$id]  ?? null,
                    'olt' => $id,           // id OLT konsisten antar-DB
                    default => null,
                };
            };
            foreach ($bFibers as $r) {
                $cores = $r->cores ? json_decode($r->cores, true) : null;
                if (is_array($cores)) {
                    foreach ($cores as &$c) {
                        if (is_array($c) && isset($c['target_type'])) {
                            $c['target_id'] = $remapEndpoint($c['target_type'] ?? null, $c['target_id'] ?? null);
                        }
                    }
                    unset($c);
                }
                $a->table('fiber_links')->insert([
                    'from_type' => $r->from_type, 'from_id' => $remapEndpoint($r->from_type, $r->from_id),
                    'to_type'   => $r->to_type,   'to_id'   => $remapEndpoint($r->to_type, $r->to_id),
                    'color' => $r->color ?? null,
                    'cores' => $cores !== null ? json_encode($cores) : $r->cores,
                    'label' => $r->label ?? null, 'waypoints' => $r->waypoints ?? null,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        });

        $this->info('✓ Data B tersalin ke A (kanonik). Membangun ulang DB B…');

        // 7) Bangun ulang DB B: odps = mirror A (FK per-company NULL); tabel lain dikosongkan.
        $b->statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach (['fiber_links', 'joint_boxes', 'network_routers', 'pops', 'odcs', 'odps'] as $t) {
                $b->table($t)->delete();
            }
            // Mirror odps A → B dengan kolom FK per-company di-NULL-kan.
            foreach ($a->table('odps')->get() as $r) {
                $row = (array) $r;
                $row['odc_id'] = null; $row['zone_id'] = null; $row['reseller_id'] = null;
                $b->table('odps')->insert($row);
            }
        } finally {
            $b->statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $this->info('✓ Selesai. Ringkasan:');
        $this->line('  A odps='.$a->table('odps')->count().' odcs='.$a->table('odcs')->count().
            ' pops='.$a->table('pops')->count().' fiber_links='.$a->table('fiber_links')->count().
            ' joint_boxes='.$a->table('joint_boxes')->count());
        $this->line('  B odps (mirror)='.$b->table('odps')->count());

        return self::SUCCESS;
    }
}

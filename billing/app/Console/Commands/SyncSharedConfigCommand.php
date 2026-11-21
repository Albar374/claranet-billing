<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill / rekonsiliasi SEKALI-JALAN konfigurasi SHARED antar Perusahaan A
 * (mysql) & B (mysql_b) agar kedua DB punya daftar admin IDENTIK dengan id yang
 * SAMA: regionals, mikrotik_devices, olt_devices, pppoe_profiles, ip_pools,
 * packages.
 *
 * Generalisasi MirrorOltDevicesCommand. Untuk tiap tabel, baris admin
 * (reseller_id NULL) dicocokkan by kunci natural (name/host/code); id disamakan
 * ke kanonik (A = sumber), lalu baris yang cuma ada di satu DB disalin.
 * Perubahan LIVE ke depan ditangani SharedConfigMirrorObserver.
 *
 * Idempotent — aman diulang. Jalankan dgn --dry-run dulu untuk pratinjau.
 */
class SyncSharedConfigCommand extends Command
{
    protected $signature = 'app:sync-shared-config {--dry-run : Tampilkan rencana tanpa mengubah data}';
    protected $description = 'Samakan & mirror konfigurasi shared (OLT/MikroTik/Profile/Paket/Regional/IP Pool) antar DB A & B';

    private const A = CompanyContext::CONNECTION_A;
    private const B = CompanyContext::CONNECTION_B;

    /**
     * Spesifikasi per tabel:
     *  - sig      : fungsi kunci natural dari sebuah row (stdClass)
     *  - ref_col  : nama kolom yang mereferensi id tabel ini di tabel lain (utk
     *               remap saat re-id); null bila tak direferensi by id.
     *  - null_cols: kolom FK per-DB yang di-NULL pada salinan (FK-nya per-perusahaan).
     * Urutan array = urutan proses (dependency lebih dulu).
     */
    private function specs(): array
    {
        $lc = fn($v) => strtolower(trim((string) $v));
        return [
            'regionals' => [
                'sig'       => fn($o) => $lc($o->code !== '' && $o->code !== null ? $o->code : $o->name),
                'ref_col'   => 'regional_id',
                'null_cols' => [],
            ],
            // Zones sebelum device supaya zona admin sudah ada di DB target saat
            // zone_id device dipertahankan (guard 'shared_fk').
            'zones' => [
                'sig'       => fn($o) => $lc($o->name),
                'ref_col'   => 'zone_id',
                'null_cols' => [],
            ],
            'mikrotik_devices' => [
                'sig'       => fn($o) => $lc($o->host) . '|' . $lc($o->name),
                'ref_col'   => 'mikrotik_device_id',
                'null_cols' => [],
                'shared_fk' => ['zone_id' => 'zones'],
            ],
            'olt_devices' => [
                'sig'       => fn($o) => $lc($o->host),
                'ref_col'   => 'olt_device_id',
                'null_cols' => ['router_id'],
                'shared_fk' => ['zone_id' => 'zones'],
            ],
            'pppoe_profiles' => [
                'sig'       => fn($o) => $lc($o->name),
                'ref_col'   => null,
                'null_cols' => [],
            ],
            'ip_pools' => [
                'sig'       => fn($o) => $lc($o->name),
                'ref_col'   => null,
                'null_cols' => [],
            ],
            'packages' => [
                'sig'       => fn($o) => $lc($o->name),
                'ref_col'   => 'package_id', // remap FK di customers/invoices/dll saat re-id
                'null_cols' => [],
            ],
        ];
    }

    /** Tabel (selain $self) di $conn yang punya kolom $refCol. */
    private function tablesWithRef(string $conn, string $refCol, string $self): array
    {
        $out = [];
        $key = 'Tables_in_' . DB::connection($conn)->getDatabaseName();
        foreach (DB::connection($conn)->select('SHOW TABLES') as $row) {
            $tn = $row->$key;
            if ($tn === $self) continue;
            if (Schema::connection($conn)->hasColumn($tn, $refCol)) $out[] = $tn;
        }
        return $out;
    }

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $this->info($dry ? '[DRY-RUN] Tidak ada data yang diubah.' : 'Menjalankan sinkron konfigurasi shared A↔B...');

        $total = 0;
        foreach ($this->specs() as $table => $spec) {
            $total += $this->syncTable($table, $spec, $dry);
        }

        $this->line('');
        $this->info(($dry ? "[DRY-RUN] {$total} perubahan akan dilakukan."
                          : "Selesai. {$total} perubahan diterapkan.")
            . ' Kedua DB kini punya konfigurasi admin identik (id konsisten).');
        return self::SUCCESS;
    }

    private function syncTable(string $table, array $spec, bool $dry): int
    {
        $sig       = $spec['sig'];
        $refCol    = $spec['ref_col'];
        $nullCols  = $spec['null_cols'];
        $sharedFk  = $spec['shared_fk'] ?? [];
        $hasResel  = Schema::connection(self::A)->hasColumn($table, 'reseller_id');

        $adminRows = function (string $conn) use ($table, $hasResel) {
            $q = DB::connection($conn)->table($table);
            if ($hasResel) $q->whereNull('reseller_id');
            return $q->get();
        };

        $aBySig = [];
        foreach ($adminRows(self::A) as $o) $aBySig[$sig($o)] = $o;
        $bBySig = [];
        foreach ($adminRows(self::B) as $o) $bBySig[$sig($o)] = $o;

        // Semua id yang SUDAH terpakai di tiap DB (termasuk baris reseller) — untuk
        // memastikan id kanonik tidak menabrak baris lain saat insert.
        $usedA = DB::connection(self::A)->table($table)->pluck('id')->flip();
        $usedB = DB::connection(self::B)->table($table)->pluck('id')->flip();
        $maxA  = (int) DB::connection(self::A)->table($table)->max('id');
        $maxB  = (int) DB::connection(self::B)->table($table)->max('id');
        $nextId = max($maxA, $maxB) + 1;

        // Tentukan id kanonik per signature:
        //  - ada di A & B dgn id sama  → id itu (stabil, idempoten)
        //  - hanya di satu DB & id-nya bebas di DB lawan → id itu (tanpa re-id)
        //  - selain itu → id segar di atas max global (dijamin bebas di kedua DB)
        $canonical = [];   // sig => id
        $rowBySig  = [];   // sig => source row (prioritas A)
        foreach (array_keys($aBySig + $bBySig) as $s) {
            $a = $aBySig[$s] ?? null;
            $b = $bBySig[$s] ?? null;
            $rowBySig[$s] = $a ?? $b;

            if ($a && $b && (int) $a->id === (int) $b->id) {
                $canonical[$s] = (int) $a->id;
            } elseif ($a && !$b && !$usedB->has((int) $a->id)) {
                $canonical[$s] = (int) $a->id;
            } elseif ($b && !$a && !$usedA->has((int) $b->id)) {
                $canonical[$s] = (int) $b->id;
            } else {
                $canonical[$s] = $nextId++;
            }
        }

        $this->line('');
        $this->info("== {$table} (" . count($canonical) . ' baris admin kanonik) ==');

        $changes = 0;
        foreach ([self::A, self::B] as $conn) {
            $existing = $adminRows($conn);
            $bySig = [];
            foreach ($existing as $o) $bySig[$sig($o)] = $o;

            // 1) Samakan id yang salah (+ remap referensi) sebelum insert baru.
            foreach ($bySig as $s => $o) {
                $target = $canonical[$s];
                if ((int) $o->id === $target) continue;
                $this->warn(sprintf('  [%s] re-id "%s": %d → %d', $conn, $o->name ?? $s, $o->id, $target));
                $changes++;
                if ($dry) continue;

                // Matikan FK check selama re-id: mengubah id parent memicu FK
                // (mis. customers.zone_id) karena tak ada ON UPDATE CASCADE. Kita
                // update parent + semua kolom referensi jadi konsisten lagi, lalu
                // aktifkan kembali. try/finally memastikan selalu di-ON-kan.
                $pdo = DB::connection($conn)->getPdo();
                $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
                try {
                    DB::connection($conn)->table($table)->where('id', $o->id)->update(['id' => $target]);
                    if ($refCol) {
                        foreach ($this->tablesWithRef($conn, $refCol, $table) as $refTable) {
                            DB::connection($conn)->table($refTable)
                                ->where($refCol, $o->id)->update([$refCol => $target]);
                        }
                    }
                } finally {
                    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
                }
            }

            // 2) Insert baris yang belum ada di DB ini.
            foreach ($canonical as $s => $id) {
                if (isset($bySig[$s])) continue;
                $src  = $rowBySig[$s];
                $data = (array) $src;
                $data['id'] = $id;
                if ($hasResel) $data['reseller_id'] = null;
                foreach ($nullCols as $c) {
                    if (array_key_exists($c, $data)) $data[$c] = null;
                }
                // Guard FK shared ber-scope reseller (zone_id): pertahankan hanya
                // bila zona-nya ADMIN & ada di DB tujuan ($conn), selain itu NULL.
                foreach ($sharedFk as $col => $refTable) {
                    if (empty($data[$col] ?? null)) continue;
                    $ok = DB::connection($conn)->table($refTable)
                        ->where('id', $data[$col])->whereNull('reseller_id')->exists();
                    if (!$ok) $data[$col] = null;
                }
                $this->info(sprintf('  [%s] INSERT "%s" sebagai id %d', $conn, $src->name ?? $s, $id));
                $changes++;
                if (!$dry) DB::connection($conn)->table($table)->insert($data);
            }
        }

        return $changes;
    }
}

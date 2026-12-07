<?php

namespace App\Support\Features\Branch;

use App\Services\CompanyContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MULTI CABANG — isi branch_id pelanggan & calon pelanggan dari pemetaan zona → regional.
 * Default hanya baris yang branch_id-nya NULL; force = petakan ulang semua baris yang
 * zona/regionalnya terpetakan (baris tanpa pemetaan dibiarkan apa adanya).
 * Dipakai command `branch:sync` dan pratinjau di halaman Cabang.
 */
class BranchSync
{
    public const TABLES = ['customers', 'prospect_customers'];

    /** Koneksi perusahaan yang siap (tabel cabang sudah dimigrasi). */
    public static function connections(): array
    {
        $out = [];
        foreach (app(CompanyContext::class)->allConnections() as $conn) {
            try {
                if (!config("database.connections.{$conn}")) continue;
                DB::connection($conn)->getPdo();
                if (!BranchAccess::ready($conn)) continue;
            } catch (\Throwable) {
                continue;
            }
            $out[] = $conn;
        }
        return array_values(array_unique($out));
    }

    /**
     * @return array{connection:string, tables: array<string, array{checked:int, updated:int, unmapped:int, unchanged:int}>}
     */
    public static function run(string $conn, bool $dryRun = false, bool $force = false): array
    {
        $db = DB::connection($conn);
        $schema = Schema::connection($conn);

        $zoneMap = $schema->hasColumn('zones', 'branch_id')
            ? $db->table('zones')->whereNotNull('branch_id')->pluck('branch_id', 'id')->map(fn ($v) => (int) $v)->all()
            : [];
        $regionalMap = $schema->hasColumn('regionals', 'branch_id')
            ? $db->table('regionals')->whereNotNull('branch_id')->pluck('branch_id', 'id')->map(fn ($v) => (int) $v)->all()
            : [];

        $result = ['connection' => $conn, 'tables' => []];

        foreach (self::TABLES as $table) {
            $stat = ['checked' => 0, 'updated' => 0, 'unmapped' => 0, 'unchanged' => 0];
            if (!$schema->hasTable($table) || !$schema->hasColumn($table, 'branch_id')) {
                $result['tables'][$table] = $stat;
                continue;
            }
            $hasZone = $schema->hasColumn($table, 'zone_id');
            $hasRegional = $schema->hasColumn($table, 'regional_id');
            $cols = array_values(array_filter(['id', 'branch_id', $hasZone ? 'zone_id' : null, $hasRegional ? 'regional_id' : null]));

            $q = $db->table($table)->select($cols);
            if (!$force) $q->whereNull('branch_id');

            $q->chunkById(1000, function ($rows) use (&$stat, $zoneMap, $regionalMap, $db, $table, $dryRun) {
                $byTarget = [];
                foreach ($rows as $r) {
                    $stat['checked']++;
                    $target = null;
                    if (!empty($r->zone_id) && isset($zoneMap[$r->zone_id])) $target = $zoneMap[$r->zone_id];
                    elseif (!empty($r->regional_id) && isset($regionalMap[$r->regional_id])) $target = $regionalMap[$r->regional_id];

                    if ($target === null) { $stat['unmapped']++; continue; }
                    if ($r->branch_id !== null && (int) $r->branch_id === $target) { $stat['unchanged']++; continue; }
                    $byTarget[$target][] = $r->id;
                    $stat['updated']++;
                }
                if ($dryRun) return;
                foreach ($byTarget as $branchId => $ids) {
                    foreach (array_chunk($ids, 500) as $part) {
                        $db->table($table)->whereIn('id', $part)->update(['branch_id' => $branchId]);
                    }
                }
            });

            $result['tables'][$table] = $stat;
        }

        return $result;
    }
}

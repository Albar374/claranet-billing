<?php

namespace App\AppModules\Reseller\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Baris virtual dari array PHP (JSON_TABLE) untuk laporan portal reseller yang datanya hasil agregasi
 * (mis. per bulan) — paging/urut/whereKey mesin tetap jalan. Tidak pernah disimpan.
 */
class ArrayRow extends Model
{
    protected $table = 'v';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];

    public function save(array $options = []): bool
    {
        return false;
    }

    /** $cols = [kolom => tipe SQL]; kolom `id` (string) & `sort_key` otomatis. */
    public static function rows(array $rows, array $cols): Builder
    {
        $cols = ['id' => 'VARCHAR(191)'] + $cols + ['sort_key' => 'INT'];
        $data = [];
        foreach (array_values($rows) as $i => $r) {
            $row = [];
            foreach ($cols as $c => $type) {
                $v = $r[$c] ?? null;
                if (is_bool($v)) $v = $v ? 1 : 0;
                $row[$c] = $v === null ? null : (preg_match('/^(INT|DECIMAL|DOUBLE)/', $type) ? $v + 0 : (string) $v);
            }
            $row['sort_key'] ??= $i;
            $data[] = $row;
        }
        $defs = [];
        foreach ($cols as $c => $type) {
            $defs[] = "`{$c}` {$type} PATH '$.{$c}'";
        }

        return static::query()->fromRaw(
            "JSON_TABLE(?, '$[*]' COLUMNS(" . implode(', ', $defs) . ')) AS v',
            [json_encode($data, JSON_UNESCAPED_UNICODE)]
        )->orderBy('v.sort_key');
    }
}

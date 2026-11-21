<?php

namespace App\AppModules\Pengaturan\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Baris virtual (tanpa tabel) untuk halaman pengaturan: satu baris "Pengaturan" (halaman form
 * tunggal) atau daftar baris dari array PHP lewat JSON_TABLE — cari/urut/paging mesin tetap jalan.
 * Tidak pernah disimpan: semua tulis lewat route web.
 */
class VirtualRow extends Model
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

    /** Query satu baris dengan id tetap (halaman pengaturan tunggal). */
    public static function single(string $id = 'pengaturan'): Builder
    {
        return static::query()->fromRaw('(SELECT ? AS id) AS v', [$id]);
    }

    /**
     * Query dari array baris. $cols = [kolom => tipe SQL]; nilai lain diabaikan.
     * Urutan default = urutan array (kolom `sort_key` otomatis).
     */
    public static function rows(array $rows, array $cols): Builder
    {
        $cols = ['id' => 'VARCHAR(191)'] + $cols + ['sort_key' => 'INT'];
        $data = [];
        foreach (array_values($rows) as $i => $r) {
            $row = [];
            foreach ($cols as $c => $type) {
                $v = $r[$c] ?? null;
                if (is_bool($v)) $v = $v ? '1' : '0';
                $row[$c] = $v === null ? null : (str_starts_with($type, 'INT') ? (int) $v : (string) $v);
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
        );
    }
}

<?php

namespace App\AppModules\Keuangan\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * Baris laporan virtual (tidak ada tabel). Query-nya selalu `fromRaw(JSON_TABLE(...) AS r)` atau
 * `fromSub(..., 'r')` dari ReportModule, sehingga daftar/cari/urut/paging mesin native tetap jalan.
 * Tidak pernah disimpan (laporan = baca saja).
 */
class ReportRow extends Model
{
    protected $table = 'r';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];

    public function save(array $options = []): bool
    {
        return false;
    }
}

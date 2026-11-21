<?php

namespace App\AppModules\Operasional\Hr;

use App\Models\HrEmployee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model baca-saja tabel HR v2 (kasbon, kontrak, offboarding, komisi) KHUSUS modul native.
 * Sengaja tidak bergantung pada model App\Models milik web, jadi modul tetap jalan walau nama
 * model web berbeda. Semua tulis tetap lewat route web (WebProxy). Kontrak: docs/hr-finance-v2-contract.md.
 */
abstract class HrTable extends Model
{
    protected $guarded = ['*'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }
}

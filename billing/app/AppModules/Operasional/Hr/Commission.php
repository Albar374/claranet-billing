<?php

namespace App\AppModules\Operasional\Hr;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** hr_commissions (baca-saja, modul native). */
class Commission extends HrTable
{
    protected $table = 'hr_commissions';

    public const STATUSES = ['PENDING' => 'Belum dibayar', 'PAID' => 'Dibayar', 'CANCELLED' => 'Dibatalkan'];
    public const TONES = ['PENDING' => 'warning', 'PAID' => 'success', 'CANCELLED' => 'neutral'];

    protected $casts = ['amount' => 'float', 'earned_date' => 'date'];

    public function rule(): BelongsTo
    {
        return $this->belongsTo(CommissionRule::class, 'rule_id');
    }
}

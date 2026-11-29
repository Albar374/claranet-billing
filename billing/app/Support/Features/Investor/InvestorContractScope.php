<?php

namespace App\Support\Features\Investor;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu cakupan area kontrak investor (scope_type odp|odc|pop|zone|regional). */
class InvestorContractScope extends Model
{
    protected $table = 'investor_contract_scopes';

    protected $fillable = ['contract_id', 'scope_type', 'scope_id', 'scope_name'];

    protected $casts = ['scope_id' => 'integer'];

    public function contract(): BelongsTo { return $this->belongsTo(InvestorContract::class, 'contract_id'); }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesLeadProgress extends Model
{
    // Di-pin ke DB A (mysql) mengikuti SalesLead (sumber tunggal lintas perusahaan).
    protected $connection = 'mysql';
    protected $table = 'sales_lead_progress';

    protected $fillable = ['sales_lead_id', 'status', 'note', 'created_by'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(SalesLead::class, 'sales_lead_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

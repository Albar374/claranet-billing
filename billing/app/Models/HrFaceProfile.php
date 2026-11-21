<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrFaceProfile extends Model
{
    protected $fillable = ['employee_id', 'reference_descriptor', 'samples', 'confidence_threshold', 'sample_count', 'updated_by'];

    protected $casts = [
        'reference_descriptor' => 'array',
        'samples'              => 'array',
        'confidence_threshold' => 'float',
        'sample_count'         => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(HrEmployee::class, 'employee_id');
    }
}

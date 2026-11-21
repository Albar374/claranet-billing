<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResellerSettingsRequest extends Model
{
    protected $fillable = [
        'reseller_id', 'old_data', 'new_data', 'pending_files',
        'status', 'admin_notes', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = [
        'old_data'      => 'array',
        'new_data'      => 'array',
        'pending_files' => 'array',
        'reviewed_at'   => 'datetime',
    ];

    public function reseller() { return $this->belongsTo(Reseller::class); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }

    public function isPending(): bool   { return $this->status === 'pending'; }
    public function isApproved(): bool  { return $this->status === 'approved'; }
    public function isRejected(): bool  { return $this->status === 'rejected'; }
}

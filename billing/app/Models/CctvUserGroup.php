<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Grup kamera CCTV yang boleh dilihat user billing.
 * group_id = NAMA grup/site kamera di mesin (mesin mencocokkan allowedGroups dengan field `site`).
 * Tidak ada baris untuk user = boleh semua grup.
 */
class CctvUserGroup extends Model
{
    protected $table = 'cctv_user_groups';

    protected $fillable = ['user_id', 'group_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

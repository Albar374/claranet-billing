<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MULTI CABANG — tujuan notifikasi WA per cabang (grup / nomor) untuk satu event.
 * Tabel per perusahaan (koneksi aktif), sama seperti branches.
 */
class BranchNotifyTarget extends Model
{
    protected $table = 'branch_notify_targets';

    protected $fillable = ['branch_id', 'event', 'target_type', 'value', 'label', 'is_active', 'last_sent_at', 'last_error'];

    protected $casts = [
        'is_active'    => 'boolean',
        'last_sent_at' => 'datetime',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}

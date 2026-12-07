<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * CABANG (Multi Cabang). Tabel per perusahaan (koneksi aktif), sama seperti customers.
 *
 * Catatan multi-company: User selalu di koneksi `mysql`, sehingga relasi users() (pivot
 * branch_user) dieksekusi di koneksi `mysql`. Untuk baca/tulis penugasan user yang aman di
 * perusahaan B, pakai BranchAccess::userBranchIds() / BranchAccess::syncUserBranches()
 * (selalu memakai koneksi perusahaan aktif).
 */
class Branch extends Model
{
    protected $table = 'branches';

    protected $fillable = [
        'code', 'name', 'is_active', 'address', 'phone', 'whatsapp', 'email',
        'head_user_id', 'bank_accounts', 'invoice_note', 'logo_path',
    ];

    protected $casts = [
        'is_active'     => 'boolean',
        'bank_accounts' => 'array',
    ];

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function zones(): HasMany
    {
        return $this->hasMany(Zone::class);
    }

    public function regionals(): HasMany
    {
        return $this->hasMany(Regional::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'branch_user')->withTimestamps();
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_user_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}

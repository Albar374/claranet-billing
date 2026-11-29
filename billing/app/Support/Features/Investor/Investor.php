<?php

namespace App\Support\Features\Investor;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Investor (pemodal area jaringan). share_token = link laporan tanpa login (aktif bila share_enabled). */
class Investor extends Model
{
    protected $table = 'investors';

    protected $fillable = [
        'name', 'phone', 'bank_name', 'bank_account', 'bank_holder', 'notes',
        'share_token', 'share_enabled', 'is_active', 'created_by',
    ];

    protected $casts = [
        'share_enabled' => 'boolean',
        'is_active'     => 'boolean',
    ];

    protected $hidden = ['share_token'];

    public function contracts(): HasMany { return $this->hasMany(InvestorContract::class, 'investor_id'); }
    public function statements(): HasMany { return $this->hasMany(InvestorStatement::class, 'investor_id'); }

    public function bankLabel(): string
    {
        $parts = array_filter([$this->bank_name, $this->bank_account, $this->bank_holder ? 'a.n. ' . $this->bank_holder : null]);
        return $parts ? implode(' · ', $parts) : '-';
    }
}

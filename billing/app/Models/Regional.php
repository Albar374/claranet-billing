<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Regional extends Model
{
    protected $fillable = ['name', 'code', 'description', 'is_active', 'branch_id'];

    protected $casts = ['is_active' => 'boolean'];

    public function packages(): HasMany
    {
        return $this->hasMany(Package::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function scopeActive($q) { return $q->where('is_active', true); }
}

<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommissionDeduction extends Model
{
    protected $fillable = ['name', 'percent', 'value_type', 'nominal', 'is_active', 'sort_order'];
    protected $casts    = ['percent' => 'decimal:2', 'nominal' => 'decimal:2', 'is_active' => 'boolean'];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}

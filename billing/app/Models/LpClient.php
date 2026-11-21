<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LpClient extends Model
{
    protected $table = 'lp_clients';

    protected $fillable = ['name', 'logo', 'url', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive($q) { return $q->where('is_active', true)->orderBy('sort_order'); }
}

<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RepairType extends Model
{
    // Kategori perbaikan global. FK ticket_repair_types.repair_type_id di KEDUA DB
    // perlu data ini → di-pin ke mysql + mirror ke mysql_b via observer.
    protected $connection = 'mysql';
    protected $fillable = ['name', 'description', 'is_device_swap', 'is_active', 'points'];
    protected $casts    = ['is_device_swap' => 'boolean', 'is_active' => 'boolean', 'points' => 'integer'];

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}

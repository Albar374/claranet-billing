<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Vlan extends Model
{
    protected $fillable = ['reseller_id', 'vlan_id', 'name', 'description', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function reseller()
    {
        return $this->belongsTo(Reseller::class);
    }
}

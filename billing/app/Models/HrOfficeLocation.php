<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrOfficeLocation extends Model
{
    protected $fillable = ['name', 'address', 'latitude', 'longitude', 'radius_meters', 'branch_code', 'is_active'];

    protected $casts = [
        'latitude'      => 'float',
        'longitude'     => 'float',
        'radius_meters' => 'integer',
        'is_active'     => 'boolean',
    ];

    public function employees(): HasMany
    {
        return $this->hasMany(HrEmployee::class, 'office_location_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(HrAttendanceRecord::class, 'office_location_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}

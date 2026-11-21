<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * JB/Closure — titik sambungan kabel fiber di Peta Jaringan.
 * Infrastruktur peta jaringan DIPAKAI BERSAMA A & B → pin ke mysql (sumber tunggal).
 */
class JointBox extends Model
{
    protected $connection = 'mysql';

    protected $fillable = ['name', 'latitude', 'longitude', 'notes', 'photo', 'is_active'];
    protected $casts    = ['is_active' => 'boolean', 'latitude' => 'float', 'longitude' => 'float'];
    protected $appends  = ['photo_url'];

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo ? storage_url($this->photo) : null;
    }
}

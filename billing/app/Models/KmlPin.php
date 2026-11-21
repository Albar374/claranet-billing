<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KmlPin extends Model
{
    protected $fillable = [
        'layer', 'name', 'description', 'latitude', 'longitude', 'path',
        'color', 'icon', 'source_file', 'uploaded_by',
    ];

    protected $casts = [
        'latitude'  => 'decimal:7',
        'longitude' => 'decimal:7',
        'path'      => 'array',
    ];

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}

<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LandingSlide extends Model
{
    protected $fillable = [
        'title', 'subtitle', 'button_text', 'button_url',
        'image', 'bg_color', 'order', 'is_active', 'show_in_app',
    ];

    protected $casts = [
        'is_active'   => 'boolean',
        'show_in_app' => 'boolean',
        'order'       => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('order');
    }
}

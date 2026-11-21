<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LpTestimonial extends Model
{
    protected $table = 'lp_testimonials';

    protected $fillable = [
        'name', 'position', 'company', 'company_logo',
        'content', 'avatar', 'sort_order', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive($q) { return $q->where('is_active', true)->orderBy('sort_order'); }
}

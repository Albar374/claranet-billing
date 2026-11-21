<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class LpBlog extends Model
{
    protected $table = 'lp_blogs';

    protected $fillable = [
        'title', 'slug', 'excerpt', 'content', 'image',
        'category', 'author', 'published_at', 'is_published', 'sort_order',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function scopePublished($q) { return $q->where('is_published', true)->orderByDesc('published_at'); }

    public static function generateSlug(string $title): string
    {
        $slug = Str::slug($title);
        $count = static::where('slug', 'like', $slug . '%')->count();
        return $count ? $slug . '-' . ($count + 1) : $slug;
    }
}

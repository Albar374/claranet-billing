<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShareLink extends Model
{
    /**
     * Sharelink adalah resource GLOBAL (bukan per-company) — halaman public
     * /links satu URL untuk semua. Force connection ke mysql (Co A) agar:
     * - Saat admin Co B buat link, tersimpan di mysql (bukan mysql_b)
     * - Saat publik akses tanpa session, query dari mysql (default fallback)
     * Tanpa override ini, admin Co B akan menulis ke mysql_b, halaman publik
     * (yang default-nya pakai mysql) tidak akan melihat data tsb.
     */
    protected $connection = 'mysql';

    protected $fillable = ['label', 'icon', 'url', 'color', 'target_blank', 'is_active', 'sort_order'];

    protected $casts = [
        'target_blank' => 'boolean',
        'is_active'    => 'boolean',
        'sort_order'   => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}

<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockOpname extends Model
{
    // Inventory shared antar perusahaan — pin ke DB A (canonical).
    protected $connection = 'mysql';

    protected $fillable = [
        'code', 'location', 'note', 'total_items', 'adjusted_items', 'created_by',
    ];

    protected $casts = [
        'total_items'    => 'integer',
        'adjusted_items' => 'integer',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(StockOpnameItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function generateCode(): string
    {
        $prefix = 'OPN-' . date('Ymd') . '-';
        $last   = static::where('code', 'like', $prefix . '%')->orderByDesc('id')->value('code');
        $seq    = $last ? ((int) substr($last, -4) + 1) : 1;
        return $prefix . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }
}

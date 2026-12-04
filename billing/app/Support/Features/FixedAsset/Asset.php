<?php

namespace App\Support\Features\FixedAsset;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu aset tetap di register (lihat migration 2026_12_06_110000). Tabel per perusahaan (koneksi default). */
class Asset extends Model
{
    protected $table = 'fixed_assets';

    protected $fillable = [
        'code', 'name', 'category', 'acquisition_date', 'cost', 'residual_value', 'useful_life_months', 'method',
        'location_type', 'location_id', 'location_note', 'serial_number', 'inventory_item_id', 'notes',
        'status', 'disposed_at', 'disposal_type', 'disposal_price', 'disposal_book_value', 'disposal_gain',
        'disposal_note', 'disposal_journal_id', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'acquisition_date'    => 'date',
        'disposed_at'         => 'date',
        'cost'                => 'decimal:2',
        'residual_value'      => 'decimal:2',
        'useful_life_months'  => 'integer',
        'location_id'         => 'integer',
        'inventory_item_id'   => 'integer',
        'disposal_price'      => 'decimal:2',
        'disposal_book_value' => 'decimal:2',
        'disposal_gain'       => 'decimal:2',
    ];

    public function depreciations(): HasMany
    {
        return $this->hasMany(Depreciation::class, 'fixed_asset_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDisposed(): bool
    {
        return $this->status === 'disposed';
    }

    public function categoryLabel(): string
    {
        return FixedAsset::CATEGORIES[$this->category] ?? (string) $this->category;
    }

    public function methodLabel(): string
    {
        return FixedAsset::METHODS[$this->method] ?? (string) $this->method;
    }

    public function locationTypeLabel(): string
    {
        return FixedAsset::LOCATION_TYPES[$this->location_type] ?? '-';
    }

    /** "POP Gedung A" / "Kantor Pusat" / catatan lokasi. */
    public function locationLabel(): string
    {
        return FixedAsset::locationName($this->location_type, $this->location_id, $this->location_note);
    }

    public function disposalLabel(): string
    {
        return FixedAsset::DISPOSAL_TYPES[$this->disposal_type] ?? '-';
    }

    public function statusLabel(): string
    {
        return $this->isDisposed() ? 'Dilepas (' . $this->disposalLabel() . ')' : 'Aktif';
    }
}

<?php

namespace App\Support\Features\FixedAsset;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Penyusutan satu aset satu bulan yang sudah dibukukan (unik fixed_asset_id + period). */
class Depreciation extends Model
{
    protected $table = 'fixed_asset_depreciations';

    protected $fillable = ['fixed_asset_id', 'period', 'amount', 'accumulated', 'book_value', 'journal_id', 'journal_note'];

    protected $casts = [
        'amount'      => 'decimal:2',
        'accumulated' => 'decimal:2',
        'book_value'  => 'decimal:2',
        'journal_id'  => 'integer',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'fixed_asset_id');
    }
}

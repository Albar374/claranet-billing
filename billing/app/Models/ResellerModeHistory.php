<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riwayat perpindahan mode reseller (bagi_hasil <-> setoran). */
class ResellerModeHistory extends Model
{
    protected $fillable = ['reseller_id', 'from_mode', 'to_mode', 'effective_at', 'changed_by', 'note'];
    protected $casts    = ['effective_at' => 'datetime'];

    public function reseller(): BelongsTo { return $this->belongsTo(Reseller::class); }
    public function changer(): BelongsTo  { return $this->belongsTo(User::class, 'changed_by'); }
}

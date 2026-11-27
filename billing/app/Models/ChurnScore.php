<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** RETENSI: snapshot skor risiko berhenti per pelanggan (lihat App\Support\Features\Churn\ChurnRisk). */
class ChurnScore extends Model
{
    protected $fillable = ['customer_id', 'score', 'level', 'reasons', 'computed_at'];

    protected $casts = ['reasons' => 'array', 'computed_at' => 'datetime', 'score' => 'integer'];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }

    /** Teks alasan (urut poin terbesar). */
    public function reasonTexts(): array
    {
        return array_values(array_filter(array_map(fn ($r) => is_array($r) ? ($r['text'] ?? null) : null, (array) $this->reasons)));
    }
}

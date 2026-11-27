<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** RETENSI: log tindak lanjut pelanggan berisiko. */
class ChurnFollowup extends Model
{
    public const ACTIONS = [
        'contacted' => 'Sudah dihubungi',
        'wa'        => 'Hubungi via WA',
        'ticket'    => 'Tiket cek jaringan',
        'promo'     => 'Beri promo',
        'note'      => 'Catatan',
    ];

    protected $fillable = ['customer_id', 'user_id', 'action', 'note', 'score'];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function actionLabel(): string { return self::ACTIONS[$this->action] ?? $this->action; }
}

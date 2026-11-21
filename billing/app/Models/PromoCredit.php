<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kredit diskon tertunda — dipotongkan ke invoice belum lunas berikutnya. */
class PromoCredit extends Model
{
    protected $connection = 'mysql';
    protected $table = 'promo_credits';
    protected $fillable = ['conn', 'customer_id', 'amount', 'original_amount', 'note', 'source', 'source_id', 'status', 'invoice_id', 'applied_at'];
    protected $casts = ['amount' => 'decimal:2', 'original_amount' => 'decimal:2', 'applied_at' => 'datetime'];
}

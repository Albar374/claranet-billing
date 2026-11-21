<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kredit/kompensasi pelanggan: dipotong ke invoice berikutnya (method=invoice) atau masuk saldo (method=wallet). */
class CreditNote extends Model
{
    protected $fillable = ['customer_id', 'incident_id', 'source', 'days', 'amount', 'remaining', 'method', 'status', 'note', 'applied_invoice_id', 'applied_at', 'created_by'];
    protected $casts    = ['amount' => 'decimal:2', 'remaining' => 'decimal:2', 'applied_at' => 'datetime', 'days' => 'integer'];

    public const STATUS_LABELS = ['pending' => 'Menunggu invoice', 'applied' => 'Terpakai', 'cancelled' => 'Dibatalkan'];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function incident() { return $this->belongsTo(Incident::class); }
    public function invoice()  { return $this->belongsTo(Invoice::class, 'applied_invoice_id'); }
}

<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Payment extends Model {
    protected $fillable = ['payment_number','invoice_id','customer_id','amount','method','gateway','gateway_transaction_id','gateway_reference','gateway_status','gateway_raw','notes','is_titip','titip_by','titip_settled_at','titip_settled_by','titip_settled_method','titip_settled_bank_info','received_by','paid_at'];
    protected $casts = ['amount'=>'decimal:2','paid_at'=>'datetime','gateway_raw'=>'array','is_titip'=>'boolean','titip_settled_at'=>'datetime'];
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function receivedBy(): BelongsTo { return $this->belongsTo(User::class, 'received_by'); }
    public function settledBy(): BelongsTo { return $this->belongsTo(User::class, 'titip_settled_by'); }

    /** Titip bayar yang belum disetor (uang masih dipegang penitip). */
    public function isTitipUnsettled(): bool { return $this->is_titip && empty($this->titip_settled_at); }
    public static function generateNumber(): string {
        $prefix = 'PAY';
        $date   = now()->format('Ym');
        do {
            $seq    = str_pad(random_int(1, 9999), 4, '0', STR_PAD_LEFT);
            $number = "$prefix-$date-$seq";
        } while (static::where('payment_number', $number)->exists());
        return $number;
    }
}

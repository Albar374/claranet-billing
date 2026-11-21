<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pemakaian kupon / diskon referral. `conn` = koneksi DB pelanggan (mysql / mysql_b). */
class PromoRedemption extends Model
{
    protected $connection = 'mysql';
    protected $table = 'promo_redemptions';
    protected $fillable = ['coupon_id', 'code', 'kind', 'conn', 'customer_id', 'invoice_id', 'signup_id', 'method', 'amount', 'months', 'status', 'note', 'created_by'];
    protected $casts = ['amount' => 'decimal:2', 'months' => 'integer'];

    public function coupon() { return $this->belongsTo(PromoCoupon::class, 'coupon_id'); }
    public function customerModel(): ?Customer { return $this->customer_id ? Customer::on($this->conn ?: 'mysql')->find($this->customer_id) : null; }
    public function invoiceModel(): ?Invoice { return $this->invoice_id ? Invoice::on($this->conn ?: 'mysql')->find($this->invoice_id) : null; }
}

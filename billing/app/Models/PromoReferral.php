<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Relasi pengajak → yang diajak. Reward diberikan saat invoice pertama yang diajak lunas. */
class PromoReferral extends Model
{
    protected $connection = 'mysql';
    protected $table = 'promo_referrals';
    protected $fillable = ['conn', 'referrer_customer_id', 'referee_customer_id', 'code', 'signup_id', 'status', 'reward_type', 'reward_value', 'rewarded_at', 'note'];
    protected $casts = ['reward_value' => 'decimal:2', 'rewarded_at' => 'datetime'];

    public function referrer(): ?Customer { return Customer::on($this->conn ?: 'mysql')->find($this->referrer_customer_id); }
    public function referee(): ?Customer { return Customer::on($this->conn ?: 'mysql')->find($this->referee_customer_id); }
}

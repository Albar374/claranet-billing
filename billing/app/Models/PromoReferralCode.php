<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kode referal per pelanggan (dibuat on-demand). */
class PromoReferralCode extends Model
{
    protected $connection = 'mysql';
    protected $table = 'promo_referral_codes';
    protected $fillable = ['conn', 'customer_id', 'code'];
}

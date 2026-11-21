<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pendaftaran pemasangan (landing / portal sales) yang membawa kode promo / referral. */
class PromoSignup extends Model
{
    protected $connection = 'mysql';
    protected $table = 'promo_signups';
    protected $fillable = ['source', 'installation_request_id', 'name', 'whatsapp', 'package_id', 'promo_code', 'referral_code', 'status', 'customer_conn', 'customer_id', 'linked_at', 'note'];
    protected $casts = ['linked_at' => 'datetime'];
}

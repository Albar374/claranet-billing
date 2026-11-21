<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Hasil "Cek DOKU" per invoice (persisten). Shared → pin ke mysql (menyimpan hasil
 * kedua perusahaan, dibedakan kolom `company`).
 */
class DokuCheckResult extends Model
{
    protected $connection = 'mysql';

    protected $fillable = [
        'company', 'invoice_id', 'invoice_number', 'status',
        'is_paid', 'amount_match', 'applied',
        'doku_amount', 'invoice_amount', 'doku_txn_id', 'payer_name',
        'checked_by', 'checked_at',
    ];

    protected $casts = [
        'is_paid'        => 'boolean',
        'amount_match'   => 'boolean',
        'applied'        => 'boolean',
        'doku_amount'    => 'decimal:2',
        'invoice_amount' => 'decimal:2',
        'checked_at'     => 'datetime',
    ];
}

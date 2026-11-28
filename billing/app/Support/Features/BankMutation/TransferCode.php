<?php

namespace App\Support\Features\BankMutation;

use Illuminate\Database\Eloquent\Model;

/**
 * Kode unik transfer per invoice (per perusahaan — pakai TransferCode::on($conn)).
 * transfer_amount = ceil(base_amount) + code. Invoice tidak diubah.
 */
class TransferCode extends Model
{
    protected $table = 'invoice_transfer_codes';

    protected $guarded = ['id'];

    protected $casts = [
        'code'            => 'integer',
        'base_amount'     => 'decimal:2',
        'transfer_amount' => 'decimal:2',
        'issued_at'       => 'datetime',
        'expires_at'      => 'datetime',
    ];
}

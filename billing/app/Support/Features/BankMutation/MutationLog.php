<?php

namespace App\Support\Features\BankMutation;

use Illuminate\Database\Eloquent\Model;

/** Jejak audit Mutasi Bank (global, koneksi `mysql`). */
class MutationLog extends Model
{
    protected $connection = 'mysql';
    protected $table = 'bank_mutation_logs';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'data'       => 'array',
        'created_at' => 'datetime',
    ];
}

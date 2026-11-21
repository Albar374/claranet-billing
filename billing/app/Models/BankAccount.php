<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankAccount extends Model
{
    protected $fillable = ['bank_type', 'bank_name', 'account_number', 'account_name', 'notes', 'is_active'];
    protected $casts    = ['is_active' => 'boolean'];

    public function scopeActive($q) { return $q->where('is_active', true); }
}

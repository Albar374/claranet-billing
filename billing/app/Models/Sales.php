<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Master daftar Sales (tenaga penjual). Di-pin ke DB A (mysql) — shared untuk
 * kedua perusahaan, sama seperti SalesLead.
 */
class Sales extends Model
{
    protected $table = 'sales';
    protected $connection = 'mysql';

    protected $fillable = ['name', 'phone', 'user_id', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

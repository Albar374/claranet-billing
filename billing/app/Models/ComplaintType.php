<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComplaintType extends Model
{
    // Kategori gangguan global (sama untuk Perusahaan A dan B) — pin ke mysql.
    // Tabel ini direferensikan oleh FK tickets.complaint_type_id di KEDUA DB,
    // jadi data perlu di-mirror ke mysql_b agar admin B bisa create ticket.
    protected $connection = 'mysql';
    protected $fillable = ['reseller_id', 'name', 'color', 'description', 'is_active', 'show_in_app'];
    protected $casts    = ['is_active' => 'boolean', 'show_in_app' => 'boolean'];

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function reseller()
    {
        return $this->belongsTo(\App\Models\Reseller::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesLead extends Model
{
    // Lead sales DI-PIN ke DB A (mysql) sebagai sumber tunggal — sama seperti
    // InstallationRequest. Lead milik sales tertentu (created_by).
    protected $connection = 'mysql';

    protected $fillable = [
        'name', 'whatsapp', 'address', 'email', 'nik',
        'lead_type', 'package_id', 'service', 'maps_pin', 'notes', 'status',
        'existing_isp', 'existing_fee', 'photos',
        'converted_request_id', 'created_by', 'sales_name',
    ];

    protected $casts = [
        'photos' => 'array',
    ];

    /** Nama sales yang ditampilkan: prefer user terdaftar (creator) → fallback teks manual. */
    public function getSalesDisplayAttribute(): ?string
    {
        return $this->creator?->name ?? ($this->sales_name ?: null);
    }

    public const STATUSES = ['baru', 'dihubungi', 'tertarik', 'konversi', 'batal'];

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function progress(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SalesLeadProgress::class, 'sales_lead_id')->latest();
    }

    /** Sudah dikonversi jadi request pemasangan → tidak bisa diedit/hapus/konversi ulang. */
    public function isConverted(): bool
    {
        return $this->status === 'konversi' || !empty($this->converted_request_id);
    }
}

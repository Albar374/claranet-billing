<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerChangeRequest extends Model
{
    protected $fillable = [
        'reseller_id', 'customer_id', 'request_type',
        'old_data', 'new_data',
        'status', 'notes', 'admin_notes',
        'reviewed_by', 'reviewed_at',
    ];

    protected $casts = [
        'old_data'    => 'array',
        'new_data'    => 'array',
        'reviewed_at' => 'datetime',
    ];

    public function reseller(): BelongsTo { return $this->belongsTo(Reseller::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->request_type) {
            'create'              => 'Tambah Pelanggan',
            'update'              => 'Edit Data',
            'technical'           => 'Edit Data Teknis',
            'field_photos'        => 'Upload Foto Lapangan',
            'set_off'             => 'Set Off Sementara',
            'unset_off'           => 'Aktifkan dari Off Sementara',
            'set_inactive'        => 'Nonaktifkan Permanen',
            'set_active'          => 'Aktifkan dari Nonaktif',
            'install_ticket'      => 'Tiket Pemasangan',
            'invoice_set_pending' => 'Pending Jatuh Tempo Invoice',
            default               => ucfirst(str_replace('_', ' ', $this->request_type)),
        };
    }

    public function getTypeColorAttribute(): string
    {
        return match ($this->request_type) {
            'create'              => 'bg-emerald-100 text-emerald-700',
            'update'              => 'bg-blue-100 text-blue-700',
            'technical'           => 'bg-purple-100 text-purple-700',
            'field_photos'        => 'bg-teal-100 text-teal-700',
            'set_off'             => 'bg-amber-100 text-amber-700',
            'unset_off'           => 'bg-green-100 text-green-700',
            'set_inactive'        => 'bg-gray-100 text-gray-700',
            'set_active'          => 'bg-green-100 text-green-700',
            'install_ticket'      => 'bg-indigo-100 text-indigo-700',
            'invoice_set_pending' => 'bg-orange-100 text-orange-700',
            default               => 'bg-gray-100 text-gray-600',
        };
    }
}

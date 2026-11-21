<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaketChangeRequest extends Model
{
    protected $fillable = [
        'reseller_id', 'entity_type', 'action', 'entity_id',
        'new_data', 'old_data',
        'status', 'admin_notes', 'reviewed_by', 'reviewed_at', 'created_by',
    ];

    protected $casts = [
        'new_data'    => 'array',
        'old_data'    => 'array',
        'reviewed_at' => 'datetime',
    ];

    public function reseller()  { return $this->belongsTo(Reseller::class); }
    public function reviewer()  { return $this->belongsTo(\App\Models\User::class, 'reviewed_by'); }
    public function creator()   { return $this->belongsTo(\App\Models\User::class, 'created_by'); }

    public function entityLabel(): string
    {
        return match ($this->entity_type) {
            'package' => 'Paket Internet',
            'profile' => 'Profile MikroTik',
            'pool'    => 'IP Pool',
            'bundled' => 'Paket + Profile + Pool',
            default   => $this->entity_type,
        };
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            'create' => 'Tambah',
            'update' => 'Edit',
            'delete' => 'Hapus',
            default  => $this->action,
        };
    }
}

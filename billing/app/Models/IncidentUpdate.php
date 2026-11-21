<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IncidentUpdate extends Model
{
    protected $fillable = ['incident_id', 'status', 'message', 'notify_wa', 'wa_total', 'wa_sent', 'wa_failed', 'wa_state', 'created_by'];
    protected $casts    = ['notify_wa' => 'boolean', 'wa_total' => 'integer', 'wa_sent' => 'integer', 'wa_failed' => 'integer'];

    public function incident() { return $this->belongsTo(Incident::class); }
    public function createdBy() { return $this->belongsTo(User::class, 'created_by'); }

    public function statusLabel(): string { return Incident::STATUSES[$this->status]['label'] ?? ucfirst((string) $this->status); }
    public function statusBadge(): string { return Incident::STATUSES[$this->status]['badge'] ?? 'bg-gray-100 text-gray-700'; }
}

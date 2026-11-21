<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Insiden gangguan massal (Status Page). Lihat App\Support\Features\Incidents\IncidentService. */
class Incident extends Model
{
    protected $fillable = [
        'code', 'title', 'description', 'severity', 'status', 'is_global', 'is_public', 'zone_ids',
        'affected_count', 'started_at', 'eta_at', 'resolved_at', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'is_global' => 'boolean', 'is_public' => 'boolean', 'zone_ids' => 'array',
        'started_at' => 'datetime', 'eta_at' => 'datetime', 'resolved_at' => 'datetime',
        'affected_count' => 'integer',
    ];

    public const SEVERITIES = [
        'minor'       => ['label' => 'Minor',       'badge' => 'bg-yellow-100 text-yellow-700',  'dot' => '#eab308'],
        'major'       => ['label' => 'Mayor',       'badge' => 'bg-orange-100 text-orange-700',  'dot' => '#f97316'],
        'critical'    => ['label' => 'Kritis',      'badge' => 'bg-red-100 text-red-700',        'dot' => '#ef4444'],
        'maintenance' => ['label' => 'Pemeliharaan', 'badge' => 'bg-blue-100 text-blue-700',     'dot' => '#3b82f6'],
    ];

    public const STATUSES = [
        'investigating' => ['label' => 'Investigasi',        'badge' => 'bg-red-100 text-red-700',       'icon' => 'fa-magnifying-glass'],
        'identified'    => ['label' => 'Penyebab Ditemukan', 'badge' => 'bg-orange-100 text-orange-700', 'icon' => 'fa-crosshairs'],
        'monitoring'    => ['label' => 'Pemantauan',         'badge' => 'bg-blue-100 text-blue-700',     'icon' => 'fa-eye'],
        'resolved'      => ['label' => 'Selesai',            'badge' => 'bg-green-100 text-green-700',   'icon' => 'fa-circle-check'],
    ];

    public const AREA_TYPES = ['zone' => 'Zona', 'pop' => 'POP', 'olt' => 'OLT', 'odc' => 'ODC', 'odp' => 'ODP'];

    public function areas(): HasMany   { return $this->hasMany(IncidentArea::class); }
    public function updates(): HasMany { return $this->hasMany(IncidentUpdate::class)->orderByDesc('created_at')->orderByDesc('id'); }
    public function creditNotes(): HasMany { return $this->hasMany(CreditNote::class); }
    public function createdBy(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function tickets(): BelongsToMany
    {
        return $this->belongsToMany(Ticket::class, 'incident_tickets')->withPivot('linked_by', 'created_at');
    }

    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'incident_customers');
    }

    public function scopeActive($q)   { return $q->where('status', '!=', 'resolved'); }
    public function scopePublic($q)   { return $q->where('is_public', true); }

    public function isActive(): bool  { return $this->status !== 'resolved'; }
    public function severityLabel(): string { return self::SEVERITIES[$this->severity]['label'] ?? ucfirst((string) $this->severity); }
    public function severityBadge(): string { return self::SEVERITIES[$this->severity]['badge'] ?? 'bg-gray-100 text-gray-700'; }
    public function statusLabel(): string   { return self::STATUSES[$this->status]['label'] ?? ucfirst((string) $this->status); }
    public function statusBadge(): string   { return self::STATUSES[$this->status]['badge'] ?? 'bg-gray-100 text-gray-700'; }

    /** Ringkasan area: "Zona: A, B · ODP: X" atau "Seluruh jaringan". */
    public function areaSummary(int $limit = 6): string
    {
        if ($this->is_global) return 'Seluruh jaringan';
        $areas = $this->relationLoaded('areas') ? $this->areas : $this->areas()->get();
        if ($areas->isEmpty()) return '-';
        $parts = [];
        foreach ($areas->groupBy('area_type') as $type => $rows) {
            $names = $rows->pluck('area_name')->filter()->values();
            $txt   = $names->take($limit)->implode(', ') . ($names->count() > $limit ? ' +' . ($names->count() - $limit) : '');
            $parts[] = (self::AREA_TYPES[$type] ?? strtoupper($type)) . ': ' . $txt;
        }
        return implode(' · ', $parts);
    }

    /** Durasi (menit) yang jatuh dalam rentang [from, to]. */
    public function minutesWithin(\Carbon\CarbonInterface $from, \Carbon\CarbonInterface $to): int
    {
        $start = $this->started_at ?? $this->created_at;
        if (!$start) return 0;
        $end = $this->resolved_at ?? now();
        $s = $start->greaterThan($from) ? $start : $from;
        $e = $end->lessThan($to) ? $end : $to;
        return $e->greaterThan($s) ? (int) round($s->diffInMinutes($e)) : 0;
    }
}
